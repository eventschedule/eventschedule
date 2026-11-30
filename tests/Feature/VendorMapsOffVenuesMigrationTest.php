<?php

namespace Tests\Feature;

use App\Models\VendorMap;
use App\Services\VendorMaps\VendorMapBand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A curator could set up a vendor map under v1.0.149; since 8a5709b70 no owner door reaches one,
 * while the public doors asked only that it was switched on. The migration switches such maps
 * off, which closes the map, its picture, the band and the claims, and leaves a venue's alone.
 */
class VendorMapsOffVenuesMigrationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_a_curators_map_is_switched_off_and_a_venues_is_left_alone(): void
    {
        $venue = $this->createRole($this->createOwner(), 'venue', ['name' => 'Riverside Market']);
        $curator = $this->createRole($this->createOwner(), 'curator', ['name' => 'City Markets']);
        $venueMap = VendorMap::create(['role_id' => $venue->id, 'kind' => 'market']);
        $curatorMap = VendorMap::create(['role_id' => $curator->id, 'kind' => 'market']);
        $this->assertTrue((bool) $curatorMap->fresh()->enabled);

        (require database_path('migrations/2026_11_30_000001_turn_off_vendor_maps_off_venues.php'))->up();

        $this->assertFalse((bool) $curatorMap->fresh()->enabled);
        $this->assertTrue((bool) $venueMap->fresh()->enabled);
        $this->assertNotNull($curatorMap->fresh(), 'nothing is deleted');
    }

    public function test_the_curators_public_map_address_no_longer_answers_as_a_map(): void
    {
        $curator = $this->createRole($this->createOwner(), 'curator', ['name' => 'City Markets']);
        VendorMap::create(['role_id' => $curator->id, 'kind' => 'market']);

        (require database_path('migrations/2026_11_30_000001_turn_off_vendor_maps_off_venues.php'))->up();

        $this->assertNull(VendorMapBand::forSchedule($curator->fresh()));
    }
}
