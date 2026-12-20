<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
 * @property Carbon|null $at_risk_notified_at
 * @property Carbon|null $created_at
 * @property-read Team $team
 */
class TeamGoal extends Model
{
    public const METRICS = ['customers', 'revenue', 'jobs', 'pilots', 'users', 'other'];

    /** A team keeps at most three open goals, so it stays focused. */
    public const MAX_OPEN = 3;

    /** Suggested goals for each venture stage: [title, metric, target]. */
    public const TEMPLATES = [
        'idea' => [['Talk to 20 potential customers', 'customers', 20], ['Find 5 people who say they would pay', 'customers', 5], ['Test the idea with 50 users', 'users', 50]],
        'prototype' => [['10 people using the prototype every week', 'users', 10], ['First 3 paying customers', 'customers', 3], ['Agree 1 pilot', 'pilots', 1]],
        'pilot' => [['Complete 2 pilots', 'pilots', 2], ['R20 000 in revenue', 'revenue', 20000], ['Create 2 jobs', 'jobs', 2]],
        'raise' => [['R100 000 monthly revenue', 'revenue', 100000], ['50 paying customers', 'customers', 50], ['Create 5 jobs', 'jobs', 5]],
    ];

    protected $fillable = ['team_id', 'title', 'metric', 'target', 'current', 'due_on', 'at_risk_notified_at'];

    protected function casts(): array
    {
        return ['target' => 'decimal:2', 'current' => 'decimal:2', 'due_on' => 'date', 'at_risk_notified_at' => 'datetime'];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * Early warning: at the current pace, where will this goal be on its due date?
     *
     * @return array{projected: float, willMeet: bool}|null Null when there is no due date or it has passed.
     */
    public function projection(): ?array
    {
        if ($this->due_on === null || $this->due_on->isPast() || $this->created_at === null || $this->progress() >= 100) {
            return null;
        }
        // QA E2E-15 No forecast in the first week or tenth of the time, when there is no pace to measure yet.
        $total = max(1, $this->created_at->diffInDays($this->due_on));
        if ($this->created_at->diffInDays(now()) < max(7, $total / 10)) {
            return null;
        }
        $elapsed = max(1, $this->created_at->diffInDays(now()));
        $remaining = max(0, now()->diffInDays($this->due_on));
        $projected = (float) $this->current + ((float) $this->current / $elapsed) * $remaining;

        return ['projected' => round($projected, 1), 'willMeet' => $projected >= (float) $this->target];
    }

    /**
     * Traffic light: green on track or done, amber at risk, red overdue.
     * QA GE-027 A goal that will miss its date at the current pace is amber, even if its own status still says on track.
     */
    public function light(): string
    {
        $status = $this->status();
        if ($status === 'on_track' && ($this->projection()['willMeet'] ?? true) === false) {
            return 'amber';
        }

        return match ($status) {
            'done', 'on_track' => 'green',
            'at_risk' => 'amber',
            default => 'red',
        };
    }

    /** Open goals in the quarter a due date falls in (no due date counts as this quarter). */
    public static function openInQuarter(Team $team, ?Carbon $due, ?int $ignore = null): int
    {
        $day = $due ?? now();
        $start = $day->copy()->firstOfQuarter();
        $end = $day->copy()->lastOfQuarter()->endOfDay();

        return $team->goals()->get()->filter(function (TeamGoal $g) use ($start, $end, $ignore): bool {
            if ($g->id === $ignore || $g->progress() >= 100) {
                return false;
            }
            $date = $g->due_on ?? $g->created_at ?? now();

            return $date->between($start, $end);
        })->count();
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

        if ($this->progress() + 10 < ($elapsed / $total * 100)) {
            return 'at_risk';
        }

        // QA E2E-15 One answer everywhere: a goal that will miss its date at this pace is at risk, so the badge and the warning agree.
        return ($this->projection()['willMeet'] ?? true) === false ? 'at_risk' : 'on_track';
    }
}
