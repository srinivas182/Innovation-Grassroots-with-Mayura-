<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * S22.1 Demographics of innovators (student and founder roles) and mentors, as totals only. Counts from 1 to 4 are
 * shown as "under 5" so that nobody can be picked out of a small group (decision 1).
 */
class DemographicsReport
{
    public const SUPPRESS_BELOW = 5;

    /** S23.4 Population groups counted as black people in the B-BBEE Codes. */
    public const BLACK = ['african', 'coloured', 'indian'];

    public const BBBEE = ['black' => 'Black people', 'black_women' => 'Black women', 'black_youth' => 'Black youth (18–35)', 'black_disabled' => 'Black people with disabilities'];

    public const GROUPS = ['innovators' => 'Innovators (students and founders)', 'mentors' => 'Mentors'];

    /** S25 Part B Extra groups on HQ's own report (not on an organisation's or a cohort's). */
    public const HQ_GROUPS = ['investors' => 'Investors', 'all' => 'All members'];

    /** Municipalities shown by name; the rest are added up as "Other municipalities". */
    public const TOP_MUNICIPALITIES = 20;

    /**
     * @param  array{organisation?: Organisation|null, cohort?: Cohort|null, from?: Carbon|null, to?: Carbon|null}  $filters
     * @return array<string, array{label: string, total: int|string, answered: int|string, dimensions: array<string, array{label: string, rows: list<array{label: string, count: int|string, percent: int|null}>}>}>
     */
    public static function build(array $filters): array
    {
        $out = [];
        $hq = empty($filters['organisation']) && empty($filters['cohort']);
        foreach (self::GROUPS + ($hq ? self::HQ_GROUPS : []) as $key => $label) {
            $out[$key] = self::summarise(self::people($key, $filters), $label);
        }

        return $out;
    }

    /**
     * S23.2 The same totals for any set of people, for example the members a chapter's ambassadors brought in.
     *
     * @param  iterable<int>  $userIds
     * @return array{label: string, total: int|string, answered: int|string, dimensions: array<string, array{label: string, rows: list<array{label: string, count: int|string, percent: int|null}>}>}
     */
    public static function forUserIds(iterable $userIds, string $label): array
    {
        return self::summarise(User::query()->whereIn('users.id', collect($userIds)->all()), $label);
    }

    /**
     * @param  Builder<User>  $query
     * @return array{label: string, total: int|string, answered: int|string, dimensions: array<string, array{label: string, rows: list<array{label: string, count: int|string, percent: int|null}>}>}
     */
    private static function summarise(Builder $query, string $label): array
    {
        $users = $query->with(['profile:id,user_id,province,gender,country,municipality_code'])->get(['users.id', 'users.date_of_birth']);
        $demo = DB::table('demographics')->whereIn('user_id', $users->pluck('id'))->get()->keyBy('user_id');
        $counts = ['age' => [], 'gender' => [], 'disability' => [], 'population_group' => [], 'province' => [], 'bbbee' => [], 'country' => [], 'municipality' => []];
        $answered = 0;
        foreach ($users as $u) {
            $d = $demo->get($u->id);
            $answered += $d ? 1 : 0;
            // S25 Part B Gender is asked at sign-up; the optional demographics answer wins when both exist.
            $gender = $d->gender ?? $u->profile->gender ?? null;
            // S23.4 B-BBEE categories come from the same consented answers: black people are African, Coloured and Indian.
            if ($d !== null && in_array($d->population_group, self::BLACK, true)) {
                $age = $u->date_of_birth === null ? null : Carbon::parse($u->date_of_birth)->age;
                self::bump($counts['bbbee'], 'black');
                $gender === 'woman' && self::bump($counts['bbbee'], 'black_women');
                $age !== null && $age >= 18 && $age <= 35 && self::bump($counts['bbbee'], 'black_youth');
                $d->disability === 'yes' && self::bump($counts['bbbee'], 'black_disabled');
            }
            self::bump($counts['age'], Demographics::ageBand($u->date_of_birth));
            self::bump($counts['gender'], $gender ?? 'not_given');
            self::bump($counts['country'], $u->profile->country ?? 'not_given');
            self::bump($counts['municipality'], $u->profile->municipality_code ?? 'not_given');
            self::bump($counts['disability'], $d->disability ?? 'not_given');
            self::bump($counts['population_group'], $d->population_group ?? 'not_given');
            self::bump($counts['province'], $u->profile->province ?? 'not_given');
        }
        $total = $users->count();

        return [
            'label' => $label, 'total' => self::show($total), 'answered' => self::show($answered),
            'dimensions' => [
                'age' => self::dimension('Age', Demographics::AGE_BANDS, $counts['age'], $total),
                'gender' => self::dimension('Gender', Demographics::GENDER, $counts['gender'], $total),
                'disability' => self::dimension('Disability', Demographics::DISABILITY, $counts['disability'], $total),
                'population_group' => self::dimension('Population group', Demographics::POPULATION_GROUP, $counts['population_group'], $total),
                'province' => self::dimension('Province', collect(Province::cases())->mapWithKeys(fn (Province $p): array => [$p->value => $p->label()])->all(), $counts['province'], $total),
                'municipality' => self::dimension('Municipality', self::municipalityLabels($counts['municipality']), $counts['municipality'], $total),
                'country' => self::dimension('Country', array_intersect_key(Locations::COUNTRIES, $counts['country']), $counts['country'], $total),
                'bbbee' => self::dimension('B-BBEE (from the answers above)', self::BBBEE, $counts['bbbee'], $total),
            ],
        ];
    }

