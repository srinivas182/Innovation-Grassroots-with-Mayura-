<?php

namespace App\Modules\Platform\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** S16.1 Who is signed in, which homes the app shows, and a count for each. */
class MeController extends Controller
{
    /** App home => the roles that open it. Everyone can learn. */
    public const HOMES = ['learner' => null, 'founder' => ['founder'], 'mentor' => ['mentor'], 'investor' => ['investor']];

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $roles = $user->roleNames();
        $homes = array_keys(array_filter(self::HOMES, fn (?array $need): bool => $need === null || array_intersect($need, $roles) !== []));

        return response()->json([
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'roles' => $roles, 'homes' => $homes, 'lowDataMode' => $user->low_data_mode,
            'unread' => UserNotification::where('user_id', $user->id)->whereNull('read_at')->count(),
            'summary' => array_map(fn (callable $c): array => $c(), array_intersect_key([
                'learner' => fn (): array => [
                    'inProgress' => Enrollment::where('user_id', $user->id)->whereNull('completed_at')->count(),
                    'certificates' => Certificate::where('user_id', $user->id)->count(),
                ],
                'founder' => fn (): array => ['ventures' => self::ventures($user)->count()],
                'mentor' => fn (): array => [
                    'teams' => Mentorship::where('mentor_id', $user->id)->where('status', 'active')->count(),
                    'upcomingSessions' => Meeting::whereIn('mentorship_id', Mentorship::where('mentor_id', $user->id)->select('id'))->where('starts_at', '>=', now())->where('status', 'scheduled')->count(),
                    'toRecommend' => Milestone::where('mentor_id', $user->id)->where('status', 'submitted')->count(),
                ],
                'investor' => fn (): array => [
                    'investments' => Commitment::where('user_id', $user->id)->where('status', 'closed')->count(),
                    'openVotes' => Milestone::where('status', 'voting')->whereIn('milestone_plan_id', DB::table('escrow_payments')
                        ->join('commitments', 'commitments.id', '=', 'escrow_payments.commitment_id')->where('commitments.user_id', $user->id)
                        ->whereNotNull('escrow_payments.milestone_plan_id')->select('escrow_payments.milestone_plan_id'))->count(),
                ],
            ], array_flip($homes))),
        ]);
    }

    /** @return Builder<Venture> */
    public static function ventures(User $user): Builder
    {
        return Venture::where(fn ($q) => $q->where('created_by', $user->id)
            ->orWhereIn('team_id', DB::table('team_members')->where('user_id', $user->id)->select('team_id')));
    }
}
