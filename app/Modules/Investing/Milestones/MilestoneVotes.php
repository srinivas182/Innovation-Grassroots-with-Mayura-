<?php

namespace App\Modules\Investing\Milestones;

use App\Models\User;
use App\Modules\Investing\Escrow\Escrow;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Escrow\EscrowRelease;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Support\ReviewNotifications;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * S15.3 Missed milestones (decision 4). Thirty days after a milestone's target date, if it has not
 * been approved or is not under review, investors vote for 14 days, weighted by their money still in
 * escrow: extend the date by 60 days, or refund what is left. No votes or a tie extends the first
 * time and refunds the second. A refund ends the plan; staff make it through the escrow partner.
 */
class MilestoneVotes
{
    public const GRACE_DAYS = 30;

    public const VOTE_DAYS = 14;

    public const EXTENSION_DAYS = 60;

    public function __construct(private readonly Escrow $escrow) {}

    /**
     * Payments still holding money under the plan, with what each still has in escrow.
     *
     * @return Collection<int, array{payment: EscrowPayment, user: User, held: int}>
     */
    public static function stakes(MilestonePlan $plan): Collection
    {
        return EscrowPayment::with('releases', 'commitment.user')->where('milestone_plan_id', $plan->id)->whereIn('status', ['partly_released', 'release_due'])->get()
            ->map(fn (EscrowPayment $p): array => ['payment' => $p, 'user' => $p->commitment->user, 'held' => $p->amount - (int) $p->releases->sum('amount')])
            ->filter(fn (array $s): bool => $s['held'] > 0)->values();
    }

    public static function ballot(Milestone $milestone): int
    {
        return $milestone->extended ? 2 : 1;
    }

    /** Opens votes on missed milestones whose grace has run out; returns how many opened. */
    public function openDue(): int
    {
        $opened = 0;
        $missed = Milestone::with('plan.venture')->whereIn('status', ['pending', 'rejected'])->where('position', '>', 1)->whereNotNull('due_on')
            ->whereDate('due_on', '<=', now()->subDays(self::GRACE_DAYS)->toDateString())->whereHas('plan', fn ($q) => $q->where('status', 'published'))->get();
        foreach ($missed as $milestone) {
            $stakes = self::stakes($milestone->plan);
            if ($stakes->isEmpty()) {
                continue;
            }
            $milestone->update(['status' => 'voting', 'vote_opened_at' => now(), 'vote_closes_at' => now()->addDays(self::VOTE_DAYS)->endOfDay(), 'vote_result' => null]);
            app(RecordAuditEvent::class)->handle('milestones.vote_opened', $milestone, [], ['ballot' => self::ballot($milestone), 'investors' => $stakes->count()]);
            $venture = $milestone->plan->venture;
            foreach ($stakes as $s) {
                app(Notifier::class)->send($s['user'], Category::Funding, 'Vote: '.$venture->name.' missed milestone '.$milestone->position,
                    'Extend the target date by '.self::EXTENSION_DAYS.' days, or refund the R'.number_format($s['held'], 0, '.', ' ').' still in escrow. Votes count by money in escrow; voting closes on '.$milestone->vote_closes_at?->toFormattedDateString().'.',
                    '/escrow/'.$s['payment']->reference, 'Vote', urgent: true);
            }
            foreach (ReviewNotifications::founders($venture) as $founder) {
                app(Notifier::class)->send($founder, Category::Funding, 'Your investors are voting on milestone '.$milestone->position,
                    'It is '.self::GRACE_DAYS.' days past its target date. They choose between a '.self::EXTENSION_DAYS.'-day extension and a refund of the money still in escrow.',
                    '/ventures/'.$venture->slug.'/milestones', 'Open the milestones', urgent: true);
            }
            $opened++;
        }

        return $opened;
    }

    public function vote(Milestone $milestone, User $investor, string $choice): void
    {
        if ($milestone->status !== 'voting' || now()->gt($milestone->vote_closes_at)) {
            throw ValidationException::withMessages(['vote' => 'This vote is not open.']);
        }
        // An investor with several payments under the plan votes once, with all their money in escrow.
        $weight = (int) self::stakes($milestone->plan)->filter(fn (array $s): bool => $s['user']->id === $investor->id)->sum('held');
        if ($weight === 0) {
            throw ValidationException::withMessages(['vote' => 'Only investors with money still in escrow under this plan vote.']);
        }
        MilestoneVote::updateOrCreate(['milestone_id' => $milestone->id, 'user_id' => $investor->id, 'ballot' => self::ballot($milestone)], ['choice' => $choice, 'weight' => $weight]);
        app(RecordAuditEvent::class)->handle('milestones.voted', $milestone, [], ['choice' => $choice, 'weight' => $weight]);
    }

