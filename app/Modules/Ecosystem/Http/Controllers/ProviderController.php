<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\ProviderProfile;
use App\Modules\Ecosystem\Models\ProviderReview;
use App\Modules\Ecosystem\Models\QuoteRequest;
use App\Modules\Identity\Enums\Province;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Billing\Models\Plan;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Platform\Support\Conversations;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S6-D1 The service-provider marketplace: listings on the provider plan with checked credentials,
 * two-tap quote requests, quotes, and reviews only from founders whose quote was accepted.
 */
class ProviderController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate(['specialism' => ['nullable', Rule::in(array_keys(ProviderProfile::SPECIALISMS))], 'province' => ['nullable', 'string', 'max:40']]);
        $providers = ProviderProfile::listed()->withAvg('reviews', 'rating')->withCount('reviews')
            ->when($filters['specialism'] ?? null, fn ($q, $s) => $q->whereJsonContains('specialisms', $s))
            ->when($filters['province'] ?? null, fn ($q, $p) => $q->where(fn ($w) => $w->whereJsonContains('provinces', $p)->orWhere('remote', true)))
            ->orderByDesc('reviews_avg_rating')->orderBy('business_name')->paginate(20)->withQueryString();

        return Inertia::render('providers/index', [
            'providers' => $providers->through(fn (ProviderProfile $p): array => $this->card($p)),
            'filters' => (object) array_filter($filters, fn ($v): bool => filled($v)),
            'options' => ['specialisms' => ProviderProfile::SPECIALISMS, 'provinces' => Province::options()],
        ]);
    }

    public function show(Request $request, ProviderProfile $provider): Response
    {
        $user = $this->user($request);
        abort_unless($provider->isListed() || $provider->user_id === $user->id || $user->can('staff'), 404);
        $provider->loadAvg('reviews', 'rating')->loadCount('reviews');

        return Inertia::render('providers/show', [
            'provider' => $this->card($provider) + ['summary' => $provider->summary, 'services' => $provider->services, 'website' => $provider->website,
                'professionalBody' => $provider->professional_body, 'membershipNumber' => $provider->membership_number],
            'reviews' => $provider->reviews()->with('user:id,name')->latest()->limit(20)->get()->map(fn (ProviderReview $r): array => [
                'id' => $r->id, 'rating' => $r->rating, 'body' => $r->body, 'by' => Str::before($r->user->name, ' '), 'on' => $r->created_at?->format('j M Y'),
            ]),
            'ventures' => $this->ventures($user)->map(fn (Venture $v): array => ['id' => $v->id, 'name' => $v->name])->values(),
            'open' => QuoteRequest::where('provider_profile_id', $provider->id)->where('user_id', $user->id)->whereIn('status', ['requested', 'quoted'])->exists(),
            'own' => $provider->user_id === $user->id,
            'specialisms' => ProviderProfile::SPECIALISMS,
        ]);
    }

    /** ★ Two taps: "Request a quote" opens a pre-filled request; "Send" sends it. */
    public function requestQuote(Request $request, ProviderProfile $provider): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($provider->isListed() && $provider->user_id !== $user->id, 403);
        $data = $request->validate([
            'need' => ['required', 'string', 'min:10', 'max:2000'],
            'venture_id' => ['nullable', 'integer', Rule::in($this->ventures($user)->pluck('id')->all())],
        ]);
        if (QuoteRequest::where('provider_profile_id', $provider->id)->where('user_id', $user->id)->whereIn('status', ['requested', 'quoted'])->exists()) {
            return back()->withErrors(['need' => 'You already have an open request with this provider.']);
        }
        QuoteRequest::create(['provider_profile_id' => $provider->id, 'user_id' => $user->id, 'venture_id' => $data['venture_id'] ?? null, 'need' => $data['need']]);
        app(Notifier::class)->send($provider->user, Category::Applications, 'New quote request', mb_substr($data['need'], 0, 140), '/provider', 'Open your leads', urgent: true);

        return back()->with('status', 'quote-requested');
    }

    /** The founder's quote requests. */
    public function quotes(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('providers/quotes', [
            'quotes' => QuoteRequest::with(['provider:id,business_name,slug', 'review'])->where('user_id', $user->id)->latest()->get()->map(fn (QuoteRequest $q): array => $this->quoteRow($q) + [
                'provider' => $q->provider->business_name, 'providerSlug' => $q->provider->slug, 'reviewed' => $q->review !== null,
                'conversation' => Conversations::quote($q, 'founder'),
            ]),
        ]);
    }

    public function respond(Request $request, QuoteRequest $quote): RedirectResponse
    {
        abort_unless($quote->user_id === $this->user($request)->id, 403);
        $data = $request->validate(['decision' => ['required', Rule::in(['accept', 'decline', 'withdraw', 'complete'])]]);
        $decision = (string) $data['decision'];
        $allowed = match ($decision) {
            'accept', 'decline' => $quote->status === 'quoted' && ($quote->valid_until === null || ! $quote->valid_until->endOfDay()->isPast()),
            'withdraw' => in_array($quote->status, ['requested', 'quoted'], true),
            'complete' => $quote->status === 'accepted',
            default => false,
        };
        abort_unless($allowed, 422, 'This quote can no longer be changed that way.');
        $quote->update(match ($decision) {
            'accept' => ['status' => 'accepted', 'accepted_at' => now()],
            'decline' => ['status' => 'declined'],
            'withdraw' => ['status' => 'withdrawn'],
            default => ['status' => 'completed', 'completed_at' => now()],
        });
        if (in_array($decision, ['accept', 'decline'], true)) {
            app(Notifier::class)->send($quote->provider->user, Category::Applications, 'Your quote was '.($decision === 'accept' ? 'accepted' : 'declined'), null, '/provider', 'Open your leads');
        }

        return back();
    }

    /** ★ Only founders whose quote was accepted can review, once. */
    public function review(Request $request, QuoteRequest $quote): RedirectResponse
    {
        abort_unless($quote->user_id === $this->user($request)->id && in_array($quote->status, ['accepted', 'completed'], true), 403);
        abort_if($quote->review()->exists(), 422, 'You have already reviewed this work.');
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'body' => ['nullable', 'string', 'max:2000']]);
        ProviderReview::create(['quote_request_id' => $quote->id, 'provider_profile_id' => $quote->provider_profile_id, 'user_id' => $quote->user_id] + $data);

        return back()->with('status', 'review-saved');
    }

    // ---- Provider side ----

    public function dashboard(Request $request, DocumentStorage $storage): Response
    {
        $user = $this->user($request);
        $profile = ProviderProfile::where('user_id', $user->id)->first();

        return Inertia::render('providers/dashboard', [
            'profile' => $profile === null ? null : [
                'businessName' => $profile->business_name, 'summary' => $profile->summary, 'services' => $profile->services, 'specialisms' => $profile->specialisms,
                'provinces' => $profile->provinces ?? [], 'remote' => $profile->remote, 'priceGuide' => $profile->price_guide, 'perk' => $profile->perk,
                'website' => $profile->website, 'professionalBody' => $profile->professional_body, 'membershipNumber' => $profile->membership_number,
                'proof' => $profile->proof === null ? null : ['name' => $profile->proof->original_name, 'url' => $storage->temporaryLink($profile->proof)],
                'slug' => $profile->slug, 'reviewNote' => $profile->review_note,
            ],
            'status' => match (true) {
                $profile === null => 'new',
                $profile->verified_at === null && $profile->submitted_at === null => 'draft',
                $profile->verified_at === null => 'checking',
                ! $user->hasRole('service_provider') => 'needs_plan',
                default => 'listed',
            },
            'planUrl' => '/billing/checkout/service_provider',
            'planPrice' => Plan::where('key', 'service_provider')->value('price_cents'),
            'leads' => $profile === null ? [] : QuoteRequest::with(['user:id,name', 'venture:id,name', 'provider:id,business_name', 'review'])->where('provider_profile_id', $profile->id)->latest()->get()
                ->map(fn (QuoteRequest $q): array => $this->quoteRow($q) + ['from' => $q->user->name, 'venture' => $q->venture?->name, 'conversation' => Conversations::quote($q, 'provider')]),
            'options' => ['specialisms' => ProviderProfile::SPECIALISMS, 'provinces' => Province::options()],
        ]);
    }

    public function saveProfile(Request $request, DocumentStorage $storage): RedirectResponse
    {
        $user = $this->user($request);
        $profile = ProviderProfile::where('user_id', $user->id)->first();
        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:120'], 'summary' => ['required', 'string', 'min:40', 'max:2000'],
            'services' => ['required', 'array', 'min:1', 'max:10'], 'services.*' => ['string', 'max:80'],
            'specialisms' => ['required', 'array', 'min:1', 'max:5'], 'specialisms.*' => [Rule::in(array_keys(ProviderProfile::SPECIALISMS))],
            'provinces' => ['nullable', 'array'], 'provinces.*' => ['string', 'max:40'], 'remote' => ['boolean'],
            'price_guide' => ['required', 'string', 'max:160'], 'perk' => ['nullable', 'string', 'max:255'], 'website' => ['nullable', 'url', 'max:255'],
            'professional_body' => ['nullable', 'string', 'max:80'], 'membership_number' => ['nullable', 'required_with:professional_body', 'string', 'max:60'],
            'proof' => [$profile?->proof_document_id === null ? 'required' : 'nullable', 'file', 'max:'.DocumentStorage::MAX_KILOBYTES, 'mimes:pdf,png,jpg,jpeg'],
        ], [], ['proof' => 'proof of registration or membership', 'price_guide' => 'price guide']);
        $file = $request->file('proof');
        $values = collect($data)->except('proof')->all();

        $profile ??= new ProviderProfile(['user_id' => $user->id, 'slug' => Str::slug($data['business_name']).'-'.Str::lower(Str::random(4))]);
        // Changing credentials means checking them again.
        $credentialsChanged = $file instanceof UploadedFile || $profile->professional_body !== ($data['professional_body'] ?? null) || $profile->membership_number !== ($data['membership_number'] ?? null);
        $profile->fill($values + ['submitted_at' => now()]);
        if ($credentialsChanged) {
            $profile->fill(['verified_at' => null, 'verified_by' => null]);
        }
        $profile->save();
        if ($file instanceof UploadedFile) {
            $profile->update(['proof_document_id' => $storage->store($file, $profile, $user)->id]);
        }

        return back()->with('status', 'provider-saved');
    }

    public function quote(Request $request, QuoteRequest $quote): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($quote->provider->user_id === $user->id && in_array($quote->status, ['requested', 'quoted'], true), 403);
        $data = $request->validate(['amount' => ['required', 'integer', 'min:1', 'max:100000000'], 'quote_note' => ['required', 'string', 'min:10', 'max:2000'],
            // S57 the form says "optional": a quote without an end date is valid until the provider changes it.
            'valid_until' => ['nullable', 'date', 'after_or_equal:today']]);
        $quote->update($data + ['status' => 'quoted', 'quoted_at' => now()]);
        app(Notifier::class)->send($quote->user, Category::Applications, $quote->provider->business_name.' sent a quote: R'.number_format($data['amount'], 0, '.', ' '),
            $data['quote_note'], '/quotes', 'See the quote', urgent: true);

        return back()->with('status', 'Quote sent to '.$quote->user->name.'. They can accept it under My quotes.');
    }

    // ---- Staff ----

    public function admin(DocumentStorage $storage): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/providers', [
            'pending' => ProviderProfile::with(['user:id,name,email', 'proof'])->whereNull('verified_at')->whereNotNull('submitted_at')->oldest('submitted_at')->get()
                ->map(fn (ProviderProfile $p): array => $this->card($p) + [
                    'owner' => $p->user->name, 'email' => $p->user->email, 'professionalBody' => $p->professional_body, 'membershipNumber' => $p->membership_number,
                    'proof' => $p->proof === null ? null : $storage->temporaryLink($p->proof), 'note' => $p->review_note,
                ]),
            'listed' => ProviderProfile::whereNotNull('verified_at')->count(),
        ]);
    }

    public function verify(Request $request, ProviderProfile $provider): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate(['decision' => ['required', Rule::in(['verify', 'reject'])], 'note' => ['required_if:decision,reject', 'nullable', 'string', 'max:255']]);
        $verified = $data['decision'] === 'verify';
        $provider->update($verified
            ? ['verified_at' => now(), 'verified_by' => $this->user($request)->id, 'review_note' => null]
            : ['submitted_at' => null, 'review_note' => $data['note']]);
        app(RecordAuditEvent::class)->handle('provider.'.($verified ? 'verified' : 'rejected'), $provider);
        app(Notifier::class)->send($provider->user, Category::Account, $verified ? 'Your provider credentials are checked' : 'Please update your provider details',
            $verified ? ($provider->user->hasRole('service_provider') ? 'You are listed.' : 'Choose the provider plan to be listed.') : $data['note'], '/provider', 'Open');

        return back();
    }

    /** @return array<string, mixed> */
    private function card(ProviderProfile $p): array
    {
        return [
            'slug' => $p->slug, 'businessName' => $p->business_name, 'summary' => Str::limit($p->summary, 180), 'specialisms' => $p->specialisms,
            'provinces' => $p->provinces ?? [], 'remote' => $p->remote, 'priceGuide' => $p->price_guide, 'perk' => $p->perk, 'verified' => $p->verified_at !== null,
            'rating' => $p->reviews_avg_rating !== null ? round((float) $p->reviews_avg_rating, 1) : null, 'reviews' => (int) ($p->reviews_count ?? 0),
        ];
    }

    /** @return array<string, mixed> */
    private function quoteRow(QuoteRequest $q): array
    {
        return [
            'id' => $q->id, 'need' => $q->need, 'status' => $q->status, 'statusLabel' => QuoteRequest::STATUSES[$q->status], 'amount' => $q->amount, 'note' => $q->quote_note,
            'validUntil' => $q->valid_until?->format('j M Y'), 'requestedOn' => $q->created_at?->format('j M Y'),
        ];
    }

    /** @return Collection<int, Venture> */
    private function ventures(User $user): Collection
    {
        return Venture::where('created_by', $user->id)->orWhereHas('team.members', fn ($m) => $m->where('users.id', $user->id))->orderBy('name')->get()->toBase();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
