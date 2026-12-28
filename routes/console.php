<?php

use App\Modules\Platform\Launch\Health;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Funding Hub: WhatsApp reminder 7 days before a tracked programme closes (S2-D1).
Schedule::command('funding:deadline-alerts')->dailyAt('08:00')->timezone('Africa/Johannesburg')->withoutOverlapping();

// Notifications (S3-A1): send alerts held during quiet hours, and the optional daily summary.
Schedule::command('notifications:send-held')->dailyAt('07:00')->timezone('Africa/Johannesburg')->withoutOverlapping();
Schedule::command('notifications:daily-digest')->dailyAt('07:00')->timezone('Africa/Johannesburg')->withoutOverlapping();

// Mentor applications (S3-B2): lapse applications with no reply after 7 days.
Schedule::command('mentorship:lapse-requests')->dailyAt('05:30')->timezone('Africa/Johannesburg')->withoutOverlapping();

// Case queue (S4-A1): escalate cases past their target time and alert administrators.
Schedule::command('cases:escalate-overdue')->hourly()->withoutOverlapping();

// Team workspace (S4-B): WhatsApp reminders 24 hours and 1 hour before sessions; one nudge when a goal turns "at risk".
Schedule::command('mentorship:session-reminders')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('goals:risk-nudges')->dailyAt('09:00')->timezone('Africa/Johannesburg')->withoutOverlapping();

// Due diligence (S4-C1): alert staff once when a review passes its 7-day target.
Schedule::command('reviews:late-alerts')->dailyAt('08:15')->timezone('Africa/Johannesburg')->withoutOverlapping();

// Billing (S5-A): renewal invoices 7 days ahead, saved-card renewals, retries on days 1, 3 and 5, then expiry.
Schedule::command('billing:renewals')->dailyAt('07:30')->timezone('Africa/Johannesburg')->withoutOverlapping();

// S5-D2: supplier documents expiring in 30 and 7 days.
Schedule::command('suppliers:expiry-reminders')->dailyAt('08:30')->timezone('Africa/Johannesburg')->withoutOverlapping();

// S6-A1: WhatsApp check-ins (Mondays) and opportunity alerts (daily).
Schedule::command('whatsapp:check-ins')->weeklyOn(1, '10:00')->timezone('Africa/Johannesburg')->withoutOverlapping();
Schedule::command('opportunities:alerts')->dailyAt('10:00')->timezone('Africa/Johannesburg')->withoutOverlapping();

// S6-D2: event reminders a day and an hour before.
Schedule::command('events:reminders')->everyTenMinutes()->withoutOverlapping();

// S7-A2: POPIA requests due within 3 days.
Schedule::command('checkins:send')->dailyAt('09:15')->timezone('Africa/Johannesburg')->withoutOverlapping();
Schedule::command('pilot:weekly-report')->weeklyOn(1, '08:45')->timezone('Africa/Johannesburg')->withoutOverlapping();
// S11.3 Heartbeat for the health check, nightly backup and its restore test.
Schedule::call(fn () => Cache::forever(Health::HEARTBEAT, now()->timestamp))->everyMinute()->name('scheduler-heartbeat');
Schedule::command('backup:run')->dailyAt('01:30')->timezone('Africa/Johannesburg')->withoutOverlapping();
Schedule::command('backup:run --verify')->dailyAt('02:30')->timezone('Africa/Johannesburg')->withoutOverlapping();
Schedule::command('data:prune')->dailyAt('03:15')->timezone('Africa/Johannesburg')->withoutOverlapping();
Schedule::command('clubs:close-votes')->hourly()->withoutOverlapping();
Schedule::command('fica:reminders')->dailyAt('08:20')->timezone('Africa/Johannesburg')->withoutOverlapping();
// S22.3 Partner contracts: 30 and 7 days before they end, and the day after.
Schedule::command('partners:contract-reminders')->dailyAt('08:22')->timezone('Africa/Johannesburg')->withoutOverlapping();
Schedule::command('statements:annual')->yearlyOn(3, 1, '09:30')->timezone('Africa/Johannesburg')->withoutOverlapping();
Schedule::command('escrow:reconcile')->dailyAt('06:50')->timezone('Africa/Johannesburg')->withoutOverlapping();
// S15.2/S15.3 Overdue milestone decisions, milestones at risk, and investor votes on missed milestones.
Schedule::command('milestones:watch')->dailyAt('08:40')->timezone('Africa/Johannesburg')->withoutOverlapping();
Schedule::command('rates:refresh')->dailyAt('06:40')->timezone('Africa/Johannesburg')->withoutOverlapping();
Schedule::command('ventures:update-reminders')->dailyAt('08:15')->timezone('Africa/Johannesburg')->withoutOverlapping();
// S19.3 Mondays: organisations hear about mentors over capacity or gone quiet.
Schedule::command('organisations:mentor-alerts')->weeklyOn(1, '08:10')->timezone('Africa/Johannesburg')->withoutOverlapping();
// S19.2 Accepted mentor offers become advisor agreements once a venture goes to market.
Schedule::command('mentor-offers:convert')->dailyAt('06:15')->timezone('Africa/Johannesburg')->withoutOverlapping();
// S18.3 Only sends during the 14 days after go-live.
Schedule::command('launch:daily-report')->dailyAt('07:30')->timezone('Africa/Johannesburg')->withoutOverlapping();
Schedule::command('popia:deadline-alerts')->dailyAt('07:45')->timezone('Africa/Johannesburg')->withoutOverlapping();

// S22.4 Ambassador payout runs for last month, for staff to approve.
Schedule::command('ambassadors:payout-runs')->monthlyOn(1, '06:30')->timezone('Africa/Johannesburg')->withoutOverlapping();
// S23.3 Sponsors' payments into escrow for approved ambassador payout runs.
Schedule::command('ambassadors:payout-status')->everyFifteenMinutes()->withoutOverlapping();

// S52 Yearly criminal record checks (HURU, when switched on) and late results.
Schedule::command('identity:criminal-checks')->dailyAt('06:15')->timezone('Africa/Johannesburg')->withoutOverlapping();
