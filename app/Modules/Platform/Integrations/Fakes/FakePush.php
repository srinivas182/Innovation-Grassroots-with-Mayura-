<?php

namespace App\Modules\Platform\Integrations\Fakes;

use App\Modules\Platform\Integrations\Contracts\PushGateway;

/** Test double for push: records every message; tokens listed in $gone or $failing answer that way. */
class FakePush implements PushGateway
{
    /** @var list<array{token: string, title: string, body: string|null, data: array<string, mixed>}> */
    public array $sent = [];

    /** @var list<string> */
    public array $gone = [];

    /** @var list<string> */
    public array $failing = [];

    public function send(array $tokens, string $title, ?string $body, array $data = []): array
    {
        $out = [];
        foreach ($tokens as $token) {
            $out[$token] = in_array($token, $this->gone, true) ? 'gone' : (in_array($token, $this->failing, true) ? 'failed' : 'ok');
            if ($out[$token] === 'ok') {
                $this->sent[] = ['token' => $token, 'title' => $title, 'body' => $body, 'data' => $data];
            }
        }

        return $out;
    }
}
