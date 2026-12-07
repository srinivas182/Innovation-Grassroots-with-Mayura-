<?php

namespace App\Modules\Platform\Integrations\Data;

final readonly class CheckoutSession
{
    public function __construct(
        public string $reference,
        public string $redirectUrl,
    ) {}
}
