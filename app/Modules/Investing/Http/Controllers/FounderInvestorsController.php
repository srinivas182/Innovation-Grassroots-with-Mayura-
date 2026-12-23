<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Milestones\Milestones;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\InvestorDecision;
use App\Modules\Investing\Models\InvestorMeeting;
use App\Modules\Investing\Models\InvestorQuestion;
use App\Modules\Investing\Models\PitchLinkAnswer;
use App\Modules\Investing\Models\Syndicate;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Investing\Statements\VentureStatement;
use App\Modules\Investing\Support\DealSettings;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Integrations\Contracts\VideoMeetings;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Platform\Support\Conversations;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\ListingFee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S6-C1 and S6-C2 for founders: investor interest, questions, meetings, commitments to
 * countersign, the listing fee and the round close with its new cap table.
 */
class FounderInvestorsController extends Controller
{
    public function index(Venture $venture): Response
    {
        Gate::authorize('update', $venture);
        $latest = InvestorDecision::latestFor($venture->id);
        $linked = PitchLinkAnswer::where('venture_id', $venture->id)->where('linked', true)->pluck('user_id')->all();
        $pitch = Pitch::where('venture_id', $venture->id)->first();
        $round = FundingRound::where('venture_id', $venture->id)->latest('id')->first();

        return Inertia::render('ventures/investors', [
            'venture' => ['slug' => $venture->slug, 'name' => $venture->name, 'status' => $venture->status->value],
            'listingFee' => $pitch?->status === 'awaiting_fee' ? ['url' => ListingFee::checkoutUrl($venture)] : null,
            'interest' => [
                'interested' => count(array_filter($latest, fn (string $d): bool => $d === 'interested')),
                'invest' => count(array_filter($latest, fn (string $d): bool => $d === 'invest')),
                'pass' => count(array_filter($latest, fn (string $d): bool => $d === 'pass')),
            ],
            // ★ Pass reasons without names.
            'passReasons' => InvestorDecision::where('venture_id', $venture->id)->where('decision', 'pass')->latest('id')->get()
                ->filter(fn (InvestorDecision $d): bool => ($latest[$d->user_id] ?? null) === 'pass')->unique('user_id')
                ->map(fn (InvestorDecision $d): array => ['reason' => InvestorDecision::PASS_REASONS[(string) $d->reason] ?? 'Another reason', 'comment' => $d->comment])->values(),
            'questions' => InvestorQuestion::where('venture_id', $venture->id)->latest()->get()->map(fn (InvestorQuestion $q): array => [
                'id' => $q->id, 'body' => $q->body, 'shared' => $q->shared, 'answer' => $q->answer, 'askedOn' => $q->created_at?->format('j M Y'),
                'conversation' => Conversations::questions([$q], 'founder'),
            ]),
            'meetings' => InvestorMeeting::with('user:id,name')->where('venture_id', $venture->id)->latest()->get()->map(fn (InvestorMeeting $m): array => [
                'id' => $m->id, 'investor' => $m->user->name, 'agenda' => $m->agenda, 'status' => $m->status,
                'proposed' => array_map(fn (string $t): array => ['value' => $t, 'label' => Carbon::parse($t)->setTimezone((string) config('app.timezone'))->format('D j M, H:i')], $m->proposed_times),
                'scheduledAt' => $m->scheduled_at?->setTimezone((string) config('app.timezone'))->format('D j M Y, H:i'), 'joinUrl' => $m->join_url,
                'conflict' => in_array($m->user_id, $linked, true),
            ]),
            'commitments' => Commitment::with('user:id,name')->where('venture_id', $venture->id)->latest()->get()->map(fn (Commitment $c): array => [
                'id' => $c->id, 'investor' => $c->user->name, 'amount' => $c->amount, 'status' => $c->status, 'statusLabel' => Commitment::STATUSES[$c->status],
                'document' => $c->legal_document_id, 'conflict' => in_array($c->user_id, $linked, true),
                'escrow' => ($e = EscrowPayment::where('commitment_id', $c->id)->first()) === null ? null : EscrowPayment::STATUSES[$e->status],
            ]),
            'commitmentsEnabled' => DealSettings::commitmentsEnabled(),
            // S13.1 What the venture pays from money released: shown before any money moves.
            'fees' => $this->fees($venture),
            // S15.1 The milestone plan, and whether this raise needs one.
            'milestones' => Milestones::present(Milestones::current($venture)),
            'milestonesRequired' => Milestones::required($venture),
            'round' => $round === null ? null : [
                'status' => $round->status, 'totalRaised' => $round->total_raised, 'pricePerShare' => (float) $round->price_per_share,
                'capTable' => $round->cap_table, 'closedOn' => $round->closed_at->format('j M Y'), 'verifiedOn' => $round->verified_at?->format('j M Y'),
            ],
            'escrow' => Commitment::escrowNote(),
        ]);
    }

