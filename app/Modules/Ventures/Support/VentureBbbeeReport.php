<?php

namespace App\Modules\Ventures\Support;

use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Identity\Support\DemographicsReport;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * S23.4 B-BBEE profile of ventures: counts by level and by ownership band, from what ventures chose to give. Totals only;
 * counts from 1 to 4 show as "under 5", as in the demographics report.
 */
class VentureBbbeeReport
{
    public const BANDS = ['0' => '0%', '1_25' => '1–25%', '26_50' => '26–50%', '51_100' => '51% or more'];

    public const OWNERSHIP = ['black_ownership' => 'Black ownership', 'black_women_ownership' => 'Black women\'s ownership', 'black_youth_ownership' => 'Black youth ownership'];

    /**
     * @param  array{organisation?: Organisation|null, cohort?: Cohort|null}  $filters
     * @return array{total: int|string, given: int|string, dimensions: array<string, array{label: string, rows: list<array{label: string, count: int|string, percent: int|null}>}>}
     */
    public static function build(array $filters): array
    {
        $ventures = self::ventures($filters)->get(['id', 'bbbee_level', 'black_ownership', 'black_women_ownership', 'black_youth_ownership']);
        $total = $ventures->count();
        $dimensions = ['level' => self::rows('B-BBEE level', Venture::BBBEE_LEVELS, $ventures->countBy(fn (Venture $v): string => $v->bbbee_level ?? 'not_given')->all(), $total)];
        foreach (self::OWNERSHIP as $field => $label) {
            $dimensions[$field] = self::rows($label, self::BANDS, $ventures->countBy(fn (Venture $v): string => self::band($v->{$field}))->all(), $total);
        }

        return ['total' => self::show($total), 'given' => self::show($ventures->whereNotNull('bbbee_level')->count()), 'dimensions' => $dimensions];
    }

    /**
     * @param  array{organisation?: Organisation|null, cohort?: Cohort|null}  $filters
     * @return Builder<Venture>
     */
    private static function ventures(array $filters): Builder
    {
        $q = Venture::query();
        $cohortIds = null;
        if (! empty($filters['cohort'])) {
            $cohortIds = [$filters['cohort']->id];
        } elseif (! empty($filters['organisation'])) {
            $cohortIds = Cohort::whereIn('programme_id', $filters['organisation']->programmes()->pluck('id'))->pluck('id')->all();
        }

        return $cohortIds === null ? $q : $q->whereIn('team_id', DB::table('cohort_teams')->whereIn('cohort_id', $cohortIds)->select('team_id'));
    }

    private static function band(?float $percent): string
    {
        return match (true) {
            $percent === null => 'not_given',
            $percent <= 0 => '0',
            $percent <= 25 => '1_25',
            $percent <= 50 => '26_50',
            default => '51_100',
        };
    }

    /**
     * @param  array<int|string, string>  $labels  numeric levels become integer keys
     * @param  array<int|string, int>  $counts
     * @return array{label: string, rows: list<array{label: string, count: int|string, percent: int|null}>}
     */
    private static function rows(string $label, array $labels, array $counts, int $total): array
    {
        $rows = [];
        foreach ($labels + ['not_given' => 'Not given'] as $key => $name) {
            $n = $counts[$key] ?? 0;
            if ($n === 0 && $key === 'not_given') {
                continue;
            }
            $small = $n > 0 && $n < DemographicsReport::SUPPRESS_BELOW;
            $rows[] = ['label' => $name, 'count' => self::show($n), 'percent' => $small || $total === 0 ? null : (int) round($n * 100 / $total)];
        }

        return ['label' => $label, 'rows' => $rows];
    }

    private static function show(int $n): int|string
    {
        return $n > 0 && $n < DemographicsReport::SUPPRESS_BELOW ? 'under 5' : $n;
    }
}
