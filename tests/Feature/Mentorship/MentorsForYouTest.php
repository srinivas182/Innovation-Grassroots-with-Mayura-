<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Identity\Models\Profile;
use App\Modules\Identity\Support\Consents;
use App\Modules\Learning\Actions\IssueCertificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\Team;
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
            'name' => 'Thandi Mokoena', 'email' => 'thandi@example.com', 'mobile' => '082 123 4567', 'date_of_birth' => now()->subYears(21)->toDateString(),
            'password' => 'password', 'password_confirmation' => 'password', 'roles' => ['innovator'], 'innovator_type' => 'community',
            'idea_summary' => 'Solar fridges that keep spaza shop stock cold during load-shedding.', 'industries' => ['energy'],
            'assistance' => ['product_testing', 'funding'], 'accept_terms' => true, 'accept_data' => true, ...self::aboutYou(),
        ])->assertSessionHasNoErrors();
        $user = User::where('email', 'thandi@example.com')->firstOrFail();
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
}
