<?php

namespace App\Modules\Learning\Policies;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Learning\Models\Course;

class CoursePolicy
{
    /** Published courses are open to everyone signed in; drafts only to course builders. */
    public function view(User $user, Course $course): bool
    {
        return $course->published_at !== null || $this->manage($user);
    }

    public function manage(User $user): bool
    {
        return $user->hasAnyRole([Role::Moderator->value, Role::Admin->value]);
    }
}
