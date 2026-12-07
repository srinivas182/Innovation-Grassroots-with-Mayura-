<?php

namespace App\Modules\Platform\Billing\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A payment method administrators switch on and configure in the back office.
 * Credentials are encrypted at rest with the application key and never sent to the browser in full.
 *
 * @property int $id
 * @property string $key
 * @property string $label
 * @property bool $enabled
 * @property string $mode
 * @property array<string, string>|null $credentials
 * @property int $sort
 */
class PaymentMethod extends Model
{
    /** Credential fields per method; "secret" fields are masked in the back office. */
    public const FIELDS = [
        'payfast' => ['merchant_id' => ['Merchant ID', false], 'merchant_key' => ['Merchant key', true], 'passphrase' => ['Passphrase', true]],
        'peach' => ['entity_id' => ['Entity ID', false], 'secret_token' => ['Secret token', true]],
        'paystack' => ['public_key' => ['Public key', false], 'secret_key' => ['Secret key', true]],
        'ozow' => ['site_code' => ['Site code', false], 'private_key' => ['Private key', true], 'api_key' => ['API key', true]],
        'eft' => [],
    ];

    protected $fillable = ['key', 'label', 'enabled', 'mode', 'credentials', 'sort'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'credentials' => 'encrypted:array'];
    }

    public function credential(string $name): string
    {
        return (string) ($this->credentials[$name] ?? '');
    }

    public function isLive(): bool
    {
        return $this->mode === 'live';
    }

    /** True when every credential field has a value. */
    public function isConfigured(): bool
    {
        foreach (array_keys(self::FIELDS[$this->key] ?? []) as $field) {
            if ($this->credential($field) === '') {
                return false;
            }
        }

        return true;
    }
}
