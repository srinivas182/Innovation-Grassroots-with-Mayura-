<?php

namespace App\Modules\Ventures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Support\Industries;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Support\VentureBuilder;
use App\Modules\Ventures\Actions\CreateVenture;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Enums\PersonRole;
use App\Modules\Ventures\Enums\VentureKind;
use App\Modules\Ventures\Enums\VentureStage;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\DataRoomFolder;
use App\Modules\Ventures\Models\Document;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Models\VenturePerson;
use App\Modules\Ventures\Models\VentureReview;
use App\Modules\Ventures\Support\ListingFee;
use App\Modules\Ventures\Support\ReviewQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Founder home (FO-01) and the three-step venture registration (FO-02). */
class VentureController extends Controller
{
    public const STEPS = ['company', 'people', 'documents'];

    public function index(Request $request): Response
    {
        $user = $this->user($request);

        $ventures = Venture::query()
            ->where(fn ($q) => $q->where('created_by', $user->id)
                ->orWhereHas('people', fn ($p) => $p->where('user_id', $user->id)->where('is_founder', true))
                ->orWhereHas('team.members', fn ($m) => $m->where('users.id', $user->id)))
            ->withCount('documents')
            ->latest('updated_at')
            ->get();

        return Inertia::render('ventures/index', [
            'ventures' => $ventures->map(fn (Venture $v): array => [
                'slug' => $v->slug, 'name' => $v->name, 'tagline' => $v->tagline,
                'kind' => $v->kind->value, 'stage' => $v->stage->value,
                'status' => $v->awaitingListingFee() ? 'approved' : $v->status->value, 'statusLabel' => $v->statusLabel(),
                'payUrl' => $v->awaitingListingFee() ? ListingFee::checkoutUrl($v) : null,
                'documents' => $v->documents_count, 'updatedAt' => $v->updated_at?->diffForHumans(),
            ]),
            'canCreate' => $user->can('create', Venture::class),
            // S64 Mohit 31 Dec, point 9: staff who open My ventures are pointed to the HQ queue.
            'hqQueue' => $user->can('staff') ? VentureReview::whereIn('status', VentureReview::ACTIVE)->count() : null,
            // S66 Mohit 31 Dec: staff see the waiting ventures themselves here, each opening its review.
            'hqWaiting' => $user->can('staff') ? VentureReview::with('venture:id,name,slug,tagline,stage,kind')->whereIn('status', VentureReview::ACTIVE)
                ->oldest('submitted_at')->limit(30)->get()->map(fn (VentureReview $r): array => [
                    'review' => $r->id, 'name' => $r->venture->name, 'tagline' => $r->venture->tagline, 'stage' => $r->venture->stage->value,
                    'kind' => $r->venture->kind->value, 'waiting' => $r->submitted_at->diffForHumans(), 'assigned' => $r->assigned_to !== null,
                ])->values() : [],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Venture::class);

        return Inertia::render('ventures/setup', $this->formOptions($this->user($request)) + [
            'step' => 'company',
            'venture' => null,
        ]);
    }

    public function store(Request $request, CreateVenture $create): RedirectResponse
    {
        $user = $this->user($request);
        $data = $this->validateCompany($request, $user);
        Gate::authorize('create', [Venture::class, VentureKind::from($data['kind'])]);

        $venture = $create->handle($user, $data);

        return to_route('ventures.setup', [$venture, 'people']);
    }

    public function setup(Request $request, Venture $venture, string $step): Response
    {
        abort_unless(in_array($step, self::STEPS, true), 404);
        Gate::authorize('update', $venture);
        $venture->load(['people', 'folders', 'documents']);
        $storage = app(DocumentStorage::class);

        return Inertia::render('ventures/setup', $this->formOptions($this->user($request)) + [
            'step' => $step,
            'venture' => [
                'slug' => $venture->slug, 'name' => $venture->name, 'kind' => $venture->kind->value,
                'team_id' => $venture->team_id, 'tagline' => $venture->tagline, 'description' => $venture->description,
                'legal_name' => $venture->legal_name, 'cipc_number' => $venture->cipc_number,
                'founded_on' => $venture->founded_on?->toDateString(), 'website' => $venture->website,
                'stage' => $venture->stage->value, 'sector' => $venture->sector, 'province' => $venture->province,
                'bbbee_level' => $venture->bbbee_level, 'black_ownership' => $venture->black_ownership, 'black_women_ownership' => $venture->black_women_ownership,
                'black_youth_ownership' => $venture->black_youth_ownership,
                'status' => $venture->awaitingListingFee() ? 'approved' : $venture->status->value, 'statusLabel' => $venture->statusLabel(),
                'payUrl' => $venture->awaitingListingFee() ? ListingFee::checkoutUrl($venture) : null,
                'people' => $venture->people->map(fn (VenturePerson $p): array => [
                    'id' => $p->id, 'name' => $p->name, 'role' => $p->role->value, 'is_founder' => $p->is_founder,
                    'shareholding' => $p->shareholding !== null ? (float) $p->shareholding : null, 'linked' => $p->user_id !== null,
                ]),
                'folders' => $venture->folders->map(fn (DataRoomFolder $f): array => [
                    'id' => $f->id, 'name' => $f->name,
                    'documents' => $venture->documents->where('folder_id', $f->id)->values()->map(fn (Document $d): array => [
                        'id' => $d->id, 'name' => $d->original_name, 'size' => $d->size, 'type' => $d->mime_type,
                        'uploadedAt' => $d->created_at->toDateString(), 'url' => $storage->temporaryLink($d),
                        'review' => $d->review_status, 'reviewNote' => $d->review_note,
                    ]),
                ]),
            ],
            'limits' => ['maxMb' => DocumentStorage::MAX_KILOBYTES / 1024, 'extensions' => DocumentStorage::ALLOWED_EXTENSIONS],
        ]);
    }

    public function update(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        $data = $this->validateCompany($request, $this->user($request), $venture);
        unset($data['kind'], $data['team_id']);
        $venture->update($data);

        return to_route('ventures.setup', [$venture, 'people']);
    }

    public function updatePeople(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);

        $data = $request->validate([
            'people' => ['required', 'array', 'min:1', 'max:30'],
            'people.*.id' => ['nullable', 'integer'],
            'people.*.name' => ['required', 'string', 'max:255'],
            'people.*.role' => ['required', Rule::enum(PersonRole::class)],
            'people.*.shareholding' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], [], ['people.*.name' => 'name', 'people.*.role' => 'role', 'people.*.shareholding' => 'shareholding']);

        /** @var list<array{id?: int|null, name: string, role: string, shareholding?: float|int|string|null}> $rows */
        $rows = $data['people'];
        $total = array_sum(array_map(fn (array $p): float => (float) ($p['shareholding'] ?? 0), $rows));
        if ($total > 100.001) {
            throw ValidationException::withMessages(['people' => 'Shareholding adds up to '.round($total, 2).'%. It cannot be more than 100%.']);
        }

        DB::transaction(function () use ($venture, $rows): void {
            $keep = [];
            foreach ($rows as $row) {
                $attributes = [
                    'name' => $row['name'],
                    'role' => $row['role'],
                    'shareholding' => $row['shareholding'] ?? null,
                ];
                $existing = isset($row['id']) ? $venture->people()->whereKey($row['id'])->first() : null;
                if ($existing !== null) {
                    $existing->update($attributes);
                    $keep[] = $existing->id;
                } else {
                    $keep[] = $venture->people()->create($attributes)->id;
                }
            }
            // Founders linked to accounts are never removed here, so nobody locks themselves out.
            $venture->people()->whereNotIn('id', $keep)->where('is_founder', false)->delete();
        });

        return to_route('ventures.setup', [$venture, 'documents']);
    }

