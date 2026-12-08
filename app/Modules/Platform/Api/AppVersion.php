<?php

namespace App\Modules\Platform\Api;

/** S16.1 The app versions the API still serves. */
final class AppVersion
{
    public static function supported(string $version): bool
    {
        return preg_match('/^\d+\.\d+\.\d+$/', $version) !== 1 || version_compare($version, (string) config('mobile.minimum_version'), '>=');
    }
}
