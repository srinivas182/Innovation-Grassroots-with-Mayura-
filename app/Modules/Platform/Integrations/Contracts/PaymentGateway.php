<?php

namespace App\Modules\Platform\Integrations\Contracts;

use App\Modules\Platform\Integrations\Data\CheckoutRequest;
use App\Modules\Platform\Integrations\Data\CheckoutSession;
use App\Modules\Platform\Integrations\Data\PaymentEvent;

/** Takes payments to the platform operator. Never used for investment money. */
interface PaymentGateway
{
    public function createCheckout(CheckoutRequest $request): CheckoutSession;

    /**
     * Verifies a gateway notification and returns the payment event.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    public function verifyNotification(array $payload, array $headers = []): PaymentEvent;
}
