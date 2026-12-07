<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Identity\Enums\Role;

/** The profile wizard's steps and the fields each one saves. */
final class ProfileSteps
{
    public const BASICS = 'basics';

    public const ROLE = 'role';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::BASICS, self::ROLE];
    }

    /**
     * Which role-specific fields step 2 shows, from the roles the person holds.
     *
     * @return list<string>
     */
    public static function roleFields(User $user): array
    {
        $fields = [];

        if ($user->hasAnyRole([Role::Student->value, Role::Founder->value])) {
            array_push($fields, 'interests', 'skills');
        }
        if ($user->hasRole(Role::Mentor->value)) {
            array_push($fields, 'expertise', 'sectors');
        }
        if ($user->hasAnyRole([Role::Investor->value, Role::IdeaBuyer->value])) {
            $fields[] = 'sectors';
        }
        if ($user->hasAnyRole([Role::OrganisationAdmin->value, Role::CorporateAdmin->value, Role::ServiceProvider->value])) {
            array_push($fields, 'organisation_type', 'organisation_name');
        }

        return array_values(array_unique($fields));
    }
}
