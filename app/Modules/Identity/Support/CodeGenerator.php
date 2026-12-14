<?php

namespace App\Modules\Identity\Support;

/**
 * Makes six-digit one-time codes.
 *
 * On test and demo servers, TEST_ONE_TIME_CODE (for example 123456) makes every code that value, so presenters do not
 * need the demo inbox. It is ignored whenever the app runs in production, whatever the setting says.
 */
class CodeGenerator
{
    public static function sixDigits(): string
    {
        $fixed = self::fixedTestCode();

        return $fixed ?? str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /** The fixed test code, or null when there is none or the app runs in production. */
    public static function fixedTestCode(): ?string
    {
        if (app()->environment('production')) {
            return null;
        }

        $code = config('app.test_one_time_code');

        return is_string($code) && preg_match('/^\d{6}$/', $code) === 1 ? $code : null;
    }
}
