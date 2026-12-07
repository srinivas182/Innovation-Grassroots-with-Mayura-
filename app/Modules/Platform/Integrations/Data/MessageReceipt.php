<?php

namespace App\Modules\Platform\Integrations\Data;

/** Result of sending a WhatsApp or SMS message. */
final readonly class MessageReceipt
{
    public function __construct(
        public string $reference,
        public string $channel,
        public string $to,
        public string $status,
    ) {}
}
