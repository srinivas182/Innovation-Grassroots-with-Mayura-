<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Platform\Api\Models\DeviceToken;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->user = User::factory()->create(['name' => 'Thandi Mokoena', 'email' => 'thandi@example.com', 'password' => bcrypt('secret-password'), 'mobile_verified_at' => now()]);
        $this->user->assignRole('investor');
    }

    private function signIn(): string
    {
        return (string) $this->postJson('/api/v1/auth/token', ['email' => 'thandi@example.com', 'password' => 'secret-password', 'device_name' => 'Thandi\'s Galaxy', 'platform' => 'android'],
            ['X-App-Version' => '1.0.0'])->assertCreated()->json('token');
    }

    public function test_a_phone_signs_in_with_a_hashed_token_and_signs_out(): void
    {
        $this->getJson('/api/v1/config')->assertOk()->assertJsonPath('minimumVersion', '1.0.0');
        $this->postJson('/api/v1/auth/token', ['email' => 'thandi@example.com', 'password' => 'wrong', 'device_name' => 'x', 'platform' => 'android'])->assertJsonValidationErrors('email');
        $token = $this->signIn();
        $this->assertDatabaseMissing('device_tokens', ['token_hash' => $token]);
        $this->assertSame(hash('sha256', $token), DeviceToken::firstOrFail()->token_hash);

        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('reason', 'signed_out');
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])->assertOk()
            ->assertJsonPath('name', 'Thandi Mokoena')->assertJsonPath('homes', ['learner', 'investor'])->assertJsonPath('summary.investor.openVotes', 0);

        $this->deleteJson('/api/v1/auth/token', [], ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
        $this->assertDatabaseHas('audit_events', ['action' => 'mobile.signed_in']);
    }

    public function test_the_same_lock_out_and_account_checks_as_the_website(): void
    {
        foreach (range(1, 5) as $i) {
            $this->postJson('/api/v1/auth/token', ['email' => 'thandi@example.com', 'password' => 'wrong', 'device_name' => 'x', 'platform' => 'ios']);
        }
        $this->postJson('/api/v1/auth/token', ['email' => 'thandi@example.com', 'password' => 'secret-password', 'device_name' => 'x', 'platform' => 'ios'])
            ->assertJsonValidationErrors('email');
        $this->travel(2)->minutes();

        $token = $this->signIn();
        $this->user->update(['mobile_verified_at' => null]);
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])->assertForbidden()->assertJsonPath('reason', 'mobile_unverified');
        $this->user->forceFill(['mobile_verified_at' => now(), 'status' => AccountStatus::Suspended])->save();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])->assertForbidden()->assertJsonPath('reason', 'suspended');
    }

    public function test_tokens_lapse_after_90_idle_days_and_old_apps_must_update(): void
    {
        $token = $this->signIn();
        config(['mobile.minimum_version' => '1.2.0']);
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token, 'X-App-Version' => '1.1.9'])->assertStatus(426)->assertJsonPath('reason', 'update_required');
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token, 'X-App-Version' => '1.2.0'])->assertOk();
        $this->travel(91)->days();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }

    public function test_the_app_opens_the_website_signed_in_once(): void
    {
        $token = $this->signIn();
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->postJson('/api/v1/handoff', ['path' => 'https://evil.example/x'], $headers)->assertJsonValidationErrors('path');
        $this->postJson('/api/v1/handoff', ['path' => '//evil.example'], $headers)->assertJsonValidationErrors('path');
        $url = (string) $this->postJson('/api/v1/handoff', ['path' => '/investor/fica'], $headers)->assertOk()->json('url');
        $path = (string) parse_url($url, PHP_URL_PATH);

        $this->get($path)->assertRedirect('/investor/fica');
        $this->assertAuthenticatedAs($this->user);
        auth()->guard('web')->logout();
        $this->get($path)->assertRedirect('/login');
        $this->assertGuest();

        $url = (string) $this->postJson('/api/v1/handoff', ['path' => '/investor/fica'], $headers)->json('url');
        $this->travel(2)->minutes();
        $this->get((string) parse_url($url, PHP_URL_PATH))->assertRedirect('/login');
    }

    public function test_people_see_and_sign_out_their_phones_on_the_website(): void
    {
        $token = $this->signIn();
        $device = DeviceToken::firstOrFail();
        $this->actingAs($this->user)->get('/settings/devices')->assertInertia(fn (Assert $page) => $page->component('settings/devices')->where('devices.0.name', 'Thandi\'s Galaxy')->where('devices.0.platform', 'Android'));
        $other = User::factory()->create(['mobile_verified_at' => now()]);
        $this->actingAs($other)->delete('/settings/devices/'.$device->id)->assertNotFound();
        $this->actingAs($this->user)->delete('/settings/devices/'.$device->id)->assertRedirect();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }
}