    public function answer(Request $request, InvestorQuestion $question): RedirectResponse
    {
        $venture = Venture::findOrFail($question->venture_id);
        Gate::authorize('update', $venture);
        $data = $request->validate(['answer' => ['required', 'string', 'min:2', 'max:3000']]);
        $question->update(['answer' => $data['answer'], 'answered_by' => $this->user($request)->id, 'answered_at' => now()]);
        app(Notifier::class)->send($question->user, Category::Funding, $venture->name.' answered your question', mb_substr($data['answer'], 0, 140),
            '/investor/pitches/'.$venture->slug.'/workspace', 'Open workspace');

        return back();
    }

    /** Pick one of the investor's times; a Jitsi room is created. */
    public function schedule(Request $request, InvestorMeeting $meeting, VideoMeetings $video): RedirectResponse
    {
        $venture = Venture::findOrFail($meeting->venture_id);
        Gate::authorize('update', $venture);
        abort_unless($meeting->status === 'requested', 403);
        $data = $request->validate(['decision' => ['required', Rule::in(['accept', 'decline'])], 'time' => ['required_if:decision,accept', 'nullable', Rule::in($meeting->proposed_times)]]);

        if ($data['decision'] === 'decline') {
            $meeting->update(['status' => 'declined']);
            $text = 'The founders cannot meet at those times. Ask again with other times.';
        } else {
            $at = Carbon::parse((string) $data['time'])->setTimezone((string) config('app.timezone'));
            $room = $video->create($venture->name.' and investor', $at, 45);
            $meeting->update(['status' => 'scheduled', 'scheduled_at' => $at, 'join_url' => $room->joinUrl]);
            $text = 'Meeting on '.$at->format('D j M, H:i').'. Join: '.$room->joinUrl;
        }
        app(Notifier::class)->send($meeting->user, Category::Funding, 'Meeting with '.$venture->name.($data['decision'] === 'accept' ? ' confirmed' : ' declined'),
            $text, '/investor/pitches/'.$venture->slug.'/workspace', 'Open workspace', urgent: $data['decision'] === 'accept');

        return back();
    }

