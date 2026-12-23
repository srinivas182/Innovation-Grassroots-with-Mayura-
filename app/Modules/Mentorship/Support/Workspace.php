<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MoneyRequest;
use App\Modules\Mentorship\Models\PlanMilestone;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamQuestion;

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

    /**
     * S41b Counts on the workspace tabs: what is waiting for this person on each.
     *
     * @return array<string, int>
     */
    public static function counts(Team $team, User $user): array
    {
        $mentor = self::isMentor($user, $team);
        $plan = PlanMilestone::where('team_id', $team->id);

        return array_filter([
            'plan' => $mentor ? (clone $plan)->where('status', 'review')->whereNotNull('team_signed_at')->whereNull('mentor_signed_at')->count()
                : (clone $plan)->where(fn ($q) => $q->whereNotNull('review_note')->orWhere(fn ($r) => $r->where('status', 'review')->whereNull('team_signed_at')))->where('status', '!=', 'done')->count(),
            'questions' => $mentor ? TeamQuestion::where('team_id', $team->id)->whereNull('answered_at')->count() : 0,
            'money' => MoneyRequest::where('team_id', $team->id)->where('status', $mentor ? 'requested' : 'paid')->count(),
        ]);
    }

    /**
     * S41b The header and tabs every workspace page shares.
     *
     * @return array<string, mixed>
     */
    public static function frame(Team $team, User $user): array
    {
        $mentorship = self::mentorship($team);

        return [
            'team' => ['slug' => $team->slug, 'name' => $team->name, 'stage' => $team->stage],
            'mentor' => $mentorship === null ? null : ['id' => $mentorship->mentor_id, 'name' => $mentorship->mentor->name],
            'role' => self::isMentor($user, $team) ? 'mentor' : ($team->isMember($user) ? 'member' : 'staff'),
            'members' => $team->members()->get(['users.id', 'name'])->map(fn (User $m): array => ['id' => $m->id, 'name' => $m->name]),
            'counts' => self::counts($team, $user),
        ];
    }
}
