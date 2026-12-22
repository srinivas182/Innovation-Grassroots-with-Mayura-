<?php

namespace App\Modules\Platform\Notifications;

use App\Models\User;
use App\Modules\Platform\Api\Models\DeviceToken;
use App\Modules\Platform\Integrations\Contracts\PushGateway;
use App\Modules\Platform\Integrations\Contracts\SmsGateway;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Messaging\Models\MessageOptOut;
use App\Modules\Platform\Models\UserNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Sends a notification: always in-app, plus the person's chosen channels. Quiet hours are 21:00–07:00
 * Johannesburg time (S17.2); urgent money alerts are still pushed then.
 * Urgent alerts always go by push (S17.1) and by WhatsApp when no phone took the push; safeguarding
 * alerts always go by WhatsApp too and are never held.
 */
class Notifier
{
    public const QUIET_FROM = 21;

    public const QUIET_UNTIL = 7;

    /** Channels a person can choose per category (S17.1 adds push). */
    public const CHANNELS = ['email', 'sms', 'whatsapp', 'push'];

    public function send(User $user, Category $category, string $title, ?string $body = null, ?string $actionUrl = null, ?string $actionLabel = null, bool $urgent = false, bool $alwaysEmail = false): UserNotification
    {
        $channels = self::channelsFor($user, $category);
        if ($urgent && ! in_array('push', $channels, true)) {
            $channels[] = 'push';
        }
        // S17.1 WhatsApp for urgent alerts only when push did not reach a phone; safeguarding always.
        if ($urgent && ! in_array('whatsapp', $channels, true)) {
            $channels[] = $category === Category::Safeguarding ? 'whatsapp' : 'whatsapp_fallback';
        }
        if ($user->daily_digest && ! $urgent && $category !== Category::Safeguarding) {
            $channels = array_values(array_diff($channels, ['email']));
        }
        // S29 Some news must arrive by email whatever the settings (a mentor's no, an application that lapsed). Unsubscribes still count.
        if ($alwaysEmail && ! in_array('email', $channels, true)) {
            $channels[] = 'email';
        }

        $notification = UserNotification::create([
            'user_id' => $user->id, 'category' => $category, 'title' => $title, 'body' => $body,
            'action_url' => $actionUrl, 'action_label' => $actionLabel, 'urgent' => $urgent,
        ]);

        if ($category !== Category::Safeguarding && $user->quiet_hours !== false && self::isQuietTime()) {
            // S17.2 Urgent money alerts still come through by push; everything else waits until 07:00.
            if ($urgent && $category === Category::Funding && in_array('push', $channels, true)) {
                $pushed = $this->push($user, $notification);
                $channels = array_values(array_diff($channels, $pushed > 0 ? ['push', 'whatsapp_fallback'] : ['push']));
                if ($pushed === 0 && in_array('whatsapp_fallback', $channels, true)) {
                    $channels = [...array_diff($channels, ['whatsapp_fallback']), 'whatsapp'];
                }
            }
            $notification->update(['pending_channels' => $channels === [] ? null : $channels]);
        } else {
            $this->deliver($user, $notification, $channels);
        }

        return $notification;
    }

    /** @param  list<string>  $channels */
    public function deliver(User $user, UserNotification $notification, array $channels): void
    {
        $text = $notification->title.($notification->body ? ': '.$notification->body : '');
        $link = $notification->action_url ? url($notification->action_url) : url('/notifications');
        // Push goes first, so WhatsApp can be the fallback for urgent alerts.
        try {
            $pushed = in_array('push', $channels, true) ? $this->push($user, $notification) : 0;
        } catch (Throwable $e) {
            report($e);
            $pushed = 0;
        }
        if (in_array('whatsapp_fallback', $channels, true)) {
            $channels = array_values(array_diff($channels, ['whatsapp_fallback']));
            if ($pushed === 0) {
                $channels[] = 'whatsapp';
            }
        }

        foreach ($channels as $channel) {
            // A provider that is down or misconfigured (email, SMS, WhatsApp) must never break what the person was doing:
            // the notification is already saved in the app, so the failure is logged and the next channel is tried.
            try {
                $this->sendOn($channel, $user, $notification, $text, $link);
            } catch (Throwable $e) {
                report($e);
                Log::warning('Notification channel failed.', ['channel' => $channel, 'notification' => $notification->id, 'error' => $e->getMessage()]);
            }
        }

        if ($notification->pending_channels !== null) {
            $notification->update(['pending_channels' => null]);
        }
    }

    private function sendOn(string $channel, User $user, UserNotification $notification, string $text, string $link): void
    {
        match ($channel) {
            // ★ S6-A2: email opt-outs are respected, except safeguarding alerts.
            // Accounts made at a hub without an email address have none to send to (S7-B2).
            'email' => str_ends_with($user->email, '.invalid') || ($notification->category !== Category::Safeguarding && MessageOptOut::isOptedOut('email', $user->email)) ? null
                : Mail::raw($text."\n\n".$link."\n\nStop these emails: ".URL::signedRoute('platform.unsubscribe.email', ['user' => $user->id]), fn ($m) => $m->to($user->email)->subject($notification->title)),
            'sms' => $user->mobile_verified_at !== null && $user->mobile ? app(SmsGateway::class)->send($user->mobile, $text.' '.$link) : null,
            'whatsapp' => $user->mobile_verified_at !== null && $user->mobile ? app(WhatsAppGateway::class)->sendTemplate($user->mobile, 'notification', ['title' => $notification->title, 'link' => $link]) : null,
            default => null,
        };
    }

    /** S17.1 Pushes to every signed-in phone that allows it; forgets phones the app was removed from. Returns how many took it. */
    private function push(User $user, UserNotification $notification): int
    {
        $devices = DeviceToken::pushTargets($user);
        if ($devices->isEmpty()) {
            return 0;
        }
        $results = app(PushGateway::class)->send($devices->pluck('push_token')->filter()->values()->all(), $notification->title, $notification->body, [
            'notificationId' => $notification->id, 'path' => $notification->action_url, 'category' => $notification->category->value,
        ]);
        foreach ($devices as $device) {
            if (($results[(string) $device->push_token] ?? null) === 'gone') {
                $device->forceFill(['push_token' => null])->save();
            }
        }

        return count(array_filter($results, fn (string $r): bool => $r === 'ok'));
    }

    /** @return list<string> */
    public static function channelsFor(User $user, Category $category): array
    {
        $chosen = $user->notification_channels[$category->value] ?? null;

        return is_array($chosen) ? array_values(array_intersect($chosen, self::CHANNELS)) : $category->defaultChannels();
    }

    public static function isQuietTime(?Carbon $at = null): bool
    {
        $hour = ($at ?? now())->copy()->setTimezone('Africa/Johannesburg')->hour;

        return $hour >= self::QUIET_FROM || $hour < self::QUIET_UNTIL;
    }
}
