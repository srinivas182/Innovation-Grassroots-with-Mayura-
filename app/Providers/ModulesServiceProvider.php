<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Laravel\Pennant\Feature;

/**
 * Registers every domain module listed in config/modules.php and defines
 * one feature flag per module ("module.<key>").
 */
class ModulesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        /** @var array<string, array{provider: class-string<ServiceProvider>, team: string, enabled: bool}> $modules */
        $modules = config('modules', []);

        foreach ($modules as $module) {
            $this->app->register($module['provider']);
        }
    }

    public function boot(): void
    {
        /** @var array<string, array{provider: class-string<ServiceProvider>, team: string, enabled: bool}> $modules */
        $modules = config('modules', []);

        foreach ($modules as $key => $module) {
            Feature::define('module.'.$key, fn (): bool => (bool) config("modules.{$key}.enabled", false));
        }
    }
}
