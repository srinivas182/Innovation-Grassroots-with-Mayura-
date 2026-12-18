<?php

namespace App\Modules\Investing\Escrow;

use App\Models\User;
use App\Modules\Investing\Escrow\Drivers\EscrowDriver;
use App\Modules\Investing\Escrow\Drivers\ManualEscrow;
use App\Modules\Investing\Escrow\Drivers\TradeSafeEscrow;
use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Investing\Milestones\Milestones;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Investing\Partners\TradeSafeClient;
use App\Modules\Investing\Support\DealSettings;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Billing\Billing;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Support\ReviewNotifications;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * S12.2 The escrow life of a commitment: set up with the active escrow partner when the founders
 * countersign, paid by the investor directly to the partner, counted in the round once the money is
 * in escrow, released to the venture after staff verify the round, or refunded when the investor
 * withdraws or the round is abandoned. The platform only records what the partner reports.
 */
class Escrow
{
    public function driver(InvestmentPartner $partner): EscrowDriver
    {
        return match ($partner->driver) {
            'tradesafe' => new TradeSafeEscrow(new TradeSafeClient($partner), $partner),
            default => new ManualEscrow,
        };
    }

    /** A countersigned commitment becomes a payment when escrow is active; otherwise nothing changes. */
    public function open(Commitment $commitment): ?EscrowPayment
    {
        $partner = Partners::active('escrow');
        if ($partner === null || EscrowPayment::where('commitment_id', $commitment->id)->exists()) {
            return null;
        }
        $payment = EscrowPayment::create([
            'commitment_id' => $commitment->id, 'partner_id' => $partner->id, 'reference' => 'GE-'.Str::upper(Str::random(8)),
            'amount' => $commitment->amount, 'fee' => $partner->feeOn($commitment->amount),
            // S13.1 The success fee is fixed when the payment is set up, at the rate founders were shown.
            'success_fee_percent' => DealSettings::all()['success_fee_percent'], 'success_fee' => DealSettings::successFee($commitment->amount),
            // S15.2 The money is released in stages under the plan the investor committed to.
            'milestone_plan_id' => Milestones::published($commitment->venture)?->id,
        ]);
        $this->setUp($payment);

        return $payment;
    }

    /** Sets the payment up with the partner; on failure staff see why and can retry. */
    public function setUp(EscrowPayment $payment): bool
    {
        try {
            if ($payment->partner->contractExpired()) {
                throw new RuntimeException('The contract with '.$payment->partner->name.' expired on '.$payment->partner->contract_expires_on?->toFormattedDateString().'. Renew it in Admin → Investment partners before new payments.');
            }
            $this->driver($payment->partner)->open($payment);
            $payment->update(['status' => 'awaiting_payment', 'note' => null]);
        } catch (Throwable $e) {
            $payment->update(['status' => 'setup_failed', 'note' => Str::limit($e->getMessage(), 900)]);
            foreach (User::role('admin')->get() as $admin) {
                app(Notifier::class)->send($admin, Category::Funding, 'Escrow could not be set up: '.$payment->reference, $payment->note, '/admin/escrow', 'Open escrow', urgent: true);
            }

            return false;
        }
        $commitment = $payment->commitment;
        app(Notifier::class)->send($commitment->user, Category::Funding, 'Pay your investment in '.$commitment->venture->name.' into escrow',
            $payment->partner->name.' holds the money until our team verifies the round. Pay R'.number_format($payment->amount, 0, '.', ' ').' using reference '.$payment->reference.'.',
            '/escrow/'.$payment->reference, 'Pay into escrow', urgent: true);

        return true;
    }

    /** Asks the partner for the latest state (API partners) and applies it. */
    public function sync(EscrowPayment $payment): void
    {
        $status = $this->driver($payment->partner)->status($payment);
        if ($status === 'funds_received' && $payment->status === 'awaiting_payment') {
            $this->received($payment);
        } elseif ($status === 'released' && $payment->milestone_plan_id === null && in_array($payment->status, ['funds_received', 'release_due'], true)) {
            $this->released($payment);
        }
    }

