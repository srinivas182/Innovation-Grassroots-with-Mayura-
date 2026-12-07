<?php

namespace App\Modules\Platform\Integrations\Drivers;

use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Integrations\Data\MessageReceipt;
use App\Modules\Platform\Messaging\Models\MessageTemplate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Meta's WhatsApp Cloud API (decision 3). Settings in config/services.php under "whatsapp":
 * the permanent access token, the phone number ID, the app secret (webhook signatures)
 * and the verify token (webhook handshake).
 */
class MetaWhatsApp implements WhatsAppGateway
{
    public function sendTemplate(string $to, string $template, array $params = []): MessageReceipt
    {
        $registered = MessageTemplate::where('name', $template)->first();
        $values = $registered !== null ? $registered->ordered($params) : array_map('strval', array_values($params));

        return $this->post($to, [
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => $registered->language ?? 'en'],
                'components' => $values === [] ? [] : [[
                    'type' => 'body',
                    'parameters' => array_map(fn (string $v): array => ['type' => 'text', 'text' => $v], $values),
                ]],
            ],
        ]);
    }

    /** Free text: only allowed by Meta within 24 hours of the person's last message to us. */
    public function sendText(string $to, string $text): MessageReceipt
    {
        return $this->post($to, ['type' => 'text', 'text' => ['body' => mb_substr($text, 0, 4096), 'preview_url' => true]]);
    }

    /** @param array<string, mixed> $message */
    private function post(string $to, array $message): MessageReceipt
    {
        $url = sprintf('https://graph.facebook.com/%s/%s/messages', config('services.whatsapp.version', 'v21.0'), config('services.whatsapp.phone_number_id'));
        $response = Http::withToken((string) config('services.whatsapp.token'))->timeout(15)->acceptJson()
            ->post($url, ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => ltrim($to, '+')] + $message);

        if ($response->failed()) {
            Log::warning('WhatsApp send failed.', ['status' => $response->status(), 'error' => $response->json('error.message')]);

            return new MessageReceipt('', 'whatsapp', $to, 'failed');
        }

        return new MessageReceipt((string) $response->json('messages.0.id', ''), 'whatsapp', $to, 'sent');
    }
}
