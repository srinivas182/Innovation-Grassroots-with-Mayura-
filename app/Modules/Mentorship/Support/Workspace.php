<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;

/** Who may use a team's workspace: its members, its active mentor and staff. */
final class Workspace
{
    public static function canView(User $user, Team $team): bool
    {
        return $team->isMember($user) || self::isMentor($user, $team) || $user->can('staff');
    }

    public static function isMentor(User $user, Team $team): bool
    {
        return $team->activeMentorship()?->mentor_id === $user->id;
    }

    /** Members and the mentor take part; staff only look. */
    public static function canTakePart(User $user, Team $team): bool
    {
        return $team->isMember($user) || self::isMentor($user, $team);
    }

    public static function mentorship(Team $team): ?Mentorship
    {
        return $team->activeMentorship();
    }
}
