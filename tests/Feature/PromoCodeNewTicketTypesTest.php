<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\PromoCode;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Ticket;
use App\Models\TicketPreset;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A promo code limited to "Specific tickets" on a ticket type saved in the same post as the code
 * (a new event, a preset's types, a type just added). Such a type has no id yet, so the form used
 * to post the code's tickets as [null], the save stored [null], and PromoCode::appliesToTicket()
 * then matched no ticket: the code worked for nobody at checkout.
 *
 * An unsaved type carries a key of the page's own (tickets[i][key]), the code's boxes name that
 * key, and the save (App\Actions\Events\Save\SyncTicketSetup) puts the new id in its place before
 * the code is stored. A saved type is still named by its id, as before.
 */
class PromoCodeNewTicketTypesTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $venue;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => false]);

        $this->owner = $this->createOwner();
        $this->venue = $this->createRole($this->owner, 'venue');
    }

    private function eventFields(array $data): array
    {
        return array_merge([
            'name' => 'Gala',
            'starts_at' => now()->addDays(10)->setTime(20, 0)->format('Y-m-d H:i:s'),
            'duration' => 2,
            'schedule_type' => 'one_time',
            'tickets_enabled' => 1,
            'rsvp_enabled' => 0,
            'ticket_currency_code' => 'USD',
            'payment_method' => 'cash',
        ], $data);
    }

    private function store(array $data)
    {
        return $this->actingAs($this->owner)->post(route('event.store', ['subdomain' => $this->venue->subdomain]), $this->eventFields($data));
    }

    private function update(Event $event, array $data)
    {
        return $this->actingAs($this->owner)->put(
            route('event.update', ['subdomain' => $this->venue->subdomain, 'hash' => UrlUtils::encodeId($event->id)]),
            $this->eventFields($data)
        );
    }

    private function code(string $code, array $ticketRefs): array
    {
        return ['code' => $code, 'type' => 'percentage', 'value' => '20', 'is_active' => 1, 'ticket_ids' => json_encode($ticketRefs)];
    }

    private function type(Event $event, string $name): Ticket
    {
        return Ticket::where('event_id', $event->id)->where('type', $name)->where('is_deleted', false)->firstOrFail();
    }

    private function latest(): Event
    {
        return Event::query()->latest('id')->firstOrFail();
    }

    /** One ticket of $ticket bought with $code, paid at the door: what the buyer is asked to pay. */
    private function buy(Event $event, Ticket $ticket, string $code, string $email): Sale
    {
        $this->post(route('event.checkout', ['subdomain' => $this->venue->subdomain]), [
            'event_id' => UrlUtils::encodeId($event->id),
            'name' => 'Buyer',
            'email' => $email,
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
            'promo_code' => $code,
        ]);

        return Sale::where('email', $email)->latest('id')->firstOrFail();
    }

    private function assertDiscountedOnlyFor(Event $event, string $code, string $discounted, string $full): void
    {
        $promo = PromoCode::where('event_id', $event->id)->where('code', $code)->firstOrFail();
        $this->assertSame([$this->type($event, $discounted)->id], $promo->ticket_ids);

        $on = $this->buy($event, $this->type($event, $discounted), $code, 'on@guests.org');
        $this->assertSame($promo->id, (int) $on->promo_code_id);
        $this->assertSame(round((float) $this->type($event, $discounted)->price * 0.8, 2), round((float) $on->payment_amount, 2));

        $off = $this->buy($event, $this->type($event, $full), $code, 'off@guests.org');
        $this->assertNull($off->promo_code_id);
        $this->assertSame(round((float) $this->type($event, $full)->price, 2), round((float) $off->payment_amount, 2));
    }

    public function test_a_code_for_one_of_a_new_events_types_discounts_that_type_and_no_other(): void
    {
        $this->store([
            'tickets' => [
                ['key' => 'new-a1', 'type' => 'VIP', 'price' => '50', 'quantity' => '20'],
                ['key' => 'new-a2', 'type' => 'General', 'price' => '10', 'quantity' => '100'],
            ],
            'promo_codes' => [$this->code('VIPONLY', ['new-a1'])],
        ])->assertSessionHasNoErrors();

        $this->assertDiscountedOnlyFor($this->latest(), 'VIPONLY', 'VIP', 'General');
    }

    public function test_a_code_for_a_type_the_default_preset_gave_a_new_event_discounts_that_type(): void
    {
        $preset = TicketPreset::create(['role_id' => $this->venue->id, 'name' => 'Usual', 'kind' => 'tickets', 'is_default' => true, 'sort_order' => 0, 'settings' => [
            'currency_code' => 'USD', 'payment_method' => 'cash',
            'tickets' => [['type' => 'VIP', 'price' => 50, 'quantity' => 20], ['type' => 'General', 'price' => 10, 'quantity' => 100]],
        ]]);

        // The new event's page starts from the preset's types, none of them saved yet.
        $island = $this->actingAs($this->owner)->get(route('event.create', ['subdomain' => $this->venue->subdomain]))->assertOk()->getContent();
        $this->assertStringContainsString('"type":"General"', $island);

        // What the page posts once General is ticked on the code: the preset's types, each with its key.
        $this->store([
            'ticket_preset_id' => UrlUtils::encodeId($preset->id),
            'tickets' => [
                ['key' => 'new-b1', 'type' => 'VIP', 'price' => '50', 'quantity' => '20'],
                ['key' => 'new-b2', 'type' => 'General', 'price' => '10', 'quantity' => '100'],
            ],
            'promo_codes' => [$this->code('DOOR', ['new-b2'])],
        ])->assertSessionHasNoErrors();

        $this->assertDiscountedOnlyFor($this->latest(), 'DOOR', 'General', 'VIP');
    }

    public function test_a_type_added_beside_a_saved_one_is_named_by_its_key_and_the_saved_one_by_its_id(): void
    {
        $event = $this->createEvent($this->venue, ['tickets_enabled' => true, 'ticket_currency_code' => 'USD', 'payment_method' => 'cash', 'creator_role_id' => $this->venue->id]);
        $general = $this->createTicket($event, ['type' => 'General', 'price' => 10, 'quantity' => 100]);

        $this->update($event, [
            'tickets' => [
                ['id' => $general->id, 'type' => 'General', 'price' => '10', 'quantity' => '100'],
                ['key' => 'new-c1', 'type' => 'VIP', 'price' => '50', 'quantity' => '20'],
                ['key' => 'new-c2', 'type' => 'Student', 'price' => '5', 'quantity' => '20'],
            ],
            'promo_codes' => [$this->code('PAIR', [$general->id, 'new-c1']), $this->code('KIDS', ['new-c2'])],
        ])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(
            [$general->id, $this->type($event, 'VIP')->id],
            PromoCode::where('event_id', $event->id)->where('code', 'PAIR')->firstOrFail()->ticket_ids
        );
        $this->assertDiscountedOnlyFor($event, 'KIDS', 'Student', 'VIP');
    }

    public function test_a_post_that_names_saved_types_by_id_is_stored_as_before(): void
    {
        $event = $this->createEvent($this->venue, ['tickets_enabled' => true, 'ticket_currency_code' => 'USD', 'payment_method' => 'cash', 'creator_role_id' => $this->venue->id]);
        $vip = $this->createTicket($event, ['type' => 'VIP', 'price' => 50, 'quantity' => 20]);
        $general = $this->createTicket($event, ['type' => 'General', 'price' => 10, 'quantity' => 100]);

        $this->update($event, [
            'tickets' => [
                ['id' => $vip->id, 'type' => 'VIP', 'price' => '50', 'quantity' => '20'],
                ['id' => $general->id, 'type' => 'General', 'price' => '10', 'quantity' => '100'],
            ],
            'promo_codes' => [$this->code('VIPONLY', [$vip->id])],
        ])->assertSessionHasNoErrors();

        $this->assertDiscountedOnlyFor($event, 'VIPONLY', 'VIP', 'General');
    }

    public function test_a_refused_save_gives_the_page_back_the_keys_the_code_names(): void
    {
        $this->store([
            'name' => str_repeat('x', 300),
            'tickets' => [
                ['key' => 'new-d1', 'type' => 'VIP', 'price' => '50', 'quantity' => '20'],
                ['key' => 'new-d2', 'type' => 'General', 'price' => '10', 'quantity' => '100'],
            ],
            'promo_codes' => [$this->code('VIPONLY', ['new-d1'])],
        ])->assertSessionHasErrors('name');

        $page = $this->actingAs($this->owner)->get(route('event.create', ['subdomain' => $this->venue->subdomain]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/"key":"new-d1"[^}]*"type":"VIP"|"type":"VIP"[^}]*"key":"new-d1"/', $page);
        $this->assertStringContainsString('"ticket_ids":["new-d1"]', $page);
    }
}
