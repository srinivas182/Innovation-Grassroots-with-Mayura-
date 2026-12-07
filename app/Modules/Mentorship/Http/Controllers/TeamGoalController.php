<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamGoal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Simple team goals; cohort goals roll up from these. */
class TeamGoalController extends Controller
{
    public function store(Request $request, Team $team): RedirectResponse
    {
        $this->member($request, $team);
        $data = $this->validated($request);
        $open = $team->goals()->get()->filter(fn (TeamGoal $g): bool => $g->progress() < 100)->count();
        if ($open >= TeamGoal::MAX_OPEN) {
            return back()->withErrors(['title' => 'Keep to '.TeamGoal::MAX_OPEN.' open goals. Finish or remove one first.']);
        }
        $team->goals()->create($data);

        return back();
    }

    public function update(Request $request, Team $team, TeamGoal $goal): RedirectResponse
    {
        $this->member($request, $team);
        abort_unless($goal->team_id === $team->id, 404);
        $goal->update($request->validate(['current' => ['required', 'numeric', 'min:0']]));

        return back();
    }

    public function destroy(Request $request, Team $team, TeamGoal $goal): RedirectResponse
    {
        $this->member($request, $team);
        abort_unless($goal->team_id === $team->id, 404);
        $goal->delete();

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'metric' => ['required', Rule::in(TeamGoal::METRICS)],
            'target' => ['required', 'numeric', 'min:1'],
            'current' => ['nullable', 'numeric', 'min:0'],
            'due_on' => ['nullable', 'date'],
        ]);
    }

    private function member(Request $request, Team $team): void
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($team->isMember($user) || $team->activeMentorship()?->mentor_id === $user->id, 403);
    }
}
