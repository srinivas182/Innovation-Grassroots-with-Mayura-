<?php

namespace App\Modules\Platform\Billing\Gateways;

use App\Models\User;
use App\Modules\Platform\Billing\Models\Invoice;
use Illuminate\Http\Request;
use LogicException;

/** Manual bank transfer: the person pays using the invoice number as reference; an administrator confirms. */
class EftGateway implements Gateway
{
    public function key(): string
    {
        return 'eft';
    }

    public function supportsTokens(): bool
    {
        return false;
    }

    public function checkout(Invoice $invoice, User $user, array $urls, bool $saveCard): Checkout
    {
        return new Checkout(route('platform.billing.invoice', $invoice));
    }

    public function verify(Request $request): GatewayResult
    {
        throw new InvalidNotification('Bank transfers are confirmed by an administrator.');
    }

    public function charge(string $token, Invoice $invoice, User $user): GatewayResult
    {
        throw new LogicException('Bank transfers cannot be charged automatically.');
    }
}
