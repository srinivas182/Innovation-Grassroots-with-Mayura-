<?php

namespace App\Modules\Ecosystem\Support;

use App\Models\User;
use App\Modules\Ecosystem\Models\EsdContribution;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Identity\Enums\Province;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\VentureUpdate;
use App\Modules\Platform\Billing\Models\Subscription;
use App\Modules\Ventures\Models\Venture;
use App\Support\Labels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * S7-D2 The SA Startup Funding Report, built per quarter from rounds our team has checked.
 * ★ No chart shows a group of fewer than 5 ventures: small groups are merged into "Other",
 * and money totals are withheld for a quarter with fewer than 5 funded ventures. No names.
 */
class FundingReport
{
    public const MIN_GROUP = 5;

    /** Decision 3: the premium edition goes on sale after 30 verified round closes. */
    public const ON_SALE_AFTER = 30;

    public static function onSale(): bool
    {
        return FundingRound::verified()->count() >= self::ON_SALE_AFTER;
    }

    public static function valid(string $quarter): bool
    {
        return preg_match('/^\d{4}-q[1-4]$/', $quarter) === 1;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public static function range(string $quarter): array
    {
        [$year, $q] = explode('-q', strtolower($quarter));
        $start = Carbon::create((int) $year, ((int) $q - 1) * 3 + 1, 1, 0, 0, 0, 'Africa/Johannesburg');

        return [$start, $start->copy()->addMonths(3)->subSecond()];
    }

    public static function label(string $quarter): string
    {
        [$year, $q] = explode('-q', strtolower($quarter));

        return 'Q'.$q.' '.$year;
    }

    public static function quarterOf(Carbon $date): string
    {
        $date = $date->copy()->timezone('Africa/Johannesburg');

        return $date->year.'-q'.(int) ceil($date->month / 3);
    }

    /**
     * Quarters with at least one checked round, newest first.
     *
     * @return list<string>
     */
    public static function quarters(): array
    {
        $quarters = FundingRound::verified()->pluck('closed_at')->map(fn ($at): string => self::quarterOf(Carbon::parse($at)))->unique()->sortDesc()->values()->all();

        return array_values(array_map('strval', $quarters));
    }

    public static function hasPremium(?User $user): bool
    {
        if ($user === null) {
            return false;
        }
        if ($user->can('staff')) {
            return true;
        }

        return Subscription::where('user_id', $user->id)->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('current_period_end')->orWhere('current_period_end', '>', now()))
            ->whereHas('plan', fn ($q) => $q->where('audience', 'funding_report'))->exists();
    }

    /** @return array<string, mixed> */
    public static function build(string $quarter): array
    {
        [$start, $end] = self::range($quarter);
        $rounds = FundingRound::verified()->with('venture')->whereBetween('closed_at', [$start, $end])->get();
        /** @var list<array{venture: Venture, raised: int}> $rows */
        $rows = $rounds->map(fn (FundingRound $r): array => ['venture' => $r->venture, 'raised' => $r->total_raised])->values()->all();
        $ventureIds = array_values(array_unique(array_map(fn (array $r): int => $r['venture']->id, $rows)));
        $enough = count($ventureIds) >= self::MIN_GROUP;

        // Jobs: the latest update in the quarter from every venture funded by its end.
        $funded = FundingRound::verified()->where('closed_at', '<=', $end)->distinct()->pluck('venture_id');
        $latest = VentureUpdate::whereIn('venture_id', $funded)->whereBetween('period', [$start->toDateString(), $end->toDateString()])
            ->orderBy('period')->get()->keyBy('venture_id');
        $raised = (int) array_sum(array_column($rows, 'raised'));

        return [
            'quarter' => $quarter,
            'label' => self::label($quarter),
            'totals' => [
                'rounds' => count($rows),
                'ventures' => count($ventureIds),
                'raised' => $enough ? $raised : null,
                'averageRound' => $enough && $rows !== [] ? (int) round($raised / count($rows)) : null,
                'jobs' => $latest->count() >= self::MIN_GROUP ? (int) $latest->sum('jobs') : null,
                'reportingVentures' => $latest->count(),
                'pilotsStarted' => Pilot::whereBetween('started_at', [$start, $end])->count(),
                'pilotsCompleted' => Pilot::whereBetween('completed_at', [$start, $end])->count(),
                // QA E2E-29 ESD spend organisations recorded for platform ventures in the quarter.
                'esdSpend' => (int) EsdContribution::whereNotNull('venture_id')->whereBetween('contributed_on', [$start, $end])->sum('amount'),
            ],
            'byProvince' => self::groups($rows, fn (Venture $v): string => $v->province === null ? 'Not given' : (Province::tryFrom($v->province)?->label() ?? $v->province)),
            'bySector' => self::groups($rows, fn (Venture $v): string => $v->sector === null ? 'Not given' : Labels::of($v->sector)),
            'byStage' => self::groups($rows, fn (Venture $v): string => Str::headline($v->stage->value)),
            'minGroup' => self::MIN_GROUP,
        ];
    }

