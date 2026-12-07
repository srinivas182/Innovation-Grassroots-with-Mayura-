<?php

namespace App\Modules\Ventures;

use App\Modules\Ventures\Console\SendLateReviewAlerts;
use App\Modules\Ventures\Documents\StampWatermarker;
use App\Modules\Ventures\Documents\Watermarker;
use App\Support\Modules\ModuleServiceProvider;

/**
 * Ventures module (Team C): Ventures, companies, people, documents and data rooms.
 */
class VenturesServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Ventures';
    }

    public function register(): void
    {
        $this->app->bind(Watermarker::class, StampWatermarker::class);
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([SendLateReviewAlerts::class]);
        }
    }
}
