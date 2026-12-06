<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Actions\Events\SaveEventOutcome;
use App\Models\Event;
use App\Models\EventSeatingMap;
use App\Models\Role;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Models\TicketPreset;
use App\Models\User;
use App\Services\Seating\SeatingMapService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What SaveEvent::handle() itself decides between its steps (docs/REFACTOR_PLAN.md, lane 14g),
 * for the breaks planted in it that the event-save tests did not catch: the ticket setup a saver
 * who may not see it leaves alone, an empty external id, a person's translation corrections,
 * whose custom fields key the answers, the default category, what counts as a material change
 * (the iCal sequence), the seat map that follows a moved date, and the preset link a save drops.
 *
 * Driven by direct handle() calls, the handed request bound as the global one too.
 *
 * Planted breaks this file does not hold, because nothing a door does can tell them apart:
 * - The input's own venue, participants, recurrence and listing choices (`$input->venue ??
 *   VenueChoice::fromFields($fields)` and its three siblings): no door hands SaveEventInput any of
 *   the four (every `new SaveEventInput(` and `fromRequest(` stops its positional arguments at the
 *   timezone and names only externalId, flyer, keep and faqs), so fromFields() is the only path.
 * - A guest submission's stand-in read as `$currentRole->user()->first()`: the same row.
 * - The claim checkbox without `&& $actor`: ResolveVenue::claimVenueOwnership() refuses a null
 *   claimant itself.
 * - The named preset kept without `! $presetLocked` or without `$mayEditTickets`: whenever either
 *   holds and no preset was applied, dropTicketPanelInput() (in handle() or settleTicketPreset())
 *   has already removed ticket_preset_id, so `$fields->has('ticket_preset_id')` is false.
 * - settleTicketPreset() handed `true` for `$mayEditTickets`: when it is false the panel's fields,
 *   ticket_preset_apply and ticket_panel among them, were dropped just before, so the two reads
 *   of it there (`$presetsTab`, `$apply`) come out false either way. The test below that a saver
 *   who may not see the tickets cannot apply a preset pins the outcome all the same.
 * - The seat map moved without `$event->seating_plan_id` or for a one-off that stays one: the
 *   saving hook (EventObserver::rekeyMovedOneOff()) moves a one-off's map itself, first, so the
 *   second move finds nothing to move. A series made a one-off is where the two differ, and the
 *   tests of it say when it may move.
 */
class EventSaveHandleCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const STARTS = '2027-03-15 20:00:00';

    private function save(?User $actor, Role $schedule, array $fields, ?Event $event = null, bool $signIn = true, ?string $externalId = null): SaveEventOutcome
    {
        if ($actor && $signIn) {
            $this->actingAs($actor);
        } else {
            Auth::forgetUser();
        }

        $request = new Request(array_merge([
            'name' => $event?->name ?? 'Handle Night',
            'starts_at' => self::STARTS,
            'duration' => 2,
            'schedule_type' => 'one_time',
        ], $fields));
        $request->setUserResolver(fn () => $actor);
        $this->app->instance('request', $request);

        return app(SaveEvent::class)->handle(SaveEventInput::fromRequest($schedule, $request, $event?->fresh(), true, $schedule->timezone, externalId: $externalId));
    }

    private function raw(Event $event, string $column): mixed
    {
        return DB::table('events')->where('id', $event->id)->value($column);
    }

    private function preset(Role $schedule, array $attrs = []): TicketPreset
    {
        return TicketPreset::create($attrs + ['role_id' => $schedule->id, 'name' => 'Regular', 'kind' => 'tickets', 'is_default' => true, 'sort_order' => 0, 'settings' => [
            'currency_code' => 'EUR', 'payment_method' => 'cash',
            'tickets' => [['type' => 'Entry', 'price' => 5, 'quantity' => null]],
        ]]);
    }

    public function test_a_saver_who_cannot_see_the_tickets_changes_none_of_their_fields(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $event = $this->save($owner, $talent, ['ticket_currency_code' => 'USD', 'ticket_notes' => 'Stored notes'])->event;

        $stranger = $this->createOwner();
        $this->assertFalse($stranger->canViewEventData($event->fresh()), 'fixture: the saver may not see the tickets');

        $this->save($stranger, $talent, ['ticket_currency_code' => 'EUR', 'ticket_notes' => 'Posted notes'], $event);

        $this->assertSame('USD', $this->raw($event, 'ticket_currency_code'));
        $this->assertSame('Stored notes', $this->raw($event, 'ticket_notes'));
    }

    public function test_a_saver_who_cannot_see_the_tickets_cannot_apply_a_preset(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $preset = $this->preset($talent);
        $event = $this->save($owner, $talent, [])->event;
        DB::table('events')->where('id', $event->id)->update(['ticket_preset_id' => null]);

        $this->save($this->createOwner(), $talent, ['ticket_preset_id' => $preset->encodeId(), 'ticket_preset_apply' => '1'], $event);

        $this->assertNull($this->raw($event, 'ticket_preset_id'));
        $this->assertSame(0, DB::table('tickets')->where('event_id', $event->id)->count());
    }

    public function test_an_empty_external_id_stores_none(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');

        $blank = $this->save($owner, $talent, ['name' => 'Blank Id'], externalId: '')->event;
        $named = $this->save($owner, $talent, ['name' => 'Named Id'], externalId: 'abc-1')->event;

        $this->assertNull($this->raw($blank, 'external_id'));
        $this->assertSame('abc-1', $this->raw($named, 'external_id'));
    }

    public function test_only_a_signed_in_saver_corrects_a_translation(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $event = $this->save($owner, $talent, ['name' => 'Nacht der Lieder'])->event;

        $this->save($owner, $talent, ['translations' => ['name' => 'Night of Songs']], $event);
        $this->assertSame('Night of Songs', $this->raw($event, 'name_en'));

        $this->save($owner, $talent, ['translations' => ['name' => 'Evening of Songs']], $event, signIn: false);
        $this->assertSame('Night of Songs', $this->raw($event, 'name_en'), 'nobody signed in corrects nothing');
    }

    public function test_a_save_without_answers_keeps_whose_fields_key_the_stored_ones(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $venue = $this->createRole($this->createOwner(), 'venue');
        $event = $this->save($owner, $talent, [])->event;
        DB::table('events')->where('id', $event->id)->update([
            'custom_field_values' => json_encode(['field_1' => 'Room 4']),
            'custom_field_values_role_id' => $venue->id,
        ]);

        $this->save($owner, $talent, ['name' => 'Handle Night renamed'], $event);

        $this->assertSame($venue->id, (int) $this->raw($event, 'custom_field_values_role_id'));
    }

    public function test_the_default_category_is_for_a_new_event_only(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent', ['default_category_id' => 3]);
        $event = $this->createEvent($talent, ['creator_role_id' => $talent->id, 'name' => 'Uncategorised']);
        $this->assertNull($event->category_id, 'fixture');

        $this->save($owner, $talent, [], $event);
        $this->assertNull($this->raw($event, 'category_id'));

        $this->assertSame(3, (int) $this->raw($this->save($owner, $talent, ['name' => 'Brand New'])->event, 'category_id'));
    }

    public function test_moving_a_cancelled_event_is_no_change_to_announce(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $live = $this->save($owner, $talent, ['name' => 'Live Night'])->event;
        $cancelled = $this->save($owner, $talent, ['name' => 'Called Off Night'])->event;
        DB::table('events')->where('id', $cancelled->id)->update(['is_cancelled' => true]);

        $this->save($owner, $talent, ['starts_at' => '2027-03-22 20:00:00'], $live);
        $this->save($owner, $talent, ['starts_at' => '2027-03-22 20:00:00'], $cancelled);

        $this->assertSame(1, (int) $this->raw($live, 'ical_sequence'));
        $this->assertSame(0, (int) $this->raw($cancelled, 'ical_sequence'));
    }

    public function test_a_rename_at_the_same_venue_is_no_change_to_announce(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $venue = $this->createRole($owner, 'venue', ['name' => 'Same Hall']);
        $at = ['venue_id' => UrlUtils::encodeId($venue->id), 'venue_submitted' => '1'];
        $event = $this->save($owner, $talent, $at)->event;
        $this->assertSame($venue->id, $event->fresh()->venue?->id, 'fixture: the event is at the venue');

        $this->save($owner, $talent, $at + ['name' => 'Renamed At The Same Hall'], $event);

        $this->assertSame('Renamed At The Same Hall', $this->raw($event, 'name'));
        $this->assertSame(0, (int) $this->raw($event, 'ical_sequence'));
    }

    public function test_a_new_meeting_link_is_a_change_to_announce(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $event = $this->save($owner, $talent, ['event_url' => 'https://meet.example.com/first'])->event;

        $this->save($owner, $talent, ['event_url' => 'https://meet.example.com/second'], $event);

        $this->assertSame(1, (int) $this->raw($event, 'ical_sequence'));
    }

    /** One section, one row of two seats. */
    private function plan(Role $venue): SeatingPlan
    {
        $plan = SeatingPlan::create(['role_id' => $venue->id, 'name' => 'Tiny House']);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground']);
        $section = SeatingSection::create([
            'seating_plan_id' => $plan->id, 'seating_level_id' => $level->id,
            'name' => 'Stalls', 'band' => 'Stalls', 'kind' => 'seated',
        ]);
        foreach ([1, 2] as $n) {
            SeatingSeat::create([
                'seating_plan_id' => $plan->id, 'seating_section_id' => $section->id,
                'row_label' => 'A', 'row_position' => 1, 'seat_label' => (string) $n,
                'position' => $n, 'x' => $n * 26,
            ]);
        }

        return $plan->fresh();
    }

    /** The fields of a weekly seated series on the weekday of $startsAt. */
    private function seatedSeries(SeatingPlan $plan, string $startsAt): array
    {
        return [
            'starts_at' => $startsAt,
            'schedule_type' => 'recurring', 'recurring_frequency' => 'weekly',
            'days_of_week_'.Carbon::parse($startsAt)->dayOfWeek => '1',
            'tickets_enabled' => '1', 'payment_method' => 'cash', 'ticket_currency_code' => 'USD',
            'seating_plan_id' => $plan->id,
            'tickets' => [['type' => 'Stalls', 'price' => 40, 'quantity' => 999, 'seating_band' => 'Stalls']],
        ];
    }

    public function test_a_series_that_moves_leaves_its_seat_maps_on_their_dates(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $plan = $this->plan($venue);
        $event = $this->save($owner, $venue, $this->seatedSeries($plan, self::STARTS))->event->fresh();
        $this->assertNotEmpty($event->days_of_week, 'fixture: a series');
        $firstDate = $event->saleEventDateFromStartsAt();
        app(SeatingMapService::class)->materialize($event, $firstDate);

        $this->save($owner, $venue, $this->seatedSeries($plan, '2027-03-16 20:00:00'), $event);

        $this->assertNotSame($firstDate, $event->fresh()->saleEventDateFromStartsAt(), 'fixture: the series moved');
        $this->assertSame([$firstDate], EventSeatingMap::where('event_id', $event->id)->pluck('event_date')->all());
    }

    /** Makes the series a one-off on 20 April, in one save. */
    private function makeOneOff(User $owner, Role $venue, SeatingPlan $plan, Event $event, string $startsAt = '2027-04-20 20:00:00'): void
    {
        $this->save($owner, $venue, ['starts_at' => $startsAt, 'schedule_type' => 'one_time'] + array_diff_key($this->seatedSeries($plan, self::STARTS), ['starts_at' => 1, 'schedule_type' => 1]), $event);
    }

    /**
     * A series made a one-off AND moved in one save. Its sales keep the date they were bought for
     * (EventObserver::rekeyMovedOneOff()) while its first date's seat map moves with the event, so a
     * seat sold on it named one night and its ticket another. The save is refused, before anything
     * is written, while somebody holds a ticket or a seat on that first date (the owner's decision
     * of 2026-12-03), and moves as it always did when nobody does.
     */
    public function test_a_series_with_sales_on_its_first_date_is_not_made_a_one_off_on_another(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $plan = $this->plan($venue);
        $event = $this->save($owner, $venue, $this->seatedSeries($plan, self::STARTS))->event->fresh();
        $firstDate = $event->saleEventDateFromStartsAt();
        app(SeatingMapService::class)->materialize($event, $firstDate);
        $sale = $this->createSale($event, $venue, ['email' => 'buyer@gmail.com', 'event_date' => $firstDate]);
        $roles = Role::count();

        foreach (['unpaid', 'paid', 'amount_mismatch'] as $status) {
            $sale->forceFill(['status' => $status])->saveQuietly();
            try {
                $this->makeOneOff($owner, $venue, $plan, $event);
                $this->fail('a series with a sale that is '.$status.' was moved');
            } catch (ValidationException $e) {
                $this->assertSame(['starts_at' => [__('messages.series_first_date_sold', ['date' => 'March 15, 2027'])]], $e->errors());
            }
        }

        $this->assertNotEmpty($event->fresh()->days_of_week);
        $this->assertSame([$firstDate, [$firstDate]], [$event->fresh()->saleEventDateFromStartsAt(), EventSeatingMap::where('event_id', $event->id)->pluck('event_date')->all()]);
        $this->assertSame($roles, Role::count(), 'refused before anything was written');

        // On its own first date it may become a one-off, at another hour too: nothing moves away.
        $this->makeOneOff($owner, $venue, $plan, $event, '2027-03-15 21:00:00');
        $this->assertEmpty($event->fresh()->days_of_week);
        $this->assertSame($firstDate, $sale->fresh()->event_date);
    }

    public function test_a_series_nobody_holds_a_ticket_to_on_its_first_date_moves_with_its_seat_map(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $plan = $this->plan($venue);
        $event = $this->save($owner, $venue, $this->seatedSeries($plan, self::STARTS))->event->fresh();
        $firstDate = $event->saleEventDateFromStartsAt();
        $map = app(SeatingMapService::class)->materialize($event, $firstDate);
        // Given back, deleted, and bought for another night: none of them holds the first date.
        foreach (['cancelled', 'refunded', 'expired'] as $status) {
            $this->createSale($event, $venue, ['email' => $status.'@gmail.com', 'event_date' => $firstDate, 'status' => $status]);
        }
        $this->createSale($event, $venue, ['email' => 'deleted@gmail.com', 'event_date' => $firstDate, 'is_deleted' => true]);
        $this->createSale($event, $venue, ['email' => 'later@gmail.com', 'event_date' => '2027-03-22']);

        // A seat held, by a visitor at the checkout or by the box office, holds it.
        $seat = SeatingSeat::where('event_seating_map_id', $map->id)->orderBy('position')->first();
        foreach ([['status' => 'sold'], ['status' => 'held', 'hold_expires_at' => now()->addMinutes(5)], ['status' => 'held', 'hold_expires_at' => null]] as $taken) {
            $seat->forceFill($taken)->save();
            try {
                $this->makeOneOff($owner, $venue, $plan, $event);
                $this->fail('a series with a seat taken was moved: '.json_encode($taken));
            } catch (ValidationException $e) {
                $this->assertSame(['starts_at'], array_keys($e->errors()));
            }
        }

        // One whose hold has run out does not.
        $seat->forceFill(['status' => 'held', 'hold_expires_at' => now()->subMinute()])->save();
        $this->makeOneOff($owner, $venue, $plan, $event);

        $event = $event->fresh();
        $this->assertEmpty($event->days_of_week, 'a one-off now');
        $this->assertSame('2027-04-20', $event->saleEventDateFromStartsAt());
        $this->assertSame(['2027-04-20'], EventSeatingMap::where('event_id', $event->id)->pluck('event_date')->all(), 'the first date\'s map moved with the event');
    }

    /** A series that stays one, and a one-off that stays one, are not asked. */
    public function test_a_one_off_with_sales_still_moves_and_takes_them(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $event = $this->save($owner, $venue, [])->event->fresh();
        $sale = $this->createSale($event, $venue, ['email' => 'buyer@gmail.com', 'event_date' => $event->saleEventDateFromStartsAt()]);

        $this->save($owner, $venue, ['starts_at' => '2027-04-20 20:00:00'], $event);

        $this->assertSame('2027-04-20', $sale->fresh()->event_date);
    }

    public function test_a_preset_the_saved_tickets_do_not_match_is_unlinked_on_the_event_handed_back(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $preset = $this->preset($venue);
        $event = $this->save($owner, $venue, [])->event;
        DB::table('events')->where('id', $event->id)->update(['ticket_preset_id' => null]);

        $outcome = $this->save($owner, $venue, ['ticket_preset_id' => $preset->encodeId(), 'tickets_enabled' => '0'], $event);

        $this->assertNull($this->raw($event, 'ticket_preset_id'));
        $this->assertNull($outcome->event->ticket_preset_id);
        $this->assertFalse($outcome->event->isDirty('ticket_preset_id'));
    }
}
