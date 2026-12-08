<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\EsdContribution;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Support\EsdReport;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** S8-D2 Corporate ESD and B-BBEE reports (CO-09). */
class EsdController extends Controller
{
    public const TYPES = [OrganisationType::Corporate, OrganisationType::EsdProgramme, OrganisationType::Municipality];

    public function index(Request $request, Organisation $organisation): Response
    {
        $this->allowed($request, $organisation);
        [$year, $end] = $this->year($request);
        [$from, $to] = EsdReport::range($year, $end);

        return Inertia::render('organisations/esd', [
            'organisation' => ['slug' => $organisation->slug, 'name' => $organisation->name],
            'year' => $year, 'endMonth' => $end,
            'report' => EsdReport::build($organisation, $from, $to),
            'elements' => EsdContribution::ELEMENTS, 'categories' => EsdContribution::CATEGORIES, 'levels' => EsdContribution::LEVELS,
            'ventures' => Venture::where('status', VentureStatus::Live->value)->orderBy('name')->get(['id', 'name', 'legal_name', 'cipc_number'])
                ->map(fn (Venture $v): array => ['id' => $v->id, 'name' => $v->name, 'legalName' => $v->legal_name, 'cipc' => $v->cipc_number])->values(),
        ]);
    }

    public function store(Request $request, Organisation $organisation): RedirectResponse
    {
        $user = $this->allowed($request, $organisation);
        $data = $request->validate([
            'venture_id' => ['nullable', Rule::exists('ventures', 'id')],
            'beneficiary' => ['required', 'string', 'max:160'], 'cipc_number' => ['nullable', 'string', 'max:40'],
            'bbbee_level' => ['nullable', Rule::in(EsdContribution::LEVELS)],
            'black_ownership' => ['nullable', 'numeric', 'between:0,100'], 'black_women_ownership' => ['nullable', 'numeric', 'between:0,100', 'lte:black_ownership'],
            'element' => ['required', Rule::in(array_keys(EsdContribution::ELEMENTS))], 'category' => ['required', Rule::in(array_keys(EsdContribution::CATEGORIES))],
            'amount' => ['required', 'integer', 'min:1'], 'contributed_on' => ['required', 'date', 'before_or_equal:today'], 'description' => ['nullable', 'string', 'max:2000'],
        ]);
        EsdContribution::create($data + ['organisation_id' => $organisation->id, 'recorded_by' => $user->id]);

        return back()->with('status', 'esd-saved');
    }

    public function destroy(Request $request, Organisation $organisation, EsdContribution $contribution): RedirectResponse
    {
        $this->allowed($request, $organisation);
        abort_unless($contribution->organisation_id === $organisation->id, 404);
        $contribution->delete();

        return back();
    }

    public function export(Request $request, Organisation $organisation): HttpResponse
    {
        $this->allowed($request, $organisation);
        [$year, $end] = $this->year($request);
        [$from, $to] = EsdReport::range($year, $end);
        $report = EsdReport::build($organisation, $from, $to);
        app(RecordAuditEvent::class)->handle('esd.exported', $organisation, [], ['year' => $year]);
        [$bytes, $headers] = EsdReport::workbook($organisation, $report)->download('esd-report-'.$organisation->slug.'-fy'.$year.'.xlsx');

        return response($bytes, 200, $headers);
    }

    /** @return array{0: int, 1: int} financial year (the calendar year it ends in) and its last month */
    private function year(Request $request): array
    {
        $data = $request->validate(['year' => ['nullable', 'integer', 'between:2020,2100'], 'end' => ['nullable', 'integer', 'between:1,12']]);
        $end = (int) ($data['end'] ?? 2);
        $now = Carbon::now('Africa/Johannesburg');

        return [(int) ($data['year'] ?? ($now->month > $end ? $now->year + 1 : $now->year)), $end];
    }

    private function allowed(Request $request, Organisation $organisation): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(in_array($organisation->type, self::TYPES, true), 404);
        abort_unless($organisation->isAdmin($user) || $user->can('staff'), 403);

        return $user;
    }
}
