<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An ambassador's referral link for a campus chapter (S7-B1).
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $organisation_id
 * @property string $code
 * @property-read User $user
 * @property-read Organisation|null $organisation
 */
class ReferralCode extends Model
{
    public const COOKIE = 'ge_referral';

    protected $fillable = ['user_id', 'organisation_id', 'code'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }
}