    public function received(EscrowPayment $payment, ?User $staff = null): void
    {
        abort_unless($payment->status === 'awaiting_payment', 422, 'This payment is not waiting for money.');
        $payment->update(['status' => 'funds_received', 'paid_at' => now()]);
        app(RecordAuditEvent::class)->handle('escrow.funds_received', $payment, [], ['by' => $staff === null ? 'partner' : 'staff']);
        $commitment = $payment->commitment;
        app(Notifier::class)->send($commitment->user, Category::Funding, 'Your money is in escrow', 'It is released to '.$commitment->venture->name.' only after our team verifies the round.', '/escrow/'.$payment->reference, 'See the payment');
        foreach (ReviewNotifications::founders($commitment->venture) as $founder) {
            app(Notifier::class)->send($founder, Category::Funding, 'R'.number_format($payment->amount, 0, '.', ' ').' is in escrow for '.$commitment->venture->name, 'It counts when you close the round.', '/ventures/'.$commitment->venture->slug.'/investors', 'Open investor page');
        }
    }

    /** After staff verify a round: release every payment in it, or mark it due for staff to release in the portal. */
    public function roundVerified(FundingRound $round): void
    {
        $payments = EscrowPayment::with('partner', 'commitment')->whereIn('commitment_id', $round->commitments()->pluck('id'))->where('status', 'funds_received')->get();
        foreach ($payments as $payment) {
            // S15.2 Under a milestone plan only milestone 1's share is released now.
            if ($payment->milestone_plan_id !== null) {
                $first = Milestone::where('milestone_plan_id', $payment->milestone_plan_id)->orderBy('position')->first();
                $first === null ? null : $this->releaseMilestone($payment, $first);

                continue;
            }
            try {
                $done = $this->driver($payment->partner)->release($payment);
            } catch (Throwable $e) {
                $payment->update(['status' => 'release_due', 'note' => 'Automatic release failed: '.Str::limit($e->getMessage(), 800)]);

                continue;
            }
            $done ? $this->released($payment) : $payment->update(['status' => 'release_due']);
        }
        $planIds = $payments->pluck('milestone_plan_id')->filter()->unique();
        foreach ($planIds as $planId) {
            $first = Milestone::where('milestone_plan_id', $planId)->orderBy('position')->first();
            if ($first !== null && $first->status === 'pending') {
                $first->update(['status' => 'approved', 'decided_at' => now(), 'decision_note' => 'The round was verified.']);
                $this->milestoneSettled($first);
            }
        }
    }

    /**
     * S15.2 Releases one milestone's share of a payment: the partner's allocation for it (TradeSafe),
     * or a release due that staff make in the partner's portal and record here. The last milestone
     * takes whatever is left, so rounding never strands money.
     */
    public function releaseMilestone(EscrowPayment $payment, Milestone $milestone): ?EscrowRelease
    {
        if (EscrowRelease::where(['escrow_payment_id' => $payment->id, 'milestone_id' => $milestone->id, 'kind' => 'release'])->exists()) {
            return null;
        }
        $milestones = Milestone::where('milestone_plan_id', $milestone->milestone_plan_id)->orderBy('position')->get();
        $last = $milestones->last()?->id === $milestone->id;
        $taken = EscrowRelease::where('escrow_payment_id', $payment->id)->get();
        $amount = $last ? $payment->amount - (int) $taken->sum('amount') : $milestone->shareOf($payment->amount);
        $fee = $last ? $payment->success_fee - (int) $taken->sum('success_fee') : (int) round($payment->success_fee * (float) $milestone->percent / 100);
        $release = EscrowRelease::create(['escrow_payment_id' => $payment->id, 'milestone_id' => $milestone->id, 'amount' => max(0, $amount), 'success_fee' => max(0, $fee), 'kind' => 'release', 'status' => 'due']);
        $allocations = $payment->allocation_ids ?? [];
        $allocation = array_key_exists((string) $milestone->id, $allocations) ? $allocations[(string) $milestone->id] : null;
        try {
            $done = $this->driver($payment->partner)->release($payment, $allocation);
        } catch (Throwable $e) {
            $release->update(['note' => 'Automatic release failed: '.Str::limit($e->getMessage(), 800)]);
            $done = false;
        }
        $done ? $this->releaseDone($release) : $payment->update(['status' => 'release_due']);
        app(RecordAuditEvent::class)->handle('escrow.milestone_release', $payment, [], ['milestone' => $milestone->position, 'amount' => $release->amount, 'done' => $done]);

        return $release;
    }

