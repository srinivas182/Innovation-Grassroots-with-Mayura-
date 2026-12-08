<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Modules\Platform\Api\Models\DeviceToken;
use App\Modules\Platform\Models\SafeguardingCase;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_ask_to_delete_their_account_from_the_app(): void
    {
        $this->seed(RolesSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $user = User::factory()->create(['password' => bcrypt('secret-password'), 'mobile_verified_at' => now()]);
        [$device, $plain] = DeviceToken::issue($user, 'Phone', 'ios', '1.0.0', null);
        $device->forceFill(['push_token' => 'ExponentPushToken[x]'])->save();
        $h = ['Authorization' => 'Bearer '.$plain];

        $this->getJson('/api/v1/me/deletion', $h)->assertJsonPath('requested', false);
        $this->postJson('/api/v1/me/deletion', ['password' => 'wrong'], $h)->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/me/deletion', ['password' => 'secret-password', 'details' => 'Moving on.'], $h)->assertCreated()->assertJsonPath('requested', true);
        $this->postJson('/api/v1/me/deletion', ['password' => 'secret-password'], $h)->assertOk();

        $case = SafeguardingCase::sole();
        $this->assertSame(['popia', 'deletion', 'app', $user->id], [$case->kind, $case->reason, $case->source, $case->reporter_id]);
        $this->assertNull($device->fresh()?->push_token);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $admin->id, 'title' => 'New POPIA request #'.$case->id]);
        $this->getJson('/api/v1/me/deletion', $h)->assertJsonPath('requested', true);
    }
}
