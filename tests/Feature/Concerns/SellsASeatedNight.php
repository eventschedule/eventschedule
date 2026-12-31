<?php

namespace Tests\Feature\Concerns;

use App\Actions\Appointments\BookingCancelledBy;
use App\Actions\Appointments\CancelBooking;
use App\Actions\Events\Save\EventFields;
use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\AppointmentType;
use App\Models\Event;
use App\Models\EventFeed;
use App\Models\EventFeedItem;
use App\Models\EventSeatingMap;
use App\Models\GiftCard;
use App\Models\PromoCode;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Appointments\AppointmentService;
use App\Services\Calendars\CalDAVService;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Calendars\MicrosoftCalendarService;
use App\Services\Feeds\FeedEventWriter;
use App\Services\Seating\BoxOfficeSeatingService;
use App\Services\Seating\SeatingMapService;
use App\Services\Ticketing\InstallmentService;
use App\Services\Ticketing\PassBookingService;
use App\Services\Ticketing\PassRedemptionService;
use App\Services\Ticketing\SaleSettlementService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Google\Service\Calendar\EventDateTime;
use Illuminate\Support\Facades\Hash;

/**
 * One seated night on sale, and every door at which somebody waits while its tickets, its orders or
 * its seats change. through() does what the door needs beforehand and returns the act itself.
 */
trait SellsASeatedNight
{
    use CreatesScheduleData;
    use FakesStripeRefunds;

    private User $owner;

    private Role $role;

    private Event $event;

    private EventSeatingMap $map;

    private Ticket $stalls;

    private Ticket $pass;

    private PromoCode $promo;

    private GiftCard $card;

    private object $stripe;

    private static ?string $keyHash = null;

