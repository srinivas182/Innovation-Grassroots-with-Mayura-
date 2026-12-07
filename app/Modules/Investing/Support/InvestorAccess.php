<?php

namespace App\Modules\Investing\Support;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Investing\Models\InvestorProfile;

/** What an investor may open. Data rooms stay locked until verification passes. */
final class InvestorAccess
{
    public static function profile(User $user): ?InvestorProfile
    {
        return InvestorProfile::where('user_id', $user->id)->first();
    }

    public static function isVerified(User $user): bool
    {
        $profile = self::profile($user);

        return $user->hasRole(Role::Investor->value) && $user->verified_at !== null && $profile?->onboarded_at !== null;
    }

    /** Data rooms and due-diligence reports: verified investors on the member plan. */
    public static function canOpenDataRooms(User $user): bool
    {
        return self::isVerified($user) && (self::profile($user)?->isMember() ?? false);
    }

    /** Short reason shown when something is locked. */
    public static function lockedReason(User $user): ?string
    {
        $profile = self::profile($user);

        // The first arm catches a missing profile, so later arms can use it directly.
        return match (true) {
            $profile?->onboarded_at === null => 'Finish investor onboarding first.',
            $user->verified_at === null => 'Your identity check must be approved first.',
            ! $profile->isMember() => 'Data rooms are included in the member plan.',
            default => null,
        };
    }
}
