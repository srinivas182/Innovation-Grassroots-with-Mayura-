<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Models\Profile;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function person(string ...$roles): User
    {
        $user = User::factory()->create(['active_role' => $roles[0]]);
        $user->assignRole($roles);

        return $user;
    }

    public function test_the_dashboard_points_to_the_profile_first(): void
    {
        $user = $this->person('student');

        $this->actingAs($user)->get('/dashboard')->assertOk()
            ->assertInertia(fn ($page) => $page->component('dashboard')->where('nextStep.title', 'Complete your profile')->where('profileProgress', 0));
    }

    public function test_the_wizard_saves_each_step_and_can_be_resumed(): void
    {
        $user = $this->person('mentor', 'student');

        $this->actingAs($user)->patch(route('identity.profile.update', 'basics'), [
            'headline' => 'Retail founder turned mentor',
            'province' => 'gauteng',
            'languages' => ['English', 'isiZulu'],
        ])->assertRedirect(route('identity.profile.show', ['step' => 'role']));

        $this->actingAs($user)->get(route('identity.profile.show'))
            ->assertInertia(fn ($page) => $page->where('step', 'role')->where('completedSteps', ['basics'])
                ->where('roleFields', ['interests', 'skills', 'expertise', 'sectors']));

        $this->actingAs($user)->patch(route('identity.profile.update', 'role'), [
            'expertise' => ['Pricing'],
            'sectors' => ['retail'],
            'interests' => ['Fintech'],
        ])->assertRedirect(route('dashboard'));

        $profile = Profile::where('user_id', $user->id)->firstOrFail();
        $this->assertNotNull($profile->completed_at);
        $this->assertSame(['retail'], $profile->sectors);

        $this->actingAs($user)->get('/dashboard')
            ->assertInertia(fn ($page) => $page->where('nextStep.href', '/verify-identity')->where('profileProgress', 100));
    }

    public function test_role_step_validates_only_the_persons_fields(): void
    {
        $user = $this->person('organisation_admin');

        $this->actingAs($user)->patch(route('identity.profile.update', 'role'), [])
            ->assertSessionHasErrors(['organisation_type', 'organisation_name'])
            ->assertSessionDoesntHaveErrors(['expertise', 'sectors']);
    }

    public function test_province_must_be_south_african(): void
    {
        $user = $this->person('student');

        $this->actingAs($user)->patch(route('identity.profile.update', 'basics'), [
            'headline' => 'x', 'province' => 'texas', 'languages' => ['English'],
        ])->assertSessionHasErrors('province');
    }

    public function test_people_can_switch_only_to_roles_they_hold(): void
    {
        $user = $this->person('student', 'founder');

        $this->actingAs($user)->patch(route('identity.settings.roles.update'), ['active_role' => 'founder'])->assertSessionHasNoErrors();
        $this->assertSame('founder', $user->fresh()->active_role);
        $this->assertDatabaseHas('audit_events', ['action' => 'settings.role_switched']);

        $this->actingAs($user)->patch(route('identity.settings.roles.update'), ['active_role' => 'investor'])->assertSessionHasErrors('active_role');
    }

    public function test_settings_pages_render(): void
    {
        $user = $this->person('founder');

        foreach (['settings.roles' => 'settings/roles', 'settings.security' => 'settings/security', 'settings.privacy' => 'settings/privacy', 'settings.billing' => 'settings/billing'] as $route => $component) {
            $this->actingAs($user)->get(route('identity.'.$route))->assertOk()->assertInertia(fn ($page) => $page->component($component));
        }
    }

    public function test_people_can_download_their_own_data(): void
    {
        $user = $this->person('student');

        $response = $this->actingAs($user)->get(route('identity.settings.privacy.download'));
        $response->assertOk()->assertDownload();

        $data = json_decode($response->streamedContent(), true);
        $this->assertSame($user->email, $data['account']['email']);
        $this->assertSame(['student'], $data['roles']);
        $this->assertArrayNotHasKey('password', $data['account']);
        $this->assertDatabaseHas('audit_events', ['action' => 'privacy.data_downloaded']);
    }

    public function test_signing_out_other_devices_needs_the_password(): void
    {
        $user = $this->person('student');

        $this->actingAs($user)->delete(route('identity.settings.sessions.destroy'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->actingAs($user)->delete(route('identity.settings.sessions.destroy'), ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_events', ['action' => 'settings.other_sessions_ended']);
    }

    public function test_low_data_mode_can_be_switched_on(): void
    {
        $user = $this->person('student');

        $this->actingAs($user)->patch(route('identity.settings.preferences'), ['low_data_mode' => true])->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->low_data_mode);
    }
}
