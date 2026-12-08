<?php

namespace App\Modules\Platform\Launch;

use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Pilot\PilotHealth;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Investing\Support\DealSettings;
use App\Modules\Platform\Console\ContentStatus;
use App\Modules\Platform\Console\SecurityCheck;
use App\Modules\Platform\Launch\Models\BackupRun;
use App\Modules\Platform\Legal\Models\LegalTemplate;
use App\Modules\Platform\Messaging\Models\MessageTemplate;

/**
 * S18.2 The staged launch (decision 1): "open" is day one (learning, mentoring, ventures and the apps);
 * "investing" switches commitments on, after the lawyer's sign-off and with every partner checked.
 */
final class LaunchStages
{
    public const STAGES = ['open' => 'Day one: learning, mentoring, ventures and the apps', 'investing' => 'Investing switched on'];

    /** S18.4 On the VPS, archives stay on the local disk and cron copies them off with rclone, touching this file when it works. */
    public const OFFSITE_MARKER = 'app/offsite-ok';

    public static function backupsOffServer(): bool
    {
        if (config('launch.backup.disk') !== 'local') {
            return true;
        }
        $marker = storage_path(self::OFFSITE_MARKER);
        clearstatcache(true, $marker);

        return is_file($marker) && (int) filemtime($marker) >= now()->subHours((int) config('launch.backup.max_age_hours'))->timestamp;
    }

    /** @return array<string, bool> label => done */
    public static function checks(string $stage): array
    {
        return $stage === 'investing' ? [...self::open(), ...self::investing()] : self::open();
    }

    /** @return array<string, bool> */
    public static function open(): array
    {
        $health = Health::checks();
        $verify = BackupRun::lastGood('verify');
        $pilots = Cohort::where('is_pilot', true)->get();

        return [
            // Called directly, not through Artisan: the website's Admin → Launch has no console commands.
            'Production settings are safe (security:check)' => ! in_array(false, SecurityCheck::required(), true),
            'Starter content is loaded (content:status)' => ! in_array(0, ContentStatus::counts(), true),
            'Every legal template reviewed by the lawyer' => LegalTemplate::count() > 0 && LegalTemplate::all()->every(fn (LegalTemplate $t): bool => $t->current()->isReviewed()),
            'Every WhatsApp template approved by Meta' => MessageTemplate::count() > 0 && MessageTemplate::where('status', '!=', 'approved')->doesntExist(),
            'Every role signed off by the client (S11.1)' => Uat::complete(),
            'Testing tools switched off (UAT_ENABLED=false)' => ! Uat::enabled(),
            'Pilot cohort onboarded (S11.2)' => $pilots->isNotEmpty() && $pilots->contains(fn (Cohort $c): bool => PilotHealth::for($c)['onboarded']),
            'Error tracking on (SENTRY_LARAVEL_DSN)' => filled(config('sentry.dsn')),
            'Uptime monitor token set (HEALTH_TOKEN)' => filled(config('launch.health_token')),
            'Backups leave the server (a bucket on BACKUP_DISK, or the nightly off-server copy)' => self::backupsOffServer(),
            'Backups are encrypted (BACKUP_PASSWORD)' => filled(config('launch.backup.password')),
            'A good backup in the last 26 hours' => $health['backup']['ok'],
            'Restore test passed in the last 26 hours' => $verify?->finished_at?->gte(now()->subHours(26)) ?? false,
            'Scheduler running' => $health['scheduler']['ok'],
            'Queue worker keeping up' => $health['queue']['ok'] && config('queue.default') !== 'sync',
            'Email sent through a real mailer' => ! in_array(config('mail.default'), ['log', 'array'], true),
            'WhatsApp and SMS on real providers' => config('integrations.whatsapp.driver') !== 'fake' && config('integrations.sms.driver') !== 'fake',
            // S18.2 The apps go public on launch day.
            'Push to the app on Expo (INTEGRATION_PUSH_DRIVER=expo)' => config('integrations.push.driver') === 'expo',
            'Store links set (MOBILE_APP_STORE_URL, MOBILE_PLAY_STORE_URL)' => filled(config('mobile.store_urls.ios')) && filled(config('mobile.store_urls.android')),
            'App minimum version is not above the latest' => version_compare((string) config('mobile.minimum_version'), (string) config('mobile.latest_version'), '<='),
        ];
    }

    /** @return array<string, bool> */
    public static function investing(): array
    {
        $settings = DealSettings::all();

        return [
            'Securities lawyer sign-off recorded (Admin → Deals)' => filled($settings['legal_signoff_by']) && filled($settings['legal_signoff_on']),
            'Partner checks are required (PARTNER_CHECKS_REQUIRED)' => (bool) config('launch.partner_checks'),
            ...self::partnerChecks(),
        ];
    }

    /** @return array<string, bool> The partner part of the investing checks, also used by the commitments switch. */
    public static function partnerChecks(): array
    {
        $active = collect(array_keys(InvestmentPartner::ROLES))->map(fn (string $r): ?InvestmentPartner => Partners::active($r))->filter();

        return [
            'An escrow partner is active' => Partners::active('escrow') !== null,
            'Every active partner passed its checks (licence, contract, test)' => $active->every(fn (InvestmentPartner $p): bool => $p->readyForLive()),
        ];
    }
}
