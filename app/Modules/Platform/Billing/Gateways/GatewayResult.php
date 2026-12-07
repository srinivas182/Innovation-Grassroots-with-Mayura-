<?php

namespace App\Modules\Platform\Billing\Gateways;

/** A verified result from a gateway notification or a token charge. */
final readonly class GatewayResult
{
    public const PAID = 'paid';

    public const FAILED = 'failed';

    public const PENDING = 'pending';

    public function __construct(
        public string $reference,
        public string $status,
        public int $amountCents,
        public ?string $gatewayReference = null,
        public ?string $token = null,
        public ?string $message = null,
    ) {}
}
