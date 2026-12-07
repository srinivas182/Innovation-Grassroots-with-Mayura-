<?php

namespace App\Modules\Platform\Integrations;

use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

/**
 * Binds each integration contract to the driver chosen in config/integrations.php.
 * Drivers are singletons, so a fake keeps what it recorded for the whole request or test.
 */
class IntegrationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        /** @var array<string, array{contract: class-string, driver: string, drivers: array<string, class-string>}> $integrations */
        $integrations = config('integrations', []);

        $instances = [];

        foreach ($integrations as $name => $integration) {
            $this->app->singleton($integration['contract'], function () use ($name, &$instances): object {
                $current = config("integrations.{$name}");
                $driver = is_array($current) ? ($current['driver'] ?? '') : '';
                $class = is_array($current) ? ($current['drivers'][$driver] ?? null) : null;

                if (! is_string($class) || ! class_exists($class)) {
                    throw new InvalidArgumentException("Unknown driver [{$driver}] for integration [{$name}].");
                }

                // One instance per driver class, so a fake shared by two contracts (WhatsApp and SMS) records both.
                return $instances[$class] ??= $this->app->make($class);
            });
        }
    }
}
