<?php

namespace App\Modules\Platform\Billing\Gateways;

use App\Modules\Platform\Billing\Models\PaymentMethod;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/** Builds gateways from the methods administrators configured in the back office. */
class GatewayManager
{
    /** @return Collection<int, PaymentMethod> Methods switched on and fully configured. */
    public function available(): Collection
    {
        return PaymentMethod::where('enabled', true)->orderBy('sort')->get()->filter(fn (PaymentMethod $m): bool => $m->isConfigured())->values();
    }

    public function for(string $key): Gateway
    {
        $method = PaymentMethod::where('key', $key)->first();
        if ($method === null) {
            throw new InvalidArgumentException("Unknown payment method [{$key}].");
        }

        return $this->make($method);
    }

    public function make(PaymentMethod $method): Gateway
    {
        return match ($method->key) {
            'payfast' => new PayFastGateway($method),
            'peach' => new PeachGateway($method),
            'paystack' => new PaystackGateway($method),
            'ozow' => new OzowGateway($method),
            'eft' => new EftGateway,
            default => throw new InvalidArgumentException("Unknown payment method [{$method->key}]."),
        };
    }
}
