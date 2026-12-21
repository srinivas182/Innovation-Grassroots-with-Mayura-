<?php

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $purpose
 * @property string $channel
 * @property string $code_hash
 * @property int $attempts
 * @property Carbon $expires_at
 * @property Carbon|null $consumed_at
 * @property Carbon $created_at
 */
class OneTimeCode extends Model
{
    public const VERIFY_MOBILE = 'verify_mobile';

    /** S26 Part A Confirms the email address. */
    public const VERIFY_EMAIL = 'verify_email';

    public const LOGIN = 'login';

    /** Confirms a data-room NDA (S5-C2). */
    public const NDA = 'nda';

    /** Signs a deal document (S6-C2). */
    public const SIGN = 'sign';

    public const MAX_ATTEMPTS = 5;

    protected $fillable = ['user_id', 'purpose', 'channel', 'code_hash', 'attempts', 'expires_at', 'consumed_at'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'consumed_at' => 'datetime'];
    }
}
