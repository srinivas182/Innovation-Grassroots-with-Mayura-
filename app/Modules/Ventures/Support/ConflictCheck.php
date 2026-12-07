<?php

namespace App\Modules\Ventures\Support;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Platform\Models\ConflictDeclaration;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Support\Facades\DB;

/** Is a person conflicted with a venture? Used by reviewers, mentors and staff. */
final class ConflictCheck
{
    /** @return list<string> Reasons; empty when there is no conflict. */
    public static function reasons(User $user, Venture $venture): array
    {
        $reasons = [];
        if ($venture->created_by === $user->id) {
            $reasons[] = 'You created this venture.';
        }
        if ($venture->team_id !== null && DB::table('team_members')->where('team_id', $venture->team_id)->where('user_id', $user->id)->exists()) {
            $reasons[] = 'You are a member of the team.';
        }
        if ($venture->team_id !== null && Mentorship::where('team_id', $venture->team_id)->where('mentor_id', $user->id)->exists()) {
            $reasons[] = 'You mentor (or mentored) the team.';
        }

        $declared = ConflictDeclaration::active()->where('user_id', $user->id)->where(function ($q) use ($venture): void {
            $q->where(fn ($v) => $v->where('subject_type', 'venture')->where(fn ($m) => $m->where('subject_id', $venture->id)->orWhereRaw('lower(subject_label) = ?', [mb_strtolower($venture->name)])));
            if ($venture->team_id !== null) {
                $q->orWhere(fn ($t) => $t->where('subject_type', 'team')->where('subject_id', $venture->team_id));
            }
        })->first();
        if ($declared !== null) {
            $reasons[] = 'You declared a conflict: '.(ConflictDeclaration::RELATIONSHIPS[$declared->relationship] ?? $declared->relationship).'.';
        }

        return $reasons;
    }

    /** Declared conflicts only. Mentors approving their own team's pitch use this: mentoring is expected, other links are not. */
    public static function declared(User $user, Venture $venture): ?string
    {
        $declared = ConflictDeclaration::active()->where('user_id', $user->id)->where(function ($q) use ($venture): void {
            $q->where(fn ($v) => $v->where('subject_type', 'venture')->where(fn ($m) => $m->where('subject_id', $venture->id)->orWhereRaw('lower(subject_label) = ?', [mb_strtolower($venture->name)])));
            if ($venture->team_id !== null) {
                $q->orWhere(fn ($t) => $t->where('subject_type', 'team')->where('subject_id', $venture->team_id));
            }
        })->first();

        return $declared === null ? null : (ConflictDeclaration::RELATIONSHIPS[$declared->relationship] ?? $declared->relationship);
    }

    public static function conflicted(User $user, Venture $venture): bool
    {
        return self::reasons($user, $venture) !== [];
    }
}
