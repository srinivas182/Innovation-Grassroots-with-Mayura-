<?php

namespace App\Modules\Platform;

use App\Modules\Platform\Integrations\IntegrationsServiceProvider;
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

    public function register(): void
    {
        $this->app->register(IntegrationsServiceProvider::class);
    }
}
