<?php

namespace App\Modules\Platform\Integrations\Data;

use DateTimeInterface;

/** A video meeting for a mentorship session or an investor call. */
final readonly class Meeting
{
    public function __construct(
        public string $reference,
        public string $joinUrl,
        public DateTimeInterface $startsAt,
        public int $minutes,
    ) {}
}
