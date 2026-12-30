<?php

namespace App\Modules\Ventures\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * S59 Where an idea seller is paid. Encrypted at rest; shown masked to the seller and in full only to HQ when paying.
 *
 * @property int $id
 * @property int $user_id
 * @property array{holder: string, bank: string, account: string, branch: string, type: string} $bank
 */
class SellerBankAccount extends Model
{
    public const TYPES = ['Cheque', 'Savings', 'Transmission', 'Business'];

    protected $fillable = ['user_id', 'bank'];

    protected $hidden = ['bank'];

    protected function casts(): array
    {
        return ['bank' => 'encrypted:array'];
    }

    /** @param  array<string, mixed>|null  $bank */
    public static function mask(?array $bank): ?string
    {
        $account = (string) ($bank['account'] ?? '');

        return $account === '' ? null : ($bank['bank'] ?? 'Bank').' ••••'.substr($account, -4);
    }

    /**
     * What the seller sees when the form is filled in again: everything except the full account number.
     *
     * @return array{holder: string, bank: string, branch: string, type: string, masked: string|null}
     */
    public function forForm(): array
    {
        return ['holder' => $this->bank['holder'] ?? '', 'bank' => $this->bank['bank'] ?? '', 'branch' => $this->bank['branch'] ?? '',
            'type' => $this->bank['type'] ?? 'Cheque', 'masked' => self::mask($this->bank)];
    }
}
