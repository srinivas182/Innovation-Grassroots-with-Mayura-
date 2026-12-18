<?php

namespace App\Modules\Ecosystem\Rewards;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** S22.4 Test driver until the client chooses a payout provider: records the send, moves no money. */
class FakePayoutDriver implements PayoutDriver
{
    /** @var list<array{mobile: string, rand: int, method: string, reference: string}> */
    public array $sent = [];

    public function send(string $mobile, int $rand, string $method, string $reference): string
    {
        $this->sent[] = compact('mobile', 'rand', 'method', 'reference');
        Log::info('Fake payout', ['method' => $method, 'rand' => $rand, 'reference' => $reference]);

        return 'FAKE-'.Str::upper(Str::random(8));
    }
}
