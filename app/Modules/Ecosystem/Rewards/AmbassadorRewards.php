<?php

namespace App\Modules\Ecosystem\Rewards;

use App\Models\User;
use App\Modules\Ecosystem\Models\Event;
use App\Modules\Ecosystem\Models\EventRegistration;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Ecosystem\Rewards\Escrow\PayoutEscrows;
use App\Modules\Ecosystem\Rewards\Escrow\TradeSafePayoutEscrow;
use App\Modules\Ecosystem\Sponsors\Sponsors;
use App\Modules\Ecosystem\Support\ChapterStats;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * S22.4 Turns ambassadors' verified points into sponsor-funded payouts (decision 2): rand per point, capped per month,
 * approved by staff, sent as airtime or data through the payout provider, or paid by the sponsor by EFT.
 */
class AmbassadorRewards
{
    public static function settings(Organisation $chapter): ChapterReward
    {
        return ChapterReward::firstOrNew(['organisation_id' => $chapter->id], ['enabled' => false, 'cents_per_point' => 200, 'monthly_cap' => 500, 'default_method' => 'airtime']);
    }

    /**
     * Points one ambassador earned in a month: verified sign-ups that month, courses their sign-ups finished that month,
     * and chapter events their sign-ups attended that month. Flagged referrals never count.
     *
     * @return array{signups: int, courses: int, events: int, entries: int, points: int}
     */
    public static function monthPoints(Organisation $chapter, int $userId, Carbon $start, Carbon $end): array
    {
        $referred = User::where('referred_by', $userId)->where('referred_organisation_id', $chapter->id)->whereNull('referral_flag');
        $ids = (clone $referred)->pluck('id');
        $signups = (clone $referred)->whereBetween('mobile_verified_at', [$start, $end])->count();
        $courses = Enrollment::whereIn('user_id', $ids)->whereBetween('completed_at', [$start, $end])->count();
        $events = EventRegistration::whereIn('user_id', $ids)->whereBetween('attended_at', [$start, $end])
            ->whereIn('event_id', Event::where('organisation_id', $chapter->id)->select('id'))->count();
        $entries = ChapterStats::entries($ids, $start, $end);
        $p = ChapterStats::POINTS;

        return ['signups' => $signups, 'courses' => $courses, 'events' => $events, 'entries' => $entries,
            'points' => $signups * $p['signup'] + $courses * $p['course'] + $events * $p['event'] + $entries * $p['entry']];
    }

    /** @return array{0: int, 1: bool} rand amount and whether the cap applied */
    public static function amount(int $points, ChapterReward $settings): array
    {
        $raw = intdiv($points * $settings->cents_per_point, 100);

        return [min($raw, $settings->monthly_cap), $raw > $settings->monthly_cap];
    }

    /** Builds the draft run for a chapter and month (Y-m). Returns null when rewards are off or the run exists. */
    public static function buildRun(Organisation $chapter, string $month): ?PayoutRun
    {
        $settings = self::settings($chapter);
        if (! $settings->exists || ! $settings->enabled || PayoutRun::where('organisation_id', $chapter->id)->where('month', $month)->exists()) {
            return null;
        }
        $start = Carbon::createFromFormat('Y-m-d', $month.'-01', 'Africa/Johannesburg')?->startOfMonth();
        abort_if($start === null, 422);
        $end = $start->copy()->endOfMonth();

        return DB::transaction(function () use ($chapter, $month, $settings, $start, $end): PayoutRun {
            $sponsor = $settings->sponsor;
            $run = PayoutRun::create(['organisation_id' => $chapter->id, 'sponsor_organisation_id' => $sponsor?->id, 'month' => $month, 'status' => 'draft',
                'sponsor_name' => $sponsor !== null ? $sponsor->name : $settings->sponsor_name, 'cents_per_point' => $settings->cents_per_point, 'monthly_cap' => $settings->monthly_cap]);
            $total = 0;
            foreach (ReferralCode::where('organisation_id', $chapter->id)->get() as $code) {
                $m = self::monthPoints($chapter, $code->user_id, $start, $end);
                if ($m['points'] === 0) {
                    continue;
                }
                [$amount, $capped] = self::amount($m['points'], $settings);
                $detail = PayoutDetail::where('user_id', $code->user_id)->first();
                $method = $detail !== null ? $detail->method : $settings->default_method;
                // S23.2 A linked sponsor sees names, so only ambassadors who agreed to that can be paid by it.
                $agreed = $sponsor === null || $detail?->share_with_sponsor_at !== null;
                $run->lines()->create($m + ['user_id' => $code->user_id, 'amount' => $amount, 'capped' => $capped, 'method' => $method,
                    'status' => $agreed ? 'pending' : 'held', 'note' => $agreed ? null : 'Has not agreed to share their name and results with the sponsor.']);
                $total += $amount;
            }
            $run->update(['total' => $total]);
            app(RecordAuditEvent::class)->handle('ambassador_payouts.run_built', $run, [], ['month' => $month, 'total' => $total]);

            return $run;
        });
    }

