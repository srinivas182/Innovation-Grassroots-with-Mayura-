<?php

namespace App\Modules\Ecosystem;

use App\Models\User;
use App\Modules\Ecosystem\Console\SendEventReminders;
use App\Modules\Ecosystem\Console\SendFundingDeadlineAlerts;
use App\Modules\Ecosystem\Console\SendOpportunityAlerts;
use App\Modules\Ecosystem\Console\SendSupplierExpiryReminders;
use App\Modules\Identity\Enums\Role;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;

/**
 * Ecosystem module (Team D): Organisations, cohorts, challenges, pilots, suppliers, funding, services, events, content.
 */
class EcosystemServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Ecosystem';
    }

    public function boot(): void
    {
        parent::boot();

        // Site-wide business settings (prices) are changed by administrators only.
        Gate::define('admin', fn (User $user): bool => $user->hasRole(Role::Admin->value));

        if ($this->app->runningInConsole()) {
            $this->commands([SendFundingDeadlineAlerts::class, SendSupplierExpiryReminders::class, SendOpportunityAlerts::class, SendEventReminders::class]);
        }
    }
}
