<?php

namespace App\Modules\Ecosystem\Rewards;

/** S22.4 Sends airtime or data to a verified mobile number through a payout provider. */
interface PayoutDriver
{
    /** @return string the provider's reference; throws when the provider refuses */
    public function send(string $mobile, int $rand, string $method, string $reference): string;
}
