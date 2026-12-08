<?php

namespace App\Modules\Platform\Messaging;

use App\Models\User;
use App\Modules\Platform\Messaging\Events\WhatsAppMessageReceived;
use App\Modules\Platform\Messaging\Models\InboundMessage;
use App\Modules\Platform\Messaging\Models\MessageOptOut;
use App\Modules\Platform\Messaging\Models\WhatsAppSession;
use App\Modules\Platform\Operations\ModuleSwitches;

/** Handles a message someone sent us: opt-out keywords first, then the bot (S6-A1, S6-A2). */
class IncomingMessages
{
    public const STOP_WORDS = ['STOP', 'STOPALL', 'UNSUBSCRIBE', 'OPT OUT', 'OPTOUT', 'CANCEL', 'END', 'QUIT'];

    public const START_WORDS = ['START', 'UNSTOP', 'OPT IN', 'OPTIN'];

    public function __construct(private readonly GuardedMessaging $messaging) {}

    public function handle(string $channel, string $from, string $text, ?string $providerId = null): void
    {
        if ($providerId !== null && InboundMessage::where('provider_id', $providerId)->exists()) {
            return; // Meta retries webhooks; handle each message once.
        }
        InboundMessage::create(['channel' => $channel, 'from' => $from, 'body' => mb_substr($text, 0, 4000), 'provider_id' => $providerId]);

        $word = mb_strtoupper(trim((string) preg_replace('/\s+/', ' ', $text)));
        if (in_array($word, self::STOP_WORDS, true)) {
            if (MessageOptOut::add($channel, $from, 'reply')) {
                $this->messaging->unguardedText($channel, $from, 'You will not get any more '.($channel === 'sms' ? 'SMS' : 'WhatsApp').' messages from Grassroots Enterprise. Reply START to opt back in.');
            }

            return;
        }
        if (in_array($word, self::START_WORDS, true)) {
            if (MessageOptOut::remove($channel, $from)) {
                $this->messaging->unguardedText($channel, $from, 'Welcome back. You will get Grassroots Enterprise messages again. Reply HELP for the menu.');
            }

            return;
        }
        if ($channel !== 'whatsapp') {
            return; // SMS only handles STOP and START.
        }
        if (MessageOptOut::isOptedOut('whatsapp', $from)) {
            $this->messaging->unguardedText('whatsapp', $from, 'You opted out of WhatsApp messages from us. Reply START to use them again.');

            return;
        }

        $user = User::where('mobile', $from)->whereNotNull('mobile_verified_at')->first();
        $session = WhatsAppSession::firstOrCreate(['phone' => $from]);
        $session->update(['user_id' => $user?->id, 'last_inbound_at' => now()]);

        if ($user === null) {
            $this->messaging->sendText($from, 'Hi! This number is not linked to a Grassroots Enterprise account yet. Sign up and verify this number: '.url('/register'));

            return;
        }

        if (! ModuleSwitches::enabled('whatsapp_bot')) {
            $this->messaging->sendText($from, 'The Grassroots Enterprise WhatsApp service is paused. Please use the website: '.url('/dashboard'));

            return;
        }

        WhatsAppMessageReceived::dispatch($session->fresh() ?? $session, trim($text));
    }
}
