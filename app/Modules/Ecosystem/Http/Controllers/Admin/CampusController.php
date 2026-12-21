<?php

namespace App\Modules\Ecosystem\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Ecosystem\Models\Campus;
use App\Modules\Ecosystem\Support\CampusAmbassadors;
use App\Modules\Identity\Enums\Province;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S27 HQ's list of campuses for campus ambassadors: filter, add (one at a time or from a CSV), rename, hide, and free a
 * campus so another ambassador can take it.
 */
class CampusController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('staff');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:80'], 'province' => ['nullable', Rule::enum(Province::class)],
            'kind' => ['nullable', Rule::in(array_keys(Campus::KINDS))], 'status' => ['nullable', Rule::in(['free', 'pending', 'active', 'hidden'])],
        ]);
        $query = Campus::with('ambassador:id,name,email', 'organisation:id,slug')
            ->when($filters['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('institution', 'like', '%'.$s.'%')->orWhere('name', 'like', '%'.$s.'%')->orWhere('town', 'like', '%'.$s.'%')))
            ->when($filters['province'] ?? null, fn ($q, $p) => $q->where('province', $p))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($filters['status'] ?? null, fn ($q, $s) => match ($s) {
                'free' => $q->where('active', true)->whereNull('ambassador_id'),
                'hidden' => $q->where('active', false),
                default => $q->where('ambassador_status', $s),
            })
            ->orderBy('institution')->orderBy('name');

        return Inertia::render('admin/campuses', [
            'campuses' => $query->paginate(50)->withQueryString()->through(fn (Campus $c): array => [
                'id' => $c->id, 'institution' => $c->institution, 'name' => $c->name, 'kind' => $c->kind, 'province' => $c->province,
                'town' => $c->town, 'active' => $c->active, 'campusesExpected' => $c->campuses_expected,
                'ambassador' => $c->ambassador === null ? null : ['name' => $c->ambassador->name, 'email' => $c->ambassador->email, 'status' => $c->ambassador_status],
                'chapter' => $c->organisation?->slug,
            ]),
            'filters' => $filters,
            'totals' => [
                'all' => Campus::where('active', true)->count(),
                'withAmbassador' => Campus::where('active', true)->where('ambassador_status', Campus::ACTIVE)->count(),
                'pending' => Campus::where('ambassador_status', Campus::PENDING)->count(),
            ],
            'provinces' => Province::options(),
            'kinds' => Campus::KINDS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('staff');
        $campus = Campus::create($this->validated($request) + ['active' => true]);
        app(RecordAuditEvent::class)->handle('campus.created', $campus, [], $campus->only(['institution', 'name']));

        return back()->with('success', $campus->label().' added.');
    }

    public function update(Request $request, Campus $campus): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->has('active') && count($request->except('_method')) === 1
            ? $request->validate(['active' => ['required', 'boolean']])
            : $this->validated($request, $campus);
        $before = $campus->only(['institution', 'name', 'town', 'province', 'kind', 'active']);
        $campus->update($data);
        app(RecordAuditEvent::class)->handle('campus.updated', $campus, $before, $campus->only(array_keys($before)));

        return back();
    }

    /** Frees the campus: the ambassador steps down (or HQ removes them), and someone else can take it. */
    public function release(Campus $campus): RedirectResponse
    {
        Gate::authorize('staff');
        CampusAmbassadors::release($campus);

        return back()->with('success', $campus->label().' is free for a new ambassador.');
    }

    /** Adds campuses from a CSV with the columns institution, campus, town, province and kind; rows already listed are skipped. */
    public function import(Request $request): RedirectResponse
    {
        Gate::authorize('staff');
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:1024']]);
        $handle = fopen((string) $request->file('file')?->getRealPath(), 'r');
        abort_if($handle === false, 422);
        $provinces = array_column(Province::options(), 'value', 'label');
        [$added, $skipped, $row] = [0, [], 0];
        while (($cells = fgetcsv($handle, 2000, ',', '"', '')) !== false) {
            $row++;
            [$institution, $name, $town, $province, $kind] = array_map(fn ($v): string => trim((string) $v), array_pad($cells, 5, ''));
            if ($row === 1 && strtolower($institution) === 'institution') {
                continue;
            }
            $province = $provinces[$province] ?? strtolower(str_replace(' ', '_', $province));
            $kind = strtolower($kind) === 'tvet' || str_contains(strtolower($institution), 'tvet') ? 'tvet' : (array_key_exists(strtolower($kind), Campus::KINDS) ? strtolower($kind) : 'university');
            if ($institution === '' || $name === '' || Province::tryFrom($province) === null) {
                $skipped[] = $row;

                continue;
            }
            $campus = Campus::firstOrCreate(['institution' => mb_substr($institution, 0, 160), 'name' => mb_substr($name, 0, 160)],
                ['town' => mb_substr($town, 0, 80) ?: null, 'province' => $province, 'kind' => $kind, 'active' => true]);
            $campus->wasRecentlyCreated && $added++;
        }
        fclose($handle);
        app(RecordAuditEvent::class)->handle('campus.imported', null, [], ['added' => $added, 'skipped' => count($skipped)]);

        return back()->with('success', $added.' campuses added.'.($skipped === [] ? '' : ' Rows skipped (missing name or unknown province): '.implode(', ', array_slice($skipped, 0, 20)).'.'));
    }

    /** @return array{institution: string, name: string, town: string|null, province: string, kind: string} */
    private function validated(Request $request, ?Campus $campus = null): array
    {
        /** @var array{institution: string, name: string, town: string|null, province: string, kind: string} */
        return $request->validate([
            'institution' => ['required', 'string', 'max:160'],
            'name' => ['required', 'string', 'max:160', Rule::unique('campuses')->where('institution', $request->input('institution'))->ignore($campus?->id)],
            'town' => ['nullable', 'string', 'max:80'],
            'province' => ['required', Rule::enum(Province::class)],
            'kind' => ['required', Rule::in(array_keys(Campus::KINDS))],
        ], ['name.unique' => 'That campus is already on the list.']);
    }
}