    public function submit(Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);

        if ($venture->status !== VentureStatus::Draft) {
            return back();
        }

        $missing = array_filter([
            $venture->description === null ? 'a description' : null,
            $venture->kind === VentureKind::MarketReady && $venture->cipc_number === null ? 'the CIPC registration number' : null,
        ]);
        // S64 Mohit 31 Dec, point 8: a document in each required folder (Team is optional).
        $missingFolders = $venture->missingRequiredFolders();
        if ($missingFolders !== []) {
            $missing[] = 'a document in '.implode(', ', $missingFolders);
        }
        if ($venture->sector === null || $venture->province === null) {
            $missing[] = 'the sector and province (step 1)';
        }

        if ($missing !== []) {
            return back()->withErrors(['submit' => 'Before submitting, add '.implode(', ', $missing).'.']);
        }
        // S54 Listing for investors needs the Venture Builder certificate.
        if (VentureBuilder::needsCertificate($venture)) {
            return back()->withErrors(['submit' => VentureBuilder::LOCKED]);
        }

        // S58 Issues 30 Dec: open a round in HQ's due diligence queue and tell HQ, so the venture has a reviewer.
        /** @var User $user */
        $user = request()->user();
        DB::transaction(function () use ($venture, $user): void {
            if (! $venture->reviews()->whereIn('status', VentureReview::ACTIVE)->exists()) {
                ReviewQueue::open($venture, $user, Pitch::where('venture_id', $venture->id)->first(), 'venture');
            }
            $venture->update(['status' => VentureStatus::InReview, 'submitted_at' => now()]);
        });

