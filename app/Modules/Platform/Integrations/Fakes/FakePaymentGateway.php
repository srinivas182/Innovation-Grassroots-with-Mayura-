<?php

namespace App\Modules\Platform\Integrations\Fakes;

use App\Modules\Platform\Integrations\Contracts\PaymentGateway;
use App\Modules\Platform\Integrations\Data\CheckoutRequest;
use App\Modules\Platform\Integrations\Data\CheckoutSession;
use App\Modules\Platform\Integrations\Data\PaymentEvent;
use InvalidArgumentException;

/** Test double: checkout returns straight to the return URL; notifications are trusted as sent. */
class FakePaymentGateway implements PaymentGateway
{
    /** @var array<string, CheckoutRequest> */
    public array $checkouts = [];

    public function createCheckout(CheckoutRequest $request): CheckoutSession
    {
        if ($request->amountCents <= 0) {
            throw new InvalidArgumentException('Amount must be positive.');
        }

        $this->checkouts[$request->reference] = $request;

        return new CheckoutSession($request->reference, $request->returnUrl.'?fake_payment='.$request->reference);
    }

    public function verifyNotification(array $payload, array $headers = []): PaymentEvent
    {
        $reference = (string) ($payload['reference'] ?? '');
        $status = (string) ($payload['status'] ?? PaymentEvent::FAILED);

        if (! isset($this->checkouts[$reference])) {
            throw new InvalidArgumentException('Unknown payment reference.');
        }

        return new PaymentEvent($reference, $status, $this->checkouts[$reference]->amountCents);
    }
}
