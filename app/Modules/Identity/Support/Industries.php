<?php

namespace App\Modules\Identity\Support;

use App\Modules\Identity\Models\Industry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * S25 Part A One place for the industries list HQ runs: the active slugs for choices and validation, and every name
 * (hidden ones too) so older records still read correctly.
 */
class Industries
{
    private const KEY = 'industries.v1';

    /** Used before the table exists (fresh install, first migration) and if the database cannot be read. */
    public const FALLBACK = [
        'agriculture' => 'Agriculture', 'education' => 'Education', 'energy' => 'Energy', 'finance' => 'Finance', 'health' => 'Health',
        'manufacturing' => 'Manufacturing', 'mining' => 'Mining', 'retail' => 'Retail', 'technology' => 'Technology', 'tourism' => 'Tourism',
        'transport' => 'Transport', 'water_sanitation' => 'Water and sanitation', 'creative' => 'Creative industries', 'other' => 'Other',
    ];

    /** @return list<string> Active slugs in HQ's order. */
    public static function slugs(): array
    {
        return array_keys(self::all()['active']);
    }

    /** @return array<string, string> Active slug => name, in HQ's order. */
    public static function options(): array
    {
        return self::all()['active'];
    }

    /** @return array<string, string> Every slug => name, hidden ones included. */
    public static function labels(): array
    {
        return self::all()['all'];
    }

    public static function label(?string $slug): ?string
    {
        return $slug === null ? null : (self::labels()[$slug] ?? null);
    }

    public static function forget(): void
    {
        Cache::forget(self::KEY);
    }

    /** @return array{active: array<string, string>, all: array<string, string>} */
    private static function all(): array
    {
        try {
            /** @var array{active: array<string, string>, all: array<string, string>} $lists */
            $lists = Cache::remember(self::KEY, 3600, function (): array {
                if (! Schema::hasTable('industries')) {
                    return ['active' => self::FALLBACK, 'all' => self::FALLBACK];
                }
                $rows = Industry::orderBy('sort')->orderBy('name')->get(['slug', 'name', 'active']);

                return [
                    'active' => $rows->where('active', true)->pluck('name', 'slug')->all(),
                    'all' => $rows->pluck('name', 'slug')->all(),
                ];
            });

            return $lists;
        } catch (Throwable) {
            return ['active' => self::FALLBACK, 'all' => self::FALLBACK];
        }
    }
}
