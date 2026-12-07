<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Enums\FundingType;
use App\Modules\Ecosystem\Models\FundingApplication;
use App\Modules\Ecosystem\Models\FundingProgramme;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Http\Controllers\ProfileWizardController;
use App\Modules\Ventures\Enums\VentureStage;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** ST-18 Funding Hub: programmes with eligibility filters, deadlines and an application tracker. */
class FundingHubController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validate([
            'type' => ['nullable', Rule::enum(FundingType::class)],
            'sector' => ['nullable', Rule::in(ProfileWizardController::SECTORS)],
            'province' => ['nullable', Rule::enum(Province::class)],
            'stage' => ['nullable', Rule::enum(VentureStage::class)],
            'eligible' => ['nullable', 'boolean'],
        ]);
        $myProvince = $user->profile?->province;

        $programmes = FundingProgramme::open()
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($filters['sector'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->whereNull('sectors')->orWhereJsonContains('sectors', $s)))
            ->when($filters['province'] ?? null, fn ($q, $p) => $q->where(fn ($w) => $w->whereNull('provinces')->orWhereJsonContains('provinces', $p)))
            ->when($filters['stage'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->whereNull('stages')->orWhereJsonContains('stages', $s)))
            ->orderByRaw('deadline is null')->orderBy('deadline')->orderBy('name')
            ->get()
            ->when((bool) ($filters['eligible'] ?? false), fn ($c) => $c->filter(fn (FundingProgramme $p): bool => $p->fits($user, $myProvince)));

        $tracked = FundingApplication::with('programme')->where('user_id', $user->id)->latest('updated_at')->get();

        return Inertia::render('funding/index', [
            'programmes' => $programmes->values()->map(fn (FundingProgramme $p): array => $this->card($p, $user, $myProvince) + [
                'tracked' => $tracked->contains('funding_programme_id', $p->id),
            ]),
            'applications' => $tracked->map(fn (FundingApplication $a): array => $this->application($a)),
            'filters' => [
                'type' => $filters['type'] ?? '', 'sector' => $filters['sector'] ?? '', 'province' => $filters['province'] ?? '',
                'stage' => $filters['stage'] ?? '', 'eligible' => (bool) ($filters['eligible'] ?? false),
            ],
            'types' => array_map(fn (FundingType $t): array => ['value' => $t->value, 'label' => $t->label()], FundingType::cases()),
            'sectors' => ProfileWizardController::SECTORS,
            'provinces' => Province::options(),
            'stages' => array_map(fn (VentureStage $s): string => $s->value, VentureStage::cases()),
            'statuses' => FundingApplication::STATUSES,
            'ventures' => Venture::where('created_by', $user->id)->get(['id', 'name']),
        ]);
    }

    /** @return array<string, mixed> */
    public static function card(FundingProgramme $p, User $user, ?string $province): array
    {
        return [
            'slug' => $p->slug, 'name' => $p->name, 'provider' => $p->provider, 'type' => $p->type->value, 'typeLabel' => $p->type->label(),
            'summary' => $p->summary, 'description' => $p->description, 'amountMin' => $p->amount_min, 'amountMax' => $p->amount_max,
            'ages' => $p->min_age !== null || $p->max_age !== null ? [$p->min_age, $p->max_age] : null,
            'provinces' => $p->provinces, 'ownership' => $p->ownership,
            'deadline' => $p->deadline?->toDateString(), 'daysLeft' => $p->deadline !== null ? (int) today()->diffInDays($p->deadline, false) : null,
            'alwaysOpen' => $p->always_open, 'url' => $p->url, 'checklist' => $p->checklist ?? [],
            'lastChecked' => $p->last_checked_on?->toDateString(), 'fits' => $p->fits($user, $province),
        ];
    }

    /** @return array<string, mixed> */
    private function application(FundingApplication $a): array
    {
        return [
            'id' => $a->id, 'status' => $a->status, 'notes' => $a->notes, 'submittedOn' => $a->submitted_on?->toDateString(),
            'checklistDone' => $a->checklist_done ?? [], 'ventureId' => $a->venture_id,
            'programme' => ['slug' => $a->programme->slug, 'name' => $a->programme->name, 'deadline' => $a->programme->deadline?->toDateString(), 'checklist' => $a->programme->checklist ?? [], 'url' => $a->programme->url],
        ];
    }
}
