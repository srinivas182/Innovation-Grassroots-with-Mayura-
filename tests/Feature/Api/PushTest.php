<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Modules\Platform\Api\Models\DeviceToken;
use App\Modules\Platform\Integrations\Drivers\ExpoPush;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Platform\Integrations\Fakes\FakePush;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PushTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00', 'Africa/Johannesburg'));
        $this->user = User::factory()->create(['mobile' => '+27820001111', 'mobile_verified_at' => now()]);
    }

    /** @return array{0: DeviceToken, 1: array<string, string>} */
    private function phone(string $push): array
    {
        [$device, $plain] = DeviceToken::issue($this->user, 'Phone', 'android', '1.0.0', null);
        $this->putJson('/api/v1/push', ['token' => $push, 'enabled' => true], ['Authorization' => 'Bearer '.$plain])->assertOk()->assertJsonPath('registered', true);

        return [$device->fresh() ?? $device, ['Authorization' => 'Bearer '.$plain]];
    }

    private function push(): FakePush
    {
        return app(FakePush::class);
    }

    public function test_phones_register_and_get_the_notifications_they_allow(): void
    {
        [, $h] = $this->phone('ExponentPushToken[aaa]');
        $this->phone('ExponentPushToken[bbb]');
        $this->putJson('/api/v1/push', ['token' => 'not-a-token', 'enabled' => true], $h)->assertJsonValidationErrors('token');
        $this->user->forceFill(['notification_channels' => ['funding' => ['push']]])->save();

        app(Notifier::class)->send($this->user, Category::Funding, 'Vote open', 'Lima Water missed milestone 2', '/escrow/GE-ABCDEFGH');
        $this->assertCount(2, $this->push()->sent);
        $this->assertSame(['notificationId' => UserNotification::where('user_id', $this->user->id)->latest('id')->value('id'), 'path' => '/escrow/GE-ABCDEFGH', 'category' => 'funding'], $this->push()->sent[0]['data']);

        // Push off on one phone; the other still gets it.
        $this->putJson('/api/v1/push', ['enabled' => false], $h)->assertJsonPath('enabled', false);
        app(Notifier::class)->send($this->user, Category::Funding, 'Released');
        $this->assertSame(['ExponentPushToken[bbb]'], array_column(array_slice($this->push()->sent, 2), 'token'));

        // Signing out stops pushes to that phone.
        $this->deleteJson('/api/v1/auth/token', [], $h);
        $this->assertCount(1, DeviceToken::pushTargets($this->user));
    }

    public function test_urgent_alerts_go_by_push_and_by_whatsapp_only_when_no_phone_took_it(): void
    {
        $this->user->forceFill(['notification_channels' => ['funding' => []]])->save();
        app(Notifier::class)->send($this->user, Category::Funding, 'Refund due', urgent: true);
        $this->assertCount(1, app(FakeMessaging::class)->sentTo('+27820001111'), 'No phone: WhatsApp.');

        [$device] = $this->phone('ExponentPushToken[aaa]');
        app(Notifier::class)->send($this->user, Category::Funding, 'Vote open', urgent: true);
        $this->assertCount(1, $this->push()->sent);
        $this->assertCount(1, app(FakeMessaging::class)->sentTo('+27820001111'), 'Pushed: no WhatsApp.');

        // The app was removed: the address is forgotten and WhatsApp takes over.
        $this->push()->gone = ['ExponentPushToken[aaa]'];
        app(Notifier::class)->send($this->user, Category::Funding, 'Vote closes tomorrow', urgent: true);
        $this->assertNull($device->fresh()?->push_token);
        $this->assertCount(2, app(FakeMessaging::class)->sentTo('+27820001111'));

        // Safeguarding always goes by WhatsApp as well.
        $this->phone('ExponentPushToken[ccc]');
        app(Notifier::class)->send($this->user, Category::Safeguarding, 'Safety alert', urgent: true);
        $this->assertCount(3, app(FakeMessaging::class)->sentTo('+27820001111'));
    }

    public function test_the_expo_driver_reads_tickets(): void
    {
        Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'ok', 'id' => 't1'], ['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']], ['status' => 'error', 'details' => ['error' => 'MessageRateExceeded']]]])]);
        $out = (new ExpoPush)->send(['ExponentPushToken[a]', 'ExponentPushToken[b]', 'ExponentPushToken[c]'], 'Hello', null, ['path' => '/x']);
        $this->assertSame(['ExponentPushToken[a]' => 'ok', 'ExponentPushToken[b]' => 'gone', 'ExponentPushToken[c]' => 'failed'], $out);
        Http::assertSent(fn ($r) => $r->url() === ExpoPush::URL && $r[0]['data']['path'] === '/x' && ! array_key_exists('body', $r[0]));
    }
}
