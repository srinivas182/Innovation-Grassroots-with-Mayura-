<?php

namespace App\Modules\Ecosystem\Rewards\Escrow;

use App\Models\User;
use App\Modules\Ecosystem\Rewards\PayoutRun;
use Illuminate\Support\Str;

/**
 * S23.3 Test and demo escrow until a payouts partner is switched on: nothing is sent anywhere and no money moves.
 * The sponsor "pays" with the test-payment button, which only exists outside production.
 */
class FakePayoutEscrow implements PayoutEscrow
{
    public function name(): string
    {
        return 'Test escrow (no money moves)';
    }

    public function open(PayoutRun $run, User $approver): array
    {
        return ['external_id' => 'FAKE-'.Str::upper(Str::random(10)), 'checkout_url' => null];
    }

    public function status(PayoutRun $run): ?string
    {
        return match ($run->escrow_state) {
            'FUNDS_RECEIVED' => 'funded',
            'FUNDS_RELEASED' => 'released',
            default => 'awaiting',
        };
    }

    public function release(PayoutRun $run): void
    {
        $run->update(['escrow_state' => 'FUNDS_RELEASED']);
    }
}
