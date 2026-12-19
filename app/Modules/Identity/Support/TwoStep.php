<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Ecosystem\Sponsors\Sponsors;
use App\Modules\Identity\Enums\Role;
use Illuminate\Support\Facades\DB;

/** Two-step login: required for roles that handle money, people or the platform; optional for others. */
final class TwoStep
{
    /** @return list<string> */
    public static function requiredRoles(): array
    {
        return [
            Role::Investor->value, Role::Mentor->value, Role::OrganisationAdmin->value,
            Role::CorporateAdmin->value, Role::Moderator->value, Role::Admin->value,
        ];
    }

    public static function isRequiredFor(User $user): bool
    {
        // S22.3 Staff of licensed partners see payments in the partner portal.
        // S23.2 Staff of sponsor organisations approve and pay for ambassador payouts.
        return $user->hasAnyRole(self::requiredRoles()) || DB::table('investment_partner_user')->where('user_id', $user->id)->exists()
            || Sponsors::isMember($user);
    }

    public static function appliesTo(User $user): bool
    {
        return $user->mobile_verified_at !== null && (self::isRequiredFor($user) || $user->two_step_enabled);
    }
}
