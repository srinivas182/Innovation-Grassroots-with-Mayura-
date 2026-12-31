<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Escrow\Escrow;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Escrow\EscrowRelease;
use App\Modules\Investing\Fica\FicaCheck;
use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Investing\Milestones\MilestonePlan;
use App\Modules\Investing\Milestones\Milestones;
use App\Modules\Investing\Milestones\MilestoneVote;
use App\Modules\Investing\Milestones\MilestoneVotes;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\PartnerReport;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\Venture;
use App\Support\Excel\XlsxWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/** S12.2 Investors pay into escrow; the partner reports back; staff run manual partners and refunds. */
class EscrowController extends Controller
{
    public function __construct(private readonly Escrow $escrow) {}

    public function show(Request $request, string $reference): Response
    {
        $payment = $this->own($request, $reference);
        $partner = $payment->partner;

        return Inertia::render('investing/escrow', [
            'payment' => [
                'reference' => $payment->reference, 'amount' => $payment->amount, 'fee' => $payment->fee, 'status' => $payment->status,
                'statusLabel' => EscrowPayment::STATUSES[$payment->status], 'venture' => $payment->commitment->venture->name,
                'partner' => $partner->name, 'regulator' => $partner->regulator, 'licence' => $partner->licence_number, 'feeNote' => $partner->fee_note,
                'hostedCheckout' => $partner->driver !== 'manual',
                'instructions' => $partner->driver === 'manual' ? str_replace('{reference}', $payment->reference, (string) $partner->payment_instructions) : null,
                'ficaNeeded' => ! FicaCheck::current($this->user($request)),
                'paidAt' => $payment->paid_at?->format('j M Y'), 'releasedAt' => $payment->released_at?->format('j M Y'), 'refundedAt' => $payment->refunded_at?->format('j M Y'),
                'releasedSoFar' => $payment->releasedAmount(),
            ],
            // S15.2 The investor's milestone tracker: each stage and what was released from this payment.
            'plan' => $payment->milestone_plan_id === null ? null : Milestones::present(MilestonePlan::with('milestones')->find($payment->milestone_plan_id)),
            // S15.3 A vote on a missed milestone, with this investor's choice so far.
            'vote' => $this->vote($payment),
            'parts' => $payment->releases->where('status', 'done')->mapWithKeys(fn (EscrowRelease $r): array => [(string) $r->milestone_id => $r->amount])->all(),
        ]);
    }

    /** Sends the investor to the partner's hosted checkout (links last 15 minutes, so one is made each time). */
    public function pay(Request $request, string $reference): SymfonyResponse
    {
        $payment = $this->own($request, $reference);
        abort_unless($payment->status === 'awaiting_payment', 422, 'This payment is not waiting for money.');
        if (! FicaCheck::current($this->user($request))) {
            return back()->withErrors(['payment' => 'Complete FICA before you pay into escrow.']);
        }
        try {
            $url = $this->escrow->driver($payment->partner)->checkoutUrl($payment);
        } catch (Throwable) {
            return back()->withErrors(['payment' => 'We could not reach '.$payment->partner->name.'. Try again in a few minutes.']);
        }
        if ($url === null) {
            return back();
        }
        app(RecordAuditEvent::class)->handle('escrow.checkout_opened', $payment);

        return Inertia::location($url);
    }

    /**
     * Partner callbacks. TradeSafe's are not signed, so the body only says which payment changed: its
     * state is always read back from TradeSafe's API before anything is recorded.
     */
    public function callback(Request $request, string $partner): HttpResponse
    {
        $partnerModel = InvestmentPartner::where('key', $partner)->where('driver', '!=', 'manual')->firstOrFail();
        $id = (string) $request->input('id', '');
        $reference = (string) $request->input('reference', '');
        $payment = EscrowPayment::with('partner', 'commitment.venture', 'commitment.user')->where('partner_id', $partnerModel->id)
            ->where(fn ($q) => $q->where('external_id', $id)->orWhere('reference', $reference))->first();
        if ($payment !== null && $id !== '' && $payment->external_id === $id) {
            try {
                $this->escrow->sync($payment);
            } catch (Throwable $e) {
                report($e);

                return response('retry', 503);
            }
        }

        return response('ok');
    }