    /** Staff approve: airtime and data are sent now; EFT lines wait for the sponsor's payment. Held lines are skipped. */
    public static function approve(PayoutRun $run, User $staff): void
    {
        abort_unless(in_array($run->status, ['draft', 'awaiting_sponsor'], true), 409);
        $driver = app(PayoutDriver::class);
        foreach ($run->lines()->with('user')->where('status', 'pending')->get() as $line) {
            if ($line->amount === 0) {
                $line->update(['status' => 'paid', 'note' => 'Nothing to pay this month.', 'paid_at' => now()]);

                continue;
            }
            if ($line->method === 'eft') {
                $hasBank = PayoutDetail::where('user_id', $line->user_id)->first()?->maskedAccount() !== null;
                $line->update(['status' => $hasBank ? 'awaiting_eft' : 'held', 'note' => $hasBank ? null : 'Add bank details first.']);

                continue;
            }
            try {
                abort_if($line->user->mobile === null || $line->user->mobile_verified_at === null, 422, 'No verified mobile number.');
                $reference = $driver->send((string) $line->user->mobile, $line->amount, $line->method, 'GE-AMB-'.$line->id);
                $line->update(['status' => 'sent', 'reference' => $reference, 'paid_at' => now()]);
                app(Notifier::class)->send($line->user, Category::Account, 'Your ambassador reward: R'.$line->amount.' '.($line->method === 'data' ? 'data' : 'airtime'),
                    'For '.$line->points.' points in '.$run->label().'. Thank you from '.($run->sponsor_name ?? $run->organisation->name).'.',
                    '/organisations/'.$run->organisation->slug.'/chapter', 'See your statement');
            } catch (Throwable $e) {
                $line->update(['status' => 'failed', 'note' => mb_strimwidth($e->getMessage(), 0, 480, '…')]);
            }
        }
        $run->update(['status' => 'approved', 'approved_by' => $staff->id, 'approved_at' => now()]);
        self::completeIfDone($run);
        app(RecordAuditEvent::class)->handle('ambassador_payouts.approved', $run, [], ['total' => $run->total]);
    }

