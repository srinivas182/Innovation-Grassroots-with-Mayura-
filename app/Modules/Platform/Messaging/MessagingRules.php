<?php

namespace App\Modules\Platform\Messaging;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Who may talk to whom. Staff may message anyone. Anyone may message an adult they are
 * not blocked by. An under-18 can only be in a conversation with people they share a
 * team or a mentorship with, so all contact with young people stays inside real work.
 */
final class MessagingRules
{
    public static function isMinor(User $user): bool
    {
        return $user->date_of_birth !== null && $user->date_of_birth->age < 18;
    }

    public static function canMessage(User $from, User $to): bool
    {
        if ($from->id === $to->id || self::isBlocked($from, $to)) {
            return false;
        }
        if ($from->can('staff')) {
            return true;
        }
        if (self::isMinor($to) || self::isMinor($from)) {
            return self::shareWork($from, $to);
        }

        return true;
    }

    public static function isBlocked(User $a, User $b): bool
    {
        return DB::table('user_blocks')->where(fn ($q) => $q->where('blocker_id', $a->id)->where('blocked_id', $b->id))
            ->orWhere(fn ($q) => $q->where('blocker_id', $b->id)->where('blocked_id', $a->id))->exists();
    }

    /** Same team, or a mentor and a member of a team they mentor. */
    public static function shareWork(User $a, User $b): bool
    {
        return in_array($b->id, self::workContactIds($a), true);
    }

    /** @return list<int> */
    public static function workContactIds(User $user): array
    {
        $teamIds = DB::table('team_members')->where('user_id', $user->id)->pluck('team_id');
        $ids = DB::table('team_members')->whereIn('team_id', $teamIds)->pluck('user_id');

        foreach (self::$extraContacts as $resolver) {
            $ids = $ids->merge($resolver($user));
        }

        return $ids->map(fn ($id): int => (int) $id)->unique()->reject(fn (int $id): bool => $id === $user->id)->values()->all();
    }

    /** @var list<callable(User): iterable<int>> Other modules add relationships here (e.g. mentorships). */
    private static array $extraContacts = [];

    /** @param  callable(User): iterable<int>  $resolver */
    public static function addContactResolver(callable $resolver): void
    {
        self::$extraContacts[] = $resolver;
    }
}
