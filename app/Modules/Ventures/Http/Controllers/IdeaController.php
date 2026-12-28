<?php

namespace App\Modules\Ventures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Support\Industries;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\IdeaBank\IdeaBank;
use App\Modules\Ventures\IdeaBank\IdeaMarket;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaFee;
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
                'registeredOn' => $i->registered_at?->format('j M Y'),
                'unlocks' => IdeaUnlock::where('idea_id', $i->id)->whereNotNull('signed_at')->count(),
                'offers' => IdeaOffer::where('idea_id', $i->id)->whereIn('status', ['open', 'accepted'])->count(),
            ])->values(),
            'sectors' => Industries::slugs(),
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
            'idea' => $idea->only(['slug', 'title', 'teaser', 'problem', 'body', 'sector', 'deal', 'asking_price', 'fingerprint', 'status', 'ownership', 'views']) + [
                // S55 marketplace: shelf, fee, proof, featured spot.
                'kind' => $idea->isPrototype() ? 'prototype' : 'idea', 'listingFee' => $idea->listing_fee, 'feeNote' => $idea->fee_note,
                'featuredUntil' => $idea->isFeatured() ? $idea->featured_until?->format('j M Y') : null, 'proofChecked' => $idea->proof_verified_at !== null,
                'hasProof' => $idea->proof_document_id !== null, 'declaredAt' => isset($idea->declaration['at']) ? (string) $idea->declaration['at'] : null,
                'registeredAt' => $idea->registered_at?->timezone('Africa/Johannesburg')->format('j F Y H:i:s'),
                'statusLabel' => Idea::STATUSES[$idea->status] ?? $idea->status,
            ],
            'offers' => IdeaOffer::with('buyer:id,name')->where('idea_id', $idea->id)->latest('updated_at')->get()->map(fn (IdeaOffer $o): array => [
                'id' => $o->id, 'buyer' => $o->buyer->name, 'deal' => Idea::DEALS[$o->deal] ?? $o->deal, 'amount' => $o->amount,
                'status' => IdeaOffer::STATUSES[$o->status] ?? $o->status, 'yourTurn' => $o->waiting_on === $idea->owner_id,
            ])->values(),
            'unlocks' => IdeaUnlock::where('idea_id', $idea->id)->whereNotNull('signed_at')->count(),
            'sectors' => Industries::slugs(),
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
            'ownershipOptions' => Idea::OWNERSHIP,
            'declaration' => self::DECLARATION,
            'listingQuote' => IdeaMarket::quote($this->user($request), 'listing', $idea),
            'featuredQuotes' => ['featured_7' => IdeaMarket::quote($this->user($request), 'featured_7', $idea), 'featured_30' => IdeaMarket::quote($this->user($request), 'featured_30', $idea)],
            'featuredSpotsLeft' => IdeaMarket::featuredSpotsLeft($idea->sector),
            'pendingInvoice' => ($fee = IdeaFee::with('invoice:id,reference,status')->where('idea_id', $idea->id)->where('status', 'due')->latest('id')->first()) === null || $fee->invoice === null
                ? null : ['label' => IdeaMarket::FEES[$fee->fee] ?? $fee->fee, 'url' => '/billing/invoices/'.$fee->invoice->reference],
        ]);
    }

    /** S55 What the seller confirms before an idea is registered and listed. */
    public const DECLARATION = 'I confirm that this idea is mine to sell or licence as I chose above; that nobody else (an employer, university, partner or funder) owns it or has a claim on it '
        .'unless I said so; that what I wrote is true; and that I will compensate Grassroots Enterprise and the buyer if it is not. I understand that registering an idea '
        .'proves when I registered it, not that it is protected by law, and that buyers decide for themselves.';

    public function update(Request $request, Idea $idea): RedirectResponse
    {
        $this->owner($request, $idea);
        // ★ Registered text is fixed, so the fingerprint keeps proving what was registered.
        abort_if($idea->isRegistered(), 422, 'A registered idea cannot be changed. Withdraw it and register a new version.');
        $idea->update($this->validated($request));

        return back()->with('status', 'idea-saved');
    }

    /**
     * S55 Register and list: the seller declares ownership (and uploads proof for a prototype); the text is fingerprinted;
     * then the listing fee is charged or covered. The idea goes live once the fee is settled.
     */
    public function register(Request $request, Idea $idea, DocumentStorage $storage): RedirectResponse
    {
        $this->owner($request, $idea);
        abort_if($idea->isRegistered(), 422);
        $user = $this->user($request);
        $forSale = $idea->deal !== 'team';
        $data = $request->validate([
            'ownership' => [Rule::requiredIf($forSale), 'nullable', Rule::in(array_keys(Idea::OWNERSHIP))],
            'declare' => [Rule::requiredIf($forSale), 'accepted'],
            'proof' => [Rule::requiredIf($forSale && $idea->isPrototype() && $idea->proof_document_id === null), 'nullable', ...array_values(array_diff(DocumentStorage::rules(), ['required']))],
        ], ['declare.required' => 'Please confirm the declaration.', 'declare.accepted' => 'Please confirm the declaration.', 'proof.required' => 'Add a photo, video or report of the working prototype.']);

        if (($data['proof'] ?? null) !== null) {
            $idea->forceFill(['proof_document_id' => $storage->store($data['proof'], $idea, $user)->id, 'proof_verified_at' => null])->save();
        }
        $idea->forceFill([
            'fingerprint' => $idea->computeFingerprint(), 'registered_at' => now(), 'ownership' => $data['ownership'] ?? null,
            'declaration' => $forSale ? ['text' => self::DECLARATION, 'hash' => hash('sha256', self::DECLARATION), 'at' => now()->toIso8601String(), 'ip' => $request->ip()] : null,
            'status' => $forSale ? 'awaiting_fee' : 'listed',
        ])->save();
        app(RecordAuditEvent::class)->handle('idea.registered', $idea, [], ['fingerprint' => $idea->fingerprint, 'ownership' => $idea->ownership]);
        if (! $forSale) {
            return back()->with('status', 'idea-registered');
        }
        $fee = IdeaMarket::charge($user, 'listing', $idea);

        return $fee->status === 'covered'
            ? back()->with('status', 'Registered and listed. '.$fee->covered_reason.'.')
            : redirect('/billing/invoices/'.$fee->invoice?->reference)->with('status', 'Registered. Pay the listing fee and your idea goes live straight away.');
    }

    /** S55 A featured spot at the top of the idea's category, for 7 or 30 days. */
    public function feature(Request $request, Idea $idea): RedirectResponse
    {
        $this->owner($request, $idea);
        abort_unless($idea->status === 'listed', 422, 'Only a listed idea can be featured.');
        $data = $request->validate(['fee' => ['required', Rule::in(['featured_7', 'featured_30'])]]);
        if (! $idea->isFeatured() && IdeaMarket::featuredSpotsLeft($idea->sector) < 1) {
            throw ValidationException::withMessages(['fee' => 'All featured spots in this category are taken. Try again when one ends.']);
        }
        $fee = IdeaMarket::charge($this->user($request), $data['fee'], $idea);

        return $fee->status === 'covered'
            ? back()->with('status', 'Featured until '.$idea->fresh()?->featured_until?->format('j M Y').'. '.$fee->covered_reason.'.')
            : redirect('/billing/invoices/'.$fee->invoice?->reference)->with('status', 'Pay the invoice and your idea is featured straight away.');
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
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'teaser' => ['required', 'string', 'min:40', 'max:600'],
            'body' => ['required', 'string', 'min:200', 'max:30000'],
            'sector' => ['required', Rule::in(Industries::slugs())],
            'deal' => ['required', Rule::in(array_keys(Idea::DEALS))],
            'asking_price' => ['nullable', 'integer', 'min:1000'],
            // S55 the problem it solves, and which shelf: an idea, or a working prototype.
            'problem' => ['nullable', 'string', 'max:1000'],
            'readiness' => ['nullable', Rule::in(['idea', 'prototype'])],
        ]);
        if (($data['readiness'] ?? null) === null) {
            unset($data['readiness']);
        }

        return $data;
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
