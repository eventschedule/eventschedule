<?php

namespace Tests\Feature;

use App\Http\Controllers\Traits\CalendarDataTrait;
use App\Jobs\SendQueuedEmail;
use App\Models\Event;
use App\Models\EventInterest;
use App\Models\Role;
use App\Models\TicketPreset;
use App\Models\User;
use App\Services\Imports\JsonLdEventUtils;
use App\Services\Ticketing\ElsewhereSaleState;
use App\Services\Ticketing\EventSelling;
use App\Utils\UrlUtils;
use App\View\Events\EventPrices;
use App\View\Events\EventSchema;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The ticket status of an event sold on another site (ElsewhereSaleState): On sale, Not on sale
 * yet or Sold out, set by its organizer because the app cannot see the other site. It decides the
 * "Tell me when tickets go on sale" card (offered only while Not on sale yet), the labels beside
 * "View event", the list's Sold out, JSON-LD's availability, and the "tickets are on sale" mail,
 * which goes once the status moves to On sale and never to anybody who asked before it existed.
 */
class ElsewhereTicketStatusTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const LINK = 'https://tickets.example.org/e/42';

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(Carbon::parse('2026-09-24 09:00:00', 'UTC'));
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['subdomain' => 'statushall', 'name' => 'Status Hall', 'language_code' => 'en', 'show_event_interest' => true]);
    }

    private function external(?string $state, array $attrs = []): Event
    {
        return $this->createEvent($this->role, array_merge([
            'name' => 'Jazz Night',
            'creator_role_id' => $this->role->id,
            'registration_url' => self::LINK,
            'ticket_currency_code' => 'GBP',
            'ticket_price' => 60,
            'tickets_enabled' => false,
            'external_sale_state' => $state,
            'starts_at' => Carbon::now()->addDays(10)->format('Y-m-d H:i:s'),
            'duration' => 2,
        ], $attrs));
    }

    private function save(Event $event, array $data)
    {
        $edit = route('event.edit', ['subdomain' => 'statushall', 'hash' => UrlUtils::encodeId($event->id)]);

        return $this->actingAs($this->owner)->from($edit)
            ->put(route('event.update', ['subdomain' => 'statushall', 'hash' => UrlUtils::encodeId($event->id)]), array_merge([
                'name' => $event->name, 'starts_at' => $event->starts_at, 'duration' => 2,
                'tickets_enabled' => 0, 'rsvp_enabled' => 0, 'registration_url' => self::LINK, 'ticket_price' => '60',
                'ticket_currency_code' => 'GBP', 'coupon_code' => '', 'coupon_discount_type' => 'fixed', 'coupon_discount' => '',
            ], $data));
    }

    private function capture(Event $event)
    {
        return $this->postJson(route('event.interest.join', ['subdomain' => 'statushall']), [
            'email' => 'fan@fans.test',
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => $event->getStartDateTime(null, true, $event->scheduleTimezone())->format('Y-m-d'),
        ])->assertOk();
    }

    private function sendOnSale(): int
    {
        $this->artisan('app:send-event-interest-mail', ['--kind' => 'tickets', '--apply' => true])->assertSuccessful();

        return count(Queue::pushed(SendQueuedEmail::class) ?: []);
    }

    private function page(Event $event): string
    {
        return $this->get($this->guestEventUrl($this->role, $event))->assertOk()->getContent();
    }

    public function test_the_status_is_read_only_while_the_event_is_sold_elsewhere(): void
    {
        $this->assertSame(ElsewhereSaleState::ON_SALE, (new EventSelling($this->external(null)))->elsewhereSaleState());
        $this->assertSame(ElsewhereSaleState::NOT_STARTED, (new EventSelling($this->external('not_started')))->elsewhereSaleState());
        $this->assertSame(ElsewhereSaleState::SOLD_OUT, (new EventSelling($this->external('sold_out')))->elsewhereSaleState());
        $this->assertNull((new EventSelling($this->external('sold_out', ['registration_url' => null])))->elsewhereSaleState(), 'no link');
        $this->assertNull((new EventSelling($this->external('sold_out', ['rsvp_enabled' => true])))->elsewhereSaleState(), 'sign-up');
    }

    public function test_the_card_and_its_link_show_only_while_not_on_sale_yet(): void
    {
        $waiting = $this->page($this->external('not_started'));
        $this->assertStringContainsString('id="gp-event-interest"', $waiting);
        // The quiet link beside "View event" leads to it, in the card's own words.
        $this->assertSame(1, preg_match('#<a href="\#gp-event-interest"[^>]*>\s*'.preg_quote(e(__('messages.event_interest_cta')), '#').'\s*</a>#', $waiting));

        foreach ([null, 'sold_out'] as $state) {
            $html = $this->page($this->external($state, ['name' => 'Night '.($state ?? 'on sale')]));
            $this->assertStringNotContainsString('id="gp-event-interest"', $html, ($state ?? 'on_sale').' offers no card');
            $this->assertStringNotContainsString('href="#gp-event-interest"', $html);
        }
    }

    public function test_the_card_still_follows_the_schedules_switch(): void
    {
        $this->role->forceFill(['show_event_interest' => false])->save();

        $this->assertStringNotContainsString('id="gp-event-interest"', $this->page($this->external('not_started')));
    }

    public function test_events_sold_here_and_events_with_no_link_keep_the_card_as_before(): void
    {
        $noLink = $this->createEvent($this->role, ['name' => 'Open Night', 'creator_role_id' => $this->role->id, 'starts_at' => Carbon::now()->addDays(5)->format('Y-m-d H:i:s')]);

        $this->assertTrue((new EventSelling($noLink))->offersInterestCapture());
        $this->assertStringContainsString('id="gp-event-interest"', $this->page($noLink));
    }

    /**
     * The button to the other site says the schedule's own Tickets label in its accent, as the
     * list's rows do, where the tickets cost something; a curator saw "Tickets" on the list and a
     * green "View event" on the page for the same event (2026-12). Free, or sold out (the other
     * site may hold a waitlist or resale), keeps "View event".
     */
    public function test_the_button_to_the_other_site_says_tickets_where_they_cost_something(): void
    {
        $this->role->forceFill(['custom_labels' => ['tickets' => ['value' => 'Get in']]])->save();

        $paid = $this->page($this->external(null, ['ticket_price_max' => 80]));
        $this->assertSame(2, substr_count($paid, 'data-elsewhere-cta>'), 'the desktop button and the phone bar');
        $this->assertMatchesRegularExpression('/data-elsewhere-cta>\s*Get in\s*</', $paid);
        $this->assertStringContainsString('style="background-color: var(--es-accent); color: var(--es-accent-text);" data-elsewhere-cta>', $paid);
        $this->assertStringNotContainsString('bg-green-600', $paid, 'the schedule\'s colours, not a fixed green');

        $free = $this->page($this->external(null, ['name' => 'Free Night', 'ticket_price' => 0]));
        $this->assertMatchesRegularExpression('/data-elsewhere-cta>\s*'.preg_quote(e(__('messages.view_event')), '/').'\s*</', $free);

        $gone = $this->page($this->external('sold_out', ['name' => 'Gone Night']));
        $this->assertMatchesRegularExpression('/data-elsewhere-cta>\s*'.preg_quote(e(__('messages.view_event')), '/').'\s*</', $gone);
    }

    public function test_the_page_says_coming_soon_or_sold_out_beside_its_button(): void
    {
        $waiting = $this->page($this->external('not_started'));
        $this->assertStringContainsString('data-sale-state="not_started">'.e(__('messages.sales_not_started')).'</span>', $waiting);
        $this->assertStringContainsString(e($this->role->customLabel('tickets')), $waiting);

        $gone = $this->page($this->external('sold_out', ['name' => 'Gone Night']));
        $this->assertStringContainsString('data-sale-state="sold_out">'.e(__('messages.sold_out')).'</span>', $gone);
        $this->assertStringContainsString(e(__('messages.view_event')), $gone, 'the other site may have a waitlist or resale');

        $selling = $this->page($this->external(null, ['name' => 'Selling Night']));
        $this->assertStringNotContainsString('data-sale-state="sold_out"', $selling);
        $this->assertStringNotContainsString('data-sale-state="not_started"', $selling);
    }

    public function test_a_sign_up_is_refused_on_an_event_on_sale_or_sold_out_elsewhere(): void
    {
        foreach ([null, 'sold_out'] as $state) {
            $event = $this->external($state, ['name' => 'Night '.($state ?? 'on sale')]);
            $this->capture($event)->assertJson(['success' => false]);
        }

        $this->assertSame(0, EventInterest::count());
        $this->assertSame(0, $this->sendOnSale());
    }

    public function test_switching_to_on_sale_mails_everyone_who_asked_once(): void
    {
        $event = $this->external('not_started');
        $this->capture($event)->assertJson(['success' => true]);
        $interest = EventInterest::firstOrFail();
        $this->assertNull($interest->tickets_notified_at, 'not on sale yet: nothing to pre-claim');

        $this->assertSame(0, $this->sendOnSale(), 'nothing while not on sale yet');

        $this->save($event, ['external_sale_state' => ''])->assertSessionHasNoErrors();
        $this->assertNull($event->fresh()->external_sale_state, 'On sale is stored as null');

        $this->assertSame(1, $this->sendOnSale());
        $this->assertNotNull($interest->fresh()->tickets_notified_at);

        // Back to Not on sale yet and On sale again: nobody is mailed twice.
        $this->save($event, ['external_sale_state' => 'not_started'])->assertSessionHasNoErrors();
        $this->save($event, ['external_sale_state' => ''])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->sendOnSale());
    }

    /**
     * Somebody who asked before the status existed was marked as told by the backlog migration.
     * When the owner then says Not on sale yet and they ask again, they are on the list again and
     * are told when it goes On sale (v1.0.156 review): the repeat ask used to be answered
     * "confirmed" and leave the old mark, so the people who asked first were the ones never told.
     */
    public function test_asking_again_while_not_on_sale_puts_a_person_back_on_the_list(): void
    {
        $event = $this->external(null);
        EventInterest::create([
            'event_id' => $event->id, 'event_date' => $event->getStartDateTime(null, true, $event->scheduleTimezone())->format('Y-m-d'), 'email' => 'fan@fans.test',
            'locale' => 'en', 'source' => 'event_page', 'confirmed_at' => now(), 'token' => EventInterest::newToken(), 'tickets_notified_at' => now(),
        ]);

        $this->save($event, ['external_sale_state' => 'not_started'])->assertSessionHasNoErrors();
        $this->capture($event)->assertJson(['success' => true]);
        $this->assertSame(1, EventInterest::count());
        $this->assertNull(EventInterest::firstOrFail()->tickets_notified_at);

        $this->save($event, ['external_sale_state' => ''])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->sendOnSale());

        // Asking again while it is on sale changes nothing: there is nothing left to tell.
        $this->capture($event)->assertJson(['success' => false]);
        $this->assertNotNull(EventInterest::firstOrFail()->tickets_notified_at);
    }

    public function test_sold_out_mails_nobody(): void
    {
        $event = $this->external('not_started');
        $this->capture($event)->assertJson(['success' => true]);

        $this->save($event, ['external_sale_state' => 'sold_out'])->assertSessionHasNoErrors();

        $this->assertSame(0, $this->sendOnSale());
        $this->assertNull(EventInterest::firstOrFail()->tickets_notified_at);
    }

    public function test_the_backlog_is_stamped_and_nothing_is_mailed_on_the_first_run(): void
    {
        // Rows from before the status existed: the event never "sold", so nobody was told.
        $elsewhere = $this->external(null);
        $noLink = $this->createEvent($this->role, ['name' => 'No Link Yet', 'creator_role_id' => $this->role->id, 'starts_at' => Carbon::now()->addDays(8)->format('Y-m-d H:i:s')]);
        foreach ([$elsewhere, $noLink] as $event) {
            EventInterest::create([
                'event_id' => $event->id, 'event_date' => $event->getStartDateTime(null, true)->format('Y-m-d'), 'email' => 'old@fans.test',
                'locale' => 'en', 'source' => 'event_page', 'confirmed_at' => now(), 'token' => EventInterest::newToken(),
            ]);
        }

        $migration = require database_path('migrations/2026_12_13_100002_mark_interest_on_events_sold_elsewhere_as_told.php');
        $migration->up();

        $this->assertNotNull(EventInterest::where('event_id', $elsewhere->id)->value('tickets_notified_at'));
        $this->assertNull(EventInterest::where('event_id', $noLink->id)->value('tickets_notified_at'), 'an event not sold elsewhere keeps its turn');
        $this->assertSame(0, $this->sendOnSale());
    }

    public function test_the_list_says_sold_out_in_place_of_the_price(): void
    {
        $event = $this->external('sold_out');
        $this->assertTrue((new EventPrices($event))->elsewhereCardFields()['sold_out_elsewhere']);
        $this->assertFalse((new EventPrices($this->external(null, ['name' => 'Open'])))->elsewhereCardFields()['sold_out_elsewhere']);

        $cards = new class
        {
            use CalendarDataTrait;

            public function card(...$arguments): array
            {
                return $this->calendarEventToVueArray(...$arguments);
            }
        };
        $this->assertTrue($cards->card($event->fresh(['roles', 'parts', 'polls']), $this->role, 'statushall', null, true)['sold_out_elsewhere']);

        // The list's script says Sold out for it (rowSoldOut()) and no price chip (rowSoldElsewhere()).
        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));
        $this->assertStringContainsString('!!event.sold_out_elsewhere || (event.sold_out_dates || []).includes(date)', $script);
        $this->assertStringContainsString('!event.ticket_from && !event.sold_out_elsewhere', $script);

        // The server-drawn chips of an event page's other events say it as well.
        $chips = view('partials.guest-ticket-chips', ['chipEvent' => $event->load('tickets'), 'chipDate' => $event->getStartDateTime(null, true)->format('Y-m-d'), 'chipRole' => $this->role])->render();
        $this->assertStringContainsString('gk-chip-out">'.e(__('messages.sold_out')), $chips);
        $this->assertStringNotContainsString('£60', $chips);
    }

    public function test_structured_data_says_sold_out_and_nothing_before_sales(): void
    {
        $gone = (new EventSchema($this->external('sold_out')->fresh()))->schemaNode(null, $this->role, 'en');
        $this->assertSame('https://schema.org/SoldOut', $gone['offers']['availability']);

        $soon = (new EventSchema($this->external('not_started', ['name' => 'Soon'])->fresh()))->schemaNode(null, $this->role, 'en');
        $this->assertArrayNotHasKey('availability', $soon['offers']);

        $open = (new EventSchema($this->external(null, ['name' => 'Open'])->fresh()))->schemaNode(null, $this->role, 'en');
        $this->assertSame('https://schema.org/InStock', $open['offers']['availability']);
    }

    public function test_the_form_saves_the_status_and_refuses_an_unknown_one(): void
    {
        $event = $this->external(null);

        $this->save($event, ['external_sale_state' => 'sold_out'])->assertSessionHasNoErrors();
        $this->assertSame('sold_out', $event->fresh()->external_sale_state);

        $this->save($event, ['external_sale_state' => 'maybe'])->assertSessionHasErrors('external_sale_state');
        $this->assertSame('sold_out', $event->fresh()->external_sale_state);
    }

    public function test_not_needed_sell_tickets_and_a_preset_clear_the_status(): void
    {
        $event = $this->external('not_started');
        $this->save($event, ['registration_url' => '', 'ticket_price' => '', 'external_sale_state' => 'not_started'])->assertSessionHasNoErrors();
        $this->assertNull($event->fresh()->external_sale_state, 'Not needed');

        $event = $this->external('sold_out', ['name' => 'Selling Here']);
        $this->save($event, ['tickets_enabled' => 1, 'external_sale_state' => 'sold_out', 'tickets' => [['type' => 'Entry', 'price' => '0', 'quantity' => '']]])->assertSessionHasNoErrors();
        $this->assertNull($event->fresh()->external_sale_state, 'Sell tickets');

        $preset = TicketPreset::create(['role_id' => $this->role->id, 'name' => 'Door', 'kind' => 'tickets', 'settings' => ['tickets' => [['type' => 'Door', 'price' => 20]]]]);
        $this->assertArrayHasKey('external_sale_state', $preset->toEventInput());
        $event = $this->external('not_started', ['name' => 'Preset Night']);
        $this->save($event, ['ticket_preset_id' => $preset->encodeId(), 'ticket_preset_apply' => '1', 'external_sale_state' => 'not_started'])->assertSessionHasNoErrors();
        $this->assertNull($event->fresh()->external_sale_state, 'a preset');
    }

    public function test_the_form_draws_the_status_and_says_who_is_waiting(): void
    {
        $event = $this->external('not_started');
        $this->capture($event)->assertJson(['success' => true]);

        $html = $this->actingAs($this->owner)->get(route('event.edit', ['subdomain' => 'statushall', 'hash' => UrlUtils::encodeId($event->id)]))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/^\s*ticketPaymentSetup: (\{.*\}),$/m', $html, $m));
        $setup = json_decode($m[1], true)['elsewhere'];

        $this->assertSame('not_started', $setup['interest']['savedState']);
        $this->assertTrue($setup['interest']['cardOn']);
        $this->assertSame(trans_choice('messages.event_interest_waiting_count', 1, ['count' => 1]), $setup['interest']['waiting']);
        $this->assertSame(trans_choice('messages.ticket_status_will_email', 1, ['count' => 1]), $setup['interest']['willEmail']);
        $this->assertNull($setup['interest']['settingsUrl'], 'the switch is on: nowhere to send anybody');
        $this->assertSame(__('messages.ticket_status_not_yet'), $setup['words']['ticket_status_not_yet']);

        // With the card switched off, the row says where the switch is.
        $this->role->forceFill(['show_event_interest' => false])->save();
        $html = $this->actingAs($this->owner)->get(route('event.edit', ['subdomain' => 'statushall', 'hash' => UrlUtils::encodeId($event->id)]))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/^\s*ticketPaymentSetup: (\{.*\}),$/m', $html, $m));
        $off = json_decode($m[1], true)['elsewhere']['interest'];
        $this->assertFalse($off['cardOn']);
        $this->assertStringEndsWith('#engagement-tab-mailing-list', $off['settingsUrl']);

        $component = file_get_contents(resource_path('js/pages/event-edit/EventTicketsElsewhere.vue'));
        $this->assertStringContainsString('name="external_sale_state"', $component);
        $this->assertStringContainsString('role="radiogroup"', $component);
    }

    public function test_the_imports_read_the_status(): void
    {
        $this->assertSame(ElsewhereSaleState::SOLD_OUT, ElsewhereSaleState::fromSource('https://schema.org/SoldOut'));
        $this->assertSame(ElsewhereSaleState::NOT_STARTED, ElsewhereSaleState::fromSource('PreOrder'));
        $this->assertSame(ElsewhereSaleState::NOT_STARTED, ElsewhereSaleState::fromSource('not_started'));
        $this->assertNull(ElsewhereSaleState::fromSource('InStock'));
        $this->assertNull(ElsewhereSaleState::fromSource(''));

        $offer = fn (array $offers) => (new \ReflectionMethod(JsonLdEventUtils::class, 'offer'))->invoke(null, $offers);
        $this->assertSame('sold_out', $offer(['@type' => 'Offer', 'price' => '60', 'availability' => 'https://schema.org/SoldOut'])['status']);
        $this->assertSame('not_started', $offer(['@type' => 'Offer', 'price' => '60', 'validFrom' => Carbon::now()->addDays(3)->toIso8601String()])['status']);
        $this->assertSame('', $offer(['@type' => 'Offer', 'price' => '60', 'availability' => 'https://schema.org/InStock'])['status']);
    }

    public function test_one_tier_sold_out_or_opening_later_does_not_say_it_for_the_whole_event(): void
    {
        $offer = fn (array $offers) => (new \ReflectionMethod(JsonLdEventUtils::class, 'offer'))->invoke(null, $offers);
        $later = Carbon::now()->addDays(10)->toIso8601String();
        $past = Carbon::now()->subDays(10)->toIso8601String();

        // An early-bird tier sold out while General is on sale: the event is on sale, in either order.
        $this->assertSame('', $offer([
            ['@type' => 'Offer', 'price' => '20', 'availability' => 'https://schema.org/SoldOut'],
            ['@type' => 'Offer', 'price' => '30', 'availability' => 'https://schema.org/InStock'],
        ])['status']);
        $this->assertSame('', $offer([
            ['@type' => 'Offer', 'price' => '30'],
            ['@type' => 'Offer', 'price' => '20', 'availability' => 'https://schema.org/SoldOut'],
        ])['status']);

        // A door ticket that opens on the day, beside one on sale now.
        $this->assertSame('', $offer([
            ['@type' => 'Offer', 'price' => '20', 'validFrom' => $past],
            ['@type' => 'Offer', 'price' => '30', 'validFrom' => $later],
        ])['status']);

        // Sold out only when every tier is; not on sale yet when none is on sale and one opens later.
        $this->assertSame('sold_out', $offer([
            ['@type' => 'Offer', 'price' => '20', 'availability' => 'https://schema.org/SoldOut'],
            ['@type' => 'Offer', 'price' => '30', 'availability' => 'SoldOut'],
        ])['status']);
        $this->assertSame('not_started', $offer([
            ['@type' => 'Offer', 'price' => '20', 'availability' => 'https://schema.org/SoldOut'],
            ['@type' => 'Offer', 'price' => '30', 'validFrom' => $later],
        ])['status']);
        $this->assertSame('not_started', $offer([
            ['@type' => 'Offer', 'price' => '20', 'availability' => 'https://schema.org/PreOrder'],
            ['@type' => 'Offer', 'price' => '30', 'validFrom' => $later],
        ])['status']);
    }
}
