<?php

namespace App\Modules\Platform\Integrations\Contracts;

/** S17.1 Push notifications to phones running the app. */
interface PushGateway
{
    /**
     * Sends one message to several phones. Returns, per token, "ok", "gone" (the app was removed or
     * the token is no longer valid: stop using it) or "failed" (try another channel).
     *
     * @param  list<string>  $tokens
     * @param  array<string, mixed>  $data  what the app needs when the message is tapped
     * @return array<string, 'ok'|'gone'|'failed'>
     */
    public function send(array $tokens, string $title, ?string $body, array $data = []): array;
}
