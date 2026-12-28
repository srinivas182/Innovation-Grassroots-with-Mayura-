<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A mentoring session booked from the mentor's availability.
 *
 * @property int $id
 * @property int $team_id
 * @property int $mentorship_id
 * @property int|null $booked_by
 * @property Carbon $starts_at
 * @property int $minutes
 * @property string $join_url
 * @property string $provider
 * @property string|null $agenda
 * @property string $status
 * @property int|null $cancelled_by
 * @property Carbon|null $cancelled_at
 * @property string|null $cancel_reason
 * @property Carbon|null $reminded_day_at
 * @property Carbon|null $reminded_hour_at
 * @property Carbon $created_at
 * @property-read Team $team
 * @property-read Mentorship $mentorship
 * @property-read SessionLog|null $log
 * @property-read User|null $canceller
 */
class Meeting extends Model
{
    protected $fillable = ['team_id', 'mentorship_id', 'booked_by', 'starts_at', 'minutes', 'join_url', 'provider', 'agenda', 'status', 'reminded_day_at', 'reminded_hour_at',
        'cancelled_by', 'cancelled_at', 'cancel_reason'];

    public const LENGTHS = [30, 45, 60];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'reminded_day_at' => 'datetime', 'reminded_hour_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<Mentorship, $this> */
    public function mentorship(): BelongsTo
    {
        return $this->belongsTo(Mentorship::class);
    }

    /** @return HasOne<SessionLog, $this> */
    public function log(): HasOne
    {
        return $this->hasOne(SessionLog::class);
    }

    /** @return HasMany<SessionAction, $this> */
    public function actions(): HasMany
    {
        return $this->hasMany(SessionAction::class);
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** S53 Labels for the session history filters. */
    public const OUTCOMES = ['completed' => 'Completed', 'cancelled' => 'Cancelled', 'not_marked' => 'Not marked done'];

    /**
     * S53 What happened to the session, for the history: upcoming, completed, cancelled, or not marked done
     * (the time has passed but nobody marked it finished, so it may have been missed).
     */
    public function outcome(): string
    {
        return match (true) {
            $this->status === 'completed' => 'completed',
            $this->status === 'cancelled' => 'cancelled',
            $this->endsAt()->isFuture() => 'upcoming',
            default => 'not_marked',
        };
    }

    public function endsAt(): Carbon
    {
        return $this->starts_at->copy()->addMinutes($this->minutes);
    }
}
