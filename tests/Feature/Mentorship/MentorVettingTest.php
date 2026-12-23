<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Identity\Home\ActionInbox;
use App\Modules\Identity\Support\Consents;
use App\Modules\Learning\Actions\IssueCertificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Support\MentorVetting;
use App\Modules\Platform\Achievements\Achievement;
use Database\Seeders\FoundationTrackSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MentorVettingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, FoundationTrackSeeder::class]);
    }

    private function mentor(array $attributes = []): User
    {
        $user = User::factory()->create(['active_role' => 'mentor'] + $attributes);
        $user->assignRole('mentor');

        return $user;
    }

    private function staff(): User
    {
        $user = User::factory()->create();
        $user->assignRole('moderator');

        return $user;
    }

    /** @return array<string, mixed> */
    private function application(array $overrides = []): array
    {
        return array_merge([
            'motivation' => str_repeat('I want to help young founders avoid the mistakes I made. ', 2),
            'experience' => str_repeat('Founded and ran a logistics company in Gauteng for ten years. ', 2),
            'years_experience' => 12,
            'expertise' => ['Logistics', 'Pricing'],
            'sectors' => ['transport', 'retail'],
            'references' => [
                ['name' => 'Ayanda K', 'relationship' => 'Former business partner', 'mobile' => '083 111 2222'],
                ['name' => 'Pieter V', 'relationship' => 'Former client', 'mobile' => '084 333 4444', 'email' => 'p@example.com'],
            ],
            'background_consent' => true,
        ], $overrides);
    }

    private function applyAs(User $mentor): MentorApplication
    {
        Consents::set($mentor, Consents::conductPurpose('mentor'), true);
        $this->actingAs($mentor)->post(route('mentorship.apply.store'), $this->application())->assertRedirect(route('mentorship.status'));

        return MentorApplication::where('user_id', $mentor->id)->firstOrFail();
    }

    private function completeProfile(User $mentor): void
    {
        $this->actingAs($mentor)->put(route('mentorship.profile.update'), [
            'bio' => str_repeat('I mentor early-stage founders on operations and pricing. ', 2),
            'capacity' => 3, 'availability' => ['tue' => ['evening'], 'sat' => ['morning']],
            'languages' => ['English', 'isiZulu'], 'sectors' => ['transport'], 'province' => 'gauteng',
        ])->assertSessionHasNoErrors();
    }

    private function passOnboarding(User $mentor): void
    {
        app(IssueCertificate::class)->handle($mentor, Course::where('slug', 'mentor-onboarding')->firstOrFail());
    }

    public function test_only_mentors_can_apply_and_the_code_of_conduct_comes_first(): void
    {
        $student = User::factory()->create();
        $student->assignRole('student');
        // Without the mentor role the form sends people to Settings, Roles to add it; posting is still refused.
        $this->actingAs($student)->get(route('mentorship.apply'))->assertRedirect(route('identity.settings.roles'));
        $this->actingAs($student)->post(route('mentorship.apply.store'), $this->application())->assertForbidden();

        $mentor = $this->mentor();
        $this->actingAs($mentor)->post(route('mentorship.apply.store'), $this->application())->assertSessionHasErrors('conduct');
    }

    public function test_application_needs_two_different_references_and_background_consent(): void
    {
        $mentor = $this->mentor();
        Consents::set($mentor, Consents::conductPurpose('mentor'), true);

        $this->actingAs($mentor)->post(route('mentorship.apply.store'), $this->application([
            'references' => [
                ['name' => 'A', 'relationship' => 'x', 'mobile' => '0831112222'],
                ['name' => 'B', 'relationship' => 'y', 'mobile' => '083 111 2222'],
            ],
            'background_consent' => false,
        ]))->assertSessionHasErrors(['references.0.mobile', 'background_consent']);

        $this->actingAs($mentor)->post(route('mentorship.apply.store'), $this->application([
            'references' => [['name' => 'A', 'relationship' => 'x', 'mobile' => '0831112222']],
        ]))->assertSessionHasErrors('references');
    }

    public function test_status_page_shows_each_vetting_step(): void
    {
        $mentor = $this->mentor();
        $this->applyAs($mentor);

        $this->actingAs($mentor)->get(route('mentorship.status'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('mentorship/status')
                ->has('steps', 5)
                ->where('steps.1.key', 'conduct')->where('steps.1.passed', true)
                ->where('steps.0.passed', false)
                ->where('onboardingSlug', 'mentor-onboarding')
                ->where('listed', false));
    }

    public function test_staff_cannot_approve_until_every_step_passes(): void
    {
        $mentor = $this->mentor();
        $application = $this->applyAs($mentor);
        $staff = $this->staff();

        $this->actingAs($staff)->get(route('mentorship.admin.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/mentors/index')->has('queue', 1)->where('queue.0.passed', 1));

        $this->actingAs($staff)->post(route('mentorship.admin.decide', $application), ['decision' => 'approve'])->assertSessionHasErrors('decision');

        $mentor->forceFill(['verified_at' => now()])->save();
        foreach ($application->references as $reference) {
            $this->actingAs($staff)->patch(route('mentorship.admin.reference', [$application, $reference]), ['checked' => true]);
        }
        $this->actingAs($staff)->patch(route('mentorship.admin.background', $application), ['result' => 'passed']);

        $this->actingAs($staff)->get(route('mentorship.admin.show', $application))->assertInertia(fn ($page) => $page->where('canApprove', true));
        $this->actingAs($staff)->post(route('mentorship.admin.decide', $application), ['decision' => 'approve'])->assertRedirect(route('mentorship.admin.index'));

        $this->assertSame(MentorApplication::APPROVED, $application->fresh()->status);
        $this->assertDatabaseHas('audit_events', ['action' => 'mentor.approve']);

        // S22.5 Approval issues a verifiable accreditation certificate.
        $code = Achievement::where('user_id', $mentor->id)->where('type', 'mentor_accreditation')->sole()->code;
        $this->get('/certificates/'.strtolower($code))->assertOk()->assertInertia(fn ($page) => $page->component('learning/certificate')
            ->where('certificate.kind', 'Accredited mentor')->where('certificate.name', $mentor->name)->where('certificate.issuer', 'Grassroots Enterprise'));
        $this->actingAs($mentor)->get('/learn')->assertInertia(fn ($page) => $page->where('certificates.0.code', $code));
    }

    public function test_mentor_appears_in_directory_only_after_every_step_and_onboarding(): void
    {
        $mentor = $this->mentor(['name' => 'Busi Mahlangu', 'verified_at' => now()]);
        $application = $this->applyAs($mentor);
        $this->completeProfile($mentor);
        $viewer = User::factory()->create();
        $viewer->assignRole('student');

        $this->assertSame(0, MentorVetting::listed()->count());

        $application->references()->update(['checked_at' => now()]);
        $application->update(['background_check' => 'passed', 'status' => MentorApplication::APPROVED]);
        $this->assertSame(0, MentorVetting::listed()->count(), 'Approved but onboarding not finished.');

        $this->passOnboarding($mentor);
        $this->assertSame(1, MentorVetting::listed()->count());

        $this->actingAs($viewer)->get('/mentors')->assertOk()
            ->assertInertia(fn ($page) => $page->component('mentorship/directory')->has('mentors', 1)->where('mentors.0.name', 'Busi Mahlangu'));
        $this->actingAs($viewer)->get('/mentors?language=Afrikaans')->assertInertia(fn ($page) => $page->has('mentors', 0));
        $this->actingAs($viewer)->get('/mentors?sector=transport&province=gauteng')->assertInertia(fn ($page) => $page->has('mentors', 1));

        $this->get('/impact')->assertInertia(fn ($page) => $page->where('impact.vettedMentors', 1));
    }

    public function test_profile_validates_capacity_and_availability(): void
    {
        $mentor = $this->mentor();

        $this->actingAs($mentor)->put(route('mentorship.profile.update'), [
            'bio' => 'short', 'capacity' => 20, 'availability' => ['tue' => []], 'languages' => ['English'], 'sectors' => ['retail'],
        ])->assertSessionHasErrors(['bio', 'capacity']);

        $this->actingAs($mentor)->put(route('mentorship.profile.update'), [
            'bio' => str_repeat('a', 90), 'capacity' => 2, 'availability' => ['tue' => []], 'languages' => ['English'], 'sectors' => ['retail'],
        ])->assertSessionHasErrors('availability');
    }

    public function test_mentor_onboarding_course_is_only_for_mentors(): void
    {
        $course = Course::where('slug', 'mentor-onboarding')->firstOrFail();
        $student = User::factory()->create();
        $student->assignRole('student');

        $this->actingAs($student)->get(route('learning.courses.show', $course))->assertForbidden();
        $this->actingAs($this->mentor())->get(route('learning.courses.show', $course))->assertOk();
        $this->actingAs($this->mentor())->get('/learn/courses')
            ->assertInertia(fn ($page) => $page->has('courses', 3));
    }

    public function test_lessons_have_full_text_and_current_figures(): void
    {
        $lesson = Course::where('slug', 'foundation-building-a-business-in-south-africa')->firstOrFail()
            ->lessons()->where('title', 'Registering with CIPC and SARS')->firstOrFail();

        $this->assertStringContainsString('R2.3 million', (string) $lesson->body);
        $this->assertStringNotContainsString('Draft lesson', (string) $lesson->body);
        $this->assertGreaterThan(800, strlen((string) $lesson->body));
    }

    /** QA 23 Dec: approval pre-fills the profile; the mentor and HQ see what is left before students can find the mentor. */
    public function test_approved_mentor_sees_what_is_left_and_profile_is_prefilled(): void
    {
        $mentor = $this->mentor(['verified_at' => now()]);
        $mentor->profile()->updateOrCreate([], ['languages' => ['English'], 'province' => 'gauteng']);
        $application = $this->applyAs($mentor);
        $staff = $this->staff();
        foreach ($application->references as $reference) {
            $this->actingAs($staff)->patch(route('mentorship.admin.reference', [$application, $reference]), ['checked' => true]);
        }
        $this->actingAs($staff)->patch(route('mentorship.admin.background', $application), ['result' => 'passed']);
        $this->actingAs($staff)->post(route('mentorship.admin.decide', $application), ['decision' => 'approve'])->assertRedirect();

        $profile = MentorProfile::where('user_id', $mentor->id)->firstOrFail();
        $this->assertSame(['transport', 'retail'], $profile->sectors);
        $this->assertSame(['English'], $profile->languages);
        $this->assertNotNull($profile->bio);
        $this->assertSame(['onboarding', 'profile'], array_column(MentorVetting::toBeShown($mentor), 'key'));
        $this->assertFalse(MentorVetting::listed()->where('user_id', $mentor->id)->exists());

        $this->actingAs($mentor)->get(route('mentorship.status'))
            ->assertInertia(fn ($page) => $page->where('toBeShown.0.key', 'onboarding')->where('toBeShown.0.href', '/learn/courses/mentor-onboarding'));

        $this->passOnboarding($mentor);
        $this->assertSame(['profile'], array_column(MentorVetting::toBeShown($mentor), 'key'));
        $this->completeProfile($mentor);
        $this->assertSame([], MentorVetting::toBeShown($mentor));
        $this->assertTrue(MentorVetting::listed()->where('user_id', $mentor->id)->exists());
    }

    /** QA 23 Dec: "Draft with AI" fills headline and bio from the mentor's answers; saving also completes the account profile. */
    public function test_profile_draft_and_one_profile_for_mentors(): void
    {
        $mentor = $this->mentor(['verified_at' => now()]);
        $mentor->profile()->updateOrCreate([], ['languages' => ['English'], 'province' => 'gauteng']);
        $this->applyAs($mentor);

        $draft = $this->actingAs($mentor)->postJson(route('mentorship.profile.draft'))->assertOk()->json();
        $this->assertStringContainsString('mentor', strtolower($draft['headline']));
        $this->assertGreaterThanOrEqual(80, mb_strlen($draft['bio']));
        $this->assertStringContainsString('logistics', $draft['bio']);

        $this->completeProfile($mentor);
        $account = $mentor->fresh()->profile;
        $this->assertNotNull($account->completed_at);
        $this->assertSame(['transport'], $account->sectors);
    }

    /** QA 23 Dec: a mentor form sent after verification alerts HQ and says what the mentor is waiting for. */
    public function test_mentor_form_after_verification_alerts_hq(): void
    {
        $staff = $this->staff();
        $mentor = $this->mentor(['verified_at' => now()]);
        $application = $this->applyAs($mentor);

        $this->assertDatabaseHas('user_notifications', ['user_id' => $staff->id, 'action_url' => '/admin/mentors/'.$application->id]);
        $this->assertSame('HQ to approve your mentor form', MentorVetting::toBeShown($mentor)[0]['label']);
        $this->assertContains('mentor-forms', array_column(ActionInbox::for($staff, 'moderator'), 'key'));
    }
}
