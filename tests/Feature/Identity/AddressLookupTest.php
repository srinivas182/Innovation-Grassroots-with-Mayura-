<?php

namespace Tests\Feature\Identity;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** S26 Part C The address box: one look-up per press on OpenStreetMap, mapped to province and municipality. */
class AddressLookupTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_typed_soweto_address_fills_province_municipality_suburb_and_postal_code(): void
    {
        Http::fake(['nominatim.openstreetmap.org/search*' => Http::response([[
            'display_name' => '8115 Vilakazi Street, Orlando West, Soweto, Johannesburg, Gauteng, 1804, South Africa',
            'address' => ['house_number' => '8115', 'road' => 'Vilakazi Street', 'suburb' => 'Orlando West', 'city' => 'Johannesburg',
                'state' => 'Gauteng', 'postcode' => '1804', 'country' => 'South Africa', 'country_code' => 'za'],
        ]])]);

        $this->getJson('/address-lookup?q=8115+Vilakazi+Street+Soweto')->assertOk()->assertJson(['found' => true, 'address' => [
            'country' => 'ZA', 'province' => 'gauteng', 'municipality_code' => 'JHB', 'suburb' => 'Orlando West', 'street' => '8115 Vilakazi Street', 'postal_code' => '1804',
        ]]);
        // The same press again is answered from the cache, and every request names us, as the OpenStreetMap policy asks.
        $this->getJson('/address-lookup?q=8115+Vilakazi+Street+Soweto')->assertOk();
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => str_contains($r->header('User-Agent')[0] ?? '', 'GrassrootsEnterprise') && $r['countrycodes'] === 'za');
    }

    public function test_the_location_button_finds_a_local_municipality_by_name(): void
    {
        Http::fake(['nominatim.openstreetmap.org/reverse*' => Http::response([
            'display_name' => 'Church Street, Vryheid, Abaqulusi Local Municipality, Zululand District Municipality, KwaZulu-Natal, 3100, South Africa',
            'address' => ['road' => 'Church Street', 'town' => 'Vryheid', 'municipality' => 'Abaqulusi Local Municipality', 'county' => 'Zululand District Municipality',
                'state' => 'KwaZulu-Natal', 'postcode' => '3100', 'country_code' => 'za'],
        ])]);

        $this->getJson('/address-lookup?lat=-27.77&lon=30.79')->assertOk()->assertJson(['found' => true, 'address' => [
            'province' => 'kwazulu_natal', 'municipality_code' => 'KZN263', 'suburb' => 'Vryheid', 'postal_code' => '3100',
        ]]);
    }

    public function test_abroad_nothing_found_and_switched_off(): void
    {
        Http::fake(fn (Request $r) => str_contains((string) $r['q'], 'Fleet')
            ? Http::response([['address' => ['road' => 'Fleet Street', 'house_number' => '10', 'city' => 'London', 'state' => 'England', 'postcode' => 'ec4y 1aa', 'country_code' => 'gb']]])
            : Http::response([]));
        $this->getJson('/address-lookup?q=10+Fleet+Street+London&abroad=1')->assertJson(['found' => true, 'address' => [
            'country' => 'GB', 'province' => null, 'region' => 'England', 'city' => 'London', 'postal_code' => 'EC4Y 1AA',
        ]]);
        $this->getJson('/address-lookup?q=Nowhere+at+all')->assertJson(['found' => false]);
        $this->getJson('/address-lookup?q=ab')->assertUnprocessable();

        config(['services.geocoder.enabled' => false]);
        $this->getJson('/address-lookup?q=Somewhere+else')->assertJson(['found' => false]);
    }
}
