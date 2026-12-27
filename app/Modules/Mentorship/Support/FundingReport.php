<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\MentorFund;
use App\Modules\Mentorship\Models\MentorFundMentor;
use App\Modules\Mentorship\Models\MentorInvestment;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\MoneyRequest;
use App\Modules\Mentorship\Models\OrganisationMentor;
use App\Modules\Mentorship\Models\PlanMilestone;
use App\Modules\Mentorship\Models\PlanTask;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * S48 Funding transparency and mentor contribution (minutes 23 Dec, points 10 and 11): money by month and quarter,
 * supplier payments, history as CSV, and what a mentor has put into each team: sessions, hours, progress, money and
 * milestones. Never bank or contact details.
 */
final class FundingReport
{
    /**
     * @param  Collection<int, MentorInvestment>  $spends
     * @return array{months: list<array{label: string, amount: int}>, quarters: list<array{label: string, amount: int}>}
     */
    public static function periods(Collection $spends): array
    {
        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $d = now()->startOfMonth()->subMonthsNoOverflow($i);
            $months[] = ['label' => $d->format('M Y'), 'amount' => (int) $spends->filter(fn (MentorInvestment $s): bool => $s->spent_on->format('Y-m') === $d->format('Y-m'))->sum('amount')];
        }
        $quarters = [];
        for ($i = 3; $i >= 0; $i--) {
            $d = now()->firstOfQuarter()->subMonthsNoOverflow($i * 3);
            $end = $d->copy()->lastOfQuarter();
            $quarters[] = ['label' => 'Q'.$d->quarter.' '.$d->year, 'amount' => (int) $spends->filter(fn (MentorInvestment $s): bool => $s->spent_on->between($d, $end))->sum('amount')];
        }

