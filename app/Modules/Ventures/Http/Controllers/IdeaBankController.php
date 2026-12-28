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
        $filters = $request->validate(['sector' => ['nullable', Rule::in(Industries::slugs())], 'deal' => ['nullable', Rule::in(array_keys(Idea::DEALS))]]);
        $buyer = IdeaBank::isBuyer($user);
        $interests = IdeaBuyerProfile::where('user_id', $user->id)->value('interests');
        $interests = is_array($interests) ? $interests : [];
        $unlocked = IdeaUnlock::where('buyer_id', $user->id)->pluck('signed_at', 'idea_id');

        // QA GE-007 Every buyer deal type can be filtered; "Sale or licence" ideas show under both Sale and Licence.
        // Ideas looking for a team are not for sale, so they stay in the team finder, not here.
        // S54 Idea buyers only see the ideas of innovators holding the Venture Builder certificate.
        $ideas = ! $buyer ? collect() : VentureBuilder::ideas(Idea::where('status', 'listed')->where('owner_id', '!=', $user->id)->where('deal', '!=', 'team'))
            ->when($filters['sector'] ?? null, fn ($q, $s) => $q->where('sector', $s))
            ->when($filters['deal'] ?? null, fn ($q, $d) => $q->whereIn('deal', in_array($d, ['sale', 'licence'], true) ? [$d, 'either'] : [$d]))
            ->latest('registered_at')->limit(100)->get()
            ->sortByDesc(fn (Idea $i): int => in_array($i->sector, $interests, true) ? 1 : 0)->values();

        return Inertia::render('idea-bank/index', [
            'buyer' => $buyer,
            'plan' => ($p = Plan::where('key', 'idea_buyer')->where('active', true)->first()) === null ? null : ['key' => $p->key, 'price' => intdiv($p->price_cents, 100)],
            // QA E2E-50 Under-18s see the Idea Bank's open challenges, not a paid NDA membership.
            'minor' => $user->date_of_birth !== null && $user->date_of_birth->age < 18,
            'unlocksLeft' => $buyer ? IdeaBank::unlocksLeft($user) : 0,
            'ideas' => $ideas->map(fn (Idea $i): array => $this->card($i, $interests, $unlocked->has($i->id) ? ($unlocked[$i->id] !== null ? 'unlocked' : 'nda') : null))->all(),
            'filters' => ['sector' => $filters['sector'] ?? '', 'deal' => $filters['deal'] ?? ''],
            'sectors' => Industries::slugs(),
            'deals' => Idea::DEALS,
            'hasProfile' => $interests !== [],
            // S19.4 challenges first: organisations' real problems are what buyers most want solved.
            'challenges' => IdeaBank::openChallenges(),
        ]);
    }

    public function show(Request $request, Idea $idea): Response
    {
        $user = $this->user($request);
        abort_unless($idea->owner_id === $user->id || (IdeaBank::isBuyer($user) && in_array($idea->status, ['listed', 'sold'], true) && VentureBuilder::ideaCertified($idea)), 404);
        $unlock = IdeaBank::unlock($user, $idea);
        $full = IdeaBank::canSeeFull($user, $idea);

        return Inertia::render('idea-bank/show', [
            'idea' => [
                'slug' => $idea->slug, 'title' => $idea->title, 'teaser' => $idea->teaser, 'sector' => Labels::of($idea->sector),
                'deal' => $idea->deal, 'dealLabel' => Idea::DEALS[$idea->deal] ?? $idea->deal, 'askingPrice' => $idea->asking_price, 'status' => $idea->status,
                'registeredOn' => $idea->registered_at?->format('j M Y'), 'fingerprint' => $idea->fingerprint,
                // ★ The full idea is only sent to the browser once the NDA is signed.
                'body' => $full ? $idea->body : null,
                // S19.4 self-declared readiness, with the guidance price for that level.
                'readiness' => Idea::READINESS[$idea->readiness] ?? $idea->readiness, 'interviews' => $idea->interviews, 'guidance' => IdeaBank::guidance($idea->readiness),
            ],
            'protection' => IdeaBank::PROTECTION_NOTICE,
            'isOwner' => $idea->owner_id === $user->id,
            'unlock' => $unlock === null ? null : ['signed' => $unlock->signed_at !== null, 'document' => $unlock->legal_document_id],
            'unlocksLeft' => IdeaBank::unlocksLeft($user),
            'offers' => IdeaOffer::where('idea_id', $idea->id)->where('buyer_id', $user->id)->latest('id')->get(['id', 'amount', 'status'])
                ->map(fn (IdeaOffer $o): array => ['id' => $o->id, 'amount' => $o->amount, 'status' => IdeaOffer::STATUSES[$o->status] ?? $o->status])->values(),
            'commissionPercent' => IdeaBank::commissionPercent(),
        ]);
    }

    public function unlock(Request $request, Idea $idea, LegalSigning $signing): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless(IdeaBank::isBuyer($user) && $idea->status === 'listed' && $idea->owner_id !== $user->id && VentureBuilder::ideaCertified($idea), 403);
        $unlock = IdeaBank::unlock($user, $idea);
        if ($unlock === null) {
            if (IdeaBank::unlocksLeft($user) < 1) {
                throw ValidationException::withMessages(['unlock' => 'You have used this month\'s '.IdeaBank::UNLOCKS_PER_MONTH.' unlocks. More are available on the 1st.']);
            }
            $unlock = IdeaUnlock::create(['idea_id' => $idea->id, 'buyer_id' => $user->id]);
            $document = $signing->make('idea_nda', IdeaBank::legalValues($idea, $user), [['user_id' => $user->id, 'role' => 'buyer']], $unlock);
            $unlock->update(['legal_document_id' => $document->id]);
        }

        return redirect('/documents/legal/'.$unlock->legal_document_id);
    }

    public function profile(Request $request): Response
    {
        $user = $this->user($request);
        $profile = IdeaBuyerProfile::where('user_id', $user->id)->first();

        return Inertia::render('idea-bank/profile', [
            'profile' => ['organisation' => $profile->organisation ?? '', 'interests' => $profile->interests ?? [], 'about' => $profile->about ?? ''],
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
        ]);
        IdeaBuyerProfile::updateOrCreate(['user_id' => $user->id], $data);

        return to_route('ventures.idea-bank.index')->with('status', 'profile-saved');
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

    /**
     * @param  list<string>  $interests
     * @return array<string, mixed>
     */
    private function card(Idea $i, array $interests, ?string $unlock): array
    {
        return [
            'slug' => $i->slug, 'title' => $i->title, 'teaser' => $i->teaser, 'sector' => Labels::of($i->sector), 'deal' => Idea::DEALS[$i->deal] ?? $i->deal,
            'askingPrice' => $i->asking_price, 'registeredOn' => $i->registered_at?->format('j M Y'), 'match' => in_array($i->sector, $interests, true), 'unlock' => $unlock,
            'readiness' => Idea::READINESS[$i->readiness] ?? $i->readiness,
        ];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
