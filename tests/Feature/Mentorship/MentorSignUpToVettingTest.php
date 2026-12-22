<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Identity\Models\OneTimeCode;
use App\Modules\Identity\Support\Consents;
use App\Modules\Platform\Models\UserNotification;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SignUpDetails;
use Tests\TestCase;

/** S25 Part D A mentor who signs up goes straight to a pre-filled application and HQ sees them even before they apply. */
class MentorSignUpToVettingTest extends TestCase
{
    use RefreshDatabase;
    use SignUpDetails;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function signUpMentor(array $extra = []): User
    {
        $this->post('/register', [
            'name' => 'Sipho Ndlovu', 'email' => 'sipho@example.com', 'mobile' => '082 765 4321', 'date_of_birth' => now()->subYears(45)->toDateString(),
            'password' => 'password', 'password_confirmation' => 'password', 'roles' => ['mentor'], 'industries' => ['energy', 'finance'],
            'assistance' => ['funding', 'business_model'], 'accept_terms' => true, 'accept_data' => true, ...self::aboutYou(), ...$extra,
        ])->assertSessionHasNoErrors();

        return User::where('email', 'sipho@example.com')->firstOrFail();
    }

    public function test_a_new_mentor_lands_on_a_prefilled_application_and_hq_can_remind_them(): void
    {
        $mentor = $this->signUpMentor();
        OneTimeCode::where('user_id', $mentor->id)->update(['code_hash' => Hash::make('123456')]);
        // S26 Part A Phone first, then email; only then does the mentor move on.
        $this->actingAs($mentor)->post(route('identity.mobile.verify'), ['code' => '123456'])->assertRedirect(route('identity.mobile.show'));
        $this->actingAs($mentor)->get('/dashboard')->assertRedirect(route('identity.mobile.show'));
        $this->actingAs($mentor)->post(route('identity.email-code.verify'), ['email_code' => '654321'])->assertSessionHasErrors('email_code');
        // S26 Part B Then the Verified member check, where the mentor application is one of the steps.
        $this->actingAs($mentor)->post(route('identity.email-code.verify'), ['email_code' => '123456'])->assertRedirect(route('identity.trust.show'));
        $this->assertNotNull($mentor->fresh()?->email_verified_at);

        $this->actingAs($mentor)->get('/mentor/apply')->assertInertia(fn (Assert $p) => $p->component('mentorship/apply')
            ->where('prefill.sectors', ['energy', 'finance'])->where('prefill.expertise', ['Funding and investor readiness', 'Business model and planning'])->where('abroad', false));

        $staff = User::factory()->create();
        $staff->assignRole('moderator');
        $this->actingAs($staff)->get('/admin/mentors')->assertInertia(fn (Assert $p) => $p->has('queue', 0)->where('notApplied.0.name', 'Sipho Ndlovu'));
        $this->actingAs($staff)->post(route('mentorship.admin.remind', $mentor))->assertSessionHasNoErrors();
        $this->assertTrue(UserNotification::where('user_id', $mentor->id)->where('title', 'Finish your mentor application')->exists());
        $this->actingAs($staff)->get('/admin/mentors')->assertInertia(fn (Assert $p) => $p->where('notApplied.0.reminded', now()->format('j M Y')));

        Consents::set($mentor, Consents::conductPurpose('mentor'), true);
        $this->actingAs($mentor)->post('/mentor/apply', [
            'motivation' => str_repeat('I want to help young founders grow. ', 3), 'experience' => str_repeat('Twenty years in energy finance. ', 3),
            'years_experience' => 20, 'expertise' => ['Funding'], 'sectors' => ['energy'], 'background_consent' => true,
            'references' => [['name' => 'A', 'relationship' => 'Colleague', 'mobile' => '0831112222'], ['name' => 'B', 'relationship' => 'Client', 'mobile' => '0831113333']],
        ])->assertSessionHasNoErrors();
        $this->actingAs($staff)->get('/admin/mentors')->assertInertia(fn (Assert $p) => $p->has('queue', 1)->has('notApplied', 0));
        $this->actingAs($staff)->post(route('mentorship.admin.remind', $mentor))->assertNotFound();
    }

    public function test_mentors_sign_up_from_south_africa_only(): void
    {
        // S28 Only investors may live abroad.
        $this->post('/register', [
            'name' => 'Sipho Ndlovu', 'email' => 'sipho@example.com', 'date_of_birth' => now()->subYears(45)->toDateString(),
            'password' => 'password', 'password_confirmation' => 'password', 'roles' => ['mentor'], 'industries' => ['energy'],
            'assistance' => ['funding'], 'accept_terms' => true, 'accept_data' => true, ...self::aboutYou(), 'country' => 'GB', 'region' => 'England', 'city' => 'London', 'street' => '1 Strand', 'postal_code' => 'WC2N 5HR',
            'mobile' => '+44 7700 900123', 'province' => '', 'municipality_code' => '', 'suburb' => ''])->assertSessionHasErrors(['province', 'municipality_code', 'mobile']);
        $this->assertGuest();
    }
}
