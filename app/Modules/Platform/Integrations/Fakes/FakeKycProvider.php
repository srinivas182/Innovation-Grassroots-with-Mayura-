<?php

namespace App\Modules\Platform\Integrations\Fakes;

use App\Models\User;
use App\Modules\Platform\Integrations\Contracts\KycProvider;
use App\Modules\Platform\Integrations\Data\KycResult;
use Illuminate\Support\Str;

/**
 * Test double: approves everyone except users whose email contains "reject",
 * so both paths can be built and tested before a provider account exists.
 */
class FakeKycProvider implements KycProvider
{
    /** @var array<string, KycResult> */
    private array $results = [];

    public function start(User $user, string $subjectType = 'person'): string
    {
        $reference = 'kyc_'.Str::lower(Str::random(12));

        $this->results[$reference] = str_contains($user->email, 'reject')
            ? new KycResult($reference, KycResult::REJECTED, ['Document could not be read'])
            : new KycResult($reference, KycResult::APPROVED);

        return $reference;
    }

    public function result(string $reference): KycResult
    {
        return $this->results[$reference] ?? new KycResult($reference, KycResult::PENDING);
    }
}
