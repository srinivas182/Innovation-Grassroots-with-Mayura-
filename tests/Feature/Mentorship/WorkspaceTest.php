<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\SessionAction;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamGoal;
use App\Modules\Mentorship\Models\TeamQuestion;
use App\Modules\Mentorship\Models\WeeklyUpdate;
use App\Modules\Mentorship\Support\MeetingSlots;
use App\Modules\Platform\Ai\AiInteraction;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Document;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;

    private User $mate;

    private User $mentor;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
        config(['integrations.video.driver' => 'jitsi']);
        // A Monday, 08:00 in Johannesburg.
        $this->travelTo(Carbon::parse('2027-03-01 08:00', 'Africa/Johannesburg'));

        $this->lead = User::factory()->create(['mobile' => '+27820000001']);
        $this->mate = User::factory()->create(['mobile' => '+27820000002']);
        $this->mentor = User::factory()->create(['mobile' => '+27820000003']);
        $this->lead->assignRole('student');
        $this->mate->assignRole('student');
        $this->mentor->assignRole('mentor');
        MentorProfile::create(['user_id' => $this->mentor->id, 'bio' => str_repeat('Mentor. ', 12), 'capacity' => 2, 'availability' => ['tue' => ['evening'], 'thu' => ['morning']], 'languages' => ['English'], 'sectors' => ['agriculture']]);

        $this->team = Team::create(['name' => 'SolarCool', 'slug' => 'solarcool', 'created_by' => $this->lead->id, 'invite_code' => 'SOLAR1', 'stage' => 'prototype']);
        $this->team->members()->attach($this->lead->id, ['role' => 'lead', 'joined_at' => now()]);
        $this->team->members()->attach($this->mate->id, ['role' => 'member', 'joined_at' => now()]);
        Mentorship::create(['team_id' => $this->team->id, 'mentor_id' => $this->mentor->id, 'started_at' => now()]);
    }

    private function whatsapp(): FakeMessaging
    {
        /** @var FakeMessaging $fake */
        $fake = app(WhatsAppGateway::class);

        return $fake;
    }

    private function book(): Meeting
    {
        $slots = MeetingSlots::for(MentorProfile::where('user_id', $this->mentor->id)->firstOrFail());
        $this->actingAs($this->lead)->post(route('mentorship.workspace.meetings.book', $this->team), ['starts_at' => $slots[0]->toIso8601String(), 'minutes' => 45, 'agenda' => 'Pricing'])
            ->assertSessionHasNoErrors();

        return Meeting::latest('id')->firstOrFail();
    }

    public function test_only_members_and_the_mentor_use_the_workspace(): void
    {
        $this->actingAs($this->lead)->get(route('mentorship.workspace.overview', $this->team))->assertOk()->assertInertia(fn ($p) => $p->component('workspace/overview')->where('role', 'member'));
        $this->actingAs($this->mentor)->get(route('mentorship.workspace.overview', $this->team))->assertInertia(fn ($p) => $p->where('role', 'mentor'));
        $outsider = User::factory()->create();
        $outsider->assignRole('student');
        $this->actingAs($outsider)->get(route('mentorship.workspace.overview', $this->team))->assertForbidden();

        $lonely = Team::create(['name' => 'Solo', 'slug' => 'solo', 'created_by' => $outsider->id, 'invite_code' => 'SOLO11']);
        $lonely->members()->attach($outsider->id, ['role' => 'lead', 'joined_at' => now()]);
        $this->actingAs($outsider)->get(route('mentorship.workspace.overview', $lonely))->assertRedirect(route('mentorship.teams.show', $lonely));
    }

    public function test_booking_uses_availability_and_a_jitsi_link_and_blocks_double_booking(): void
    {
        $slots = MeetingSlots::for(MentorProfile::where('user_id', $this->mentor->id)->firstOrFail());
        // Tue 18:00 and Thu 09:00 over the next 14 days from Monday 1 March: 2, 4, 9 and 11 March.
        $this->assertCount(4, $slots);
        $this->assertSame('2027-03-02 18:00', $slots[0]->copy()->setTimezone('Africa/Johannesburg')->format('Y-m-d H:i'));

        $meeting = $this->book();
        $this->assertStringStartsWith('https://meet.jit.si/GrassrootsEnterprise-', $meeting->join_url);
        $this->assertSame('generated', $meeting->provider);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->mentor->id, 'category' => 'mentoring']);

        $this->actingAs($this->mate)->post(route('mentorship.workspace.meetings.book', $this->team), ['starts_at' => $slots[0]->toIso8601String(), 'minutes' => 30])
            ->assertSessionHasErrors('starts_at');
        $this->assertCount(3, MeetingSlots::for(MentorProfile::where('user_id', $this->mentor->id)->firstOrFail()));

        $this->actingAs($this->mentor)->put(route('mentorship.mentor.meeting-link'), ['meeting_link' => 'https://evil.example.com/x'])->assertSessionHasErrors('meeting_link');
        $this->actingAs($this->mentor)->put(route('mentorship.mentor.meeting-link'), ['meeting_link' => 'https://meet.google.com/abc-defg-hij'])->assertSessionHasNoErrors();
        $this->actingAs($this->lead)->post(route('mentorship.workspace.meetings.book', $this->team), ['starts_at' => $slots[1]->toIso8601String(), 'minutes' => 60]);
        $this->assertSame('https://meet.google.com/abc-defg-hij', Meeting::latest('id')->firstOrFail()->join_url);
    }

    public function test_whatsapp_reminders_go_out_24_hours_and_1_hour_before_once_each(): void
    {
        $meeting = $this->book(); // Tue 18:00, booked Mon 08:00 (34 hours ahead).

        $this->artisan('mentorship:session-reminders');
        $this->assertCount(0, $this->whatsapp()->sentTo('+27820000001'), 'Too early.');

        $this->travelTo($meeting->starts_at->copy()->subHours(23));
        $this->artisan('mentorship:session-reminders');
        $this->artisan('mentorship:session-reminders');
        foreach (['+27820000001', '+27820000002', '+27820000003'] as $mobile) {
            $this->assertCount(1, $this->whatsapp()->sentTo($mobile));
        }

        $this->travelTo($meeting->starts_at->copy()->subMinutes(55));
        $this->artisan('mentorship:session-reminders');
        $this->artisan('mentorship:session-reminders');
        $this->assertCount(2, $this->whatsapp()->sentTo('+27820000003'));
        $this->assertNotNull($meeting->fresh()->reminded_hour_at);
    }

    public function test_session_log_ai_summary_needs_the_mentor_and_open_actions_carry_forward(): void
    {
        $meeting = $this->book();
        $this->actingAs($this->lead)->post(route('mentorship.workspace.actions.store', $this->team), ['title' => 'Call 10 farmers', 'owner_id' => $this->mate->id, 'meeting_id' => $meeting->id])->assertSessionHasNoErrors();

        $this->actingAs($this->lead)->put(route('mentorship.workspace.session.save', [$this->team, $meeting]), ['notes' => 'x'])->assertForbidden();
        $notes = 'Talked about pricing for cold rooms. Team will test R300 a month with three farmers. Thandi to draft the survey.';
        $this->actingAs($this->mentor)->put(route('mentorship.workspace.session.save', [$this->team, $meeting]), ['notes' => $notes, 'completed' => true]);
        $this->actingAs($this->mentor)->post(route('mentorship.workspace.session.draft', [$this->team, $meeting]))->assertSessionHasNoErrors();
        $draft = AiInteraction::where('purpose', 'session_summary')->firstOrFail();

        // The team cannot see the notes or the draft, and the summary is not set yet.
        $this->actingAs($this->lead)->get(route('mentorship.workspace.session', [$this->team, $meeting]))
            ->assertInertia(fn ($p) => $p->where('log.notes', null)->where('log.summary', null)->where('draft', null));

        $this->actingAs($this->mentor)->post(route('mentorship.workspace.session.decide', [$this->team, $meeting, $draft]), ['decision' => 'accept', 'text' => 'Test R300 a month with three farmers.']);
        $this->assertSame(AiInteraction::APPROVED, $draft->fresh()->status);
        $this->assertSame('completed', $meeting->fresh()->status);

        // The next session's agenda still lists the open action until it is done.
        $next = $this->book();
        $this->actingAs($this->lead)->get(route('mentorship.workspace.session', [$this->team, $next]))
            ->assertInertia(fn ($p) => $p->where('agenda.0.title', 'Call 10 farmers'));
        $this->actingAs($this->lead)->get(route('mentorship.workspace.overview', $this->team))
            ->assertInertia(fn ($p) => $p->where('latestSummary.text', 'Test R300 a month with three farmers.')->where('engagement.sessions', 1));

        $this->actingAs($this->mate)->patch(route('mentorship.workspace.actions.toggle', [$this->team, SessionAction::firstOrFail()]));
        $this->actingAs($this->lead)->get(route('mentorship.workspace.session', [$this->team, $next]))->assertInertia(fn ($p) => $p->has('agenda', 0));
    }

    public function test_questions_files_feedback_and_weekly_updates(): void
    {
        $this->actingAs($this->lead)->post(route('mentorship.workspace.questions.ask', $this->team), ['title' => 'How do we price a pilot?'])->assertSessionHasNoErrors();
        $this->actingAs($this->mentor)->get(route('mentorship.mentor.questions'))->assertInertia(fn ($p) => $p->where('questions.0.title', 'How do we price a pilot?'));
        $question = TeamQuestion::firstOrFail();
        $this->actingAs($this->lead)->post(route('mentorship.workspace.questions.answer', [$this->team, $question]), ['answer' => 'x'])->assertForbidden();
        $this->actingAs($this->mentor)->post(route('mentorship.workspace.questions.answer', [$this->team, $question]), ['answer' => 'Start with cost plus 30%.']);
        $this->actingAs($this->mentor)->get(route('mentorship.mentor.questions'))->assertInertia(fn ($p) => $p->has('questions', 0));

        $this->actingAs($this->lead)->post(route('mentorship.workspace.files.upload', $this->team), ['file' => UploadedFile::fake()->create('plan.pdf', 200, 'application/pdf')])->assertSessionHasNoErrors();
        $document = Document::firstOrFail();
        $this->actingAs($this->mentor)->post(route('mentorship.workspace.feedback', $this->team), ['document_id' => $document->id, 'body' => 'Add your costs on page 2.'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->lead->id, 'title' => 'New feedback from '.$this->mentor->name]);
        $link = app(DocumentStorage::class)->temporaryLink($document);
        $this->actingAs($this->mentor)->get($link)->assertOk();
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get($link)->assertForbidden();

        $this->actingAs($this->mate)->post(route('mentorship.workspace.updates.store', $this->team), ['wins' => 'Two farmers signed up.'])->assertSessionHasNoErrors();
        $this->actingAs($this->lead)->post(route('mentorship.workspace.updates.store', $this->team), ['wins' => 'Again'])->assertSessionHasErrors('wins');
        $update = WeeklyUpdate::firstOrFail();
        $this->actingAs($this->mentor)->post(route('mentorship.workspace.updates.confirm', [$this->team, $update]), ['mentor_note' => 'Good progress.']);
        $this->assertNotNull($update->fresh()->confirmed_at);
    }

    public function test_three_open_goals_at_most_and_at_risk_goals_nudge_once(): void
    {
        foreach (['A', 'B', 'C'] as $t) {
            $this->actingAs($this->lead)->post(route('mentorship.teams.goals.store', $this->team), ['title' => $t, 'metric' => 'customers', 'target' => 10, 'due_on' => now()->addDays(10)->toDateString()])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->lead)->post(route('mentorship.teams.goals.store', $this->team), ['title' => 'D', 'metric' => 'jobs', 'target' => 1])->assertSessionHasErrors('title');
        $this->actingAs($this->lead)->get(route('mentorship.teams.show', $this->team))->assertInertia(fn ($p) => $p->where('templates.0.0', '10 people using the prototype every week')->where('hasWorkspace', true));

        $this->travel(8)->days();
        $this->artisan('goals:risk-nudges')->assertSuccessful();
        $this->artisan('goals:risk-nudges')->assertSuccessful();
        $this->assertCount(3, $this->whatsapp()->sentTo('+27820000001'));
        $this->assertSame(3, TeamGoal::whereNotNull('at_risk_notified_at')->count());
    }
}
