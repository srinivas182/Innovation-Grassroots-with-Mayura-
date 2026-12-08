<?php

namespace App\Modules\Platform\Messaging;

use App\Modules\Platform\Integrations\Contracts\SmsGateway;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Integrations\Data\MessageReceipt;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Platform\Messaging\Models\MessageOptOut;
use App\Modules\Platform\Messaging\Models\MessageTemplate;
use App\Modules\Platform\Messaging\Models\OutboundMessage;
use Closure;

/**
 * ★ The one guard in front of every WhatsApp and SMS send (S6-A2):
 * - opted-out numbers get nothing, except a one-time code they have just asked for;
 * - with the live WhatsApp driver, messages we start need a template Meta approved,
 *   otherwise they go by SMS instead;
 * - every message, sent or blocked, is written to the delivery log.
 *
 * Tests reach the driver underneath (the fake) through property and method calls.
 *
 * @mixin FakeMessaging
 */
class GuardedMessaging implements SmsGateway, WhatsAppGateway
{
    /** Templates that are always allowed, because the person asked for them a moment ago. */
    public const ESSENTIAL_TEMPLATES = ['one_time_code'];

    private static bool $essential = false;

    public function __construct(
        private readonly WhatsAppGateway $whatsApp,
        private readonly SmsGateway $sms,
    ) {}

    /**
     * Runs $send as an essential message (a one-time code the person requested), which skips opt-outs.
     *
     * @template T
     *
     * @param  Closure(): T  $send
     * @return T
     */
    public static function essential(Closure $send): mixed
    {
        $before = self::$essential;
        self::$essential = true;
        try {
            return $send();
        } finally {
            self::$essential = $before;
        }
    }

    public function sendTemplate(string $to, string $template, array $params = []): MessageReceipt
    {
        $essential = self::$essential || in_array($template, self::ESSENTIAL_TEMPLATES, true);
        $registered = MessageTemplate::where('name', $template)->first();
        $text = $registered?->render($params) ?? $template.' '.(json_encode($params) ?: '');

        if (! $essential && MessageOptOut::isOptedOut('whatsapp', $to)) {
            return $this->blocked('whatsapp', $to, $template, $text, 'Opted out of WhatsApp');
        }

        if (self::requiresApproval() && $registered?->status !== 'approved') {
            $this->blocked('whatsapp', $to, $template, $text, 'Template not approved by Meta; sent by SMS instead');

            return $essential ? self::essential(fn () => $this->send($to, $text)) : $this->send($to, $text);
        }

        $receipt = $this->whatsApp->sendTemplate($to, $template, $params);

        return $this->log($receipt, $template, $text);
    }

    public function sendText(string $to, string $text): MessageReceipt
    {
        if (! self::$essential && MessageOptOut::isOptedOut('whatsapp', $to)) {
            return $this->blocked('whatsapp', $to, null, $text, 'Opted out of WhatsApp');
        }

        return $this->log($this->whatsApp->sendText($to, $text), null, $text);
    }

    public function send(string $to, string $text): MessageReceipt
    {
        if (! self::$essential && MessageOptOut::isOptedOut('sms', $to)) {
            return $this->blocked('sms', $to, null, $text, 'Opted out of SMS');
        }

        return $this->log($this->sms->send($to, $text), null, $text);
    }

    /** The driver underneath, for replies that must go out even after an opt-out (the opt-out confirmation). */
    public function unguardedText(string $channel, string $to, string $text): MessageReceipt
    {
        $receipt = $channel === 'sms' ? $this->sms->send($to, $text) : $this->whatsApp->sendText($to, $text);

        return $this->log($receipt, null, $text);
    }

    public static function requiresApproval(): bool
    {
        $setting = config('services.whatsapp.require_approved_templates');

        return $setting === null ? config('integrations.whatsapp.driver') !== 'fake' : (bool) $setting;
    }

    public function &__get(string $name): mixed
    {
        $value = &$this->whatsApp->{$name};

        return $value;
    }

    /** @param array<int, mixed> $arguments */
    public function __call(string $name, array $arguments): mixed
    {
        return $this->whatsApp->{$name}(...$arguments);
    }

    /** S10.1 One-time codes never reach the delivery log. */
    public static function redact(string $text): string
    {
        $text = stripos($text, 'code') === false ? $text : (string) preg_replace('/(?<!\d)\d{6}(?!\d)/', '••••••', $text);

        return mb_substr($text, 0, 2000);
    }

    private function log(MessageReceipt $receipt, ?string $template, string $text): MessageReceipt
    {
        OutboundMessage::create([
            'channel' => $receipt->channel, 'to' => $receipt->to, 'template' => $template, 'body' => self::redact($text),
            'status' => $receipt->status === 'failed' ? 'failed' : 'sent', 'provider_id' => $receipt->reference, 'status_at' => now(),
        ]);

        return $receipt;
    }

    private function blocked(string $channel, string $to, ?string $template, string $text, string $reason): MessageReceipt
    {
        OutboundMessage::create([
            'channel' => $channel, 'to' => $to, 'template' => $template, 'body' => self::redact($text),
            'status' => 'blocked', 'reason' => $reason, 'status_at' => now(),
        ]);

        return new MessageReceipt('', $channel, $to, 'blocked');
    }
}
