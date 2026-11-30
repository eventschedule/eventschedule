<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

class VenueAddressNameTranslationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /**
     * A venue that is only an address, whose name translation differs from its address
     * translation (they are translated separately), has its street corrected.
     */
    public function test_correcting_the_street_does_not_name_the_venue_after_its_old_translated_name(): void
    {
        $venue = $this->createRole($this->createOwner(), 'venue', ['name' => '12 Harbour Road', 'address1' => '12 Harbour Road', 'city' => 'Springfield']);
        DB::table('roles')->where('id', $venue->id)->update(['name_en' => 'Harbour Road 12', 'address1_en' => '12 Harbour Rd']);

        $venue->fresh()->fill(['address1' => '14 Harbour Road'])->save();

        $this->assertSame('14 Harbour Road', $venue->fresh()->name);
    }
}
