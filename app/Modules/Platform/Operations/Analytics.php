<?php

namespace App\Modules\Platform\Operations;

use App\Models\User;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\VentureUpdate;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Mentorship\Models\SessionLog;
use App\Modules\Mentorship\Models\WeeklyUpdate;
use App\Modules\Platform\Billing\Models\Invoice;
use App\Modules\Platform\Billing\Models\Plan;
use App\Modules\Platform\Models\Message;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** S8-A2 Funnel, engagement and revenue reports for the operator. Counts only; no names. */
class Analytics
{
    /**
     * Of the people who registered in the period, how many reached each step.
     *
     * @return list<array{step: string, people: int, percent: int}>
     */
    public static function funnel(Carbon $from, Carbon $to): array
    {
        $cohort = User::whereBetween('created_at', [$from, $to])->select('id');
        $registered = User::whereBetween('created_at', [$from, $to])->count();
        $ventures = Venture::whereIn('created_by', $cohort);
        $steps = [
            'Registered' => $registered,
            'Mobile verified' => User::whereBetween('created_at', [$from, $to])->whereNotNull('mobile_verified_at')->count(),
            'Finished a course' => Enrollment::whereIn('user_id', $cohort)->whereNotNull('completed_at')->distinct()->count('user_id'),
            'Joined a team' => DB::table('team_members')->whereIn('user_id', $cohort)->distinct()->count('user_id'),
            'Submitted a venture' => (clone $ventures)->whereNotNull('submitted_at')->distinct()->count('created_by'),
            'Listed for investors' => (clone $ventures)->where('status', VentureStatus::Live->value)->distinct()->count('created_by'),
            'Funded' => (clone $ventures)->whereIn('id', FundingRound::verified()->select('venture_id'))->distinct()->count('created_by'),
        ];
        $rows = [];
        foreach ($steps as $step => $people) {
            $rows[] = ['step' => $step, 'people' => $people, 'percent' => $registered > 0 ? (int) round($people / $registered * 100) : 0];
        }

        return $rows;
    }

    /**
     * Week by week, newest first.
     *
     * @return list<array{week: string, activePeople: int, sessionsLogged: int, weeklyUpdates: int, ventureUpdates: int, messages: int}>
     */
    public static function engagement(int $weeks = 12): array
    {
        $rows = [];
        $start = now('Africa/Johannesburg')->startOfWeek();
        for ($i = 0; $i < $weeks; $i++) {
            $from = $start->copy()->subWeeks($i);
            $to = $from->copy()->endOfWeek();
            $rows[] = [
                'week' => $from->toDateString(),
                'activePeople' => DB::table('user_activity_days')->whereBetween('day', [$from->toDateString(), $to->toDateString()])->distinct()->count('user_id'),
                'sessionsLogged' => SessionLog::whereBetween('created_at', [$from, $to])->count(),
                'weeklyUpdates' => WeeklyUpdate::whereBetween('created_at', [$from, $to])->count(),
                'ventureUpdates' => VentureUpdate::whereBetween('submitted_at', [$from, $to])->count(),
                'messages' => Message::whereBetween('created_at', [$from, $to])->count(),
            ];
        }

        return $rows;
    }

    /**
     * Paid invoices by month and plan audience, in rand including VAT, newest first.
     *
     * @return list<array{month: string, audience: string, invoices: int, rands: int}>
     */
    public static function revenue(int $months = 12): array
    {
        $from = now('Africa/Johannesburg')->startOfMonth()->subMonths($months - 1);
        $audiences = Plan::pluck('audience', 'id');
        /** @var array<string, array{month: string, audience: string, invoices: int, cents: int}> $rows */
        $rows = [];
        foreach (Invoice::where('status', 'paid')->where('paid_at', '>=', $from)->get(['plan_id', 'paid_at', 'total_cents']) as $invoice) {
            $month = $invoice->paid_at?->timezone('Africa/Johannesburg')->format('Y-m') ?? 'unknown';
            $audience = (string) ($audiences[$invoice->plan_id] ?? 'other');
            $key = $month.'|'.$audience;
            $row = $rows[$key] ?? ['month' => $month, 'audience' => Plan::AUDIENCES[$audience] ?? $audience, 'invoices' => 0, 'cents' => 0];
            $rows[$key] = ['month' => $row['month'], 'audience' => $row['audience'], 'invoices' => $row['invoices'] + 1, 'cents' => $row['cents'] + $invoice->total_cents];
        }
        krsort($rows);

        return array_values(array_map(fn (array $r): array => ['month' => $r['month'], 'audience' => $r['audience'], 'invoices' => $r['invoices'], 'rands' => intdiv($r['cents'], 100)], $rows));
    }
}
