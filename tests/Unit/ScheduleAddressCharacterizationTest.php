<?php

namespace Tests\Unit;

use App\Models\Role;
use App\Services\Schedules\ScheduleAddress;
use Tests\TestCase;

/**
 * Pins how a schedule's address is written, ahead of the move of Role's address methods
 * (REFACTOR_PLAN.md P-B group T): the geocoder's formatted address before the composed one, the
 * short forms (in the reader's language, in English, or in a language asked for, and a venue named
 * after its address said by the address alone), the full address with the country in capitals, and
 * the raw one the geocoder is asked, with the country as stored.
 */
class ScheduleAddressCharacterizationTest extends TestCase
{
    private function venue(array $attrs = []): Role
    {
        return (new Role)->forceFill(array_merge([
            'type' => 'venue',
            'name' => 'Salle',
            'name_en' => 'Hall',
            'address1' => 'Rue 1',
            'address1_en' => 'Street 1',
            'address2' => 'Etage 2',
            'address2_en' => 'Floor 2',
            'city' => 'Ville',
            'city_en' => 'Town',
            'state' => 'Etat',
            'state_en' => 'State',
            'postal_code' => '12345',
            'country_code' => 'fr',
            'translation_language_code' => 'en',
        ], $attrs));
    }

    public function test_the_best_address_prefers_the_geocoders(): void
    {
        $this->assertSame('1 Formatted Way', $this->venue(['formatted_address' => '1 Formatted Way'])->bestAddress());
        $this->assertSame('Rue 1, Etage 2, Ville, Etat, 12345, FR', $this->venue()->bestAddress());
    }

    public function test_the_full_and_raw_addresses(): void
    {
        $this->assertSame('Rue 1, Etage 2, Ville, Etat, 12345, FR', (new ScheduleAddress($this->venue()))->fullAddress());
        $this->assertSame('Rue 1, Etage 2, Ville, Etat, 12345, fr', (new ScheduleAddress($this->venue()))->fullAddressRaw());

        // Nothing but a country is no address at all.
        $bare = ['address1' => null, 'address2' => null, 'city' => null, 'state' => null, 'postal_code' => null];
        $this->assertSame('', (new ScheduleAddress($this->venue($bare)))->fullAddress());
        $this->assertSame('', (new ScheduleAddress($this->venue($bare)))->fullAddressRaw());

        session(['translate' => true]);
        $this->assertSame('Street 1, Floor 2, Town, State, 12345, FR', (new ScheduleAddress($this->venue()))->fullAddress());
        $this->assertSame('Rue 1, Etage 2, Ville, Etat, 12345, fr', (new ScheduleAddress($this->venue()))->fullAddressRaw());
    }

    public function test_the_short_address(): void
    {
        $this->assertSame('Rue 1, Ville', (new ScheduleAddress($this->venue()))->shortAddress());
        $this->assertSame('Ville', (new ScheduleAddress($this->venue(['address1' => null])))->shortAddress());
        $this->assertSame('Rue 1', (new ScheduleAddress($this->venue(['city' => null])))->shortAddress());

        session(['translate' => true]);
        $this->assertSame('Street 1, Town', (new ScheduleAddress($this->venue()))->shortAddress());
    }

    public function test_the_short_venue_in_each_language(): void
    {
        $this->assertSame('Salle | Ville', (new ScheduleAddress($this->venue()))->shortVenue());
        $this->assertSame('Salle | Ville', (new ScheduleAddress($this->venue()))->shortVenue(false));
        $this->assertSame('Hall | Town', (new ScheduleAddress($this->venue()))->shortVenue(true, true));
        $this->assertSame('Hall | Street 1', (new ScheduleAddress($this->venue(['city' => null, 'city_en' => null])))->shortVenue(true, true));
        $this->assertSame('Hall | Town', (new ScheduleAddress($this->venue()))->shortVenue(true, false, 'en'));
        $this->assertSame('Hall | Street 1', (new ScheduleAddress($this->venue(['city' => null, 'city_en' => null])))->shortVenue(true, false, 'en'));
        $this->assertSame('Salle | Ville', (new ScheduleAddress($this->venue()))->shortVenue(true, false, 'fr'));

        session(['translate' => true]);
        $this->assertSame('Hall | Town', (new ScheduleAddress($this->venue()))->shortVenue());
        $this->assertSame('Hall | Street 1', (new ScheduleAddress($this->venue(['city' => null, 'city_en' => null])))->shortVenue());
        $this->assertSame('Salle | Ville', (new ScheduleAddress($this->venue()))->shortVenue(false));
        $this->assertSame('Salle | Rue 1', (new ScheduleAddress($this->venue(['city' => null, 'city_en' => null])))->shortVenue(false));
    }

    public function test_the_short_venue_by_what_it_has(): void
    {
        $this->assertSame('Salle | Rue 1', (new ScheduleAddress($this->venue(['city' => null])))->shortVenue());
        $this->assertSame('Rue 1', (new ScheduleAddress($this->venue(['name' => null, 'city' => null])))->shortVenue());
        $this->assertSame('Ville', (new ScheduleAddress($this->venue(['name' => null, 'address1' => null])))->shortVenue());
        $this->assertSame('', (new ScheduleAddress($this->venue(['name' => null, 'address1' => null, 'city' => null])))->shortVenue());

        // A venue named after its street is said by the address alone, not "address | town".
        $this->assertSame('Rue 1', (new ScheduleAddress($this->venue(['name' => 'Rue 1', 'name_en' => null])))->shortVenue());
    }
}
