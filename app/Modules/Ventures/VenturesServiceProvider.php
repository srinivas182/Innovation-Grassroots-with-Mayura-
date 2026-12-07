<?php

namespace App\Modules\Ventures;

use App\Support\Modules\ModuleServiceProvider;

/**
 * Ventures module (Team C): Ventures, pitches, data rooms, due diligence, Idea Bank.
 */
class VenturesServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Ventures';
    }
}
