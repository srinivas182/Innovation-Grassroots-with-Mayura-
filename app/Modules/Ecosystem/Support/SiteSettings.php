<?php

namespace App\Modules\Ecosystem\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Settings staff can change without a developer, with sensible defaults. */
final class SiteSettings
{
    /** @var array<string, array<string, mixed>> */
    public const DEFAULTS = [
        'pricing' => [
            'investor_monthly' => 450,
            'investor_yearly' => 4500,
            'organisation_yearly' => 24000,
            'organisation_growth_yearly' => 60000,
            'note' => 'Prices include VAT where applicable. Students and mentors always use the platform free.',
        ],
    ];

    /** @return array<string, mixed> */
    public static function get(string $key): array
    {
        return Cache::remember('site_settings:'.$key, 3600, function () use ($key): array {
            $stored = DB::table('site_settings')->where('key', $key)->value('value');
            $value = is_string($stored) ? json_decode($stored, true) : null;

            return array_merge(self::DEFAULTS[$key] ?? [], is_array($value) ? $value : []);
        });
    }

    /** @param  array<string, mixed>  $value */
    public static function set(string $key, array $value): void
    {
        DB::table('site_settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value), 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget('site_settings:'.$key);
    }
}
