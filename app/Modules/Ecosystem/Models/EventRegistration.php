<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $event_id
 * @property int $user_id
 * @property string $status
 * @property Carbon|null $attended_at
 * @property Carbon|null $reminded_day_at
 * @property Carbon|null $reminded_hour_at
 * @property Carbon|null $created_at
 * @property-read Event $event
 * @property-read User $user
 */
class EventRegistration extends Model
{
    protected $fillable = ['event_id', 'user_id', 'status', 'attended_at', 'reminded_day_at', 'reminded_hour_at'];

    protected function casts(): array
    {
        return ['attended_at' => 'datetime', 'reminded_day_at' => 'datetime', 'reminded_hour_at' => 'datetime'];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
