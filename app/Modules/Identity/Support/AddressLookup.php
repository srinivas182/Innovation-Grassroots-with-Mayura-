<?php

namespace App\Modules\Identity\Support;

use App\Modules\Identity\Enums\Province;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * S26 Part C Turns a typed address, or a phone's location, into the address fields sign-up asks for: province,
 * municipality (by its Demarcation Board code), suburb, street and postal code. One request per press, from our
 * server, cached, and never more than one a second, as OpenStreetMap's Nominatim policy asks.
 */
class AddressLookup
{
    /** Big cities whose OpenStreetMap name differs from their metropolitan municipality. */
    private const METROS = [
        'johannesburg' => 'JHB', 'soweto' => 'JHB', 'sandton' => 'JHB', 'pretoria' => 'TSH', 'tshwane' => 'TSH', 'centurion' => 'TSH',
        'cape town' => 'CPT', 'durban' => 'ETH', 'ethekwini' => 'ETH', 'pietermaritzburg' => 'KZN225', 'gqeberha' => 'NMA', 'port elizabeth' => 'NMA',
        'east london' => 'BUF', 'bloemfontein' => 'MAN', 'ekurhuleni' => 'EKU', 'germiston' => 'EKU', 'benoni' => 'EKU', 'boksburg' => 'EKU',
        'kempton park' => 'EKU', 'tembisa' => 'EKU', 'polokwane' => 'LIM354', 'mbombela' => 'MP326', 'nelspruit' => 'MP326', 'kimberley' => 'NC091',
        'mahikeng' => 'NW383', 'rustenburg' => 'NW373',
    ];

    /** @return array<string, string|null>|null */
    public static function search(string $query, ?string $country = 'za'): ?array
    {
        $query = trim(Str::limit($query, 200, ''));
        if (mb_strlen($query) < 4) {
            return null;
        }

        return self::ask('search', ['q' => $query, 'format' => 'jsonv2', 'addressdetails' => 1, 'limit' => 1] + ($country ? ['countrycodes' => $country] : []));
    }

    /** @return array<string, string|null>|null */
    public static function reverse(float $lat, float $lon): ?array
    {
        return self::ask('reverse', ['lat' => round($lat, 5), 'lon' => round($lon, 5), 'format' => 'jsonv2', 'addressdetails' => 1, 'zoom' => 18]);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, string|null>|null
     */
    private static function ask(string $endpoint, array $params): ?array
    {
        if (! config('services.geocoder.enabled')) {
            return null;
        }
        $key = 'geocode:'.$endpoint.':'.md5((string) json_encode($params));

        return Cache::remember($key, now()->addDays(30), function () use ($endpoint, $params): ?array {
            // One request a second for the whole site, as the public Nominatim policy asks.
            if (RateLimiter::tooManyAttempts('geocoder', 1)) {
                sleep(1);
            }
            RateLimiter::hit('geocoder', 1);
            try {
                $response = Http::timeout(8)->withHeaders([
                    'User-Agent' => 'GrassrootsEnterprise/1.0 ('.(config('services.geocoder.email') ?: 'no-email').')',
                    'Accept-Language' => 'en',
                ])->get(rtrim((string) config('services.geocoder.url'), '/').'/'.$endpoint, $params + ['email' => config('services.geocoder.email')]);
            } catch (Throwable) {
                return null;
            }
            if (! $response->successful()) {
                return null;
            }
            $hit = $endpoint === 'search' ? ($response->json()[0] ?? null) : $response->json();

            return is_array($hit) && isset($hit['address']) ? self::fields($hit) : null;
        });
    }

    /**
     * @param  array<string, mixed>  $hit
     * @return array<string, string|null>
     */
    public static function fields(array $hit): array
    {
        /** @var array<string, string> $a */
        $a = (array) $hit['address'];
        $country = strtoupper((string) ($a['country_code'] ?? ''));
        $province = $country === 'ZA' ? self::province((string) ($a['state'] ?? $a['province'] ?? '')) : null;
        $town = $a['city'] ?? $a['town'] ?? $a['village'] ?? $a['municipality'] ?? null;
        $street = trim(implode(' ', array_filter([$a['house_number'] ?? null, $a['road'] ?? null])));

        return [
            'country' => $country !== '' ? $country : null,
            'province' => $province?->value,
            'municipality_code' => $province !== null ? self::municipality($a, $province) : null,
            'region' => $country !== 'ZA' ? ($a['state'] ?? $a['region'] ?? null) : null,
            'city' => $town,
            'suburb' => $a['suburb'] ?? $a['neighbourhood'] ?? $a['quarter'] ?? $a['town'] ?? $a['village'] ?? $a['city_district'] ?? null,
            'street' => $street !== '' ? $street : null,
            'postal_code' => isset($a['postcode']) ? Str::limit(strtoupper(trim($a['postcode'])), 12, '') : null,
            'display' => isset($hit['display_name']) ? Str::limit((string) $hit['display_name'], 200) : null,
        ];
    }

    private static function province(string $state): ?Province
    {
        $key = Str::of($state)->lower()->replace(['-', ' province'], [' ', ''])->trim()->toString();
        foreach (Province::cases() as $p) {
            if (Str::of($p->label())->lower()->replace('-', ' ')->toString() === $key) {
                return $p;
            }
        }

        return null;
    }

    /** @param  array<string, string>  $a */
    private static function municipality(array $a, Province $province): ?string
    {
        $candidates = array_filter([$a['municipality'] ?? null, $a['county'] ?? null, $a['city'] ?? null, $a['town'] ?? null, $a['city_district'] ?? null, $a['suburb'] ?? null]);
        foreach ($candidates as $name) {
            $wanted = self::normal($name);
            foreach (Locations::MUNICIPALITIES as $code => [$label, $p]) {
                if ($p === $province->value && self::normal($label) === $wanted) {
                    return $code;
                }
            }
            $metro = self::METROS[$wanted] ?? null;
            if ($metro !== null && Locations::inProvince($metro, $province->value)) {
                return $metro;
            }
        }

        return null;
    }

    private static function normal(string $name): string
    {
        return Str::of($name)->lower()->replace(['local municipality', 'metropolitan municipality', 'municipality', 'city of ', '–', '-'], ['', '', '', '', ' ', ' '])
            ->squish()->toString();
    }
}
