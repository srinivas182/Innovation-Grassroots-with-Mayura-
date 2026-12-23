<?php

namespace App\Modules\Platform\Integrations\Drivers;

use App\Models\User;
use App\Modules\Platform\Integrations\Contracts\BackgroundCheckProvider;
use LogicException;

/** S46 No provider connected yet: HQ runs the check outside the platform and records it on the verification page. */
class ManualBackgroundCheck implements BackgroundCheckProvider
{
    public function label(): string
    {
        return 'Manual: HQ runs the check and records the result';
    }

    public function canRequest(): bool
    {
        return false;
    }

    public function request(User $person): string
    {
        throw new LogicException('No background check provider is connected.');
    }
}
