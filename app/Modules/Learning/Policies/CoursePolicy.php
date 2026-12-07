<?php

namespace App\Modules\Learning\Policies;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Learning\Enums\CourseTrack;
use App\Modules\Learning\Models\Course;

class CoursePolicy
{
    /** Published courses are open to everyone signed in; drafts only to course builders. */
    public function view(User $user, Course $course): bool
    {
        if ($this->manage($user)) {
            return true;
        }

        return $course->published_at !== null
            && ($course->track !== CourseTrack::Mentor || $user->hasRole(Role::Mentor->value));
    }

    public function manage(User $user): bool
    {
        return $user->hasAnyRole([Role::Moderator->value, Role::Admin->value]);
    }
}
