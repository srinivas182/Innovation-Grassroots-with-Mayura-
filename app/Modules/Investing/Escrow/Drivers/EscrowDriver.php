<?php

namespace App\Modules\Investing\Escrow\Drivers;

use App\Modules\Investing\Escrow\EscrowPayment;

/** What an escrow partner does for the platform (S12.2). The platform never holds the money. */
interface EscrowDriver
{
    /** Set the payment up with the partner (a transaction, a reference). Throws when it cannot. */
    public function open(EscrowPayment $payment): void;

    /** Where the investor pays: a hosted checkout URL, or null when they follow written instructions. */
    public function checkoutUrl(EscrowPayment $payment): ?string;

    /**
     * Ask the partner for the payment's state.
     *
     * @return 'awaiting_payment'|'funds_received'|'released'|null null when the partner cannot be asked (manual)
     */
    public function status(EscrowPayment $payment): ?string;

    /**
     * Tell the partner to release the money to the venture: all of it, or (S15.2) one milestone's
     * allocation. False when staff must do it in the partner's portal.
     */
    public function release(EscrowPayment $payment, ?string $allocation = null): bool;
}
