<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Modules\Platform\Api\Models\DeviceToken;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Platform\Integrations\Fakes\FakePush;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NotificationPreferencesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    /** @var array<string, string> */
    private array $h;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->user = User::factory()->create(['mobile' => '+27820002222', 'mobile_verified_at' => now()]);
        [$device, $plain] = DeviceToken::issue($this->user, 'Phone', 'ios', '1.0.0', null);
        $device->forceFill(['push_token' => 'ExponentPushToken[p1]'])->save();
        $this->h = ['Authorization' => 'Bearer '.$plain];
    }

    private function at(string $time): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 '.$time, 'Africa/Johannesburg'));
        DeviceToken::query()->update(['last_used_at' => now()]);
    }

    public function test_push_is_on_by_default_and_the_app_and_website_share_settings(): void
    {
        $this->assertSame(['email', 'push'], Notifier::channelsFor($this->user, Category::Funding));
        $this->getJson('/api/v1/me/notification-settings', $this->h)->assertOk()->assertJsonPath('quiet', ['from' => '21:00', 'until' => '07:00'])
            ->assertJsonPath('categories.4.value', 'funding')->assertJsonPath('categories.4.channels', ['email', 'push']);

        $this->putJson('/api/v1/me/notification-settings', ['channels' => ['funding' => ['push'], 'mentoring' => ['email'], 'safeguarding' => []], 'quiet_hours' => true, 'daily_digest' => false], $this->h)
            ->assertOk()->assertJsonPath('categories.6.channels', ['email']);
        $this->putJson('/api/v1/me/notification-settings', ['channels' => ['funding' => ['pigeon']], 'quiet_hours' => true, 'daily_digest' => false], $this->h)->assertJsonValidationErrors('channels.funding.0');
        $this->actingAs($this->user->fresh() ?? $this->user)->get('/settings/notifications')->assertInertia(fn (Assert $page) => $page->where('categories.4.channels', ['push'])->where('quiet.from', '21:00'));
        $this->actingAs($this->user)->put('/settings/notifications', ['channels' => ['funding' => ['email', 'push']], 'quiet_hours' => true, 'daily_digest' => false])->assertSessionHasNoErrors();
        $this->getJson('/api/v1/me/notification-settings', $this->h)->assertJsonPath('categories.4.channels', ['email', 'push']);
    }

    public function test_quiet_hours_run_from_21_00_to_07_00_but_urgent_money_alerts_are_pushed(): void
    {
        $this->at('20:59');
        app(Notifier::class)->send($this->user, Category::Mentoring, 'Session moved');
        $this->assertCount(1, app(FakePush::class)->sent);

        $this->at('21:00');
        $held = app(Notifier::class)->send($this->user, Category::Mentoring, 'Session tomorrow');
        $vote = app(Notifier::class)->send($this->user, Category::Funding, 'Vote closes in an hour', urgent: true);
        $this->assertCount(2, app(FakePush::class)->sent, 'Only the urgent money alert was pushed.');
        $this->assertSame(['email', 'push'], $held->fresh()?->pending_channels);
        $this->assertSame(['email'], $vote->fresh()?->pending_channels, 'Pushed now; the email waits; no WhatsApp needed.');
        $this->assertCount(0, app(FakeMessaging::class)->sentTo('+27820002222'));

        $this->at('06:59');
        $this->assertTrue(Notifier::isQuietTime());
        $this->at('07:00');
        $this->artisan('notifications:send-held')->assertSuccessful();
        $this->assertCount(3, app(FakePush::class)->sent);
        $this->assertNull($held->fresh()?->pending_channels);
    }

    public function test_an_urgent_money_alert_at_night_goes_to_whatsapp_in_the_morning_if_no_phone_took_it(): void
    {
        app(FakePush::class)->failing = ['ExponentPushToken[p1]'];
        $this->at('23:00');
        $vote = app(Notifier::class)->send($this->user, Category::Funding, 'Vote opened', urgent: true);
        $this->assertSame(['email', 'whatsapp'], $vote->fresh()?->pending_channels);
        $this->assertCount(0, app(FakeMessaging::class)->sentTo('+27820002222'), 'Nothing on WhatsApp at night.');
    }
}
