<?php

namespace App\Modules\Investing\Console;

use App\Modules\Investing\Fica\FicaCheck;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Console\Command;

/** S12.3 Reminds investors 30 days before their FICA check expires (checks last 12 months). Runs daily. */
class SendFicaReminders extends Command
{
    protected $signature = 'fica:reminders';

    protected $description = 'Remind investors to renew FICA before it expires';

    public function handle(Notifier $notifier): int
    {
        $checks = FicaCheck::with('user')->where('status', 'verified')->whereNull('expiry_reminded_at')
            ->whereBetween('expires_at', [now(), now()->addDays(30)])->get();
        foreach ($checks as $check) {
            $notifier->send($check->user, Category::Funding, 'Renew your FICA check', 'It expires on '.$check->expires_at?->toFormattedDateString().'. You need a current check to pay into escrow.', '/investor/fica', 'Renew');
            $check->update(['expiry_reminded_at' => now()]);
        }
        $this->info("Reminded {$checks->count()} investors.");

        return self::SUCCESS;
    }
}
