<?php

namespace App\Modules\Ventures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Ventures\Support\VentureBbbeeReport;
use App\Support\Excel\XlsxWriter;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** S23.4 Admin → Reports → B-BBEE profile of ventures, filtered by organisation and cohort, with an Excel export. */
class BbbeeReportController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('staff');
        $filters = $this->filters($request);
        $owner = $filters['organisation'];

        return Inertia::render('admin/bbbee', [
            'report' => VentureBbbeeReport::build($filters),
            'organisations' => Organisation::orderBy('name')->get(['slug', 'name'])->map(fn (Organisation $o): array => ['value' => $o->slug, 'label' => $o->name])->values(),
            'cohorts' => $owner === null ? [] : Cohort::whereIn('programme_id', $owner->programmes()->pluck('id'))->orderBy('name')->get(['id', 'name'])
                ->map(fn (Cohort $c): array => ['value' => (string) $c->id, 'label' => $c->name])->values(),
            'filters' => ['organisation' => $owner?->slug, 'cohort' => $filters['cohort'] !== null ? (string) $filters['cohort']->id : null],
        ]);
    }

    public function export(Request $request): HttpResponse
    {
        Gate::authorize('staff');
        $filters = $this->filters($request);
        $report = VentureBbbeeReport::build($filters);
        $rows = [];
        foreach ($report['dimensions'] as $dim) {
            foreach ($dim['rows'] as $r) {
                $rows[] = [$dim['label'], $r['label'], $r['count'], $r['percent']];
            }
        }
        app(RecordAuditEvent::class)->handle('bbbee.report_exported', $filters['organisation'], [], ['cohort' => $filters['cohort']?->id]);
        [$bytes, $headers] = (new XlsxWriter)->sheet('B-BBEE of ventures', ['Measure', 'Answer', 'Ventures', '% of ventures'], $rows)
            ->download('grassroots-bbbee-ventures-'.now()->toDateString().'.xlsx');

        return response($bytes, 200, $headers);
    }

    /** @return array{organisation: Organisation|null, cohort: Cohort|null} */
    private function filters(Request $request): array
    {
        $data = $request->validate(['organisation' => ['nullable', 'string', 'max:120'], 'cohort' => ['nullable', 'integer']]);
        $organisation = isset($data['organisation']) ? Organisation::where('slug', $data['organisation'])->first() : null;
        $cohort = isset($data['cohort']) ? Cohort::find($data['cohort']) : null;
        if ($cohort !== null && $organisation !== null && $cohort->programme->organisation_id !== $organisation->id) {
            $cohort = null;
        }

        return ['organisation' => $organisation, 'cohort' => $cohort];
    }
}
