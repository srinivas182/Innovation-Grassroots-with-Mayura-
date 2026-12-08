<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\CohortParticipant;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\Programme;
use App\Modules\Platform\Api\Models\DeviceToken;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AppTestingTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_invite_the_pilot_cohort_and_see_who_is_testing(): void
    {
        $this->seed(RolesSeeder::class);
        $admin = User::factory()->create(['name' => 'Admin Ann', 'mobile_verified_at' => now()]);
        $admin->assignRole('admin');
        $org = Organisation::create(['name' => 'Limpopo Hub', 'slug' => 'limpopo-hub', 'type' => OrganisationType::CommunityHub]);
        $programme = Programme::create(['organisation_id' => $org->id, 'name' => 'Accelerate', 'slug' => 'accelerate']);
        $pilot = Cohort::create(['programme_id' => $programme->id, 'name' => 'Pilot 2027', 'invite_code' => 'PILOT001', 'is_pilot' => true]);
        $other = Cohort::create(['programme_id' => $programme->id, 'name' => 'Later', 'invite_code' => 'LATER001']);
        $tester = User::factory()->create(['name' => 'Thandi Pilot', 'mobile_verified_at' => now()]);
        $outsider = User::factory()->create(['mobile_verified_at' => now()]);
        CohortParticipant::create(['cohort_id' => $pilot->id, 'user_id' => $tester->id, 'name' => 'Thandi Pilot', 'status' => 'joined']);
        CohortParticipant::create(['cohort_id' => $other->id, 'user_id' => $outsider->id, 'name' => 'Not pilot', 'status' => 'joined']);

        $this->actingAs($tester)->get('/admin/app-testing')->assertForbidden();
        $this->actingAs($admin)->post('/admin/app-testing/invite')->assertSessionHasErrors('testflight');
        $this->actingAs($admin)->put('/admin/app-testing', ['testflight' => 'https://evil.example/join/x'])->assertSessionHasErrors('testflight');
        $this->actingAs($admin)->put('/admin/app-testing', ['testflight' => 'https://testflight.apple.com/join/AbC123', 'play' => 'https://play.google.com/apps/testing/za.co.grassrootsenterprise.app', 'note' => 'Try a course offline.'])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post('/admin/app-testing/invite')->assertSessionHas('status', '2 invited');
        $this->assertDatabaseHas('user_notifications', ['user_id' => $tester->id, 'title' => 'Help us test the Grassroots Enterprise app', 'action_url' => '/app']);
        $this->assertDatabaseMissing('user_notifications', ['user_id' => $outsider->id, 'title' => 'Help us test the Grassroots Enterprise app']);
        $this->actingAs($admin)->post('/admin/app-testing/invite')->assertSessionHas('status', '0 invited');

        DeviceToken::issue($tester, 'iPhone', 'ios', '1.0.0', null);
        $this->actingAs($admin)->get('/admin/app-testing')->assertInertia(fn (Assert $page) => $page->component('admin/app-testing')
            ->where('phones.ios', 1)->where('phones.versions', ['1.0.0' => 1])->where('pilotPeople', 1)->has('testers', 2));
        $this->actingAs($tester)->get('/app')->assertInertia(fn (Assert $page) => $page->where('invited', true)->where('links.testflight', 'https://testflight.apple.com/join/AbC123'));
        $this->actingAs($outsider)->get('/app')->assertInertia(fn (Assert $page) => $page->where('links', null));
    }
}
