<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Fica\FicaCheck;
use App\Modules\Investing\Models\ClubProposal;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\Syndicate;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Investing\Protection\InvestorProtection;
use App\Modules\Investing\Support\AngelAcademy;
use App\Modules\Investing\Support\DealSettings;
use App\Modules\Investing\Support\PitchFeed;
use App\Modules\Investing\Support\Syndicates;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** S14.1 Syndicates: a qualifying lead raises from backers for one deal; money through escrow, shares with the nominee partner. */
class SyndicateController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->investor($request);

        return Inertia::render('investing/syndicates', [
            'available' => Syndicates::available(),
            'cannotLead' => Syndicates::cannotLead($user),
            'open' => Syndicate::with('venture:id,name,slug', 'lead:id,name')->where('status', 'open')->latest('opened_at')->get()->map(fn (Syndicate $s): array => $this->card($s)),
            'mine' => Syndicate::with('venture:id,name,slug', 'lead:id,name')->where(fn ($q) => $q->where('lead_id', $user->id)->orWhereIn('id', Commitment::where('user_id', $user->id)->whereNotNull('syndicate_id')->select('syndicate_id')))
                ->latest('id')->get()->map(fn (Syndicate $s): array => $this->card($s)),
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        $user = $this->investor($request);
        if (($reason = Syndicates::cannotLead($user)) !== null || ! Syndicates::available()) {
            return to_route('investing.syndicates.index')->withErrors(['lead' => $reason ?? 'Syndicates open once escrow and a nominee partner are active.']);
        }
        $settings = DealSettings::all();

        return Inertia::render('investing/syndicate', [
            'ventures' => PitchFeed::listed()->orderBy('name')->get(['ventures.id', 'ventures.name'])->map(fn (Venture $v): array => ['id' => $v->id, 'name' => $v->name])->values(),
            'maxCarry' => $settings['syndicate_max_carry'], 'minimum' => $settings['syndicate_minimum'],
            'nominee' => Partners::active('nominee')?->name, 'escrow' => Partners::active('escrow')?->name,
            'prefill' => $request->only(['venture_id', 'target', 'name', 'club_proposal_id']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->investor($request);
        abort_unless(Syndicates::available() && Syndicates::cannotLead($user) === null, 403);
        $settings = DealSettings::all();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'venture_id' => ['required', 'integer', Rule::in(PitchFeed::listed()->pluck('ventures.id')->all())],
            'target' => ['required', 'integer', 'min:10000', 'max:1000000000'],
            'minimum_ticket' => ['required', 'integer', 'min:'.$settings['syndicate_minimum'], 'lte:target'],
            'carry_percent' => ['required', 'numeric', 'min:0', 'max:'.$settings['syndicate_max_carry']],
            'closes_at' => ['required', 'date', 'after:today', 'before:'.now()->addDays(120)->toDateString()],
            'terms' => ['nullable', 'string', 'max:5000'],
            // S15.5 The lead invests too, and says what conflicts they have.
            'lead_amount' => ['required', 'integer', 'gte:minimum_ticket', 'lte:target'],
            'conflicts' => ['required', 'string', 'min:4', 'max:2000'],
            // S14.2 Turning a passed club proposal into a syndicate: only its proposer, once, for its venture.
            'club_proposal_id' => ['nullable', 'integer', Rule::exists('investment_club_proposals', 'id')->where('status', 'passed')->where('proposed_by', $user->id),
                Rule::unique('syndicates', 'club_proposal_id')],
        ], ['lead_amount.gte' => 'Put in at least the smallest backing yourself.', 'conflicts.required' => 'Declare any conflicts of interest, or write "None".', 'minimum_ticket.min' => 'The smallest backing must be at least R'.number_format($settings['syndicate_minimum'], 0, '.', ' ').'.', 'carry_percent.max' => 'Carry can be at most '.$settings['syndicate_max_carry'].'%.']);
        if (isset($data['club_proposal_id']) && ClubProposal::whereKey($data['club_proposal_id'])->value('venture_id') !== (int) $data['venture_id']) {
            return back()->withErrors(['venture_id' => 'Choose the venture the club voted for.']);
        }
        $syndicate = Syndicates::open($user, $data);
        if ($syndicate->club_proposal_id !== null) {
            Syndicates::inviteClub($syndicate);
        }

        return to_route('investing.syndicates.show', $syndicate)->with('status', 'syndicate-opened');
    }

    public function show(Request $request, Syndicate $syndicate): Response
    {
        $user = $this->investor($request);
        $syndicate->loadMissing('venture', 'lead', 'nominee');
        $mine = Commitment::where('syndicate_id', $syndicate->id)->where('user_id', $user->id)->latest('id')->first();
        $lead = $syndicate->lead;

        return Inertia::render('investing/syndicate-show', [
            'syndicate' => [
                ...$this->card($syndicate), 'terms' => $syndicate->terms, 'nominee' => $syndicate->nominee?->name, 'nomineeReference' => $syndicate->nominee_reference,
                'escrow' => Partners::active('escrow')?->name, 'cancelReason' => $syndicate->cancel_reason,
                'leadRecord' => [
                    'verifiedInvestments' => Commitment::where('user_id', $lead->id)->where('status', 'closed')->whereNull('syndicate_id')->count(),
                    'syndicatesLed' => Syndicate::where('lead_id', $lead->id)->whereIn('status', ['invested'])->count(),
                    'academy' => AngelAcademy::certificate($lead) !== null,
                    // S15.5 Skin in the game, conflicts and followers.
                    'leadAmount' => $syndicate->lead_amount, 'leadStake' => Syndicates::leadStake($syndicate), 'conflicts' => $syndicate->conflicts,
                    'followers' => DB::table('lead_follows')->where('lead_id', $lead->id)->count(),
                ],
            ],
            'isLead' => $syndicate->lead_id === $user->id,
            'leadId' => $lead->id,
            'following' => DB::table('lead_follows')->where(['lead_id' => $lead->id, 'user_id' => $user->id])->exists(),
            'exit' => $this->exitFor($syndicate, $user),
            'ficaCurrent' => FicaCheck::current($user),
            // S15.4 The investor check and the 5% warning limit.
            'checkNeeded' => ! InvestorProtection::ready($user), 'warnAbove' => InvestorProtection::limit($user),
            // S14.2 Club members arrive with their pledge as the suggested amount.
            'suggested' => max($syndicate->minimum_ticket, (int) $request->query('amount', '0')),
            'mine' => $mine === null ? null : ['id' => $mine->id, 'amount' => $mine->amount, 'status' => Commitment::STATUSES[$mine->status], 'active' => $mine->isActive(), 'document' => $mine->legal_document_id],
            // Updates are for the lead and backers only.
            'updates' => $syndicate->lead_id === $user->id || $mine !== null ? $syndicate->updates()->limit(20)->get()
                ->map(fn ($u): array => ['title' => $u->title, 'body' => $u->body, 'at' => $u->created_at->toFormattedDateString()])->values() : [],
            'backers' => $syndicate->lead_id === $user->id ? $syndicate->backings()->with('user:id,name')->whereIn('status', [...Syndicates::ACTIVE_BACKING, 'closed'])->get()
                ->map(fn (Commitment $c): array => ['name' => $c->user->name, 'amount' => $c->amount, 'status' => Commitment::STATUSES[$c->status]])->values() : [],
        ]);
    }

    /**
     * S15.5 The exit as this person sees it: the lead sees the totals, a backer their own line.
     *
     * @return array{value: int, percent: float, gross: int, capital: int, carry: int, net: int, mine: array{capital: int, gross: int, carry: int, net: int}|null}|null
     */
    private function exitFor(Syndicate $syndicate, User $user): ?array
    {
        $p = Syndicates::exitProceeds($syndicate);
        if ($p === null) {
            return null;
        }
        $mine = collect($p['backers'])->firstWhere('user_id', $user->id);

        return [...array_diff_key($p, ['backers' => true]), 'mine' => $mine === null ? null : array_diff_key($mine, ['user_id' => true])];
    }

    /** S15.5 Follow a lead to hear about their next syndicate. */
    public function follow(Request $request, User $lead): RedirectResponse
    {
        $user = $this->investor($request);
        abort_if($lead->id === $user->id || ! Syndicate::where('lead_id', $lead->id)->exists(), 404);
        $exists = DB::table('lead_follows')->where(['user_id' => $user->id, 'lead_id' => $lead->id]);
        $exists->exists() ? $exists->delete() : DB::table('lead_follows')->insert(['user_id' => $user->id, 'lead_id' => $lead->id, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('status', 'follow-updated');
    }

    public function back(Request $request, Syndicate $syndicate): RedirectResponse
    {
        $user = $this->investor($request);
        $data = $request->validate(['amount' => ['required', 'integer', 'min:1', 'max:1000000000'], 'risks' => ['accepted'], 'large_ack' => ['boolean']], ['risks.accepted' => 'Confirm that you understand the risks.']);
        if (($reason = Syndicates::cannotBack($syndicate, $user, (int) $data['amount'])) !== null) {
            return back()->withErrors(['amount' => $reason]);
        }
        // S15.4 Warned, not blocked, above 5% of net worth.
        if (($warning = InvestorProtection::warning($user, (int) $data['amount'])) !== null && ! $request->boolean('large_ack')) {
            return back()->withErrors(['large_ack' => $warning]);
        }
        $document = Syndicates::back($syndicate, $user, (int) $data['amount']);

        return to_route('platform.legal.show', $document);
    }

    public function postUpdate(Request $request, Syndicate $syndicate): RedirectResponse
    {
        $lead = $this->investor($request);
        abort_unless($syndicate->lead_id === $lead->id, 403);
        $data = $request->validate(['title' => ['required', 'string', 'max:160'], 'body' => ['required', 'string', 'min:20', 'max:5000']]);
        Syndicates::postUpdate($syndicate, $lead, $data['title'], $data['body']);

        return back()->with('status', 'syndicate-update-posted');
    }

    public function close(Request $request, Syndicate $syndicate): RedirectResponse
    {
        abort_unless($syndicate->lead_id === $this->investor($request)->id, 403);
        try {
            Syndicates::close($syndicate);
        } catch (HttpException $e) {
            return back()->withErrors(['syndicate' => $e->getMessage()]);
        }

        return back()->with('status', 'syndicate-closed');
    }

    public function cancel(Request $request, Syndicate $syndicate): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($syndicate->lead_id === $user->id || $user->can('admin'), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        Syndicates::cancel($syndicate, $data['reason']);

        return back()->with('status', 'syndicate-cancelled');
    }

    public function admin(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/syndicates', [
            'syndicates' => Syndicate::with('venture:id,name,slug', 'lead:id,name', 'nominee:id,name')->latest('id')->limit(200)->get()->map(fn (Syndicate $s): array => [
                ...$this->card($s), 'nominee' => $s->nominee?->name, 'nomineeReference' => $s->nominee_reference,
            ]),
        ]);
    }

    public function nominee(Request $request, Syndicate $syndicate): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate(['nominee_reference' => ['required', 'string', 'max:120']]);
        $before = ['nominee_reference' => $syndicate->nominee_reference];
        $syndicate->update($data);
        app(RecordAuditEvent::class)->handle('syndicate.nominee_reference', $syndicate, $before, $data);

        return back()->with('status', 'syndicate-updated');
    }

    /** @return array<string, mixed> */
    private function card(Syndicate $s): array
    {
        return [
            'id' => $s->id, 'slug' => $s->slug, 'name' => $s->name, 'venture' => $s->venture->name, 'ventureSlug' => $s->venture->slug, 'lead' => $s->lead->name,
            'target' => $s->target, 'minimum' => $s->minimum_ticket, 'carry' => $s->carry(), 'status' => $s->status, 'statusLabel' => Syndicate::STATUSES[$s->status],
            'closesAt' => $s->closes_at?->toFormattedDateString(), 'fromClub' => $s->club_proposal_id !== null, ...Syndicates::progress($s),
        ];
    }

    private function investor(Request $request): User
    {
        $user = $this->user($request);
        abort_unless($user->hasRole('investor') || $user->can('staff'), 403);

        return $user;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
