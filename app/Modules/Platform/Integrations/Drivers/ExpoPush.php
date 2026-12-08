<?php

namespace App\Modules\Platform\Integrations\Drivers;

use App\Modules\Platform\Integrations\Contracts\PushGateway;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * S17.1 Expo's push service (docs.expo.dev/push-notifications/sending-notifications): one request for
 * up to 100 phones, Apple and Google alike. Set EXPO_ACCESS_TOKEN when the client's Expo project has
 * "enhanced push security" on. A ticket with DeviceNotRegistered means the app is gone from that phone.
 */
class ExpoPush implements PushGateway
{
    public const URL = 'https://exp.host/--/api/v2/push/send';

    public function send(array $tokens, string $title, ?string $body, array $data = []): array
    {
        $out = [];
        foreach (array_chunk($tokens, 100) as $chunk) {
            $messages = array_map(fn (string $t): array => array_filter([
                'to' => $t, 'title' => $title, 'body' => $body, 'data' => $data, 'sound' => 'default', 'priority' => 'high', 'channelId' => 'default',
            ], fn ($v): bool => $v !== null), $chunk);
            try {
                $request = Http::acceptJson()->timeout(10);
                $token = (string) config('services.expo.access_token');
                $response = ($token !== '' ? $request->withToken($token) : $request)->post(self::URL, $messages);
                $tickets = $response->successful() ? (array) $response->json('data', []) : [];
            } catch (Throwable $e) {
                Log::warning('Expo push failed: '.$e->getMessage());
                $tickets = [];
            }
            foreach ($chunk as $i => $t) {
                $ticket = $tickets[$i] ?? null;
                $out[$t] = match (true) {
                    is_array($ticket) && ($ticket['status'] ?? null) === 'ok' => 'ok',
                    is_array($ticket) && ($ticket['details']['error'] ?? null) === 'DeviceNotRegistered' => 'gone',
                    default => 'failed',
                };
            }
        }

        return $out;
    }
}