        return ['months' => $months, 'quarters' => $quarters];
    }

    /**
     * Money paid straight to suppliers on the teams' requests: who, how much, for which team. No bank details.
     *
     * @param  Builder<MoneyRequest>  $query
     * @return list<array{supplier: string, team: string, amount: int, paidOn: string, purpose: string, confirmed: bool}>
     */
    public static function suppliers($query): array
    {
        return $query->with('team:id,name')->where('payee', 'supplier')->whereIn('status', ['paid', 'received'])->orderByDesc('paid_on')->limit(200)->get()
            ->map(fn (MoneyRequest $r): array => ['supplier' => (string) ($r->supplier_name ?? 'Supplier'), 'team' => $r->team->name ?? '', 'amount' => $r->amount,
                'paidOn' => $r->paid_on?->format('j M Y') ?? '', 'purpose' => $r->purpose, 'confirmed' => $r->status === 'received'])->values()->all();
    }

    /** @param  \Illuminate\Database\Eloquent\Collection<int, MentorInvestment>  $spends */
    public static function csv(\Illuminate\Database\Eloquent\Collection $spends): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['Date', 'Team', 'Mentor', 'Purpose', 'Description', 'Amount (R)', 'Receipt checked by HQ', 'Fund']);
        foreach ($spends->loadMissing('team:id,name', 'mentor:id,name') as $s) {
            $fund = $s->mentor_fund_id !== null ? MentorFund::find($s->mentor_fund_id)?->name : null;
            fputcsv($out, [$s->spent_on->toDateString(), $s->team->name ?? '', $s->mentor->name ?? '', MentorInvestment::CATEGORIES[$s->category] ?? $s->category,
                self::cell($s->description), $s->amount, $s->verified_at !== null ? 'yes' : 'no', $fund ?? 'Own money']);
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /**
     * A mentor's contribution, team by team.
     *
     * @return array<string, mixed>
     */
    public static function contribution(User $mentor): array
    {
        $mentorships = Mentorship::with('team:id,name,slug')->where('mentor_id', $mentor->id)->orderByDesc('started_at')->get();
        $spends = MentorInvestment::where('mentor_id', $mentor->id)->orderByDesc('spent_on')->get();
        $teams = $mentorships->map(function (Mentorship $m) use ($spends): array {
            $sessions = Meeting::where('team_id', $m->team_id)->where('mentorship_id', $m->id)->where('status', 'completed')->get(['minutes']);
            $milestones = PlanMilestone::where('team_id', $m->team_id)->get(['id', 'status']);
            $tasks = PlanTask::whereIn('plan_milestone_id', $milestones->pluck('id'))->get(['done_at']);

            return ['name' => $m->team->name, 'slug' => $m->team->slug, 'since' => $m->started_at->format('j M Y'), 'active' => $m->status === 'active',
                'sessions' => $sessions->count(), 'hours' => round($sessions->sum('minutes') / 60, 1),
                'progress' => $tasks->isEmpty() ? 0 : (int) round($tasks->whereNotNull('done_at')->count() / $tasks->count() * 100),
                'milestonesDone' => $milestones->where('status', 'done')->count(), 'milestones' => $milestones->count(),
                'funding' => (int) $spends->where('team_id', $m->team_id)->sum('amount')];
        })->values();

        return [
            'mentor' => ['id' => $mentor->id, 'name' => $mentor->name],
            'totals' => ['teams' => $teams->count(), 'sessions' => (int) $teams->sum('sessions'), 'hours' => round((float) $teams->sum('hours'), 1),
                'funding' => (int) $spends->sum('amount'), 'milestones' => (int) $teams->sum('milestonesDone'),
                'checked' => (int) $spends->whereNotNull('verified_at')->sum('amount')],
            'teams' => $teams,
            'periods' => self::periods($spends),
            'suppliers' => self::suppliers(MoneyRequest::where('mentor_id', $mentor->id)),
            'stakes' => self::stakes($mentorships->load('mentor:id,name')),
        ];
    }

    /**
     * Story 27 Dec: the stake each team agreed to, and whose name it is in (the funder, or the mentor with their own money).
     * Taken from the terms both sides saw when the mentor accepted. A share stake is earned only if the venture goes to market.
     *
     * @param  Collection<int, Mentorship>  $mentorships
     * @return list<array{team: string, mentor: string, stake: string, holder: string, when: string}>
     */
    public static function stakes(Collection $mentorships): array
    {
        return $mentorships->map(function (Mentorship $m): array {
            $terms = MentorshipRequest::where('team_id', $m->team_id)->where('mentor_id', $m->mentor_id)->where('status', 'accepted')->latest('id')->value('offer_terms') ?? [];
            $ask = is_array($terms) ? (string) ($terms['ask'] ?? 'none') : 'none';
            [$stake, $when] = match ($ask) {
                'equity' => [rtrim(rtrim(number_format((float) ($terms['equityPercent'] ?? 0), 2, '.', ''), '0'), '.').'% of the shares'
                    .(! empty($terms['vestingMonths']) ? ', vesting over '.(int) $terms['vestingMonths'].' months' : ''), 'Only if the venture goes to market'],
                'revenue_share' => [rtrim(rtrim(number_format((float) ($terms['revenueSharePercent'] ?? 0), 2, '.', ''), '0'), '.').'% of revenue'
                    .(! empty($terms['revenueShareCap']) ? ' up to R'.number_format((int) $terms['revenueShareCap'], 0, '.', ' ') : ''), 'From the team’s revenue'],
                default => ['Nothing asked in return', '—'],
            };

            return ['team' => $m->team->name, 'mentor' => $m->mentor->name, 'stake' => $stake, 'holder' => Funds::stakeHolder($m)['name'], 'when' => $when];
        })->values()->all();
    }

    /** The mentor, staff, admins of the mentor's organisations, and managers of a fund the mentor is in. */
    public static function canSeeContribution(User $viewer, User $mentor): bool
    {
        if ($viewer->is($mentor) || $viewer->can('staff')) {
            return true;
        }
        $orgIds = OrganisationMentor::where('mentor_id', $mentor->id)->where('status', 'active')->pluck('organisation_id')
            ->merge(MentorFund::whereIn('id', MentorFundMentor::where('mentor_id', $mentor->id)->whereIn('status', ['active', 'left'])->pluck('mentor_fund_id'))->pluck('organisation_id'))
            ->filter()->unique();
        $isAdmin = $orgIds->isNotEmpty() && DB::table('organisation_user')->where('user_id', $viewer->id)->where('role', 'admin')->whereIn('organisation_id', $orgIds)->exists();
        $ownsFund = MentorFund::where('owner_id', $viewer->id)->whereIn('id', MentorFundMentor::where('mentor_id', $mentor->id)->pluck('mentor_fund_id'))->exists();

        return $isAdmin || $ownsFund;
    }

    /** Spreadsheet programs run cells that start with these as formulas: keep them as text. */
    private static function cell(string $text): string
    {
        return preg_match('/^[=+\-@]/', $text) === 1 ? "'".$text : $text;
    }
}
