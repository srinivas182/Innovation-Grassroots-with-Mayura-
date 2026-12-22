<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Identity\Models\Demographic;
use App\Modules\Identity\Support\Demographics;
use App\Modules\Identity\Support\DemographicsReport;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Support\Excel\XlsxWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** S22.1 Optional demographics (settings) and the totals-only demographics report for staff and organisations. */
class DemographicsController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $this->user($request);
        $row = Demographic::where('user_id', $user->id)->first();

        return Inertia::render('settings/demographics', [
            'consented' => Demographics::consented($user) && $row !== null,
            'answers' => [
                // S25 Part B The gender given at sign-up fills the form until they answer here.
                'gender' => $row->gender ?? $user->profile?->gender, 'disability' => $row?->disability,
                'disability_types' => $row->disability_types ?? [], 'population_group' => $row?->population_group,
            ],
            'options' => [
                'gender' => self::opts(Demographics::GENDER), 'disability' => self::opts(Demographics::DISABILITY),
                'disability_types' => self::opts(Demographics::DISABILITY_TYPES), 'population_group' => self::opts(Demographics::POPULATION_GROUP),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'consent' => ['accepted'],
            'gender' => ['nullable', Rule::in(array_keys(Demographics::GENDER))],
            'disability' => ['nullable', Rule::in(array_keys(Demographics::DISABILITY))],
            'disability_types' => ['nullable', 'array'],
            'disability_types.*' => [Rule::in(array_keys(Demographics::DISABILITY_TYPES))],
            'population_group' => ['nullable', Rule::in(array_keys(Demographics::POPULATION_GROUP))],
        ], ['consent.accepted' => 'Tick the consent box to save your answers.']);
        Demographics::save($this->user($request), $data);

        return back()->with('status', 'Saved. Thank you.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Demographics::withdraw($this->user($request));

        return back()->with('status', 'Your answers are deleted and your consent is withdrawn.');
    }

    /** Staff: the whole platform, with organisation and cohort filters. */
    public function report(Request $request): Response
    {
        Gate::authorize('staff');
        $filters = $this->filters($request, null);

        return Inertia::render('admin/demographics', $this->props($filters, null));
    }

    /** Organisation administrators: their own participants and mentors only. */
    public function organisation(Request $request, Organisation $organisation): Response
    {
        $this->authorizeOrganisation($request, $organisation);
        $filters = $this->filters($request, $organisation);

        return Inertia::render('admin/demographics', $this->props($filters, $organisation));
    }

    public function export(Request $request): HttpResponse
    {
        $organisation = $request->filled('scope') ? Organisation::where('slug', (string) $request->query('scope'))->firstOrFail() : null;
        if ($organisation) {
            $this->authorizeOrganisation($request, $organisation);
        } else {
            Gate::authorize('staff');
        }
        $filters = $this->filters($request, $organisation);
        $report = DemographicsReport::build($filters);
        // S28 One group only, when the page was filtered to one.
        if ($request->filled('group') && isset($report[(string) $request->query('group')])) {
            $report = [(string) $request->query('group') => $report[(string) $request->query('group')]];
        }
        $book = new XlsxWriter;
        foreach ($report as $group) {
            $book->sheet(mb_substr($group['label'], 0, 30), ['Question', 'Answer', 'People', '% of group'], DemographicsReport::rows($group));
        }
        app(RecordAuditEvent::class)->handle('demographics.report_exported', $organisation, [], ['cohort' => $filters['cohort']?->id]);
        [$bytes, $headers] = $book->download('grassroots-demographics-'.now()->toDateString().'.xlsx');

        return response($bytes, 200, $headers);
    }

    /**
     * @param  array{organisation: Organisation|null, cohort: Cohort|null, from: Carbon|null, to: Carbon|null}  $filters
     * @return array<string, mixed>
     */
    private function props(array $filters, ?Organisation $scope): array
    {
        $orgs = $scope ? collect([$scope]) : Organisation::orderBy('name')->get(['id', 'name', 'slug']);
        $cohortOwner = $scope ?? $filters['organisation'];
        $cohorts = $cohortOwner ? Cohort::whereIn('programme_id', $cohortOwner->programmes()->pluck('id'))->orderBy('name')->get(['id', 'name']) : collect();

        return [
            'report' => DemographicsReport::build($filters),
            'scope' => $scope ? ['name' => $scope->name, 'slug' => $scope->slug] : null,
            'organisations' => $scope ? [] : $orgs->map(fn (Organisation $o): array => ['value' => $o->slug, 'label' => $o->name])->values(),
            'cohorts' => $cohorts->map(fn (Cohort $c): array => ['value' => (string) $c->id, 'label' => $c->name])->values(),
            'filters' => [
                'organisation' => $filters['organisation']?->slug, 'cohort' => $filters['cohort'] ? (string) $filters['cohort']->id : null,
                'from' => $filters['from']?->toDateString(), 'to' => $filters['to']?->toDateString(),
            ],
        ];
    }

    /** @return array{organisation: Organisation|null, cohort: Cohort|null, from: Carbon|null, to: Carbon|null} */
    private function filters(Request $request, ?Organisation $scope): array
    {
        $data = $request->validate([
            'organisation' => ['nullable', 'string', 'max:120'], 'cohort' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $organisation = $scope ?? (isset($data['organisation']) ? Organisation::where('slug', $data['organisation'])->first() : null);
        $cohort = null;
        if (isset($data['cohort'])) {
            $cohort = Cohort::find($data['cohort']);
            $owner = $cohort?->programme?->organisation_id;
            if ($cohort && $organisation && $owner !== $organisation->id) {
                $cohort = null;
            }
        }

        return [
            'organisation' => $organisation, 'cohort' => $cohort,
            'from' => isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : null,
            'to' => isset($data['to']) ? Carbon::parse($data['to'])->endOfDay() : null,
        ];
    }

    private function authorizeOrganisation(Request $request, Organisation $organisation): void
    {
        $user = $this->user($request);
        abort_unless($organisation->isAdmin($user) || $user->can('staff'), 403);
    }

    /**
     * @param  array<string, string>  $map
     * @return list<array{value: string, label: string}>
     */
    private static function opts(array $map): array
    {
        return collect($map)->map(fn (string $l, string $v): array => ['value' => $v, 'label' => $l])->values()->all();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
