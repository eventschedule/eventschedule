<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Services\Ai\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What app:import-curator-events saves: a curator reads the pages it is configured with, and each
 * event page the model reads becomes an event on the curator, linked back to its page, at the venue
 * and with the performers the model named, which the curator's owner then follows (the save's
 * followNewRoles). The pages are faked, and so is the model (GeminiClient::fakeResponses()).
 */
class ImportCuratorEventsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const SITE = 'https://93.184.216.34';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.gemini_key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake([
            '93.184.216.34/robots.txt' => Http::response('', 404),
            '93.184.216.34/whats-on' => Http::response('<html><body><a href="/events/spring-gala">Spring gala</a></body></html>'),
            '93.184.216.34/events/spring-gala' => Http::response('<html><head><title>Spring Gala</title></head><body><h1>Spring Gala</h1><p>At the Riverside Hall, with the Lantern Trio.</p></body></html>'),
        ]);
        GeminiClient::fakeResponses(fn () => [[
            'event_name' => 'Spring Gala',
            'event_date_time' => now()->addMonths(3)->format('Y-m-d').' 19:00',
            'event_details' => 'An evening of music.',
            'venue_name' => 'Riverside Hall',
            'event_address' => '1 River Road',
            'event_city' => 'Springfield',
            'event_country_code' => 'US',
            'performers' => [['name' => 'Lantern Trio']],
        ]]);
    }

    protected function tearDown(): void
    {
        GeminiClient::fakeResponses(null);
        parent::tearDown();
    }

    public function test_an_event_page_becomes_an_event_on_the_curator_with_its_venue_and_performers_followed(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createRole($owner, 'curator');
        $curator->forceFill(['import_config' => ['urls' => [self::SITE.'/whats-on'], 'cities' => []]])->saveQuietly();

        $this->artisan('app:import-curator-events', ['--role_id' => $curator->id])->assertSuccessful();

        $event = Event::where('name', 'Spring Gala')->sole();
        $this->assertSame(self::SITE.'/events/spring-gala', $event->registration_url);
        $this->assertTrue($event->roles()->where('roles.id', $curator->id)->exists());

        $venue = Role::where('type', 'venue')->where('name', 'Riverside Hall')->sole();
        $act = Role::where('type', 'talent')->where('name', 'Lantern Trio')->sole();
        $this->assertTrue($event->roles()->where('roles.id', $venue->id)->exists());
        $this->assertTrue($event->roles()->where('roles.id', $act->id)->exists());

        // The schedules the import made are followed by the curator's owner.
        $this->assertTrue($owner->roles()->where('roles.id', $venue->id)->exists());
        $this->assertTrue($owner->roles()->where('roles.id', $act->id)->exists());
    }
}
