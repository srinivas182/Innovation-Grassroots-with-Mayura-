<?php

namespace App\Support\Modules;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Base provider for a domain module in app/Modules/<Name>.
 *
 * Loads the module's migrations and, when present, its routes file
 * under the "web" middleware with a module name prefix.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /** The module's folder name, e.g. "Learning". */
    abstract public function name(): string;

    public function path(string $relative = ''): string
    {
        return app_path('Modules/'.$this->name().($relative !== '' ? '/'.$relative : ''));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom($this->path('Database/Migrations'));

        $routes = $this->path('routes.php');

        if (file_exists($routes) && ! $this->app->routesAreCached()) {
            Route::middleware('web')
                ->name(strtolower($this->name()).'.')
                ->group($routes);
        }
    }
}
