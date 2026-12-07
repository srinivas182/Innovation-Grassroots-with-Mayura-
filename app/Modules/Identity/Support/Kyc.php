<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Identity\Enums\Role;

/** Progressive identity checks: only roles that handle money or people need them. */
final class Kyc
{
    /** @return list<string> */
    public static function roles(): array
    {
        return [Role::Mentor->value, Role::Investor->value, Role::OrganisationAdmin->value, Role::CorporateAdmin->value];
    }

    public static function requiredFor(User $user): bool
    {
        return $user->hasAnyRole(self::roles());
    }
}
