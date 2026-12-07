<?php

namespace App\Modules\Field\Services;

use App\Modules\Field\Models\Site;
use App\Support\Country;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Addresses and the map, with free services:
 * - Brazilian postal code (CEP) → street, district, city and state (ViaCEP), to fill the form;
 * - address → point on the map (OpenStreetMap/Nominatim), in the background, at most one search per second
 *   (their rule). The point found is approximate; the technician confirms it on the first visit.
 * Without internet or with the service down, nothing breaks: the address waits for the next try.
 */
class AddressLocator
{
    public const VIACEP = 'https://viacep.com.br/ws/%s/json/';

    public const NOMINATIM = 'https://nominatim.openstreetmap.org/search';

    public const PHOTON = 'https://photon.komoot.io/api/';

    /**
     * @return array{street: ?string, district: ?string, city: ?string, state: ?string}|null
     */
    public function postalCode(?string $postalCode): ?array
    {
        $digits = (string) preg_replace('/\D/', '', (string) $postalCode);

        if (strlen($digits) !== 8) {
            return null;
        }

        try {
            $response = Http::timeout(8)->acceptJson()->get(sprintf(self::VIACEP, $digits));
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->ok() || $response->json('erro')) {
            return null;
        }

        return [
            'street' => $response->json('logradouro') ?: null,
            'district' => $response->json('bairro') ?: null,
            'city' => $response->json('localidade') ?: null,
            'state' => $response->json('uf') ?: null,
        ];
    }

    /**
     * Addresses that match what the person is typing ("rua sete de setembro tres pontas"), for the address search
     * of the form (Photon, made for search-as-you-type on the OpenStreetMap data). Each one comes with the point
     * on the map. Without internet or with the service down: no suggestions, the fields are typed as before.
     *
     * @return array<string, array{street: ?string, number: ?string, district: ?string, city: ?string, state: ?string, postal_code: ?string, latitude: float, longitude: float}>
     */
    public function suggest(string $search): array
    {
        $search = trim($search);

        if (! $this->enabled() || mb_strlen($search) < 4) {
            return [];
        }

        $country = strtoupper(Country::current());

        try {
            $response = Http::timeout(6)
                ->withHeaders(['User-Agent' => 'KibanCampo/1.0 ('.config('kiban.field.locator_contact').')'])
                ->acceptJson()
                ->get(self::PHOTON, ['q' => $search, 'limit' => 10]);
        } catch (ConnectionException) {
            return [];
        }

        if (! $response->ok()) {
            return [];
        }

        $found = [];

        foreach ((array) $response->json('features') as $feature) {
            $properties = (array) ($feature['properties'] ?? []);
            [$longitude, $latitude] = array_pad((array) ($feature['geometry']['coordinates'] ?? []), 2, null);

            if ($latitude === null || strtoupper((string) ($properties['countrycode'] ?? '')) !== $country) {
                continue;
            }

            $street = $properties['street'] ?? (($properties['osm_key'] ?? null) === 'highway' ? ($properties['name'] ?? null) : null);

            if ($street === null) {
                continue;
            }

            $address = [
                'street' => $street,
                'number' => $properties['housenumber'] ?? null,
                'district' => $properties['district'] ?? $properties['locality'] ?? null,
                'city' => $properties['city'] ?? $properties['county'] ?? null,
                'state' => $this->stateCode($properties['state'] ?? null, $country),
                'postal_code' => $properties['postcode'] ?? null,
                'latitude' => round((float) $latitude, 6),
                'longitude' => round((float) $longitude, 6),
            ];

            $label = collect([trim($address['street'].' '.($address['number'] ?? '')), $address['district'], collect([$address['city'], $address['state']])->filter()->implode(' - ')])->filter()->implode(', ');
            $found[$label] ??= $address;
        }

        return array_slice($found, 0, 6, true);
    }

    /** "Minas Gerais" → "MG" in Brazil (the form keeps the short state); other countries keep the name. */
    protected function stateCode(?string $state, string $country): ?string
    {
        if ($state === null || $country !== 'BR') {
            return $state;
        }

        $states = ['Acre' => 'AC', 'Alagoas' => 'AL', 'Amapá' => 'AP', 'Amazonas' => 'AM', 'Bahia' => 'BA', 'Ceará' => 'CE', 'Distrito Federal' => 'DF', 'Espírito Santo' => 'ES', 'Goiás' => 'GO', 'Maranhão' => 'MA', 'Mato Grosso' => 'MT', 'Mato Grosso do Sul' => 'MS', 'Minas Gerais' => 'MG', 'Pará' => 'PA', 'Paraíba' => 'PB', 'Paraná' => 'PR', 'Pernambuco' => 'PE', 'Piauí' => 'PI', 'Rio de Janeiro' => 'RJ', 'Rio Grande do Norte' => 'RN', 'Rio Grande do Sul' => 'RS', 'Rondônia' => 'RO', 'Roraima' => 'RR', 'Santa Catarina' => 'SC', 'São Paulo' => 'SP', 'Sergipe' => 'SE', 'Tocantins' => 'TO'];

        return $states[$state] ?? $state;
    }

    public function enabled(): bool
    {
        return config('kiban.field.locator') === 'openstreetmap';
    }

    /**
     * Searches the site's address on the map and keeps the point (approximate). Returns true when found.
     * A point typed or confirmed by a person is never replaced.
     */
    public function locate(Site $site): bool
    {
        if ($site->hasPoint()) {
            $site->forceFill(['locate_status' => null])->save();

            return true;
        }

        $country = strtolower($site->country ?: Country::current());
        $place = null;

        // From the most precise to the least: street with number, street only, then the district.
        $attempts = array_values(array_filter([
            filled($site->number) ? ['street' => $site->number.' '.$site->street, 'city' => $site->city, 'state' => $site->state] : null,
            ['street' => $site->street, 'city' => $site->city, 'state' => $site->state],
            filled($site->district) ? ['q' => collect([$site->district, $site->city, $site->state])->filter()->implode(', ')] : null,
        ]));

        foreach ($attempts as $index => $query) {
            if ($index > 0 && ($pause = (int) config('kiban.field.locator_pause_ms')) > 0) {
                usleep($pause * 1000);
            }

            try {
                $response = Http::timeout(15)
                    ->withHeaders(['User-Agent' => 'KibanCampo/1.0 ('.config('kiban.field.locator_contact').')'])
                    ->acceptJson()
                    ->get(self::NOMINATIM, array_filter($query) + ['countrycodes' => $country, 'format' => 'jsonv2', 'limit' => 1]);
            } catch (ConnectionException) {
                return false;
            }

            // Service down or refusing: try again in a later run.
            if (! $response->ok()) {
                return false;
            }

            $place = $response->json('0');

            if (is_array($place) && isset($place['lat'], $place['lon'])) {
                break;
            }

            $place = null;
        }

        $found = $place !== null;

        $site->forceFill($found
            ? ['latitude' => round((float) $place['lat'], 6), 'longitude' => round((float) $place['lon'], 6), 'location_source' => Site::SEARCH, 'locate_status' => Site::FOUND, 'located_at' => now()]
            : ['locate_status' => Site::NOT_FOUND, 'located_at' => now()]
        )->save();

        return $found;
    }
}
