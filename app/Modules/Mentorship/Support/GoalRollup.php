<?php

namespace App\Modules\Mentorship\Support;

use App\Modules\Mentorship\Models\TeamGoal;
use Illuminate\Support\Collection;

/** Rolls team goals up to a mentor, a cohort or the whole platform, with traffic lights. */
final class GoalRollup
{
    /**
     * @param  Collection<int, int>|list<int>|null  $teamIds  Null for the whole platform.
     * @return array{green: int, amber: int, red: int, done: int, total: int, attention: list<array{id: int, title: string, team: string, teamSlug: string, light: string, progress: int, due: string|null, willMeet: bool|null}>}
     */
    public static function for(Collection|array|null $teamIds): array
    {
        $goals = TeamGoal::with('team:id,name,slug')->when($teamIds !== null, fn ($q) => $q->whereIn('team_id', $teamIds))->get();
        $counts = ['green' => 0, 'amber' => 0, 'red' => 0, 'done' => 0];
        $attention = [];
        foreach ($goals as $g) {
            $status = $g->status();
            $status === 'done' ? $counts['done']++ : $counts[$g->light()]++;
            $projection = $g->projection();
            if (in_array($status, ['at_risk', 'overdue'], true) || ($projection !== null && ! $projection['willMeet'])) {
                $attention[] = [
                    'id' => $g->id, 'title' => $g->title, 'team' => $g->team->name, 'teamSlug' => $g->team->slug, 'light' => $g->light(),
                    'progress' => $g->progress(), 'due' => $g->due_on?->toDateString(), 'willMeet' => $projection['willMeet'] ?? null,
                ];
            }
        }
        usort($attention, fn (array $a, array $b): int => [$a['light'] === 'red' ? 0 : 1, $a['due'] ?? '9'] <=> [$b['light'] === 'red' ? 0 : 1, $b['due'] ?? '9']);

        return $counts + ['total' => $goals->count(), 'attention' => array_slice($attention, 0, 50)];
    }
}
