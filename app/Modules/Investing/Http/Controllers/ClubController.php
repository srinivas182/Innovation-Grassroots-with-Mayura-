<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Models\ClubPledge;
use App\Modules\Investing\Models\ClubProposal;
use App\Modules\Investing\Models\ClubVote;
use App\Modules\Investing\Models\InvestmentClub;
use App\Modules\Investing\Models\Syndicate;
use App\Modules\Investing\Support\ClubVoting;
use App\Modules\Investing\Support\InvestorAccess;
use App\Modules\Investing\Support\PitchFeed;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** S9-C1 Investment clubs (IN-16) and syndicate set-up (IN-15, off until Phase 2). */
class ClubController extends Controller
{
    public const POOLED_MONEY = 'Clubs record pledges and votes only. No money is pooled, collected or held: each member invests in their own name. '
        .'Pooled investing stays off until legal review and a licensed escrow partner (Phase 2).';

    public function index(Request $request): Response
    {
        $user = $this->investor($request);

        return Inertia::render('investing/clubs', [
            'clubs' => InvestmentClub::whereHas('members', fn ($q) => $q->whereKey($user->id))->withCount('members')->orderBy('name')->get()
                ->map(fn (InvestmentClub $c): array => ['slug' => $c->slug, 'name' => $c->name, 'members' => (int) $c->getAttribute('members_count'),
                    'open' => $c->proposals()->where('status', 'open')->count()])->values(),
            'pooledMoney' => self::POOLED_MONEY,
            'syndicates' => (bool) config('ventures.syndicates_enabled'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->investor($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:2000']]);
        $club = InvestmentClub::create($data + ['slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(4)), 'invite_code' => Str::upper(Str::random(8)), 'created_by' => $user->id]);
        $club->members()->attach($user->id, ['role' => 'chair', 'joined_at' => now()]);
        app(RecordAuditEvent::class)->handle('club.created', $club);

        return to_route('investing.clubs.show', $club);
    }

    public function join(Request $request): RedirectResponse
    {
        $user = $this->investor($request);
        $code = Str::upper(trim((string) $request->validate(['code' => ['required', 'string', 'max:12']])['code']));
        $club = InvestmentClub::where('invite_code', $code)->first();
        if ($club === null) {
            throw ValidationException::withMessages(['code' => 'We do not know that code.']);
        }
        $existing = $club->belongsToMany(User::class, 'investment_club_members')->whereKey($user->id)->exists();
        $existing
            ? $club->belongsToMany(User::class, 'investment_club_members')->updateExistingPivot($user->id, ['left_at' => null, 'joined_at' => now()])
            : $club->members()->attach($user->id, ['role' => 'member', 'joined_at' => now()]);

        return to_route('investing.clubs.show', $club);
    }

    public function show(Request $request, InvestmentClub $club): Response
    {
        $user = $this->member($request, $club);
        $pledges = ClubPledge::with('user:id,name')->where('investment_club_id', $club->id)->whereIn('user_id', $club->members()->select('users.id'))->get();

        return Inertia::render('investing/club', [
            'club' => ['slug' => $club->slug, 'name' => $club->name, 'description' => $club->description, 'inviteCode' => $club->isChair($user) ? $club->invite_code : null],
            'isChair' => $club->isChair($user),
            'members' => $club->members()->orderBy('name')->get()->map(fn (User $m): array => [
                'id' => $m->id, 'name' => $m->name, 'role' => (string) $m->getRelationValue('pivot')?->getAttribute('role'),
                'pledge' => $pledges->firstWhere('user_id', $m->id)?->amount,
            ])->values(),
            'pledged' => (int) $pledges->sum('amount'),
            'myPledge' => $pledges->firstWhere('user_id', $user->id)?->only(['amount', 'note']),
            'proposals' => $club->proposals()->with(['venture:id,name,slug', 'proposer:id,name'])->latest('id')->get()->map(function (ClubProposal $p) use ($user): array {
                return [
                    'id' => $p->id, 'venture' => $p->venture->name, 'slug' => $p->venture->slug, 'amount' => $p->amount, 'rationale' => $p->rationale,
                    'by' => $p->proposer->name ?? null, 'status' => $p->status, 'closes' => $p->closes_at->toDayDateTimeString(), 'note' => $p->outcome_note,
                    'tally' => ClubVoting::tally($p), 'myVote' => ClubVote::where('investment_club_proposal_id', $p->id)->where('user_id', $user->id)->value('vote'),
                ];
            })->values(),
            'ventures' => PitchFeed::listed()->orderBy('name')->get(['ventures.id', 'ventures.name'])->map(fn (Venture $v): array => ['id' => $v->id, 'name' => $v->name])->values(),
            'pooledMoney' => self::POOLED_MONEY,
        ]);
    }

    public function pledge(Request $request, InvestmentClub $club): RedirectResponse
    {
        $user = $this->member($request, $club);
        $data = $request->validate(['amount' => ['required', 'integer', 'min:0', 'max:100000000'], 'note' => ['nullable', 'string', 'max:300']]);
        ClubPledge::updateOrCreate(['investment_club_id' => $club->id, 'user_id' => $user->id], $data);

        return back()->with('status', 'pledge-saved');
    }

    public function propose(Request $request, InvestmentClub $club, Notifier $notifier): RedirectResponse
    {
        $user = $this->member($request, $club);
        $data = $request->validate([
            'venture_id' => ['required', 'integer', Rule::in(PitchFeed::listed()->pluck('ventures.id')->all())],
            'amount' => ['required', 'integer', 'min:1000', 'max:1000000000'], 'rationale' => ['required', 'string', 'min:30', 'max:3000'],
            'days' => ['required', 'integer', 'between:3,14'],
        ]);
        $proposal = ClubProposal::create(['investment_club_id' => $club->id, 'venture_id' => $data['venture_id'], 'proposed_by' => $user->id, 'amount' => $data['amount'],
            'rationale' => $data['rationale'], 'status' => 'open', 'closes_at' => now()->addDays((int) $data['days'])]);
        foreach ($club->members as $member) {
            if ($member->id !== $user->id) {
                $notifier->send($member, Category::Funding, $club->name.': vote on '.$proposal->venture->name, 'Voting closes '.$proposal->closes_at->toDayDateTimeString().'.',
                    '/investor/clubs/'.$club->slug, 'Vote');
            }
        }

        return back()->with('status', 'proposal-made');
    }

    public function vote(Request $request, ClubProposal $proposal): RedirectResponse
    {
        $user = $this->member($request, $proposal->club);
        abort_unless($proposal->status === 'open' && $proposal->closes_at->isFuture(), 409);
        $data = $request->validate(['vote' => ['required', Rule::in(array_keys(ClubProposal::VOTES))]]);
        ClubVote::updateOrCreate(['investment_club_proposal_id' => $proposal->id, 'user_id' => $user->id], ['vote' => $data['vote']]);
        ClubVoting::closeIfDue($proposal);

        return back()->with('status', 'voted');
    }

    public function leave(Request $request, InvestmentClub $club): RedirectResponse
    {
        $user = $this->member($request, $club);
        $club->members()->updateExistingPivot($user->id, ['left_at' => now()]);

        return to_route('investing.clubs.index');
    }

    /** IN-15 Syndicate set-up: built, but switched off until Phase 2. */
    public function syndicate(Request $request): Response
    {
        abort_unless((bool) config('ventures.syndicates_enabled'), 404);
        $this->investor($request);

        return Inertia::render('investing/syndicate', [
            'ventures' => PitchFeed::listed()->orderBy('name')->get(['ventures.id', 'ventures.name'])->map(fn (Venture $v): array => ['id' => $v->id, 'name' => $v->name])->values(),
            'pooledMoney' => self::POOLED_MONEY,
        ]);
    }

    public function storeSyndicate(Request $request): RedirectResponse
    {
        abort_unless((bool) config('ventures.syndicates_enabled'), 404);
        $user = $this->investor($request);
        $data = $request->validate([
            'venture_id' => ['required', 'integer', Rule::in(PitchFeed::listed()->pluck('ventures.id')->all())],
            'target' => ['required', 'integer', 'min:10000'], 'minimum_ticket' => ['required', 'integer', 'min:1000', 'lte:target'],
            'carry_percent' => ['required', 'numeric', 'between:0,30'], 'terms' => ['nullable', 'string', 'max:5000'],
        ]);
        Syndicate::create($data + ['lead_id' => $user->id, 'status' => 'draft']);

        return to_route('investing.clubs.index')->with('status', 'syndicate-drafted');
    }

    private function investor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(InvestorAccess::isVerified($user), 403);

        return $user;
    }

    private function member(Request $request, InvestmentClub $club): User
    {
        $user = $this->investor($request);
        abort_unless($club->isMember($user), 404);

        return $user;
    }
}
