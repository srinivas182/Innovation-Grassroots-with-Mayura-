<?php

namespace App\Modules\Ventures\Policies;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Investing\Support\InvestorAccess;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Ventures\Enums\VentureKind;
use App\Modules\Ventures\Enums\VentureStatus;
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

    /** Founders and staff; verified member investors for ventures listed after due diligence. */
    public function view(User $user, Venture $venture): bool
    {
        if ($venture->isFounder($user) || $user->hasAnyRole([Role::Moderator->value, Role::Admin->value])) {
            return true;
        }

        // Investors: data rooms stay locked until verification passes, and only listed ventures are shown.
        return $user->hasRole(Role::Investor->value)
            && InvestorAccess::canOpenDataRooms($user)
            && $venture->status === VentureStatus::Live
            && $venture->pitch()->where('status', 'listed')->exists();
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
