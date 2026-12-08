<?php

namespace App\Modules\Platform\Integrations\Fakes;

use App\Modules\Platform\Integrations\Contracts\SmsGateway;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Integrations\Data\MessageReceipt;
use Illuminate\Support\Str;

/** Test double for WhatsApp and SMS: keeps every message in memory for assertions. */
class FakeMessaging implements SmsGateway, WhatsAppGateway
{
    /** @var list<array{channel: string, to: string, body: string, template: string|null}> */
    public array $sent = [];

    public function sendTemplate(string $to, string $template, array $params = []): MessageReceipt
    {
        return $this->record('whatsapp', $to, json_encode($params) ?: '', $template);
    }

    public function sendText(string $to, string $text): MessageReceipt
    {
        return $this->record('whatsapp', $to, $text, null);
    }

    public function send(string $to, string $text): MessageReceipt
    {
        return $this->record('sms', $to, $text, null);
    }

    /** @return list<array{channel: string, to: string, body: string, template: string|null}> */
    public function sentTo(string $to): array
    {
        return array_values(array_filter($this->sent, fn (array $m): bool => $m['to'] === $to));
    }

    private function record(string $channel, string $to, string $body, ?string $template): MessageReceipt
    {
        $this->sent[] = ['channel' => $channel, 'to' => $to, 'body' => $body, 'template' => $template];
        // S9.1 End-to-end journeys read one-time codes from this file. The fake driver never runs in production.
        if ((bool) config('app.fake_messages_log') && ! app()->environment('production')) {
            file_put_contents(storage_path('logs/fake-messages.log'), json_encode(['to' => $to, 'channel' => $channel, 'body' => $body])."\n", FILE_APPEND | LOCK_EX);
        }

        return new MessageReceipt('msg_'.Str::lower(Str::random(12)), $channel, $to, 'sent');
    }
}
