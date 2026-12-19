<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A POPIA consent or code-of-conduct acceptance, with its version and history.
 *
 * @property int $id
 * @property int $user_id
 * @property string $purpose
 * @property string $version
 * @property Carbon|null $granted_at
 * @property Carbon|null $withdrawn_at
 * @property-read User|null $user
 */
class Consent extends Model
{
    protected $fillable = ['user_id', 'purpose', 'version', 'granted_at', 'withdrawn_at'];

    protected function casts(): array
    {
        return ['granted_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->granted_at !== null && $this->withdrawn_at === null;
    }
}
