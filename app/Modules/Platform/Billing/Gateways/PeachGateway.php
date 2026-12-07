<?php

namespace App\Modules\Platform\Billing\Gateways;

use App\Models\User;
use App\Modules\Platform\Billing\Models\Invoice;
use App\Modules\Platform\Billing\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;

/**
 * Peach Payments Hosted Checkout (redirect). Requests and webhooks are signed with HMAC-SHA256
 * of the sorted parameters (name followed by value) using the secret token. Renewals are paid
 * from a renewal invoice link.
 */
class PeachGateway implements Gateway
{
    /** Successful and pending result codes from Peach Payments. */
    public const SUCCESS = '/^(000\.000\.|000\.100\.1|000\.[36])/';

    public function __construct(private readonly PaymentMethod $method) {}

    public function key(): string
    {
        return 'peach';
    }

    public function supportsTokens(): bool
    {
        return false;
    }

    public function checkout(Invoice $invoice, User $user, array $urls, bool $saveCard): Checkout
    {
        $params = [
            'authentication.entityId' => $this->method->credential('entity_id'), 'amount' => $invoice->amount(), 'currency' => 'ZAR',
            'paymentType' => 'DB', 'merchantTransactionId' => $invoice->reference, 'nonce' => Str::uuid()->toString(),
            'shopperResultUrl' => $urls['return'], 'cancelUrl' => $urls['cancel'], 'notificationUrl' => $urls['notify'],
            'customer.email' => $user->email,
        ];
        $params['signature'] = self::signature($params, $this->method->credential('secret_token'));

        $response = Http::asForm()->acceptJson()->withHeaders(['Referer' => (string) config('app.url')])->timeout(30)
            ->post($this->base().'/checkout/initiate', $params);
        $url = (string) $response->json('redirectUrl');
        if (! $response->successful() || $url === '') {
            throw new RuntimeException('Peach Payments could not start the payment.');
        }

        return new Checkout($url);
    }

    public function verify(Request $request): GatewayResult
    {
        /** @var array<string, string> $params */
        $params = array_map(fn ($v): string => is_scalar($v) ? (string) $v : '', $request->all());
        $signature = $params['signature'] ?? '';
        unset($params['signature']);
        if (! hash_equals(self::signature($params, $this->method->credential('secret_token')), $signature)) {
            throw new InvalidNotification('Peach Payments signature does not match.');
        }
        $code = $params['result.code'] ?? '';

        return new GatewayResult(
            reference: $params['merchantTransactionId'] ?? '',
            status: preg_match(self::SUCCESS, $code) === 1 ? GatewayResult::PAID : GatewayResult::FAILED,
            amountCents: (int) round((float) ($params['amount'] ?? 0) * 100),
            gatewayReference: $params['id'] ?? ($params['checkoutId'] ?? null),
            message: $params['result.description'] ?? $code,
        );
    }

    public function charge(string $token, Invoice $invoice, User $user): GatewayResult
    {
        throw new LogicException('Renewals with Peach Payments are paid from a renewal invoice link.');
    }

    /**
     * Sorted parameters, each name followed by its value, with no separators, signed with HMAC-SHA256.
     *
     * @param  array<string, string>  $params
     */
    public static function signature(array $params, string $secret): string
    {
        ksort($params);
        $message = '';
        foreach ($params as $key => $value) {
            $message .= $key.$value;
        }

        return hash_hmac('sha256', $message, $secret);
    }

    private function base(): string
    {
        return $this->method->isLive() ? 'https://secure.peachpayments.com' : 'https://testsecure.peachpayments.com';
    }
}
