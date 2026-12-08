<?php

namespace App\Modules\Investing\Escrow\Drivers;

use App\Modules\Investing\Escrow\EscrowPayment;

/** A partner run from its own portal: investors follow its payment instructions and staff record each step. */
class ManualEscrow implements EscrowDriver
{
    public function open(EscrowPayment $payment): void {}

    public function checkoutUrl(EscrowPayment $payment): ?string
    {
        return null;
    }

    public function status(EscrowPayment $payment): ?string
    {
        return null;
    }

    public function release(EscrowPayment $payment, ?string $allocation = null): bool
    {
        return false;
    }
}
