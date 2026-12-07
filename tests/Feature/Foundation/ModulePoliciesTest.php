<?php

namespace Tests\Feature\Foundation;

use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Policies\OrganisationPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class ModulePoliciesTest extends TestCase
{
    use RefreshDatabase;

    public function test_module_policies_are_found_automatically(): void
    {
        $this->assertInstanceOf(OrganisationPolicy::class, Gate::getPolicyFor(Organisation::class));
    }

    public function test_only_organisation_admins_can_update_it(): void
    {
        $org = Organisation::create(['name' => 'Hub', 'slug' => 'hub', 'type' => OrganisationType::CommunityHub]);
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $org->members()->attach($admin->id, ['role' => 'admin']);
        $org->members()->attach($member->id, ['role' => 'member']);

        $this->assertTrue($admin->can('update', $org));
        $this->assertFalse($member->can('update', $org));
    }
}
