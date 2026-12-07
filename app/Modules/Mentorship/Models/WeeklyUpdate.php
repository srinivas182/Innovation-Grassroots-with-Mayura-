<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A short weekly update from the team, confirmed by the mentor.
 *
 * @property int $id
 * @property int $team_id
 * @property int $author_id
 * @property Carbon $week_of
 * @property string $wins
 * @property string|null $blockers
 * @property string|null $asks
 * @property int|null $confirmed_by
 * @property Carbon|null $confirmed_at
 * @property string|null $mentor_note
 * @property-read User $author
 */
class WeeklyUpdate extends Model
{
    protected $fillable = ['team_id', 'author_id', 'week_of', 'wins', 'blockers', 'asks', 'confirmed_by', 'confirmed_at', 'mentor_note'];

    protected function casts(): array
    {
        return ['week_of' => 'date', 'confirmed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
