<?php

namespace App\Modules\Learning;

use App\Support\Modules\ModuleServiceProvider;

/**
 * Learning module (Team B): Courses, lessons, quizzes, certificates.
 */
class LearningServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Learning';
    }
}
