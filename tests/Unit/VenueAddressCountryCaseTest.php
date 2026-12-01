<?php

namespace Tests\Unit;

use App\Models\Role;
use App\Services\Schedules\ScheduleAddress;
use Tests\TestCase;

/**
 * The country code is stored lowercase. The address a reader sees (ticket mail, the ticket page,
 * calendar locations) writes it as on a letter; the one geocoding is keyed by keeps the stored
 * form, so no venue is geocoded again because of the change.
 */
class VenueAddressCountryCaseTest extends TestCase
{
    private function venue(): Role
    {
        return (new Role)->forceFill([
            'type' => 'venue',
            'address1' => '5 Harbor Rd',
            'city' => 'Jaffa',
            'country_code' => 'us',
        ]);
    }

    public function test_the_address_a_reader_sees_writes_the_country_in_capitals(): void
    {
        $this->assertSame('5 Harbor Rd, Jaffa, US', (new ScheduleAddress($this->venue()))->fullAddress());
        $this->assertSame('5 Harbor Rd, Jaffa, US', $this->venue()->bestAddress());
    }

    public function test_the_address_geocoding_is_keyed_by_is_unchanged(): void
    {
        $this->assertSame('5 Harbor Rd, Jaffa, us', (new ScheduleAddress($this->venue()))->fullAddressRaw());
    }
}
