<?php

namespace Tests\Feature;

use App\Models\AnalyticsEventsDaily;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Queries\Ticketing\SalesBooks;
use App\Queries\Ticketing\SalesBooksDifference;
use App\Services\Admin\AdminAlertService;
use App\Services\Admin\SalesBooksWatch;
use App\Services\Demo\DemoService;
use App\Services\Ticketing\InstallmentService;
use App\Services\Ticketing\SaleSettlementService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The nightly look at what an event counts beside its sales (SalesBooks, SalesBooksWatch): it finds a
 * count that has drifted, it says nothing of the states that only look like one, and it changes
 * nothing. A row on /admin that is wrong once is a row nobody reads again.
 */
class SalesBooksTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        $this->travelTo(Carbon::parse('2026-12-10 15:00:00'));
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner);
        AdminAlertService::flush();

        // The install has been counting since long before: a sale of another event, months ago.
        $old = $this->event(['name' => 'The first one']);
        AnalyticsEventsDaily::insert(['event_id' => $old->id, 'date' => '2026-06-01', 'sales_count' => 1, 'revenue' => 5, 'promo_sales_count' => 1, 'promo_discount_total' => 1]);
    }

    private function event(array $attrs = [], ?Role $role = null): Event
    {
        $role ??= $this->role;

        return $this->createEvent($role, $attrs + [
            'tickets_enabled' => true, 'payment_method' => 'cash', 'ticket_currency_code' => 'USD', 'creator_role_id' => $role->id, 'starts_at' => '2027-01-20 18:00:00',
        ]);
    }

    /** A sale through the door every payment goes through, so what it leaves is what the app leaves. */
    private function pay(Event $event, Ticket $ticket, array $attrs = [], int $quantity = 1): Sale
    {
        $sale = $this->createSale($event, $this->role, $attrs + ['status' => 'unpaid', 'payment_method' => 'stripe', 'payment_amount' => 40 * $quantity], $ticket, $quantity);
        $this->assertSame('paid', app(SaleSettlementService::class)->settle($sale, 'ref-'.$sale->id, null, 'stripe'));

        return $sale->fresh();
    }

    private function act(Sale $sale, string $action): void
    {
        $this->actingAs($this->owner)->post(route('sales.action', ['sale_id' => UrlUtils::encodeId($sale->id)]), ['action' => $action]);
    }

    /** @return list<string> everything all three find, wherever and whenever it is */
    private function found(): array
    {
        return collect(SalesBooks::CHECKS)->flatMap(fn (string $check) => app(SalesBooks::class)->differences($check))
            ->map(fn (SalesBooksDifference $difference) => $difference->message)->all();
    }

    private function rowOnTheDashboard(): ?array
    {
        AdminAlertService::flush();

        return AdminAlertService::items()->firstWhere('type', 'sales_books_differ');
    }

    // ---------------------------------------------------------------- what is a difference

    public function test_it_finds_a_count_that_drifted_either_way(): void
    {
        $event = $this->event();
        $this->pay($event, $low = $this->createTicket($event, ['price' => 40, 'quantity' => 50]), quantity: 2);
        $high = $this->createTicket($event, ['price' => 40, 'quantity' => 50]);
        $party = $this->event(['rsvp_enabled' => true, 'tickets_enabled' => false]);
        $this->createSale($party, $this->role, ['payment_method' => 'rsvp']);
        $this->assertCount(2, $this->found(), 'a registration written straight to the table: not counted, and not booked');

        DB::table('tickets')->where('id', $low->id)->update(['sold' => null]);
        DB::table('tickets')->where('id', $high->id)->update(['sold' => '{"2027-01-20":3}']);
        DB::table('analytics_events_daily')->where('event_id', $event->id)->update(['revenue' => 30]);

        $this->assertSame([
            "Ticket sold mismatch for ticket {$low->id} on 2027-01-20: actual=2, cached=0",
            "Ticket sold mismatch for ticket {$high->id} on 2027-01-20: actual=0, cached=3",
            "RSVP sold mismatch for event {$party->id} on 2027-01-20: actual=1, cached=0",
            "Sales analytics mismatch for event {$event->id}: actual=1 sales / 80, cached=1 sales / 30",
            "Sales analytics mismatch for event {$party->id}: actual=1 sales / 0, cached=0 sales / 0",
        ], $this->found());
    }

    // ---------------------------------------------------------------- what is not

    /** Every way the app itself makes, pays, refunds and deletes a sale leaves nothing to find. */
    public function test_what_the_app_leaves_behind_agrees(): void
    {
        $event = $this->event();
        $ticket = $this->createTicket($event, ['price' => 40, 'quantity' => 50]);
        $sale = fn (array $attrs = []) => $this->createSale($event, $this->role, $attrs + ['status' => 'unpaid', 'payment_method' => 'cash', 'payment_amount' => 40], $ticket);

        $this->pay($event, $ticket, ['discount_amount' => 3]);
        $sale();
        foreach (['cancel', 'refund', 'delete'] as $action) {
            $this->act($this->pay($event, $ticket, ['discount_amount' => 2]), $action);
        }
        $this->act($sale(), 'cancel');
        $this->act($sale(), 'delete');

        // Paid on another day than it was ordered, and given back on a third.
        $later = [$sale(), $sale()];
        $this->travelTo(Carbon::parse('2026-12-12 15:00:00'));
        $this->act($later[0], 'mark_paid');
        $this->act($later[1], 'mark_paid');
        $this->travelTo(Carbon::parse('2026-12-15 15:00:00'));
        $this->act($later[1], 'refund');

        // Waiting for somebody to decide: it holds its ticket and is not revenue. Deleted, it holds none.
        $mismatch = [$sale(), $sale()];
        foreach ($mismatch as $one) {
            app(SaleSettlementService::class)->settle($one, 'wrong', 1.0, 'stripe');
        }
        $this->act($mismatch[1], 'delete');

        $this->assertSame([], $this->found());
        $this->assertSame(['2027-01-20' => 4], json_decode($ticket->fresh()->sold, true));
    }

    public function test_a_pass_is_counted_for_the_whole_series(): void
    {
        $event = $this->event(['days_of_week' => '1111111']);
        $pass = $this->createTicket($event, ['price' => 40, 'quantity' => 50]);
        $pass->forceFill(['is_pass' => true])->save();
        $this->pay($event, $pass);
        $this->pay($event, $pass, ['event_date' => '2027-01-27']);
        $this->assertSame(['pass' => 2], json_decode($pass->fresh()->sold, true));

        $this->assertSame([], $this->found());

        DB::table('tickets')->where('id', $pass->id)->update(['sold' => '{"pass":1}']);
        $this->assertSame(["Ticket sold mismatch for ticket {$pass->id} on pass: actual=2, cached=1"], $this->found());
        // Compared every night too, whatever day it is: it has no date to have passed.
        $this->assertCount(1, app(SalesBooksWatch::class)->look([SalesBooks::TICKETS]));
    }

    /** One order of three people is one sale, and the money is everybody's share. */
    public function test_a_party_is_one_sale_with_all_of_its_money(): void
    {
        $event = $this->event(['individual_tickets' => true]);
        $ticket = $this->createTicket($event, ['price' => 40, 'quantity' => 50]);
        $rows = array_map(fn (int $discount) => $this->createSale($event, $this->role, ['status' => 'unpaid', 'payment_amount' => 40, 'discount_amount' => $discount], $ticket), [0, 5, 5]);
        Sale::whereIn('id', array_column($rows, 'id'))->update(['group_id' => $rows[0]->id]);
        app(SaleSettlementService::class)->settle($rows[0]->fresh(), 'party', null, 'stripe');
        $this->assertDatabaseHas('analytics_events_daily', ['event_id' => $event->id, 'sales_count' => 1, 'revenue' => 120, 'promo_sales_count' => 1, 'promo_discount_total' => 10]);

        $this->assertSame([], $this->found());
    }

    /** A plan is booked whole with its first payment; an order over two events is booked at each. */
    public function test_a_payment_plan_and_a_cart_agree(): void
    {
        $event = $this->event(['installments_enabled' => true, 'installment_count' => 4, 'starts_at' => '2027-09-20 18:00:00', 'payment_method' => 'stripe']);
        $ticket = $this->createTicket($event, ['price' => 100, 'quantity' => 50]);
        $sale = $this->createSale($event, $this->role, ['status' => 'unpaid', 'payment_method' => 'stripe', 'payment_amount' => 100, 'event_date' => '2027-09-20'], $ticket);
        $plans = app(InstallmentService::class);
        $plan = $plans->createPlan($sale, $event->fresh(), 100, 'USD');
        foreach ([1, 2] as $part) {
            $plans->settle($plan->fresh(), $plan->installments->firstWhere('sequence', $part), false, 25, 'pi_'.$part);
        }
        $this->assertDatabaseHas('analytics_events_daily', ['event_id' => $event->id, 'sales_count' => 1, 'revenue' => 100]);

        $legs = array_map(fn () => $this->createSale($one = $this->event(), $this->role, ['status' => 'unpaid', 'payment_method' => 'stripe', 'payment_amount' => 40],
            $this->createTicket($one, ['price' => 40, 'quantity' => 50])), [1, 2, 3]);
        Sale::whereIn('id', array_column($legs, 'id'))->update(['order_id' => $legs[0]->id]);
        $this->act($legs[2]->fresh(), 'cancel');
        $this->assertSame('paid', app(SaleSettlementService::class)->settle($legs[0]->fresh(), 'cart', null, 'stripe'));
        $this->assertSame(['paid', 'paid', 'cancelled'], array_map(fn (Sale $leg) => $leg->fresh()->status, $legs));
        $this->assertSame([], $this->found());

        $this->act($legs[1]->fresh(), 'refund');
        $this->assertSame([], $this->found());
    }

    /** Booked on the day an operator approved it, not the day it was made. */
    public function test_a_payment_that_did_not_match_and_is_approved_agrees(): void
    {
        $event = $this->event();
        $ticket = $this->createTicket($event, ['price' => 40, 'quantity' => 50]);
        $sale = $this->createSale($event, $this->role, ['status' => 'unpaid', 'payment_method' => 'stripe', 'payment_amount' => 40, 'discount_amount' => 5], $ticket);
        app(SaleSettlementService::class)->settle($sale, 'wrong', 1.0, 'stripe');
        $this->travelTo(now()->addDays(3));

        $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($this->createOwner(true))->post(route('admin.sale.approve', ['sale' => $sale->id]))->assertSessionHas('success');

        $this->assertSame('paid', $sale->fresh()->status);
        $this->assertSame([], $this->found());
        $this->assertSame([], app(SalesBooks::class)->differences(SalesBooks::REVENUE, '2026-12-12'), 'it stands on the day it was approved');
    }

    /** A registration and a free booking, made and given back at their own doors: each a sale of nothing, booked once. */
    public function test_registrations_and_bookings_agree(): void
    {
        $event = $this->event(['rsvp_enabled' => true, 'tickets_enabled' => false]);
        foreach (['one@gmail.com', 'two@gmail.com'] as $email) {
            $this->post(route('event.rsvp', ['subdomain' => $this->role->subdomain]), [
                'event_id' => UrlUtils::encodeId($event->id), 'event_date' => '2027-01-20', 'name' => 'A Guest', 'email' => $email,
            ]);
        }
        $this->assertSame(['2027-01-20' => 2], json_decode($event->fresh()->rsvp_sold, true));

        $type = $this->createAppointmentType($this->role, ['weekly_windows' => array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['start' => '09:00', 'end' => '17:00']])]);
        $on = ['subdomain' => $this->role->subdomain, 'typeSlug' => $type->slug];
        foreach (['three@gmail.com', 'four@gmail.com'] as $email) {
            $slot = $this->getJson(route('appointments.slots', $on).'?from=2026-12-14&days=1')->json('days')['2026-12-14'][0]['utc'];
            $this->postJson(route('appointments.book.store', $on), ['name' => 'A Guest', 'email' => $email, 'slot' => $slot, 'guest_timezone' => 'America/New_York']);
        }
        $this->assertSame(4, Sale::where('status', 'paid')->count());
        $this->assertSame([], $this->found());

        $this->travelTo(now()->addDay());
        foreach (['one@gmail.com' => 'cancel', 'two@gmail.com' => 'delete', 'three@gmail.com' => 'cancel', 'four@gmail.com' => 'delete'] as $email => $action) {
            $this->act(Sale::where('email', $email)->sole(), $action);
        }
        $this->assertSame(0, Sale::where('status', 'paid')->count());
        $this->assertSame([], $this->found());
    }

    /** An import, a box office sale and a sale restored from a backup hold their tickets and were never booked. */
    public function test_a_sale_that_was_never_booked_is_not_missing(): void
    {
        $event = $this->event();
        $ticket = $this->createTicket($event, ['price' => 40, 'quantity' => 50]);
        foreach (['import', 'box_office'] as $method) {
            $this->createSale($event, $this->role, ['payment_method' => $method, 'payment_amount' => 40], $ticket);
        }
        $restored = $this->createSale($event, $this->role, ['payment_method' => 'stripe', 'payment_amount' => 40], $ticket);
        Sale::whereKey($restored->id)->update(['created_at' => '2026-08-01 10:00:00', 'paid_at' => '2026-08-02 10:00:00', 'origin' => 'restore']);
        $this->assertSame([], $this->found());

        // One entered unpaid and paid for later is booked like any other.
        $later = $this->createSale($event, $this->role, ['status' => 'unpaid', 'payment_method' => 'import', 'payment_amount' => 40], $ticket);
        $this->travelTo(now()->addDay());
        $this->act($later, 'mark_paid');
        $this->assertSame([], $this->found());
        $this->assertSame(40.0, (float) DB::table('analytics_events_daily')->where('event_id', $event->id)->sum('revenue'));
    }

    /** Sales from before the install counted any, or from before app:clear-analytics. */
    public function test_a_sale_from_before_the_counting_began_is_not_missing(): void
    {
        $event = $this->event();
        $ticket = $this->createTicket($event, ['price' => 40, 'quantity' => 50]);
        $this->pay($event, $ticket, ['discount_amount' => 4]);
        Artisan::call('app:clear-analytics', ['--force' => true]);
        $this->assertSame(0, DB::table('analytics_events_daily')->count());
        $this->assertSame([], $this->found());

        $this->travelTo(now()->addDay());
        $this->pay($event, $ticket);
        $this->travelTo(now()->addDay());
        $this->pay($event, $ticket);
        $this->assertSame([], $this->found());

        // And from the second day on it is watched again.
        DB::table('analytics_events_daily')->where('date', '2026-12-12')->update(['revenue' => 0]);
        $this->assertSame(["Sales analytics mismatch for event {$event->id}: actual=1 sales / 40, cached=1 sales / 0"], $this->found());
    }

    /** A deleted event takes its sales, its tickets and its days with it. */
    public function test_a_deleted_event_leaves_nothing_to_compare(): void
    {
        $event = $this->event();
        $this->pay($event, $this->createTicket($event, ['price' => 40, 'quantity' => 50]));
        $event->delete();

        $this->assertSame([], $this->found());
    }

    /** The demo's figures are made up every hour; its stock is not. */
    public function test_the_demos_figures_are_left_alone(): void
    {
        $demo = $this->createOwner();
        $demo->forceFill(['email' => DemoService::DEMO_EMAIL])->save();
        $event = $this->event([], $this->createRole($demo));
        AnalyticsEventsDaily::insert(['event_id' => $event->id, 'date' => '2026-12-09', 'sales_count' => 4, 'revenue' => 90]);
        $ticket = $this->createTicket($event, ['sold' => '{"2027-01-20":7}']);

        $this->assertSame(["Ticket sold mismatch for ticket {$ticket->id} on 2027-01-20: actual=0, cached=7"], $this->found());
    }

    /** A copied event held a bare 0 where a list of dates belongs. */
    public function test_a_bare_zero_is_no_registrations(): void
    {
        DB::table('events')->where('id', $this->event()->id)->update(['rsvp_sold' => '0']);

        $this->assertSame([], $this->found());
    }

    /** What is written just after a sale is not there yet: read again a moment later, it is. */
    public function test_a_sale_in_progress_is_read_a_second_time(): void
    {
        $event = $this->event();
        $ticket = $this->createTicket($event, ['price' => 40, 'quantity' => 50]);
        $this->pay($event, $ticket);
        DB::table('tickets')->where('id', $ticket->id)->update(['sold' => null]);
        Sleep::whenFakingSleep(fn () => DB::table('tickets')->where('id', $ticket->id)->update(['sold' => '{"2027-01-20":1}']));

        $this->assertSame([], app(SalesBooks::class)->differences(SalesBooks::TICKETS));
        Sleep::assertSleptTimes(1);

        // Nothing differs: nothing is waited for.
        app(SalesBooks::class)->differences(SalesBooks::TICKETS);
        Sleep::assertSleptTimes(1);
    }

    /** A big install: the sales are added up by the database, a lot at a time, never loaded. */
    public function test_more_sales_ask_no_more_of_it(): void
    {
        $event = $this->event();
        $ticket = $this->createTicket($event, ['price' => 40, 'quantity' => 500]);
        $this->pay($event, $ticket);
        $read = 0;
        Sale::retrieved(function () use (&$read) {
            $read++;
        });
        $ask = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->assertSame([], $this->found());

            return tap(count(DB::getQueryLog()), fn () => DB::disableQueryLog());
        };
        $first = $ask();
        $this->assertSame(0, $read);

        for ($i = 0; $i < 12; $i++) {
            $this->pay($event, $ticket);
        }
        $read = 0;

        $this->assertSame($first, $ask());
        $this->assertSame(0, $read);
    }

    // ---------------------------------------------------------------- the nightly look

    public function test_the_look_shows_the_admin_what_differs_and_changes_nothing(): void
    {
        $event = $this->event();
        $ticket = $this->createTicket($event, ['price' => 40, 'quantity' => 50]);
        $this->pay($event, $ticket);
        DB::table('tickets')->where('id', $ticket->id)->update(['sold' => '{"2027-01-20":9}']);
        $this->assertNull($this->rowOnTheDashboard());

        // The way both cron rails call it; with --fix beside it, it still only looks.
        Artisan::call('app:check-data', ['check' => 'sales-books', '--keep' => true, '--fix' => true]);
        $this->assertStringContainsString("Ticket sold mismatch for ticket {$ticket->id}", Artisan::output());

        $this->assertSame('{"2027-01-20":9}', $ticket->fresh()->sold, 'the look never writes a count');
        $row = $this->rowOnTheDashboard();
        $this->assertSame([1, 'amber', route('admin.queue').'#sales-books'], [$row['count'], $row['color'], $row['url']]);

        $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($this->createOwner(true))->get(route('admin.queue'))->assertOk()
            ->assertSee('id="sales-books"', false)->assertSee("Ticket sold mismatch for ticket {$ticket->id} on 2027-01-20: actual=1, cached=9")
            ->assertSee('php artisan app:check-data sales-books --fix');

        // Corrected by hand, the row goes at once, and the next look has nothing to say.
        Artisan::call('app:check-data', ['check' => 'ticket-sold', '--fix' => true]);
        $this->assertSame('{"2027-01-20":1}', $ticket->fresh()->sold);
        $this->assertNull($this->rowOnTheDashboard());
        $this->assertSame([], app(SalesBooksWatch::class)->look(SalesBooks::CHECKS));
        $this->get(route('admin.queue'))->assertOk()->assertDontSee('id="sales-books"', false);
    }

    /** A night that has passed is nobody's to act on, and neither is revenue from before the first look. */
    public function test_the_look_leaves_out_what_nobody_can_act_on(): void
    {
        $event = $this->event();
        $ticket = $this->createTicket($event, ['sold' => '{"2026-12-01":3,"2026-12-09":2,"2026-12-10":1}']);
        $this->pay($event, $this->createTicket($event, ['price' => 40, 'quantity' => 50]));
        DB::table('analytics_events_daily')->where('event_id', $event->id)->update(['revenue' => 1]);
        DB::table('events')->where('id', $event->id)->update(['rsvp_sold' => '{"2026-11-01":4}']);

        $this->assertSame([
            "Ticket sold mismatch for ticket {$ticket->id} on 2026-12-09: actual=0, cached=2",
            "Ticket sold mismatch for ticket {$ticket->id} on 2026-12-10: actual=0, cached=1",
        ], array_column(app(SalesBooksWatch::class)->look(SalesBooks::CHECKS), 'message'));
        $this->assertSame('2026-12-10', Setting::get(SalesBooksWatch::SINCE));

        // From the next day on, revenue is watched.
        $this->travelTo(Carbon::parse('2026-12-14 03:00:00'));
        $this->pay($event, $event->tickets()->latest('id')->first());
        DB::table('analytics_events_daily')->where('date', '2026-12-14')->update(['revenue' => 1]);
        $this->assertSame(["Sales analytics mismatch for event {$event->id}: actual=1 sales / 40, cached=1 sales / 1"],
            array_column(app(SalesBooksWatch::class)->look(SalesBooks::CHECKS), 'message'));
        $this->assertSame('2026-12-10', Setting::get(SalesBooksWatch::SINCE));
    }

    public function test_the_card_lists_the_first_of_many(): void
    {
        $event = $this->event();
        foreach (range(1, 23) as $i) {
            $this->createTicket($event, ['sold' => '{"2027-01-20":1}']);
        }

        app(SalesBooksWatch::class)->look(SalesBooks::CHECKS);

        $found = SalesBooksWatch::found();
        $this->assertSame([[SalesBooks::TICKETS], 23, 20], [array_keys($found), $found[SalesBooks::TICKETS]['count'], count($found[SalesBooks::TICKETS]['lines'])]);
    }

    // ---------------------------------------------------------------- --fix

    /** It used to write a pass under a date, where nothing looks for it: every pass went on sale again. */
    public function test_a_fixed_pass_is_still_counted_as_a_pass(): void
    {
        $event = $this->event(['days_of_week' => '1111111']);
        $pass = $this->createTicket($event, ['price' => 40, 'quantity' => 50]);
        $pass->forceFill(['is_pass' => true])->save();
        $this->pay($event, $pass);
        DB::table('tickets')->where('id', $pass->id)->update(['sold' => '{"pass":5}']);

        Artisan::call('app:check-data', ['check' => 'ticket-sold', '--fix' => true]);

        $this->assertSame(['pass' => 1], json_decode($pass->fresh()->sold, true));
    }

    public function test_fixed_revenue_stands_on_the_day_it_was_paid_and_leaves_the_views_alone(): void
    {
        $event = $this->event();
        $ticket = $this->createTicket($event, ['price' => 40, 'quantity' => 50]);
        $sale = $this->createSale($event, $this->role, ['status' => 'unpaid', 'payment_method' => 'cash', 'payment_amount' => 40, 'discount_amount' => 6], $ticket);
        $this->travelTo(Carbon::parse('2026-12-12 15:00:00'));
        $this->act($sale, 'mark_paid');
        DB::table('analytics_events_daily')->where('event_id', $event->id)->delete();
        AnalyticsEventsDaily::insert([
            ['event_id' => $event->id, 'date' => '2026-12-10', 'desktop_views' => 8, 'sales_count' => 2, 'revenue' => 77],
            ['event_id' => $event->id, 'date' => '2026-05-01', 'desktop_views' => 1, 'sales_count' => 0, 'revenue' => 9],
        ]);

        $this->artisan('app:check-data', ['check' => 'sales-analytics', '--fix' => true])->expectsOutputToContain("Fixed sales-analytics for {$event->id}")->assertSuccessful();

        $this->assertSame([], $this->found());
        $this->assertSame([['2026-05-01', 1, 0, 9.0, 0], ['2026-12-10', 8, 0, 0.0, 0], ['2026-12-12', 0, 1, 40.0, 1]],
            DB::table('analytics_events_daily')->where('event_id', $event->id)->orderBy('date')->get()
                ->map(fn ($day) => [$day->date, (int) $day->desktop_views, (int) $day->sales_count, (float) $day->revenue, (int) $day->promo_sales_count])->all());
    }

    public function test_fixed_registrations_and_an_unknown_check(): void
    {
        $event = $this->event(['rsvp_enabled' => true, 'tickets_enabled' => false]);
        $this->createSale($event, $this->role, ['payment_method' => 'rsvp']);

        Artisan::call('app:check-data', ['check' => 'rsvp-sold', '--fix' => true]);
        $this->assertSame(['2027-01-20' => 1], json_decode($event->fresh()->rsvp_sold, true));

        // Another check's name runs that one, and none of these.
        DB::table('events')->where('id', $event->id)->update(['rsvp_sold' => null]);
        Artisan::call('app:check-data', ['check' => 'encryption']);
        $this->assertStringNotContainsString('mismatch', Artisan::output());
        Artisan::call('app:check-data', ['check' => 'sales-books']);
        $this->assertStringContainsString("RSVP sold mismatch for event {$event->id}", Artisan::output());
    }
}
