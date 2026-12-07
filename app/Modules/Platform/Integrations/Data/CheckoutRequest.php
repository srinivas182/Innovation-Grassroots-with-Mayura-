<?php

namespace App\Modules\Platform\Integrations\Data;

/** A payment to the platform operator (memberships, licences, listing packages). Never investment money. */
final readonly class CheckoutRequest
{
    public function __construct(
        public string $reference,
        public int $amountCents,
        public string $description,
        public string $customerEmail,
        public string $returnUrl,
        public string $cancelUrl,
        public string $currency = 'ZAR',
    ) {}
}
