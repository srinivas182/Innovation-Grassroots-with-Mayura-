<?php

namespace App\Modules\Platform\Integrations\Contracts;

use App\Modules\Platform\Integrations\Data\Meeting;
use DateTimeInterface;

/** Creates video meeting links for sessions and calls. */
interface VideoMeetings
{
    public function create(string $title, DateTimeInterface $startsAt, int $minutes): Meeting;
}
