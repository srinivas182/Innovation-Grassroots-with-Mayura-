<?php

namespace App\Modules\Platform\Integrations;

use App\Modules\Platform\Integrations\Contracts\SmsGateway;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Messaging\GuardedMessaging;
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
        $driver = function (string $name) use (&$instances): object {
            $current = config("integrations.{$name}");
            $driver = is_array($current) ? ($current['driver'] ?? '') : '';
            $class = is_array($current) ? ($current['drivers'][$driver] ?? null) : null;

            if (! is_string($class) || ! class_exists($class)) {
                throw new InvalidArgumentException("Unknown driver [{$driver}] for integration [{$name}].");
            }

            // One instance per driver class, so a fake shared by two contracts (WhatsApp and SMS) records both,
            // and tests can resolve the fake itself.
            if (! $this->app->bound($class)) {
                $this->app->singleton($class);
            }

            return $instances[$class] ??= $this->app->make($class);
        };

        // Every driver class is one instance, so a test can reach a fake before or after the contract is first used.
        foreach ($integrations as $integration) {
            foreach ($integration['drivers'] as $class) {
                if (! $this->app->bound($class)) {
                    $this->app->singleton($class);
                }
            }
        }

        foreach ($integrations as $name => $integration) {
            if (in_array($name, ['whatsapp', 'sms'], true)) {
                continue;
            }
            $this->app->singleton($integration['contract'], fn (): object => $driver($name));
        }

        // ★ S6-A2: every WhatsApp and SMS send goes through one guard (opt-outs, templates, delivery log).
        $this->app->singleton(GuardedMessaging::class, function () use ($driver): GuardedMessaging {
            $whatsApp = $driver('whatsapp');
            $sms = $driver('sms');
            assert($whatsApp instanceof WhatsAppGateway && $sms instanceof SmsGateway);

            return new GuardedMessaging($whatsApp, $sms);
        });
        $this->app->singleton(WhatsAppGateway::class, fn (): GuardedMessaging => $this->app->make(GuardedMessaging::class));
        $this->app->singleton(SmsGateway::class, fn (): GuardedMessaging => $this->app->make(GuardedMessaging::class));
    }
}
