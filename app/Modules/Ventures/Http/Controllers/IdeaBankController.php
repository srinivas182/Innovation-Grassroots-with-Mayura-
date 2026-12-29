<?php

namespace App\Modules\Ventures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Home\IdeaBuyerHome;
use App\Modules\Identity\Support\Industries;
use App\Modules\Mentorship\Support\VentureBuilder;
use App\Modules\Platform\Billing\Models\Plan;
use App\Modules\Platform\Legal\LegalSigning;
use App\Modules\Ventures\IdeaBank\IdeaBank;
use App\Modules\Ventures\IdeaBank\IdeaMarket;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaBuyerProfile;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\IdeaUnlock;
use App\Support\Labels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** S8-C2 Buyers: profile and interests, browse, unlock with an NDA, and my deals (IB-01 to IB-10). */
class IdeaBankController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $filters = $request->validate([
            'sector' => ['nullable', Rule::in(Industries::slugs())], 'deal' => ['nullable', Rule::in(array_keys(Idea::DEALS))],
            'kind' => ['nullable', Rule::in(['idea', 'prototype'])], 'q' => ['nullable', 'string', 'max:80'],
        ]);
        $browse = IdeaBank::canBrowse($user);
        $profile = IdeaBuyerProfile::where('user_id', $user->id)->first();
        $unlocked = IdeaUnlock::where('buyer_id', $user->id)->pluck('signed_at', 'idea_id');
        $state = fn (Idea $i): ?string => $unlocked->has($i->id) ? ($unlocked[$i->id] !== null ? 'unlocked' : 'nda') : null;

        // S55 Ideas and prototypes for sale, open to every adult in the ecosystem. Ideas looking for a team stay in the team finder.
        $all = ! $browse ? collect() : IdeaMarket::shelf($filters['sector'] ?? null, $filters['kind'] ?? null, $filters['q'] ?? null, 100)
            ->reject(fn (Idea $i): bool => $i->owner_id === $user->id)
            ->when($filters['deal'] ?? null, fn ($c, $d) => $c->filter(fn (Idea $i): bool => in_array($i->deal, in_array($d, ['sale', 'licence'], true) ? [$d, 'either'] : [$d], true)))
            ->values();
        $forYou = $profile === null || ! $browse ? collect() : IdeaMarket::shelf(null, null, null, 200)->reject(fn (Idea $i): bool => $i->owner_id === $user->id)
            ->map(fn (Idea $i): array => ['idea' => $i, 'fit' => IdeaMarket::fit($profile, $i)])->filter(fn (array $x): bool => $x['fit']['score'] > 0)
            ->sortByDesc(fn (array $x): int => $x['fit']['score'])->take(6)->values();

        return Inertia::render('idea-bank/index', [
            'browse' => $browse,
            'buyer' => IdeaBank::isBuyer($user),
            'plan' => ($p = Plan::where('key', 'idea_buyer')->where('active', true)->first()) === null ? null : ['key' => $p->key, 'price' => intdiv($p->price_cents, 100)],
            // QA E2E-50 Under-18s see the Idea Bank's open challenges, not a paid NDA membership.
            'minor' => ! $browse,
            'unlocksLeft' => $browse ? IdeaBank::unlocksLeft($user) : 0,
            'unlockPrice' => IdeaMarket::quote($user, 'unlock'),
            'feesOn' => IdeaMarket::feesOn(),
            'forYou' => $forYou->map(fn (array $x): array => $this->card($x['idea'], $profile, $state($x['idea'])))->all(),
            'featured' => $all->filter(fn (Idea $i): bool => $i->isFeatured())->take(6)->map(fn (Idea $i): array => $this->card($i, $profile, $state($i)))->values()->all(),
            'ideas' => $all->map(fn (Idea $i): array => $this->card($i, $profile, $state($i)))->all(),
            'categories' => $this->categories(),
            'filters' => ['sector' => $filters['sector'] ?? '', 'deal' => $filters['deal'] ?? '', 'kind' => $filters['kind'] ?? '', 'q' => $filters['q'] ?? ''],
            'deals' => Idea::DEALS,
            'hasProfile' => $profile !== null && ($profile->interests ?? []) !== [],
            // S19.4 challenges first: organisations' real problems are what buyers most want solved.
            'challenges' => IdeaBank::openChallenges(),
        ]);
    }

    public function show(Request $request, Idea $idea): Response
    {
        $user = $this->user($request);
        abort_unless($idea->owner_id === $user->id || (IdeaBank::canBrowse($user) && in_array($idea->status, ['listed', 'sold'], true)), 404);
        $unlock = IdeaBank::unlock($user, $idea);
        $full = IdeaBank::canSeeFull($user, $idea);
        if ($idea->owner_id !== $user->id) {
            Idea::whereKey($idea->id)->increment('views');
        }

        return Inertia::render('idea-bank/show', [
            'idea' => [
                'slug' => $idea->slug, 'title' => $idea->title, 'teaser' => $idea->teaser, 'problem' => $idea->problem, 'sector' => Labels::of($idea->sector),
                'deal' => $idea->deal, 'dealLabel' => Idea::DEALS[$idea->deal] ?? $idea->deal, 'askingPrice' => $idea->asking_price, 'status' => $idea->status,
                'registeredOn' => $idea->registered_at?->format('j M Y'), 'fingerprint' => $idea->fingerprint,
                // ★ The full idea is only sent to the browser once the NDA is signed.
                'body' => $full ? $idea->body : null,
                // S19.4 self-declared readiness, with the guidance price for that level.
                'readiness' => Idea::READINESS[$idea->readiness] ?? $idea->readiness, 'interviews' => $idea->interviews, 'guidance' => IdeaBank::guidance($idea->readiness),
            ] + $this->badges($idea),
            'protection' => IdeaBank::PROTECTION_NOTICE,
            'isOwner' => $idea->owner_id === $user->id,
            'unlock' => $unlock === null ? null : ['signed' => $unlock->signed_at !== null, 'document' => $unlock->legal_document_id],
            'unlocksLeft' => IdeaBank::unlocksLeft($user),
            'unlockPrice' => IdeaMarket::quote($user, 'unlock'),
            'offers' => IdeaOffer::where('idea_id', $idea->id)->where('buyer_id', $user->id)->latest('id')->get(['id', 'amount', 'status'])
                ->map(fn (IdeaOffer $o): array => ['id' => $o->id, 'amount' => $o->amount, 'status' => IdeaOffer::STATUSES[$o->status] ?? $o->status])->values(),
            'commissionPercent' => IdeaBank::commissionPercent(),
            // S56 buyer guards: verified first, a mentor declares the relationship, and the organisation the buyer acts for.
            'verified' => IdeaBank::isVerifiedBuyer($user),
            'mentorsSeller' => $idea->owner_id !== $user->id && IdeaBank::mentorsSeller($user, $idea),
            'organisation' => (string) IdeaBuyerProfile::where('user_id', $user->id)->value('organisation'),
        ]);
    }

    public function unlock(Request $request, Idea $idea, LegalSigning $signing): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless(IdeaBank::canBrowse($user) && $idea->status === 'listed' && $idea->owner_id !== $user->id, 403);
        $unlock = IdeaBank::unlock($user, $idea);
        if ($unlock === null && ! IdeaBank::isVerifiedBuyer($user)) {
            throw ValidationException::withMessages(['unlock' => IdeaBank::VERIFY_FIRST]);
        }
        if ($unlock === null) {
            $unlock = IdeaBank::takeUnlock($user, $idea);
            if ($unlock === null) {
                $price = IdeaMarket::quote($user, 'unlock');
                throw ValidationException::withMessages(['unlock' => IdeaBank::isBuyer($user)
                    ? 'You have used this month\'s '.IdeaBank::UNLOCKS_PER_MONTH.' unlocks. More are available on the 1st, or buy an extra unlock for R'.number_format($price['cents'] / 100, 2).'.'
                    : 'Buy an unlock for R'.number_format($price['cents'] / 100, 2).', or take the idea-buyer membership for five unlocks a month.']);
            }
            $document = $signing->make('idea_nda', IdeaBank::legalValues($idea, $user), [['user_id' => $user->id, 'role' => 'buyer']], $unlock);
            $unlock->update(['legal_document_id' => $document->id]);
        }

        return redirect('/documents/legal/'.$unlock->legal_document_id);
    }

    /** S55 Buy extra unlocks: an invoice, paid with the usual payment options. */
    public function buyUnlocks(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless(IdeaBank::canBrowse($user), 403);
        $data = $request->validate(['quantity' => ['required', 'integer', 'between:1,10']]);
        $fee = IdeaMarket::charge($user, 'unlock', null, (int) $data['quantity']);

        return $fee->invoice_id !== null
            ? redirect('/billing/invoices/'.$fee->invoice->reference)->with('status', 'Invoice ready. Your unlocks are added as soon as it is paid.')
            : back()->with('status', 'Unlocks added: '.$fee->covered_reason.'.');
    }

    public function profile(Request $request): Response
    {
        $user = $this->user($request);
        $profile = IdeaBuyerProfile::where('user_id', $user->id)->first();

        return Inertia::render('idea-bank/profile', [
            'profile' => ['organisation' => $profile->organisation ?? '', 'interests' => $profile->interests ?? [], 'about' => $profile->about ?? '',
                'kinds' => $profile->kinds ?? [], 'deals' => $profile->deals ?? [], 'budget_max' => $profile->budget_max],
            'dealOptions' => array_diff_key(Idea::DEALS, ['either' => 1, 'team' => 1]),
            'sectors' => Industries::slugs(),
            'membership' => IdeaBuyerHome::membership($user),
            'unlocksLeft' => IdeaBank::unlocksLeft($user),
        ]);
    }

    public function saveProfile(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'organisation' => ['nullable', 'string', 'max:160'], 'about' => ['nullable', 'string', 'max:2000'],
            'interests' => ['required', 'array', 'min:1'], 'interests.*' => [Rule::in(Industries::slugs())],
            'kinds' => ['nullable', 'array'], 'kinds.*' => [Rule::in(['idea', 'prototype'])],
            'deals' => ['nullable', 'array'], 'deals.*' => [Rule::in(['sale', 'licence', 'royalty'])],
            'budget_max' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ]);
        IdeaBuyerProfile::updateOrCreate(['user_id' => $user->id], $data);

        return to_route('ventures.idea-bank.index')->with('status', 'Saved. Ideas that fit you now show first, under For you.');
    }

    /** Everything the person is negotiating, as buyer or innovator. */
    public function deals(Request $request): Response
    {
        $user = $this->user($request);
        $offers = IdeaOffer::with(['idea:id,slug,title,owner_id', 'buyer:id,name'])
            ->where(fn ($q) => $q->where('buyer_id', $user->id)->orWhereIn('idea_id', Idea::where('owner_id', $user->id)->select('id')))
            ->latest('updated_at')->get();

        return Inertia::render('idea-bank/deals', [
            'deals' => $offers->map(fn (IdeaOffer $o): array => [
                'id' => $o->id, 'idea' => $o->idea->title, // QA E2E-38 Named for the deal: licensing is not buying.
                'role' => $o->buyer_id === $user->id ? (in_array($o->deal, ['licence', 'royalty'], true) ? 'Licensing' : 'Buying') : (in_array($o->deal, ['licence', 'royalty'], true) ? 'Licensing out' : 'Selling'),
                'other' => $o->buyer_id === $user->id ? null : $o->buyer->name, 'amount' => $o->amount, 'commission' => IdeaBank::commission($o->amount),
                'status' => IdeaOffer::STATUSES[$o->status] ?? $o->status, 'yourTurn' => $o->waiting_on === $user->id,
            ])->values(),
        ]);
    }

    /** @return array<string, mixed> */
    private function card(Idea $i, ?IdeaBuyerProfile $profile, ?string $unlock): array
    {
        $fit = IdeaMarket::fit($profile, $i);

        return [
            'slug' => $i->slug, 'title' => $i->title, 'teaser' => $i->teaser, 'sector' => Labels::of($i->sector), 'sectorSlug' => $i->sector, 'deal' => Idea::DEALS[$i->deal] ?? $i->deal,
            'askingPrice' => $i->asking_price, 'registeredOn' => $i->registered_at?->format('j M Y'), 'match' => $fit['score'] > 0, 'reasons' => $fit['reasons'], 'unlock' => $unlock,
            'readiness' => Idea::READINESS[$i->readiness] ?? $i->readiness,
        ] + $this->badges($i);
    }

    /** @return array{kind: string, featured: bool, prototypeChecked: bool, certified: bool, views: int} */
    private function badges(Idea $i): array
    {
        return ['kind' => $i->isPrototype() ? 'prototype' : 'idea', 'featured' => $i->isFeatured(), 'prototypeChecked' => $i->isPrototype() && $i->proof_verified_at !== null,
            'certified' => VentureBuilder::holders()->where('user_id', $i->owner_id)->exists(), 'views' => $i->views];
    }

    /** @return list<array{slug: string, label: string, count: int}> */
    private function categories(): array
    {
        $counts = Idea::where('status', 'listed')->where('deal', '!=', 'team')->selectRaw('sector, count(*) as n')->groupBy('sector')->pluck('n', 'sector');

        return collect(Industries::slugs())->map(fn (string $s): array => ['slug' => $s, 'label' => Labels::of($s), 'count' => (int) ($counts[$s] ?? 0)])
            ->sortByDesc('count')->values()->all();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
