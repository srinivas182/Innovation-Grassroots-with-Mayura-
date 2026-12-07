<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Messaging\ContactSharingDetector;
use App\Modules\Platform\Models\Conversation;
use App\Modules\Platform\Models\Message;
use App\Modules\Platform\Models\SafeguardingCase;
use App\Modules\Platform\Models\UserNotification;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MessagingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
    }

    private function adult(string $role = 'founder'): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);

        return $u;
    }

    private function minor(): User
    {
        $u = User::factory()->create(['date_of_birth' => now()->subYears(16)->toDateString()]);
        $u->assignRole('student');

        return $u;
    }

    private function team(User ...$members): Team
    {
        $team = Team::create(['name' => 'Team '.uniqid(), 'slug' => uniqid(), 'created_by' => $members[0]->id]);
        foreach ($members as $i => $m) {
            $team->members()->attach($m->id, ['role' => $i === 0 ? 'lead' : 'member', 'joined_at' => now()]);
        }

        return $team;
    }

    private function start(User $from, array $to, string $body = 'Hello'): Conversation
    {
        $this->actingAs($from)->post(route('platform.messages.store'), ['participant_ids' => array_map(fn (User $u) => $u->id, $to), 'body' => $body])
            ->assertSessionHasNoErrors();

        return Conversation::latest('id')->firstOrFail();
    }

    public function test_adults_can_message_and_recipients_are_notified_once(): void
    {
        [$a, $b] = [$this->adult(), $this->adult('investor')];
        $conversation = $this->start($a, [$b]);

        $this->actingAs($a)->post(route('platform.messages.send', $conversation), ['body' => 'Second']);
        $this->assertSame(2, $conversation->messages()->count());
        $this->assertSame(1, UserNotification::where('user_id', $b->id)->count(), 'Unread notifications for one conversation are combined.');

        $this->actingAs($b)->get(route('platform.messages.show', $conversation))->assertOk()
            ->assertInertia(fn ($p) => $p->component('messages/show')->has('messages', 2)->where('canDelete', true));
        $this->assertSame(0, UserNotification::where('user_id', $b->id)->whereNull('read_at')->count());

        // A second "new message" reuses the same direct conversation.
        $this->start($a, [$b], 'Again');
        $this->assertSame(1, Conversation::count());
    }

    public function test_adults_cannot_contact_under_18s_they_do_not_work_with(): void
    {
        $stranger = $this->adult('mentor');
        $minor = $this->minor();

        $this->actingAs($stranger)->post(route('platform.messages.store'), ['participant_ids' => [$minor->id], 'body' => 'Hi'])
            ->assertSessionHasErrors('participant_ids');

        $teammate = $this->adult('student');
        $this->team($minor, $teammate);
        $conversation = $this->start($teammate, [$minor]);
        $this->assertTrue($conversation->involves_minor);
    }

    public function test_messages_with_under_18s_cannot_be_deleted(): void
    {
        $minor = $this->minor();
        $adult = $this->adult('student');
        $this->team($minor, $adult);
        $conversation = $this->start($adult, [$minor]);
        $message = $conversation->messages()->firstOrFail();

        $this->actingAs($adult)->delete(route('platform.messages.destroy', $message))->assertSessionHasErrors('message');
        $this->assertNotSoftDeleted($message);

        [$a, $b] = [$this->adult(), $this->adult()];
        $adultsOnly = $this->start($a, [$b]);
        $this->actingAs($a)->delete(route('platform.messages.destroy', $adultsOnly->messages()->firstOrFail()));
        $this->assertSoftDeleted($adultsOnly->messages()->withTrashed()->firstOrFail());
    }

    public function test_sharing_contact_details_with_under_18s_is_flagged_for_staff(): void
    {
        $this->assertTrue(ContactSharingDetector::detect('call me on 082 123 4567'));
        $this->assertTrue(ContactSharingDetector::detect('add me on insta'));
        $this->assertTrue(ContactSharingDetector::detect('email me at a@b.co.za'));
        $this->assertFalse(ContactSharingDetector::detect('Our pilot had 25 customers in 3 weeks'));

        $staff = $this->adult('moderator');
        $minor = $this->minor();
        $adult = $this->adult('student');
        $this->team($minor, $adult);
        $conversation = $this->start($adult, [$minor]);

        $this->actingAs($adult)->post(route('platform.messages.send', $conversation), ['body' => 'WhatsApp me on 0821234567'])
            ->assertSessionHas('status', 'message-flagged');

        $this->assertTrue(Message::latest('id')->firstOrFail()->flagged);
        $case = SafeguardingCase::firstOrFail();
        $this->assertSame('contact_sharing', $case->reason);
        $this->assertTrue($case->involves_minor);
        $this->assertSame(1, UserNotification::where('user_id', $staff->id)->where('category', 'safeguarding')->count());
    }

    public function test_report_creates_a_case_and_staff_queue_puts_minors_first(): void
    {
        $staff = $this->adult('moderator');
        [$a, $b] = [$this->adult(), $this->adult()];
        $adults = $this->start($a, [$b], 'Send me R500 now');
        $this->actingAs($b)->post(route('platform.messages.report', $adults->messages()->firstOrFail()), ['reason' => 'scam'])->assertSessionHas('status', 'reported');

        $minor = $this->minor();
        $mate = $this->adult('student');
        $this->team($minor, $mate);
        $withMinor = $this->start($mate, [$minor], 'Hello');
        $this->actingAs($minor)->post(route('platform.messages.report', $withMinor->messages()->firstOrFail()), ['reason' => 'harassment']);

        $this->actingAs($staff)->get('/admin/safeguarding')->assertRedirect('/admin/cases?kind=safeguarding');
        $this->actingAs($staff)->get('/admin/cases?kind=safeguarding')->assertOk()
            ->assertInertia(fn ($p) => $p->component('admin/cases/index')->has('cases', 2)->where('cases.0.involvesMinor', true));

        $case = SafeguardingCase::where('reason', 'scam')->firstOrFail();
        $this->actingAs($staff)->post(route('platform.admin.cases.close', $case), ['outcome' => 'resolved', 'resolution' => 'Account warned.'])->assertSessionHasNoErrors();
        $this->assertSame('resolved', $case->fresh()->status);

        $this->actingAs($a)->get('/admin/cases')->assertForbidden();
        $outsider = $this->adult();
        $this->actingAs($outsider)->post(route('platform.messages.report', $adults->messages()->firstOrFail()), ['reason' => 'spam'])->assertForbidden();
    }

    public function test_blocking_stops_direct_messages(): void
    {
        [$a, $b] = [$this->adult(), $this->adult()];
        $conversation = $this->start($a, [$b]);

        $this->actingAs($b)->post(route('platform.people.block', $a));
        $this->actingAs($a)->post(route('platform.messages.send', $conversation), ['body' => 'Hello?'])->assertSessionHasErrors('body');
        $this->actingAs($a)->post(route('platform.messages.store'), ['participant_ids' => [$b->id], 'body' => 'x'])->assertSessionHasErrors('participant_ids');

        $this->actingAs($b)->post(route('platform.people.block', $a), ['unblock' => true]);
        $this->actingAs($a)->post(route('platform.messages.send', $conversation), ['body' => 'Hello again'])->assertSessionHasNoErrors();
    }

    public function test_attachments_are_private_to_participants(): void
    {
        [$a, $b] = [$this->adult(), $this->adult()];
        $conversation = $this->start($a, [$b]);
        $this->actingAs($a)->post(route('platform.messages.send', $conversation), ['body' => 'Plan attached', 'attachment' => UploadedFile::fake()->create('plan.pdf', 50, 'application/pdf')])
            ->assertSessionHasNoErrors();

        $document = Message::latest('id')->firstOrFail()->attachments()->firstOrFail();
        $this->assertTrue($b->can('download', $document));
        $this->assertFalse($this->adult()->can('download', $document));
        $this->actingAs($this->adult())->get(route('platform.messages.show', $conversation))->assertForbidden();
    }
}
