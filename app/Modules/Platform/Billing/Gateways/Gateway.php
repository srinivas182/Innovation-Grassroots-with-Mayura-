<?php

namespace App\Modules\Platform\Billing\Gateways;

use App\Models\User;
use App\Modules\Platform\Billing\Models\Invoice;
use Illuminate\Http\Request;

/** A payment method. Only platform fees go through gateways, never investment money. */
interface Gateway
{
    public function key(): string;

    /** Can this method save a card and charge it again for renewals? */
    public function supportsTokens(): bool;

    /** @param array{return: string, cancel: string, notify: string} $urls */
    public function checkout(Invoice $invoice, User $user, array $urls, bool $saveCard): Checkout;

    /** Verifies a notification from the gateway. Throws InvalidNotification when it cannot be trusted. */
    public function verify(Request $request): GatewayResult;

    /** Charges a saved card for a renewal invoice. */
    public function charge(string $token, Invoice $invoice, User $user): GatewayResult;
}
