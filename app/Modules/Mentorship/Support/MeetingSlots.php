<?php

namespace App\Modules\Mentorship\Support;

use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\MentorProfile;
use Illuminate\Support\Carbon;

/**
 * Bookable times from a mentor's weekly availability: the next 14 days of morning (09:00),
 * afternoon (14:00) and evening (18:00) slots in South African time, minus booked sessions.
 */
final class MeetingSlots
{
    public const DAYS_AHEAD = 14;

    public const TIMEZONE = 'Africa/Johannesburg';

    /** Start hour for each part of the day. */
    public const STARTS = ['morning' => 9, 'afternoon' => 14, 'evening' => 18];

    /** Sessions must be booked at least this many hours ahead. */
    public const MIN_NOTICE_HOURS = 2;

    /** @return list<Carbon> Start times in the application's timezone (how they are stored). */
    public static function for(MentorProfile $profile): array
    {
        /** @var array<string, list<string>> $availability */
        $availability = $profile->availability ?? [];
        $booked = Meeting::whereHas('mentorship', fn ($q) => $q->where('mentor_id', $profile->user_id))
            ->where('status', 'scheduled')->where('starts_at', '>=', now())->get(['starts_at', 'minutes']);

        $slots = [];
        $day = now(self::TIMEZONE)->startOfDay();
        for ($i = 0; $i <= self::DAYS_AHEAD; $i++, $day = $day->copy()->addDay()) {
            $key = strtolower($day->format('D'));
            foreach ($availability[$key] ?? [] as $part) {
                if (! isset(self::STARTS[$part])) {
                    continue;
                }
                $start = $day->copy()->setTime(self::STARTS[$part], 0)->setTimezone((string) config('app.timezone'));
                if ($start->lt(now()->addHours(self::MIN_NOTICE_HOURS))) {
                    continue;
                }
                $clash = $booked->contains(fn (Meeting $m): bool => $start->lt($m->endsAt()) && $start->copy()->addMinutes(60)->gt($m->starts_at));
                if (! $clash) {
                    $slots[] = $start;
                }
            }
        }

        return $slots;
    }

    public static function isAvailable(MentorProfile $profile, Carbon $start): bool
    {
        foreach (self::for($profile) as $slot) {
            if ($slot->equalTo($start)) {
                return true;
            }
        }

        return false;
    }
}
