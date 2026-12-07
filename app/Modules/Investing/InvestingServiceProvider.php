<?php

namespace App\Modules\Investing;

use App\Support\Modules\ModuleServiceProvider;

/**
 * Investing module (Team C): Investors, commitments, deals, portfolio, clubs.
 */
class InvestingServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Investing';
    }
}
