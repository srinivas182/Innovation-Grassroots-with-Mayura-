<?php

namespace App\Modules\Platform\Billing\Gateways;

use App\Models\User;
use App\Modules\Platform\Billing\Models\Invoice;
use App\Modules\Platform\Billing\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * PayFast custom integration. The payment form is signed with MD5 and the passphrase.
 * Notifications (ITN) are trusted only after the signature, the amount and a server-to-server
 * check with PayFast all pass. Card tokenisation lets renewals be charged with the ad hoc API.
 */
class PayFastGateway implements Gateway
{
    public function __construct(private readonly PaymentMethod $method) {}

    public function key(): string
    {
        return 'payfast';
    }

    public function supportsTokens(): bool
    {
        return true;
    }

    public function checkout(Invoice $invoice, User $user, array $urls, bool $saveCard): Checkout
    {
        $fields = array_filter([
            'merchant_id' => $this->method->credential('merchant_id'),
            'merchant_key' => $this->method->credential('merchant_key'),
            'return_url' => $urls['return'],
            'cancel_url' => $urls['cancel'],
            'notify_url' => $urls['notify'],
            'name_first' => Str::limit(Str::before($user->name, ' '), 100, ''),
            'email_address' => $user->email,
            'm_payment_id' => $invoice->reference,
            'amount' => $invoice->amount(),
            'item_name' => Str::limit($invoice->description, 100, ''),
            'subscription_type' => $saveCard ? '2' : null,
        ], fn ($v): bool => $v !== null && $v !== '');
        $fields['signature'] = self::signature($fields, $this->method->credential('passphrase'));

        return new Checkout($this->base().'/eng/process', 'POST', $fields);
    }

    public function verify(Request $request): GatewayResult
    {
        /** @var array<string, string> $posted */
        $posted = array_map(fn ($v): string => (string) $v, $request->post());
        $signature = $posted['signature'] ?? '';
        unset($posted['signature']);

        if (! hash_equals(self::signature($posted, $this->method->credential('passphrase'), skipEmpty: false), $signature)) {
            throw new InvalidNotification('PayFast signature does not match.');
        }
        if (($posted['merchant_id'] ?? '') !== $this->method->credential('merchant_id')) {
            throw new InvalidNotification('PayFast merchant does not match.');
        }
        $check = Http::asForm()->timeout(15)->post($this->base().'/eng/query/validate', $request->post());
        if (trim($check->body()) !== 'VALID') {
            throw new InvalidNotification('PayFast did not confirm the notification.');
        }

        return new GatewayResult(
            reference: $posted['m_payment_id'] ?? '',
            status: ($posted['payment_status'] ?? '') === 'COMPLETE' ? GatewayResult::PAID : GatewayResult::FAILED,
            amountCents: (int) round((float) ($posted['amount_gross'] ?? 0) * 100),
            gatewayReference: $posted['pf_payment_id'] ?? null,
            token: ($posted['token'] ?? '') !== '' ? $posted['token'] : null,
            message: $posted['payment_status'] ?? null,
        );
    }

    public function charge(string $token, Invoice $invoice, User $user): GatewayResult
    {
        $body = ['amount' => (string) $invoice->total_cents, 'item_name' => Str::limit($invoice->description, 100, ''), 'm_payment_id' => $invoice->reference];
        $headers = ['merchant-id' => $this->method->credential('merchant_id'), 'version' => 'v1', 'timestamp' => now()->format('Y-m-d\TH:i:s')];
        $headers['signature'] = self::apiSignature($headers + $body, $this->method->credential('passphrase'));

        $response = Http::withHeaders($headers)->acceptJson()->timeout(30)
            ->post('https://api.payfast.co.za/subscriptions/'.rawurlencode($token).'/adhoc'.($this->method->isLive() ? '' : '?testing=true'), $body);
        $ok = $response->successful() && in_array(strtolower((string) $response->json('status')), ['success', 'ok'], true);

        return new GatewayResult($invoice->reference, $ok ? GatewayResult::PAID : GatewayResult::FAILED, $invoice->total_cents,
            (string) ($response->json('data.pf_payment_id') ?? ''), $token, $ok ? null : (string) ($response->json('data.message') ?? 'Card charge declined'));
    }

    /**
     * Form and ITN signature: fields in order, URL-encoded (spaces as +), joined with &, then the passphrase.
     * The payment form leaves out empty fields; an ITN is signed over every posted field.
     *
     * @param  array<string, string>  $fields
     */
    public static function signature(array $fields, string $passphrase, bool $skipEmpty = true): string
    {
        $pairs = [];
        foreach ($fields as $key => $value) {
            if (! $skipEmpty || $value !== '') {
                $pairs[] = $key.'='.urlencode(trim($value));
            }
        }
        if ($passphrase !== '') {
            $pairs[] = 'passphrase='.urlencode(trim($passphrase));
        }

        return md5(implode('&', $pairs));
    }

    /**
     * API signature: headers and body sorted by name, URL-encoded, with the passphrase included.
     *
     * @param  array<string, string>  $values
     */
    public static function apiSignature(array $values, string $passphrase): string
    {
        if ($passphrase !== '') {
            $values['passphrase'] = $passphrase;
        }
        ksort($values);

        return md5(http_build_query($values));
    }

    private function base(): string
    {
        return $this->method->isLive() ? 'https://www.payfast.co.za' : 'https://sandbox.payfast.co.za';
    }
}