    public function admin(Request $request): Response
    {
        Gate::authorize('staff');
        $filters = $request->validate(['status' => ['nullable', Rule::in(array_keys(EscrowPayment::STATUSES))]]);
        $payments = EscrowPayment::with('partner', 'commitment.venture', 'commitment.user', 'releases.milestone')
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            // S13.3 Payments that do not match the partner come first, then those needing staff.
            ->orderByRaw("case when mismatch is not null then 0 when status = 'setup_failed' then 1 when status = 'refund_due' then 2 when status = 'release_due' then 3 else 4 end")->latest('id')->limit(200)->get();

        $reports = PartnerReport::openFor('escrow_payment');

        return Inertia::render('admin/escrow', [
            'filters' => $filters,
            'statuses' => EscrowPayment::STATUSES,
            'totals' => collect(EscrowPayment::HELD)->mapWithKeys(fn (string $s): array => [$s => (int) EscrowPayment::where('status', $s)->sum('amount')])->all(),
            'payments' => $payments->map(fn (EscrowPayment $p): array => [
                'id' => $p->id, 'reference' => $p->reference, 'amount' => $p->amount, 'fee' => $p->fee, 'successFee' => $p->success_fee, 'net' => $p->net(), 'status' => $p->status,
                'partner' => $p->partner->name, 'manual' => $p->partner->driver === 'manual', 'partnerState' => $p->partner_state,
                'investor' => $p->commitment->user->name, 'venture' => $p->commitment->venture->name, 'note' => $p->note,
                'created' => $p->created_at->format('j M Y'),
                'mismatch' => $p->mismatch, 'reconciled' => $p->reconciled_at?->diffForHumans(),
                'partnerReport' => $reports[$p->id] ?? null,
                // S15.2 Milestone payments: released so far and the parts staff still have to make.
                'staged' => $p->milestone_plan_id !== null, 'releasedSoFar' => $p->releasedAmount(),
                'due' => $p->releases->where('status', 'due')->map(fn (EscrowRelease $r): string => ($r->kind === 'refund' ? 'Refund ' : 'Milestone '.$r->milestone?->position.': ').'R'.number_format($r->amount, 0, '.', ' '))->values()->all(),
            ]),
            // S58 Issues 30 Dec: idea sales waiting for money or for the seller's payout show here too, not only on Idea deals.
            'ideaSales' => IdeaOffer::with(['idea:id,title,owner_id', 'idea.owner:id,name', 'buyer:id,name'])
                ->where(fn ($q) => $q->where('status', 'concluded')->orWhere(fn ($q) => $q->where('status', 'transferred')->whereNull('released_at')->where('amount', '>', 0)))
                ->orderByRaw("status = 'transferred'")->latest('concluded_at')->limit(50)->get()->map(fn (IdeaOffer $o): array => [
                    'id' => $o->id, 'idea' => $o->idea->title, 'seller' => $o->idea->owner->name, 'buyer' => $o->buyer->name, 'reference' => $o->escrow_reference,
                    'amount' => $o->amount, 'commission' => (int) $o->commission_amount, 'step' => $o->status === 'concluded' ? 'received' : 'released',
                    'signed' => $o->concluded_at?->format('j M Y'),
                    // S59 The buyer's proof to check, and where to pay the seller (in full, for HQ only, at the payout step).
                    'proof' => $o->buyer_proof_document_id !== null ? '/idea-offers/'.$o->id.'/files/proof' : null,
                    'invoice' => $o->invoice_number !== null ? '/idea-offers/'.$o->id.'/files/invoice' : null,
                    'payTo' => $o->status === 'transferred' && $o->seller_bank !== null ? $o->seller_bank : null,
                    'buyerPaid' => $o->buyer_paid_at === null ? null : $o->buyer_paid_at->copy()->setTimezone('Africa/Johannesburg')->format('j M Y H:i').($o->buyer_paid_note ? ' · '.$o->buyer_paid_note : ''),
                ])->values(),
            // S64 Mohit 31 Dec, point 6: the record of idea sales HQ has paid out, with every slip and document.
            'ideaSalesDone' => IdeaOffer::with(['idea:id,title,owner_id', 'idea.owner:id,name', 'buyer:id,name'])
                ->whereNotNull('released_at')->latest('released_at')->limit(30)->get()->map(fn (IdeaOffer $o): array => [
                    'id' => $o->id, 'idea' => $o->idea->title, 'seller' => $o->idea->owner->name, 'buyer' => $o->buyer->name,
                    'invoiceNumber' => $o->invoice_number, 'amount' => $o->amount, 'commission' => (int) $o->commission_amount,
                    'paid' => $o->released_at?->copy()->setTimezone('Africa/Johannesburg')->format('j M Y H:i'), 'reference' => $o->escrow_note,
                    'files' => array_filter([
                        'Buyer\'s proof' => $o->buyer_proof_document_id !== null ? '/idea-offers/'.$o->id.'/files/proof' : null,
                        'HQ receipt' => $o->hq_receipt_document_id !== null ? '/idea-offers/'.$o->id.'/files/receipt' : null,
                        'Payout slip' => $o->payout_proof_document_id !== null ? '/idea-offers/'.$o->id.'/files/payout' : null,
                        'Invoice' => $o->invoice_number !== null ? '/idea-offers/'.$o->id.'/files/invoice' : null,
                        'Certificate' => $o->certificate_code !== null ? '/idea-offers/'.$o->id.'/files/certificate' : null,
                    ]),
                ])->values(),
            'ventures' => Venture::whereIn('id', EscrowPayment::join('commitments', 'commitments.id', '=', 'escrow_payments.commitment_id')->select('commitments.venture_id'))
                ->orWhereNotNull('escrow_token')->orderBy('name')->get(['id', 'name', 'slug', 'escrow_token']),
        ]);
    }

