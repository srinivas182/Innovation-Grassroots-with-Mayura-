<?php

namespace App\Modules\Identity\Support;

/**
 * South African mobile numbers: accepts 082 123 4567, +27 82 123 4567, 27821234567
 * and stores them as +27821234567.
 */
final class MobileNumber
{
    public static function normalise(string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', $input) ?? '';

        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $digits = '27'.substr($digits, 1);
        }

        if (preg_match('/^27[6-8]\d{8}$/', $digits) !== 1) {
            return null;
        }

        return '+'.$digits;
    }

    /** +27821234567 → +27 82 *** 4567 (for showing where a code was sent). */
    public static function mask(string $mobile): string
    {
        return substr($mobile, 0, 3).' '.substr($mobile, 3, 2).' *** '.substr($mobile, -4);
    }
}
