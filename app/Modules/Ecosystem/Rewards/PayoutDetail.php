<?php

namespace App\Modules\Ecosystem\Rewards;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * S22.4 How an ambassador wants to be paid. Bank details are encrypted and only ever shown masked.
 *
 * @property int $id
 * @property int $user_id
 * @property string $method
 * @property array{holder?: string, bank?: string, account?: string, branch?: string}|null $bank
 * @property string|null $escrow_token S23.3 the ambassador's token with the escrow partner (it holds the bank details)
 * @property string|null $escrow_token_for hash of the bank details the token was made with
 * @property Carbon|null $share_with_sponsor_at S23.2 agreed to share name and results with the sponsor
 */
class PayoutDetail extends Model
{
    protected $table = 'ambassador_payout_details';

    protected $fillable = ['user_id', 'method', 'bank', 'share_with_sponsor_at'];

    protected $hidden = ['bank'];

    protected function casts(): array
    {
        return ['bank' => 'encrypted:array', 'share_with_sponsor_at' => 'datetime'];
    }

    public function maskedAccount(): ?string
    {
        $account = (string) ($this->bank['account'] ?? '');

        return $account === '' ? null : ($this->bank['bank'] ?? 'Bank').' ••••'.substr($account, -4);
    }
}
