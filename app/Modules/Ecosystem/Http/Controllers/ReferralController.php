<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Ecosystem\Support\Referrals;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Billing\Models\Coupon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** S8-D1 Everyone's referral link, rewards and leaderboard; staff review flagged referrals. */
class ReferralController extends Controller
{
    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        // QA E2E-45 A campus ambassador has one link: their chapter link, which credits both the chapter and them.
        $code = ReferralCode::where('user_id', $user->id)->whereNotNull('organisation_id')->first() ?? Referrals::personalCode($user);
        $referred = User::where('referred_by', $user->id);
        $verified = Referrals::verifiedCount($user);
        $couponId = DB::table('referral_rewards')->where('user_id', $user->id)->value('coupon_id');
        $coupon = $couponId === null ? null : Coupon::find($couponId);

        return Inertia::render('referrals/index', [
            'link' => url('/r/'.$code->code),
            'counts' => [
                'signedUp' => (clone $referred)->count(),
                'verified' => $verified,
                'waiting' => (clone $referred)->whereNull('mobile_verified_at')->whereNull('referral_flag')->count(),
                'flagged' => (clone $referred)->whereNotNull('referral_flag')->count(),
            ],
            'points' => $verified * Referrals::POINTS_PER_VERIFIED,
            'badges' => Referrals::badges($verified),
            'alumni' => Referrals::isAlumni($user),
            'reward' => ['at' => Referrals::REWARD_AT, 'coupon' => $coupon === null ? null : ['code' => $coupon->code, 'used' => $coupon->redemptions >= (int) $coupon->max_redemptions, 'expires' => $coupon->expires_at?->format('j M Y')]],
            'leaderboard' => Referrals::leaderboard(),
        ]);
    }

    public function admin(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/referrals', [
            'flagged' => User::whereNotNull('referral_flag')->with('referrer:id,name')->latest('id')->limit(200)->get(['id', 'name', 'referred_by', 'referral_flag', 'created_at', 'mobile_verified_at'])
                ->map(fn (User $u): array => [
                    'id' => $u->id, 'name' => $u->name, 'referrer' => $u->referrer->name ?? null, 'reason' => $u->referral_flag,
                    'joined' => $u->created_at?->format('j M Y'), 'verified' => $u->mobile_verified_at !== null,
                ])->values(),
        ]);
    }

    /** Staff clear a flag after checking; the referral then counts. */
    public function clear(Request $request, User $person): RedirectResponse
    {
        Gate::authorize('staff');
        abort_if($person->referral_flag === null, 404);
        $before = ['referral_flag' => $person->referral_flag];
        $person->forceFill(['referral_flag' => null, 'referral_reviewed_at' => now()])->save();
        app(RecordAuditEvent::class)->handle('referral.flag_cleared', $person, $before, ['referral_flag' => null]);
        if ($person->referrer !== null) {
            Referrals::checkReward($person->referrer);
        }

        return back()->with('status', 'flag-cleared');
    }
}
