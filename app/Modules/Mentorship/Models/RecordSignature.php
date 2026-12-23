<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S42 One side's click-to-sign of a statement in a mentorship record: the words signed are kept with their fingerprint,
 * so a statement that changes afterwards shows as needing a new signature.
 *
 * @property int $id
 * @property int $mentorship_id
 * @property string $item
 * @property string $side
 * @property int $user_id
 * @property string $statement
 * @property string $statement_hash
 * @property Carbon $signed_at
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property-read User $user
 */
class RecordSignature extends Model
{
    public $timestamps = false;

    protected $fillable = ['mentorship_id', 'item', 'side', 'user_id', 'statement', 'statement_hash', 'signed_at', 'ip_address', 'user_agent'];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
