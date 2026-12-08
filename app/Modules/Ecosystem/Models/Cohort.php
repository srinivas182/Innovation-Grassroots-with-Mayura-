<?php

namespace App\Modules\Ecosystem\Models;

use App\Modules\Mentorship\Models\Team;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $programme_id
 * @property string $name
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 * @property string $invite_code
 * @property bool $is_pilot
 * @property-read Programme $programme
 */
class Cohort extends Model
{
    protected $fillable = ['programme_id', 'name', 'starts_on', 'ends_on', 'invite_code', 'is_pilot'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'is_pilot' => 'boolean'];
    }

    /** @return BelongsTo<Programme, $this> */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    /** @return HasMany<CohortParticipant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(CohortParticipant::class)->orderBy('name');
    }

    /** @return BelongsToMany<Team, $this> */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'cohort_teams')->withTimestamps();
    }

    /** @return HasMany<CohortGoal, $this> */
    public function goals(): HasMany
    {
        return $this->hasMany(CohortGoal::class);
    }

    public static function newInviteCode(): string
    {
        do {
            $code = Str::upper(Str::random(8));
        } while (self::where('invite_code', $code)->exists());

        return $code;
    }
}
