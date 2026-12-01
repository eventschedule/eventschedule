<?php

namespace Tests\Feature\Characterization;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The schedule form's Validate button (RoleController::validateAddress()), pinned before it is
 * shaped (docs/REFACTOR_PLAN.md, lane 12): the address it reads from the posted fields, every
 * answer it gives, and how Google's parts become the form's fields. GeocodingCostTest holds what
 * it costs.
 */
class ValidateAddressCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.backend' => 'test-key']);
        Cache::flush();
    }

    private function google(array $components, float $lat = 32.08, float $lng = 34.78): void
    {
        Http::fake(['maps.googleapis.com/*' => Http::response(['status' => 'OK', 'results' => [[
            'formatted_address' => 'ignored',
            'place_id' => 'ChIJ-fixture',
            'geometry' => ['location' => ['lat' => $lat, 'lng' => $lng]],
            'address_components' => $components,
        ]]])]);
    }

    public function test_every_part_becomes_its_field(): void
    {
        $this->google([
            ['long_name' => '12', 'short_name' => '12', 'types' => ['street_number']],
            ['long_name' => 'Dizengoff Street', 'short_name' => 'Dizengoff St', 'types' => ['route']],
            ['long_name' => 'Old North', 'short_name' => 'Old North', 'types' => ['sublocality_level_1', 'sublocality', 'political']],
            ['long_name' => 'Tel Aviv-Yafo', 'short_name' => 'TLV', 'types' => ['locality', 'political']],
            ['long_name' => 'Tel Aviv District', 'short_name' => 'TA', 'types' => ['administrative_area_level_1', 'political']],
            ['long_name' => 'Israel', 'short_name' => 'IL', 'types' => ['country', 'political']],
            ['long_name' => '6433222', 'short_name' => '6433222', 'types' => ['postal_code']],
        ]);

        $this->actingAs($this->createOwner())
            ->postJson(route('validate_address'), ['address1' => '12 Dizengoff', 'city' => 'Tel Aviv', 'country_code' => 'il'])
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'data' => [
                    'address1' => '12 Dizengoff Street',
                    'address2' => 'Old North',
                    'city' => 'Tel Aviv-Yafo',
                    'state' => 'Tel Aviv District',
                    'postal_code' => '6433222',
                    'country' => 'IL',
                    'formatted_address' => '12 Dizengoff Street Tel Aviv-Yafo Tel Aviv District 6433222',
                    'lat' => 32.08,
                    'lng' => 34.78,
                ],
            ]);

        $this->assertSame('12 Dizengoff, Tel Aviv, IL', Http::recorded()[0][0]->data()['address']);
    }

    /** No locality: the city is the sublocality; missing parts are empty strings; no street number trims. */
    public function test_a_missing_part_is_empty_and_the_city_falls_back(): void
    {
        $this->google([
            ['long_name' => 'Main Road', 'short_name' => 'Main Rd', 'types' => ['route']],
            ['long_name' => 'Brooklyn', 'short_name' => 'Brooklyn', 'types' => ['sublocality_level_1', 'sublocality', 'political']],
            ['long_name' => 'United States', 'short_name' => 'US', 'types' => ['country', 'political']],
        ]);

        $this->actingAs($this->createOwner())
            ->postJson(route('validate_address'), ['address1' => 'Main Road', 'country_code' => 'us'])
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'data' => [
                    'address1' => 'Main Road',
                    'address2' => 'Brooklyn',
                    'city' => 'Brooklyn',
                    'state' => '',
                    'postal_code' => '',
                    'country' => 'US',
                    'formatted_address' => 'Main Road Brooklyn  ',
                    'lat' => 32.08,
                    'lng' => 34.78,
                ],
            ]);
    }

    /** A part listed twice: the last one wins. */
    public function test_the_last_of_a_repeated_part_wins(): void
    {
        $this->google([
            ['long_name' => 'First Town', 'short_name' => 'FT', 'types' => ['locality']],
            ['long_name' => 'Second Town', 'short_name' => 'ST', 'types' => ['locality']],
        ]);

        $this->actingAs($this->createOwner())
            ->postJson(route('validate_address'), ['city' => 'Town'])
            ->assertOk()
            ->assertJsonPath('data.city', 'Second Town')
            ->assertJsonPath('data.address1', '')
            ->assertJsonPath('data.country', '');
    }

    public function test_no_address_is_a_400_and_asks_nobody(): void
    {
        Http::fake();

        $this->actingAs($this->createOwner())
            ->postJson(route('validate_address'), ['name' => 'Hall'])
            ->assertStatus(400)
            ->assertExactJson(['error' => 'No address provided']);

        Http::assertNothingSent();
    }

    public function test_without_a_key_it_says_so(): void
    {
        config(['services.google.backend' => '']);
        Http::fake();

        $this->actingAs($this->createOwner())
            ->postJson(route('validate_address'), ['address1' => '1 Main St', 'city' => 'Springfield'])
            ->assertStatus(500)
            ->assertExactJson(['error' => 'Geocoding service not configured']);
    }

    public function test_an_address_google_cannot_find_is_a_400(): void
    {
        Http::fake(['maps.googleapis.com/*' => Http::response(['status' => 'ZERO_RESULTS', 'results' => []])]);

        $this->actingAs($this->createOwner())
            ->postJson(route('validate_address'), ['address1' => 'Nowhere 1', 'city' => 'Springfield'])
            ->assertStatus(400)
            ->assertExactJson(['error' => 'Address validation failed']);
    }

    public function test_a_failure_in_transit_is_a_500(): void
    {
        Http::fake(['maps.googleapis.com/*' => Http::response([], 503)]);

        $this->actingAs($this->createOwner())
            ->postJson(route('validate_address'), ['address1' => '1 Main St', 'city' => 'Springfield'])
            ->assertStatus(500)
            ->assertExactJson(['error' => 'Failed to validate address']);
    }
}
