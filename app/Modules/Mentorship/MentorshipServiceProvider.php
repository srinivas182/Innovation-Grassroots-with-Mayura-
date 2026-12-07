<?php

namespace App\Modules\Mentorship;

use App\Support\Modules\ModuleServiceProvider;

/**
 * Mentorship module (Team B): Mentors, vetting, applications, teams, workspace, sessions, goals.
 */
class MentorshipServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Mentorship';
    }
}
