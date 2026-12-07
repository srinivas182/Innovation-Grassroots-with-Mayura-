<?php

namespace App\Modules\Ecosystem\Support;

use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\CohortGoal;
use App\Modules\Mentorship\Models\TeamGoal;

/** Cohort goals roll up automatically from the goals of the cohort's teams. */
final class CohortProgress
{
    /** @return list<array{id: int, title: string, metric: string, target: float, current: float, progress: int, dueOn: string|null, teams: int}> */
    public static function goals(Cohort $cohort): array
    {
        $teamIds = $cohort->teams()->pluck('teams.id');

        return $cohort->goals()->get()->map(function (CohortGoal $goal) use ($teamIds): array {
            $teamGoals = TeamGoal::whereIn('team_id', $teamIds)->where('metric', $goal->metric);
            $current = (float) (clone $teamGoals)->sum('current');
            $target = (float) $goal->target;

            return [
                'id' => $goal->id, 'title' => $goal->title, 'metric' => $goal->metric, 'target' => $target, 'current' => $current,
                'progress' => $target > 0 ? (int) min(100, round($current / $target * 100)) : 0,
                'dueOn' => $goal->due_on?->toDateString(), 'teams' => (clone $teamGoals)->distinct()->count('team_id'),
            ];
        })->values()->all();
    }
}
