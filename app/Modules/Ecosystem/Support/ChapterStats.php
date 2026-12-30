<?php

namespace App\Modules\Ecosystem\Support;

use App\Models\User;
use App\Modules\Ecosystem\Models\ChallengeSubmission;
use App\Modules\Ecosystem\Models\Event;
use App\Modules\Ecosystem\Models\EventRegistration;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Learning\Models\Enrollment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * S7-B1 Campus chapter figures: the ambassadors' leaderboard (points and badges only,
 * decision 2) and the participation report for the institution (counts, no personal data).
 */
final class ChapterStats
{
    public const POINTS = ['signup' => 10, 'course' => 5, 'event' => 3, 'entry' => 15];

    /** @var array<string, array{0: string, 1: int, 2: string}> badge => [label, threshold, measure] */
    public const BADGES = [
        'starter' => ['First sign-up', 1, 'signups'], 'connector' => ['Connector: 10 sign-ups', 10, 'signups'],
        'champion' => ['Champion: 50 sign-ups', 50, 'signups'], 'teacher' => ['Teacher: 10 courses finished by your sign-ups', 10, 'courses'],
    ];

    /**
     * S61 Challenge entries by the given people (alone or for a team they are in), optionally within dates.
     *
     * @param  Collection<int, int>|list<int>  $ids
     */
    public static function entries(Collection|array $ids, ?Carbon $start = null, ?Carbon $end = null): int
    {
        $q = ChallengeSubmission::whereIn('user_id', $ids)->whereNotNull('submitted_at');
        if ($start !== null && $end !== null) {
            $q->whereBetween('submitted_at', [$start, $end]);
        }

        return $q->count();
    }

    /** @return list<array{name: string, code: string, signups: int, courses: int, events: int, entries: int, points: int, badges: list<string>}> */
    public static function leaderboard(Organisation $chapter): array
    {
        $rows = [];
        foreach (ReferralCode::with('user:id,name')->where('organisation_id', $chapter->id)->get() as $code) {
            $referred = User::where('referred_by', $code->user_id)->where('referred_organisation_id', $chapter->id);
            $ids = (clone $referred)->pluck('id');
            $signups = (clone $referred)->whereNotNull('mobile_verified_at')->whereNull('referral_flag')->count();
            $courses = Enrollment::whereIn('user_id', $ids)->whereNotNull('completed_at')->count();
            $events = EventRegistration::whereIn('user_id', $ids)->whereNotNull('attended_at')
                ->whereIn('event_id', Event::where('organisation_id', $chapter->id)->select('id'))->count();
            // S61 Township jobs story: a challenge entry by someone you brought in counts too.
            $entries = self::entries($ids);
            $measures = ['signups' => $signups, 'courses' => $courses];
            $badges = [];
            foreach (self::BADGES as [$label, $threshold, $measure]) {
                if ($measures[$measure] >= $threshold) {
                    $badges[] = $label;
                }
            }
            $rows[] = [
                'name' => $code->user->name, 'code' => $code->code, 'signups' => $signups, 'courses' => $courses, 'events' => $events, 'entries' => $entries,
                'points' => $signups * self::POINTS['signup'] + $courses * self::POINTS['course'] + $events * self::POINTS['event'] + $entries * self::POINTS['entry'], 'badges' => $badges,
            ];
        }
        usort($rows, fn (array $a, array $b): int => $b['points'] <=> $a['points']);

        return $rows;
    }

    /**
     * Participation by month: sign-ups, verified, courses finished, people in teams, event attendance.
     *
     * @return list<array{month: string, signups: int, verified: int, coursesCompleted: int, inTeams: int, eventsAttended: int}>
     */
    public static function participation(Organisation $chapter): array
    {
        $members = User::where('referred_organisation_id', $chapter->id)
            ->orWhereIn('id', DB::table('organisation_user')->where('organisation_id', $chapter->id)->select('user_id'))->get(['id', 'created_at', 'mobile_verified_at']);
        $ids = $members->pluck('id');
        /** @var array<string, array<string, int>> $counts metric => month => count */
        $counts = [];
        $bump = function (?\DateTimeInterface $at, string $key) use (&$counts): void {
            if ($at !== null) {
                $month = $at->format('Y-m');
                $counts[$key][$month] = ($counts[$key][$month] ?? 0) + 1;
            }
        };
        foreach ($members as $m) {
            $bump($m->created_at, 'signups');
            $bump($m->mobile_verified_at, 'verified');
        }
        foreach (Enrollment::whereIn('user_id', $ids)->whereNotNull('completed_at')->get(['completed_at']) as $e) {
            $bump($e->completed_at, 'coursesCompleted');
        }
        foreach (DB::table('team_members')->whereIn('user_id', $ids)->get(['joined_at']) as $t) {
            $bump($t->joined_at === null ? null : Carbon::parse((string) $t->joined_at), 'inTeams');
        }
        foreach (EventRegistration::whereIn('user_id', $ids)->whereNotNull('attended_at')->whereIn('event_id', Event::where('organisation_id', $chapter->id)->select('id'))->get(['attended_at']) as $r) {
            $bump($r->attended_at, 'eventsAttended');
        }
        $months = [];
        foreach ($counts as $byMonth) {
            $months += array_flip(array_keys($byMonth));
        }
        ksort($months);
        $rows = [];
        foreach (array_keys($months) as $month) {
            $month = (string) $month;
            $rows[] = [
                'month' => $month,
                'signups' => $counts['signups'][$month] ?? 0,
                'verified' => $counts['verified'][$month] ?? 0,
                'coursesCompleted' => $counts['coursesCompleted'][$month] ?? 0,
                'inTeams' => $counts['inTeams'][$month] ?? 0,
                'eventsAttended' => $counts['eventsAttended'][$month] ?? 0,
            ];
        }

        return $rows;
    }
}
