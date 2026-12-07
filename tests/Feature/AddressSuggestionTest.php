<?php

namespace Tests\Feature;

use App\Modules\Field\Services\AddressLocator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Typing the street on the customer's address (07/12/2026): the matches of the country come with the fields and
 * the point on the map, so nobody has to take the location by hand.
 */
class AddressSuggestionTest extends TestCase
{
    use RefreshDatabase;

    public function test_typing_the_street_suggests_addresses_with_the_point(): void
    {
        $this->tenant('braz-eletrica', ['campo' => []]);
        config(['kiban.field.locator' => 'openstreetmap']);
        $calls = 0;
        $this->externalServices = ['photon.komoot.io/api/*' => function () use (&$calls) {
            $calls++;

            return Http::response(['features' => [
            ['properties' => ['osm_key' => 'highway', 'name' => 'Rua Sete de Setembro', 'locality' => 'Centro', 'city' => 'Três Pontas', 'state' => 'Minas Gerais', 'postcode' => '37190-000', 'countrycode' => 'BR'], 'geometry' => ['coordinates' => [-45.513993, -21.3684479]]],
            // Another country and a place that is not a street are left out.
            ['properties' => ['osm_key' => 'highway', 'name' => 'Calle Siete', 'city' => 'Lima', 'countrycode' => 'PE'], 'geometry' => ['coordinates' => [-77.0, -12.0]]],
            ['properties' => ['osm_key' => 'amenity', 'name' => 'Padaria', 'city' => 'Três Pontas', 'countrycode' => 'BR'], 'geometry' => ['coordinates' => [-45.5, -21.3]]],
        ]]);
        }];

        $found = app(AddressLocator::class)->suggest('rua sete de setembro tres pontas');

        $this->assertSame(['Rua Sete de Setembro, Centro, Três Pontas - MG'], array_keys($found));
        $this->assertSame(['street' => 'Rua Sete de Setembro', 'number' => null, 'district' => 'Centro', 'city' => 'Três Pontas', 'state' => 'MG', 'postal_code' => '37190-000', 'latitude' => -21.368448, 'longitude' => -45.513993], $found['Rua Sete de Setembro, Centro, Três Pontas - MG']);

        // Too short, or the service off: no search at all.
        $this->assertSame([], app(AddressLocator::class)->suggest('rua'));
        config(['kiban.field.locator' => 'off']);
        $this->assertSame([], app(AddressLocator::class)->suggest('rua sete de setembro'));
        $this->assertSame(1, $calls);
    }
}
