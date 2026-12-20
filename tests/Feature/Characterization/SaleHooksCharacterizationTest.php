<?php

namespace Tests\Feature\Characterization;

use App\Jobs\NotifyWaitlist;
use App\Models\AnalyticsEventsDaily;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What a sale's own hooks do when its status changes, for the parts no door's test reached: a
 * registration (an RSVP) that is released gives its place back on its date and takes itself off
 * the day's sales count; a released sale tells the waitlist of its event and date, once for a
 * group (by its primary row); and an order released from its primary releases each of its rows
 * once, a leg that leads a group of its own included. Every door that changes a sale reaches these, so they are pinned
 * through the model.
 */
class SaleHooksCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_a_released_registration_gives_its_place_back_and_leaves_the_days_count(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $event = $this->createEvent($role, ['rsvp_enabled' => true]);
        $sale = $this->createSale($event, $role, ['status' => 'paid', 'payment_method' => 'rsvp']);
        $date = $sale->event_date;

        // What the registration door counted when it was made.
        $event->updateRsvpSold($date, 2);
        AnalyticsEventsDaily::incrementSale($event->id, 0);
        AnalyticsEventsDaily::incrementSale($event->id, 0);
        $day = $sale->created_at->toDateString();

        $sale->status = 'cancelled';
        $sale->save();

        $this->assertSame([$date => 1], json_decode($event->fresh()->rsvp_sold, true), 'one place back on its own date');
        $this->assertSame(1, (int) DB::table('analytics_events_daily')->where('event_id', $event->id)->where('date', $day)->value('sales_count'), 'off the count of the day it was made');
    }

    public function test_a_released_sale_tells_its_dates_waitlist_once_for_a_group(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $event = $this->createEvent($role);
        $primary = $this->createSale($event, $role, ['status' => 'paid', 'payment_method' => 'cash']);
        $guest = $this->createSale($event, $role, ['status' => 'paid', 'payment_method' => 'cash', 'email' => 'guest@gmail.com']);
        $primary->forceFill(['group_id' => $primary->id])->save();
        $guest->forceFill(['group_id' => $primary->id])->save();

        Bus::fake([NotifyWaitlist::class]);
        $primary->status = 'cancelled';
        $primary->save();

        $this->assertSame('cancelled', $guest->fresh()->status, 'sanity check: the group followed its primary');
        Bus::assertDispatchedTimes(NotifyWaitlist::class, 1);
        Bus::assertDispatched(NotifyWaitlist::class, fn ($job) => (fn () => [$this->eventId, $this->eventDate])->call($job) === [$event->id, $primary->event_date]);
    }

    /**
     * The order's rows are released in one flat pass, and a leg that leads a group of its own does
     * not cascade again inside it (the cascade flag): each row gives its places back once.
     */
    public function test_an_order_released_from_its_primary_gives_each_place_back_once(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $eventA = $this->createEvent($role, ['name' => 'Leg A']);
        $eventB = $this->createEvent($role, ['name' => 'Leg B']);
        $ticketA = $this->createTicket($eventA, ['price' => 10]);
        $ticketB = $this->createTicket($eventB, ['price' => 10]);
        $legA = $this->createSale($eventA, $role, ['status' => 'paid'], $ticketA);
        $legB = $this->createSale($eventB, $role, ['status' => 'paid'], $ticketB);
        $guestB = $this->createSale($eventB, $role, ['status' => 'paid', 'email' => 'guest@gmail.com'], $ticketB);
        $legA->forceFill(['order_id' => $legA->id, 'group_id' => $legA->id])->save();
        $legB->forceFill(['order_id' => $legA->id, 'group_id' => $legB->id])->save();
        $guestB->forceFill(['order_id' => $legA->id, 'group_id' => $legB->id])->save();
        // Three more places sold on B, other buyers', so a place given back twice shows.
        $ticketB->updateSold($legB->event_date, 3);
        $soldOnB = fn () => json_decode($ticketB->fresh()->sold, true)[$ticketB->fresh()->soldKey($legB->event_date)];
        $before = $soldOnB();

        $legA->status = 'cancelled';
        $legA->save();

        $this->assertSame(['cancelled', 'cancelled'], [$legB->fresh()->status, $guestB->fresh()->status]);
        $this->assertSame($before - 2, $soldOnB(), 'each of the two places given back once');
    }
}
