<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Models\GuardianConsent;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** S41c Three welcome screens once per role, and a journey per child for guardians. */
class WelcomeAndJourneysTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_the_welcome_shows_once_per_role(): void
    {
        $user = User::factory()->create();
        $user->assignRole('student');
        $user->assignRole('mentor');
        $user->forceFill(['active_role' => 'student'])->save();

        $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->has('welcome', 3)->where('welcome.0.title', 'Learn, team up, get a mentor'));
        $this->actingAs($user)->post('/dashboard/welcome-seen')->assertRedirect();
        $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('welcome', null));

        // Switching to another role shows that role's welcome.
        $user->forceFill(['active_role' => 'mentor'])->save();
        $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('welcome.0.title', 'Thank you for mentoring'));
    }

    public function test_a_guardian_sees_a_journey_for_each_child(): void
    {
        $guardian = User::factory()->create(['mobile' => '+27835551234']);
        $guardian->assignRole('guardian');
        $child = User::factory()->create(['name' => 'Lerato Dube', 'date_of_birth' => now()->subYears(15)]);
        $child->assignRole('student');
        GuardianConsent::create(['minor_id' => $child->id, 'guardian_name' => 'Nomsa Dube', 'guardian_mobile' => '+27835551234', 'relationship' => 'mother',
            'token_hash' => hash('sha256', 'x'), 'status' => GuardianConsent::CONSENTED, 'invited_at' => now(), 'consented_at' => now()]);
        $team = Team::create(['name' => 'Kids Co', 'slug' => 'kids-co', 'created_by' => $child->id, 'invite_code' => 'KIDS01']);
        $team->members()->attach($child->id, ['role' => 'lead', 'joined_at' => now()]);

        $this->actingAs($guardian)->get('/dashboard')->assertInertia(fn (Assert $p) => $p
            ->where('childJourneys.0.title', 'Lerato’s journey')->where('childJourneys.0.current', 1));

        $mentor = User::factory()->create();
        Mentorship::create(['team_id' => $team->id, 'mentor_id' => $mentor->id, 'started_at' => now()]);
        $this->actingAs($guardian)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('childJourneys.0.current', 1)->has('childJourneys', 1));
    }
}
