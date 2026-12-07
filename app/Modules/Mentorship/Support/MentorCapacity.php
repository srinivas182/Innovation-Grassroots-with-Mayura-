<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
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
        return self::active($profile->user_id) < $profile->capacity;
    }
}
