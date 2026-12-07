<?php

namespace App\Modules\Platform\Messaging\Http;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Support\MobileNumber;
use App\Modules\Platform\Messaging\IncomingMessages;
use App\Modules\Platform\Messaging\Models\OutboundMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Webhooks from Meta (WhatsApp) and the SMS provider: delivery reports and incoming messages (S6-A). */
class WebhookController extends Controller
{
    /** Meta's subscription handshake. */
    public function verify(Request $request): Response
    {
        $token = (string) config('services.whatsapp.verify_token');
        abort_unless($token !== '' && $request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    public function whatsapp(Request $request, IncomingMessages $incoming): Response
    {
        $secret = (string) config('services.whatsapp.app_secret');
        $signature = (string) $request->header('X-Hub-Signature-256');
        abort_unless($secret !== '' && hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), $signature), 403);

        foreach ((array) $request->input('entry', []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = (array) ($change['value'] ?? []);
                foreach ((array) ($value['statuses'] ?? []) as $status) {
                    $this->status((string) ($status['id'] ?? ''), (string) ($status['status'] ?? ''), $status['errors'][0]['title'] ?? null);
                }
                foreach ((array) ($value['messages'] ?? []) as $message) {
                    $from = MobileNumber::normalise('+'.ltrim((string) ($message['from'] ?? ''), '+'));
                    $text = match ($message['type'] ?? null) {
                        'text' => $message['text']['body'] ?? '',
                        'button' => $message['button']['text'] ?? '',
                        'interactive' => $message['interactive']['button_reply']['title'] ?? $message['interactive']['list_reply']['title'] ?? '',
                        default => '',
                    };
                    if ($from !== null && trim((string) $text) !== '') {
                        $incoming->handle('whatsapp', $from, (string) $text, isset($message['id']) ? (string) $message['id'] : null);
                    }
                }
            }
        }

        return response('', 200);
    }

    /** SMS replies, for STOP and START. The provider is set up to call /webhooks/sms?token=…&from=…&text=… */
    public function sms(Request $request, IncomingMessages $incoming): Response
    {
        $token = (string) config('services.sms.webhook_token');
        abort_unless($token !== '' && hash_equals($token, (string) $request->query('token', $request->input('token', ''))), 403);
        $from = MobileNumber::normalise((string) $request->input('from', ''));
        if ($from !== null) {
            $incoming->handle('sms', $from, (string) $request->input('text', ''), $request->filled('id') ? 'sms:'.$request->input('id') : null);
        }

        return response('', 200);
    }

    private function status(string $providerId, string $status, mixed $error): void
    {
        if ($providerId === '' || ! in_array($status, ['sent', 'delivered', 'read', 'failed'], true)) {
            return;
        }
        OutboundMessage::where('provider_id', $providerId)->update([
            'status' => $status, 'status_at' => now(), 'reason' => $status === 'failed' && is_string($error) ? mb_substr($error, 0, 255) : null,
        ]);
    }
}
