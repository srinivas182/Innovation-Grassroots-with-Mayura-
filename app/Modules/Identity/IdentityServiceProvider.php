<?php

namespace App\Modules\Identity;

use App\Support\Modules\ModuleServiceProvider;

/**
 * Identity module (Team A): Users, roles, verification, consent, guardians.
 */
class IdentityServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Identity';
    }
}
