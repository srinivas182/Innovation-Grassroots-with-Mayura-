<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A parent or guardian's consent for an under-18 learner.
 *
 * @property int $id
 * @property int $minor_id
 * @property string $guardian_name
 * @property string $guardian_mobile
 * @property string $relationship
 * @property string $token_hash
 * @property string $status
 * @property string|null $code_hash
 * @property Carbon|null $code_expires_at
 * @property int $code_attempts
 * @property Carbon|null $code_sent_at
 * @property Carbon $invited_at
 * @property Carbon|null $verified_at
 * @property Carbon|null $consented_at
 * @property Carbon|null $withdrawn_at
 * @property-read User $minor
 */
class GuardianConsent extends Model
{
    public const INVITED = 'invited';

    public const CONSENTED = 'consented';

    public const WITHDRAWN = 'withdrawn';

    public const DECLINED = 'declined';

    protected $fillable = [
        'minor_id', 'guardian_name', 'guardian_mobile', 'relationship', 'token_hash', 'status', 'code_hash',
        'code_expires_at', 'code_attempts', 'code_sent_at', 'invited_at', 'verified_at', 'consented_at', 'withdrawn_at',
    ];

    protected $hidden = ['token_hash', 'code_hash'];

    protected function casts(): array
    {
        return [
            'code_expires_at' => 'datetime', 'code_sent_at' => 'datetime', 'invited_at' => 'datetime',
            'verified_at' => 'datetime', 'consented_at' => 'datetime', 'withdrawn_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function minor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'minor_id');
    }

    public static function findByToken(string $token): ?self
    {
        return self::where('token_hash', hash('sha256', $token))->first();
    }
}
