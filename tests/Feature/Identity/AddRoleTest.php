<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AddRoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_a_learner_can_add_the_mentor_role_and_lands_on_the_application(): void
    {
        $user = User::factory()->create(['date_of_birth' => now()->subYears(30)->toDateString()]);
        $user->assignRole('student');

        $this->actingAs($user)->get('/settings/roles')
            ->assertInertia(fn ($page) => $page->where('addable', fn ($a) => collect($a)->pluck('value')->contains('mentor')
                && ! collect($a)->pluck('value')->contains('admin') && ! collect($a)->pluck('value')->contains('moderator')));

        $this->actingAs($user)->post(route('identity.settings.roles.add'), ['role' => 'mentor'])->assertRedirect(route('mentorship.apply'));
        $this->assertTrue($user->fresh()->hasRole('mentor'));
        $this->assertSame('mentor', $user->fresh()->active_role);
        $this->assertDatabaseHas('audit_events', ['action' => 'settings.role_added']);
    }

    public function test_staff_roles_cannot_be_added_this_way(): void
    {
        $user = User::factory()->create(['date_of_birth' => now()->subYears(30)->toDateString()]);
        $user->assignRole('student');

        $this->actingAs($user)->post(route('identity.settings.roles.add'), ['role' => 'admin'])->assertSessionHasErrors('role');
        $this->actingAs($user)->post(route('identity.settings.roles.add'), ['role' => 'moderator'])->assertSessionHasErrors('role');
        $this->assertFalse($user->fresh()->hasRole('admin'));
    }

    public function test_under_18s_may_add_only_student_and_founder(): void
    {
        $teen = User::factory()->create(['date_of_birth' => now()->subYears(16)->toDateString()]);
        $teen->assignRole('student');

        $this->actingAs($teen)->post(route('identity.settings.roles.add'), ['role' => 'mentor'])->assertSessionHasErrors('role');
        $this->actingAs($teen)->post(route('identity.settings.roles.add'), ['role' => 'innovator'])->assertRedirect(route('dashboard'));
        $this->assertTrue($teen->fresh()->hasRole('founder'));
    }

    public function test_the_mentor_application_sends_people_without_the_role_to_settings(): void
    {
        $user = User::factory()->create();
        $user->assignRole('student');

        $this->actingAs($user)->get('/mentor/apply')->assertRedirect(route('identity.settings.roles'));
    }
}