    /** Founders enter the shares before the round and the price; countersigned commitments and other investors make up the round. */
    public function closeRound(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        abort_if(FundingRound::where('venture_id', $venture->id)->whereIn('status', ['closed', 'verified'])->where('closed_at', '>', now()->subDays(30))->exists(), 422, 'A round closed in the last 30 days.');
        $data = $request->validate([
            'price_per_share' => ['required', 'numeric', 'min:0.0001', 'max:1000000'],
            'holders' => ['required', 'array', 'min:1', 'max:30'], 'holders.*.name' => ['required', 'string', 'max:120'], 'holders.*.shares' => ['required', 'integer', 'min:1'],
            'others' => ['array', 'max:50'], 'others.*.name' => ['required', 'string', 'max:120'], 'others.*.amount' => ['required', 'integer', 'min:1'],
        ], [], ['price_per_share' => 'price per share']);
        $commitments = Commitment::with('user:id,name')->where('venture_id', $venture->id)->where('status', 'countersigned')->get();
        // S12.2 While escrow is active only commitments whose money is in escrow count.
        $unpaid = collect();
        if (Partners::escrowActive()) {
            $paid = EscrowPayment::whereIn('commitment_id', $commitments->pluck('id'))->where('status', 'funds_received')->pluck('commitment_id')->all();
            $unpaid = $commitments->reject(fn (Commitment $c): bool => in_array($c->id, $paid, true));
            $commitments = $commitments->filter(fn (Commitment $c): bool => in_array($c->id, $paid, true))->values();
        }
        if ($commitments->isEmpty() && empty($data['others'])) {
            return back()->withErrors(['others' => Partners::escrowActive() ? 'Add the investors in this round, or wait for money to reach escrow.' : 'Add the investors in this round, or wait for countersigned commitments.']);
        }

        $price = (float) $data['price_per_share'];
        $rows = [];
        foreach ($data['holders'] as $h) {
            $rows[] = ['name' => (string) $h['name'], 'before' => (int) $h['shares'], 'new' => 0, 'investor_id' => null, 'amount' => 0];
        }
        foreach ($commitments->whereNull('syndicate_id') as $c) {
            $rows[] = ['name' => $c->user->name, 'before' => 0, 'new' => (int) floor($c->amount / $price), 'investor_id' => $c->user_id, 'amount' => $c->amount];
        }
        // S14 Each syndicate is one line, held by the nominee partner for its backers.
        foreach ($commitments->whereNotNull('syndicate_id')->groupBy('syndicate_id') as $syndicateId => $backings) {
            $syndicate = Syndicate::with('nominee')->findOrFail($syndicateId);
            $amount = (int) $backings->sum('amount');
            $rows[] = ['name' => $syndicate->label(), 'before' => 0, 'new' => (int) floor($amount / $price), 'investor_id' => null, 'amount' => $amount, 'syndicate_id' => $syndicate->id];
        }
        foreach ($data['others'] ?? [] as $o) {
            $rows[] = ['name' => (string) $o['name'], 'before' => 0, 'new' => (int) floor((int) $o['amount'] / $price), 'investor_id' => null, 'amount' => (int) $o['amount']];
        }
        $total = array_sum(array_map(fn (array $r): int => $r['before'] + $r['new'], $rows));
        $cap = array_map(fn (array $r): array => $r + ['total' => $r['before'] + $r['new'], 'percent' => $total > 0 ? round(($r['before'] + $r['new']) / $total * 100, 2) : 0.0], $rows);
        $raised = array_sum(array_column($rows, 'amount'));

        DB::transaction(function () use ($venture, $data, $cap, $raised, $commitments, $unpaid, $request, $price): void {
            $round = FundingRound::create([
                'venture_id' => $venture->id, 'status' => 'closed', 'price_per_share' => $price,
                'holders_before' => array_values($data['holders']), 'other_investors' => array_values($data['others'] ?? []), 'cap_table' => $cap,
                'total_raised' => $raised, 'closed_by' => $this->user($request)->id, 'closed_at' => now(),
            ]);
            Commitment::whereIn('id', $commitments->pluck('id'))->update(['status' => 'closed', 'round_id' => $round->id]);
            // Commitments not countersigned in time lapse with the round.
            Commitment::where('venture_id', $venture->id)->whereIn('status', ['awaiting_signature', 'signed'])->update(['status' => 'withdrawn', 'withdrawn_at' => now()]);
            // Countersigned but never paid into escrow: they lapse too, and their escrow set-up is cancelled.
            Commitment::whereIn('id', $unpaid->pluck('id'))->update(['status' => 'withdrawn', 'withdrawn_at' => now()]);
            EscrowPayment::whereIn('commitment_id', $unpaid->pluck('id'))->whereIn('status', ['awaiting_payment', 'setup_failed'])->update(['status' => 'cancelled']);
        });
        app(RecordAuditEvent::class)->handle('round.closed', $venture, [], ['raised' => $raised]);
        foreach ($commitments as $c) {
            app(Notifier::class)->send($c->user, Category::Funding, $venture->name.' closed its round', 'Our team checks the close; then it shows on your portfolio.', '/investor', 'Open dashboard');
        }

        return back()->with('status', 'round-closed');
    }

    /** S13.3 The founders' funding statement as a PDF. */
    public function statement(Venture $venture): \Illuminate\Http\Response
    {
        Gate::authorize('update', $venture);
        app(RecordAuditEvent::class)->handle('venture.statement_downloaded', $venture);

        return response((new VentureStatement($venture))->pdf(), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$venture->slug.'-funding-statement.pdf"',
        ]);
    }

    /**
     * S13.1 Fees the venture pays from money released, and the totals so far.
     *
     * @return array{successFeePercent: float, escrowActive: bool, released: int, partnerFees: int, successFees: int, net: int}
     */
    private function fees(Venture $venture): array
    {
        // S15.2 Under a milestone plan only the parts released so far count.
        $released = EscrowPayment::with('releases')->whereIn('status', ['released', 'partly_released', 'release_due', 'refund_due', 'refunded'])
            ->whereHas('commitment', fn ($q) => $q->where('venture_id', $venture->id))->get();
        $amount = (int) $released->sum(fn (EscrowPayment $p): int => $p->releasedAmount());
        $fees = (int) $released->sum(fn (EscrowPayment $p): int => $p->releasedShare($p->fee));
        $success = (int) $released->sum(fn (EscrowPayment $p): int => $p->milestone_plan_id === null ? ($p->status === 'released' ? $p->success_fee : 0)
            : (int) $p->releases->where('kind', 'release')->where('status', 'done')->sum('success_fee'));

        return [
            'successFeePercent' => DealSettings::all()['success_fee_percent'], 'escrowActive' => Partners::escrowActive(),
            'released' => $amount, 'partnerFees' => $fees, 'successFees' => $success, 'net' => max(0, $amount - $fees - $success),
        ];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
