<?php

namespace App\Modules\Learning;

use App\Modules\Learning\WhatsApp\LearningBot;
use App\Modules\Platform\Messaging\Events\WhatsAppMessageReceived;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

/**
 * Learning module (Team B): Courses, lessons, quizzes, certificates, and the WhatsApp learning bot (S6-A1).
 */
class LearningServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Learning';
    }

    public function boot(): void
    {
        parent::boot();
        Event::listen(WhatsAppMessageReceived::class, [LearningBot::class, 'handle']);
    }
}
