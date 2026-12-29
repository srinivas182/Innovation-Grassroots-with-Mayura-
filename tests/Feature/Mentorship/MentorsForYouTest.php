<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Identity\Home\ActionInbox;
use App\Modules\Identity\Models\Profile;
use App\Modules\Identity\Support\Consents;
use App\Modules\Learning\Actions\IssueCertificate;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Support\MentorMatches;
use App\Modules\Mentorship\Support\MentorVetting;
use App\Modules\Platform\Models\UserNotification;
use Database\Seeders\FoundationTrackSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SignUpDetails;
use Tests\TestCase;

/** S25 Part C A new student sees mentors matched to their idea and applies in one click; one mentor in the end. */
class MentorsForYouTest extends TestCase
{
    use RefreshDatabase;
    use SignUpDetails;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, FoundationTrackSeeder::class]);
    }

    /** @param  list<string>  $help */
    private function mentor(array $sectors, array $help, string $province = 'gauteng'): MentorProfile
    {
        $user = User::factory()->create(['verified_at' => now()]);
        $user->assignRole('mentor');
        Profile::updateOrCreate(['user_id' => $user->id], ['assistance' => $help]);
        Consents::set($user, Consents::conductPurpose('mentor'), true);
        MentorApplication::create([
            'user_id' => $user->id, 'status' => 'approved', 'motivation' => 'x', 'experience' => 'x', 'years_experience' => 10,
            'expertise' => ['x'], 'sectors' => $sectors, 'background_check_consent_at' => now(), 'background_check' => 'passed', 'submitted_at' => now(),
        ]);
        app(IssueCertificate::class)->handle($user, Course::where('slug', 'mentor-onboarding')->firstOrFail());

        return MentorProfile::create(['user_id' => $user->id, 'bio' => str_repeat('Experienced mentor. ', 6), 'capacity' => 3,
            'availability' => ['tue' => ['evening']], 'languages' => ['English'], 'sectors' => $sectors, 'stages' => ['idea'], 'province' => $province]);
    }

    private function signUpStudent(): User
    {
        $this->post('/register', [
            'name' => 'Thandi Mokoena', 'email' => 'thandi@mokoena.co.za', 'mobile' => '082 123 4567', 'date_of_birth' => now()->subYears(21)->toDateString(),
            'password' => 'password', 'password_confirmation' => 'password', 'roles' => ['innovator'], 'innovator_type' => 'community',
            'idea_summary' => 'Solar fridges that keep spaza shop stock cold during load-shedding.', 'industries' => ['energy'],
            'assistance' => ['product_testing', 'funding'], 'accept_terms' => true, 'accept_data' => true, ...self::aboutYou(),
        ])->assertSessionHasNoErrors();
        $user = User::where('email', 'thandi@mokoena.co.za')->firstOrFail();
        $user->forceFill(['mobile_verified_at' => now(), 'email_verified_at' => now()])->save();

        return $user;
    }

    public function test_sign_up_makes_one_idea_team_and_ranks_mentors_by_fit(): void
    {
        $best = $this->mentor(['energy'], ['product_testing', 'funding']);
        $some = $this->mentor(['energy'], ['legal_compliance'], 'limpopo');
        $this->mentor(['mining'], ['design'], 'limpopo');
        $student = $this->signUpStudent();

        $team = Team::where('created_by', $student->id)->sole();
        $this->assertSame(['energy', 'gauteng', "Thandi's idea"], [$team->sector, $team->province, $team->name]);
        $this->assertTrue($team->isLead($student));

        $this->actingAs($student)->get('/mentors/for-you')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('mentorship/for-you')
            ->where('mentors.0.id', $best->id)->where('mentors.0.match.score', 75)->where('mentors.0.canApply', true)
            ->where('mentors.0.match.reasons', fn ($r) => collect($r)->contains('Can help with product testing and feedback and funding and investor readiness'))
            ->where('mentors.1.id', $some->id)
            ->where('pitch', fn (string $pitch) => str_contains($pitch, 'Solar fridges') && str_contains($pitch, 'product testing')));
    }

    public function test_one_click_apply_to_several_and_the_rest_close_when_one_accepts(): void
    {
        $mentors = [$this->mentor(['energy'], ['funding']), $this->mentor(['energy'], ['funding']), $this->mentor(['energy'], ['funding'])];
        $student = $this->signUpStudent();
        foreach ($mentors as $m) {
            $this->actingAs($student)->post('/mentors/for-you/'.$m->id)->assertSessionHasNoErrors()->assertSessionHas('status', 'applied');
        }
        $this->actingAs($student)->post('/mentors/for-you/'.$mentors[0]->id)->assertSessionHasErrors('apply');
        $this->assertSame(3, MentorshipRequest::where('status', 'open')->count());
        $this->assertStringContainsString('Solar fridges', (string) MentorshipRequest::firstOrFail()->pitch);

        $first = MentorshipRequest::where('mentor_id', $mentors[0]->user_id)->firstOrFail();
        $this->actingAs(User::findOrFail($mentors[0]->user_id))->post('/mentor/inbox/'.$first->id, ['decision' => 'accept'])->assertSessionHasNoErrors();
        $this->assertSame(['accepted', 'withdrawn', 'withdrawn'], MentorshipRequest::orderBy('id')->pluck('status')->all());
        $this->assertTrue(UserNotification::where('user_id', $mentors[1]->user_id)->where('title', "Thandi's idea found a mentor")->exists());

        $this->actingAs($student)->get('/mentors/for-you')->assertInertia(fn (Assert $p) => $p->where('mentor.name', User::findOrFail($mentors[0]->user_id)->name)
            ->where('mentors.1.canApply', false));
        $this->actingAs($student)->post('/mentors/for-you/'.$mentors[1]->id)->assertSessionHasErrors('apply');
    }

    public function test_only_students_and_founders_use_it(): void
    {
        $mentor = $this->mentor(['energy'], ['funding']);
        $this->actingAs(User::findOrFail($mentor->user_id))->get('/mentors/for-you')->assertForbidden();
    }

    public function test_three_places_emails_on_no_and_lapse_and_closed_applications_are_labelled(): void
    {
        // S29 Up to three applications at a time; a no or a silent mentor frees a place, by email; a yes closes the rest.
        config(['mail.default' => 'array']);
        // Emails wait during quiet hours at night (South African time), so run this in the morning.
        $this->travelTo(now('Africa/Johannesburg')->setTime(10, 0));
        $mentors = collect(range(1, 5))->map(fn () => $this->mentor(['energy'], ['funding']));
        $student = $this->signUpStudent();
        foreach ($mentors->take(3) as $m) {
            $this->actingAs($student)->post(route('mentorship.for-you.apply', $m->id))->assertSessionHasNoErrors();
        }
        $this->actingAs($student)->post(route('mentorship.for-you.apply', $mentors[3]->id))->assertSessionHasErrors('apply');
        $this->actingAs($student)->get('/mentors/for-you')->assertInertia(fn (Assert $p) => $p->where('open', 3)->has('applications', 3)
            ->where('applications.0.daysLeft', MentorshipRequest::REPLY_DAYS));

        // A no: the student is emailed the reason, and a place frees up.
        $first = MentorshipRequest::where('mentor_id', $mentors[0]->user_id)->sole();
        $this->actingAs(User::findOrFail($mentors[0]->user_id))->post(route('mentorship.inbox.decide', $first),
            ['decision' => 'decline', 'reason' => 'not_my_sector', 'note' => 'I only mentor hardware for now.'])->assertSessionHasNoErrors();
        $notice = UserNotification::where('user_id', $student->id)->where('title', 'like', '%declined your application')->sole();
        $this->assertStringContainsString('Reason: Outside my sector or expertise. I only mentor hardware for now.', (string) $notice->body);
        $this->assertSame(['/mentors/for-you', 'Apply to another mentor'], [$notice->action_url, $notice->action_label]);
        $sent = collect(app('mailer')->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage());
        $this->assertTrue($sent->contains(fn ($m) => $m->getTo()[0]->getAddress() === 'thandi@mokoena.co.za' && str_contains((string) $m->getSubject(), 'declined your application')));
        $this->actingAs($student)->post(route('mentorship.for-you.apply', $mentors[3]->id))->assertSessionHasNoErrors();

        // A mentor who does not reply in 7 days: the application lapses and the place frees up.
        $silent = MentorshipRequest::where('mentor_id', $mentors[1]->user_id)->sole();
        $silent->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->artisan('mentorship:lapse-requests')->assertSuccessful();
        $this->assertSame(['lapsed', 'lapsed'], [$silent->fresh()?->status, $silent->fresh()?->closed_reason]);
        $this->actingAs($student)->get('/mentors/for-you')->assertInertia(fn (Assert $p) => $p->where('open', 2));

        // A yes closes the others, and those mentors see why in their inbox, with nothing to do.
        $yes = MentorshipRequest::where('mentor_id', $mentors[2]->user_id)->sole();
        $this->actingAs(User::findOrFail($mentors[2]->user_id))->post(route('mentorship.inbox.decide', $yes), ['decision' => 'accept'])->assertSessionHasNoErrors();
        $closed = MentorshipRequest::where('mentor_id', $mentors[3]->user_id)->sole();
        $this->assertSame(['withdrawn', 'matched'], [$closed->status, $closed->closed_reason]);
        $this->actingAs(User::findOrFail($mentors[3]->user_id))->get('/mentor/inbox')->assertInertia(fn (Assert $p) => $p
            ->has('requests', 0)->where('closed.0.reason', 'Team found another mentor'));
        $this->actingAs(User::findOrFail($mentors[3]->user_id))->post(route('mentorship.inbox.decide', $closed), ['decision' => 'accept'])->assertStatus(409);
    }

    public function test_the_first_page_after_sign_up_says_thank_you(): void
    {
        config(['app.test_one_time_code' => '123456']);
        $this->post('/register', [
            'name' => 'Thandi Mokoena', 'email' => 'thandi@mokoena.co.za', 'mobile' => '082 123 4567', 'date_of_birth' => now()->subYears(21)->toDateString(),
            'password' => 'password', 'password_confirmation' => 'password', 'roles' => ['innovator'], 'innovator_type' => 'community',
            'idea_summary' => 'Solar fridges that keep spaza shop stock cold during load-shedding.', 'industries' => ['energy'],
            'assistance' => ['product_testing', 'funding'], 'accept_terms' => true, 'accept_data' => true, ...self::aboutYou(),
        ])->assertSessionHasNoErrors();
        $this->post(route('identity.mobile.verify'), ['code' => '123456'])->assertSessionHasNoErrors();
        $this->post(route('identity.email-code.send'));
        $response = $this->post(route('identity.email-code.verify'), ['email_code' => '123456']);
        $response->assertSessionHas('status', 'welcome');
        $this->assertSame(route('mentorship.for-you'), $response->headers->get('Location'));
    }

    /** QA 23 Dec: a student sees the best-matching mentors on their home page right after sign-up and can apply there. */
    public function test_student_home_shows_matching_mentors_after_sign_up(): void
    {
        $match = $this->mentor(['energy'], ['funding']);
        $this->mentor(['retail'], []);
        $student = $this->signUpStudent();

        $this->actingAs($student)->get('/dashboard')->assertOk()
            ->assertInertia(fn ($page) => $page->has('mentorMatches.mentors', 2)
                ->where('mentorMatches.mentors.0.id', $match->id)->where('mentorMatches.mentors.0.canApply', true));

        $this->actingAs($student)->post(route('mentorship.for-you.apply', $match), ['pitch' => MentorMatches::pitch($student, MentorMatches::teamFor($student))])->assertSessionHasNoErrors();
        $this->actingAs($student)->get('/dashboard')->assertInertia(fn ($page) => $page->where('mentorMatches.mentors.0.status', 'open'));
    }

    /** QA 23 Dec: a mentor who finished every lesson but has no certificate gets it, and is listed. */
    public function test_missing_mentor_certificate_is_issued_when_every_lesson_is_done(): void
    {
        $profile = $this->mentor(['energy'], []);
        $mentor = $profile->user;
        Certificate::where('user_id', $mentor->id)->delete();
        $this->assertFalse(MentorVetting::listed()->whereKey($profile->id)->exists());

        foreach (Course::where('slug', 'mentor-onboarding')->firstOrFail()->lessons as $lesson) {
            LessonProgress::create(['user_id' => $mentor->id, 'lesson_id' => $lesson->id, 'completed_at' => now()]);
        }
        $this->assertSame([], MentorVetting::toBeShown($mentor));
        $this->assertTrue(MentorVetting::listed()->whereKey($profile->id)->exists());
    }

    /** QA 23 Dec: a mentor's question shows on Mentors for you with an answer box; answering sends it back to the mentor. */
    public function test_student_answers_mentor_question_on_mentors_for_you(): void
    {
        $match = $this->mentor(['energy'], ['funding']);
        $student = $this->signUpStudent();
        $team = MentorMatches::teamFor($student) ?? MentorMatches::soloTeam($student, $student->profile);
        $this->actingAs($student)->post(route('mentorship.for-you.apply', $match), ['pitch' => MentorMatches::pitch($student, $team)])->assertSessionHasNoErrors();
        $request = MentorshipRequest::where('mentor_id', $match->user_id)->firstOrFail();
        $request->update(['status' => 'question', 'question' => 'How many customers have you spoken to?']);

        $this->actingAs($student)->get(route('mentorship.for-you'))
            ->assertInertia(fn ($page) => $page->where('applications.0.status', 'question')->where('applications.0.question', 'How many customers have you spoken to?'));
        $this->actingAs($student)->post(route('mentorship.requests.answer', $request), ['answer' => 'Twelve spaza owners so far.'])->assertRedirect();
        $this->assertSame('open', $request->fresh()->status);
    }

    /** S36 A mentor's question is the student's first inbox item, on Home's "Do this now", the Inbox page and the tab count; the mentor sees the answer. */
    public function test_action_inbox_for_student_and_mentor(): void
    {
        $match = $this->mentor(['energy'], ['funding']);
        $student = $this->signUpStudent();
        $team = MentorMatches::teamFor($student) ?? MentorMatches::soloTeam($student, $student->profile);
        $this->actingAs($student)->post(route('mentorship.for-you.apply', $match), ['pitch' => MentorMatches::pitch($student, $team)])->assertSessionHasNoErrors();
        $request = MentorshipRequest::where('mentor_id', $match->user_id)->firstOrFail();

        $this->assertSame(['request-'.$request->id], array_column(ActionInbox::for($match->user, 'mentor'), 'key'));
        $request->update(['status' => 'question', 'question' => 'How many customers have you spoken to?']);
        $this->assertSame([], ActionInbox::for($match->user, 'mentor'));

        $this->actingAs($student)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('now.key', 'question-'.$request->id)->where('now.href', '/mentors/applications/'.$request->id)
            ->where('nav.counts./inbox', 1));
        $this->actingAs($student)->get('/inbox')->assertOk()->assertInertia(fn (Assert $page) => $page->component('inbox')->has('items', 1)
            ->where('items.0.detail', 'How many customers have you spoken to?'));
        $this->actingAs($student)->get('/me')->assertOk()->assertInertia(fn (Assert $page) => $page->component('me')->where('roleLabel', 'Learner'));
    }

    /** S37 The application as a conversation for the team (with answer box) and the mentor; the journey on home. */
    public function test_application_conversation_and_journey(): void
    {
        $match = $this->mentor(['energy'], ['funding']);
        $student = $this->signUpStudent();
        $team = MentorMatches::teamFor($student) ?? MentorMatches::soloTeam($student, $student->profile);
        $this->actingAs($student)->post(route('mentorship.for-you.apply', $match), ['pitch' => MentorMatches::pitch($student, $team)]);
        $request = MentorshipRequest::where('mentor_id', $match->user_id)->firstOrFail();
        $this->actingAs($match->user)->post(route('mentorship.inbox.decide', $request), ['decision' => 'question', 'note' => 'How many customers so far?'])->assertRedirect();

        $this->assertDatabaseHas('user_notifications', ['user_id' => $student->id, 'action_url' => '/mentors/applications/'.$request->id]);
        $this->actingAs($student)->get('/mentors/applications/'.$request->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('mentorship/application')->where('stage', 1)->where('request.canAnswer', true)
            ->where('entries.1.label', 'Question for you')->where('entries.1.waiting', true));
        $this->actingAs($student)->post(route('mentorship.requests.answer', $request), ['answer' => 'Twelve spaza owners.']);
        $this->actingAs($match->user)->get('/mentor/inbox/'.$request->id)->assertInertia(fn (Assert $page) => $page
            ->where('stage', 2)->where('entries.2.text', 'Twelve spaza owners.')->where('entries.2.waiting', true));

        $other = User::factory()->create();
        $this->actingAs($other)->get('/mentors/applications/'.$request->id)->assertForbidden();

        $this->actingAs($student)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('journey.steps.3', 'Mentor')->where('journey.current', 1)->where('yourMentor', null));
        $this->actingAs($match->user)->post(route('mentorship.inbox.decide', $request), ['decision' => 'accept']);
        $this->actingAs($student)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('yourMentor.name', $match->user->name));
        $this->actingAs($student)->get('/mentors/for-you')->assertInertia(fn (Assert $page) => $page->where('mentor.userId', $match->user_id));
    }

    /** S37 When a mentor is first listed they are told, and students in that industry without a mentor are told once. */
    public function test_new_listing_is_announced_once(): void
    {
        $student = $this->signUpStudent();
        $profile = $this->mentor(['energy'], []);
        $profile->update(['listed_announced_at' => null]);
        MentorVetting::announceIfListed($profile->user);
        MentorVetting::announceIfListed($profile->user);

        $this->assertSame(1, UserNotification::where('user_id', $profile->user_id)->where('title', 'Students can now see you')->count());
        $this->assertSame(1, UserNotification::where('user_id', $student->id)->where('title', 'like', 'A mentor in your industry joined%')->count());
    }
}
