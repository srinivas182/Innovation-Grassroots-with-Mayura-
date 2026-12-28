<?php

namespace App\Modules\Platform\Integrations\Drivers;

use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Platform\Integrations\Contracts\BackgroundCheckProvider;
use App\Modules\Platform\Integrations\Data\ScreeningResult;
use LogicException;

/** S46 No provider connected: HQ runs the check outside the platform and records it on the verification page. */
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

    public function automatic(): bool
    {
        return false;
    }

    public function refreshMonths(): int
    {
        return 12;
    }

    public function prepare(MemberCheck $check): string
    {
        throw new LogicException('No background check provider is connected.');
    }

    public function request(MemberCheck $check): array
    {
        throw new LogicException('No background check provider is connected.');
    }

    public function fetch(MemberCheck $check): ?ScreeningResult
    {
        return null;
    }

    public function webhook(array $payload): array
    {
        return ['type' => null, 'identifier' => null, 'reference' => null, 'result' => null];
    }
}
