<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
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

        // A model in App\\Modules\\<Module>\\Models\\X uses the policy App\\Modules\\<Module>\\Policies\\XPolicy.
        Gate::guessPolicyNamesUsing(function (string $modelClass): array {
            if (preg_match('/^App\\\\Modules\\\\(\\w+)\\\\Models\\\\(\\w+)$/', $modelClass, $m) === 1) {
                return ["App\\Modules\\{$m[1]}\\Policies\\{$m[2]}Policy"];
            }

            return ['App\\Policies\\'.class_basename($modelClass).'Policy'];
        });

        foreach ($modules as $key => $module) {
            Feature::define('module.'.$key, fn (): bool => (bool) config("modules.{$key}.enabled", false));
        }
    }
}
