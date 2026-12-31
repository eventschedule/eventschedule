<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendWebhook;
use App\Models\AuditLog;
use App\Models\BoostCampaign;
use App\Models\Event;
use App\Models\GiftCard;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Ticketing\EventSelling;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What TicketCheckoutController::checkout() does around the order itself, pinned before Stage 4
 * of docs/REFACTOR_PLAN.md reshapes it into LegGate, the CheckOut Action and the door: each
 * refusal's exact redirect, message and flash (the single-event form's aborts, a cart's named
 * leg), the stub account a hosted checkout opens and the attribution its sale is left with, the
 * order primary and audit row of a cart posted out of order, the webhooks in the order they go
 * out, the sale's attribution, and the stock and gift card rules the order's transaction holds.
 *
 * 134 breaks were planted in checkout(), rsvp() and the leg pipeline before the reshape. Nine
 * cannot be seen by any request, and say why here:
 * - the RSVP's lock on the event row only matters between two requests at once;
 * - installments_consent is always true when a plan is asked for, because TicketCheckoutRequest
 *   requires it to be `accepted` whenever `installments` is sent;
 * - an RSVP without a date never reaches saleEventDateFromStartsAt(): rsvp()'s rules require
 *   event_date;
 * - the legs' quantity filter and the donation's floor at zero: prepareForValidation() drops a
 *   zero quantity and the rules refuse a negative donation before the legs are read;
 * - strip_tags() on a buyer's phone, in both the checkout and the RSVP: Sale's saving hook passes
 *   every phone through PhoneUtils::normalize();
 * - the house limit beside pass advance bookings, and the seat balance of a guest's own line: both
 *   need a fixture of their own (reserved pass seats, a seated per-attendee map), and both bodies
 *   move unchanged (LegStock, CheckOut::claimSeatsForLeg()).
 */
class CheckoutDoorCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const FROM = 'https://eventschedule.test/from-the-event-page';

    private function prop(object $object, string $name): mixed
    {
        return (new \ReflectionProperty($object, $name))->getValue($object);
    }

    /** @return array{User, Role, Event, Ticket} a free event on a cash schedule */
    private function freeEvent(array $eventAttrs = [], ?Role $role = null): array
    {
        $owner = $role ? User::find($role->user_id) : $this->createOwner();
        $role ??= $this->createRole($owner);
        $event = $this->createEvent($role, $eventAttrs + [
            'tickets_enabled' => true,
            'payment_method' => 'cash',
            'ticket_currency_code' => 'USD',
            'creator_role_id' => $role->id,
        ]);
        $ticket = $this->createTicket($event, ['price' => 0, 'quantity' => 50]);

        return [$owner, $role, $event, $ticket];
    }

    private function single(Event $event, $ticket, array $extra = []): array
    {
        return $extra + [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => Carbon::parse($event->starts_at)->format('Y-m-d'),
            'name' => 'Door Buyer',
            'email' => 'door-buyer@gmail.com',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
        ];
    }

    private function leg(Event $event, $ticket, int $qty = 1): array
    {
        return [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => Carbon::parse($event->starts_at)->format('Y-m-d'),
            'tickets' => [UrlUtils::encodeId($ticket->id) => $qty],
        ];
    }

    private function post_(Role $role, array $payload)
    {
        return $this->from(self::FROM)->post(route('event.checkout', ['subdomain' => $role->subdomain]), $payload);
    }

    public function test_a_tripped_honeypot_goes_back_with_the_input_and_writes_nothing(): void
    {
        [, $role, $event, $ticket] = $this->freeEvent();

        $this->post_($role, $this->single($event, $ticket, ['website' => 'http://spam.example']))
            ->assertRedirect(self::FROM)
            ->assertSessionHas('error', __('messages.invalid_request'))
            ->assertSessionHasInput('email', 'door-buyer@gmail.com');

        $this->assertSame(0, Sale::count());
    }

    public function test_the_single_event_form_aborts_for_an_event_it_may_not_buy(): void
    {
        [, $role, $event, $ticket] = $this->freeEvent(['is_draft' => true]);
        $this->post_($role, $this->single($event, $ticket))->assertNotFound();
        $this->assertFalse(session()->has('cart_submitted'));

        // On another schedule entirely: a 403, not a 404.
        [, , $elsewhere, $elsewhereTicket] = $this->freeEvent();
        $this->post_($role, $this->single($elsewhere, $elsewhereTicket))->assertForbidden();

        $this->assertSame(0, Sale::count());
    }

    public function test_a_cart_names_the_leg_it_cannot_sell_and_marks_itself(): void
    {
        [, $role, $event, $ticket] = $this->freeEvent();
        [, , $draft, $draftTicket] = $this->freeEvent(['is_draft' => true, 'name' => 'Draft Night'], $role);

        $draftLeg = $this->leg($draft, $draftTicket);
        $this->post_($role, ['name' => 'Cart Buyer', 'email' => 'cart@gmail.com', 'legs' => [$this->leg($event, $ticket), $draftLeg]])
            ->assertRedirect(self::FROM)
            ->assertSessionHas('error', __('messages.cart_event_unavailable', ['event' => 'Draft Night']))
            ->assertSessionHas('cart_invalid_legs', [$draftLeg['event_id'].'|'.$draftLeg['event_date']])
            ->assertSessionHas('cart_submitted', true)
            ->assertSessionHasInput('email', 'cart@gmail.com');

        // An event that does not exist is named by the word for one.
        $ghost = ['event_id' => UrlUtils::encodeId(999999), 'event_date' => '2030-01-01', 'tickets' => ['x' => 1]];
        $this->post_($role, ['name' => 'Cart Buyer', 'email' => 'cart@gmail.com', 'legs' => [$this->leg($event, $ticket), $ghost]])
            ->assertRedirect(self::FROM)
            ->assertSessionHas('error', __('messages.cart_event_unavailable', ['event' => __('messages.event')]))
            ->assertSessionHas('cart_invalid_legs', [$ghost['event_id'].'|2030-01-01']);

        $this->assertSame(0, Sale::count());
    }

    public function test_a_cart_sends_a_per_attendee_event_to_its_own_checkout(): void
    {
        [, $role, $event, $ticket] = $this->freeEvent();
        [, , $party, $partyTicket] = $this->freeEvent(['individual_tickets' => true, 'name' => 'Party Night'], $role);
        $partyLeg = $this->leg($party, $partyTicket);

        $this->post_($role, ['name' => 'Cart Buyer', 'email' => 'cart@gmail.com', 'legs' => [$this->leg($event, $ticket), $partyLeg]])
            ->assertRedirect(self::FROM)
            ->assertSessionHas('error', __('messages.cart_event_needs_own_checkout', ['event' => 'Party Night']))
            ->assertSessionHas('cart_invalid_legs', [$partyLeg['event_id'].'|'.$partyLeg['event_date']]);
    }

    public function test_an_event_not_selling_says_so_on_its_form_and_names_itself_in_a_cart(): void
    {
        [, $role, $event, $ticket] = $this->freeEvent(['tickets_enabled' => false, 'name' => 'Closed Night']);

        $this->post_($role, $this->single($event, $ticket))
            ->assertRedirect(self::FROM)
            ->assertSessionHas('error', __('messages.tickets_not_available'))
            ->assertSessionMissing('cart_invalid_legs')
            ->assertSessionMissing('cart_submitted');

        $leg = $this->leg($event, $ticket);
        $this->post_($role, ['name' => 'Cart Buyer', 'email' => 'cart@gmail.com', 'legs' => [$leg]])
            ->assertRedirect(self::FROM)
            ->assertSessionHas('error', __('messages.cart_event_unavailable', ['event' => 'Closed Night']))
            ->assertSessionHas('cart_invalid_legs', [$leg['event_id'].'|'.$leg['event_date']]);

        $this->assertSame(0, Sale::count());
    }

    public function test_a_free_schedule_cannot_sell_a_paid_row_beside_a_free_one(): void
    {
        $role = $this->createFreeRole(null, 'venue');
        $this->assertFalse($role->fresh()->isPro());
        [, , $event] = $this->freeEvent(['name' => 'Mixed Night'], $role);
        $paid = $this->createTicket($event, ['price' => 10, 'quantity' => 50]);

        $this->post_($role, $this->single($event, $paid))
            ->assertRedirect(self::FROM)
            ->assertSessionHas('error', __('messages.tickets_not_available'));

        $leg = $this->leg($event, $paid);
        $this->post_($role, ['name' => 'Cart Buyer', 'email' => 'cart@gmail.com', 'legs' => [$leg]])
            ->assertSessionHas('error', __('messages.cart_event_unavailable', ['event' => 'Mixed Night']));

        $this->assertSame(0, Sale::count());
    }

    /** Rounded to its currency first: a donation that rounds to nothing is under the minimum. */
    public function test_a_donation_under_its_minimum_is_refused_with_both_limits(): void
    {
        $owner = $this->createOwner();
        $owner->forceFill(['paypal_client_id' => 'client', 'paypal_client_secret' => 'secret', 'paypal_sandbox' => true])->save();
        $role = $this->createRole($owner);
        [, , $event, $ticket] = $this->freeEvent(['payment_method' => 'paypal', 'donations_enabled' => true], $role);
        [$minimum, $maximum] = (new EventSelling($event->fresh()))->donationLimits();

        $this->post_($role, $this->single($event, $ticket, ['donation_amount' => '0.004']))
            ->assertRedirect(self::FROM)
            ->assertSessionHas('error', __('messages.donation_out_of_range', [
                'min' => MoneyUtils::format($minimum, 'USD'),
                'max' => MoneyUtils::format($maximum, 'USD'),
            ]));

        $this->assertSame(0, Sale::count());
    }

    public function test_a_cart_that_cannot_be_paid_in_one_go_is_refused_whole(): void
    {
        [, $role, $event, $ticket] = $this->freeEvent();
        [, , $other, $otherTicket] = $this->freeEvent(['payment_method' => 'payment_url'], $role);

        $this->post_($role, ['name' => 'Cart Buyer', 'email' => 'cart@gmail.com', 'legs' => [$this->leg($event, $ticket), $this->leg($other, $otherTicket)]])
            ->assertRedirect(self::FROM)
            ->assertSessionHas('error', __('messages.cart_events_incompatible'))
            ->assertSessionMissing('cart_invalid_legs');

        [, , $third, $thirdTicket] = $this->freeEvent(['payment_method' => 'payment_url'], $role);
        $this->post_($role, ['name' => 'Cart Buyer', 'email' => 'cart@gmail.com', 'legs' => [$this->leg($other, $otherTicket), $this->leg($third, $thirdTicket)]])
            ->assertSessionHas('error', __('messages.cart_payment_method_unsupported'));

        $this->assertSame(0, Sale::count());
    }

    public function test_a_refusal_inside_the_order_goes_back_with_its_own_words(): void
    {
        [, $role, $event] = $this->freeEvent();
        $two = $this->createTicket($event, ['price' => 0, 'quantity' => 1]);

        $this->post_($role, $this->single($event, $two, ['tickets' => [UrlUtils::encodeId($two->id) => 2]]))
            ->assertRedirect(self::FROM)
            ->assertSessionHas('error', __('messages.tickets_not_available'))
            ->assertSessionHasInput('email', 'door-buyer@gmail.com');

        $this->assertSame(0, Sale::count());
    }

    /** The refusals the order's transaction raises, each in its own words (Stage 4: they become codes). */
    public function test_every_refusal_from_inside_the_order_keeps_its_words(): void
    {
        [, $role, $event, $ticket] = $this->freeEvent();
        $refused = fn (array $extra) => $this->post_($role, $this->single($event, $ticket, $extra))->assertRedirect(self::FROM);

        $ended = $this->createTicket($event, ['price' => 0, 'quantity' => 50, 'sales_end_at' => now()->subDay()]);
        $refused(['tickets' => [UrlUtils::encodeId($ended->id) => 1]])->assertSessionHas('error', __('messages.tickets_not_available'));

        $early = $this->createTicket($event, ['price' => 0, 'quantity' => 50, 'sales_start_at' => now()->addDay()]);
        $refused(['tickets' => [UrlUtils::encodeId($early->id) => 1]])->assertSessionHas('error', __('messages.tickets_not_available'));

        [, , $other, $otherTicket] = $this->freeEvent();
        $refused(['tickets' => [UrlUtils::encodeId($otherTicket->id) => 1]])->assertSessionHas('error', __('messages.ticket_not_found'));

        $refused(['addons' => [UrlUtils::encodeId(999999) => 1]])->assertSessionHas('error', __('messages.ticket_not_found'));

        $addon = $this->createTicket($event, ['price' => 0, 'quantity' => 50, 'is_addon' => true, 'max_per_order' => 1]);
        $refused(['addons' => [UrlUtils::encodeId($addon->id) => 2]])->assertSessionHas('error', __('messages.exceeded_max_per_order', ['max' => 1]));

        $refused(['gift_card_code' => 'NOSUCHCARD'])->assertSessionHas('error', __('messages.gift_card_invalid'));

        $refused(['event_date' => '2031-02-03'])->assertSessionHas('error', __('messages.event_date_has_changed'));

        $this->assertSame(0, Sale::count());
    }

    public function test_a_guest_list_refusal_keeps_its_words(): void
    {
        [, $role, $event, $ticket] = $this->freeEvent(['individual_tickets' => true]);
        $guests = fn (array $emails) => array_map(fn ($e) => ['name' => 'G '.$e, 'email' => $e], $emails);
        $two = [UrlUtils::encodeId($ticket->id) => 2];

        $this->post_($role, $this->single($event, $ticket, ['tickets' => $two, 'guests' => $guests(['a@gmail.com', 'a@gmail.com'])]))
            ->assertRedirect(self::FROM)->assertSessionHas('error', __('messages.duplicate_guest_emails'));

        $this->post_($role, $this->single($event, $ticket, ['tickets' => $two, 'guests' => $guests(['a@gmail.com', 'b@gmail.com', 'c@gmail.com'])]))
            ->assertRedirect(self::FROM)->assertSessionHas('error', __('messages.error'));

        $this->assertSame(0, Sale::count());
    }

    public function test_a_combined_house_says_it_is_sold_out(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->createEvent($role, ['tickets_enabled' => true, 'payment_method' => 'cash', 'ticket_currency_code' => 'USD',
            'creator_role_id' => $role->id, 'total_tickets_mode' => 'combined']);
        $a = $this->createTicket($event, ['price' => 0, 'quantity' => 2]);
        $b = $this->createTicket($event, ['price' => 0, 'quantity' => 2]);
        $this->createSale($event, $role, ['status' => 'paid', 'email' => 'held@gmail.com'], $a, 2);

        $this->post_($role, $this->single($event, $b, ['tickets' => [UrlUtils::encodeId($b->id) => 1]]))
            ->assertRedirect(self::FROM)->assertSessionHas('error', __('messages.tickets_not_available'));
    }

    public function test_a_cart_posted_out_of_order_is_filed_under_its_lowest_event(): void
    {
        Bus::fake([SendWebhook::class]);
        [$owner, $role, $first, $firstTicket] = $this->freeEvent();
        [, , $second, $secondTicket] = $this->freeEvent([], $role);
        Webhook::create(['user_id' => $owner->id, 'url' => 'https://hooks.example.org/in', 'secret' => 's', 'is_active' => true]);

        $this->post_($role, ['name' => 'Cart Buyer', 'email' => 'cart@gmail.com', 'legs' => [$this->leg($second, $secondTicket), $this->leg($first, $firstTicket)]])
            ->assertRedirect();

        $primary = Sale::where('event_id', $first->id)->sole();
        $other = Sale::where('event_id', $second->id)->sole();
        $this->assertSame($primary->id, $primary->order_id);
        $this->assertSame($primary->id, $other->order_id);
        $this->assertSame('paid', $primary->status);

        $audit = AuditLog::where('action', 'sale.checkout')->sole();
        $this->assertSame([$primary->id, 'event_id:'.$first->id], [$audit->model_id, $audit->metadata]);

        // sale.created for every leg, in order, before the free order's settlement says paid.
        $sent = Bus::dispatchedAfterResponse(SendWebhook::class)
            ->map(fn ($job) => $this->prop($job, 'eventType').':'.$this->prop($job, 'payload')['data']->id)
            ->values()->all();
        $created = array_values(array_filter($sent, fn ($line) => str_starts_with($line, 'sale.created:')));
        $this->assertSame(['sale.created:'.UrlUtils::encodeId($primary->id), 'sale.created:'.UrlUtils::encodeId($other->id)], $created);
        $this->assertSame($created, array_slice($sent, 0, 2), 'created goes out before anything the settlement sends');
    }

    public function test_every_attendees_sale_is_announced_after_its_primary(): void
    {
        Bus::fake([SendWebhook::class]);
        [$owner, $role, $event, $ticket] = $this->freeEvent(['individual_tickets' => true]);
        Webhook::create(['user_id' => $owner->id, 'url' => 'https://hooks.example.org/in', 'secret' => 's', 'is_active' => true]);

        $this->post_($role, $this->single($event, $ticket, [
            'tickets' => [UrlUtils::encodeId($ticket->id) => 2],
            'guests' => [['name' => 'Door Buyer', 'email' => 'door-buyer@gmail.com'], ['name' => 'Second Guest', 'email' => 'second@gmail.com']],
        ]))->assertRedirect();

        $primary = Sale::where('email', 'door-buyer@gmail.com')->sole();
        $guest = Sale::where('email', 'second@gmail.com')->sole();
        $created = Bus::dispatchedAfterResponse(SendWebhook::class)
            ->filter(fn ($job) => $this->prop($job, 'eventType') === 'sale.created')
            ->map(fn ($job) => $this->prop($job, 'payload')['data']->id)
            ->values()->all();
        $this->assertSame([UrlUtils::encodeId($primary->id), UrlUtils::encodeId($guest->id)], $created);
    }

    /**
     * sale.created reports the sale in hand. The web checkout left its status to the column's
     * default, so until 2026-11-30 a priced order was announced with `status: null`, which the
     * documented sale object never is (found while S2.10 put the API's sale on the same Action,
     * whose sale already said unpaid).
     */
    public function test_a_priced_orders_sale_created_reports_it_unpaid(): void
    {
        Bus::fake([SendWebhook::class]);
        [$owner, $role, $event] = $this->freeEvent();
        $priced = $this->createTicket($event, ['price' => 10, 'quantity' => 50]);
        Webhook::create(['user_id' => $owner->id, 'url' => 'https://hooks.example.org/in', 'secret' => 's', 'is_active' => true]);

        $this->post_($role, $this->single($event, $priced))->assertRedirect();

        $this->assertSame('unpaid', Sale::sole()->status);
        $statuses = Bus::dispatchedAfterResponse(SendWebhook::class)
            ->filter(fn ($job) => $this->prop($job, 'eventType') === 'sale.created')
            ->map(fn ($job) => $this->prop($job, 'payload')['data']->status)
            ->values()->all();
        $this->assertSame(['unpaid'], $statuses);
    }

    public function test_a_hosted_stub_account_takes_the_session_attribution_and_its_sale_the_cookies(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        $owner->forceFill(['timezone' => 'Asia/Tokyo', 'language_code' => 'he'])->save();
        [, $role, $event, $ticket] = $this->freeEvent([], $this->createRole($owner));

        $this->withSession(['utm_params' => ['utm_source' => 'from-session', 'utm_medium' => 'm1'], 'utm_landing_page' => '/landing'])
            ->withCookie('utm_params', json_encode(['utm_source' => 'from-cookie', 'utm_campaign' => 'c2']))
            ->withCookie('utm_referrer_url', 'https://referrer.example.org')
            ->post_($role, $this->single($event, $ticket, [
                'email' => 'new-buyer@gmail.com', 'create_account' => 1, 'password' => 'secret-pass-1', 'terms' => 1,
            ]))
            ->assertRedirect();

        $user = User::where('email', 'new-buyer@gmail.com')->sole();
        $this->assertSame(
            ['Asia/Tokyo', 'he', 'from-session', 'm1', null, 'https://referrer.example.org', '/landing', 'ticket'],
            [$user->timezone, $user->language_code, $user->utm_source, $user->utm_medium, $user->utm_campaign, $user->referrer_url, $user->landing_page, $user->signup_intent]
        );
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertFalse(session()->has('utm_params'), 'the stub account uses the attribution up');

        // Opening the account forgot the session's attribution, so the sale took the cookie's.
        $sale = Sale::where('email', 'new-buyer@gmail.com')->sole();
        $this->assertSame([$user->id, 'from-cookie', null, 'c2'], [$sale->user_id, $sale->utm_source, $sale->utm_medium, $sale->utm_campaign]);
    }

    public function test_a_stub_account_falls_back_to_the_cookie_attribution(): void
    {
        config(['app.hosted' => true]);
        [, $role, $event, $ticket] = $this->freeEvent();

        $this->withCookie('utm_params', json_encode(['utm_source' => 'from-cookie', 'utm_term' => 't3']))
            ->post_($role, $this->single($event, $ticket, [
                'email' => 'cookie-buyer@gmail.com', 'create_account' => 1, 'password' => 'secret-pass-1', 'terms' => 1,
            ]))
            ->assertRedirect();

        $user = User::where('email', 'cookie-buyer@gmail.com')->sole();
        $this->assertSame(['from-cookie', 't3'], [$user->utm_source, $user->utm_term]);
    }

    public function test_a_signed_in_buyers_sale_takes_the_session_attribution(): void
    {
        [, $role, $event, $ticket] = $this->freeEvent();
        $buyer = $this->createOwner();

        $this->actingAs($buyer)
            ->withSession(['utm_params' => ['utm_source' => 'from-session']])
            ->withCookie('utm_params', json_encode(['utm_source' => 'from-cookie']))
            ->post_($role, $this->single($event, $ticket))
            ->assertRedirect();

        $sale = Sale::where('email', 'door-buyer@gmail.com')->sole();
        $this->assertSame([$buyer->id, 'from-session'], [$sale->user_id, $sale->utm_source]);
        $this->assertSame(2, User::count(), 'no account was opened');
    }

    public function test_a_newsletter_click_is_kept_on_the_sale(): void
    {
        [, $role, $event, $ticket] = $this->freeEvent();

        $this->withSession(['utm_params' => ['utm_source' => 'newsletter', 'utm_campaign' => UrlUtils::encodeId(4242)]])
            ->post_($role, $this->single($event, $ticket))->assertRedirect();

        $this->assertSame(4242, (int) Sale::sole()->newsletter_id);
    }

    public function test_the_marketing_choice_and_a_boost_click_are_kept_on_the_sale(): void
    {
        [$owner, $role, $event, $ticket] = $this->freeEvent();
        $campaign = BoostCampaign::create([
            'event_id' => $event->id, 'role_id' => $role->id, 'user_id' => $owner->id, 'channel' => 'meta',
            'name' => 'Boost', 'status' => 'active', 'billing_status' => 'charged', 'user_budget' => 100,
            'total_charged' => 120, 'actual_spend' => 40,
        ]);

        $this->withUnencryptedCookie('cookie_consent', 'analytics.marketing.'.now()->timestamp)
            ->withSession(['utm_params' => ['utm_source' => 'boost', 'utm_campaign' => UrlUtils::encodeId($campaign->id)]])
            ->post_($role, $this->single($event, $ticket))->assertRedirect();

        $sale = Sale::sole();
        $this->assertSame([1, $campaign->id], [(int) $sale->ad_consent, $sale->boost_campaign_id]);
    }

    public function test_the_stock_check_refuses_what_an_order_may_not_hold(): void
    {
        [, $role, $event] = $this->freeEvent();
        $capped = $this->createTicket($event, ['price' => 0, 'quantity' => 50, 'max_per_order' => 2]);
        $pass = $this->createTicket($event, ['price' => 0, 'quantity' => 50, 'is_pass' => true]);
        $addon = $this->createTicket($event, ['price' => 0, 'quantity' => 1, 'is_addon' => true]);

        $this->post_($role, $this->single($event, $capped, ['tickets' => [UrlUtils::encodeId($capped->id) => 3]]))
            ->assertSessionHas('error', __('messages.exceeded_max_per_order', ['max' => 2]));

        $this->post_($role, $this->single($event, $capped, ['tickets' => [UrlUtils::encodeId($capped->id) => 1, UrlUtils::encodeId($pass->id) => 1]]))
            ->assertSessionHas('error', __('messages.pass_cannot_combine'));

        $this->post_($role, $this->single($event, $capped, ['addons' => [UrlUtils::encodeId($addon->id) => 2]]))
            ->assertSessionHas('error', __('messages.tickets_not_available'));

        $this->assertSame(0, Sale::count());
    }

    public function test_a_gift_card_code_is_read_however_it_is_typed(): void
    {
        [$owner, $role, $event] = $this->freeEvent();
        $paid = $this->createTicket($event, ['price' => 20, 'quantity' => 50]);
        $card = new GiftCard;
        $card->forceFill([
            'role_id' => $role->id, 'code' => 'ABCD1234', 'secret' => str_repeat('g', 32), 'amount' => 50,
            'remaining_amount' => 50, 'currency_code' => 'USD', 'status' => 'active', 'payment_method' => 'cash',
            'purchaser_name' => 'Alice', 'purchaser_email' => 'alice@test.dev', 'recipient_name' => 'Bob',
            'recipient_email' => 'bob@test.dev', 'activated_at' => now(),
        ])->save();

        $this->post_($role, $this->single($event, $paid, ['gift_card_code' => 'abcd-1234']))->assertRedirect();

        $sale = Sale::sole();
        $this->assertSame([$card->id, 20.0, 'paid'], [$sale->gift_card_id, (float) $sale->gift_card_amount, $sale->status]);
        $this->assertSame(30.0, (float) $card->fresh()->remaining_amount);
    }

    public function test_an_embedded_free_checkout_lands_on_the_embedded_ticket(): void
    {
        [, $role, $event, $ticket] = $this->freeEvent();

        $response = $this->post_($role, $this->single($event, $ticket, ['embed' => 1]));
        $sale = Sale::sole();

        $response->assertRedirect(route('ticket.view', ['event_id' => UrlUtils::encodeId($event->id), 'secret' => $sale->secret]).'?embed=true');
    }
}
