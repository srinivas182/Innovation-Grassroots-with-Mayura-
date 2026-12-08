<?php

namespace App\Modules\Platform\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Investing\Milestones\MilestoneReviews;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\TeamGoal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** S16.2 The mentor's home: sessions, teams with their goals, and milestones waiting for a recommendation. */
class MentorController extends Controller
{
    public function sessions(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $meetings = Meeting::with('team:id,name')->whereIn('mentorship_id', Mentorship::where('mentor_id', $user->id)->select('id'))
            ->where('status', 'scheduled')->where('starts_at', '>=', now()->subHour())->orderBy('starts_at')->limit(30)->get();

        return response()->json(['sessions' => $meetings->map(fn (Meeting $m): array => [
            'id' => $m->id, 'team' => $m->team->name, 'startsAt' => $m->starts_at->toIso8601String(), 'minutes' => $m->minutes, 'joinUrl' => $m->join_url, 'agenda' => $m->agenda,
        ])->values()]);
    }

    public function teams(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $mentorships = Mentorship::with('team:id,name,slug')->where('mentor_id', $user->id)->where('status', 'active')->get();

        return response()->json(['teams' => $mentorships->map(function (Mentorship $m): array {
            $lights = TeamGoal::where('team_id', $m->team_id)->get()->countBy(fn (TeamGoal $g): string => $g->light());

            return ['team' => $m->team->name, 'slug' => $m->team->slug, 'since' => $m->started_at->toDateString(),
                'goals' => ['green' => $lights['green'] ?? 0, 'amber' => $lights['amber'] ?? 0, 'red' => $lights['red'] ?? 0]];
        })->values()]);
    }

    public function milestones(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $waiting = Milestone::with('plan.venture')->where('mentor_id', $user->id)->where('status', 'submitted')->orderBy('submitted_at')->get();

        return response()->json(['milestones' => $waiting->map(fn (Milestone $m): array => [
            'id' => $m->id, 'venture' => $m->plan->venture->name, 'position' => $m->position, 'title' => $m->title, 'evidenceRequired' => $m->evidence_required,
            'evidence' => $m->evidence_text, 'summary' => $m->evidence_summary, 'submittedOn' => $m->submitted_at?->toDateString(),
            'decideBy' => MilestoneReviews::decideBy($m)->toDateString(), 'path' => '/milestones/'.$m->id,
        ])->values()]);
    }

    public function recommend(Request $request, Milestone $milestone, MilestoneReviews $reviews): JsonResponse
    {
        $data = $request->validate(['recommends' => ['required', 'boolean'], 'note' => ['required', 'string', 'max:2000']]);
        $reviews->recommend($milestone, $this->user($request), (bool) $data['recommends'], $data['note']);

        return response()->json(['status' => $milestone->fresh()?->status]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
