<?php

namespace App\Modules\Learning\Enums;

enum CourseTrack: string
{
    case Foundation = 'foundation';
    case Elective = 'elective';
    /** Mentor onboarding: shown only to people with the mentor role. */
    case Mentor = 'mentor';
}
