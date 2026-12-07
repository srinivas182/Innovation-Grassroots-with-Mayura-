<?php

namespace App\Modules\Platform\Billing\Gateways;

use App\Models\User;
use App\Modules\Platform\Billing\Models\Invoice;
use App\Modules\Platform\Billing\Models\PaymentMethod;
use Illuminate\Http\Request;
use LogicException;

/**
 * Ozow instant EFT. Requests and notifications carry a SHA-512 hash of the fields in a fixed
 * order with the private key appended, all lower case. Once-off payments only (no saved cards).
 */
class OzowGateway implements Gateway
{
    /** Order of the fields in the notification hash. */
    public const RESPONSE_FIELDS = [
        'SiteCode', 'TransactionId', 'TransactionReference', 'Amount', 'Status', 'Optional1', 'Optional2', 'Optional3', 'Optional4', 'Optional5',
        'CurrencyCode', 'IsTest', 'StatusMessage',
    ];

    public function __construct(private readonly PaymentMethod $method) {}

    public function key(): string
    {
        return 'ozow';
    }

    public function supportsTokens(): bool
    {
        return false;
    }

    public function checkout(Invoice $invoice, User $user, array $urls, bool $saveCard): Checkout
    {
        $fields = [
            'SiteCode' => $this->method->credential('site_code'), 'CountryCode' => 'ZA', 'CurrencyCode' => 'ZAR', 'Amount' => $invoice->amount(),
            'TransactionReference' => $invoice->reference, 'BankReference' => (string) ($invoice->number ?? $invoice->reference),
            'CancelUrl' => $urls['cancel'], 'ErrorUrl' => $urls['cancel'], 'SuccessUrl' => $urls['return'], 'NotifyUrl' => $urls['notify'],
            'IsTest' => $this->method->isLive() ? 'false' : 'true',
        ];
        $fields['HashCheck'] = self::hash(array_values($fields), $this->method->credential('private_key'));

        return new Checkout('https://pay.ozow.com', 'POST', $fields);
    }

    public function verify(Request $request): GatewayResult
    {
        $values = array_map(fn (string $f): string => (string) $request->input($f, ''), self::RESPONSE_FIELDS);
        if (! hash_equals(self::hash($values, $this->method->credential('private_key')), strtolower((string) $request->input('Hash')))) {
            throw new InvalidNotification('Ozow hash does not match.');
        }
        if ($request->input('SiteCode') !== $this->method->credential('site_code')) {
            throw new InvalidNotification('Ozow site code does not match.');
        }
        if ($this->method->isLive() && strtolower((string) $request->input('IsTest')) === 'true') {
            throw new InvalidNotification('A test payment cannot pay a live invoice.');
        }

        return new GatewayResult(
            reference: (string) $request->input('TransactionReference'),
            status: $request->input('Status') === 'Complete' ? GatewayResult::PAID : ($request->input('Status') === 'PendingInvestigation' ? GatewayResult::PENDING : GatewayResult::FAILED),
            amountCents: (int) round((float) $request->input('Amount') * 100),
            gatewayReference: (string) $request->input('TransactionId'),
            message: (string) $request->input('StatusMessage', $request->input('Status')),
        );
    }

    public function charge(string $token, Invoice $invoice, User $user): GatewayResult
    {
        throw new LogicException('Ozow does not save cards.');
    }

    /** @param list<string> $values */
    public static function hash(array $values, string $privateKey): string
    {
        return hash('sha512', strtolower(implode('', $values).$privateKey));
    }
}
