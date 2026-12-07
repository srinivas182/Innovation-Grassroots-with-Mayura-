<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A request to give someone a sensitive role (administrator). A second administrator must approve.
 *
 * @property int $id
 * @property int $user_id
 * @property string $role
 * @property int $requested_by
 * @property int|null $decided_by
 * @property string $status
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property-read User $user
 * @property-read User $requester
 */
class RoleGrantRequest extends Model
{
    /** Roles that need a second administrator's approval. */
    public const SENSITIVE = ['admin'];

    protected $fillable = ['user_id', 'role', 'requested_by', 'decided_by', 'status', 'decided_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
