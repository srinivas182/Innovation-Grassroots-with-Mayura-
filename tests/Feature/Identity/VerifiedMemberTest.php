<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Platform\Integrations\Contracts\SmsGateway;
use App\Modules\Platform\Integrations\Data\MessageReceipt;
use App\Modules\Platform\Models\UserNotification;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SignUpDetails;
use Tests\TestCase;

/** S26 Part B Verified member: every role except students is checked once by HQ, never without a criminal record check. */
class VerifiedMemberTest extends TestCase
{
    use RefreshDatabase;
    use SignUpDetails;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
        $this->staff = User::factory()->create();
        $this->staff->assignRole('moderator');
    }

    private function signUp(string $role, array $extra = []): User
    {
        $email = $role.'@example.com';
        auth()->logout();
        $this->post('/register', [
            'name' => 'Ayanda '.ucfirst($role), 'email' => $email, 'mobile' => '082 555 '.str_pad((string) (crc32($role) % 10000), 4, '0', STR_PAD_LEFT),
            'date_of_birth' => now()->subYears(40)->toDateString(), 'password' => 'password', 'password_confirmation' => 'password',
            'roles' => [$role], 'accept_terms' => true, 'accept_data' => true, ...self::aboutYou(), ...$extra,
        ])->assertSessionHasNoErrors();
        $user = User::where('email', $email)->firstOrFail();
        $user->forceFill(['mobile_verified_at' => now(), 'email_verified_at' => now()])->save();
        auth()->logout();

        return $user->fresh() ?? $user;
    }

    private function doMySteps(User $user): void
    {
        $this->actingAs($user)->post(route('identity.verification.store'), [
            'id_document' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'), 'selfie' => UploadedFile::fake()->image('me.jpg'), 'from' => 'trust',
        ])->assertRedirect(route('identity.trust.show'));
        $this->actingAs($user)->post(route('identity.trust.conduct'), ['accept' => true])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('identity.trust.criminal-consent'), ['accept' => true])->assertSessionHasNoErrors();
    }

    public function test_an_investor_is_held_until_hq_records_a_clear_check_and_approves(): void
    {
        $investor = $this->signUp('investor', ['industries' => ['finance']]);
        $check = MemberCheck::where('user_id', $investor->id)->sole();
        $this->assertSame([MemberCheck::IN_PROGRESS, 'investor'], [$check->status, $check->role]);

        // Only the check, Help and Settings are open.
        $this->actingAs($investor)->get('/dashboard')->assertRedirect(route('identity.trust.show'));
        $this->actingAs($investor)->get('/investor/onboarding')->assertRedirect(route('identity.trust.show'));
        $this->actingAs($investor)->get('/support')->assertOk();
        $this->actingAs($investor)->get('/settings/profile')->assertOk();
        $this->actingAs($investor)->get('/trust-check')->assertOk()->assertInertia(fn (Assert $p) => $p->component('identity/trust-check')->where('readyToSend', false));

        $this->actingAs($investor)->post(route('identity.trust.send'))->assertSessionHasErrors('send');
        $this->doMySteps($investor);
        $this->actingAs($investor)->post(route('identity.trust.send'))->assertSessionHasNoErrors();
        $this->assertSame(MemberCheck::SUBMITTED, $check->fresh()?->status);
        $this->assertTrue(UserNotification::where('user_id', $this->staff->id)->where('title', 'Ayanda Investor sent their verification')->exists());

        $this->actingAs($investor)->get('/admin/verifications')->assertRedirect(route('identity.trust.show'));
        $this->actingAs($this->staff)->get('/admin/verifications?role=investor')->assertInertia(fn (Assert $p) => $p->where('rows.0.name', 'Ayanda Investor'));
        $this->actingAs($this->staff)->get("/admin/verifications/{$check->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('admin/verifications/show')->where('canApprove', false)->has('documents', 2));

        // No approval without a criminal record check result, and never with a record found.
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/decision", ['decision' => 'approve'])->assertSessionHasErrors('decision');
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/criminal", ['result' => 'record', 'reference' => 'SAPS-1'])->assertSessionHasErrors('note');
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/criminal", ['result' => 'record', 'reference' => 'SAPS-1', 'note' => 'Fraud, 2019'])->assertSessionHasNoErrors();
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/decision", ['decision' => 'approve'])->assertSessionHasErrors('decision');
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/criminal", ['result' => 'clear', 'reference' => 'SAPS-2',
            'evidence' => UploadedFile::fake()->create('clearance.pdf', 50, 'application/pdf')])->assertSessionHasNoErrors();
        // S46 The evidence is kept with the check, staff only, and the provider slot says who runs checks.
        $this->assertNotNull($check->fresh()?->criminal_document_id);
        $this->assertSame('manual', $check->fresh()?->criminal_provider);
        $this->actingAs($this->staff)->get("/admin/verifications/{$check->id}")->assertOk()->assertInertia(fn ($p) => $p
            ->where('check.criminal.evidence.name', 'clearance.pdf')->where('check.criminal.provider', 'Manual: HQ runs the check and records the result'));
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/decision", ['decision' => 'approve'])->assertRedirect(route('identity.admin.verifications.index'));

        $this->assertSame(MemberCheck::APPROVED, $check->fresh()?->status);
        $this->assertNotNull($investor->fresh()?->verified_at);
        $this->assertTrue(UserNotification::where('user_id', $investor->id)->where('title', 'You are a Verified member')->exists());
        $this->actingAs($investor->fresh() ?? $investor)->get('/dashboard')->assertOk();
    }

    public function test_organisations_upload_registration_and_mentors_need_their_application_and_references(): void
    {
        $org = $this->signUp('organisation_admin', ['organisation_name' => 'Thusong Youth Hub NPC']);
        $this->doMySteps($org);
        $this->actingAs($org)->post(route('identity.trust.send'))->assertSessionHasErrors('send');
        $this->actingAs($org)->post(route('identity.trust.upload'), ['kind' => 'registration', 'file' => UploadedFile::fake()->create('npc.pdf', 50, 'application/pdf')])
            ->assertSessionHasNoErrors();
        $this->actingAs($org)->post(route('identity.trust.send'))->assertSessionHasNoErrors();

        $mentor = $this->signUp('mentor', ['industries' => ['energy'], 'assistance' => ['funding']]);
        $this->doMySteps($mentor);
        $this->actingAs($mentor)->post(route('identity.trust.send'))->assertSessionHasErrors('send');
        $this->actingAs($mentor)->post('/mentor/apply', [
            'motivation' => str_repeat('I want to help young founders grow. ', 3), 'experience' => str_repeat('Twenty years in energy finance. ', 3),
            'years_experience' => 20, 'expertise' => ['Funding'], 'sectors' => ['energy'], 'background_consent' => true,
            'references' => [['name' => 'A', 'relationship' => 'Colleague', 'mobile' => '0831112222'], ['name' => 'B', 'relationship' => 'Client', 'mobile' => '0831113333']],
        ])->assertSessionHasNoErrors()->assertRedirect(route('identity.trust.show'));
        // QA 23 Dec: the old vetting page sends an unfinished mentor back to the Verified member steps.
        $this->actingAs($mentor)->get('/mentor/status')->assertRedirect(route('identity.trust.show'));
        $this->actingAs($mentor)->post(route('identity.trust.send'))->assertSessionHasNoErrors();
        // QA 22 Dec: a second press while the first was still sending showed a 409 page. Now it just says it is sent.
        $this->actingAs($mentor)->from('/trust-check')->post(route('identity.trust.send'))->assertRedirect('/trust-check')->assertSessionHas('status', 'sent');

        $check = MemberCheck::where('user_id', $mentor->id)->sole();
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/criminal", ['result' => 'clear', 'reference' => 'SAPS-3']);
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/decision", ['decision' => 'approve'])->assertSessionHasErrors('decision');
        $application = MentorApplication::where('user_id', $mentor->id)->sole();
        // QA 23 Dec: references are saved with a POST on the verification page (and the method override works too).
        foreach ($application->references as $ref) {
            $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/references/{$ref->id}", ['checked' => true])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/references/{$application->references[0]->id}", ['checked' => false, '_method' => 'POST']);
        $this->assertNull($application->references[0]->fresh()?->checked_at);
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/references/{$application->references[0]->id}", ['checked' => true]);
        $this->actingAs($this->staff)->get("/admin/verifications/{$check->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('mentor.references.0.checked', true)->where('mentor.references.0.checkedAt', now()->format('j M Y'))->where('mentor.references.0.checkedBy', $this->staff->name));
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/decision", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame([MentorApplication::APPROVED, 'passed'], [$application->fresh()?->status, $application->fresh()?->background_check]);
        // Issues 24 Dec: an approved member shows every step done (7/7), not 6/7.
        $this->actingAs($this->staff)->get('/admin/verifications?status=approved')->assertInertia(fn (Assert $p) => $p
            ->where('rows.0.passed', 7)->where('rows.0.total', 7));
    }

    public function test_students_are_never_held_and_hq_can_ask_for_more(): void
    {
        $student = $this->signUp('innovator', ['innovator_type' => 'community', 'idea_summary' => 'Water filters for schools in rural Limpopo villages.', 'industries' => ['water_sanitation'], 'assistance' => ['funding']]);
        $this->assertNull(MemberCheck::where('user_id', $student->id)->first());
        $this->actingAs($student)->get('/dashboard')->assertOk();

        $buyer = $this->signUp('idea_buyer', ['industries' => ['retail']]);
        $this->doMySteps($buyer);
        $this->actingAs($buyer)->post(route('identity.trust.send'));
        $check = MemberCheck::where('user_id', $buyer->id)->sole();
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/decision", ['decision' => 'more_info'])->assertSessionHasErrors('note');
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/decision", ['decision' => 'more_info', 'note' => 'The selfie is blurred.'])->assertSessionHasNoErrors();
        $this->actingAs($buyer)->get('/trust-check')->assertInertia(fn (Assert $p) => $p->where('status', 'more_info')->where('note', 'The selfie is blurred.'));
        $this->actingAs($buyer)->get('/idea-bank')->assertRedirect(route('identity.trust.show'));
    }

    public function test_hq_sees_new_sign_ups_opens_each_step_and_leaves_remarks(): void
    {
        // S28 A mentor whose form still holds a student's answers (university, no campus) signs up fine.
        $mentor = $this->signUp('mentor', ['industries' => ['agriculture'], 'assistance' => ['product_testing', 'product_building', 'business_development', 'research', 'business_model', 'funding'],
            'innovator_type' => 'university', 'institution' => '', 'study_year' => 2, 'campus_id' => 9999, 'sponsor_type' => 'nonsense']);
        $check = MemberCheck::where('user_id', $mentor->id)->sole();

        // Not sent yet, and already in HQ's list.
        $this->actingAs($this->staff)->get('/admin/verifications')->assertInertia(fn (Assert $p) => $p
            ->where('filters.status', 'open')->where('rows.0.name', 'Ayanda Mentor')->where('rows.0.status', 'Not sent yet'));

        $this->doMySteps($mentor);
        $this->actingAs($this->staff)->get("/admin/verifications/{$check->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('steps', function ($steps) {
                $by = collect($steps)->keyBy('key');

                return count($by['identity']['evidence']) === 2 && isset($by['identity']['evidence'][0]['doc']['url'])
                    && str_starts_with($by['conduct']['evidence'][0]['text'], 'Accepted ')
                    && str_starts_with($by['criminal_consent']['evidence'][0]['text'], 'Permission given ');
            }));

        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/remarks", ['step' => 'identity', 'body' => 'ID photo is blurred; ask again.'])->assertSessionHasNoErrors();
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/remarks", ['step' => 'nonsense', 'body' => 'x'])->assertSessionHasErrors('step');
        $this->actingAs($this->staff)->get("/admin/verifications/{$check->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('steps', fn ($steps) => collect($steps)->firstWhere('key', 'identity')['remarks'][0]['body'] === 'ID photo is blurred; ask again.'));
        $this->actingAs($mentor)->post("/admin/verifications/{$check->id}/remarks", ['step' => 'identity', 'body' => 'Hi'])->assertRedirect();
        $this->assertSame(1, $check->remarks()->count());
    }

    public function test_an_email_or_whatsapp_provider_failure_never_breaks_hq_approval(): void
    {
        // 22 Dec: approving a mentor on the test server gave a 500 once real email was switched on.
        $mentor = $this->signUp('investor', ['industries' => ['energy']]);
        $this->doMySteps($mentor);
        $this->actingAs($mentor)->post(route('identity.trust.send'))->assertSessionHasNoErrors();
        $check = MemberCheck::where('user_id', $mentor->id)->sole();
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/criminal", ['result' => 'clear', 'reference' => 'SAPS-7']);
        $mentor->forceFill(['notification_channels' => ['account' => ['email', 'sms', 'whatsapp']]])->save();

        Mail::shouldReceive('raw')->andThrow(new \RuntimeException('Brevo: sender not verified'));
        $this->app->instance(SmsGateway::class, new class implements SmsGateway
        {
            public function send(string $to, string $text): MessageReceipt
            {
                throw new \RuntimeException('SMS provider down');
            }
        });

        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/decision", ['decision' => 'approve'])
            ->assertRedirect(route('identity.admin.verifications.index'));
        $this->assertSame(MemberCheck::APPROVED, $check->fresh()?->status);
        $this->assertNotNull($mentor->fresh()?->verified_at);
        $this->assertTrue(UserNotification::where('user_id', $mentor->id)->where('title', 'You are a Verified member')->exists());
    }
}
