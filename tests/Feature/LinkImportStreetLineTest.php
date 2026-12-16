<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Ai\GeminiClient;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A link's venue arrives with its street line only, whichever reader gave it.
 *
 * The model put the whole address in the street field ("12 High Street, Manchester M1 1AA,
 * United Kingdom"), and so do ticket sites in schema.org's streetAddress. It became the venue's
 * address1, the venue page printed the city and postcode twice, and the next import of the same
 * venue was not matched by its street. StreetLineTest holds the rule; this holds that every
 * source passes through it.
 *
 * Every address is an IP literal, as in LinkImportParseTest, so Http::fake() sees every request.
 */
class LinkImportStreetLineTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const PAGE = 'https://93.184.216.34/whats-on';

    private User $owner;

    private Role $role;

    private array $prompts = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-10-10 16:00:00', 'UTC'));
        Http::preventStrayRequests();
        config(['services.google.gemini_key' => null, 'services.openai.api_key' => null, 'app.hosted' => true]);

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'curator', ['timezone' => 'Europe/London']);
        $this->actingAs($this->owner);
    }

    protected function tearDown(): void
    {
        GeminiClient::fakeResponses(null);

        parent::tearDown();
    }

    private function servePage(string $html): void
    {
        Http::fake(['93.184.216.34/whats-on' => Http::response($html, 200, ['Content-Type' => 'text/html; charset=utf-8'])]);
    }

    private function parse(array $extra = [])
    {
        return $this->postJson(route('event.parse', ['subdomain' => $this->role->subdomain]), ['source_url' => self::PAGE] + $extra);
    }

    public function test_a_street_address_holding_the_whole_address_imports_the_street_only(): void
    {
        $event = ['@context' => 'https://schema.org', '@type' => 'MusicEvent', 'name' => 'Jazz Night',
            'startDate' => '2026-10-20T20:00:00+01:00',
            'location' => ['@type' => 'Place', 'name' => 'The Hall', 'address' => ['@type' => 'PostalAddress',
                'streetAddress' => 'Unit 4, 12 High Street, Manchester, M1 1AA, United Kingdom',
                'addressLocality' => 'Manchester', 'postalCode' => 'M1 1AA', 'addressCountry' => 'GB']]];
        $this->servePage('<html><head><script type="application/ld+json">'.json_encode($event).'</script></head><body><p>Jazz</p></body></html>');

        $response = $this->parse()->assertOk();

        $this->assertSame('page', $response->json('meta.source'));
        $this->assertSame('Unit 4, 12 High Street', $response->json('parsed.0.event_address'));
        $this->assertSame('Manchester', $response->json('parsed.0.event_city'));
        $this->assertSame('M1 1AA', $response->json('parsed.0.event_postal_code'));
    }

    public function test_a_postal_code_in_the_street_address_moves_to_its_own_field(): void
    {
        // As DICE writes it: the whole address in streetAddress, a city, and no postalCode.
        $event = ['@context' => 'https://schema.org', '@type' => 'MusicEvent', 'name' => 'Folk Night',
            'startDate' => '2026-12-22T19:30:00+00:00',
            'location' => ['@type' => 'Place', 'name' => 'Dead Wax', 'address' => ['@type' => 'PostalAddress',
                'streetAddress' => '18 Saint Georges Street, Norwich, NR3 1BA, United Kingdom',
                'addressLocality' => 'Norwich', 'addressCountry' => 'GB']]];
        $this->servePage('<html><head><script type="application/ld+json">'.json_encode($event).'</script></head><body><p>Folk</p></body></html>');

        $response = $this->parse()->assertOk();

        $this->assertSame('18 Saint Georges Street', $response->json('parsed.0.event_address'));
        $this->assertSame('Norwich', $response->json('parsed.0.event_city'));
        $this->assertSame('NR3 1BA', $response->json('parsed.0.event_postal_code'));
    }

    public function test_an_address_string_with_no_city_field_is_left_whole(): void
    {
        $event = ['@context' => 'https://schema.org', '@type' => 'MusicEvent', 'name' => 'Jazz Night',
            'startDate' => '2026-10-20T20:00:00+01:00',
            'location' => ['@type' => 'Place', 'name' => 'The Hall', 'address' => '12 High Street, Manchester M1 1AA']];
        $this->servePage('<html><head><script type="application/ld+json">'.json_encode($event).'</script></head><body><p>Jazz</p></body></html>');

        $this->parse()->assertOk()->assertJsonPath('parsed.0.event_address', '12 High Street, Manchester M1 1AA');
    }

    public function test_the_models_street_field_loses_the_city_postal_code_and_country(): void
    {
        $this->servePage('<html><head><title>Jazz Night</title></head><body><main><p>Jazz Night at The Hall, '
            .'12 High Street, Manchester M1 1AA, on 20 October at 8pm.</p></main></body></html>');
        config(['services.google.gemini_key' => 'test-key']);
        GeminiClient::fakeResponses(function ($prompt) {
            $this->prompts[] = $prompt;

            return [[
                'event_name' => 'Jazz Night', 'event_date_time' => '2026-10-20 20:00', 'venue_name' => 'The Hall',
                'event_address' => '12 High Street, Manchester M1 1AA, United Kingdom',
                'event_city' => 'Manchester', 'event_postal_code' => 'M1 1AA', 'event_country_code' => 'gb',
            ]];
        });

        $response = $this->parse()->assertOk();

        $this->assertSame('page_ai', $response->json('meta.source'));
        $this->assertSame('12 High Street', $response->json('parsed.0.event_address'));
        // And the model is told where each part goes.
        $this->assertStringContainsString('Never include the city, state or region, postal code or country', $this->prompts[0]);
    }
}
