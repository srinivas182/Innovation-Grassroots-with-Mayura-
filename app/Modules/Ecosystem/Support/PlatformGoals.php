<?php

namespace App\Modules\Ecosystem\Support;

use App\Models\User;
use App\Modules\Ecosystem\Models\PlatformGoal;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Enums\Role;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\VentureExit;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Mentorship\Models\JobApplication;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** S8-A1 Progress against platform goals, counted inside the goal's year or quarter. */
class PlatformGoals
{
    /** Figures that can carry a goal. Venture figures can be narrowed by province and sector. */
    public const METRICS = [
        'learners' => ['People who started a course', false],
        'certificates' => ['Certificates issued', false],
        'mentorsJoined' => ['Mentors joined', false],
        'venturesRegistered' => ['Ventures submitted', true],
        'projectsFunded' => ['Ventures funded', true],
        'investmentRaised' => ['Investment raised (R)', true],
        'jobsCreated' => ['Jobs created', true],
        'exits' => ['Exits confirmed', true],
    ];

    public static function validPeriod(string $period): bool
    {
        return preg_match('/^\d{4}(-q[1-4])?$/', $period) === 1;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public static function range(string $period): array
    {
        if (str_contains($period, '-q')) {
            return FundingReport::range($period);
        }
        $start = Carbon::create((int) $period, 1, 1, 0, 0, 0, 'Africa/Johannesburg');

        return [$start, $start->copy()->endOfYear()];
    }

    public static function actual(PlatformGoal $goal): int
    {
        [$from, $to] = self::range($goal->period);
        $ventures = fn (): Builder => Venture::query()
            ->when($goal->province, fn (Builder $q, string $p) => $q->where('province', $p))
            ->when($goal->sector, fn (Builder $q, string $s) => $q->where('sector', $s))->select('id');

        return match ($goal->metric) {
            'learners' => Enrollment::whereBetween('created_at', [$from, $to])->distinct()->count('user_id'),
            'certificates' => Certificate::whereBetween('issued_at', [$from, $to])->count(),
            'mentorsJoined' => User::role(Role::Mentor->value)->whereBetween('created_at', [$from, $to])->count(),
            'venturesRegistered' => Venture::whereIn('id', $ventures())->whereBetween('submitted_at', [$from, $to])->count(),
            'projectsFunded' => FundingRound::verified()->whereIn('venture_id', $ventures())->whereBetween('closed_at', [$from, $to])->distinct()->count('venture_id'),
            'investmentRaised' => (int) FundingRound::verified()->whereIn('venture_id', $ventures())->whereBetween('closed_at', [$from, $to])->sum('total_raised'),
            'jobsCreated' => JobApplication::confirmedHires()->whereBetween('hire_confirmed_by_person_at', [$from, $to])
                ->whereHas('job', fn ($q) => $q->whereIn('venture_id', $ventures()))->count(),
            'exits' => VentureExit::where('status', 'checked')->whereIn('venture_id', $ventures())->whereBetween('exit_on', [$from->toDateString(), $to->toDateString()])->count(),
            default => 0,
        };
    }

    /**
     * Goals with progress, newest period first.
     *
     * @return list<array{id: int, metric: string, label: string, period: string, periodLabel: string, scope: string|null, target: int, actual: int, percent: int, public: bool, onTrack: bool}>
     */
    public static function progress(bool $publicOnly = false): array
    {
        $rows = [];
        foreach (PlatformGoal::when($publicOnly, fn ($q) => $q->where('public', true))->orderByDesc('period')->orderBy('metric')->get() as $goal) {
            $actual = self::actual($goal);
            [$from, $to] = self::range($goal->period);
            // On track when progress keeps pace with the time gone in the period.
            $elapsed = now()->lt($from) ? 0.0 : min(1.0, $from->diffInSeconds(now()) / max(1, $from->diffInSeconds($to)));
            $percent = $goal->target > 0 ? (int) min(999, round($actual / $goal->target * 100)) : 0;
            $scope = array_filter([$goal->province === null ? null : (Province::tryFrom($goal->province)?->label() ?? $goal->province), $goal->sector === null ? null : Str::headline($goal->sector)]);
            $rows[] = [
                'id' => $goal->id, 'metric' => $goal->metric, 'label' => self::METRICS[$goal->metric][0] ?? $goal->metric,
                'period' => $goal->period, 'periodLabel' => str_contains($goal->period, '-q') ? FundingReport::label($goal->period) : $goal->period,
                'scope' => $scope === [] ? null : implode(', ', $scope), 'target' => $goal->target, 'actual' => $actual, 'percent' => $percent,
                'public' => $goal->public, 'onTrack' => $percent >= (int) floor($elapsed * 100) - 10,
            ];
        }

        return $rows;
    }
}
