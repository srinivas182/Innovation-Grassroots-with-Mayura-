<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Mail::fake();
        // 10:00 in Johannesburg: outside quiet hours.
        $this->travelTo(Carbon::parse('2026-12-08 08:00:00', 'UTC'));
    }

    private function whatsapp(): FakeMessaging
    {
        /** @var FakeMessaging $fake */
        $fake = app(WhatsAppGateway::class);

        return $fake;
    }

    private function person(): User
    {
        $user = User::factory()->create();
        $user->assignRole('founder');

        return $user;
    }

    public function test_every_notification_lands_in_the_inbox_and_default_channels_are_used(): void
    {
        $user = $this->person();
        app(Notifier::class)->send($user, Category::Funding, 'NYDA closes soon');

        $this->assertSame(1, UserNotification::where('user_id', $user->id)->count());
        $this->assertCount(0, $this->whatsapp()->sentTo((string) $user->mobile), 'WhatsApp is for urgent alerts by default.');
    }

    public function test_urgent_alerts_always_go_to_whatsapp(): void
    {
        $user = $this->person();
        $user->forceFill(['notification_channels' => ['account' => []]])->save();

        app(Notifier::class)->send($user, Category::Account, 'Identity check: Verified', urgent: true);

        $this->assertCount(1, $this->whatsapp()->sentTo((string) $user->mobile));
    }

    public function test_quiet_hours_hold_external_alerts_until_morning_except_safeguarding(): void
    {
        $user = $this->person();
        $this->travelTo(Carbon::parse('2026-12-08 21:30:00', 'UTC')); // 23:30 in Johannesburg

        $held = app(Notifier::class)->send($user, Category::Mentoring, 'Session moved', urgent: true);
        app(Notifier::class)->send($user, Category::Safeguarding, 'Safety alert', urgent: true);

        $this->assertSame(['email', 'whatsapp'], $held->fresh()->pending_channels);
        $this->assertCount(1, $this->whatsapp()->sentTo((string) $user->mobile), 'Only the safeguarding alert went now.');

        $this->artisan('notifications:send-held')->expectsOutput('Sent 1 held notifications.');
        $this->assertCount(2, $this->whatsapp()->sentTo((string) $user->mobile));
        $this->assertNull($held->fresh()->pending_channels);
    }

    public function test_inbox_groups_filters_and_marks_read(): void
    {
        $user = $this->person();
        app(Notifier::class)->send($user, Category::Funding, 'A');
        $n = app(Notifier::class)->send($user, Category::Mentoring, 'B', actionUrl: '/mentors', actionLabel: 'Open');

        $this->actingAs($user)->get('/notifications')->assertOk()
            ->assertInertia(fn ($p) => $p->component('notifications/index')->where('unreadCount', 2)->where('groups.0.label', 'Today')->has('groups.0.items', 2));
        $this->actingAs($user)->get('/notifications?category=funding')->assertInertia(fn ($p) => $p->has('groups.0.items', 1));

        $this->actingAs($user)->post(route('platform.notifications.read', $n), ['open' => true])->assertRedirect('/mentors');
        $this->actingAs($user)->post(route('platform.notifications.read-all'));
        $this->assertSame(0, UserNotification::whereNull('read_at')->count());

        $this->actingAs($this->person())->post(route('platform.notifications.read', $n))->assertForbidden();
    }

    public function test_settings_save_channels_and_safeguarding_email_stays_on(): void
    {
        $user = $this->person();

        $this->actingAs($user)->put(route('platform.notifications.settings.update'), [
            'channels' => ['funding' => ['whatsapp'], 'safeguarding' => []], 'quiet_hours' => false, 'daily_digest' => true,
        ])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame(['whatsapp'], Notifier::channelsFor($user, Category::Funding));
        $this->assertContains('email', Notifier::channelsFor($user, Category::Safeguarding));
        $this->assertFalse($user->quiet_hours);
    }

    public function test_daily_summary_replaces_single_emails(): void
    {
        $user = $this->person();
        $user->forceFill(['daily_digest' => true])->save();

        app(Notifier::class)->send($user, Category::Funding, 'One');
        app(Notifier::class)->send($user, Category::Ventures, 'Two');
        Mail::assertNothingOutgoing();

        $this->artisan('notifications:daily-digest')->expectsOutput('Sent 1 summaries.');
        $this->artisan('notifications:daily-digest')->expectsOutput('Sent 0 summaries.');
    }

    public function test_jobs_are_scheduled(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('notifications:send-held')->expectsOutputToContain('notifications:daily-digest');
    }
}
