<?php

namespace Tests\Feature\Foundation;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_every_role(): void
    {
        $this->seed(RolesSeeder::class);

        foreach (Role::cases() as $role) {
            $this->assertDatabaseHas('roles', ['name' => $role->value, 'guard_name' => 'web']);
        }
    }

    public function test_one_person_can_hold_several_roles(): void
    {
        $this->seed(RolesSeeder::class);
        $user = User::factory()->create();

        $user->assignRole(Role::Investor->value, Role::Mentor->value);

        $this->assertTrue($user->hasRole(Role::Investor->value));
        $this->assertTrue($user->hasRole(Role::Mentor->value));
        $this->assertFalse($user->hasRole(Role::Admin->value));
    }

    public function test_staff_and_supporting_roles_are_not_self_service(): void
    {
        $selfService = array_filter(Role::cases(), fn (Role $r): bool => $r->isSelfService());

        $this->assertCount(8, $selfService);
        $this->assertFalse(Role::Admin->isSelfService());
        $this->assertTrue(Role::Guardian->isSupporting());
    }
}
