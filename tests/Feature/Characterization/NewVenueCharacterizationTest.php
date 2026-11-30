<?php

namespace Tests\Feature\Characterization;

use App\Services\Events\NewVenue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The venue schedule made for a place no schedule stands for yet (EventRepo::makeVenue(),
 * docs/REFACTOR_PLAN.md S3.1), beyond ScheduleAlwaysNamedTest: what it keeps of the details it is
 * handed.
 */
class NewVenueCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_it_keeps_the_details_it_is_handed(): void
    {
        $talent = $this->createRole($this->createOwner(), 'talent', ['country_code' => 'us', 'language_code' => 'en']);

        $venue = app(NewVenue::class)->make([
            'name' => 'Harbour Hall', 'email' => 'hall@example.test', 'phone' => '', 'address1' => '12 Harbour Road',
            'city' => 'Springfield', 'country_code' => 'GB', 'language_code' => 'he', 'website' => 'https://hall.example.test',
        ], $talent, 'Europe/London');

        $this->assertSame('venue', $venue->type);
        $this->assertSame('https://hall.example.test', $venue->website);
        $this->assertSame('hall@example.test', $venue->email);
        $this->assertNull($venue->phone, 'a blank number is none');
        $this->assertSame('gb', $venue->country_code);
        $this->assertSame('he', $venue->language_code);
        $this->assertSame('Europe/London', $venue->timezone);
        $this->assertSame('#ffffff', $venue->font_color);
        $this->assertFalse($venue->isClaimed());
    }
}
