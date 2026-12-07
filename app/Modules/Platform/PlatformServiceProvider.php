<?php

namespace App\Modules\Platform;

use App\Support\Modules\ModuleServiceProvider;

/**
 * Platform module (Team A): Notifications, messaging, billing, governance, audit, admin, impact.
 */
class PlatformServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Platform';
    }
}
