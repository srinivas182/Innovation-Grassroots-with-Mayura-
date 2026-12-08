<?php

namespace App\Modules\Platform\Notifications;

use App\Models\User;
use App\Modules\Platform\Integrations\Contracts\SmsGateway;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Messaging\Models\MessageOptOut;
use App\Modules\Platform\Models\UserNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/**
 * Sends a notification: always in-app, plus the person's chosen channels.
 * Urgent alerts always go to WhatsApp too. During quiet hours (22:00–06:00 SAST)
 * external channels wait until morning, except safeguarding alerts.
 */
class Notifier
{
    public const QUIET_FROM = 22;

    public const QUIET_UNTIL = 6;

    public function send(User $user, Category $category, string $title, ?string $body = null, ?string $actionUrl = null, ?string $actionLabel = null, bool $urgent = false): UserNotification
    {
        $channels = self::channelsFor($user, $category);
        if ($urgent && ! in_array('whatsapp', $channels, true)) {
            $channels[] = 'whatsapp';
        }
        if ($user->daily_digest && ! $urgent && $category !== Category::Safeguarding) {
            $channels = array_values(array_diff($channels, ['email']));
        }

        $notification = UserNotification::create([
            'user_id' => $user->id, 'category' => $category, 'title' => $title, 'body' => $body,
            'action_url' => $actionUrl, 'action_label' => $actionLabel, 'urgent' => $urgent,
        ]);

        if ($category !== Category::Safeguarding && $user->quiet_hours !== false && self::isQuietTime()) {
            $notification->update(['pending_channels' => $channels]);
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

        foreach ($channels as $channel) {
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

        if ($notification->pending_channels !== null) {
            $notification->update(['pending_channels' => null]);
        }
    }

    /** @return list<string> */
    public static function channelsFor(User $user, Category $category): array
    {
        $chosen = $user->notification_channels[$category->value] ?? null;

        return is_array($chosen) ? array_values(array_intersect($chosen, ['email', 'sms', 'whatsapp'])) : $category->defaultChannels();
    }

    public static function isQuietTime(?Carbon $at = null): bool
    {
        $hour = ($at ?? now())->copy()->setTimezone('Africa/Johannesburg')->hour;

        return $hour >= self::QUIET_FROM || $hour < self::QUIET_UNTIL;
    }
}
