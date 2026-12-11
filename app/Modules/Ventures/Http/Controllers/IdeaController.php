<?php

namespace App\Modules\Ventures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Http\Controllers\ProfileWizardController;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Ventures\IdeaBank\IdeaBank;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\IdeaTeamInterest;
use App\Modules\Ventures\Models\IdeaUnlock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** S8-C1 Innovators register ideas, list them for buyers and follow the offers. */
class IdeaController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('ideas/index', [
            'ideas' => Idea::where('owner_id', $user->id)->latest('id')->get()->map(fn (Idea $i): array => [
                'slug' => $i->slug, 'title' => $i->title, 'status' => $i->status, 'statusLabel' => Idea::STATUSES[$i->status] ?? $i->status,
                'registeredOn' => $i->registered_at?->toFormattedDateString(),
                'unlocks' => IdeaUnlock::where('idea_id', $i->id)->whereNotNull('signed_at')->count(),
                'offers' => IdeaOffer::where('idea_id', $i->id)->whereIn('status', ['open', 'accepted'])->count(),
            ])->values(),
            'sectors' => ProfileWizardController::SECTORS,
            'deals' => Idea::DEALS,
            // S19.4 the Idea Bank opens with live challenges, the honest protection notice and the success-only fee.
            'challenges' => IdeaBank::openChallenges(),
            'protection' => IdeaBank::PROTECTION_NOTICE,
            'commissionPercent' => IdeaBank::commissionPercent(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $this->validated($request);
        $idea = Idea::create($data + ['owner_id' => $user->id, 'slug' => Str::slug(Str::limit($data['title'], 60, '')).'-'.Str::lower(Str::random(6)), 'status' => 'draft']);

        return to_route('ventures.ideas.show', $idea)->with('status', 'idea-saved');
    }

    public function show(Request $request, Idea $idea): Response
    {
        $this->owner($request, $idea);

        return Inertia::render('ideas/show', [
            'idea' => $idea->only(['slug', 'title', 'teaser', 'body', 'sector', 'deal', 'asking_price', 'fingerprint', 'status']) + [
                'registeredAt' => $idea->registered_at?->timezone('Africa/Johannesburg')->format('j F Y H:i:s'),
                'statusLabel' => Idea::STATUSES[$idea->status] ?? $idea->status,
            ],
            'offers' => IdeaOffer::with('buyer:id,name')->where('idea_id', $idea->id)->latest('updated_at')->get()->map(fn (IdeaOffer $o): array => [
                'id' => $o->id, 'buyer' => $o->buyer->name, 'deal' => Idea::DEALS[$o->deal] ?? $o->deal, 'amount' => $o->amount,
                'status' => IdeaOffer::STATUSES[$o->status] ?? $o->status, 'yourTurn' => $o->waiting_on === $idea->owner_id,
            ])->values(),
            'unlocks' => IdeaUnlock::where('idea_id', $idea->id)->whereNotNull('signed_at')->count(),
            'sectors' => ProfileWizardController::SECTORS,
            'deals' => Idea::DEALS,
            'verifyUrl' => $idea->fingerprint === null ? null : route('ventures.idea-bank.verify', ['fingerprint' => $idea->fingerprint]),
            // S19.4 readiness with a guidance price, people who want to build it, the protection notice and the fee.
            'readiness' => ['level' => $idea->readiness, 'interviews' => $idea->interviews, 'levels' => Idea::READINESS,
                'guidance' => collect(Idea::READINESS)->map(fn (string $label, string $key): array => IdeaBank::guidance($key))],
            'interests' => IdeaTeamInterest::with('user:id,name,email')->where('idea_id', $idea->id)->latest()->get()->map(fn (IdeaTeamInterest $i): array => [
                'id' => $i->id, 'name' => $i->user->name, 'role' => IdeaTeamInterest::ROLES[$i->role] ?? $i->role, 'message' => $i->message, 'status' => $i->status,
                'email' => $i->status === 'accepted' ? $i->user->email : null,
            ])->values(),
            'protection' => IdeaBank::PROTECTION_NOTICE,
            'commissionPercent' => IdeaBank::commissionPercent(),
        ]);
    }

    public function update(Request $request, Idea $idea): RedirectResponse
    {
        $this->owner($request, $idea);
        // ★ Registered text is fixed, so the fingerprint keeps proving what was registered.
        abort_if($idea->isRegistered(), 422, 'A registered idea cannot be changed. Withdraw it and register a new version.');
        $idea->update($this->validated($request));

        return back()->with('status', 'idea-saved');
    }

    public function register(Request $request, Idea $idea): RedirectResponse
    {
        $this->owner($request, $idea);
        abort_if($idea->isRegistered(), 422);
        $idea->forceFill(['fingerprint' => $idea->computeFingerprint(), 'registered_at' => now(), 'status' => 'listed'])->save();
        app(RecordAuditEvent::class)->handle('idea.registered', $idea, [], ['fingerprint' => $idea->fingerprint]);

        return back()->with('status', 'idea-registered');
    }

    /** S19.4 Readiness can grow after registration: it is not part of the registered text. */
    public function readiness(Request $request, Idea $idea): RedirectResponse
    {
        $this->owner($request, $idea);
        $data = $request->validate([
            'readiness' => ['required', Rule::in(array_keys(Idea::READINESS))],
            'interviews' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);
        if ($data['readiness'] !== 'idea' && $data['interviews'] < 5) {
            throw ValidationException::withMessages(['interviews' => 'Talk to at least five possible customers before you call the idea validated.']);
        }
        $idea->update($data);

        return back()->with('status', 'idea-saved');
    }

    public function withdraw(Request $request, Idea $idea): RedirectResponse
    {
        $this->owner($request, $idea);
        abort_if($idea->status === 'sold', 422);
        $idea->update(['status' => 'withdrawn']);
        IdeaOffer::where('idea_id', $idea->id)->where('status', 'open')->update(['status' => 'declined', 'waiting_on' => null]);

        return back()->with('status', 'idea-withdrawn');
    }

    public function certificate(Request $request, Idea $idea): Response
    {
        $this->owner($request, $idea);
        abort_unless($idea->isRegistered(), 404);

        return Inertia::render('ideas/certificate', [
            'idea' => ['title' => $idea->title, 'owner' => $idea->owner->name, 'fingerprint' => $idea->fingerprint,
                'registeredAt' => $idea->registered_at?->timezone('Africa/Johannesburg')->format('j F Y H:i:s').' SAST'],
            'verifyUrl' => route('ventures.idea-bank.verify', ['fingerprint' => $idea->fingerprint]),
        ]);
    }

    /** Anyone can check a fingerprint: it confirms the title and time, never the idea itself. */
    public function verify(Request $request): Response
    {
        $fingerprint = strtolower((string) $request->query('fingerprint', ''));
        $idea = preg_match('/^[a-f0-9]{64}$/', $fingerprint) === 1 ? Idea::where('fingerprint', $fingerprint)->first() : null;

        return Inertia::render('ideas/verify', [
            'fingerprint' => $fingerprint,
            'found' => $idea === null ? null : ['title' => $idea->title, 'registeredAt' => $idea->registered_at?->timezone('Africa/Johannesburg')->format('j F Y H:i:s').' SAST'],
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'teaser' => ['required', 'string', 'min:40', 'max:600'],
            'body' => ['required', 'string', 'min:200', 'max:30000'],
            'sector' => ['required', Rule::in(ProfileWizardController::SECTORS)],
            'deal' => ['required', Rule::in(array_keys(Idea::DEALS))],
            'asking_price' => ['nullable', 'integer', 'min:1000'],
        ]);
    }

    private function owner(Request $request, Idea $idea): void
    {
        abort_unless($idea->owner_id === $this->user($request)->id, 404);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
