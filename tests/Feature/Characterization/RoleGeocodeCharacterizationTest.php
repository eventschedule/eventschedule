<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins the geocoding part of a schedule's save (RoleObserver::normalizeAndGeocode()) ahead of its
 * becoming a step of its own: both coordinates kept as Google gave them, the cached map images
 * forgotten when the coordinates move or the address goes (and kept when a new address lands on
 * the same spot), and a select without the country read as a narrowed one. GeocodingCostTest
 * holds what is asked of Google and when.
 */
class RoleGeocodeCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.google.backend' => 'test-key']);
        Cache::flush();
        // Each street at its own spot, except the two on the same corner.
        Http::fake(['maps.googleapis.com/*' => function (Request $request) {
            $address = $request->data()['address'] ?? '';
            $lat = str_contains($address, '9 Harbour Rd') ? 40.5 : 39.7817;

            return Http::response(['status' => 'OK', 'results' => [[
                'formatted_address' => $address,
                'place_id' => 'ChIJ-fixture',
                'geometry' => ['location' => ['lat' => $lat, 'lng' => -89.6501]],
                'address_components' => [],
            ]]]);
        }]);
    }

    private function mapImage(Role $role): string
    {
        $dir = storage_path('app/map_cache');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $path = $dir.'/'.$role->id.'_fixture.png';
        file_put_contents($path, 'png');

        return $path;
    }

    public function test_both_coordinates_are_kept_as_google_gave_them(): void
    {
        $venue = $this->createVenueWithAddress($this->createOwner())->fresh();

        $this->assertEquals(39.7817, (float) $venue->geo_lat);
        $this->assertEquals(-89.6501, (float) $venue->geo_lon);
    }

    public function test_the_map_images_go_when_the_spot_moves_and_stay_when_it_does_not(): void
    {
        $venue = $this->createVenueWithAddress($this->createOwner());
        $image = $this->mapImage($venue);

        $venue->address1 = '125 Main St';
        $venue->save();
        $this->assertFileExists($image, 'a new address on the same spot keeps the map');

        $venue->address1 = '9 Harbour Rd';
        $venue->save();
        $this->assertFileDoesNotExist($image, 'a new spot is a new map');
        $this->assertEquals(40.5, (float) $venue->fresh()->geo_lat);
    }

    public function test_the_map_images_go_with_the_address(): void
    {
        $venue = $this->createVenueWithAddress($this->createOwner());
        $image = $this->mapImage($venue);

        foreach (['address1', 'address2', 'city', 'state', 'postal_code'] as $column) {
            $venue->{$column} = null;
        }
        $venue->save();

        $this->assertFileDoesNotExist($image);
    }

    public function test_a_select_without_the_country_is_a_narrowed_one(): void
    {
        $venue = $this->createVenueWithAddress($this->createOwner());
        $stored = $venue->fresh()->only(['geo_address', 'geo_lat', 'geo_lon', 'formatted_address', 'google_place_id']);
        $asked = count(Http::recorded());
        Cache::flush();

        $narrowed = Role::query()
            ->select(['id', 'name', 'address1', 'address2', 'city', 'state', 'postal_code', 'geo_address', 'geo_lat'])
            ->findOrFail($venue->id);
        $narrowed->name = 'Renamed';
        $narrowed->save();

        $this->assertSame($asked, count(Http::recorded()), 'nothing asked of Google');
        $this->assertSame($stored, $venue->fresh()->only(array_keys($stored)));
    }
}
