<?php

namespace App\Modules\Ecosystem\Rewards;

use App\Models\User;
use App\Modules\Ecosystem\Models\Event;
use App\Modules\Ecosystem\Models\EventRegistration;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Ecosystem\Support\ChapterStats;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
     * @return array{signups: int, courses: int, events: int, points: int}
     */
    public static function monthPoints(Organisation $chapter, int $userId, Carbon $start, Carbon $end): array
    {
        $referred = User::where('referred_by', $userId)->where('referred_organisation_id', $chapter->id)->whereNull('referral_flag');
        $ids = (clone $referred)->pluck('id');
        $signups = (clone $referred)->whereBetween('mobile_verified_at', [$start, $end])->count();
        $courses = Enrollment::whereIn('user_id', $ids)->whereBetween('completed_at', [$start, $end])->count();
        $events = EventRegistration::whereIn('user_id', $ids)->whereBetween('attended_at', [$start, $end])
            ->whereIn('event_id', Event::where('organisation_id', $chapter->id)->select('id'))->count();
        $p = ChapterStats::POINTS;

        return ['signups' => $signups, 'courses' => $courses, 'events' => $events, 'points' => $signups * $p['signup'] + $courses * $p['course'] + $events * $p['event']];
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
        abort_unless($run->status === 'draft', 409);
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
