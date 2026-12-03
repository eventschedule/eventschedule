<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Jobs\SendQueuedEmail;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Models\Ticket;
use App\Models\TicketWaitlist;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The attendee import (POST /sales/import, SaleImportController::importAttendeesStore()), pinned
 * before it becomes an Action with an input (docs/REFACTOR_PLAN.md, lane 14j): every column of the
 * sales and lines it writes, the rows it skips and why, the stock it checks per date, the waitlist
 * rows it clears, the mail it sends (paid rows only, when asked and when the schedule may mail), and
 * the flash it leaves.
 *
 * Planted but invisible: lower-casing a row's status, allowing another status, defaulting a missing
 * quantity, flooring a quantity below one and skipping a blank address, because
 * ImportAttendeesRequest refuses each of those rows before the controller runs (status
 * in:paid,unpaid, quantity required|min:1, email required); the words of a skipped row, which only
 * the count of skipped rows reaches; refusing an add-on as the fallback or a row's ticket type,
 * because Event::tickets() never holds an add-on; stripping tags from a phone number, which the
 * Sale model normalizes to its digits anyway; mailing an unpaid row or skipping the schedule's mail
 * gate, because EmailService asks both again; and the empty subdomain, because an event somebody may
 * import to always has a schedule.
 */
class AttendeeImportCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    private Event $event;

    private Ticket $adult;

    private Ticket $vip;

    private Ticket $parking;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => false, 'mail.default' => 'smtp']);
        Queue::fake();
        $this->travelTo('2026-06-15 12:00:00');

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['timezone' => 'America/New_York']);
        $this->event = $this->createEvent($this->role, ['name' => 'Gala', 'starts_at' => '2026-07-01 23:00:00', 'tickets_enabled' => true,
            'creator_role_id' => $this->role->id, 'custom_fields' => [['name' => 'Diet'], ['name' => 'Company', 'index' => 3]]]);
        $this->adult = $this->createTicket($this->event, ['type' => 'Adult', 'price' => 12.5, 'quantity' => 10, 'custom_fields' => [['name' => 'Size']]]);
        $this->vip = $this->createTicket($this->event, ['type' => 'VIP', 'price' => 50, 'quantity' => 0]);
        $this->parking = $this->createTicket($this->event, ['type' => 'Parking', 'price' => 5, 'is_addon' => true]);
    }

    private function import(array $entries, array $body = [])
    {
        return $this->actingAs($this->owner)->from('/sales/import')->post(route('sales.import_store'), $body + [
            'event_id' => UrlUtils::encodeId($this->event->id),
            'event_date' => '2026-07-01',
            'ticket_id' => UrlUtils::encodeId($this->adult->id),
            'default_status' => 'paid',
            'send_emails' => '1',
            'entries' => $entries,
        ]);
    }

    private function recipients(): array
    {
        return Queue::pushed(SendQueuedEmail::class)
            ->map(fn ($job) => (new \ReflectionProperty($job, 'recipient'))->getValue($job))
            ->unique()->sort()->values()->all();
    }

    public function test_every_column_it_writes_and_every_row_it_skips(): void
    {
        foreach ([['wait@gmail.com', '2026-07-01', 'notified'], ['wait@gmail.com', '2026-07-08', 'waiting'], ['bo@gmail.com', '2026-07-01', 'waiting'],
            ['cy@gmail.com', '2026-07-01', 'expired'], ['ann@gmail.com', '2026-07-01', 'waiting']] as [$email, $date, $status]) {
            TicketWaitlist::create(['event_id' => $this->event->id, 'event_date' => $date, 'name' => 'W', 'email' => $email, 'subdomain' => $this->role->subdomain, 'status' => $status]);
        }

        $this->import([
            ['name' => ' Ann ', 'email' => 'ANN@Gmail.com', 'phone' => '<b>555</b> 0100', 'quantity' => 2,
                'custom_values' => [1 => '<i>Vegan</i>', 2 => 'not a field', 3 => '<i></i>'], 'ticket_custom_values' => [1 => '<b>L</b>']],
            ['name' => 'Ann Again', 'email' => 'ann@gmail.com', 'quantity' => 1],
            ['email' => 'bo@gmail.com', 'ticket_id' => UrlUtils::encodeId($this->vip->id), 'quantity' => 3, 'amount' => '0', 'status' => 'unpaid'],
            ['name' => 'Cy', 'email' => 'cy@gmail.com', 'ticket_id' => UrlUtils::encodeId($this->parking->id), 'quantity' => 1, 'amount' => '7.25'],
            ['name' => 'Dee', 'email' => 'dee@gmail.com', 'quantity' => 8],
            ['name' => 'Wait', 'email' => 'wait@gmail.com', 'quantity' => 1, 'status' => 'paid'],
        ])->assertRedirect(route('sales'))->assertSessionHas('status',
            __('messages.imported_n_attendees', ['count' => 4]).' '.__('messages.skipped_n_rows', ['count' => 2]));

        $sales = Sale::orderBy('id')->get();
        $this->assertSame([
            ['Ann', 'ann@gmail.com', '+5550100', 'paid', 25.0, 'Vegan', null, null],
            ['bo', 'bo@gmail.com', null, 'unpaid', 0.0, null, null, null],
            ['Cy', 'cy@gmail.com', null, 'paid', 7.25, null, null, null],
            ['Wait', 'wait@gmail.com', null, 'paid', 12.5, null, null, null],
        ], $sales->map(fn ($s) => [$s->name, $s->email, $s->phone, $s->status, (float) $s->payment_amount, $s->custom_value1, $s->custom_value2, $s->custom_value3])->all());
        foreach ($sales as $sale) {
            $this->assertSame([$this->event->id, '2026-07-01', $this->role->subdomain, 'import', 'import', false],
                [$sale->event_id, $sale->event_date, $sale->subdomain, $sale->payment_method, $sale->origin, (bool) $sale->is_deleted]);
            $this->assertMatchesRegularExpression('/^[a-z0-9]{32}$/', $sale->secret);
        }

        $this->assertSame([
            [$this->adult->id, 2, '{"1":null,"2":null}', 'L'],
            [$this->vip->id, 3, '{"1":null,"2":null,"3":null}', null],
            [$this->adult->id, 1, '{"1":null}', null],
            [$this->adult->id, 1, '{"1":null}', null],
        ], SaleTicket::orderBy('id')->get()->map(fn ($l) => [$l->ticket_id, (int) $l->quantity, $l->seats, $l->custom_value1])->all());
        $this->assertSame(4, $this->adult->fresh()->soldCountFor('2026-07-01'));
        $this->assertSame(3, $this->vip->fresh()->soldCountFor('2026-07-01'));

        $this->assertSame(['purchased', 'waiting', 'waiting', 'expired', 'purchased'],
            TicketWaitlist::orderBy('id')->pluck('status')->all(), 'a paid import clears that address on that date only');

        $this->assertSame(['ann@gmail.com', 'cy@gmail.com', 'wait@gmail.com'], array_values(array_intersect($this->recipients(), ['ann@gmail.com', 'bo@gmail.com', 'cy@gmail.com', 'wait@gmail.com'])));
    }

    public function test_the_skipped_rows_are_named_in_the_flash_count_only(): void
    {
        $this->import([
            ['name' => 'One', 'email' => 'one@gmail.com', 'quantity' => 1],
        ])->assertSessionHas('status', __('messages.imported_n_attendees', ['count' => 1]));
    }

    public function test_no_mail_unless_asked_and_unless_the_schedule_may_mail(): void
    {
        $this->import([['name' => 'One', 'email' => 'one@gmail.com', 'quantity' => 1]], ['send_emails' => '0'])->assertRedirect(route('sales'));
        $this->assertSame([], $this->recipients());

        config(['mail.default' => 'log']);
        $this->import([['name' => 'Two', 'email' => 'two@gmail.com', 'quantity' => 1]])->assertRedirect(route('sales'));
        $this->assertSame([], $this->recipients());
        $this->assertSame(2, Sale::count());
    }

    public function test_an_unlimited_ticket_has_no_stock_check_and_a_limited_one_counts_its_date(): void
    {
        $this->adult->forceFill(['sold' => json_encode(['2026-07-08' => 10])])->saveQuietly();

        $this->import([
            ['name' => 'A', 'email' => 'a@gmail.com', 'quantity' => 10],
            ['name' => 'B', 'email' => 'b@gmail.com', 'quantity' => 1],
            ['name' => 'C', 'email' => 'c@gmail.com', 'ticket_id' => UrlUtils::encodeId($this->vip->id), 'quantity' => 100],
        ])->assertSessionHas('status', __('messages.imported_n_attendees', ['count' => 2]).' '.__('messages.skipped_n_rows', ['count' => 1]));

        $this->assertSame(['a@gmail.com', 'c@gmail.com'], Sale::orderBy('id')->pluck('email')->all());
    }

    public function test_refusals_before_any_row(): void
    {
        $this->import([['email' => 'a@gmail.com', 'quantity' => 1]], ['ticket_id' => UrlUtils::encodeId($this->parking->id)])
            ->assertRedirect('/sales/import')->assertSessionHas('error', __('messages.ticket_not_found'));
        $this->import([['email' => 'a@gmail.com', 'quantity' => 1]], ['ticket_id' => UrlUtils::encodeId(999999)])
            ->assertRedirect('/sales/import')->assertSessionHas('error', __('messages.ticket_not_found'));
        $this->import([['email' => 'a@gmail.com', 'quantity' => 1]], ['event_date' => '2026-07-02'])
            ->assertRedirect('/sales/import')->assertSessionHas('error', __('messages.invalid_event_date'));
        $this->actingAs($this->createOwner())->post(route('sales.import_store'), [
            'event_id' => UrlUtils::encodeId($this->event->id), 'event_date' => '2026-07-01', 'ticket_id' => UrlUtils::encodeId($this->adult->id),
            'default_status' => 'paid', 'entries' => [['email' => 'a@gmail.com', 'quantity' => 1]],
        ])->assertForbidden();

        $this->assertSame(0, Sale::count());
    }

    public function test_a_schedule_that_is_not_pro_is_refused(): void
    {
        $free = $this->createFreeRole($this->owner);
        $event = $this->createEvent($free, ['tickets_enabled' => true, 'creator_role_id' => $free->id]);
        $ticket = $this->createTicket($event, ['price' => 0]);

        $this->actingAs($this->owner)->post(route('sales.import_store'), [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $event->saleEventDateFromStartsAt(), 'ticket_id' => UrlUtils::encodeId($ticket->id),
            'default_status' => 'paid', 'entries' => [['email' => 'a@gmail.com', 'quantity' => 1]],
        ])->assertForbidden();
        $this->assertSame(0, Sale::count());
    }

    public function test_seats_that_run_out_part_way_roll_the_whole_import_back(): void
    {
        $plan = SeatingPlan::create(['role_id' => $this->role->id, 'name' => 'Small Room']);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground']);
        $section = SeatingSection::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $level->id, 'name' => 'Stalls', 'band' => 'Stalls', 'kind' => 'seated', 'position' => 0]);
        foreach ([1, 2, 3] as $n) {
            SeatingSeat::create(['seating_plan_id' => $plan->id, 'seating_section_id' => $section->id, 'row_label' => 'A', 'row_position' => 1,
                'seat_label' => (string) $n, 'position' => $n, 'x' => $n * 26]);
        }
        $request = Request::create('/', 'POST', [
            'name' => 'Seated Show', 'starts_at' => '2026-09-01 23:30:00', 'tickets_enabled' => 1, 'payment_method' => 'cash',
            'ticket_currency_code' => 'USD', 'creator_role_id' => $this->role->id, 'seating_plan_id' => $plan->id,
            'tickets' => [['type' => 'Stalls', 'price' => 40, 'quantity' => 999, 'seating_band' => 'Stalls']],
        ]);
        $request->setUserResolver(fn () => $this->owner);
        $event = app(SaveEvent::class)->handle(SaveEventInput::fromRequest($this->role, $request))->event->fresh();
        $event->roles()->updateExistingPivot($this->role->id, ['is_accepted' => true]);
        // No count of its own, so the seats are what runs out, not the stock.
        $event->tickets->first()->forceFill(['quantity' => 0])->saveQuietly();

        $response = $this->actingAs($this->owner)->from('/sales/import')->post(route('sales.import_store'), [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $event->saleEventDateFromStartsAt(),
            'ticket_id' => UrlUtils::encodeId($event->tickets->first()->id), 'default_status' => 'paid',
            'entries' => [['email' => 'a@gmail.com', 'quantity' => 2], ['email' => 'b@gmail.com', 'quantity' => 2]],
        ]);

        $response->assertRedirect('/sales/import')->assertSessionHasInput('default_status', 'paid');
        $error = session('error');
        $this->assertIsString($error);
        $this->assertNotSame(__('messages.error'), $error, 'the reason itself, not a generic failure');
        $this->assertSame(0, Sale::count(), 'rolled back, the first row too');
    }

    public function test_the_subdomain_is_the_creator_schedules_then_the_first_schedules(): void
    {
        $second = $this->createRole($this->owner, 'talent');
        $this->event->roles()->attach($second->id, ['is_accepted' => true]);
        $this->event->forceFill(['creator_role_id' => $second->id])->saveQuietly();

        $this->import([['name' => 'One', 'email' => 'one@gmail.com', 'quantity' => 1]])->assertRedirect(route('sales'));
        $this->event->forceFill(['creator_role_id' => null])->saveQuietly();
        $this->import([['name' => 'Two', 'email' => 'two@gmail.com', 'quantity' => 1]])->assertRedirect(route('sales'));

        $this->assertSame([$second->subdomain, $this->role->subdomain], Sale::orderBy('id')->pluck('subdomain')->all());
    }
}
