<?php

namespace App\Modules\Platform\Integrations\Fakes;

use App\Modules\Platform\Integrations\Contracts\VideoMeetings;
use App\Modules\Platform\Integrations\Data\Meeting;
use DateTimeInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Test double: returns a placeholder meeting link. */
class FakeVideoMeetings implements VideoMeetings
{
    public function create(string $title, DateTimeInterface $startsAt, int $minutes): Meeting
    {
        if ($minutes < 5 || $minutes > 240) {
            throw new InvalidArgumentException('Meetings must last between 5 and 240 minutes.');
        }

        $reference = 'mtg_'.Str::lower(Str::random(10));

        return new Meeting($reference, 'https://meet.example.test/'.$reference, $startsAt, $minutes);
    }
}