    /**
     * Group rounds by a venture attribute, then merge every group of fewer than 5 ventures into "Other".
     *
     * @param  list<array{venture: Venture, raised: int}>  $rows
     * @param  callable(Venture): string  $key
     * @return list<array{label: string, ventures: int, rounds: int, raised: int}>
     */
    public static function groups(array $rows, callable $key): array
    {
        if (count(array_unique(array_map(fn (array $r): int => $r['venture']->id, $rows))) < self::MIN_GROUP) {
            return [];
        }
        /** @var array<string, array{label: string, ids: array<int, true>, rounds: int, raised: int}> $groups */
        $groups = [];
        foreach ($rows as $r) {
            $label = $key($r['venture']);
            $group = $groups[$label] ?? ['label' => $label, 'ids' => [], 'rounds' => 0, 'raised' => 0];
            $group['ids'][$r['venture']->id] = true;
            $groups[$label] = ['label' => $label, 'ids' => $group['ids'], 'rounds' => $group['rounds'] + 1, 'raised' => $group['raised'] + $r['raised']];
        }

        return self::merge(array_values($groups));
    }

    /**
     * @param  list<array{label: string, ids: array<int, true>, rounds: int, raised: int}>  $groups
     * @return list<array{label: string, ventures: int, rounds: int, raised: int}>
     */
    public static function merge(array $groups): array
    {
        $other = ['label' => 'Other', 'ids' => [], 'rounds' => 0, 'raised' => 0];
        $kept = [];
        foreach ($groups as $g) {
            if (count($g['ids']) >= self::MIN_GROUP) {
                $kept[] = $g;
            } else {
                $other = self::add($other, $g);
            }
        }
        // If "Other" is itself too small, fold in the smallest kept group until it is not.
        usort($kept, fn (array $a, array $b): int => count($a['ids']) <=> count($b['ids']));
        while ($other['ids'] !== [] && count($other['ids']) < self::MIN_GROUP && $kept !== []) {
            $other = self::add($other, array_shift($kept));
        }
        usort($kept, fn (array $a, array $b): int => $b['raised'] <=> $a['raised']);
        if ($other['ids'] !== []) {
            $kept[] = $other;
        }

        return array_map(fn (array $g): array => ['label' => $g['label'], 'ventures' => count($g['ids']), 'rounds' => $g['rounds'], 'raised' => $g['raised']], $kept);
    }

    /**
     * @param  array{label: string, ids: array<int, true>, rounds: int, raised: int}  $into
     * @param  array{label: string, ids: array<int, true>, rounds: int, raised: int}  $g
     * @return array{label: string, ids: array<int, true>, rounds: int, raised: int}
     */
    private static function add(array $into, array $g): array
    {
        return ['label' => 'Other', 'ids' => $into['ids'] + $g['ids'], 'rounds' => $into['rounds'] + $g['rounds'], 'raised' => $into['raised'] + $g['raised']];
    }

    /**
     * The free summary: headline totals and the province chart.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function summary(array $data): array
    {
        return array_intersect_key($data, array_flip(['quarter', 'label', 'totals', 'byProvince', 'minGroup']));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function csv(array $data): string
    {
        $out = fopen('php://temp', 'r+');
        assert($out !== false);
        fputcsv($out, ['Edition', 'Breakdown', 'Group', 'Ventures', 'Rounds', 'Raised (R)']);
        foreach (['byProvince' => 'Province', 'bySector' => 'Sector', 'byStage' => 'Stage'] as $key => $name) {
            foreach ((array) ($data[$key] ?? []) as $g) {
                fputcsv($out, [$data['label'], $name, $g['label'], $g['ventures'], $g['rounds'], $g['raised']]);
            }
        }
        foreach ((array) $data['totals'] as $k => $v) {
            fputcsv($out, [$data['label'], 'Total', Str::headline((string) $k), '', '', $v ?? 'withheld']);
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }
}
