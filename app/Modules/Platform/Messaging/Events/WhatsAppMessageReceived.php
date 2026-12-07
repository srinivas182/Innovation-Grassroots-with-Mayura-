<?php

namespace App\Modules\Platform\Messaging\Events;

use App\Modules\Platform\Messaging\Models\WhatsAppSession;
use Illuminate\Foundation\Events\Dispatchable;

/** A person wrote to us on WhatsApp (not an opt-out keyword). Modules answer through their listeners. */
class WhatsAppMessageReceived
{
    use Dispatchable;

    public function __construct(public readonly WhatsAppSession $session, public readonly string $text) {}
}
