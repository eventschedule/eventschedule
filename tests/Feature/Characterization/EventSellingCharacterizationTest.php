<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\GiftCard;
use App\Models\PromoCode;
use App\Models\Role;
use App\Models\Ticket;
use App\Services\Demo\DemoService;
use App\Services\Ticketing\EventSelling;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Whether, and what, an event may sell, called directly, where the planted breaks of the nets
 * for moving the selling methods out of the model found nothing holding them (REFACTOR_PLAN.md
 * P-B). Most events here are built in memory on a selfhosted install, where every plan question
 * answers yes; the plan's half uses saved schedules on a hosted one.
 */
class EventSellingCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-07-01 12:00:00', 'UTC'));
        config(['app.hosted' => false]);
    }

    /** @param  array<int, array<string, mixed>>  $tickets */
    private function event(array $attributes = [], array $tickets = [], string $timezone = 'UTC'): Event
    {
        $event = new Event;
        $event->forceFill($attributes + ['starts_at' => '2026-07-10 21:00:00', 'duration' => 2, 'tickets_enabled' => true]);
        $event->setRelation('creatorRole', new Role(['timezone' => $timezone]));
        $event->setRelation('roles', collect());
        $event->setRelation('tickets', collect(array_map(function ($attributes) use ($event) {
            $ticket = new Ticket;
            $ticket->forceFill($attributes + ['price' => 0, 'quantity' => 0, 'is_addon' => false, 'is_pass' => false]);
            $ticket->setRelation('event', $event);

            return $ticket;
        }, $tickets)));

        return $event;
    }

    public function test_a_gift_card_is_redeemable_on_the_owners_own_schedule_only(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $card = new GiftCard;
        $card->forceFill([
            'role_id' => $venue->id, 'code' => GiftCard::generateCode(), 'secret' => strtolower(Str::random(32)),
            'amount' => 50, 'remaining_amount' => 50, 'currency_code' => 'USD', 'status' => 'active', 'payment_method' => 'cash',
            'purchaser_name' => 'A', 'purchaser_email' => 'a@test.dev', 'recipient_name' => 'B', 'recipient_email' => 'b@test.dev',
            'activated_at' => now(),
        ])->save();

        $this->assertTrue((new EventSelling($this->createEvent($venue)))->acceptsGiftCards());
        $this->assertFalse((new EventSelling($this->createEvent($venue, ['user_id' => $this->createOwner()->id])))->acceptsGiftCards(), 'somebody else\'s event');
        $this->assertFalse((new EventSelling($this->createEvent($this->createRole($owner, 'venue'))))->acceptsGiftCards(), 'a schedule with no card');
    }

    public function test_a_promo_code_is_active_unexpired_and_not_used_up(): void
    {
        $event = $this->createEvent($this->createRole($this->createOwner(), 'venue'));
        $code = fn (array $attributes) => PromoCode::forceCreate($attributes + [
            'event_id' => $event->id, 'code' => Str::random(8), 'type' => 'percentage', 'value' => 10, 'is_active' => true,
        ]);

        $this->assertFalse((new EventSelling($event))->hasActivePromoCodes());
        $first = $code(['is_active' => false]);
        $this->assertFalse((new EventSelling($event))->hasActivePromoCodes(), 'switched off');
        $first->delete();
        $first = $code(['expires_at' => now()->subMinute()]);
        $this->assertFalse((new EventSelling($event))->hasActivePromoCodes(), 'expired');
        $first->delete();
        $first = $code(['max_uses' => 3, 'times_used' => 3]);
        $this->assertFalse((new EventSelling($event))->hasActivePromoCodes(), 'used up');
        $first->delete();
        $first = $code(['max_uses' => 3, 'times_used' => 2, 'expires_at' => now()->addDay()]);
        $this->assertTrue((new EventSelling($event))->hasActivePromoCodes());
    }

    public function test_an_unlisted_event_is_open_by_its_link_and_a_locked_one_to_whoever_gave_its_password(): void
    {
        $venue = $this->createRole($this->createOwner(), 'venue');
        $private = $this->createEvent($venue, ['is_private' => true]);

        $this->assertNull((new EventSelling($private))->guestVisibilityFailure($venue, true));
        $this->assertNull((new EventSelling($private))->guestVisibilityFailure($venue, false));
        $this->assertFalse((new EventSelling($private))->isListedOn($venue));

        $locked = $this->createEvent($venue, ['is_private' => true, 'event_password' => 'secret']);
        $this->assertSame('hidden', (new EventSelling($locked))->guestVisibilityFailure($venue, false));
        session()->put('event_password_'.$private->id, true);
        $this->assertSame('hidden', (new EventSelling($locked))->guestVisibilityFailure($venue, false), 'another event\'s password');
        session()->put('event_password_'.$locked->id, true);
        $this->assertNull((new EventSelling($locked))->guestVisibilityFailure($venue, false));

        $this->assertFalse((new EventSelling($locked))->isListedOn($venue), 'unlocked here, and listed nowhere');
        $this->assertNull((new EventSelling($locked))->guestVisibilityFailure($venue, true));

        $public = $this->createEvent($venue);
        $this->assertNull((new EventSelling($public))->guestVisibilityFailure($venue, false));
        $this->assertTrue((new EventSelling($public))->isListedOn($venue));
        $this->assertFalse((new EventSelling($public))->isListedOn($this->createRole($this->createOwner(), 'venue')), 'another schedule');
        $this->assertSame('not_on_schedule', (new EventSelling($private))->guestVisibilityFailure($this->createRole($this->createOwner(), 'venue'), true));
    }

    public function test_the_notify_me_card_needs_a_public_live_event_and_its_creators_switch(): void
    {
        $offered = function (array $attributes = [], array $creator = []) {
            $event = $this->event($attributes);
            $role = new Role(['timezone' => 'UTC']);
            foreach ($creator + ['show_event_interest' => true, 'subdomain' => 'the-hall'] as $key => $value) {
                $role->{$key} = $value;
            }
            $event->setRelation('creatorRole', $role);

            return (new EventSelling($event))->offersInterestCapture();
        };

        $this->assertTrue($offered());
        $this->assertFalse($offered(['is_draft' => true]));
        $this->assertFalse($offered(['is_private' => true]));
        $this->assertFalse($offered(['is_cancelled' => true]));
        $this->assertFalse($offered(['is_hidden_from_discovery' => true]));
        $this->assertFalse($offered(['event_password' => 'secret']));
        $this->assertFalse($offered([], ['show_event_interest' => false]));
        $this->assertFalse($offered([], ['subdomain' => DemoService::DEMO_ROLE_SUBDOMAIN]));
        $event = $this->event();
        $event->setRelation('creatorRole', null);
        $this->assertFalse((new EventSelling($event))->offersInterestCapture(), 'no creator');
    }

    public function test_the_selling_window_of_a_one_off_event(): void
    {
        $this->assertTrue((new EventSelling($this->event()))->passesSellingWindow());
        $this->assertFalse((new EventSelling($this->event(['is_cancelled' => true])))->passesSellingWindow());
        $this->assertFalse((new EventSelling($this->event(['starts_at' => '2026-07-01 11:00:00'])))->passesSellingWindow(), 'started');
        $this->assertTrue((new EventSelling($this->event(['starts_at' => '2026-07-01 11:00:00', 'sell_after_start' => true])))->passesSellingWindow(), 'selling until it ends');
        $this->assertFalse((new EventSelling($this->event(['starts_at' => '2026-07-01 09:00:00', 'sell_after_start' => true])))->passesSellingWindow(), 'ended');
        $this->assertTrue((new EventSelling($this->event(['starts_at' => '2026-06-30 21:00:00', 'duration' => 48])))->passesSellingWindow(), 'a multi-day event sells until it ends');
        $this->assertFalse((new EventSelling($this->event(['starts_at' => '2026-06-28 21:00:00', 'duration' => 48])))->passesSellingWindow());
        $this->assertTrue((new EventSelling($this->event(['starts_at' => '2026-06-01 21:00:00'], [['is_pass' => true]])))->passesSellingWindow(), 'a pass sells after the start');
    }

    public function test_the_selling_window_of_a_series_is_the_dates_own(): void
    {
        $series = fn (array $attributes = [], string $timezone = 'UTC') => $this->event($attributes + ['starts_at' => '2026-01-01 11:00:00', 'days_of_week' => '1111111'], [], $timezone);

        $this->assertFalse((new EventSelling($series()))->passesSellingWindow('2026-07-01'), 'today\'s has started');
        $this->assertTrue((new EventSelling($series()))->passesSellingWindow('2026-07-02'));
        $this->assertTrue((new EventSelling($series()))->passesSellingWindow(), 'no date: no date check');
        $this->assertTrue((new EventSelling($series(['sell_after_start' => true])))->passesSellingWindow('2026-07-01'), 'until it ends');
        $this->assertFalse((new EventSelling($series(['starts_at' => '2026-01-01 09:00:00', 'sell_after_start' => true])))->passesSellingWindow('2026-07-01'));
        // 20:00 UTC is five the next morning in Tokyo: the night of the 1st there started yesterday.
        $this->assertFalse((new EventSelling($series(['starts_at' => '2026-01-01 20:00:00'], 'Asia/Tokyo')))->passesSellingWindow('2026-07-01'));
        $this->assertFalse($series()->canSellTickets('2026-07-01'), 'the date reaches the window');
    }

    public function test_the_window_closes_when_every_ticket_is_out_of_its_own_unless_shown(): void
    {
        $ended = [['sales_end_at' => '2026-06-30 12:00:00'], ['sales_end_at' => '2026-06-29 12:00:00']];
        $this->assertFalse((new EventSelling($this->event([], $ended)))->passesSellingWindow());
        $this->assertTrue((new EventSelling($this->event(['show_unavailable_tickets' => true], $ended)))->passesSellingWindow());
        $this->assertTrue((new EventSelling($this->event([], [['sales_end_at' => '2026-06-30 12:00:00'], []])))->passesSellingWindow(), 'one has no end');

        $soon = [['sales_start_at' => '2026-07-02 12:00:00']];
        $this->assertFalse((new EventSelling($this->event([], $soon)))->passesSellingWindow());
        $this->assertTrue((new EventSelling($this->event(['show_unavailable_tickets' => true], $soon)))->passesSellingWindow());
        $this->assertTrue((new EventSelling($this->event([], [['sales_start_at' => '2026-07-02 12:00:00'], []])))->passesSellingWindow(), 'one has no start');

        $this->assertFalse((new EventSelling($this->event()))->allTicketSalesEnded(), 'no tickets');
        $this->assertFalse((new EventSelling($this->event()))->allTicketSalesNotStarted(), 'no tickets');
    }

    public function test_selling_needs_the_window_the_switch_and_something_to_offer(): void
    {
        $this->assertTrue($this->event()->canSellTickets());
        $this->assertFalse($this->event(['tickets_enabled' => false])->canSellTickets());
        $this->assertFalse($this->event(['starts_at' => '2026-06-30 21:00:00'])->canSellTickets());
        $this->assertFalse((new EventSelling($this->event()))->blockedByPlanOnly(), 'selfhosted: nothing blocks');
    }

    public function test_the_plan_half_on_a_hosted_install(): void
    {
        $free = $this->createFreeRole();
        $pro = $this->createRole($this->createOwner(), 'venue', ['plan_type' => 'pro']);
        $start = now()->addDays(9)->setTime(21, 0)->format('Y-m-d H:i:s');
        $paid = function (Role $role, array $attributes = [], array $ticket = ['price' => 10]) use ($start) {
            $event = $this->createEvent($role, $attributes + ['creator_role_id' => $role->id, 'tickets_enabled' => true, 'starts_at' => $start]);
            $this->createTicket($event, $ticket);

            return $event->fresh();
        };

        $this->assertTrue((new EventSelling($paid($free)))->blockedByPlanOnly());
        $this->assertFalse($paid($free)->canSellTickets());
        $this->assertFalse((new EventSelling($paid($free, ['tickets_enabled' => false])))->blockedByPlanOnly());
        $this->assertFalse((new EventSelling($paid($free, ['starts_at' => now()->subDay()->format('Y-m-d H:i:s')])))->blockedByPlanOnly(), 'over, not blocked');
        $this->assertFalse((new EventSelling($paid($pro)))->blockedByPlanOnly());
        $this->assertTrue($paid($pro)->canSellTickets());

        $this->assertTrue((new EventSelling($paid($free, [], ['price' => 0])))->canOfferTickets(), 'a free tier sells on any plan');
        $this->assertFalse((new EventSelling($paid($free, [], ['price' => 0, 'is_addon' => true])))->canOfferTickets(), 'a free add-on is no way in');
        $this->assertFalse($paid($free, ['tickets_grandfathered_at' => null])->canSellPaidTickets());
        $this->assertTrue($paid($free, ['tickets_grandfathered_at' => now()->subYear()])->canSellPaidTickets(), 'grandfathered');
        $this->assertTrue($paid($pro)->canSellPaidTickets());

        $this->assertFalse((new EventSelling($paid($free)))->hasProTicketingPlan());
        $this->assertFalse((new EventSelling($paid($free, ['tickets_grandfathered_at' => now()->subYear()])))->canOfferWaitlist(), 'a grandfathered event has no waitlist');
        $this->assertFalse((new EventSelling($paid($free)))->canSellAddons());
        $this->assertTrue((new EventSelling($paid($pro)))->hasProTicketingPlan());
        $this->assertTrue((new EventSelling($paid($pro)))->canOfferWaitlist());
        $this->assertTrue((new EventSelling($paid($pro)))->canSellAddons());

        $this->assertSame('ended', (new EventSelling($paid($free)))->ticketSaleState(), 'a free schedule cannot sell its paid row');

        config(['app.hosted' => false]);
        $this->assertTrue($paid($free)->canSellPaidTickets(), 'selfhosted');
        $this->assertTrue((new EventSelling($paid($free)))->hasProTicketingPlan());
    }

    public function test_the_schedule_whose_plan_decides(): void
    {
        $owner = $this->createOwner();
        $creator = $this->createRole($owner, 'venue');
        $first = $this->createRole($owner, 'curator');
        $second = $this->createRole($owner, 'curator');

        $event = $this->createEvent($second, ['creator_role_id' => $creator->id]);
        $this->assertSame($creator->id, (new EventSelling($event))->ticketingRole()->id);

        $loaded = new Role(['timezone' => 'UTC']);
        $event = $event->fresh();
        $event->setRelation('creatorRole', $loaded);
        $this->assertSame($loaded, (new EventSelling($event))->ticketingRole(), 'a loaded creator is used as it is');
        $event->setRelation('creatorRole', $creator);
        $this->assertSame($loaded, (new EventSelling($event))->ticketingRole(), 'remembered');

        $legacy = $this->createEvent($second, ['creator_role_id' => null]);
        $legacy->roles()->attach($first->id, ['is_accepted' => true]);
        $legacy = $legacy->fresh();
        $legacy->setRelation('roles', $legacy->roles->sortByDesc('id')->values());
        $this->assertSame($first->id, (new EventSelling($legacy))->ticketingRole()->id, 'an older row: the earliest schedule');
    }

    public function test_what_a_visitor_can_do_about_the_tickets(): void
    {
        $date = '2026-07-10';
        $sold = fn (int $count) => json_encode([$date => $count]);

        $this->assertSame(['state' => 'open', 'waitlist' => false, 'rows' => false], (new EventSelling($this->event([], [[]])))->ticketSale($date));
        $this->assertSame(['state' => 'open', 'waitlist' => false, 'rows' => false],
            (new EventSelling($this->event(['show_unavailable_tickets' => true], [[], ['sales_end_at' => '2026-06-30 12:00:00']])))->ticketSale($date), 'open: no greyed rows');

        $this->assertSame(['state' => 'sold_out', 'waitlist' => true, 'rows' => false],
            (new EventSelling($this->event([], [['quantity' => 2, 'sold' => $sold(2)]])))->ticketSale($date));
        $this->assertSame(['state' => 'not_started', 'waitlist' => false, 'rows' => true],
            (new EventSelling($this->event(['show_unavailable_tickets' => true], [['quantity' => 2, 'sold' => $sold(2)], ['sales_start_at' => '2026-07-02 12:00:00']])))->ticketSale($date), 'a coming row wins');
        $this->assertSame(['state' => 'not_started', 'waitlist' => false, 'rows' => false],
            (new EventSelling($this->event([], [['sales_start_at' => '2026-07-02 12:00:00']])))->ticketSale($date));
        $this->assertSame(['state' => 'ended', 'waitlist' => false, 'rows' => false],
            (new EventSelling($this->event([], [['sales_end_at' => '2026-06-30 12:00:00']])))->ticketSale($date));
        $this->assertSame(['state' => 'ended', 'waitlist' => false, 'rows' => true],
            (new EventSelling($this->event(['show_unavailable_tickets' => true], [['sales_end_at' => '2026-06-30 12:00:00']])))->ticketSale($date));
        $this->assertSame(['state' => 'sold_out', 'waitlist' => false, 'rows' => false],
            (new EventSelling($this->event([], [['quantity' => 2, 'sold' => $sold(2)], ['quantity' => 3, 'sales_end_at' => '2026-06-30 12:00:00']])))->ticketSale($date),
            'nothing on sale is left, but the house is not full: no waitlist');

        $this->assertSame(['state' => 'sold_out', 'waitlist' => true, 'rows' => false],
            (new EventSelling($this->event(['show_unavailable_tickets' => true], [['quantity' => 2, 'sold' => $sold(2)]])))->ticketSale($date), 'no row outside its window: nothing greyed');

        // With no date the house is the anchor night's: sold out there, a pass still sells from its own pool.
        $this->assertSame('sold_out', (new EventSelling($this->event([], [['quantity' => 2, 'sold' => $sold(2)]])))->ticketSale()['state']);
        $this->assertSame('open', (new EventSelling($this->event([], [['quantity' => 2, 'sold' => $sold(2)], ['is_pass' => true, 'quantity' => 5]])))->ticketSale()['state']);
        $this->assertSame('sold_out', (new EventSelling($this->event([], [['quantity' => 2, 'sold' => $sold(2)]])))->ticketSaleState($date));
        $this->assertSame('open', (new EventSelling($this->event([], [['quantity' => 2, 'sold' => $sold(2)]])))->ticketSaleState('2026-07-11'), 'another night');

        $event = $this->event([], [['quantity' => 2, 'sold' => $sold(2)]]);
        $this->assertSame('sold_out', (new EventSelling($event))->ticketSaleState($date));
        $this->assertSame('open', (new EventSelling($event))->ticketSaleState('2026-07-11'), 'remembered per date');
        $event->tickets->first()->sold = json_encode([]);
        $this->assertSame('sold_out', (new EventSelling($event))->ticketSaleState($date), 'remembered');
    }

    public function test_free_and_rsvp(): void
    {
        $this->assertTrue((new EventSelling($this->event(['rsvp_enabled' => true], [['price' => 10]])))->isFree());
        $this->assertTrue((new EventSelling($this->event([], [['price' => 0]])))->isFree());
        $this->assertFalse((new EventSelling($this->event([], [['price' => 0], ['price' => 0.5]])))->isFree());
        $this->assertFalse((new EventSelling($this->event([], [['price' => 0.5]])))->areTicketsFree());
        $this->assertFalse((new EventSelling($this->event(['tickets_enabled' => false, 'ticket_price' => null], [['price' => 0]])))->isFree());
        $this->assertTrue((new EventSelling($this->event(['tickets_enabled' => false, 'ticket_price' => 0])))->isFree());
        $this->assertFalse((new EventSelling($this->event(['tickets_enabled' => false, 'ticket_price' => 5], [['price' => 0]])))->isFree());
    }

    public function test_rsvp_closes_at_the_end_of_the_day_at_the_venue(): void
    {
        $this->assertTrue((new EventSelling($this->event(['rsvp_enabled' => true])))->canAcceptRsvp());
        $this->assertFalse((new EventSelling($this->event(['rsvp_enabled' => false])))->canAcceptRsvp());
        $this->assertFalse((new EventSelling($this->event(['rsvp_enabled' => true, 'is_cancelled' => true])))->canAcceptRsvp());
        $this->assertTrue((new EventSelling($this->event(['rsvp_enabled' => true, 'starts_at' => '2026-07-01 08:00:00'])))->canAcceptRsvp(), 'ended today: still today');
        $this->assertFalse((new EventSelling($this->event(['rsvp_enabled' => true, 'starts_at' => '2026-06-30 08:00:00'])))->canAcceptRsvp());

        $series = fn (string $timezone = 'UTC') => $this->event(['rsvp_enabled' => true, 'recurring_frequency' => 'weekly', 'days_of_week' => '1111111', 'starts_at' => '2026-01-01 08:00:00'], [], $timezone);
        $this->assertFalse((new EventSelling($series()))->canAcceptRsvp('2026-06-30'));
        $this->assertTrue((new EventSelling($series()))->canAcceptRsvp('2026-07-01'));
        $this->assertTrue((new EventSelling($series()))->canAcceptRsvp('not-a-date'), 'a malformed date is not checked');
        Carbon::setTestNow(Carbon::parse('2026-07-01 16:00:00', 'UTC'));
        $this->assertFalse((new EventSelling($series('Asia/Tokyo')))->canAcceptRsvp('2026-07-01'), 'it is already the 2nd in Tokyo');
    }

    public function test_a_donation_needs_tickets_sold_online_through_a_gateway_set_up(): void
    {
        $owner = $this->createOwner();
        $owner->forceFill(['paypal_client_id' => 'client', 'paypal_client_secret' => 'secret', 'paypal_sandbox' => true])->save();
        $role = $this->createRole($owner);
        $event = $this->createEvent($role, [
            'tickets_enabled' => true, 'payment_method' => 'paypal', 'ticket_currency_code' => 'USD',
            'donations_enabled' => true, 'creator_role_id' => $role->id,
        ])->fresh();
        $with = fn (array $attributes) => $event->replicate()->forceFill($attributes)->setRelation('user', $event->user)->setRelation('creatorRole', $role);

        $this->assertTrue((new EventSelling($event))->offersDonations());
        $this->assertFalse((new EventSelling($with(['donations_enabled' => false])))->offersDonations());
        $this->assertFalse((new EventSelling($with(['tickets_enabled' => false])))->offersDonations());
        $this->assertFalse((new EventSelling($with(['rsvp_enabled' => true])))->offersDonations());
        $this->assertFalse((new EventSelling($with(['appointment_type_id' => 1])))->offersDonations());
        $this->assertFalse((new EventSelling($with(['payment_method' => 'cash'])))->offersDonations());
        $this->assertFalse((new EventSelling($with([])->setRelation('user', $this->createOwner())))->offersDonations(), 'the gateway is not set up');
    }

    public function test_a_free_add_on_is_not_a_way_in(): void
    {
        config(['app.hosted' => true]);

        $this->assertFalse((new EventSelling($this->event([], [['price' => 0, 'is_addon' => true]])))->canOfferTickets());
        $this->assertTrue((new EventSelling($this->event([], [['price' => 0]])))->canOfferTickets());
        $this->assertFalse((new EventSelling($this->event([], [['price' => 5]])))->canOfferTickets());
    }

    public function test_money_as_an_owner_types_it(): void
    {
        $cases = [
            ['1,000', 2, 1000.0], ['1.000', 2, 1000.0], ['5,50', 2, 5.5], ['1.500,50', 2, 1500.5], ['1,000.500', 2, 1000.5],
            ["1\u{00a0}000", 2, 1000.0], ["1'000", 2, 1000.0], ['5,-', 2, 5.0], ['-5', 2, null], ['kr. 50', 2, 50.0], ['kr.50', 2, 50.0], [',5', 2, 0.5],
            ['.5', 2, 0.5], ['5 EUR', 2, 5.0], ['5a5', 2, null], ['1.5', 0, 15.0], ['1,5555', 2, 1.56], ['five', 2, null],
        ];
        foreach ($cases as [$text, $decimals, $expected]) {
            $this->assertSame($expected, EventSelling::parseMoneyText($text, $decimals), $text);
        }
    }

    public function test_the_suggested_donations_and_their_limits(): void
    {
        $this->assertSame([500, 1000, 3000], EventSelling::defaultDonationAmounts('jpy'));
        $this->assertSame([5, 10, 20], EventSelling::defaultDonationAmounts('XXX'));
        $this->assertSame([20, 50, 100], EventSelling::allDefaultDonationAmounts()['ILS']);
        $this->assertCount(28, EventSelling::allDefaultDonationAmounts());
        $this->assertSame(['stripe', 'paypal', 'payfast', 'razorpay'], Event::DONATION_GATEWAYS);

        $this->assertSame([10.0, 20.0, 30.0], (new EventSelling($this->event(['donation_amounts' => [10, 10, 0, -5, '20', 30, 40]])))->donationAmounts());
        $this->assertSame([500, 1000, 3000], (new EventSelling($this->event(['ticket_currency_code' => 'JPY'])))->donationAmounts());

        $this->assertSame([0.01, 10000.0], (new EventSelling($this->event(['ticket_currency_code' => 'USD'])))->donationLimits());
        $this->assertSame([0.01, 10000.0], (new EventSelling($this->event(['ticket_currency_code' => null])))->donationLimits());
        $this->assertSame([1, 1000000.0], (new EventSelling($this->event(['ticket_currency_code' => 'JPY'])))->donationLimits());
        $this->assertSame([0.01, 50000.0], (new EventSelling($this->event(['ticket_currency_code' => 'USD', 'donation_amounts' => [5000]])))->donationLimits());
        $this->assertSame([0.5, 10000.0], (new EventSelling($this->event(['ticket_currency_code' => 'USD', 'payment_method' => 'stripe'])))->donationLimits(), 'the gateway\'s minimum on free tickets');
        $this->assertSame([0.01, 10000.0], (new EventSelling($this->event(['ticket_currency_code' => 'USD', 'payment_method' => 'stripe'])))->donationLimits(25.0), 'beside a priced ticket');
    }
}
