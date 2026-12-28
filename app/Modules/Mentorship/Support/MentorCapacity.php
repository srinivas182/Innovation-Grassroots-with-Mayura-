<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;

final class MentorCapacity
{
    public static function active(User|int $mentor): int
    {
        return Mentorship::where('mentor_id', $mentor instanceof User ? $mentor->id : $mentor)->where('status', 'active')->count();
    }

    public static function hasRoom(MentorProfile $profile): bool
    {
        // S52 A record found in a yearly criminal record check: no new teams until HQ decides.
        if (MemberCheck::where('user_id', $profile->user_id)->whereNotNull('criminal_hold_at')->exists()) {
            return false;
        }

        return self::active($profile->user_id) < $profile->capacity;
    }
}
