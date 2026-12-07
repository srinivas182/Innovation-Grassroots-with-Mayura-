<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A simple team goal (title, metric, target, current value, due date).
 * The full goals module arrives in Sprint 4.
 *
 * @property int $id
 * @property int $team_id
 * @property string $title
 * @property string $metric
 * @property string $target
 * @property string $current
 * @property Carbon|null $due_on
 */
class TeamGoal extends Model
{
    public const METRICS = ['customers', 'revenue', 'jobs', 'pilots', 'users', 'other'];

    protected $fillable = ['team_id', 'title', 'metric', 'target', 'current', 'due_on'];

    protected function casts(): array
    {
        return ['target' => 'decimal:2', 'current' => 'decimal:2', 'due_on' => 'date'];
    }

    public function progress(): int
    {
        return (float) $this->target > 0 ? (int) min(100, round((float) $this->current / (float) $this->target * 100)) : 0;
    }

    public function status(): string
    {
        if ($this->progress() >= 100) {
            return 'done';
        }
        if ($this->due_on === null) {
            return 'on_track';
        }
        if ($this->due_on->isPast()) {
            return 'overdue';
        }

        // Behind if less progress than time elapsed since the goal was set.
        $total = max(1, $this->created_at?->diffInDays($this->due_on) ?? 1);
        $elapsed = $this->created_at?->diffInDays(now()) ?? 0;

        return $this->progress() + 10 < ($elapsed / $total * 100) ? 'at_risk' : 'on_track';
    }
}
