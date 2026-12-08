<?php

namespace App\Modules\Platform\Launch\Console;

use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Pilot\PilotHealth;
use App\Modules\Platform\Launch\Health;
use App\Modules\Platform\Launch\Models\BackupRun;
use App\Modules\Platform\Launch\Uat;
use App\Modules\Platform\Legal\Models\LegalTemplate;
use App\Modules\Platform\Messaging\Models\MessageTemplate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * S11.3 Every go-live check in one place. Run on production before switching DNS and after each
 * deploy; it fails while anything is open. Items only people can confirm are in
 * docs/launch/checklist.md.
 */
class LaunchCheck extends Command
{
    protected $signature = 'launch:check';

    protected $description = 'Run every go-live check and list what is still open';

    public function handle(): int
    {
        $health = Health::checks();
        $verify = BackupRun::lastGood('verify');
        $pilots = Cohort::where('is_pilot', true)->get();

        $checks = [
            'Production settings are safe (security:check)' => Artisan::call('security:check') === 0,
            'Starter content is loaded (content:status)' => Artisan::call('content:status') === 0,
            'Every legal template reviewed by the lawyer' => LegalTemplate::count() > 0 && LegalTemplate::all()->every(fn (LegalTemplate $t): bool => $t->current()->isReviewed()),
            'Every WhatsApp template approved by Meta' => MessageTemplate::count() > 0 && MessageTemplate::where('status', '!=', 'approved')->doesntExist(),
            'Every role signed off by the client (S11.1)' => Uat::complete(),
            'Testing tools switched off (UAT_ENABLED=false)' => ! Uat::enabled(),
            'Pilot cohort onboarded (S11.2)' => $pilots->isNotEmpty() && $pilots->contains(fn (Cohort $c): bool => PilotHealth::for($c)['onboarded']),
            'Error tracking on (SENTRY_LARAVEL_DSN)' => filled(config('sentry.dsn')),
            'Uptime monitor token set (HEALTH_TOKEN)' => filled(config('launch.health_token')),
            'Backups go to another region (BACKUP_DISK is not local)' => config('launch.backup.disk') !== 'local',
            'Backups are encrypted (BACKUP_PASSWORD)' => filled(config('launch.backup.password')),
            'A good backup in the last 26 hours' => $health['backup']['ok'],
            'Restore test passed in the last 26 hours' => $verify?->finished_at?->gte(now()->subHours(26)) ?? false,
            'Scheduler running' => $health['scheduler']['ok'],
            'Queue worker keeping up' => $health['queue']['ok'] && config('queue.default') !== 'sync',
            'Email sent through a real mailer' => ! in_array(config('mail.default'), ['log', 'array'], true),
            'WhatsApp and SMS on real providers' => config('integrations.whatsapp.driver') !== 'fake' && config('integrations.sms.driver') !== 'fake',
        ];

        $open = 0;
        foreach ($checks as $label => $ok) {
            $this->line(($ok ? '<info>DONE</info> ' : '<error>OPEN</error> ').$label);
            $open += $ok ? 0 : 1;
        }
        $this->newLine();
        $this->line('Also confirm by hand (docs/launch/checklist.md): DNS and TLS, the payment gateways live, the Information Officer registered, the external penetration test booked within 30 days.');
        $this->line($open === 0 ? '<info>Ready to launch.</info>' : "<error>{$open} items still open.</error>");

        return $open === 0 ? self::SUCCESS : self::FAILURE;
    }
}
