<?php

namespace App\Modules\Ecosystem\Support;

use App\Modules\Ecosystem\Models\EsdContribution;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Investing\Models\VentureUpdate;
use App\Modules\Mentorship\Models\JobApplication;
use App\Modules\Mentorship\Support\OrganisationMentorStats;
use App\Modules\Ventures\Models\Venture;
use App\Support\Excel\XlsxWriter;
use Illuminate\Support\Carbon;

/**
 * S8-D2 ESD spend and outcomes for one financial year, and the Excel layout based on the
 * Enterprise and Supplier Development element of the B-BBEE Codes (decision 5). Recognised
 * values and benefit factors are left to the verification agency.
 */
class EsdReport
{
    /** @return array{0: Carbon, 1: Carbon} the financial year ending in $endMonth of $year */
    public static function range(int $year, int $endMonth): array
    {
        $end = Carbon::create($year, $endMonth, 1, 0, 0, 0, 'Africa/Johannesburg')->endOfMonth();

        return [$end->copy()->subYear()->addSecond()->startOfDay(), $end];
    }

    /** @return array<string, mixed> */
    public static function build(Organisation $organisation, Carbon $from, Carbon $to): array
    {
        $rows = EsdContribution::where('organisation_id', $organisation->id)->whereBetween('contributed_on', [$from->toDateString(), $to->toDateString()])
            ->orderBy('contributed_on')->get();
        $ventureIds = $rows->pluck('venture_id')->filter()->unique()->values();
        $sum = fn ($items): int => (int) $items->sum('amount');
        $latest = VentureUpdate::whereIn('venture_id', $ventureIds)->whereBetween('period', [$from->toDateString(), $to->toDateString()])->orderBy('period')->get()->keyBy('venture_id');

        return [
            'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'totals' => [
                'spend' => $sum($rows),
                'contributions' => $rows->count(),
                'beneficiaries' => $rows->pluck('beneficiary')->map(fn (string $b): string => mb_strtolower(trim($b)))->unique()->count(),
                'blackOwnedSpend' => $sum($rows->filter(fn (EsdContribution $c): bool => (float) $c->black_ownership >= 51)),
                'blackWomenOwnedSpend' => $sum($rows->filter(fn (EsdContribution $c): bool => (float) $c->black_women_ownership >= 30)),
            ],
            'byElement' => collect(EsdContribution::ELEMENTS)->map(fn (string $label, string $key): array => ['label' => $label, 'amount' => $sum($rows->where('element', $key))])->values()->all(),
            'byCategory' => collect(EsdContribution::CATEGORIES)->map(fn (string $label, string $key): array => ['label' => $label, 'amount' => $sum($rows->where('category', $key))])
                ->filter(fn (array $r): bool => $r['amount'] > 0)->values()->all(),
            'outcomes' => [
                'linkedVentures' => $ventureIds->count(),
                'jobsAtBeneficiaries' => (int) $latest->sum('jobs'),
                'hiresConfirmed' => JobApplication::confirmedHires()->whereBetween('hire_confirmed_by_person_at', [$from, $to])
                    ->whereHas('job', fn ($q) => $q->whereIn('venture_id', $ventureIds))->count(),
                'pilotsStarted' => Pilot::where('organisation_id', $organisation->id)->whereBetween('started_at', [$from, $to])->count(),
                'pilotsCompleted' => Pilot::where('organisation_id', $organisation->id)->whereBetween('completed_at', [$from, $to])->count(),
                'supplierReady' => SupplierReadiness::ready(Venture::query()->whereIn('ventures.id', $ventureIds))->count(),
            ],
            // S19.3 mentoring by the organisation's own mentor community in the period.
            'mentoring' => OrganisationMentorStats::forEsd($organisation, $from, $to),
            'rows' => $rows->map(fn (EsdContribution $c): array => [
                'id' => $c->id, 'date' => $c->contributed_on->toDateString(), 'beneficiary' => $c->beneficiary, 'cipc' => $c->cipc_number,
                'level' => $c->bbbee_level, 'blackOwnership' => $c->black_ownership === null ? null : (float) $c->black_ownership,
                'blackWomenOwnership' => $c->black_women_ownership === null ? null : (float) $c->black_women_ownership,
                'element' => EsdContribution::ELEMENTS[$c->element] ?? $c->element, 'category' => EsdContribution::CATEGORIES[$c->category] ?? $c->category,
                'amount' => $c->amount, 'description' => $c->description, 'onPlatform' => $c->venture_id !== null,
            ])->values()->all(),
        ];
    }

    /** @param array<string, mixed> $report */
    public static function workbook(Organisation $organisation, array $report): XlsxWriter
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $report['rows'];
        /** @var array<string, int> $totals */
        $totals = $report['totals'];
        /** @var array<string, int> $outcomes */
        $outcomes = $report['outcomes'];
        /** @var array{mentors: int, teams: int, hours: float, prototypes: int} $mentoring */
        $mentoring = $report['mentoring'] ?? ['mentors' => 0, 'teams' => 0, 'hours' => 0.0, 'prototypes' => 0];

        return (new XlsxWriter)
            ->sheet('ESD contributions', [
                'Measured entity', 'Financial year', 'Date', 'Beneficiary', 'CIPC registration number', 'B-BBEE level', 'Black ownership %', 'Black women ownership %',
                'ESD element', 'Contribution type', 'Amount (R)', 'Description', 'Evidence held on Grassroots Enterprise',
            ], array_map(fn (array $r): array => [
                $organisation->name, $report['from'].' to '.$report['to'], $r['date'], $r['beneficiary'], $r['cipc'], $r['level'], $r['blackOwnership'], $r['blackWomenOwnership'],
                $r['element'], $r['category'], $r['amount'], $r['description'], $r['onPlatform'] ? 'Yes: beneficiary venture on the platform' : 'No',
            ], $rows))
            ->sheet('Summary', ['Measure', 'Value'], [
                ['Total ESD spend (R)', $totals['spend']], ['Contributions', $totals['contributions']], ['Beneficiaries', $totals['beneficiaries']],
                ['Spend on beneficiaries at least 51% black-owned (R)', $totals['blackOwnedSpend']], ['Spend on beneficiaries at least 30% black-women-owned (R)', $totals['blackWomenOwnedSpend']],
                ...array_map(fn (array $e): array => [$e['label'].' (R)', $e['amount']], (array) $report['byElement']),
                ...array_map(fn (array $c): array => [$c['label'].' (R)', $c['amount']], (array) $report['byCategory']),
                ['Note', 'Recognised values and benefit factors are calculated by your B-BBEE verification agency.'],
            ])
            ->sheet('Outcomes', ['Outcome', 'Value'], [
                ['Beneficiary ventures on the platform', $outcomes['linkedVentures']], ['Jobs at those ventures (latest monthly update)', $outcomes['jobsAtBeneficiaries']],
                ['Hires confirmed by both sides', $outcomes['hiresConfirmed']], ['Pilots started with you', $outcomes['pilotsStarted']],
                ['Pilots completed with you', $outcomes['pilotsCompleted']], ['Beneficiaries supplier-ready', $outcomes['supplierReady']],
                ['Mentors in your community', $mentoring['mentors']], ['Teams they mentored', $mentoring['teams']],
                ['Mentoring hours in the period', $mentoring['hours']], ['Their teams reaching a working prototype in the period', $mentoring['prototypes']],
            ]);
    }
}
