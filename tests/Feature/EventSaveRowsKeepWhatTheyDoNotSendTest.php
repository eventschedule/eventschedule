<?php

namespace Tests\Feature;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\Event;
use App\Models\EventPart;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The owner's decision 1 on the SaveEvent input (2026-11-30): a ticket type, add-on or agenda part
 * a save is sent with its id keeps every field the row did not send (App\Actions\Events\Save\StoredRows).
 * Until then only the API had that, through its own carry-over; any other caller lost what it left
 * out, and an add-on or part sent without its name was dropped and deleted. The form posts every
 * field, so it is unchanged.
 */
class EventSaveRowsKeepWhatTheyDoNotSendTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function save(User $owner, Role $schedule, array $fields, Event $event): Event
    {
        $this->actingAs($owner);
        $request = new Request(array_merge([
            'name' => 'Rows',
            'starts_at' => '2026-08-15 20:00:00',
            'duration' => 2,
            'schedule_type' => 'one_time',
        ], $fields));
        $request->setUserResolver(fn () => $owner);
        $this->app->instance('request', $request);

        return app(SaveEvent::class)->handle(SaveEventInput::fromRequest($schedule, $request, $event, true, 'America/New_York'))->event;
    }

    public function test_a_ticket_type_sent_with_only_a_new_price_keeps_the_rest(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['tickets_enabled' => true]);
        $ticket = $this->createTicket($event, ['type' => 'Balcony', 'price' => 20, 'quantity' => 40, 'max_per_order' => 4, 'description' => 'Upstairs']);

        $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [['id' => $ticket->id, 'price' => '25']],
        ], $event);

        $fresh = $ticket->fresh();
        $this->assertFalse((bool) $fresh->is_deleted);
        $this->assertSame('Balcony', $fresh->type);
        $this->assertSame(25.0, (float) $fresh->price);
        $this->assertSame(40, (int) $fresh->quantity);
        $this->assertSame(4, (int) $fresh->max_per_order);
        $this->assertSame('Upstairs', $fresh->description);
    }

    public function test_a_field_sent_empty_is_still_cleared(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['tickets_enabled' => true]);
        $ticket = $this->createTicket($event, ['type' => 'Balcony', 'price' => 20, 'description' => 'Upstairs']);

        $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [['id' => $ticket->id, 'description' => null]],
        ], $event);

        $this->assertNull($ticket->fresh()->description);
        $this->assertSame('Balcony', $ticket->fresh()->type);
    }

    public function test_an_add_on_sent_without_its_name_is_kept_with_it(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['tickets_enabled' => true]);
        $this->createTicket($event, ['type' => 'General', 'price' => 10]);
        $addon = $this->createTicket($event, ['type' => 'Parking', 'price' => 5, 'quantity' => 20, 'url' => 'https://park.example/info', 'is_addon' => true]);

        $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'addons' => [['id' => $addon->id, 'price' => '6']],
        ], $event);

        $fresh = $addon->fresh();
        $this->assertFalse((bool) $fresh->is_deleted);
        $this->assertSame('Parking', $fresh->type);
        $this->assertSame(6.0, (float) $fresh->price);
        $this->assertSame(20, (int) $fresh->quantity);
        $this->assertSame('https://park.example/info', $fresh->url);
    }

    public function test_an_agenda_part_sent_without_its_name_is_kept_with_it(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule);
        $part = EventPart::create(['event_id' => $event->id, 'name' => 'Opening', 'description' => 'Doors', 'sort_order' => 0]);

        $this->save($owner, $schedule, [
            'event_parts' => [['id' => $part->id, 'start_time' => '19:00']],
        ], $event);

        $fresh = EventPart::find($part->id);
        $this->assertNotNull($fresh);
        $this->assertSame('Opening', $fresh->name);
        $this->assertSame('Doors', $fresh->description);
        $this->assertStringStartsWith('19:00', (string) $fresh->start_time);
    }

    public function test_a_row_naming_another_events_ticket_takes_nothing_from_it(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['tickets_enabled' => true]);
        $other = $this->createEvent($schedule, ['tickets_enabled' => true]);
        $foreign = $this->createTicket($other, ['type' => 'Foreign', 'price' => 99, 'quantity' => 7]);

        $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [['id' => $foreign->id, 'price' => '1']],
        ], $event);

        $this->assertSame(99.0, (float) $foreign->fresh()->price);
        $this->assertSame(0, Ticket::where('event_id', $event->id)->where('type', 'Foreign')->count());
    }
}
