<?php

namespace App\Modules\Ecosystem\Console;

use App\Modules\Ecosystem\Rewards\AmbassadorRewards;
use App\Modules\Ecosystem\Rewards\PayoutRun;
use Illuminate\Console\Command;
use Throwable;

/** S23.3 Every 15 minutes: ask the escrow partner whether sponsors' payments for approved runs have arrived. */
class CheckAmbassadorPayoutPayments extends Command
{
    protected $signature = 'ambassadors:payout-status';

    protected $description = 'Move ambassador payout runs whose sponsor payment reached escrow';

    public function handle(): int
    {
        $funded = 0;
        foreach (PayoutRun::where('status', 'awaiting_funds')->get() as $run) {
            try {
                $funded += AmbassadorRewards::refreshPayment($run) === 'funded' ? 1 : 0;
            } catch (Throwable $e) {
                // One partner hiccup must not stop the others; staff see the run still waiting.
                report($e);
            }
        }
        $this->info("{$funded} runs funded.");

        return self::SUCCESS;
    }
}
