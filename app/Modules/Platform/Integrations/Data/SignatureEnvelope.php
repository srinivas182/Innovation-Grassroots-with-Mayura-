<?php

namespace App\Modules\Platform\Integrations\Data;

final readonly class SignatureEnvelope
{
    public const SENT = 'sent';

    public const COMPLETED = 'completed';

    public const DECLINED = 'declined';

    public function __construct(
        public string $reference,
        public string $status,
    ) {}
}
