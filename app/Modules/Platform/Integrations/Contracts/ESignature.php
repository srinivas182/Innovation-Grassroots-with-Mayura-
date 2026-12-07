<?php

namespace App\Modules\Platform\Integrations\Contracts;

use App\Modules\Platform\Integrations\Data\SignatureEnvelope;
use App\Modules\Platform\Integrations\Data\SignatureRequest;

/** Sends documents for electronic signature. */
interface ESignature
{
    public function send(SignatureRequest $request): SignatureEnvelope;

    public function status(string $reference): SignatureEnvelope;
}
