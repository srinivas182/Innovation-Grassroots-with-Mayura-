<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S41b A task inside a milestone, with an owner and a due date.
 *
 * @property int $id
 * @property int $plan_milestone_id
 * @property string $title
 * @property int|null $owner_id
 * @property Carbon|null $due_on
 * @property Carbon|null $done_at
 * @property int|null $done_by
 * @property int $position
 * @property-read PlanMilestone $milestone
 * @property-read User|null $owner
 */
class PlanTask extends Model
{
    protected $fillable = ['plan_milestone_id', 'title', 'owner_id', 'due_on', 'done_at', 'done_by', 'position'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'done_at' => 'datetime', 'position' => 'integer'];
    }

    /** @return BelongsTo<PlanMilestone, $this> */
    public function milestone(): BelongsTo
    {
        return $this->belongsTo(PlanMilestone::class, 'plan_milestone_id');
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function late(): bool
    {
        return $this->done_at === null && $this->due_on !== null && $this->due_on->endOfDay()->isPast();
    }
}
