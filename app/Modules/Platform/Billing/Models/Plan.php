<?php

namespace App\Modules\Platform\Billing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * A paid plan. Prices are set by administrators. Students and mentors never pay.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string $audience
 * @property string $interval
 * @property int $price_cents
 * @property string|null $licence
 * @property list<string>|null $features
 * @property bool $active
 * @property int $sort
 */
class Plan extends Model
{
    public const AUDIENCES = [
        'investor' => 'Investors', 'organisation' => 'Organisations', 'corporate' => 'Corporates and municipalities',
        'idea_buyer' => 'Idea buyers', 'provider' => 'Service providers', 'listing' => 'Venture listings',
        'funding_report' => 'SA Startup Funding Report', 'venture_listing' => 'Listing package',
    ];

    public const INTERVALS = ['month' => 'per month', 'year' => 'per year', 'once' => 'once'];

    protected $fillable = ['key', 'name', 'audience', 'interval', 'price_cents', 'licence', 'features', 'active', 'sort'];

    protected function casts(): array
    {
        return ['features' => 'array', 'active' => 'boolean', 'price_cents' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('plans:prices'));
    }

    public function getRouteKeyName(): string
    {
        return 'key';
    }

    public function isRecurring(): bool
    {
        return $this->interval !== 'once';
    }

    /** Price in rand for a plan key, for public pages. */
    public static function rands(string $key): int
    {
        /** @var array<string, int> $prices */
        $prices = Cache::remember('plans:prices', 3600, fn (): array => self::pluck('price_cents', 'key')->map(fn ($c): int => (int) $c)->all());

        return (int) round(($prices[$key] ?? 0) / 100);
    }
}