        return to_route('ventures.index')->with('status', 'venture-submitted');
    }

    /** @return array<string, mixed> */
    private function validateCompany(Request $request, User $user, ?Venture $venture = null): array
    {
        $request->merge(['cipc_number' => $request->filled('cipc_number') ? trim((string) $request->input('cipc_number')) : null]);

        $data = $request->validate([
            'kind' => [$venture === null ? 'required' : 'sometimes', Rule::enum(VentureKind::class)],
            'team_id' => ['nullable', 'required_if:kind,team_project', 'integer', Rule::in($this->ledTeams($user)->pluck('id')->all())],
            'name' => ['required', 'string', 'max:160'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'cipc_number' => ['nullable', 'regex:/^\d{4}\/\d{6}\/\d{2}$/', Rule::unique('ventures', 'cipc_number')->ignore($venture?->id)],
            'founded_on' => ['nullable', 'date', 'before_or_equal:today'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'stage' => ['required', Rule::enum(VentureStage::class)],
            // S64 Mohit 31 Dec, point 7: stage, sector and province are required.
            'sector' => ['required', Rule::in(Industries::slugs())],
            'province' => ['required', Rule::enum(Province::class)],
            // S23.4 Optional B-BBEE profile, for reporting only.
            'bbbee_level' => ['nullable', Rule::in(array_keys(Venture::BBBEE_LEVELS))],
            'black_ownership' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'black_women_ownership' => ['nullable', 'numeric', 'min:0', 'max:100', ...($request->filled('black_ownership') ? ['lte:black_ownership'] : [])],
            'black_youth_ownership' => ['nullable', 'numeric', 'min:0', 'max:100', ...($request->filled('black_ownership') ? ['lte:black_ownership'] : [])],
        ], [
            'black_women_ownership.lte' => 'Black women\'s ownership is part of black ownership, so it cannot be higher.',
            'black_youth_ownership.lte' => 'Black youth ownership is part of black ownership, so it cannot be higher.',
            'cipc_number.regex' => 'Use the CIPC format YYYY/NNNNNN/NN, for example 2021/123456/07.',
            'team_id.required_if' => 'Choose the team this project belongs to.',
        ]);

        if (($data['kind'] ?? null) !== VentureKind::TeamProject->value) {
            $data['team_id'] = null;
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function formOptions(User $user): array
    {
        return [
            'steps' => self::STEPS,
            'teams' => $this->ledTeams($user)->map(fn (Team $t): array => ['id' => $t->id, 'name' => $t->name])->values(),
            'canMarketReady' => $user->can('create', [Venture::class, VentureKind::MarketReady]),
            'provinces' => Province::options(),
            'sectors' => Industries::slugs(),
            'stages' => array_map(fn (VentureStage $s): string => $s->value, VentureStage::cases()),
            'bbbeeLevels' => Venture::BBBEE_LEVELS,
        ];
    }

    /** @return Collection<int, Team> */
    private function ledTeams(User $user): Collection
    {
        return Team::whereHas('members', fn ($q) => $q->where('users.id', $user->id)->where('team_members.role', 'lead'))->get(['id', 'name']);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
