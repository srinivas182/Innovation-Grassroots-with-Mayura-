<?php

namespace App\Modules\Platform\Integrations\Contracts;

use App\Modules\Platform\Integrations\Data\MessageReceipt;

/** Sends WhatsApp messages through an approved Business provider. */
interface WhatsAppGateway
{
    /**
     * Sends a pre-approved template message (required for messages the user did not start).
     *
     * @param  array<string, string>  $params
     */
    public function sendTemplate(string $to, string $template, array $params = []): MessageReceipt;

    /** Sends a free-text reply inside an open conversation window. */
    public function sendText(string $to, string $text): MessageReceipt;
}