    public function act(Request $request, EscrowPayment $payment): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate([
            'action' => ['required', Rule::in(['retry', 'received', 'released', 'refund_due', 'refunded', 'sync'])],
            'note' => [Rule::requiredIf(fn (): bool => in_array($request->input('action'), ['refund_due', 'refunded', 'received', 'released'], true)), 'nullable', 'string', 'max:500'],
        ], ['note.required' => 'Add the partner\'s reference or the reason.']);
        $staff = $this->user($request);
        $payment->loadMissing('partner', 'commitment.venture', 'commitment.user');
        $manual = $payment->partner->driver === 'manual';
        // API partners report payments themselves; staff record them only for manual partners.
        if ($data['action'] === 'received' && ! $manual) {
            return back()->withErrors(['payment' => $payment->partner->name.' reports payments itself. Use "Check with the partner".']);
        }
        if ($data['action'] === 'retry' && $payment->status !== 'setup_failed') {
            return back()->withErrors(['payment' => 'Only a payment that could not be set up can be retried.']);
        }
        try {
            match ($data['action']) {
                'retry' => $this->escrow->setUp($payment),
                'received' => $this->escrow->received($payment, $staff),
                'released' => $this->escrow->released($payment, $staff, $data['note'] ?? null),
                'refund_due' => $this->escrow->refundDue($payment, (string) $data['note']),
                'refunded' => $this->escrow->refunded($payment, $staff, (string) $data['note']),
                'sync' => $this->escrow->sync($payment),
            };
        } catch (HttpException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        } catch (Throwable $e) {
            return back()->withErrors(['payment' => $payment->partner->name.': '.$e->getMessage()]);
        }
        if (in_array($data['action'], ['received', 'released'], true)) {
            $payment->update(['note' => $data['note']]);
        }
        // S22.3 Staff verified what the partner reported.
        if (in_array($data['action'], ['received', 'released', 'refunded'], true)) {
            PartnerReport::close('escrow_payment', $payment->id, $data['action'], $staff);
        }

        return back()->with('status', 'escrow-updated');
    }

    public function ventureToken(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('admin');
        $data = $request->validate(['escrow_token' => ['nullable', 'string', 'max:80']]);
        $before = ['escrow_token' => $venture->escrow_token];
        $venture->forceFill(['escrow_token' => $data['escrow_token'] ?? null])->save();
        app(RecordAuditEvent::class)->handle('escrow.venture_account', $venture, $before, ['escrow_token' => $venture->escrow_token]);

        return back()->with('status', 'escrow-updated');
    }

    public function export(): HttpResponse
    {
        Gate::authorize('staff');
        $rows = EscrowPayment::with('partner', 'commitment.venture', 'commitment.user')->latest('id')->get()->map(fn (EscrowPayment $p): array => [
            $p->reference, $p->partner->name, $p->commitment->venture->name, $p->commitment->user->name, $p->amount, $p->fee, $p->success_fee, $p->net(),
            EscrowPayment::STATUSES[$p->status], $p->paid_at?->toDateString() ?? '', $p->released_at?->toDateString() ?? '', $p->refunded_at?->toDateString() ?? '', $p->note ?? '', $p->mismatch ?? '',
        ])->all();
        [$bytes, $headers] = (new XlsxWriter)->sheet('Escrow', ['Reference', 'Partner', 'Venture', 'Investor', 'Rand', 'Partner fee', 'Success fee', 'Net to venture', 'Status', 'Paid', 'Released', 'Refunded', 'Note', 'Does not match the partner'], $rows)
            ->download('grassroots-escrow-'.now()->toDateString().'.xlsx');

        return response($bytes, 200, $headers);
    }

    /** @return array{milestoneId: int, position: int, title: string, closes: string|null, ballot: int, choice: string|null}|null */
    private function vote(EscrowPayment $payment): ?array
    {
        $m = $payment->milestone_plan_id === null ? null : Milestone::where('milestone_plan_id', $payment->milestone_plan_id)->where('status', 'voting')->first();
        if ($m === null) {
            return null;
        }

        return ['milestoneId' => $m->id, 'position' => $m->position, 'title' => $m->title, 'closes' => $m->vote_closes_at?->format('j M Y'), 'ballot' => MilestoneVotes::ballot($m),
            'choice' => MilestoneVote::where(['milestone_id' => $m->id, 'user_id' => $payment->commitment->user_id, 'ballot' => MilestoneVotes::ballot($m)])->value('choice')];
    }

    private function own(Request $request, string $reference): EscrowPayment
    {
        $payment = EscrowPayment::with('partner', 'commitment.venture', 'releases')->where('reference', $reference)->firstOrFail();
        abort_unless($payment->commitment->user_id === $this->user($request)->id, 404);

        return $payment;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
