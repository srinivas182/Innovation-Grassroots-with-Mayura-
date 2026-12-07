<?php

namespace App\Modules\Ecosystem\Console;

use App\Modules\Ecosystem\Models\FundingApplication;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Sends one WhatsApp reminder 7 days before a tracked programme closes. Runs daily. */
class SendFundingDeadlineAlerts extends Command
{
    public const DAYS_BEFORE = 7;

    protected $signature = 'funding:deadline-alerts';

    protected $description = 'Remind people 7 days before a funding programme they track closes';

    public function handle(WhatsAppGateway $whatsApp): int
    {
        $target = today()->addDays(self::DAYS_BEFORE)->toDateString();
        $sent = 0;

        FundingApplication::with(['programme', 'user'])
            ->whereIn('status', FundingApplication::OPEN)
            ->whereNull('deadline_alert_sent_at')
            ->whereHas('programme', fn ($q) => $q->where('published', true)->whereDate('deadline', $target))
            ->chunkById(200, function ($applications) use ($whatsApp, &$sent): void {
                foreach ($applications as $application) {
                    /** @var FundingApplication $application */
                    if ($application->user->mobile !== null) {
                        $whatsApp->sendTemplate($application->user->mobile, 'funding_deadline', [
                            'name' => Str::before($application->user->name, ' '),
                            'programme' => $application->programme->name,
                            'deadline' => $application->programme->deadline?->toFormattedDateString() ?? '',
                        ]);
                        $sent++;
                    }
                    $application->update(['deadline_alert_sent_at' => now()]);
                }
            });

        $this->info("Sent {$sent} deadline reminders.");

        return self::SUCCESS;
    }
}
