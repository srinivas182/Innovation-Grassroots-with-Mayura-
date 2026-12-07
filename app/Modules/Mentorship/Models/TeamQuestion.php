<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A question from the team to its mentor.
 *
 * @property int $id
 * @property int $team_id
 * @property int $asked_by
 * @property string $title
 * @property string|null $body
 * @property string|null $answer
 * @property int|null $answered_by
 * @property Carbon|null $answered_at
 * @property Carbon $created_at
 * @property-read User $asker
 * @property-read User|null $answerer
 * @property-read Team $team
 */
class TeamQuestion extends Model
{
    protected $fillable = ['team_id', 'asked_by', 'title', 'body', 'answer', 'answered_by', 'answered_at'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    /** @return BelongsTo<User, $this> */
    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
