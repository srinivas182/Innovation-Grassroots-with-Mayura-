<?php

namespace App\Modules\Investing\Console;

use App\Modules\Investing\Escrow\Reconciliation;
use Illuminate\Console\Command;

/** S13.3 Daily check that every escrow payment matches what the API partner reports. */
class ReconcileEscrow extends Command
{
    protected $signature = 'escrow:reconcile';

    protected $description = 'Check every open escrow payment against the escrow partner and flag disagreements';

    public function handle(Reconciliation $reconciliation): int
    {
        $c = $reconciliation->run();
        $this->info("Checked {$c['checked']}, flagged {$c['flagged']}, could not reach the partner for {$c['failed']}.");
        if ($c['error'] !== null) {
            $this->error('First error: '.$c['error']);
        }

        return $c['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