    /** S15.2 The partner paid out one part: invoice its success fee and move the payment and the milestone on. */
    public function releaseDone(EscrowRelease $release, ?User $staff = null, ?string $note = null): void
    {
        abort_unless($release->status === 'due', 422, 'This part has already been recorded.');
        $release->update(['status' => 'done', 'done_at' => now(), 'recorded_by' => $staff?->id, 'note' => $note ?? $release->note]);
        $payment = $release->payment()->with('partner', 'commitment.venture', 'commitment.user', 'releases')->firstOrFail();
        if ($release->kind === 'release' && $release->success_fee > 0 && $payment->partner->driver !== 'tradesafe') {
            $invoice = $this->invoiceSuccessFee($payment, $release->success_fee, $release->amount);
            $release->update(['success_fee_invoice_id' => $invoice]);
        }
        $this->settlePayment($payment);
        app(RecordAuditEvent::class)->handle('escrow.part_'.$release->kind, $payment, [], ['amount' => $release->amount, 'by' => $staff === null ? 'partner' : 'staff']);
        if ($release->kind === 'release') {
            app(Notifier::class)->send($payment->commitment->user, Category::Funding,
                'R'.number_format($release->amount, 0, '.', ' ').' of your investment was released to '.$payment->commitment->venture->name,
                ($release->milestone?->position === 1 ? 'The round is verified. ' : 'Milestone '.$release->milestone?->position.' was approved. ').'The rest stays in escrow until the next milestone.',
                '/escrow/'.$payment->reference, 'See the milestones');
            $release->milestone === null ? null : $this->milestoneSettled($release->milestone);
        }
    }

    /** The payment's status from its parts: release or refund due, partly released, or finished. */
    public function settlePayment(EscrowPayment $payment): void
    {
        $parts = $payment->releases()->get();
        $released = (int) $parts->where('kind', 'release')->where('status', 'done')->sum('amount');
        $refunded = (int) $parts->where('kind', 'refund')->where('status', 'done')->sum('amount');
        $status = match (true) {
            $parts->where('kind', 'refund')->where('status', 'due')->isNotEmpty() => 'refund_due',
            $parts->where('kind', 'release')->where('status', 'due')->isNotEmpty() => 'release_due',
            $released + $refunded >= $payment->amount => $refunded > 0 ? 'refunded' : 'released',
            default => $released > 0 ? 'partly_released' : 'funds_received',
        };
        $payment->update(['status' => $status, 'released_at' => $status === 'released' ? ($payment->released_at ?? now()) : $payment->released_at,
            'refunded_at' => $refunded > 0 && $status !== 'refund_due' ? ($payment->refunded_at ?? now()) : $payment->refunded_at]);
    }

    /** A milestone is released once every payment under its plan has had its share paid out. */
    private function milestoneSettled(Milestone $milestone): void
    {
        $milestone->refresh();
        if ($milestone->status !== 'approved') {
            return;
        }
        $payments = EscrowPayment::where('milestone_plan_id', $milestone->milestone_plan_id)->whereIn('status', ['partly_released', 'release_due', 'released', 'funds_received'])->pluck('id');
        $parts = EscrowRelease::where('milestone_id', $milestone->id)->where('kind', 'release')->whereIn('escrow_payment_id', $payments)->get();
        if ($parts->isEmpty() || $parts->count() < $payments->count() || $parts->contains('status', 'due')) {
            return;
        }
        $milestone->update(['status' => 'released', 'released_at' => now()]);
        app(RecordAuditEvent::class)->handle('milestones.released', $milestone, [], ['amount' => (int) $parts->sum('amount')]);
        $venture = $milestone->plan->venture;
        foreach (ReviewNotifications::founders($venture) as $founder) {
            app(Notifier::class)->send($founder, Category::Funding, 'R'.number_format((int) $parts->sum('amount'), 0, '.', ' ').' released for milestone '.$milestone->position,
                $milestone->title, '/ventures/'.$venture->slug.'/milestones', 'Open the milestones');
        }
    }

