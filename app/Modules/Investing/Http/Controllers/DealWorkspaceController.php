<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Actions\SendOneTimeCode;
use App\Modules\Identity\Models\OneTimeCode;
use App\Modules\Investing\Escrow\Escrow;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Fica\FicaCheck;
use App\Modules\Investing\Milestones\Milestones;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\InvestorDecision;
use App\Modules\Investing\Models\InvestorMeeting;
use App\Modules\Investing\Models\InvestorNote;
use App\Modules\Investing\Models\InvestorQuestion;
use App\Modules\Investing\Models\PitchLinkAnswer;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Investing\Protection\InvestorProtection;
use App\Modules\Investing\Support\DealSettings;
use App\Modules\Investing\Support\InvestorAccess;
use App\Modules\Investing\Support\PitchFeed;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Legal\LegalSigning;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Platform\Support\Conversations;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\ReviewNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** S6-C1 The investor's workspace for one pitch: questions, meetings, notes, decisions and the commitment. */
class DealWorkspaceController extends Controller
{
    public function show(Request $request, Venture $venture): Response|RedirectResponse
    {
        $user = $this->investor($request, $venture);
        if (! PitchLinkAnswer::where('user_id', $user->id)->where('venture_id', $venture->id)->exists()) {
            return to_route('investing.pitches.show', $venture);
        }
        $pitch = Pitch::where('venture_id', $venture->id)->first();
        $commitment = Commitment::with('document.signatures')->where('venture_id', $venture->id)->where('user_id', $user->id)->latest('id')->first();
        $settings = DealSettings::all();

        return Inertia::render('investing/workspace', [
            'venture' => ['slug' => $venture->slug, 'name' => $venture->name, 'dealType' => $pitch?->deal_type?->label(), 'amount' => $pitch?->amount,
                // Demo prep: what an amount buys, shown live as the investor types (equity rounds with a pre-money valuation).
                'preMoney' => isset($pitch?->terms['pre_money_valuation']) ? (int) $pitch->terms['pre_money_valuation'] : null,
                'valuationCap' => isset($pitch?->terms['valuation_cap']) ? (int) $pitch->terms['valuation_cap'] : null],
            // S41d The investor's questions as one conversation with the founders.
            'conversation' => Conversations::questions(InvestorQuestion::where('venture_id', $venture->id)
                ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere(fn ($s) => $s->where('shared', true)->whereNotNull('answer')))->oldest()->get(), 'investor', $user),
            'questions' => InvestorQuestion::where('venture_id', $venture->id)
                ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere(fn ($s) => $s->where('shared', true)->whereNotNull('answer')))
                ->latest()->get()->map(fn (InvestorQuestion $q): array => [
                    'id' => $q->id, 'body' => $q->body, 'shared' => $q->shared, 'mine' => $q->user_id === $user->id, 'answer' => $q->answer,
                    'answeredOn' => $q->answered_at?->format('j M Y'),
                ]),
            'meetings' => InvestorMeeting::where('venture_id', $venture->id)->where('user_id', $user->id)->latest()->get()->map(fn (InvestorMeeting $m): array => [
                'id' => $m->id, 'agenda' => $m->agenda, 'status' => $m->status, 'proposed' => $m->proposed_times,
                'scheduledAt' => $m->scheduled_at?->setTimezone((string) config('app.timezone'))->format('D j M Y, H:i'), 'joinUrl' => $m->join_url,
            ]),
            'notes' => InvestorNote::where('venture_id', $venture->id)->where('user_id', $user->id)->latest()->get()
                ->map(fn (InvestorNote $n): array => ['id' => $n->id, 'body' => $n->body, 'at' => $n->created_at?->format('j M Y H:i')]),
            'decisions' => InvestorDecision::where('venture_id', $venture->id)->where('user_id', $user->id)->latest('id')->get()->map(fn (InvestorDecision $d): array => [
                'decision' => $d->decision, 'label' => InvestorDecision::DECISIONS[$d->decision], 'reason' => $d->reason !== null ? InvestorDecision::PASS_REASONS[$d->reason] ?? null : null,
                'comment' => $d->comment, 'at' => $d->created_at->format('j M Y H:i'),
            ]),
            'commitment' => $commitment === null ? null : [
                'id' => $commitment->id, 'amount' => $commitment->amount, 'status' => $commitment->status, 'statusLabel' => Commitment::STATUSES[$commitment->status],
                'document' => $commitment->legal_document_id, 'active' => $commitment->isActive(),
                'escrow' => ($e = EscrowPayment::where('commitment_id', $commitment->id)->first()) === null ? null : ['reference' => $e->reference, 'status' => EscrowPayment::STATUSES[$e->status]],
            ],
            'commitments' => ['enabled' => $settings['commitments_enabled'], 'minimum' => $settings['minimum'], 'escrow' => Commitment::escrowNote(), 'ficaNeeded' => Partners::escrowActive() && ! FicaCheck::current($this->user($request)),
                // S15.4 The investor check and the 5% warning limit.
                'checkNeeded' => ! InvestorProtection::ready($this->user($request)), 'warnAbove' => InvestorProtection::limit($this->user($request))],
            'milestones' => Milestones::present(Milestones::published($venture)),
            'options' => ['decisions' => InvestorDecision::DECISIONS, 'passReasons' => InvestorDecision::PASS_REASONS],
        ]);
    }

    public function ask(Request $request, Venture $venture): RedirectResponse
    {
        $user = $this->investor($request, $venture);
        $data = $request->validate(['body' => ['required', 'string', 'min:10', 'max:2000'], 'shared' => ['boolean']]);
        InvestorQuestion::create(['venture_id' => $venture->id, 'user_id' => $user->id, 'body' => $data['body'], 'shared' => (bool) ($data['shared'] ?? false)]);
        $this->tellFounders($venture, 'An investor asked a question', mb_substr($data['body'], 0, 140));

        return back()->with('status', 'question-sent');
    }

    public function requestMeeting(Request $request, Venture $venture): RedirectResponse
    {
        $user = $this->investor($request, $venture);
        $data = $request->validate([
            'agenda' => ['required', 'string', 'min:10', 'max:500'],
            'times' => ['required', 'array', 'min:1', 'max:3'], 'times.*' => ['required', 'date', 'after:now'],
        ]);
        InvestorMeeting::create(['venture_id' => $venture->id, 'user_id' => $user->id, 'agenda' => $data['agenda'],
            'proposed_times' => array_values(array_map(fn ($t): string => (string) $t, $data['times']))]);
        $this->tellFounders($venture, 'An investor asked to meet', 'Choose one of the proposed times.', urgent: true);

        return back()->with('status', 'meeting-requested');
    }

    public function note(Request $request, Venture $venture): RedirectResponse
    {
        $user = $this->investor($request, $venture);
        $data = $request->validate(['body' => ['required', 'string', 'max:3000']]);
        InvestorNote::create(['venture_id' => $venture->id, 'user_id' => $user->id, 'body' => $data['body']]);

        return back();
    }

    /** Interested, want to invest, or pass, with a reason. Every decision is logged. */
    public function decide(Request $request, Venture $venture): RedirectResponse
    {
        $user = $this->investor($request, $venture);
        $data = $request->validate([
            'decision' => ['required', Rule::in(array_keys(InvestorDecision::DECISIONS))],
            'reason' => ['required_if:decision,pass', 'nullable', Rule::in(array_keys(InvestorDecision::PASS_REASONS))],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);
        InvestorDecision::create(['venture_id' => $venture->id, 'user_id' => $user->id, 'decision' => $data['decision'],
            'reason' => $data['decision'] === 'pass' ? $data['reason'] : null, 'comment' => $data['comment'] ?? null]);
        app(RecordAuditEvent::class)->handle('investor.decision', $venture, [], ['decision' => $data['decision'], 'reason' => $data['reason'] ?? null]);
        if ($data['decision'] !== 'pass') {
            $this->tellFounders($venture, $data['decision'] === 'invest' ? 'An investor wants to invest' : 'An investor is interested', null);
        }

        return back()->with('status', 'decision-saved');
    }

    /** A commitment and its letter, ready for the investor's signature (decision 1: only when switched on). */
    public function commit(Request $request, Venture $venture, LegalSigning $legal): RedirectResponse
    {
        $user = $this->investor($request, $venture);
        abort_unless(DealSettings::commitmentsEnabled(), 403, 'Commitments are not open yet.');
        // S9-C2 non-residents confirm they have read the exchange-control guidance before committing.
        $profile = InvestorAccess::profile($user);
        if ($profile?->residency === 'non_resident' && $profile->exchange_control_ack_at === null) {
            return back()->withErrors(['amount' => 'Read the exchange-control guidance and confirm it under "Country and currency" first.']);
        }
        // S15.1 Large raises need a published milestone plan before anyone commits.
        if (($blocked = Milestones::blocksCommitments($venture)) !== null) {
            return back()->withErrors(['amount' => $blocked]);
        }
        // S15.4 The investor check comes before the first commitment.
        if (($blocked = InvestorProtection::blocks($user)) !== null) {
            return back()->withErrors(['amount' => $blocked]);
        }
        // S12.3 While money moves through escrow, investors need a current FICA check first.
        if (Partners::escrowActive() && ! FicaCheck::current($user)) {
            return back()->withErrors(['amount' => 'Complete FICA under "FICA for investing" before you commit.']);
        }
        if (Commitment::where('venture_id', $venture->id)->where('user_id', $user->id)->whereIn('status', ['awaiting_signature', 'signed', 'countersigned'])->exists()) {
            return back()->withErrors(['amount' => 'You already have a commitment to this round. Withdraw it first to change the amount.']);
        }
        $data = $request->validate(['amount' => ['required', 'integer', 'min:'.DealSettings::all()['minimum'], 'max:1000000000'], 'risks' => ['accepted'], 'large_ack' => ['boolean']],
            ['risks.accepted' => 'Confirm that you understand the risks.']);
        // S15.4 More than 5% of the investor's net worth: a warning they confirm, never a block.
        if (($warning = InvestorProtection::warning($user, (int) $data['amount'])) !== null && ! $request->boolean('large_ack')) {
            return back()->withErrors(['large_ack' => $warning]);
        }
        $pitch = Pitch::where('venture_id', $venture->id)->first();
        $founders = ReviewNotifications::founders($venture);
        $countersigner = $founders->firstWhere('id', $venture->created_by) ?? $founders->first();
        abort_if($countersigner === null, 422);

        DB::transaction(function () use ($venture, $user, $data, $legal, $pitch, $countersigner): void {
            $commitment = Commitment::create(['venture_id' => $venture->id, 'user_id' => $user->id, 'amount' => (int) $data['amount']]);
            $document = $legal->make('commitment_letter', [
                '{{venture.name}}' => $venture->name, '{{venture.legal_name}}' => $venture->legal_name ?? $venture->name,
                '{{investor.name}}' => $user->name, '{{investor.email}}' => $user->email,
                '{{amount}}' => 'R'.number_format((int) $data['amount'], 0, '.', ' '), '{{deal.type}}' => $pitch?->deal_type?->label() ?? 'as listed',
            ], [['user_id' => $user->id, 'role' => 'investor'], ['user_id' => $countersigner->id, 'role' => 'founder']], $commitment, $venture->id);
            $commitment->update(['legal_document_id' => $document->id]);
        });
        app(RecordAuditEvent::class)->handle('commitment.created', $venture, [], ['amount' => (int) $data['amount']]);

        return to_route('platform.legal.show', Commitment::where('venture_id', $venture->id)->where('user_id', $user->id)->latest('id')->value('legal_document_id'));
    }

    public function withdraw(Request $request, Commitment $commitment): RedirectResponse
    {
        abort_unless($commitment->user_id === $this->user($request)->id && $commitment->isActive(), 403);
        $commitment->update(['status' => 'withdrawn', 'withdrawn_at' => now()]);
        $commitment->document?->update(['status' => 'void']);
        app(Escrow::class)->withdrawn($commitment);
        app(RecordAuditEvent::class)->handle('commitment.withdrawn', $commitment->venture, [], ['amount' => $commitment->amount]);
        $this->tellFounders($commitment->venture, 'An investor withdrew a commitment', null);

        return back();
    }

    /** Sends the signing code (shared by every deal document). */
    public function sendCode(Request $request, SendOneTimeCode $send): RedirectResponse
    {
        $data = $request->validate(['channel' => ['nullable', Rule::in(['whatsapp', 'sms'])]]);
        $send->handle($this->user($request), OneTimeCode::SIGN, $data['channel'] ?? null);

        return back()->with('status', 'sign-code-sent');
    }

    private function tellFounders(Venture $venture, string $title, ?string $body, bool $urgent = false): void
    {
        foreach (ReviewNotifications::founders($venture) as $founder) {
            app(Notifier::class)->send($founder, Category::Funding, $title.' · '.$venture->name, $body, '/ventures/'.$venture->slug.'/investors', 'Open investor page', urgent: $urgent);
        }
    }

    private function investor(Request $request, Venture $venture): User
    {
        $user = $this->user($request);
        abort_unless(InvestorAccess::isVerified($user) && PitchFeed::listed()->whereKey($venture->id)->exists(), 403);

        return $user;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
