<?php

namespace App\Modules\Ecosystem\Pilot;

use App\Modules\Ecosystem\Models\CheckinSurvey;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Platform\Launch\Models\UatReport;
use App\Modules\Platform\Models\SafeguardingCase;
use Illuminate\Support\Facades\DB;

/**
 * S11.2 Weekly health of a pilot cohort: who was invited, who joined and is active, what they set
 * and held, what they told us, and what is still open. Onboarding is complete when at least 90%
 * of invited participants have joined.
 */
class PilotHealth
{
    public const ONBOARDED = 0.9;

    /**
     * @return array{cohort: string, organisation: string, invited: int, joined: int, joinedPercent: int, active7: int, teams: int, goals: int, sessions: int, sessions7: int, checkins: int, nps: int|null, open: int, onboarded: bool, comments: list<array{day: int, score: int|null, hard: string|null, wish: string|null}>}
     */
    public static function for(Cohort $cohort): array
    {
        $cohort->loadMissing('programme.organisation');
        $invited = $cohort->participants()->count();
        $userIds = $cohort->participants()->whereNotNull('user_id')->whereNotNull('joined_at')->pluck('user_id')->map(fn ($id): int => (int) $id)->all();
        $teamIds = DB::table('cohort_teams')->where('cohort_id', $cohort->id)->pluck('team_id')->all();
        $answered = CheckinSurvey::whereIn('user_id', $userIds)->whereNotNull('answered_at')->latest('answered_at')->get();
        $joined = count($userIds);

        return [
            'cohort' => $cohort->name,
            'organisation' => $cohort->programme->organisation->name,
            'invited' => $invited,
            'joined' => $joined,
            'joinedPercent' => $invited === 0 ? 0 : (int) round($joined / $invited * 100),
            'active7' => DB::table('user_activity_days')->whereIn('user_id', $userIds)->where('day', '>=', now()->subDays(6)->toDateString())->distinct()->count('user_id'),
            'teams' => count($teamIds),
            'goals' => DB::table('team_goals')->whereIn('team_id', $teamIds)->count(),
            'sessions' => DB::table('session_logs')->whereIn('team_id', $teamIds)->count(),
            'sessions7' => DB::table('session_logs')->whereIn('team_id', $teamIds)->where('created_at', '>=', now()->subDays(7))->count(),
            'checkins' => $answered->count(),
            'nps' => CheckinSurvey::nps($answered->pluck('score')->filter(fn ($s): bool => $s !== null)->map(fn ($s): int => (int) $s)->values()->all()),
            // Problems the participants raised that are not closed: testing reports and disputes.
            'open' => UatReport::whereIn('user_id', $userIds)->whereIn('status', UatReport::UNRESOLVED)->count()
                + SafeguardingCase::whereIn('reporter_id', $userIds)->where('kind', 'dispute')->whereIn('status', SafeguardingCase::ACTIVE)->count(),
            'onboarded' => $invited > 0 && $joined / $invited >= self::ONBOARDED,
            'comments' => $answered->filter(fn (CheckinSurvey $s): bool => $s->hard !== null || $s->wish !== null)->take(20)
                ->map(fn (CheckinSurvey $s): array => ['day' => $s->day, 'score' => $s->score, 'hard' => $s->hard, 'wish' => $s->wish])->values()->all(),
        ];
    }
}
