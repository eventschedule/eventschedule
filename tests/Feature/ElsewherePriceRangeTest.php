<?php

namespace Tests\Feature;

use App\Http\Controllers\Traits\CalendarDataTrait;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Ai\EventParser;
use App\Services\Graphics\EventTextGenerator;
use App\Services\Ticketing\EventSelling;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;
use App\View\Events\EventPrices;
use App\View\Events\EventSchema;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A price range under "Tickets elsewhere": `ticket_price` is the lowest, `ticket_price_max` the
 * optional top (App\Services\Ticketing\ElsewherePrice). The form saves it, a refused save gives it
 * back, "Not needed" clears it, and every place that prints the price says the range in the words
 * tickets sold here already use (EventPrices::priceWording()).
 */
class ElsewherePriceRangeTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const LINK = 'https://tickets.example.org/e/42';

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true]);
        $this->travelTo(Carbon::parse('2026-09-24 09:00:00', 'UTC'));
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['subdomain' => 'rangehall', 'name' => 'Range Hall', 'language_code' => 'en']);
    }

    private function external(array $attrs = []): Event
    {
        return $this->createEvent($this->role, array_merge([
            'name' => 'Jazz Night',
            'creator_role_id' => $this->role->id,
            'registration_url' => self::LINK,
            'ticket_currency_code' => 'ILS',
            'ticket_price' => 60,
            'ticket_price_max' => 80,
            'tickets_enabled' => false,
            'starts_at' => Carbon::now()->addDays(10)->format('Y-m-d H:i:s'),
            'duration' => 2,
        ], $attrs));
    }

    private function editUrl(Event $event): string
    {
        return route('event.edit', ['subdomain' => 'rangehall', 'hash' => UrlUtils::encodeId($event->id)]);
    }

    /** A save from the event form's Tickets tab, with "Tickets elsewhere" chosen. */
    private function save(Event $event, array $data)
    {
        return $this->actingAs($this->owner)->from($this->editUrl($event))
            ->put(route('event.update', ['subdomain' => 'rangehall', 'hash' => UrlUtils::encodeId($event->id)]), array_merge([
                'name' => $event->name, 'starts_at' => $event->starts_at, 'duration' => 2,
                'tickets_enabled' => 0, 'rsvp_enabled' => 0, 'registration_url' => self::LINK,
                'ticket_currency_code' => 'ILS', 'coupon_code' => '', 'coupon_discount_type' => 'fixed', 'coupon_discount' => '',
            ], $data));
    }

    private function range(float $min, float $max, bool $wide = true): string
    {
        return EventPrices::priceText(EventPrices::priceWording($min, $max), $min, $max, 'ILS', $wide);
    }

    public function test_the_form_saves_a_range(): void
    {
        $event = $this->external(['ticket_price' => null, 'ticket_price_max' => null]);

        $this->save($event, ['ticket_price' => '60', 'ticket_price_max' => '80'])->assertSessionHasNoErrors();

        $event->refresh();
        $this->assertEquals(60, $event->ticket_price);
        $this->assertEquals(80, $event->ticket_price_max);
    }

    public function test_a_top_equal_to_the_price_is_stored_as_one_price(): void
    {
        $event = $this->external(['ticket_price_max' => null]);

        $this->save($event, ['ticket_price' => '60', 'ticket_price_max' => '60'])->assertSessionHasNoErrors();

        $this->assertEquals(60, $event->fresh()->ticket_price);
        $this->assertNull($event->fresh()->ticket_price_max);
    }

    public function test_a_top_below_the_price_or_without_one_is_refused(): void
    {
        $event = $this->external(['ticket_price_max' => null]);

        $this->save($event, ['ticket_price' => '60', 'ticket_price_max' => '50'])
            ->assertSessionHasErrors(['ticket_price_max' => __('messages.ticket_price_max_below_min')]);
        $this->save($event, ['ticket_price' => '', 'ticket_price_max' => '80'])
            ->assertSessionHasErrors(['ticket_price_max' => __('messages.ticket_price_max_needs_min')]);
        $this->save($event, ['ticket_price' => '60', 'ticket_price_max' => 'lots'])->assertSessionHasErrors('ticket_price_max');

        $this->assertNull($event->fresh()->ticket_price_max, 'nothing refused was stored');
    }

    public function test_a_refused_save_gives_the_typed_top_back(): void
    {
        $event = $this->external(['ticket_price_max' => null]);

        $this->save($event, ['ticket_price' => '60', 'ticket_price_max' => '50'])->assertSessionHasErrors('ticket_price_max');
        $html = $this->actingAs($this->owner)->get($this->editUrl($event))->assertOk()->getContent();

        $this->assertSame(1, preg_match('/^\s*ticketFieldsTyped: (\{.*\}),\s*$/m', $html, $m), 'the typed fields are in the page data');
        $typed = json_decode($m[1], true);
        $this->assertSame(50, $typed['ticket_price_max']);
        $this->assertSame(60, $typed['ticket_price']);
        // And says why, under the field: EventTicketsElsewhere.vue draws the field and the message the
        // island hands it (TicketPaymentEditor).
        $this->assertSame(1, preg_match('/^\s*ticketPaymentSetup: (\{.*\}),$/m', $html, $m));
        $this->assertSame([__('messages.ticket_price_max_below_min')], json_decode($m[1], true)['elsewhere']['errors']['ticket_price_max']);
        $elsewhere = file_get_contents(resource_path('js/pages/event-edit/EventTicketsElsewhere.vue'));
        $this->assertStringContainsString('name="ticket_price_max"', $elsewhere);
        $this->assertStringContainsString('<li v-for="(message, i) in errors.ticket_price_max" :key="i">{{ message }}</li>', $elsewhere);
    }

    public function test_not_needed_clears_the_range(): void
    {
        $event = $this->external();

        // "Not needed" empties every field of the choice (chooseTickets() in event-edit.js).
        $this->save($event, ['registration_url' => '', 'ticket_price' => '', 'ticket_price_max' => ''])->assertSessionHasNoErrors();

        $this->assertNull($event->fresh()->ticket_price);
        $this->assertNull($event->fresh()->ticket_price_max);
    }

    public function test_a_top_left_behind_without_its_price_goes_with_it(): void
    {
        // A request that sends no top (an import, a preset, the API) and clears the price.
        $event = $this->external();
        $event->fill(['ticket_price' => null])->save();
        $this->save($event, ['ticket_price' => ''])->assertSessionHasNoErrors();

        $this->assertNull($event->fresh()->ticket_price_max);
    }

    public function test_the_event_page_says_the_range(): void
    {
        $event = $this->external();

        $html = $this->get($this->guestEventUrl($this->role, $event))->assertOk()->getContent();

        $this->assertStringContainsString('id="gp-event-price"', $html);
        $this->assertStringContainsString(e($this->range(60, 80)), $html);
        $this->assertStringContainsString(MoneyUtils::format(80, 'ILS'), $html);
    }

    public function test_a_range_from_zero_reads_free_to_the_top_and_is_not_free(): void
    {
        $event = $this->external(['ticket_price' => 0]);

        $this->assertSame(__('messages.price_free_to', ['max' => MoneyUtils::format(80, 'ILS')]), (new EventPrices($event))->elsewherePriceText(true));
        $this->assertFalse((new EventSelling($event))->isFree(), 'the free filter does not list it');

        $html = $this->get($this->guestEventUrl($this->role, $event))->assertOk()->getContent();
        $this->assertStringContainsString(e(__('messages.price_free_to', ['max' => MoneyUtils::format(80, 'ILS')])), $html);
    }

    public function test_one_price_reads_as_it_always_has(): void
    {
        $event = $this->external(['ticket_price_max' => null]);

        $this->assertSame(MoneyUtils::format(60, 'ILS'), (new EventPrices($event))->elsewherePriceText(true));
        $this->assertSame(['ticket_price' => $event->ticket_price, 'ticket_price_label' => null], (new EventPrices($event))->elsewhereCardFields());
        $this->assertSame('60', (string) EventTextGenerator::getPrice($event));
    }

    public function test_the_calendar_card_says_from_the_lowest(): void
    {
        $event = $this->external();
        $cards = new class
        {
            use CalendarDataTrait;

            public function card(...$arguments): array
            {
                return $this->calendarEventToVueArray(...$arguments);
            }
        };

        $card = $cards->card($event->fresh(['roles', 'parts', 'polls']), $this->role, $this->role->subdomain, null, true);

        $this->assertSame(__('messages.price_from', ['price' => MoneyUtils::format(60, 'ILS')]), $card['ticket_price_label']);
        $this->assertEquals(60, $card['ticket_price'], 'the lowest still decides Free entry and the row button');

        // A password-protected event's card says nothing of its price.
        $event->event_password = 'open sesame';
        $event->save();
        $locked = $cards->card($event->fresh(['roles', 'parts', 'polls']), $this->role, $this->role->subdomain, null, true);
        $this->assertNull($locked['ticket_price_label']);
    }

    /** The list's rows and cards print the card's words for a range, and Free entry only without one. */
    public function test_the_guest_schedule_list_prints_the_ranges_words(): void
    {
        $html = $this->get(route('role.view_guest', ['subdomain' => $this->role->subdomain]))->assertOk()->getContent();

        $this->assertStringContainsString('event.ticket_price_label || formatPrice(event.ticket_price, event.ticket_currency_code)', $html);
        $this->assertStringContainsString('v-if="event.ticket_price == 0 && !event.ticket_price_label"', $html);
        $this->assertStringNotContainsString('v-if="event.ticket_price == 0"', $html, 'a free-to range is not Free entry');
    }

    public function test_structured_data_offers_an_aggregate_offer(): void
    {
        $event = $this->external();

        $node = (new EventSchema($event->fresh()))->schemaNode(null, $this->role, 'en');

        $this->assertSame('AggregateOffer', $node['offers']['@type']);
        $this->assertEquals(60, $node['offers']['lowPrice']);
        $this->assertEquals(80, $node['offers']['highPrice']);
        $this->assertArrayNotHasKey('price', $node['offers']);
        $this->assertSame('ILS', $node['offers']['priceCurrency']);

        $one = $this->external(['ticket_price_max' => null, 'name' => 'One Price Night']);
        $this->assertSame('Offer', (new EventSchema($one->fresh()))->schemaNode(null, $this->role, 'en')['offers']['@type']);
    }

    public function test_the_price_template_variable_says_both_ends(): void
    {
        $event = $this->external();

        $this->assertSame('60 - 80', EventTextGenerator::getPrice($event));
        $this->assertSame('0 - 80', EventTextGenerator::getPrice($this->external(['ticket_price' => 0])));
        $this->assertEquals(60, EventTextGenerator::getLowestPrice($event), 'a coupon still comes off the lowest');
    }

    public function test_an_api_update_that_does_not_send_it_keeps_it(): void
    {
        $event = $this->external();
        $raw = 'testapikey_'.Str::random(24);
        $this->owner->api_key = substr(hash('sha256', $raw), 0, 8);
        $this->owner->api_key_hash = Hash::make($raw);
        $this->owner->save();

        $this->putJson('/api/events/'.UrlUtils::encodeId($event->id), ['name' => 'Renamed over the API'], ['X-API-Key' => $raw])->assertOk();

        $this->assertSame('Renamed over the API', $event->fresh()->name);
        $this->assertEquals(60, $event->fresh()->ticket_price);
        $this->assertEquals(80, $event->fresh()->ticket_price_max);
    }

    public function test_the_guest_submit_form_takes_a_range_and_refuses_a_backward_one(): void
    {
        $curator = $this->createCurator($this->createOwner(), ['accept_requests' => true, 'require_account' => false]);
        $url = route('event.guest_import.store', ['subdomain' => $curator->subdomain]);
        $base = ['starts_at' => now()->addDays(3)->format('Y-m-d H:i:s'), 'duration' => 2, 'registration_url' => self::LINK];

        $this->postJson($url, $base + ['name' => 'Range Show', 'ticket_price' => 60, 'ticket_price_max' => 80])->assertOk();
        $this->assertEquals(80, Event::where('name', 'Range Show')->firstOrFail()->ticket_price_max);

        $this->postJson($url, $base + ['name' => 'Backward Show', 'ticket_price' => 60, 'ticket_price_max' => 40])
            ->assertStatus(422)->assertJsonValidationErrors('ticket_price_max');
        $this->assertFalse(Event::where('name', 'Backward Show')->exists());
    }

    public function test_the_ai_import_reads_a_range_into_both_ends(): void
    {
        $read = fn (array $item) => (new \ReflectionMethod(EventParser::class, 'readTicketPrice'))->invoke(null, $item, $item);

        $this->assertSame(['ticket_price' => 60.0, 'ticket_price_max' => 80.0], $read(['ticket_price' => '60-80']));
        $this->assertSame(['ticket_price' => 60.0, 'ticket_price_max' => 80.0], $read(['ticket_price' => "\u{20AA}60 - \u{20AA}80"]));
        $this->assertSame(['ticket_price' => 60.0, 'ticket_price_max' => 80.0], $read(['ticket_price' => '60', 'ticket_price_max' => '80']));
        $this->assertSame(['ticket_price' => 1250.5], $read(['ticket_price' => '$1,250.50 per table']));
        $this->assertSame(['ticket_price' => 80.0], $read(['ticket_price' => '80', 'ticket_price_max' => '60']), 'a top below the price is none');
    }
}
