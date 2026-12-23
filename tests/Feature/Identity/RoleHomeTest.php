<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Home\Home;
use Database\Seeders\DemoShowcaseSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** S21 Role home pages, the role menu context and top-bar search. */
class RoleHomeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_every_role_gets_a_home_even_with_no_data(): void
    {
        foreach (array_keys(Home::LABELS) as $role) {
            $user = User::factory()->create(['date_of_birth' => now()->subYears(30)->toDateString(), 'active_role' => $role]);
            $user->assignRole($role);

            $this->actingAs($user)->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page->component('dashboard')
                ->where('home.role', $role)->where('home.roleLabel', Home::LABELS[$role])
                ->has('home.hero.greeting')->has('home.kpis')->has('home.rows')->has('home.attention')->has('home.activity')
                ->where('nav.role', $role));
        }
    }

    public function test_a_stale_active_role_falls_back_to_a_role_the_person_holds(): void
    {
        $user = User::factory()->create(['active_role' => 'investor']);
        $user->assignRole('mentor');
        $user->assignRole('student');

        $this->assertSame('mentor', Home::roleFor($user));
    }

    public function test_demo_homes_tell_a_story_and_switching_role_changes_the_home(): void
    {
        $this->seed(DemoShowcaseSeeder::class);
        $investor = User::where('email', 'investor@demo.grassroots.test')->firstOrFail();
        $this->actingAs($investor)->get('/dashboard')->assertInertia(fn ($page) => $page->where('home.role', 'investor')
            ->where('home.kpis.0.value', 'R100 000')->where('home.rows.1.panels.0.type', 'cards')
            ->where('home.activity', fn ($a) => count($a) === 3));

        $mentor = User::where('email', 'mentor@demo.grassroots.test')->firstOrFail();
        $this->actingAs($mentor)->get('/dashboard')->assertInertia(fn ($page) => $page->where('home.role', 'mentor')
            ->where('home.rows.0.panels.0.type', 'sessions')->where('home.rows.0.panels.0.items', fn ($i) => count($i) >= 1)
            ->where('home.rows.1.panels.0.rows.0.name', 'Lima Water team'));

        $founder = User::where('email', 'founder@demo.grassroots.test')->firstOrFail();
        $this->actingAs($founder)->get('/dashboard')->assertInertia(fn ($page) => $page->where('home.role', 'founder')
            ->where('home.hero.title', 'Kasi Solar')->where('home.rows.0.panels.0.steps', fn ($s) => count($s) === 7)
            ->where('nav.venture.slug', 'demo-kasi-solar'));

        // A person with two roles switches, and the home follows.
        $founder->assignRole('investor');
        $this->actingAs($founder)->patch('/settings/roles', ['active_role' => 'investor'])->assertRedirect();
        $this->actingAs($founder->fresh())->get('/dashboard')->assertInertia(fn ($page) => $page->where('home.role', 'investor')
            ->where('nav.roles', fn ($r) => collect($r)->pluck('value')->contains('founder')));

        $admin = User::where('email', 'admin@demo.grassroots.test')->firstOrFail();
        $this->actingAs($admin)->get('/dashboard')->assertInertia(fn ($page) => $page->where('home.role', 'admin')
            ->where('home.attention.0.title', fn ($t) => (bool) preg_match('/^Safeguarding #\d+ \(involves a minor\)$/', $t))->where('nav.counts./admin/cases', 3));
    }

    public function test_search_finds_only_what_the_person_may_open(): void
    {
        $this->seed(DemoShowcaseSeeder::class);
        $investor = User::where('email', 'investor@demo.grassroots.test')->firstOrFail();
        $learner = User::where('email', 'learner@demo.grassroots.test')->firstOrFail();

        $this->actingAs($investor)->getJson('/search?q=Kasi')->assertOk()->assertJsonFragment(['title' => 'Kasi Solar', 'href' => '/investor/pitches/demo-kasi-solar']);
        // Learners cannot open pitches, so listed ventures are not offered to them.
        $this->actingAs($learner)->getJson('/search?q=Kasi')->assertOk()->assertJsonMissing(['title' => 'Kasi Solar']);
        $this->actingAs($learner)->getJson('/search?q=pitching')->assertOk()->assertJsonFragment(['group' => 'Courses']);
        $this->actingAs($learner)->getJson('/search?q=Borehole')->assertOk()->assertJsonFragment(['href' => '/idea-teams']);
        $this->actingAs($learner)->getJson('/search?q=a')->assertStatus(422);
        auth()->logout();
        $this->getJson('/search?q=Kasi')->assertUnauthorized();
    }

    /** S38 Investors get their journey; founders see what waits for them first; HQ's first item is safeguarding. */
    public function test_demo_journeys_and_do_this_now(): void
    {
        $this->seed(DemoShowcaseSeeder::class);
        $investor = User::where('email', 'investor@demo.grassroots.test')->firstOrFail();
        $this->actingAs($investor)->get('/dashboard')->assertInertia(fn ($page) => $page
            ->where('journey.steps', ['Set up', 'Verified', 'Readiness', 'Invest', 'Portfolio']));
        $founder = User::where('email', 'founder@demo.grassroots.test')->firstOrFail();
        $this->actingAs($founder)->get('/dashboard')->assertInertia(fn ($page) => $page->where('journey', null));
        $admin = User::where('email', 'admin@demo.grassroots.test')->firstOrFail();
        $this->actingAs($admin)->get('/dashboard')->assertInertia(fn ($page) => $page->where('now.action', 'Open case'));
        $this->actingAs($admin)->get('/inbox')->assertInertia(fn ($page) => $page->where('items', fn ($i) => count($i) >= 3));
        // S39 Support organisations and corporates get their programme journey.
        $partner = User::where('email', 'partner@demo.grassroots.test')->firstOrFail();
        $this->actingAs($partner)->get('/dashboard')->assertInertia(fn ($page) => $page->where('journey.steps', ['Set up', 'Verified', 'Mentors', 'Cohort', 'Impact']));
        $corporate = User::where('email', 'corporate@demo.grassroots.test')->firstOrFail();
        $this->actingAs($corporate)->get('/dashboard')->assertInertia(fn ($page) => $page->where('journey.steps.4', 'ESD spend'));
    }

    /** S40 Campus ambassadors, service providers and idea buyers get their journeys; guardians see what needs them first. */
    public function test_other_roles_journeys(): void
    {
        $this->seed(DemoShowcaseSeeder::class);
        foreach (['ambassador' => 'Chapter', 'provider' => 'Profile', 'buyer' => 'Interests'] as $who => $first) {
            $user = User::where('email', $who.'@demo.grassroots.test')->firstOrFail();
            $this->actingAs($user)->get('/dashboard')->assertInertia(fn ($page) => $page->where('journey.steps.0', $first));
        }
        $guardian = User::where('email', 'guardian@demo.grassroots.test')->firstOrFail();
        $this->actingAs($guardian)->get('/inbox')->assertInertia(fn ($page) => $page->has('items', 1));
    }
}
