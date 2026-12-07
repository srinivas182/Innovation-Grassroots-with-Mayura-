<?php

namespace App\Modules\Mentorship\Models;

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
 * @property Carbon|null $reminded_day_at
 * @property Carbon|null $reminded_hour_at
 * @property Carbon $created_at
 * @property-read Team $team
 * @property-read Mentorship $mentorship
 * @property-read SessionLog|null $log
 */
class Meeting extends Model
{
    protected $fillable = ['team_id', 'mentorship_id', 'booked_by', 'starts_at', 'minutes', 'join_url', 'provider', 'agenda', 'status', 'reminded_day_at', 'reminded_hour_at'];

    public const LENGTHS = [30, 45, 60];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'reminded_day_at' => 'datetime', 'reminded_hour_at' => 'datetime'];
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

    public function endsAt(): Carbon
    {
        return $this->starts_at->copy()->addMinutes($this->minutes);
    }
}
