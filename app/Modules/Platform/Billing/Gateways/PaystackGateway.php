<?php

namespace App\Modules\Platform\Billing\Gateways;

use App\Models\User;
use App\Modules\Platform\Billing\Models\Invoice;
use App\Modules\Platform\Billing\Models\PaymentMethod;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Paystack. Webhooks are signed with HMAC-SHA512 of the raw body using the secret key.
 * A reusable card authorisation is saved for renewals (charge_authorization).
 * Test or live is decided by the keys themselves (sk_test_ or sk_live_).
 */
class PaystackGateway implements Gateway
{
    public function __construct(private readonly PaymentMethod $method) {}

    public function key(): string
    {
        return 'paystack';
    }

    public function supportsTokens(): bool
    {
        return true;
    }

    public function checkout(Invoice $invoice, User $user, array $urls, bool $saveCard): Checkout
    {
        $response = $this->api()->post('https://api.paystack.co/transaction/initialize', [
            'email' => $user->email, 'amount' => $invoice->total_cents, 'currency' => 'ZAR', 'reference' => $invoice->reference,
            'callback_url' => $urls['return'], 'metadata' => ['invoice' => $invoice->number, 'cancel_action' => $urls['cancel']],
        ]);
        $url = (string) $response->json('data.authorization_url');
        if (! $response->successful() || $url === '') {
            throw new RuntimeException('Paystack could not start the payment: '.($response->json('message') ?? $response->status()));
        }

        return new Checkout($url);
    }

    public function verify(Request $request): GatewayResult
    {
        $raw = $request->getContent();
        $expected = hash_hmac('sha512', $raw, $this->method->credential('secret_key'));
        if (! hash_equals($expected, (string) $request->header('x-paystack-signature'))) {
            throw new InvalidNotification('Paystack signature does not match.');
        }
        $event = (array) json_decode($raw, true);
        $data = (array) ($event['data'] ?? []);
        $authorisation = (array) ($data['authorization'] ?? []);
        $paid = ($event['event'] ?? '') === 'charge.success' && ($data['status'] ?? '') === 'success';

        return new GatewayResult(
            reference: (string) ($data['reference'] ?? ''),
            status: $paid ? GatewayResult::PAID : GatewayResult::FAILED,
            amountCents: (int) ($data['amount'] ?? 0),
            gatewayReference: isset($data['id']) ? (string) $data['id'] : null,
            token: ($authorisation['reusable'] ?? false) ? (string) ($authorisation['authorization_code'] ?? '') : null,
            message: (string) ($data['gateway_response'] ?? $event['event'] ?? ''),
        );
    }

    public function charge(string $token, Invoice $invoice, User $user): GatewayResult
    {
        $response = $this->api()->post('https://api.paystack.co/transaction/charge_authorization', [
            'email' => $user->email, 'amount' => $invoice->total_cents, 'currency' => 'ZAR', 'authorization_code' => $token, 'reference' => $invoice->reference,
        ]);
        $ok = $response->successful() && $response->json('data.status') === 'success';

        return new GatewayResult($invoice->reference, $ok ? GatewayResult::PAID : GatewayResult::FAILED, (int) ($response->json('data.amount') ?? $invoice->total_cents),
            (string) ($response->json('data.id') ?? ''), $token, $ok ? null : (string) ($response->json('data.gateway_response') ?? $response->json('message') ?? 'Declined'));
    }

    private function api(): PendingRequest
    {
        return Http::withToken($this->method->credential('secret_key'))->acceptJson()->asJson()->timeout(30);
    }
}
