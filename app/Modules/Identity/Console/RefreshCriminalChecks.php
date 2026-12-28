<?php

namespace App\Modules\Identity\Console;

use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Identity\Support\CriminalScreening;
use Illuminate\Console\Command;

/** S52 Daily: yearly criminal record checks for approved members, and a safety net for results whose postback was missed. */
class RefreshCriminalChecks extends Command
{
    protected $signature = 'identity:criminal-checks';

    protected $description = 'Order yearly criminal record checks and collect results that are ready (HURU, when switched on)';

    public function handle(): int
    {
        if (! CriminalScreening::enabled()) {
            $this->info('No criminal record check provider is switched on.');

            return self::SUCCESS;
        }
        $collected = 0;
        MemberCheck::where('criminal_status', 'ordered')->where('criminal_ordered_at', '<=', now()->subDay())->each(function (MemberCheck $check) use (&$collected): void {
            $collected += CriminalScreening::fetch($check) ? 1 : 0;
        });
        $ordered = CriminalScreening::refreshDue();
        $this->info("Yearly checks ordered: {$ordered}. Late results collected: {$collected}.");

        return self::SUCCESS;
    }
}
