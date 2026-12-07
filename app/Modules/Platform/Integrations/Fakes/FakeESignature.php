<?php

namespace App\Modules\Platform\Integrations\Fakes;

use App\Modules\Platform\Integrations\Contracts\ESignature;
use App\Modules\Platform\Integrations\Data\SignatureEnvelope;
use App\Modules\Platform\Integrations\Data\SignatureRequest;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Test double: envelopes are "sent" and can be marked completed in tests. */
class FakeESignature implements ESignature
{
    /** @var array<string, string> */
    public array $envelopes = [];

    public function send(SignatureRequest $request): SignatureEnvelope
    {
        if ($request->signers === []) {
            throw new InvalidArgumentException('At least one signer is required.');
        }

        $reference = 'env_'.Str::lower(Str::random(12));
        $this->envelopes[$reference] = SignatureEnvelope::SENT;

        return new SignatureEnvelope($reference, SignatureEnvelope::SENT);
    }

    public function status(string $reference): SignatureEnvelope
    {
        return new SignatureEnvelope($reference, $this->envelopes[$reference] ?? SignatureEnvelope::DECLINED);
    }

    public function complete(string $reference): void
    {
        $this->envelopes[$reference] = SignatureEnvelope::COMPLETED;
    }
}
