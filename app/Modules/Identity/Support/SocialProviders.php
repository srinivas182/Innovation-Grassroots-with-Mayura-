<?php

namespace App\Modules\Identity\Support;

/** S20 Google and Facebook sign-in. A provider shows only once its app keys are set. */
final class SocialProviders
{
    public const ALL = ['google' => 'Google', 'facebook' => 'Facebook'];

    /** @return list<string> */
    public static function enabled(): array
    {
        return array_values(array_filter(array_keys(self::ALL), fn (string $p): bool => self::isEnabled($p)));
    }

    public static function isEnabled(string $provider): bool
    {
        return array_key_exists($provider, self::ALL)
            && filled(config("services.{$provider}.client_id"))
            && filled(config("services.{$provider}.client_secret"));
    }
}
