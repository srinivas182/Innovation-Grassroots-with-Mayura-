<?php

namespace App\Modules\Ecosystem\Policies;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;

/**
 * Who may manage an organisation's profile. Extended by Team D in Sprint 3.
 */
class OrganisationPolicy
{
    public function update(User $user, Organisation $organisation): bool
    {
        return $user->hasRole('admin')
            || $organisation->members()->whereKey($user->id)->wherePivot('role', 'admin')->exists();
    }
}
