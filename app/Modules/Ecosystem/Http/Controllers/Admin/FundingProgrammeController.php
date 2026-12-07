<?php

namespace App\Modules\Ecosystem\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Ecosystem\Enums\FundingType;
use App\Modules\Ecosystem\Models\FundingProgramme;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Http\Controllers\ProfileWizardController;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Ventures\Enums\VentureStage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** PT-13 Funding Hub directory maintenance. */
class FundingProgrammeController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/funding/index', [
            'programmes' => FundingProgramme::withCount('applications')->orderBy('name')->get()->map(fn (FundingProgramme $p): array => [
                'id' => $p->id, 'slug' => $p->slug, 'name' => $p->name, 'provider' => $p->provider, 'type' => $p->type->label(),
                'deadline' => $p->deadline?->toDateString(), 'alwaysOpen' => $p->always_open, 'published' => $p->published,
                'lastChecked' => $p->last_checked_on?->toDateString(),
                'stale' => $p->last_checked_on === null || $p->last_checked_on->lt(today()->subDays(90)),
                'tracked' => $p->getAttribute('applications_count'),
            ]),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/funding/edit', ['programme' => null] + $this->options());
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $this->validated($request);
        $slug = Str::slug($data['name']);
        $i = 2;
        while (FundingProgramme::where('slug', $slug)->exists()) {
            $slug = Str::slug($data['name']).'-'.$i++;
        }
        $programme = FundingProgramme::create($data + ['slug' => $slug]);
        app(RecordAuditEvent::class)->handle('funding.programme_created', $programme);

        return to_route('ecosystem.admin.funding.index');
    }

    public function edit(FundingProgramme $programme): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/funding/edit', [
            'programme' => $programme->only(['slug', 'name', 'provider', 'summary', 'description', 'amount_min', 'amount_max', 'min_age', 'max_age', 'ownership', 'always_open', 'url', 'published']) + [
                'type' => $programme->type->value, 'provinces' => $programme->provinces ?? [], 'sectors' => $programme->sectors ?? [],
                'stages' => $programme->stages ?? [], 'checklist' => $programme->checklist ?? [],
                'deadline' => $programme->deadline?->toDateString(), 'last_checked_on' => $programme->last_checked_on?->toDateString(),
            ],
        ] + $this->options());
    }

    public function update(Request $request, FundingProgramme $programme): RedirectResponse
    {
        Gate::authorize('staff');
        $programme->update($this->validated($request));
        app(RecordAuditEvent::class)->handle('funding.programme_updated', $programme);

        return to_route('ecosystem.admin.funding.index');
    }

    public function destroy(FundingProgramme $programme): RedirectResponse
    {
        Gate::authorize('staff');
        $programme->update(['published' => false]);

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'provider' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::enum(FundingType::class)],
            'summary' => ['required', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:5000'],
            'amount_min' => ['nullable', 'integer', 'min:0'],
            'amount_max' => ['nullable', 'integer', 'min:0', 'gte:amount_min'],
            'min_age' => ['nullable', 'integer', 'min:10', 'max:100'],
            'max_age' => ['nullable', 'integer', 'min:10', 'max:100', 'gte:min_age'],
            'provinces' => ['nullable', 'array'],
            'provinces.*' => [Rule::enum(Province::class)],
            'sectors' => ['nullable', 'array'],
            'sectors.*' => [Rule::in(ProfileWizardController::SECTORS)],
            'stages' => ['nullable', 'array'],
            'stages.*' => [Rule::enum(VentureStage::class)],
            'ownership' => ['nullable', Rule::in(['black_owned', 'women_owned', 'youth_owned'])],
            'deadline' => ['nullable', 'date'],
            'always_open' => ['boolean'],
            'url' => ['required', 'url:https', 'max:255'],
            'checklist' => ['nullable', 'array', 'max:20'],
            'checklist.*' => ['string', 'max:120'],
            'published' => ['boolean'],
            'last_checked_on' => ['nullable', 'date', 'before_or_equal:today'],
        ]);

        foreach (['provinces', 'sectors', 'stages'] as $list) {
            if (empty($data[$list])) {
                $data[$list] = null;
            }
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return [
            'types' => array_map(fn (FundingType $t): array => ['value' => $t->value, 'label' => $t->label()], FundingType::cases()),
            'provinces' => Province::options(), 'sectors' => ProfileWizardController::SECTORS,
            'stages' => array_map(fn (VentureStage $s): string => $s->value, VentureStage::cases()),
        ];
    }
}
