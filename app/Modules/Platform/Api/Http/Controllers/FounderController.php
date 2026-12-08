<?php

namespace App\Modules\Platform\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Milestones\Milestones;
use App\Modules\Investing\Models\VentureUpdate;
use App\Modules\Investing\PostInvestment\Updates;
use App\Modules\Mentorship\Models\TeamGoal;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** S16.2 The founder's home: team goals with their traffic light, and each venture's updates and milestones. */
class FounderController extends Controller
{
    public function goals(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $teams = DB::table('team_members')->where('user_id', $user->id)->pluck('team_id');
        $goals = TeamGoal::with('team:id,name')->whereIn('team_id', $teams)->orderBy('due_on')->get();

        return response()->json(['goals' => $goals->map(fn (TeamGoal $g): array => [
            'id' => $g->id, 'team' => $g->team->name, 'title' => $g->title, 'metric' => $g->metric, 'current' => $g->current, 'target' => $g->target,
            'dueOn' => $g->due_on?->toDateString(), 'progress' => $g->progress(), 'status' => $g->status(), 'light' => $g->light(),
        ])->values()]);
    }

    public function ventures(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $period = Updates::currentPeriod();

        return response()->json(['ventures' => MeController::ventures($user)->orderBy('name')->get()->map(function (Venture $v) use ($period): array {
            $owes = Updates::owes($v, $period);
            $sent = VentureUpdate::where('venture_id', $v->id)->whereDate('period', $period)->exists();

            return [
                'slug' => $v->slug, 'name' => $v->name, 'stage' => $v->stage, 'status' => $v->status,
                'update' => ! $owes ? null : ['month' => $period->format('F Y'), 'dueOn' => Updates::due($period)->toDateString(),
                    'status' => $sent ? 'sent' : (now()->gt(Updates::due($period)) ? 'late' : 'due'), 'streak' => Updates::streak($v), 'path' => '/ventures/'.$v->slug.'/updates'],
                'milestones' => Milestones::present(Milestones::current($v)),
            ];
        })->values()]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
