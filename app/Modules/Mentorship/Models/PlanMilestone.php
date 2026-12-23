<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * S41b A milestone on the team's plan board: tasks inside, an owner, a due date, comments, and both sides' sign-off.
 * To do → Doing → Needs review (all tasks ticked, or sent by the team) → Done (the mentor approved and both signed).
 *
 * @property int $id
 * @property int $team_id
 * @property string $title
 * @property string|null $done_when
 * @property Carbon|null $starts_on
 * @property Carbon|null $due_on
 * @property int $position
 * @property string $status
 * @property int|null $owner_id
 * @property string|null $review_note
 * @property int|null $team_signed_by
 * @property Carbon|null $team_signed_at
 * @property int|null $mentor_signed_by
 * @property Carbon|null $mentor_signed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Team $team
 * @property-read User|null $owner
 */
class PlanMilestone extends Model
{
    public const STATUSES = ['todo' => 'To do', 'doing' => 'Doing', 'review' => 'Needs review', 'done' => 'Done'];

    protected $fillable = ['team_id', 'title', 'done_when', 'starts_on', 'due_on', 'position', 'status', 'owner_id', 'review_note',
        'team_signed_by', 'team_signed_at', 'mentor_signed_by', 'mentor_signed_at'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'due_on' => 'date', 'team_signed_at' => 'datetime', 'mentor_signed_at' => 'datetime', 'position' => 'integer'];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<PlanTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(PlanTask::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<PlanComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(PlanComment::class)->orderBy('id');
    }

    /** Percent done: ticked tasks, or 100 once done, or 0 with no tasks yet. */
    public function progress(): int
    {
        if ($this->status === 'done') {
            return 100;
        }
        $tasks = $this->relationLoaded('tasks') ? $this->tasks : $this->tasks()->get();

        return $tasks->isEmpty() ? 0 : (int) round($tasks->whereNotNull('done_at')->count() / $tasks->count() * 100);
    }

    public function late(): bool
    {
        return $this->status !== 'done' && $this->due_on !== null && $this->due_on->endOfDay()->isPast();
    }
}
