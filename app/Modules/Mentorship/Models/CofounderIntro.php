<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A request to be introduced to a possible co-founder. Contact opens only when accepted (S6-B1).
 *
 * @property int $id
 * @property int $from_user_id
 * @property int $to_user_id
 * @property string $message
 * @property string $status
 * @property int|null $conversation_id
 * @property Carbon|null $responded_at
 * @property Carbon|null $created_at
 * @property-read User $from
 * @property-read User $to
 */
class CofounderIntro extends Model
{
    protected $fillable = ['from_user_id', 'to_user_id', 'message', 'status', 'conversation_id', 'responded_at'];

    protected function casts(): array
    {
        return ['responded_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function from(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function to(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }
}
