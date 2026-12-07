<?php

namespace App\Modules\Ventures\Support;

use App\Modules\Ventures\Models\Venture;

/**
 * Mentorship history attached to a pitch. Mentor sessions start in Sprint 3, so
 * this returns an empty history until then; the pitch shows "no sessions yet".
 */
final class MentorshipHistory
{
    /** @return array{mentor: string|null, sessions: int, lastSession: string|null, approvedToPitch: bool} */
    public static function for(Venture $venture): array
    {
        return ['mentor' => null, 'sessions' => 0, 'lastSession' => null, 'approvedToPitch' => false];
    }
}
