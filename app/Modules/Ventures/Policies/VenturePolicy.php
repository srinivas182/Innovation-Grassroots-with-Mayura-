<?php

namespace App\Modules\Ventures\Policies;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Ventures\Enums\VentureKind;
use App\Modules\Ventures\Models\Venture;

class VenturePolicy
{
    /** Founders register market-ready ventures; team leads register team projects. */
    public function create(User $user, ?VentureKind $kind = null): bool
    {
        return match ($kind) {
            VentureKind::TeamProject => $this->leadsATeam($user),
            VentureKind::MarketReady => $user->hasRole(Role::Founder->value),
            null => $user->hasRole(Role::Founder->value) || $this->leadsATeam($user),
        };
    }

    /** Until investor access opens (S3), only founders and staff can see a venture's private pages. */
    public function view(User $user, Venture $venture): bool
    {
        return $venture->isFounder($user) || $user->hasAnyRole([Role::Moderator->value, Role::Admin->value]);
    }

    public function update(User $user, Venture $venture): bool
    {
        return $venture->isFounder($user);
    }

    private function leadsATeam(User $user): bool
    {
        return Team::whereHas('members', fn ($q) => $q->where('users.id', $user->id)->where('team_members.role', 'lead'))->exists();
    }
}
