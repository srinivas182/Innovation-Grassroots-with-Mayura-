<?php

namespace App\Modules\Learning\Enums;

enum CourseTrack: string
{
    case Foundation = 'foundation';
    case Elective = 'elective';
    /** Mentor onboarding: shown only to people with the mentor role. */
    case Mentor = 'mentor';
    /** S8-B1 Angel Investor Academy: open to everyone, certificate shown on investor profiles. */
    case Investor = 'investor';
}
