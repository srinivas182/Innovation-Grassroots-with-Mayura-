<?php

namespace App\Modules\Ecosystem;

use App\Support\Modules\ModuleServiceProvider;

/**
 * Ecosystem module (Team D): Organisations, cohorts, challenges, pilots, suppliers, funding, services, events, content.
 */
class EcosystemServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Ecosystem';
    }
}
