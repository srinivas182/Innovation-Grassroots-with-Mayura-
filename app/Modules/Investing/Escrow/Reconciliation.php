<?php

namespace App\Modules\Investing\Escrow;

use App\Models\User;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Throwable;

/**
 * S13.3 Asks each API escrow partner about every payment that is still open or released in the last
 * 30 days. Changes the partner reports are applied as usual (sync); anything the platform cannot
 * explain is flagged for staff rather than changed: money the platform thinks is held that the
 * partner does not, or money the partner holds that the platform thinks was refunded or cancelled.
 */
class Reconciliation
{
    public const OPEN = ['awaiting_payment', 'funds_received', 'release_due', 'partly_released', 'refund_due'];

    public function __construct(private readonly Escrow $escrow) {}

    /** @return array{checked: int, flagged: int, failed: int, error: string|null} */
    public function run(): array
    {
        $payments = EscrowPayment::with('partner', 'commitment.venture', 'commitment.user')
            ->whereHas('partner', fn ($q) => $q->where('driver', '!=', 'manual'))->whereNotNull('external_id')
            ->where(fn ($q) => $q->whereIn('status', self::OPEN)->orWhere(fn ($q) => $q->whereIn('status', ['released', 'refunded', 'cancelled'])->where('updated_at', '>=', now()->subDays(30))))
            ->get();
        $counts = ['checked' => 0, 'flagged' => 0, 'failed' => 0, 'error' => null];
        $newlyFlagged = [];
        foreach ($payments as $payment) {
            try {
                $partnerSays = $this->escrow->driver($payment->partner)->status($payment);
            } catch (Throwable $e) {
                $counts['failed']++;
                $counts['error'] ??= $payment->reference.': '.$e->getMessage();

                continue;
            }
            $counts['checked']++;
            $before = $payment->status;
            // Normal progress the partner reports is applied.
            if (($partnerSays === 'funds_received' && $before === 'awaiting_payment') || ($partnerSays === 'released' && $payment->milestone_plan_id === null && in_array($before, ['funds_received', 'release_due'], true))) {
                $this->escrow->sync($payment);
                $payment->refresh();
            }
            $mismatch = $this->mismatch($payment->status, $partnerSays, (string) $payment->partner_state);
            if ($mismatch !== null && $payment->mismatch === null) {
                $newlyFlagged[] = $payment->reference.': '.$mismatch;
            }
            $payment->update(['reconciled_at' => now(), 'mismatch' => $mismatch]);
            $counts['flagged'] += $mismatch === null ? 0 : 1;
        }
        if ($newlyFlagged !== []) {
            foreach (User::role('admin')->get() as $admin) {
                app(Notifier::class)->send($admin, Category::Funding, count($newlyFlagged).' escrow payment(s) do not match the partner', implode("\n", array_slice($newlyFlagged, 0, 5)), '/admin/escrow', 'Open escrow', urgent: true);
            }
        }

        return $counts;
    }

    /** Null when the platform and the partner agree. */
    public function mismatch(string $ours, ?string $partnerSays, string $partnerState): ?string
    {
        $expected = match ($ours) {
            'awaiting_payment' => ['awaiting_payment'],
            'funds_received', 'release_due', 'refund_due' => ['funds_received'],
            // S15.2 Between milestones the partner still holds the rest; after the last part it may report released.
            'partly_released' => ['funds_received', 'released'],
            'released' => ['released'],
            'refunded', 'cancelled' => [null, 'awaiting_payment'],
            default => [$partnerSays],
        };

        return in_array($partnerSays, $expected, true) ? null
            : 'We have "'.(EscrowPayment::STATUSES[$ours] ?? $ours).'"; the partner reports '.($partnerState !== '' ? $partnerState : 'an unknown state').'.';
    }
}
