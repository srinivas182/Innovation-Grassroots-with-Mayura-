<?php

namespace Tests\Feature\Foundation;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ModulesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function modules(): array
    {
        return [
            'identity' => ['identity'],
            'platform' => ['platform'],
            'learning' => ['learning'],
            'mentorship' => ['mentorship'],
            'ventures' => ['ventures'],
            'investing' => ['investing'],
            'ecosystem' => ['ecosystem'],
        ];
    }

    #[DataProvider('modules')]
    public function test_module_provider_is_registered(string $module): void
    {
        $provider = config("modules.{$module}.provider");

        $this->assertIsString($provider);
        $this->assertNotNull($this->app->getProvider($provider), "{$module} provider is not registered");
    }

    #[DataProvider('modules')]
    public function test_module_flag_is_off_by_default_and_follows_config(string $module): void
    {
        $this->assertFalse(Feature::active("module.{$module}"));

        config()->set("modules.{$module}.enabled", true);
        Feature::purge("module.{$module}");
        Feature::flushCache();

        $this->assertTrue(Feature::active("module.{$module}"));
    }

    public function test_every_module_has_an_owning_team(): void
    {
        /** @var array<string, array{team: string}> $modules */
        $modules = config('modules');

        $this->assertCount(7, $modules);

        foreach ($modules as $key => $module) {
            $this->assertContains($module['team'], ['A', 'B', 'C', 'D'], "{$key} has no owning team");
        }
    }

    public function test_migrations_roll_back_and_run_again_cleanly(): void
    {
        $this->artisan('migrate:reset')->assertSuccessful();
        $this->artisan('migrate')->assertSuccessful();
    }
}
