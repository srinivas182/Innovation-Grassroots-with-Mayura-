<?php

namespace App\Support;

use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Support\Industries;

/**
 * QA GE-029, GE-045, GE-046 Stored slugs (sectors, provinces, statuses) as words people read, the same way as
 * resources/js/lib/labels.ts, so no screen shows "water_sanitation" or "Kwazulu natal".
 */
final class Labels
{
    public static function of(?string $slug): string
    {
        if ($slug === null || trim($slug) === '') {
            return '';
        }
        $key = strtolower(preg_replace('/[\s-]+/', '_', trim($slug)) ?? $slug);

        return Industries::label($key) ?? Province::tryFrom($key)?->label() ?? ucfirst(str_replace('_', ' ', $slug));
    }

    /** "1 entry", "2 entries": the count and the right word. Pass the plural when it is not just an added "s". */
    public static function plural(int $n, string $one, ?string $many = null): string
    {
        return $n.' '.self::word($n, $one, $many);
    }

    /** Just the word for the count: "entry" for 1, "entries" otherwise. */
    public static function word(int $n, string $one, ?string $many = null): string
    {
        return $n === 1 ? $one : ($many ?? $one.'s');
    }
}
