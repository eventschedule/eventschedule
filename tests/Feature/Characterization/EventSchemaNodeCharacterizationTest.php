<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Services\Events\Occurrences;
use App\View\Events\EventSchema;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * EventSchema::schemaNode() and its parts, called directly, where the planted breaks of the nets for
 * moving them out of the model found nothing holding them (REFACTOR_PLAN.md P-B).
 * GuestEventSchemaRulesTest reads the node off the guest page and holds the rest.
 */
class EventSchemaNodeCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_the_full_node_carries_its_context_and_description_and_the_compact_one_neither(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'description' => 'A night of *music*.']);

        $full = (new EventSchema($event->fresh()))->schemaNode(null, $role, 'en');
        $this->assertSame('https://schema.org', $full['@context']);
        $this->assertSame('A night of music.', $full['description']);

        $compact = (new EventSchema($event->fresh()))->schemaNode(null, $role, 'en', compact: true);
        $this->assertArrayNotHasKey('@context', $compact);
        $this->assertArrayNotHasKey('description', $compact);
        $this->assertSame('Event', $compact['@type']);
    }

    public function test_the_name_is_the_one_stored_for_the_language_asked(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['language_code' => 'es']);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'Noche de jazz']);
        Event::whereKey($event->id)->update(['name_en' => 'Jazz night']);

        $this->assertSame('Jazz night', (new EventSchema($event->fresh()))->schemaNode(null, $role, 'en')['name']);
        $this->assertSame('Noche de jazz', (new EventSchema($event->fresh()))->schemaNode(null, $role, 'es')['name']);
    }

    public function test_a_series_page_with_no_date_offers_nothing_and_a_dated_one_does(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createRecurringEvent($role, [
            'creator_role_id' => $role->id,
            'rsvp_enabled' => true,
            'rsvp_limit' => 50,
        ]);
        $event = $event->fresh();
        $date = (new Occurrences($event))->occurrencesAfter(null, 1)[0];

        $series = (new EventSchema($event))->schemaNode(null, $role, 'en');
        $this->assertArrayNotHasKey('offers', $series);
        $this->assertTrue($series['isAccessibleForFree']);

        $dated = (new EventSchema($event->fresh()))->schemaNode($date, $role, 'en');
        $this->assertSame('Offer', $dated['offers']['@type']);
        $this->assertSame(0, $dated['offers']['price']);
    }

    public function test_a_ticket_offer_carries_its_price_as_a_number(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'tickets_enabled' => true, 'ticket_currency_code' => 'USD']);
        $this->createTicket($event, ['type' => 'General', 'price' => 12.5]);

        $offer = (new EventSchema($event->fresh()))->schemaNode(null, $role, 'en')['offers'];

        $this->assertSame(12.5, $offer['price']);
        $this->assertSame('USD', $offer['priceCurrency']);
    }

    public function test_paid_tickets_not_yet_on_sale_are_no_offer_where_the_plan_cannot_sell_them(): void
    {
        $role = $this->createFreeRole();
        $this->assertFalse($role->fresh()->isPro());
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'tickets_enabled' => true, 'ticket_currency_code' => 'USD']);
        $this->createTicket($event, ['type' => 'General', 'price' => 20, 'sales_start_at' => now()->addDays(2)]);

        $node = (new EventSchema($event->fresh()))->schemaNode(null, $role, 'en');

        $this->assertArrayNotHasKey('offers', $node);
    }

    public function test_paid_tickets_not_yet_on_sale_are_offered_where_the_plan_can_sell_them(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'tickets_enabled' => true, 'ticket_currency_code' => 'USD']);
        $this->createTicket($event, ['type' => 'General', 'price' => 20, 'sales_start_at' => now()->addDays(2)]);

        $node = (new EventSchema($event->fresh()))->schemaNode(null, $role, 'en');

        $this->assertSame('Offer', $node['offers']['@type']);
    }

    public function test_an_outside_registration_link_is_an_offer_only_while_tickets_are_off(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, [
            'creator_role_id' => $role->id,
            'registration_url' => 'https://tickets.example.com/show',
            'ticket_price' => 15,
            'ticket_currency_code' => 'USD',
        ]);

        $offer = (new EventSchema($event->fresh()))->schemaNode(null, $role, 'en')['offers'];
        $this->assertSame('https://tickets.example.com/show', $offer['url']);
        $this->assertSame(15.0, $offer['price']);

        // Tickets switched on with no ticket types: neither branch offers anything.
        Event::whereKey($event->id)->update(['tickets_enabled' => true]);
        $this->assertArrayNotHasKey('offers', (new EventSchema($event->fresh()))->schemaNode(null, $role, 'en'));
    }

    public function test_an_offer_is_valid_from_publication_else_creation(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'rsvp_enabled' => true, 'rsvp_limit' => 20]);

        Event::whereKey($event->id)->update(['published_at' => '2026-01-02 03:04:05']);
        $this->assertSame(Carbon::parse('2026-01-02 03:04:05')->toIso8601String(), (new EventSchema($event->fresh()))->schemaNode(null, $role, 'en')['offers']['validFrom']);

        Event::whereKey($event->id)->update(['published_at' => null]);
        $fresh = $event->fresh();
        $this->assertSame($fresh->created_at->toIso8601String(), (new EventSchema($fresh))->schemaNode(null, $role, 'en')['offers']['validFrom']);
    }

    public function test_an_all_day_event_is_on_sale_all_its_day_whatever_its_length(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 15:00:00', 'UTC'));
        $role = $this->createRole($this->createOwner(), 'venue', ['timezone' => 'UTC']);
        $event = $this->createEvent($role, [
            'creator_role_id' => $role->id,
            'duration' => 1,
            'registration_url' => 'https://tickets.example.com/day',
            'ticket_price' => 10,
        ])->fresh();
        // starts_at is a DATETIME column: a bare date lives only in memory (an import, an API payload).
        $event->starts_at = '2026-12-10';

        $this->assertSame('Offer', (new EventSchema($event))->schemaNode(null, $role, 'en')['offers']['@type']);

        Carbon::setTestNow(Carbon::parse('2026-12-11 00:30:00', 'UTC'));
        $this->assertArrayNotHasKey('offers', (new EventSchema($event))->schemaNode(null, $role, 'en'));
    }

    public function test_the_translated_page_names_its_language_in_every_url_it_gives(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['language_code' => 'es']);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'rsvp_enabled' => true, 'rsvp_limit' => 20]);

        $node = (new EventSchema($event->fresh()))->schemaNode(null, $role, 'en');
        $this->assertSame($event->fresh()->getCanonicalUrl().'?lang=en', $node['url']);
        $this->assertSame($event->fresh()->getCanonicalUrl().'?lang=en&rsvp=true', $node['offers']['url']);

        $own = (new EventSchema($event->fresh()))->schemaNode(null, $role, 'es');
        $this->assertSame($event->fresh()->getCanonicalUrl(), $own['url']);
        $this->assertSame($event->fresh()->getCanonicalUrl().'?rsvp=true', $own['offers']['url']);
    }

    public function test_a_long_description_is_cut_at_the_ceiling(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $long = trim(str_repeat('Words of the evening. ', 400));
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'description' => $long]);

        $description = (new EventSchema($event->fresh()))->getSchemaDescription('en', $role);

        $this->assertLessThanOrEqual(Event::SCHEMA_DESCRIPTION_MAX, mb_strlen($description));
        $this->assertGreaterThan(Event::SCHEMA_DESCRIPTION_MAX - 100, mb_strlen($description));
    }
}