    /** @return array{extend: int, refund: int, voters: int} */
    public static function tally(Milestone $milestone): array
    {
        $votes = MilestoneVote::where('milestone_id', $milestone->id)->where('ballot', self::ballot($milestone))->get();

        return ['extend' => (int) $votes->where('choice', 'extend')->sum('weight'), 'refund' => (int) $votes->where('choice', 'refund')->sum('weight'), 'voters' => $votes->count()];
    }

    /** Closes votes whose 14 days are over; returns how many closed. */
    public function closeDue(): int
    {
        $closed = 0;
        foreach (Milestone::with('plan.venture', 'plan.milestones')->where('status', 'voting')->where('vote_closes_at', '<', now())->get() as $milestone) {
            $t = self::tally($milestone);
            $result = match (true) {
                $t['extend'] > $t['refund'] => 'extend',
                $t['refund'] > $t['extend'] => 'refund',
                default => $milestone->extended ? 'refund' : 'extend',
            };
            $result === 'extend' ? $this->extend($milestone, $t) : $this->refund($milestone, $t);
            $closed++;
        }

        return $closed;
    }

    /** @param array{extend: int, refund: int, voters: int} $tally */
    private function extend(Milestone $milestone, array $tally): void
    {
        $due = ($milestone->due_on ?? now())->copy()->addDays(self::EXTENSION_DAYS);
        $milestone->update(['status' => 'pending', 'due_on' => $due, 'extended' => true, 'vote_result' => 'extend', 'at_risk_alerted_at' => null]);
        app(RecordAuditEvent::class)->handle('milestones.extended', $milestone, [], [...$tally, 'due_on' => $due->toDateString()]);
        $this->tell($milestone, 'Milestone '.$milestone->position.' of '.$milestone->plan->venture->name.' extended to '.$due->toFormattedDateString(),
            $this->summary($tally).' The money stays in escrow. If it is missed again, investors vote again and a tie then refunds.');
    }

    /** @param array{extend: int, refund: int, voters: int} $tally */
    private function refund(Milestone $milestone, array $tally): void
    {
        $plan = $milestone->plan;
        DB::transaction(function () use ($milestone, $plan, $tally): void {
            foreach (self::stakes($plan) as $s) {
                EscrowRelease::create(['escrow_payment_id' => $s['payment']->id, 'milestone_id' => $milestone->id, 'kind' => 'refund', 'status' => 'due', 'amount' => $s['held'],
                    'note' => 'Investors voted to refund after milestone '.$milestone->position.' was missed.']);
                $this->escrow->settlePayment($s['payment']);
                app(RecordAuditEvent::class)->handle('escrow.refund_due', $s['payment'], [], ['amount' => $s['held'], 'milestone' => $milestone->position]);
            }
            $plan->milestones->where('position', '>=', $milestone->position)->each(fn (Milestone $m) => $m->update(['status' => 'refunded']));
            $milestone->update(['vote_result' => 'refund']);
            $plan->update(['status' => 'ended', 'ended_at' => now(), 'end_reason' => 'Investors voted to refund after milestone '.$milestone->position.' was missed.']);
            app(RecordAuditEvent::class)->handle('milestones.refund_voted', $milestone, [], $tally);
        });
        $this->tell($milestone, 'Refund: '.$plan->venture->name.' missed milestone '.$milestone->position,
            $this->summary($tally).' The money still in escrow is being refunded through the escrow partner. Shares already released stay invested.');
        foreach (MilestoneReviews::staff() as $person) {
            app(Notifier::class)->send($person, Category::Funding, 'Escrow refunds due: '.$plan->venture->name, 'Investors voted to refund after milestone '.$milestone->position.'. Make the refunds in the partner\'s portal and record them.', '/admin/escrow?status=refund_due', 'Open escrow', urgent: true);
        }
    }

    /** @param array{extend: int, refund: int, voters: int} $t */
    private function summary(array $t): string
    {
        $r = fn (int $n): string => 'R'.number_format($n, 0, '.', ' ');

        return $t['voters'] === 0 ? 'Nobody voted.' : "Votes by money in escrow: extend {$r($t['extend'])}, refund {$r($t['refund'])}.";
    }

    private function tell(Milestone $milestone, string $title, string $body): void
    {
        $venture = $milestone->plan->venture;
        foreach (ReviewNotifications::founders($venture) as $founder) {
            app(Notifier::class)->send($founder, Category::Funding, $title, $body, '/ventures/'.$venture->slug.'/milestones', 'Open the milestones');
        }
        $payments = EscrowPayment::with('commitment.user')->where('milestone_plan_id', $milestone->milestone_plan_id)->whereIn('status', ['partly_released', 'release_due', 'refund_due'])->get();
        foreach ($payments as $p) {
            app(Notifier::class)->send($p->commitment->user, Category::Funding, $title, $body, '/escrow/'.$p->reference, 'See your payment');
        }
    }
}
