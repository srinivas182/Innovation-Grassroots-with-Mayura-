<?php

namespace App\Modules\Identity;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;

/**
 * Identity module (Team A): Users, roles, verification, consent, guardians.
 */
class IdentityServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Identity';
    }

    public function boot(): void
    {
        parent::boot();

        // Platform staff: moderators and administrators.
        Gate::define('staff', fn (User $user): bool => $user->hasAnyRole([Role::Moderator->value, Role::Admin->value]));

        if ($this->app->runningInConsole()) {
            $this->commands([Console\RefreshCriminalChecks::class]);
        }
    }
}
