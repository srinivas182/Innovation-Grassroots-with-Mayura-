<?php

namespace App\Modules\Platform\Billing\Gateways;

/** Where to send the person to pay: a redirect, or a form the browser posts to the gateway. */
final readonly class Checkout
{
    /** @param array<string, string> $fields */
    public function __construct(
        public string $url,
        public string $method = 'GET',
        public array $fields = [],
    ) {}
}
