<?php

namespace Tests\Feature\Launch;

use App\Models\User;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Platform\Api\Models\DeviceToken;
use App\Modules\Platform\Launch\LaunchReport;
use App\Modules\Platform\Launch\Mail\LaunchReportMail;
use App\Modules\Platform\Launch\Models\UatReport;
use App\Modules\Platform\Models\UserNotification;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class LaunchReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->create(['mobile_verified_at' => now()]);
        $this->admin->assignRole('admin');
    }

    public function test_the_report_is_sent_only_in_the_two_weeks_after_go_live(): void
    {
        Mail::fake();
        $this->artisan('launch:daily-report')->expectsOutputToContain('nothing sent')->assertSuccessful();

        SiteSettings::set('launch', ['live_on' => now('Africa/Johannesburg')->subDays(2)->toDateString(), 'report_to' => ['client@example.co.za']]);
        $this->artisan('launch:daily-report')->expectsOutputToContain('Sent the day 3 report')->assertSuccessful();
        Mail::assertSent(LaunchReportMail::class, fn (LaunchReportMail $m): bool => $m->hasTo('client@example.co.za') && $m->day === 3);
        $this->assertTrue(UserNotification::where('user_id', $this->admin->id)->where('title', 'like', 'Launch day 3%')->exists());

        SiteSettings::set('launch', ['live_on' => now('Africa/Johannesburg')->subDays(14)->toDateString(), 'report_to' => ['client@example.co.za']]);
        Mail::fake();
        $this->artisan('launch:daily-report')->expectsOutputToContain('nothing sent')->assertSuccessful();
        Mail::assertNothingSent();
    }

    public function test_the_report_flags_what_needs_attention(): void
    {
        $founder = User::factory()->create();
        $founder->assignRole('founder');
        UatReport::create(['user_id' => $founder->id, 'role' => 'founder', 'page' => '/ventures', 'title' => 'Cannot submit pitch', 'details' => 'x', 'severity' => 'blocker', 'status' => 'open']);
        DeviceToken::issue($founder, 'Phone', 'android', '0.9.0', null);
        config(['mobile.minimum_version' => '1.0.0']);

        $sections = collect(LaunchReport::build())->keyBy('title');
        $this->assertContains('founder: 1', $sections['Sign-ups in the last 24 hours']['lines']);
        $this->assertTrue($sections['Open problems from testers']['attention']);
        $this->assertContains('[blocker] Cannot submit pitch', $sections['Open problems from testers']['lines']);
        $this->assertTrue($sections['App versions in use (last 7 days)']['attention']);
        $this->assertFalse($sections['Escrow payments that do not match the partner']['attention']);

        $html = (new LaunchReportMail(LaunchReport::build(), 1, 2))->render();
        $this->assertStringContainsString('Cannot submit pitch', $html);
    }
}