    public function released(EscrowPayment $payment, ?User $staff = null, ?string $note = null): void
    {
        // S15.2 Staff record the parts due under a milestone plan.
        if ($payment->milestone_plan_id !== null) {
            $due = $payment->releases()->where('kind', 'release')->where('status', 'due')->get();
            abort_if($due->isEmpty(), 422, 'Nothing is due for release on this payment: its next milestone has not been approved.');
            $due->each(fn (EscrowRelease $r) => $this->releaseDone($r, $staff, $note));

            return;
        }
        abort_unless(in_array($payment->status, ['funds_received', 'release_due'], true), 422, 'This payment cannot be released.');
        $payment->update(['status' => 'released', 'released_at' => now()]);
        $this->chargeSuccessFee($payment);
        app(RecordAuditEvent::class)->handle('escrow.released', $payment, [], ['by' => $staff === null ? 'partner' : 'staff']);
        app(Notifier::class)->send($payment->commitment->user, Category::Funding, 'Your investment was released to '.$payment->commitment->venture->name, 'The round is verified and your shares are on your portfolio.', '/investor/portfolio', 'Open portfolio');
    }

    /**
     * S13.1 TradeSafe deducts the success fee as the platform's agent fee when it pays the venture.
     * Other partners pay the venture in full, so the venture is invoiced for it.
     */
    private function chargeSuccessFee(EscrowPayment $payment): void
    {
        if ($payment->success_fee <= 0 || $payment->partner->driver === 'tradesafe' || $payment->success_fee_invoice_id !== null) {
            return;
        }
        $payment->update(['success_fee_invoice_id' => $this->invoiceSuccessFee($payment, $payment->success_fee, $payment->amount)]);
    }

    /** Invoices the venture for the success fee on an amount released to it; returns the invoice id. */
    private function invoiceSuccessFee(EscrowPayment $payment, int $fee, int $on): int
    {
        $venture = $payment->commitment->venture;
        $founder = User::find($venture->created_by) ?? throw new RuntimeException('The venture has no founder to invoice.');

        return app(Billing::class)->oneOff($founder, 'success', 'Success fee '.rtrim(rtrim((string) $payment->success_fee_percent, '0'), '.').'% on R'.number_format($on, 0, '.', ' ').' released to '.$venture->name.' ('.$payment->reference.')',
            $fee * 100, ['name' => $venture->legal_name ?? $venture->name, 'registration' => $venture->cipc_number])->id;
    }

    /** The investor withdrew: cancel an unpaid payment, or mark the money for refund. */
    public function withdrawn(Commitment $commitment): void
    {
        $payment = EscrowPayment::where('commitment_id', $commitment->id)->first();
        if ($payment === null) {
            return;
        }
        if (in_array($payment->status, ['awaiting_payment', 'setup_failed'], true)) {
            $payment->update(['status' => 'cancelled']);
        } elseif ($payment->status === 'funds_received') {
            $this->refundDue($payment, 'The investor withdrew before the round closed.');
        }
    }

    public function refundDue(EscrowPayment $payment, string $reason): void
    {
        abort_unless($payment->status === 'funds_received', 422, 'Only money in escrow can be refunded.');
        $payment->update(['status' => 'refund_due', 'note' => $reason]);
        app(RecordAuditEvent::class)->handle('escrow.refund_due', $payment, [], ['reason' => $reason]);
        foreach (User::role('admin')->get() as $admin) {
            app(Notifier::class)->send($admin, Category::Funding, 'Escrow refund due: '.$payment->reference, $reason, '/admin/escrow', 'Open escrow');
        }
    }

    /** Refunds are made in the partner's portal; staff record them here with the partner's reference. */
    public function refunded(EscrowPayment $payment, User $staff, string $note): void
    {
        // S15.3 Under a milestone plan staff record the refund of what was still in escrow.
        if ($payment->milestone_plan_id !== null && $payment->releases()->where('kind', 'refund')->where('status', 'due')->exists()) {
            $payment->releases()->where('kind', 'refund')->where('status', 'due')->get()->each(fn (EscrowRelease $r) => $this->releaseDone($r, $staff, $note));
            app(Notifier::class)->send($payment->commitment->user, Category::Funding, 'The rest of your escrow payment was refunded', $note, '/escrow/'.$payment->reference, 'See the payment');

            return;
        }
        abort_unless($payment->status === 'refund_due', 422, 'This payment is not due a refund.');
        $payment->update(['status' => 'refunded', 'refunded_at' => now(), 'note' => $note]);
        app(RecordAuditEvent::class)->handle('escrow.refunded', $payment, [], ['note' => $note, 'staff' => $staff->id]);
        app(Notifier::class)->send($payment->commitment->user, Category::Funding, 'Your escrow payment was refunded', $note, '/escrow/'.$payment->reference, 'See the payment');
    }
}
