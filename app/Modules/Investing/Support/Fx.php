<?php

namespace App\Modules\Investing\Support;

use App\Models\User;
use App\Modules\Investing\Models\ExchangeRate;
use App\Modules\Investing\Models\InvestorProfile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * S9-C2 Decision 4: amounts in the investor's currency beside the rand. Rates come from a daily
 * feed (the European Central Bank reference rates via Frankfurter); an administrator can set a
 * rate by hand, and the feed then leaves that currency alone until the override is cleared.
 */
class Fx
{
    public const CURRENCIES = ['USD' => ['US dollar', 'US$'], 'GBP' => ['British pound', '£'], 'EUR' => ['Euro', '€'], 'AUD' => ['Australian dollar', 'A$']];

    public const FEED = 'https://api.frankfurter.app/latest?from=ZAR&to=USD,GBP,EUR,AUD';

    /** @return array<string, ExchangeRate> */
    public static function latest(): array
    {
        return Cache::remember('fx:latest', 600, function (): array {
            $rates = [];
            foreach (array_keys(self::CURRENCIES) as $currency) {
                $rate = ExchangeRate::where('currency', $currency)->latest('id')->first();
                if ($rate !== null) {
                    $rates[$currency] = $rate;
                }
            }

            return $rates;
        });
    }

    public static function forget(): void
    {
        Cache::forget('fx:latest');
    }

    /**
     * The display currency for this person, with today's rate, or null for rand only.
     *
     * @return array{currency: string, symbol: string, zarPerUnit: float, asOf: string, manual: bool}|null
     */
    public static function for(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }
        $currency = InvestorProfile::where('user_id', $user->id)->value('currency');
        if (! is_string($currency) || $currency === 'ZAR' || ! isset(self::CURRENCIES[$currency])) {
            return null;
        }
        $rate = self::latest()[$currency] ?? null;

        return $rate === null ? null : ['currency' => $currency, 'symbol' => self::CURRENCIES[$currency][1], 'zarPerUnit' => (float) $rate->zar_per_unit,
            'asOf' => $rate->as_of->toFormattedDateString(), 'manual' => $rate->manual];
    }

    public static function convert(int $rands, string $currency): ?float
    {
        $rate = self::latest()[$currency] ?? null;

        return $rate === null || (float) $rate->zar_per_unit <= 0 ? null : round($rands / (float) $rate->zar_per_unit, 2);
    }

    /** Pulls today's rates. Currencies an administrator has set by hand are left alone. Returns how many were saved. */
    public static function refresh(): int
    {
        $response = Http::timeout(15)->acceptJson()->get(self::FEED);
        if (! $response->successful()) {
            return 0;
        }
        $saved = 0;
        foreach ((array) $response->json('rates', []) as $currency => $perZar) {
            $currency = (string) $currency;
            if (! isset(self::CURRENCIES[$currency]) || ! is_numeric($perZar) || (float) $perZar <= 0) {
                continue;
            }
            $current = ExchangeRate::where('currency', $currency)->latest('id')->first();
            if ($current?->manual === true) {
                continue;
            }
            ExchangeRate::create(['currency' => $currency, 'zar_per_unit' => round(1 / (float) $perZar, 4), 'source' => 'ecb', 'manual' => false,
                'as_of' => (string) $response->json('date', now()->toDateString())]);
            $saved++;
        }
        self::forget();

        return $saved;
    }
}