    /**
     * S23.3 Staff have checked a sponsor's run (first key). Through escrow every paid line needs bank details; lines
     * without them are held now, before the sponsor sees the total. Auto-approval sends it straight on.
     */
    public static function check(PayoutRun $run, User $staff): void
    {
        abort_unless($run->status === 'draft' && $run->sponsor !== null, 409);
        $escrow = PayoutEscrows::driver();
        if ($escrow !== null) {
            foreach ($run->lines()->with('user')->where('status', 'pending')->where('amount', '>', 0)->get() as $line) {
                $bank = PayoutDetail::where('user_id', $line->user_id)->first()?->bank;
                $problem = match (true) {
                    blank($bank['account'] ?? null) => 'Escrow pays by bank transfer: the ambassador must add bank details.',
                    $escrow instanceof TradeSafePayoutEscrow && TradeSafePayoutEscrow::bankCode((string) ($bank['bank'] ?? '')) === null => 'The escrow partner does not pay into '.($bank['bank'] ?? 'this bank').'.',
                    default => null,
                };
                $line->update($problem === null ? ['method' => 'eft'] : ['status' => 'held', 'note' => $problem]);
            }
        }
        $payable = (int) $run->lines()->where('status', 'pending')->sum('amount');
        $run->update(['status' => 'awaiting_sponsor', 'funding' => $escrow !== null ? 'escrow' : 'direct', 'checked_by' => $staff->id, 'checked_at' => now(),
            'total' => $payable, 'escrow_reference' => 'GE-AMB-'.str_pad((string) $run->id, 6, '0', STR_PAD_LEFT), 'declined_reason' => null]);
        app(RecordAuditEvent::class)->handle('ambassador_payouts.checked', $run, [], ['total' => $payable, 'funding' => $run->funding]);

        $sponsor = $run->sponsor;
        if (Sponsors::profile($sponsor)->auto_approve) {
            try {
                self::sponsorApprove($run->fresh() ?? $run, $staff, auto: true);

                return;
            } catch (ValidationException) {
                // The escrow could not be set up: the sponsor approves by hand once it can.
            }
        }
        foreach ($sponsor->members()->wherePivot('role', 'admin')->get() as $admin) {
            app(Notifier::class)->send($admin, Category::Funding, 'Approve '.$run->organisation->name.'\'s ambassador rewards for '.$run->label(),
                'R'.$payable.' for '.($n = $run->lines()->where('status', 'pending')->count()).' '.str('ambassador')->plural($n).', checked by our team.', '/sponsor?o='.$sponsor->slug, 'Review and approve');
        }
    }

    /** S23.3 The sponsor's key: approve (or auto-approval). Escrow runs then ask for one payment; direct runs are paid as before. */
    public static function sponsorApprove(PayoutRun $run, User $by, bool $auto = false): void
    {
        abort_unless($run->status === 'awaiting_sponsor', 409);
        $run->update(['sponsor_approved_by' => $auto ? null : $by->id, 'sponsor_approved_at' => now(), 'auto_approved' => $auto]);
        app(RecordAuditEvent::class)->handle('ambassador_payouts.sponsor_approved', $run, [], ['auto' => $auto, 'total' => $run->total]);
        if ($run->funding !== 'escrow') {
            self::approve($run, User::find($run->checked_by) ?? $by);

            return;
        }
        $escrow = PayoutEscrows::driver();
        abort_if($escrow === null, 409, 'No escrow partner is switched on for payouts.');
        if ($run->total === 0) {
            $run->update(['status' => 'completed']);

            return;
        }
        try {
            $opened = $escrow->open($run, $by);
        } catch (Throwable $e) {
            $run->update(['sponsor_approved_by' => null, 'sponsor_approved_at' => null, 'auto_approved' => false]);
            report($e);
            throw ValidationException::withMessages(['run' => 'The escrow partner could not set up the payment: '.mb_strimwidth($e->getMessage(), 0, 200, '…').' Our team has been told; try again later.']);
        }
        $run->update(['status' => 'awaiting_funds', 'escrow_partner_id' => PayoutEscrows::partner()?->id, 'escrow_external_id' => $opened['external_id'],
            'checkout_url' => $opened['checkout_url']]);
        $sponsor = $run->sponsor;
        foreach ($sponsor->members()->wherePivot('role', 'admin')->get() as $admin) {
            app(Notifier::class)->send($admin, Category::Funding, 'Pay R'.$run->total.' into escrow for '.$run->organisation->name.'\'s ambassadors',
                'One payment for '.$run->label().' to '.$escrow->name().', reference '.$run->escrow_reference.'. The ambassadors are paid after our team confirms.',
                '/sponsor?o='.$sponsor->slug, 'Pay into escrow');
        }
        self::tellStaff($sponsor->name.' approved '.$run->organisation->name.'\'s run for '.$run->label(), 'Waiting for its payment into escrow.', $run);
    }

