<?php

namespace App\Modules\Platform\Integrations\Contracts;

use App\Modules\Platform\Integrations\Data\MessageReceipt;

/** Sends SMS messages, including one-time codes. */
interface SmsGateway
{
    public function send(string $to, string $text): MessageReceipt;
}
