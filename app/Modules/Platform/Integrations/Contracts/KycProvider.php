<?php

namespace App\Modules\Platform\Integrations\Contracts;

use App\Models\User;
use App\Modules\Platform\Integrations\Data\KycResult;

/** Identity and company verification (FICA). */
interface KycProvider
{
    /** Starts a verification for a person ("person") or a company ("company"); returns its reference. */
    public function start(User $user, string $subjectType = 'person'): string;

    public function result(string $reference): KycResult;
}
