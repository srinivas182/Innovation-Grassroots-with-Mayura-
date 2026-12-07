<?php

namespace App\Modules\Platform\Integrations\Data;

/** A verified notification from the payment gateway. */
final readonly class PaymentEvent
{
    public const PAID = 'paid';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    public function __construct(
        public string $reference,
        public string $status,
        public int $amountCents,
    ) {}
}
