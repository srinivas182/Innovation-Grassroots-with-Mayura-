<?php

namespace App\Modules\Ecosystem\Rewards\Escrow;

use App\Models\User;
use App\Modules\Ecosystem\Rewards\PayoutRun;

/**
 * S23.3 Holds a sponsor's payment for a monthly run with a licensed escrow partner and pays it out to the ambassadors.
 * One deposit per run: the sponsor pays once, each ambassador is a beneficiary with a fixed amount.
 */
interface PayoutEscrow
{
    /** The partner's name, shown to staff and sponsors. */
    public function name(): string;

    /**
     * Opens the escrow transaction for the run's payable lines.
     *
     * @return array{external_id: string, checkout_url: string|null}
     */
    public function open(PayoutRun $run, User $approver): array;

    /** @return 'awaiting'|'funded'|'released'|null null when the partner reports something staff must look at */
    public function status(PayoutRun $run): ?string;

    /** Pays the held money out to the ambassadors. */
    public function release(PayoutRun $run): void;
}
