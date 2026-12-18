<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Ecosystem\Models\PilotBrief;
use App\Modules\Ecosystem\Models\PilotMilestone;
use App\Modules\Ecosystem\Support\PilotAgreements;
use App\Modules\Ecosystem\Support\SupplierReadiness;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Http\Controllers\ProfileWizardController;
use App\Modules\Platform\Achievements\Achievements;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\ReviewNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S5-D1 Pilots. Organisations publish briefs and select ventures; both sides track milestones;
 * the organisation signs off each milestone and records the result, which then shows on the
 * venture's listing.
 */
class PilotController extends Controller
{
    /** Open briefs for founders, and the pilots they take part in. */
    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('pilots/index', [
            'briefs' => PilotBrief::open()->with('organisation:id,name,slug')->latest('published_at')->get()->map(fn (PilotBrief $b): array => $this->briefCard($b)),
            'mine' => $this->pilotsFor($user)->map(fn (Pilot $p): array => [
                'id' => $p->id, 'title' => $p->title, 'organisation' => $p->organisation->name, 'status' => $p->status,
                'statusLabel' => Pilot::STATUSES[$p->status] ?? $p->status, 'name' => $p->name(),
            ])->values(),
        ]);
    }

    public function brief(Request $request, PilotBrief $brief): Response
    {
        $user = $this->user($request);
        $admin = $brief->organisation->isAdmin($user) || $user->can('staff');
        abort_unless($brief->published_at !== null || $admin, 404);

        return Inertia::render('pilots/brief', [
            'brief' => $this->briefCard($brief) + ['problem' => $brief->problem, 'success' => $brief->success, 'published' => $brief->published_at !== null],
            'isAdmin' => $admin,
            'ventures' => $this->ledVentures($user)->map(fn (Venture $v): array => [
                'id' => $v->id, 'name' => $v->name, 'supplierReady' => SupplierReadiness::isReady($v),
                'applied' => Pilot::where('pilot_brief_id', $brief->id)->where('venture_id', $v->id)->exists(),
            ])->values(),
            'applications' => $admin ? $brief->pilots()->with('venture')->latest()->get()->map(fn (Pilot $p): array => [
                'id' => $p->id, 'name' => $p->name(), 'slug' => $p->venture?->slug, 'proposal' => $p->proposal, 'status' => $p->status,
                'statusLabel' => Pilot::STATUSES[$p->status] ?? $p->status, 'supplierReady' => $p->venture !== null && SupplierReadiness::isReady($p->venture),
                'appliedOn' => $p->created_at?->toFormattedDateString(),
            ])->values() : [],
        ]);
    }

    public function apply(Request $request, PilotBrief $brief): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($brief->isOpen(), 403);
        $ids = $this->ledVentures($user)->pluck('id')->all();
        $data = $request->validate([
            'venture_id' => ['required', 'integer', Rule::in($ids), Rule::unique('pilots')->where('pilot_brief_id', $brief->id)],
            'proposal' => ['required', 'string', 'min:80', 'max:3000'],
        ], ['venture_id.unique' => 'This venture has already applied.'], ['proposal' => 'how you would run the pilot']);

        $pilot = Pilot::create([
            'organisation_id' => $brief->organisation_id, 'pilot_brief_id' => $brief->id, 'venture_id' => $data['venture_id'], 'applied_by' => $user->id,
            'title' => $brief->title, 'status' => 'applied', 'proposal' => $data['proposal'],
        ]);
        foreach ($this->orgAdmins($brief->organisation) as $admin) {
            app(Notifier::class)->send($admin, Category::Applications, 'New pilot application: '.$brief->title, $pilot->name().' applied.', '/pilots/briefs/'.$brief->slug, 'Review applications');
        }

        return back()->with('status', 'pilot-applied');
    }

    /** The shared pilot workspace: milestones, evidence, sign-off and results. */
    public function show(Request $request, Pilot $pilot, DocumentStorage $storage): Response
    {
        $user = $this->user($request);
        $admin = $pilot->organisation->isAdmin($user) || $user->can('staff');
        abort_unless($admin || $pilot->isParticipant($user), 403);
        $pilot->load(['milestones.evidenceDocument', 'milestones.signer:id,name', 'brief', 'venture']);

        return Inertia::render('pilots/show', [
            'pilot' => [
                'id' => $pilot->id, 'title' => $pilot->title, 'name' => $pilot->name(), 'status' => $pilot->status, 'statusLabel' => Pilot::STATUSES[$pilot->status] ?? $pilot->status,
                'organisation' => $pilot->organisation->name, 'proposal' => $pilot->proposal, 'fromChallenge' => $pilot->challenge_submission_id !== null,
                'brief' => $pilot->brief === null ? null : ['slug' => $pilot->brief->slug, 'success' => $pilot->brief->success, 'durationWeeks' => $pilot->brief->duration_weeks],
                'startedOn' => $pilot->started_at?->toFormattedDateString(), 'completedOn' => $pilot->completed_at?->toFormattedDateString(),
                'result' => $pilot->status === 'completed' ? self::result($pilot) : null,
                'needsVenture' => $pilot->venture_id === null,
                'agreement' => self::agreementCard($pilot),
            ],
            'milestones' => $pilot->milestones->map(fn (PilotMilestone $m): array => [
                'id' => $m->id, 'title' => $m->title, 'dueOn' => $m->due_on?->toFormattedDateString(), 'payment' => $m->payment, 'evidence' => $m->evidence,
                'file' => $m->evidenceDocument === null ? null : ['name' => $m->evidenceDocument->original_name, 'url' => $storage->temporaryLink($m->evidenceDocument)],
                'submittedOn' => $m->submitted_at?->toFormattedDateString(), 'signedOff' => $m->signed_off_at !== null,
                'signedOffBy' => $m->signer?->name, 'signedOffOn' => $m->signed_off_at?->toFormattedDateString(), 'note' => $m->sign_off_note,
            ]),
            'isAdmin' => $admin,
            'isParticipant' => $pilot->isParticipant($user),
            'ventures' => $pilot->venture_id === null ? $this->ledVentures($user)->map(fn (Venture $v): array => ['id' => $v->id, 'name' => $v->name])->values() : [],
            'outcomes' => Pilot::OUTCOMES,
        ]);
    }

    /** A challenge winner accepts the invitation; the pilot starts. */
    public function accept(Request $request, Pilot $pilot): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($pilot->status === 'invited' && $pilot->isParticipant($user), 403);
        $data = $request->validate(['venture_id' => ['nullable', 'integer', Rule::in($this->ledVentures($user)->pluck('id')->all())]]);
        $pilot->update(['status' => 'running', 'started_at' => now(), 'venture_id' => $pilot->venture_id ?? ($data['venture_id'] ?? null)]);
        foreach ($this->orgAdmins($pilot->organisation) as $admin) {
            app(Notifier::class)->send($admin, Category::Applications, $pilot->name().' accepted the pilot', 'Add the milestones you will sign off.', '/pilots/'.$pilot->id, 'Open the pilot');
        }

        return back()->with('status', 'pilot-accepted');
    }

    public function submitEvidence(Request $request, Pilot $pilot, PilotMilestone $milestone, DocumentStorage $storage): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($milestone->pilot_id === $pilot->id && $pilot->isParticipant($user) && $pilot->status === 'running', 403);
        abort_if($milestone->signed_off_at !== null, 403);
        if (! PilotAgreements::signed($pilot)) {
            return back()->withErrors(['evidence' => 'Both sides must sign the pilot agreement before evidence is submitted.']);
        }
        $data = $request->validate([
            'evidence' => ['required', 'string', 'min:20', 'max:3000'],
            'file' => ['nullable', 'file', 'max:'.DocumentStorage::MAX_KILOBYTES, 'mimes:'.implode(',', DocumentStorage::ALLOWED_EXTENSIONS)],
        ]);
        $documentId = $milestone->evidence_document_id;
        if ($request->hasFile('file')) {
            $documentId = $storage->store(self::uploaded($request), $pilot, $user)->id;
        }
        $milestone->update(['evidence' => $data['evidence'], 'evidence_document_id' => $documentId, 'submitted_at' => now()]);
        foreach ($this->orgAdmins($pilot->organisation) as $admin) {
            app(Notifier::class)->send($admin, Category::Applications, 'Evidence ready to sign off: '.$milestone->title, $pilot->name().' submitted evidence.', '/pilots/'.$pilot->id, 'Review evidence');
        }

        return back();
    }

    // ---- Organisation side ----

    public function manage(Request $request, Organisation $organisation): Response
    {
        $this->orgAdmin($request, $organisation);

        return Inertia::render('organisations/pilots', [
            'organisation' => ['slug' => $organisation->slug, 'name' => $organisation->name, 'verified' => $organisation->verified_at !== null],
            'briefs' => PilotBrief::where('organisation_id', $organisation->id)->withCount('pilots')->latest()->get()->map(fn (PilotBrief $b): array => $this->briefCard($b) + [
                'published' => $b->published_at !== null, 'applications' => $b->pilots_count,
            ]),
            'pilots' => Pilot::where('organisation_id', $organisation->id)->whereIn('status', ['invited', 'running', 'completed'])->with(['venture', 'team'])->latest()->get()
                ->map(fn (Pilot $p): array => ['id' => $p->id, 'title' => $p->title, 'name' => $p->name(), 'status' => $p->status, 'statusLabel' => Pilot::STATUSES[$p->status] ?? $p->status]),
            'options' => ['sectors' => ProfileWizardController::SECTORS, 'provinces' => Province::options()],
        ]);
    }

    public function storeBrief(Request $request, Organisation $organisation): RedirectResponse
    {
        $user = $this->orgAdmin($request, $organisation);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'], 'problem' => ['required', 'string', 'min:40', 'max:5000'],
            'success' => ['required', 'string', 'min:20', 'max:2000'], 'budget' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'duration_weeks' => ['required', 'integer', 'between:1,104'], 'sector' => ['nullable', Rule::in(ProfileWizardController::SECTORS)],
            'province' => ['nullable', 'string', 'max:40'], 'closes_at' => ['required', 'date', 'after:today'], 'publish' => ['boolean'],
        ], [], ['success' => 'what success looks like']);
        $brief = PilotBrief::create(collect($data)->except('publish')->all() + [
            'organisation_id' => $organisation->id, 'created_by' => $user->id, 'slug' => Str::slug($data['title']).'-'.Str::lower(Str::random(4)),
            'published_at' => ! empty($data['publish']) ? now() : null,
        ]);
        app(RecordAuditEvent::class)->handle('pilot.brief_created', $brief);

        return to_route('ecosystem.pilots.brief', $brief)->with('status', 'brief-created');
    }

    public function publish(Request $request, PilotBrief $brief): RedirectResponse
    {
        $this->orgAdmin($request, $brief->organisation);
        $brief->update(['published_at' => $brief->published_at ?? now()]);

        return back();
    }

    /** Select (the pilot starts) or decline an application. */
    public function decide(Request $request, Pilot $pilot): RedirectResponse
    {
        $this->orgAdmin($request, $pilot->organisation);
        abort_unless($pilot->status === 'applied', 403);
        $data = $request->validate(['decision' => ['required', Rule::in(['select', 'decline'])], 'note' => ['nullable', 'string', 'max:1000']]);
        $selected = $data['decision'] === 'select';
        $pilot->update(['status' => $selected ? 'running' : 'declined', 'started_at' => $selected ? now() : null]);
        app(RecordAuditEvent::class)->handle('pilot.'.($selected ? 'selected' : 'declined'), $pilot);

        foreach ($this->participants($pilot) as $person) {
            app(Notifier::class)->send($person, Category::Applications,
                $selected ? 'Selected for a pilot: '.$pilot->title : 'Pilot application: '.$pilot->title,
                ($selected ? $pilot->organisation->name.' chose you. ' : 'You were not selected this time. ').($data['note'] ?? ''),
                $selected ? '/pilots/'.$pilot->id : '/pilots', $selected ? 'Open the pilot' : 'See other briefs', urgent: $selected);
        }

        return back();
    }

    public function storeMilestone(Request $request, Pilot $pilot): RedirectResponse
    {
        $this->orgAdmin($request, $pilot->organisation);
        abort_unless(in_array($pilot->status, ['invited', 'running'], true), 403);
        if (PilotAgreements::locked($pilot)) {
            return back()->withErrors(['title' => 'The milestones are part of the agreement. Withdraw the draft agreement to change them.']);
        }
        $data = $request->validate(['title' => ['required', 'string', 'max:160'], 'due_on' => ['nullable', 'date'], 'payment' => ['nullable', 'integer', 'min:0', 'max:1000000000']]);
        $pilot->milestones()->create($data + ['position' => (int) $pilot->milestones()->max('position') + 1]);

        return back();
    }

    public function signOff(Request $request, Pilot $pilot, PilotMilestone $milestone): RedirectResponse
    {
        $user = $this->orgAdmin($request, $pilot->organisation);
        abort_unless($milestone->pilot_id === $pilot->id && $milestone->submitted_at !== null && $milestone->signed_off_at === null, 403);
        if (! PilotAgreements::signed($pilot)) {
            return back()->withErrors(['note' => 'Both sides must sign the pilot agreement before milestones are signed off.']);
        }
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $milestone->update(['signed_off_by' => $user->id, 'signed_off_at' => now(), 'sign_off_note' => $data['note'] ?? null]);
        app(RecordAuditEvent::class)->handle('pilot.milestone_signed_off', $pilot, [], ['milestone' => $milestone->title]);
        foreach ($this->participants($pilot) as $person) {
            app(Notifier::class)->send($person, Category::Applications, 'Milestone signed off: '.$milestone->title, $data['note'] ?? null, '/pilots/'.$pilot->id, 'Open the pilot');
        }

        return back();
    }

    /** The organisation closes the pilot with its result; completed results show on the venture's listing. */
    public function complete(Request $request, Pilot $pilot): RedirectResponse
    {
        $this->orgAdmin($request, $pilot->organisation);
        abort_unless($pilot->status === 'running', 403);
        $data = $request->validate([
            'outcome' => ['required', Rule::in(array_keys(Pilot::OUTCOMES))], 'summary' => ['required', 'string', 'min:40', 'max:2000'],
            'measures' => ['array', 'max:6'], 'measures.*.label' => ['required', 'string', 'max:80'], 'measures.*.value' => ['required', 'string', 'max:80'],
            'rating' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:1000'],
        ]);
        if ($pilot->milestones()->whereNull('signed_off_at')->exists()) {
            return back()->withErrors(['outcome' => 'Sign off or remove every milestone first.']);
        }
        DB::transaction(fn () => $pilot->update([
            'status' => 'completed', 'completed_at' => now(), 'outcome' => $data['outcome'], 'summary' => $data['summary'],
            'measures' => array_values(array_map(fn (array $m): array => ['label' => (string) $m['label'], 'value' => (string) $m['value']], $data['measures'] ?? [])),
            'rating' => $data['rating'], 'comment' => $data['comment'] ?? null,
        ]));
        app(RecordAuditEvent::class)->handle('pilot.completed', $pilot, [], ['outcome' => $data['outcome'], 'rating' => $data['rating']]);
        // S22.5 A verifiable pilot completion certificate for each founder or team member.
        foreach ($this->participants($pilot) as $person) {
            Achievements::issue($person, 'pilot_completion', 'Pilot completed: '.$pilot->title.' ('.(Pilot::OUTCOMES[$data['outcome']] ?? $data['outcome']).')',
                $pilot->organisation->name, $pilot, $pilot->name());
        }
        foreach ($this->participants($pilot) as $person) {
            app(Notifier::class)->send($person, Category::Applications, 'Pilot results recorded: '.$pilot->title,
                'The results now show on your venture listing.', '/pilots/'.$pilot->id, 'See results');
        }

        return back();
    }

    public function destroyMilestone(Request $request, Pilot $pilot, PilotMilestone $milestone): RedirectResponse
    {
        $this->orgAdmin($request, $pilot->organisation);
        abort_unless($milestone->pilot_id === $pilot->id && $milestone->signed_off_at === null, 403);
        if (PilotAgreements::locked($pilot)) {
            return back()->withErrors(['title' => 'The milestones are part of the agreement. Withdraw the draft agreement to change them.']);
        }
        $milestone->delete();

        return back();
    }

    /** S22.2 The organisation prepares the pilot agreement from the brief and milestones. */
    public function prepareAgreement(Request $request, Pilot $pilot): RedirectResponse
    {
        $user = $this->orgAdmin($request, $pilot->organisation);
        $problem = PilotAgreements::prepare($pilot, $user);
        if ($problem !== null) {
            return back()->withErrors(['agreement' => $problem]);
        }

        return to_route('platform.legal.show', $pilot->fresh()?->agreement_document_id);
    }

    public function withdrawAgreement(Request $request, Pilot $pilot): RedirectResponse
    {
        $this->orgAdmin($request, $pilot->organisation);
        if (! PilotAgreements::withdraw($pilot)) {
            return back()->withErrors(['agreement' => 'A signed agreement cannot be withdrawn.']);
        }

        return back();
    }

    /** @return array<string, mixed> */
    private static function agreementCard(Pilot $pilot): array
    {
        $document = PilotAgreements::document($pilot);

        return [
            'required' => $pilot->agreement_required,
            'id' => $document?->id,
            'status' => $document === null ? 'none' : $document->status,
            'signed' => $document === null ? 0 : $document->signatures()->count(),
            'parties' => $document === null ? 2 : count($document->parties),
        ];
    }

    /** @return array<string, mixed> */
    public static function result(Pilot $pilot): array
    {
        return [
            'title' => $pilot->title, 'organisation' => $pilot->organisation->name, 'outcome' => $pilot->outcome,
            'outcomeLabel' => Pilot::OUTCOMES[(string) $pilot->outcome] ?? null, 'summary' => $pilot->summary, 'measures' => $pilot->measures ?? [],
            'rating' => $pilot->rating, 'comment' => $pilot->comment, 'completedOn' => $pilot->completed_at?->toFormattedDateString(),
        ];
    }

    /** @return array<string, mixed> */
    private function briefCard(PilotBrief $b): array
    {
        return [
            'slug' => $b->slug, 'title' => $b->title, 'organisation' => $b->organisation->name, 'budget' => $b->budget, 'durationWeeks' => $b->duration_weeks,
            'sector' => $b->sector, 'province' => $b->province, 'closesOn' => $b->closes_at->toFormattedDateString(), 'open' => $b->isOpen(),
        ];
    }

    /** @return Collection<int, Pilot> */
    private function pilotsFor(User $user): Collection
    {
        $ventureIds = $this->ledVentures($user)->pluck('id');
        $teamIds = DB::table('team_members')->where('user_id', $user->id)->pluck('team_id');

        return Pilot::with(['organisation:id,name', 'venture', 'team'])->where(fn ($q) => $q->whereIn('venture_id', $ventureIds)->orWhereIn('team_id', $teamIds))
            ->latest()->get()->toBase();
    }

    /** @return Collection<int, Venture> */
    private function ledVentures(User $user): Collection
    {
        return Venture::query()->where(fn ($q) => $q->where('created_by', $user->id)
            ->orWhereHas('people', fn ($p) => $p->where('user_id', $user->id)->where('is_founder', true))
            ->orWhereHas('team.members', fn ($m) => $m->where('users.id', $user->id)->where('team_members.role', 'lead')))
            ->orderBy('name')->get()->toBase();
    }

    /** @return Collection<int, User> */
    private function participants(Pilot $pilot): Collection
    {
        $people = $pilot->venture !== null ? ReviewNotifications::founders($pilot->venture) : collect();
        if ($pilot->team !== null) {
            $people = $people->merge($pilot->team->members()->get());
        }

        return $people->unique('id')->values();
    }

    /** @return Collection<int, User> */
    private function orgAdmins(Organisation $organisation): Collection
    {
        return $organisation->members()->wherePivot('role', 'admin')->get()->toBase();
    }

    private function orgAdmin(Request $request, Organisation $organisation): User
    {
        $user = $this->user($request);
        abort_unless($organisation->isAdmin($user) || $user->can('staff'), 403);

        return $user;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private static function uploaded(Request $request): UploadedFile
    {
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        return $file;
    }
}
