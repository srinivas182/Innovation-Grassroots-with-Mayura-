<?php

namespace App\Modules\Investing\Escrow;

use App\Models\User;
use App\Modules\Investing\Escrow\Drivers\EscrowDriver;
use App\Modules\Investing\Escrow\Drivers\ManualEscrow;
use App\Modules\Investing\Escrow\Drivers\TradeSafeEscrow;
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
        ]);
        $this->setUp($payment);

        return $payment;
    }

    /** Sets the payment up with the partner; on failure staff see why and can retry. */
    public function setUp(EscrowPayment $payment): bool
    {
        try {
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
        } elseif ($status === 'released' && in_array($payment->status, ['funds_received', 'release_due'], true)) {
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
            try {
                $done = $this->driver($payment->partner)->release($payment);
            } catch (Throwable $e) {
                $payment->update(['status' => 'release_due', 'note' => 'Automatic release failed: '.Str::limit($e->getMessage(), 800)]);

                continue;
            }
            $done ? $this->released($payment) : $payment->update(['status' => 'release_due']);
        }
    }

    public function released(EscrowPayment $payment, ?User $staff = null): void
    {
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
        $venture = $payment->commitment->venture;
        $founder = User::find($venture->created_by) ?? throw new \RuntimeException('The venture has no founder to invoice.');
        $invoice = app(Billing::class)->oneOff($founder, 'success', 'Success fee '.rtrim(rtrim((string) $payment->success_fee_percent, '0'), '.').'% on R'.number_format($payment->amount, 0, '.', ' ').' raised by '.$venture->name.' ('.$payment->reference.')',
            $payment->success_fee * 100, ['name' => $venture->legal_name ?? $venture->name, 'registration' => $venture->cipc_number]);
        $payment->update(['success_fee_invoice_id' => $invoice->id]);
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
        abort_unless($payment->status === 'refund_due', 422, 'This payment is not due a refund.');
        $payment->update(['status' => 'refunded', 'refunded_at' => now(), 'note' => $note]);
        app(RecordAuditEvent::class)->handle('escrow.refunded', $payment, [], ['note' => $note, 'staff' => $staff->id]);
        app(Notifier::class)->send($payment->commitment->user, Category::Funding, 'Your escrow payment was refunded', $note, '/escrow/'.$payment->reference, 'See the payment');
    }
}