    private function putTheNightOnSale(): void
    {
        $this->owner = $this->createOwner();
        $this->owner->forceFill(['name' => 'Owner', 'email' => 'owner@gmail.com', 'invoiceninja_api_key' => 'key', 'invoiceninja_api_url' => 'https://invoicing.example', 'invoiceninja_webhook_secret' => 'ninja'])->saveQuietly();
        $this->role = $this->createRole($this->owner);
        $plan = SeatingPlan::create(['role_id' => $this->role->id, 'name' => 'House']);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground']);
        $section = SeatingSection::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $level->id, 'name' => 'Stalls', 'band' => 'Stalls', 'kind' => 'seated']);
        foreach (range(1, 10) as $n) {
            SeatingSeat::create(['seating_plan_id' => $plan->id, 'seating_section_id' => $section->id, 'row_label' => 'A', 'row_position' => 1, 'seat_label' => (string) $n, 'position' => $n]);
        }

        $this->event = $this->open(['seating_plan_id' => $plan->id]);
        $this->stalls = $this->createTicket($this->event, ['type' => 'Stalls', 'quantity' => 0, 'price' => 40, 'seating_band' => 'Stalls']);
        $this->pass = $this->createTicket($this->event, ['type' => 'Pass', 'quantity' => 100, 'price' => 50, 'is_pass' => true, 'pass_usage_type' => 'unlimited', 'pass_scope' => 'this_event', 'pass_allow_booking' => true, 'seating_band' => null]);
        $this->map = app(SeatingMapService::class)->materialize($this->event->fresh());
        $this->promo = PromoCode::create(['event_id' => $this->event->id, 'code' => 'TEN', 'type' => 'percentage', 'value' => 10, 'is_active' => true]);
        $this->card = new GiftCard;
        $this->card->forceFill([
            'role_id' => $this->role->id, 'code' => 'CARD2345WXYZ', 'secret' => 'card', 'amount' => 50, 'remaining_amount' => 50, 'currency_code' => 'USD', 'status' => 'active',
            'payment_method' => 'cash', 'purchaser_name' => 'Alice', 'purchaser_email' => 'alice@gmail.com', 'recipient_name' => 'Bob', 'recipient_email' => 'bob@gmail.com', 'activated_at' => now(),
        ])->save();
        $this->stripe = $this->fakeStripeRefunds();
    }

    private function open(array $attrs = []): Event
    {
        return $this->createEvent($this->role, $attrs + ['creator_role_id' => $this->role->id, 'tickets_enabled' => true, 'payment_method' => 'cash', 'ticket_currency_code' => 'USD']);
    }

    /** @return list<int> free seats, from the front */
    private function freeSeats(int $count): array
    {
        return SeatingSeat::where('event_seating_map_id', $this->map->id)->where('status', 'available')->orderBy('position')->limit($count)->pluck('id')->all();
    }

    private function leg(Event $event, ?Ticket $ticket = null, int $quantity = 1): array
    {
        return ['event_id' => UrlUtils::encodeId($event->id), 'event_date' => $event->saleEventDateFromStartsAt()] + ($ticket ? ['tickets' => [UrlUtils::encodeId($ticket->id) => $quantity]] : []);
    }

    private function pick(int $count): void
    {
        $this->postJson(route('seating.hold', ['subdomain' => $this->role->subdomain]), [
            'event_id' => UrlUtils::encodeId($this->event->id), 'date' => $this->event->saleEventDateFromStartsAt(), 'seat_ids' => $this->freeSeats($count),
        ])->assertOk();
    }

    private function buyer(): array
    {
        return ['name' => 'Buyer', 'email' => 'buyer@gmail.com'];
    }

    private function checkOut(array $order): void
    {
        $this->post(route('event.checkout', ['subdomain' => $this->role->subdomain]), $order + $this->buyer())->assertRedirect()->assertSessionMissing('error');
    }

    /** Two seats, with a code and a gift card, not yet paid for. */
    private function anOrder(array $attrs = []): Sale
    {
        $this->pick(2);
        $this->checkOut($this->leg($this->event, $this->stalls, 2) + ['promo_code' => 'TEN', 'gift_card_code' => $this->card->code]);
        $sale = Sale::latest('id')->firstOrFail();
        $sale->forceFill($attrs)->save();

        return $sale->fresh();
    }

    private function action(Sale $sale, string $action): \Closure
    {
        return fn () => $this->actingAs($this->owner)->post(route('sales.action', ['sale_id' => UrlUtils::encodeId($sale->id)]), ['action' => $action])->assertRedirect()->assertSessionMissing('error');
    }

    private function operator(): User
    {
        $operator = $this->createOwner(true);
        $operator->forceFill(['name' => 'Operator', 'email' => 'operator@gmail.com'])->saveQuietly();

        return $operator;
    }

    private function passHolder(): Sale
    {
        return $this->createSale($this->event, $this->role, ['email' => 'holder@gmail.com'], $this->pass);
    }

    private function tonight(): void
    {
        Event::whereKey($this->event->id)->update(['starts_at' => now()->addMinutes(10)->format('Y-m-d H:i:s')]);
        $this->event->refresh();
        $date = $this->event->saleEventDateFromStartsAt();
        EventSeatingMap::whereKey($this->map->id)->update(['event_date' => $date]);
        Sale::where('event_id', $this->event->id)->update(['event_date' => $date]);
    }

    /** @return list<string> */
    private static function doors(): array
    {
        return [
            'an order', 'an order across two events', 'an order by API', 'a registration', 'an import',
            'a pass booked', 'a pass booking given back', 'a pass scanned', 'a ticket scanned',
            'the buyer backs out', 'the payment page is left', 'time runs out', 'a registration cancelled', 'an order across two events cancelled',
            'marked paid', 'cancelled', 'refunded', 'deleted', 'approved', 'a mismatch refunded',
            'a payment', 'a payment that does not match', 'a part paid', 'a part paid, the sale paid before', 'a plan cancelled', 'an invoice paid', 'a gift card paid',
            'an appointment booked', 'an appointment moved', 'an appointment cancelled',
            'a seat picked', 'the picked seats let go', 'the desk sells', 'the desk gives a seat back', 'the desk moves somebody', 'the desk holds a seat', 'the desk frees a held seat',
            'the event saved', 'the event moved', 'Google moves it', 'Outlook moves it', 'CalDAV moves it', 'its feed moves it',
        ];
    }

    private function through(string $door): \Closure
    {
        $desk = app(BoxOfficeSeatingService::class);

        switch ($door) {
            case 'an order':
                $this->pick(2);

                return fn () => $this->checkOut($this->leg($this->event, $this->stalls, 2) + ['promo_code' => 'TEN', 'gift_card_code' => $this->card->code]);
            case 'an order across two events':
                return $this->twoEvents();
            case 'an order by API':
                $this->owner->forceFill(['api_key' => substr(hash('sha256', 'testapikey'), 0, 8), 'api_key_hash' => self::$keyHash ??= Hash::make('testapikey'), 'api_key_expires_at' => now()->addYear()])->save();

                return fn () => $this->withHeaders(['X-API-Key' => 'testapikey'])->postJson('/api/sales', $this->leg($this->event, $this->stalls) + $this->buyer())->assertCreated();
            case 'a registration':
                $event = $this->open(['tickets_enabled' => false, 'rsvp_enabled' => true, 'rsvp_limit' => 5]);

                return fn () => $this->post(route('event.rsvp', ['subdomain' => $this->role->subdomain]), $this->leg($event) + $this->buyer())->assertRedirect()->assertSessionMissing('error');
            case 'an import':
                return fn () => $this->actingAs($this->owner)->post(route('sales.import_store'), [
                    'ticket_id' => UrlUtils::encodeId($this->stalls->id), 'default_status' => 'paid',
                    'entries' => [['name' => 'One', 'email' => 'one@gmail.com', 'quantity' => 2], ['name' => 'Again', 'email' => 'one@gmail.com', 'quantity' => 1], ['name' => 'Two', 'email' => 'two@gmail.com', 'quantity' => 1]],
                ] + $this->leg($this->event))->assertRedirect()->assertSessionMissing('error');
            case 'a pass booked':
                $holder = $this->passHolder();

                return fn () => $this->assertTrue(app(PassBookingService::class)->book($holder, $this->event->id, $this->event->saleEventDateFromStartsAt())->ok);
            case 'a pass booking given back':
                $holder = $this->passHolder();
                app(PassBookingService::class)->book($holder, $this->event->id, $this->event->saleEventDateFromStartsAt());

                return fn () => $this->assertTrue(app(PassBookingService::class)->cancel($holder, $this->event->id, $this->event->saleEventDateFromStartsAt())->ok);
            case 'a pass scanned':
                $holder = $this->passHolder();
                $this->tonight();

                return fn () => $this->assertSame('valid', app(PassRedemptionService::class)->redeem($holder, $this->event->fresh(), now())->pass_status);
            case 'a ticket scanned':
                $sale = $this->anOrder(['status' => 'paid']);
                $this->tonight();

                return fn () => $this->actingAs($this->owner)->postJson(route('ticket.scanned', ['event_id' => UrlUtils::encodeId($this->event->id), 'secret' => $sale->secret]))->assertOk()->assertJson(['verdict' => 'checked_in', 'admitted_now' => 2]);
            case 'the buyer backs out':
                $sale = $this->anOrder();

                return fn () => $this->get(route('checkout.cancel', ['subdomain' => $this->role->subdomain, 'sale_id' => UrlUtils::encodeId($sale->id)]).'?secret='.$sale->secret)->assertRedirect();
            case 'the payment page is left':
                $this->owner->forceFill(['payment_url' => 'https://pay.example.org/x', 'payment_secret' => 'pay-secret'])->save();
                $sale = $this->anOrder();

                return fn () => $this->get(route('payment_url.cancel', ['subdomain' => $this->role->subdomain, 'sale_id' => UrlUtils::encodeId($sale->id)]).'?secret=pay-secret')->assertRedirect();
            case 'time runs out':
                $this->event->forceFill(['expire_unpaid_tickets' => 1])->save();
                $this->anOrder(['created_at' => now()->subDay()]);

                return fn () => $this->artisan('app:release-tickets')->assertSuccessful();
            case 'a registration cancelled':
                $event = $this->open(['tickets_enabled' => false, 'rsvp_enabled' => true]);
                $sale = $this->createSale($event, $this->role, ['payment_method' => 'rsvp', 'email' => 'guest@gmail.com']);

                return fn () => $this->post(route('rsvp.cancel', ['sale_id' => UrlUtils::encodeId($sale->id)]), ['secret' => $sale->secret])->assertRedirect();
            case 'an order across two events cancelled':
                $this->twoEvents()();

                return $this->action(Sale::orderBy('id')->firstOrFail(), 'cancel');
            case 'marked paid':
                return $this->action($this->anOrder(), 'mark_paid');
            case 'cancelled':
                return $this->action($this->anOrder(['status' => 'paid']), 'cancel');
            case 'refunded':
                return $this->action($this->anOrder(['status' => 'paid', 'payment_method' => 'stripe', 'transaction_reference' => 'pi_1']), 'refund');
            case 'deleted':
                return $this->action($this->anOrder(['status' => 'paid']), 'delete');
            case 'approved':
                $sale = $this->anOrder(['status' => 'amount_mismatch', 'transaction_reference' => 'pi_1']);
                $admin = $this->operator();

                return fn () => $this->actingAs($admin)->withSession(['admin_password_confirmed_at' => time()])->post(route('admin.sale.approve', ['sale' => $sale->id]))->assertRedirect()->assertSessionMissing('error');
            case 'a mismatch refunded':
                $sale = $this->anOrder(['status' => 'amount_mismatch', 'payment_method' => 'stripe', 'transaction_reference' => 'pi_1']);
                $admin = $this->operator();

                return fn () => $this->actingAs($admin)->withSession(['admin_password_confirmed_at' => time()])->post(route('admin.sale.refund', ['sale' => $sale->id]))->assertRedirect()->assertSessionMissing('error');
            case 'a payment':
                $sale = $this->anOrder(['payment_method' => 'stripe']);

                return fn () => $this->assertSame('paid', app(SaleSettlementService::class)->settle($sale, 'pi_1', (float) $sale->payment_amount, 'stripe'));
            case 'a payment that does not match':
                $sale = $this->anOrder(['payment_method' => 'stripe']);

                return fn () => $this->assertSame('amount_mismatch', app(SaleSettlementService::class)->settle($sale, 'pi_1', 1.0, 'stripe'));
            case 'a part paid':
            case 'a part paid, the sale paid before':
                $sale = $this->anOrder(['payment_method' => 'stripe', 'status' => $door === 'a part paid' ? 'unpaid' : 'paid']);
                $plan = app(InstallmentService::class)->createPlan($sale, $this->event->forceFill(['installment_count' => 2]), 22, 'USD');

                return fn () => $this->assertSame('settled', app(InstallmentService::class)->settle($plan, $plan->installments->first(), false, 11.0, 'pi_1'));
            case 'a plan cancelled':
                $plan = app(InstallmentService::class)->createPlan($this->anOrder(['status' => 'paid']), $this->event->forceFill(['installment_count' => 2]), 22, 'USD');

                return fn () => app(InstallmentService::class)->cancelPlan($plan);
            case 'an invoice paid':
                $event = $this->open(['payment_method' => 'invoiceninja']);
                $this->createTicket($event, ['price' => 150, 'invoiceninja_product_id' => 'prod-1']);
                $this->createSale($event, $this->role, ['status' => 'unpaid', 'payment_method' => 'invoiceninja', 'transaction_reference' => 'sub:x', 'email' => 'link@gmail.com']);

                return fn () => $this->postJson(route('invoiceninja.event_purchase_webhook', ['event' => UrlUtils::encodeId($event->id)]), [
                    'client' => ['contacts' => [['email' => 'link@gmail.com']]], 'line_items' => [['product_id' => 'prod-1', 'quantity' => 2]], 'amount' => 300,
                ], ['X-Webhook-Secret' => 'ninja'])->assertOk();
            case 'a gift card paid':
                $this->card->forceFill(['status' => 'unpaid', 'payment_method' => 'invoiceninja', 'transaction_reference' => 'inv_1', 'activated_at' => null])->save();

                return fn () => $this->postJson(route('invoiceninja.webhook'), ['paymentables' => [['invoice_id' => 'inv_1', 'amount' => 50]]], ['X-Webhook-Secret' => 'ninja'])->assertOk();
            case 'an appointment booked':
                [$type, $slots] = $this->appointments();

                return fn () => $this->assertSame('paid', app(AppointmentService::class)->book($type, $this->role, $this->buyer() + ['slot' => $slots[0]['utc']])->status);
            case 'an appointment moved':
                [$type, $slots] = $this->appointments();
                $sale = app(AppointmentService::class)->book($type, $this->role, $this->buyer() + ['slot' => $slots[0]['utc']]);

                return fn () => app(AppointmentService::class)->reschedule($sale->fresh(), end($slots)['utc']);
            case 'an appointment cancelled':
                $event = $this->open(['tickets_enabled' => false, 'appointment_type_id' => $this->createAppointmentType($this->role)->id]);
                $sale = $this->createSale($event, $this->role, ['payment_method' => 'cash', 'email' => 'guest@gmail.com'], $this->createTicket($event, ['quantity' => 1]));

                return fn () => $this->assertTrue(app(CancelBooking::class)->handle($sale, BookingCancelledBy::Guest));
            case 'a seat picked':
                $this->pick(2);

                return fn () => $this->pick(1);
            case 'the picked seats let go':
                $this->pick(2);

                return fn () => $this->pick(0);
            case 'the desk sells':
                return fn () => $desk->bookSeats($this->map, $this->freeSeats(2), $this->buyer() + ['subdomain' => $this->role->subdomain, 'phone' => null, 'status' => 'paid', 'amount' => null]);
            case 'the desk gives a seat back':
                $sale = $this->anOrder(['status' => 'paid']);

                return fn () => $desk->releaseSeats($this->map, [SeatingSeat::where('sale_id', $sale->id)->orderBy('id')->value('id')]);
            case 'the desk moves somebody':
                $sale = $this->anOrder(['status' => 'paid']);

                return fn () => $desk->exchange($this->map, SeatingSeat::where('sale_id', $sale->id)->orderBy('id')->value('id'), $this->freeSeats(1)[0]);
            case 'the desk holds a seat':
                return fn () => $desk->block($this->map, $this->freeSeats(2), 'house');
            case 'the desk frees a held seat':
                $seats = $this->freeSeats(2);
                $desk->block($this->map, $seats, 'house');

                return fn () => $desk->unblock($this->map, $seats);
            case 'the event saved':
            case 'the event moved':
                $this->createSale($this->event, $this->role, ['email' => 'holder@gmail.com'], $this->pass);
                $starts = Carbon::parse($this->event->localStartsAt())->addDays($door === 'the event moved' ? 1 : 0)->format('Y-m-d H:i:s');

                return fn () => app(SaveEvent::class)->handle(new SaveEventInput($this->role, new EventFields(['name' => 'Saved', 'starts_at' => $starts]), $this->owner, $this->event->fresh()));
            case 'Google moves it':
            case 'Outlook moves it':
            case 'CalDAV moves it':
            case 'its feed moves it':
                $this->anOrder(['status' => 'paid']);

                return $this->movedFromElsewhere($door, $this->event->fresh(), Carbon::parse($this->event->starts_at, 'UTC')->addDay());
        }

        throw new \LogicException("no such door: {$door}");
    }

    /** @return array{0: AppointmentType, 1: list<array{utc: string}>} the times that are open on two days */
    private function appointments(): array
    {
        $type = $this->createAppointmentType($this->role, ['weekly_windows' => array_fill(0, 7, [['start' => '09:00', 'end' => '17:00']])]);
        $days = app(AppointmentService::class)->availableSlots($type, now()->addDays(2)->format('Y-m-d'), 2)['days'];

        return [$type, array_merge(...array_values($days))];
    }

    /** What a connected calendar, or the feed the event came from, does with an entry that has a new time. */
    private function movedFromElsewhere(string $door, Event $event, Carbon $to): \Closure
    {
        $inbound = fn (string $service, string $method, mixed ...$with) => $this->assertTrue((new \ReflectionMethod($service, $method))->invoke(app($service), ...$with));
        [$words, $end] = [['summary' => $event->name, 'description' => null, 'location' => null], $to->copy()->addHours(2)];

        switch ($door) {
            case 'Google moves it':
                [$starts, $ends] = [new EventDateTime, new EventDateTime];
                $starts->setDateTime($to->toIso8601String());
                $ends->setDateTime($end->toIso8601String());

                return fn () => $inbound(GoogleCalendarService::class, 'updateEventFromGoogle', $event, $words + ['start' => $starts, 'end' => $ends], $this->role);
            case 'Outlook moves it':
                $at = fn (Carbon $time) => ['dateTime' => $time->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'];

                return fn () => $inbound(MicrosoftCalendarService::class, 'updateEventFromMicrosoft', ['subject' => $event->name, 'start' => $at($to), 'end' => $at($end), 'isAllDay' => false], $event, $this->role);
            case 'CalDAV moves it':
                $event->roles()->updateExistingPivot($this->role->id, ['caldav_event_uid' => 'an-entry']);

                return fn () => $inbound(CalDAVService::class, 'updateEventFromCalDAV', $words + ['uid' => 'an-entry', 'etag' => 'two', 'start' => $to, 'end' => $end, 'duration' => 2], $this->role);
            default:
                $url = 'https://calendar.example.org/shows.ics';
                $feed = EventFeed::create(['role_id' => $this->role->id, 'name' => 'Shows', 'url' => $url, 'url_hash' => EventFeed::hashOf($url), 'host' => 'calendar.example.org', 'kind' => EventFeed::KIND_CALENDAR, 'source_timezone' => 'UTC', 'publish_mode' => EventFeed::PUBLISH]);
                $item = EventFeedItem::create(['event_feed_id' => $feed->id, 'external_key' => EventFeedItem::keyFor('show'), 'external_id' => 'show', 'event_id' => $event->id]);
                $item->forceFill(['pending' => ['decide' => ['kind' => 'moved', 'starts_at' => $to->format('Y-m-d H:i:s')]]])->save();

                return fn () => $this->assertTrue(app(FeedEventWriter::class)->applyHeld($feed, $this->role, $item, $event, false, null));
        }
    }

    private function twoEvents(): \Closure
    {
        $second = $this->open(['name' => 'Second Night']);
        $ticket = $this->createTicket($second, ['price' => 10, 'quantity' => 5]);
        $first = $this->open(['name' => 'First Night']);
        $other = $this->createTicket($first, ['price' => 10, 'quantity' => 5]);

        return fn () => $this->checkOut(['legs' => [$this->leg($first, $other), $this->leg($second, $ticket, 2)], 'gift_card_code' => $this->card->code]);
    }
}