    /**
     * Rows for an Excel sheet per group.
     *
     * @param  array<string, mixed>  $report
     * @return list<list<int|string|null>>
     */
    public static function rows(array $report): array
    {
        $rows = [];
        foreach ($report['dimensions'] as $dim) {
            foreach ($dim['rows'] as $r) {
                $rows[] = [$dim['label'], $r['label'], $r['count'], $r['percent']];
            }
        }

        return $rows;
    }

    /**
     * @param  array{organisation?: Organisation|null, cohort?: Cohort|null, from?: Carbon|null, to?: Carbon|null}  $filters
     * @return Builder<User>
     */
    private static function people(string $group, array $filters): Builder
    {
        $roles = match ($group) {
            'mentors' => [Role::Mentor->value], 'investors' => [Role::Investor->value], 'all' => null,
            default => [Role::Student->value, Role::Founder->value],
        };
        $q = $roles === null ? User::query() : User::query()->whereHas('roles', fn (Builder $r) => $r->whereIn('name', $roles));
        if (! empty($filters['from'])) {
            $q->where('users.created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $q->where('users.created_at', '<=', $filters['to']);
        }
        $home = empty($filters['cohort']) ? ($filters['organisation'] ?? null) : null;
        $cohortIds = null;
        if (! empty($filters['cohort'])) {
            $cohortIds = [$filters['cohort']->id];
        } elseif (! empty($filters['organisation'])) {
            $cohortIds = Cohort::whereIn('programme_id', $filters['organisation']->programmes()->pluck('id'))->pluck('id')->all();
        }
        if ($cohortIds === null) {
            return $q;
        }
        if ($group === 'innovators') {
            return $q->whereIn('users.id', DB::table('cohort_participants')->whereIn('cohort_id', $cohortIds)->whereNotNull('user_id')->select('user_id'));
        }
        $teamMentors = DB::table('mentorships')->whereIn('team_id', DB::table('cohort_teams')->whereIn('cohort_id', $cohortIds)->select('team_id'))->select('mentor_id');

        return $q->where(function (Builder $w) use ($teamMentors, $home): void {
            $w->whereIn('users.id', $teamMentors);
            if ($home !== null) {
                $w->orWhereIn('users.id', DB::table('mentor_profiles')->where('home_organisation_id', $home->id)->select('user_id'));
            }
        });
    }

    /**
     * The most common municipalities by name, district in brackets; the rest are added into one row. Changes the counts
     * so the "other" row holds their total.
     *
     * @param  array<string, int>  $counts
     * @return array<string, string>
     */
    private static function municipalityLabels(array &$counts): array
    {
        $named = array_diff_key($counts, ['not_given' => 1]);
        arsort($named);
        $labels = [];
        foreach (array_slice($named, 0, self::TOP_MUNICIPALITIES, true) as $code => $n) {
            $district = Locations::district((string) $code);
            $labels[(string) $code] = (Locations::municipality((string) $code) ?? (string) $code).($district ? ' ('.$district.')' : '');
        }
        $rest = array_sum(array_diff_key($named, $labels));
        if ($rest > 0) {
            $counts['other_municipalities'] = $rest;
            $labels['other_municipalities'] = 'Other municipalities';
        }

        return $labels;
    }

    /** @param array<string, int> $bucket */
    private static function bump(array &$bucket, string $key): void
    {
        $bucket[$key] = ($bucket[$key] ?? 0) + 1;
    }

    /**
     * @param  array<string, string>  $labels
     * @param  array<string, int>  $counts
     * @return array{label: string, rows: list<array{label: string, count: int|string, percent: int|null}>}
     */
    private static function dimension(string $label, array $labels, array $counts, int $total): array
    {
        $rows = [];
        foreach ($labels + ['not_given' => 'Not given'] as $key => $name) {
            $n = $counts[$key] ?? 0;
            if ($n === 0 && in_array($key, ['not_given', 'unknown'], true)) {
                continue;
            }
            $small = $n > 0 && $n < self::SUPPRESS_BELOW;
            $rows[] = ['label' => $name, 'count' => self::show($n), 'percent' => $small || $total === 0 ? null : (int) round($n * 100 / $total)];
        }

        return ['label' => $label, 'rows' => $rows];
    }

    private static function show(int $n): int|string
    {
        return $n > 0 && $n < self::SUPPRESS_BELOW ? 'under 5' : $n;
    }
}
