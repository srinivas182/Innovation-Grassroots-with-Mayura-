<?php

namespace App\Modules\Platform\Integrations\Drivers;

use App\Modules\Platform\Integrations\Contracts\VideoMeetings;
use App\Modules\Platform\Integrations\Data\Meeting;
use DateTimeInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Free Jitsi Meet rooms. Used when a mentor has not given their own Meet, Zoom or Teams link.
 * Room names are long and random so they cannot be guessed.
 */
class JitsiMeetings implements VideoMeetings
{
    public function create(string $title, DateTimeInterface $startsAt, int $minutes): Meeting
    {
        if ($minutes < 5 || $minutes > 240) {
            throw new InvalidArgumentException('Meetings must last between 5 and 240 minutes.');
        }

        $room = 'GrassrootsEnterprise-'.Str::studly(Str::limit(Str::slug($title), 40, '')).'-'.Str::random(16);
        $base = rtrim((string) config('services.jitsi.base_url', 'https://meet.jit.si'), '/');

        return new Meeting($room, $base.'/'.$room, $startsAt, $minutes);
    }
}
