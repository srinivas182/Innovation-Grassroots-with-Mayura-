<?php

namespace App\Modules\Platform\Notifications;

use App\Models\User;
use Illuminate\Validation\Rule;

/** S17.2 One set of notification settings, used by the website and the app. */
final class NotificationSettings
{
    /** @return array{categories: list<array{value: string, label: string, channels: list<string>}>, quietHours: bool, dailyDigest: bool, quiet: array{from: string, until: string}} */
    public static function present(User $user): array
    {
        return [
            'categories' => array_map(fn (Category $c): array => ['value' => $c->value, 'label' => $c->label(), 'channels' => Notifier::channelsFor($user, $c)], Category::cases()),
            'quietHours' => $user->quiet_hours !== false, 'dailyDigest' => (bool) $user->daily_digest,
            'quiet' => ['from' => sprintf('%02d:00', Notifier::QUIET_FROM), 'until' => sprintf('%02d:00', Notifier::QUIET_UNTIL)],
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'channels' => ['required', 'array'], 'channels.*' => ['array'], 'channels.*.*' => [Rule::in(Notifier::CHANNELS)],
            'quiet_hours' => ['required', 'boolean'], 'daily_digest' => ['required', 'boolean'],
        ];
    }

    /** @param  array{channels: array<string, list<string>>, quiet_hours: bool, daily_digest: bool}  $data */
    public static function save(User $user, array $data): void
    {
        $valid = array_map(fn (Category $c): string => $c->value, Category::cases());
        $channels = array_map(fn (array $list): array => array_values(array_unique($list)), array_intersect_key($data['channels'], array_flip($valid)));
        // Safeguarding alerts always reach the person by email.
        $channels['safeguarding'] = array_values(array_unique([...($channels['safeguarding'] ?? []), 'email']));
        $user->forceFill(['notification_channels' => $channels, 'quiet_hours' => $data['quiet_hours'], 'daily_digest' => $data['daily_digest']])->save();
    }
}
