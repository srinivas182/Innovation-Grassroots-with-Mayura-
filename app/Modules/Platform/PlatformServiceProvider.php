<?php

namespace App\Modules\Platform;

use App\Modules\Platform\Billing\Console\ProcessRenewals;
use App\Modules\Platform\Console\ContentStatus;
use App\Modules\Platform\Console\EscalateOverdueCases;
use App\Modules\Platform\Console\PruneData;
use App\Modules\Platform\Console\SecurityCheck;
use App\Modules\Platform\Console\SendDailyDigest;
use App\Modules\Platform\Console\SendHeldNotifications;
use App\Modules\Platform\Console\SendPopiaDeadlineAlerts;
use App\Modules\Platform\Integrations\Admin\Overrides;
use App\Modules\Platform\Integrations\IntegrationsServiceProvider;
use App\Modules\Platform\Launch\Console\LaunchCheck;
use App\Modules\Platform\Launch\Console\RunBackup;
use App\Modules\Platform\Launch\Console\SendLaunchReport;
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

    public function boot(): void
    {
        parent::boot();
        // S21.4 Integrations saved in the back office take over from .env values.
        Overrides::apply();

        if ($this->app->runningInConsole()) {
            $this->commands([SendHeldNotifications::class, SendDailyDigest::class, EscalateOverdueCases::class, ProcessRenewals::class, SendPopiaDeadlineAlerts::class, SecurityCheck::class, PruneData::class, ContentStatus::class, RunBackup::class, LaunchCheck::class, SendLaunchReport::class]);
        }
    }
}
