<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the Eventbrite import saves (EventbriteController::import()): an event marked as imported from
 * Eventbrite, in the import run the page is part of, with its tickets, at the venue Eventbrite names,
 * and without making the importer a follower of that venue. Nothing is fetched from Eventbrite but
 * the description, which is faked.
 */
class EventbriteImportSaveTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['www.eventbriteapi.com/*' => Http::response(['description' => '<p>From Eventbrite</p>'])]);
    }

    public function test_an_imported_event_is_marked_batched_ticketed_and_leaves_the_new_venue_unfollowed(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');

        $this->actingAs($owner)
            ->withSession(['import_run.'.$schedule->id => ['batch' => 'run-abc', 'started_at' => now()->getTimestamp()]])
            ->postJson(route('event.eventbrite_import', ['subdomain' => $schedule->subdomain]), [
                'token' => 'eb-token',
                'eventbrite_id' => '12345',
                'name' => 'Imported Night',
                'start_local' => '2026-09-10 20:00:00',
                'duration' => 3,
                'currency' => 'USD',
                'tickets' => [['type' => 'Early bird', 'quantity' => 30, 'price' => 12]],
                'venue' => ['name' => 'Eventbrite Hall', 'address1' => '1 Main St', 'city' => 'Springfield', 'country_code' => 'US'],
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $event = Event::where('name', 'Imported Night')->sole();
        $this->assertSame(Event::IMPORT_EVENTBRITE, $event->import_source);
        $this->assertSame('run-abc', $event->import_batch);
        $this->assertTrue((bool) $event->tickets_enabled);
        $this->assertSame(['Early bird'], $event->tickets()->pluck('type')->all());

        $venue = Role::where('type', 'venue')->where('name', 'Eventbrite Hall')->sole();
        $this->assertTrue($event->roles()->where('roles.id', $venue->id)->exists());
        $this->assertFalse($owner->roles()->where('roles.id', $venue->id)->exists(), 'the importer does not follow a venue the import made');
    }

    /**
     * A free Eventbrite event carries no currency (EventbriteController reads `$raw['currency'] ?? null`),
     * and the import's validation allows that, but `events.ticket_currency_code` is NOT NULL with a
     * USD default (2025_01_05_113546_add_stripe), so passing the null on refused the whole save.
     */
    public function test_an_event_without_a_currency_is_imported_with_the_default(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');

        $this->actingAs($owner)
            ->postJson(route('event.eventbrite_import', ['subdomain' => $schedule->subdomain]), [
                'token' => 'eb-token',
                'eventbrite_id' => '67890',
                'name' => 'Free Night',
                'start_local' => '2026-09-11 20:00:00',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame('USD', Event::where('name', 'Free Night')->sole()->ticket_currency_code);
    }

    /**
     * When Eventbrite refuses the description (an expired token, say), the import answers with its
     * own message. `$imageFilename` was first set after that fetch, so the catch block that tidies
     * the image up read a variable that did not exist, and the person got a bare server error.
     */
    public function test_a_refused_description_is_answered_with_the_import_message(): void
    {
        Http::swap(new HttpFactory);
        Http::preventStrayRequests();
        Http::fake(['www.eventbriteapi.com/*' => Http::response(['error' => 'INVALID_AUTH'], 401)]);

        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');

        $this->actingAs($owner)
            ->postJson(route('event.eventbrite_import', ['subdomain' => $schedule->subdomain]), [
                'token' => 'expired-token',
                'eventbrite_id' => '13579',
                'name' => 'Refused Night',
                'start_local' => '2026-09-12 20:00:00',
            ])
            ->assertStatus(500)
            ->assertExactJson(['error' => __('messages.eventbrite_import_failed')]);

        $this->assertFalse(Event::where('name', 'Refused Night')->exists());
    }
}