    public static function decline(PayoutRun $run, User $by, string $reason): void
    {
        abort_unless($run->status === 'awaiting_sponsor', 409);
        $run->update(['status' => 'sponsor_declined', 'declined_reason' => $reason]);
        app(RecordAuditEvent::class)->handle('ambassador_payouts.sponsor_declined', $run, [], ['by' => $by->id]);
        self::tellStaff(($run->sponsor !== null ? $run->sponsor->name : 'The sponsor').' declined '.$run->organisation->name.'\'s run for '.$run->label(), $reason, $run);
    }

    /** Staff reopen a declined run to change it and check it again. */
    public static function reopen(PayoutRun $run, User $staff): void
    {
        abort_unless($run->status === 'sponsor_declined', 409);
        $run->update(['status' => 'draft', 'checked_by' => null, 'checked_at' => null, 'sponsor_approved_by' => null, 'sponsor_approved_at' => null, 'auto_approved' => false]);
        $run->update(['total' => (int) $run->lines()->sum('amount')]);
        app(RecordAuditEvent::class)->handle('ambassador_payouts.reopened', $run, [], ['by' => $staff->id]);
    }

    /** Asks the escrow partner whether the sponsor's payment arrived. */
    public static function refreshPayment(PayoutRun $run): string
    {
        if ($run->status !== 'awaiting_funds') {
            return $run->status;
        }
        $state = PayoutEscrows::driver()?->status($run);
        if ($state === 'funded' || $state === 'released') {
            $run->update(['status' => 'funded', 'funded_at' => now()]);
            app(RecordAuditEvent::class)->handle('ambassador_payouts.funded', $run, [], ['total' => $run->total]);
            self::tellStaff(($run->sponsor !== null ? $run->sponsor->name : 'The sponsor').' paid R'.$run->total.' into escrow', 'Release '.$run->organisation->name.'\'s run for '.$run->label().' to the ambassadors.', $run);
        }

        return $run->status;
    }

    /** Staff confirm: the escrow partner pays every pending line, and the ambassadors are told. */
    public static function release(PayoutRun $run, User $staff): void
    {
        abort_unless($run->status === 'funded', 409);
        $escrow = PayoutEscrows::driver();
        abort_if($escrow === null, 409, 'No escrow partner is switched on for payouts.');
        $escrow->release($run);
        foreach ($run->lines()->with('user')->where('status', 'pending')->get() as $line) {
            $line->update(['status' => 'paid', 'reference' => $run->escrow_reference, 'paid_at' => now()]);
            app(Notifier::class)->send($line->user, Category::Account, 'Your ambassador reward: R'.$line->amount.' paid',
                'For '.$line->points.' points in '.$run->label().', paid to your bank account by '.$escrow->name().'. Thank you from '.($run->sponsor_name ?? $run->organisation->name).'.',
                '/organisations/'.$run->organisation->slug.'/chapter', 'See your statement');
        }
        $run->update(['status' => 'completed', 'released_by' => $staff->id, 'released_at' => now()]);
        app(RecordAuditEvent::class)->handle('ambassador_payouts.released', $run, [], ['total' => $run->total]);
    }

    private static function tellStaff(string $title, string $body, PayoutRun $run): void
    {
        foreach (User::role('admin')->get() as $admin) {
            app(Notifier::class)->send($admin, Category::Funding, $title, $body, '/admin/ambassador-payouts?run='.$run->id, 'Open the run');
        }
    }

    public static function markPaid(PayoutLine $line, string $reference, User $staff): void
    {
        abort_unless(in_array($line->status, ['awaiting_eft', 'failed'], true), 409);
        $line->update(['status' => 'paid', 'reference' => $reference, 'paid_at' => now()]);
        app(RecordAuditEvent::class)->handle('ambassador_payouts.line_paid', $line->run, [], ['line' => $line->id, 'by' => $staff->id]);
        self::completeIfDone($line->run);
    }

    private static function completeIfDone(PayoutRun $run): void
    {
        if (! $run->lines()->whereIn('status', ['pending', 'awaiting_eft', 'failed'])->exists()) {
            $run->update(['status' => 'completed']);
        }
    }
}
