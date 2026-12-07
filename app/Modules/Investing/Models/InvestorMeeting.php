<?php

namespace App\Modules\Investing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A meeting an investor asked for; the founders choose one of the proposed times (S6-C1).
 *
 * @property int $id
 * @property int $venture_id
 * @property int $user_id
 * @property string $agenda
 * @property list<string> $proposed_times
 * @property Carbon|null $scheduled_at
 * @property string|null $join_url
 * @property string $status
 * @property Carbon|null $created_at
 * @property-read User $user
 */
class InvestorMeeting extends Model
{
    protected $fillable = ['venture_id', 'user_id', 'agenda', 'proposed_times', 'scheduled_at', 'join_url', 'status'];

    protected function casts(): array
    {
        return ['proposed_times' => 'array', 'scheduled_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
