<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Identity\Enums\Role;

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
        return $user->hasAnyRole(self::requiredRoles());
    }

    public static function appliesTo(User $user): bool
    {
        return $user->mobile_verified_at !== null && (self::isRequiredFor($user) || $user->two_step_enabled);
    }
}
