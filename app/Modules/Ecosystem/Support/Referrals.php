<?php

namespace App\Modules\Ecosystem\Support;

use App\Models\User;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Investing\Models\VentureExit;
use App\Modules\Platform\Billing\Models\Coupon;
use App\Modules\Platform\Billing\Models\Plan;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * S8-D1 Referral links for everyone. Points, badges and the coupon count only people who
 * verified their mobile number and whose referral was not flagged (decision 3).
 */
class Referrals
{
    public const POINTS_PER_VERIFIED = 10;

    /** Decision 3: one free month of a monthly plan once five referred people are verified. */
    public const REWARD_AT = 5;

    /** Sign-ups through one link from one network address in a day before the next ones are flagged. */
    public const SAME_ADDRESS_PER_DAY = 2;

    // QA E2E-49 The same badge name as on the dashboard and chapter page.
    public const BADGES = [['First sign-up', 1], ['Connector: 5 verified', 5], ['Champion: 25 verified', 25]];

    public static function personalCode(User $user): ReferralCode
    {
        return ReferralCode::firstOrCreate(['user_id' => $user->id, 'organisation_id' => null], ['code' => Str::lower(Str::random(8))]);
    }

    /** Credits a new account to whoever's link was used, with the fraud checks. */
    public static function credit(User $user, ?string $code, ?string $ip): void
    {
        $referral = $code === null ? null : ReferralCode::with('user')->where('code', $code)->first();
        if ($referral === null || $referral->user_id === $user->id) {
            return;
        }
        $flag = null;
        $referrer = $referral->user;
        if ($referrer->mobile !== null && $referrer->mobile === $user->mobile) {
            $flag = 'Same mobile number as the person who referred them';
        } elseif ($ip !== null && User::where('referred_by', $referrer->id)->where('referral_ip', $ip)->where('created_at', '>=', now()->subDay())->count() >= self::SAME_ADDRESS_PER_DAY) {
            $flag = 'Several sign-ups through this link from one network address in a day';
        }
        $user->forceFill(['referred_by' => $referrer->id, 'referred_organisation_id' => $referral->organisation_id, 'referral_ip' => $ip, 'referral_flag' => $flag])->save();
        $referral->organisation?->members()->syncWithoutDetaching([$user->id => ['role' => 'member']]);
        self::checkReward($referrer);
    }

    public static function verifiedCount(User $user): int
    {
        return User::where('referred_by', $user->id)->whereNotNull('mobile_verified_at')->whereNull('referral_flag')->count();
    }

    /** Issues the coupon once the fifth referred person is verified. Safe to call often. */
    public static function checkReward(User $referrer): void
    {
        if (self::verifiedCount($referrer) < self::REWARD_AT || DB::table('referral_rewards')->where(['user_id' => $referrer->id, 'milestone' => self::REWARD_AT])->exists()) {
            return;
        }
        $coupon = Coupon::create([
            'code' => 'REF-'.Str::upper(Str::random(8)), 'description' => 'Referral reward: one free month for '.$referrer->name,
            'percent_off' => 100, 'plan_keys' => Plan::where('interval', 'month')->where('active', true)->pluck('key')->values()->all(),
            'max_redemptions' => 1, 'expires_at' => now()->addMonths(6), 'active' => true,
        ]);
        DB::table('referral_rewards')->insert(['user_id' => $referrer->id, 'milestone' => self::REWARD_AT, 'coupon_id' => $coupon->id, 'created_at' => now(), 'updated_at' => now()]);
        app(Notifier::class)->send($referrer, Category::Account, 'Five people you invited are verified: a free month is yours',
            'Use code '.$coupon->code.' at checkout for one month of any monthly plan. It expires in six months.', '/referrals', 'See your referrals');
    }

    /** @return list<string> */
    public static function badges(int $verified): array
    {
        return array_values(array_map(fn (array $b): string => $b[0], array_filter(self::BADGES, fn (array $b): bool => $verified >= $b[1])));
    }

    /**
     * This month's top referrers, by verified people. First name and initial only.
     *
     * @return list<array{name: string, verified: int, points: int}>
     */
    public static function leaderboard(int $limit = 10): array
    {
        $totals = DB::table('users')->whereNotNull('referred_by')->whereNotNull('mobile_verified_at')->whereNull('referral_flag')
            // QA E2E-46 Counted by when people verified (as the chapter's monthly points are), not when they signed up.
            ->where('mobile_verified_at', '>=', now('Africa/Johannesburg')->startOfMonth())
            ->groupBy('referred_by')->orderByRaw('count(*) desc')->limit($limit)->pluck(DB::raw('count(*)'), 'referred_by');
        $names = User::whereIn('id', $totals->keys())->pluck('name', 'id');
        $rows = [];
        foreach ($totals as $id => $total) {
            $parts = preg_split('/\s+/', trim((string) ($names[$id] ?? 'Member'))) ?: ['Member'];
            $short = $parts[0].(count($parts) > 1 ? ' '.mb_substr((string) end($parts), 0, 1).'.' : '');
            $rows[] = ['name' => $short, 'verified' => (int) $total, 'points' => (int) $total * self::POINTS_PER_VERIFIED];
        }

        return $rows;
    }

    /** S8-D1 Alumni: founders of a venture whose exit our team confirmed. */
    public static function isAlumni(User $user): bool
    {
        $ventures = Venture::where('created_by', $user->id)
            ->orWhereIn('team_id', DB::table('team_members')->where('user_id', $user->id)->select('team_id'))->select('id');

        return VentureExit::where('status', 'checked')->whereIn('venture_id', $ventures)->exists();
    }
}
