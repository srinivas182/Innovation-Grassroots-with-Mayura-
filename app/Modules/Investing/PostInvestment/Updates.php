<?php

namespace App\Modules\Investing\PostInvestment;

use App\Models\User;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\VentureExit;
use App\Modules\Investing\Models\VenturePlan;
use App\Modules\Investing\Models\VentureUpdate;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\ReviewNotifications;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * S7-C1 Rules for life after funding: which ventures report, when updates are due, streaks,
 * plan against actual and the 25% gap alert (decision 4).
 */
class Updates
{
    public const DUE_DAY = 10;

    public const GAP = 0.25;

    /** The update for a month is due by the 10th of the next month, end of day, Johannesburg time. */
    public static function due(Carbon $period): Carbon
    {
        return $period->copy()->timezone('Africa/Johannesburg')->startOfMonth()->addMonth()->day(self::DUE_DAY)->endOfDay();
    }

    /** The month whose update is being collected now (last month). */
    public static function currentPeriod(): Carbon
    {
        return now('Africa/Johannesburg')->startOfMonth()->subMonth()->startOfDay();
    }

    /** When the venture's first verified round closed, or null if it has not been funded. */
    public static function fundedOn(Venture $venture): ?Carbon
    {
        $first = FundingRound::verified()->where('venture_id', $venture->id)->oldest('closed_at')->first();

        return $first?->closed_at->copy();
    }

    /** True if the venture owes an update for the month: funded before the month ended and not exited. */
    public static function owes(Venture $venture, Carbon $period): bool
    {
        $funded = self::fundedOn($venture);

        return $funded !== null && $funded->lte($period->copy()->endOfMonth())
            && ! VentureExit::where('venture_id', $venture->id)->where('status', 'checked')->whereDate('exit_on', '<', $period)->exists();
    }

    /** Months in a row, back from the latest month that is due, with an update sent on time. */
    public static function streak(Venture $venture): int
    {
        $updates = VentureUpdate::where('venture_id', $venture->id)->get()->keyBy(fn (VentureUpdate $u): string => $u->period->format('Y-m'));
        $period = self::currentPeriod();
        // The current month is still open: count it only once it is in.
        if (! $updates->has($period->format('Y-m')) && now()->lte(self::due($period))) {
            $period = $period->subMonth();
        }
        $streak = 0;
        while (($u = $updates->get($period->format('Y-m'))) !== null && $u->onTime()) {
            $streak++;
            $period = $period->subMonth();
        }

        return $streak;
    }

    /**
     * Investors with a closed commitment in a verified round.
     *
     * @return Collection<int, User>
     */
    public static function investors(Venture $venture): Collection
    {
        $ids = Commitment::where('venture_id', $venture->id)->where('status', 'closed')
            ->whereIn('round_id', FundingRound::verified()->where('venture_id', $venture->id)->select('id'))->pluck('user_id')->unique();

        return User::whereIn('id', $ids)->get()->values()->toBase();
    }

    public static function isInvestor(User $user, Venture $venture): bool
    {
        return self::investors($venture)->contains('id', $user->id);
    }

    /**
     * The investors and the team's mentor: everyone who watches the venture after funding.
     *
     * @return Collection<int, User>
     */
    public static function watchers(Venture $venture): Collection
    {
        $people = self::investors($venture);
        $mentorship = ReviewNotifications::mentorship($venture);
        if ($mentorship !== null && ! $people->contains('id', $mentorship->mentor_id)) {
            $people->push($mentorship->mentor);
        }

        return $people->values();
    }

    /**
     * Plan against actual per month and metric, newest first.
     *
     * @return list<array{period: string, label: string, metric: string, target: int, actual: int|null, gapPercent: int|null, behind: bool}>
     */
    public static function planVsActual(Venture $venture): array
    {
        $updates = VentureUpdate::where('venture_id', $venture->id)->get()->keyBy(fn (VentureUpdate $u): string => $u->period->format('Y-m'));
        $rows = [];
        foreach (VenturePlan::where('venture_id', $venture->id)->orderByDesc('period')->orderBy('metric')->get() as $plan) {
            $update = $updates->get($plan->period->format('Y-m'));
            $actual = $update === null ? null : (int) $update->getAttribute($plan->metric);
            $gap = $actual === null ? null : self::gap($plan->target, $actual);
            $rows[] = [
                'period' => $plan->period->format('Y-m'), 'label' => $plan->period->format('M Y'), 'metric' => $plan->metric, 'target' => $plan->target,
                'actual' => $actual, 'gapPercent' => $gap === null ? null : (int) round($gap * 100), 'behind' => $gap !== null && $gap > self::GAP,
            ];
        }

        return $rows;
    }

    /** How far the actual is behind the target, as a fraction (0.3 = 30% behind). Null when there is no target to measure against. */
    public static function gap(int $target, int $actual): ?float
    {
        return $target <= 0 ? null : max(0.0, ($target - $actual) / $target);
    }

    /** ★ Decision 4: tell the investors and the mentor once when a metric is more than 25% behind plan. */
    public static function checkGaps(Venture $venture, Carbon $period): int
    {
        $update = VentureUpdate::where('venture_id', $venture->id)->whereDate('period', $period)->first();
        if ($update === null) {
            return 0;
        }
        $behind = [];
        foreach (VenturePlan::where('venture_id', $venture->id)->whereDate('period', $period)->whereNull('gap_alerted_at')->get() as $plan) {
            $gap = self::gap($plan->target, (int) $update->getAttribute($plan->metric));
            if ($gap !== null && $gap > self::GAP) {
                $behind[] = sprintf('%s %d%% behind plan (%s against %s)', VentureUpdate::METRICS[$plan->metric] ?? $plan->metric, (int) round($gap * 100),
                    number_format((int) $update->getAttribute($plan->metric), 0, '.', ' '), number_format($plan->target, 0, '.', ' '));
                $plan->forceFill(['gap_alerted_at' => now()])->save();
            }
        }
        if ($behind === []) {
            return 0;
        }
        foreach (self::watchers($venture) as $person) {
            app(Notifier::class)->send($person, Category::Funding, $venture->name.' is behind plan for '.$period->format('F Y'),
                implode('; ', $behind).'. The founders\' highlights and asks are in the update.', '/investor/portfolio/'.$venture->slug, 'Open the update');
        }

        return count($behind);
    }
}
