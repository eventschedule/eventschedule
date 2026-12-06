<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\Event;
use App\Models\Role;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSection;
use App\Models\Ticket;
use App\Models\TranslationGlossaryEntry;
use App\Models\User;
use App\Services\Ai\GeminiClient;
use App\Services\Translation\TranslationGlossary;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * App\Actions\Events\Save\SyncTicketSetup::syncTickets(), the cases the event-save tests do not
 * reach, pinned before the method is shaped into named steps (docs/REFACTOR_PLAN.md, lane 14).
 *
 * Found by planting breaks in the method (109 plants, 63 caught by twenty event-save, API and
 * seating test files, 106 with this one): the answer fields a ticket type asks (their options
 * tidied, their English names asked of the translator only when missing and not already known
 * from the stored field of the same name, indices moved apart), the volume discount sent, cleared
 * and kept, every pass setting where it applies and where it does not, the seating band and the
 * quantity the plan gives it, sales dates on an update, a blank price. Driven by direct SaveEvent
 * calls, as EventSaveTicketRowsCharacterizationTest is.
 *
 * Not held, because no request can tell the planted code from the real one:
 * - the event check on the stored volume discount kept for a row that sends none: a row naming
 *   another event's ticket type is never written, the write below refusing it on the same test;
 * - array_filter() on a pass's event ids: whatever does not decode is dropped again by the
 *   query that keeps the ids to the schedule's own events, and every door saves through one;
 * - max(0, ...) on a pass's cancellation cutoff: SaveEvent::validatePassConfiguration() refuses a
 *   negative one before anything is written.
 */
class SyncTicketSetupStepsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** What the translator was asked: one prompt per call. */
    private array $prompts = [];

    /** What the translator answers next. */
    private array $answer = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->prompts = [];
        GeminiClient::fakeResponses(function ($prompt) {
            $this->prompts[] = $prompt;

            return [$this->answer];
        });
    }

    protected function tearDown(): void
    {
        GeminiClient::fakeResponses(null);

        parent::tearDown();
    }

    private function save(User $owner, Role $schedule, array $fields, ?Event $event = null): Event
    {
        $this->actingAs($owner);

        $request = new Request(array_merge([
            'name' => 'Ticketed',
            'starts_at' => '2026-08-15 20:00:00',
            'duration' => 2,
            'schedule_type' => 'one_time',
        ], $fields));
        $request->setUserResolver(fn () => $owner);
        $this->app->instance('request', $request);

        return app(SaveEvent::class)->handle(SaveEventInput::fromRequest($schedule, $request, $event, true, 'America/New_York'))->event;
    }

    /** The translator's question for these names, from German to English. */
    private function askFor(array $names): string
    {
        return 'Translate these form field names from de to English. CRITICAL: Return ONLY a raw JSON object. Do not use markdown blocks. '
            .'Your entire response must start exactly with { and end exactly with }. Each key is the original name and the value is the '
            ."translation in English:\n".json_encode($names);
    }

    /** The stored answer fields of a ticket type, as the database holds them. */
    private function storedFields(Event $event, string $type): ?string
    {
        return DB::table('tickets')->where('event_id', $event->id)->where('type', $type)->where('is_deleted', false)->value('custom_fields');
    }

    public function test_answer_fields_are_tidied_and_their_english_names_asked_for_once(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent', ['language_code' => 'de', 'translation_language_code' => 'en']);
        TranslationGlossary::save($schedule, [['term' => 'Größe', 'translation' => 'Size']]);

        $this->answer = ['Größe' => 'Size (asked)', 'Farbe' => 'Colour'];
        $event = $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [
                ['type' => 'Asked', 'price' => '10', 'quantity' => '5', 'custom_fields' => json_encode([
                    'size' => ['name' => 'Größe', 'type' => 'dropdown', 'options' => ' S , M ,L ', 'index' => 1],
                    'color' => ['name' => 'Farbe', 'type' => 'string', 'index' => 2],
                    'blank' => ['name' => '', 'type' => 'string', 'index' => 3],
                    'given' => ['name' => 'Ort', 'name_en' => 'Place', 'type' => 'string', 'index' => 4],
                ])],
                ['type' => 'Plain', 'price' => '5', 'quantity' => '5'],
            ],
        ]);

        $this->assertSame(json_encode([
            'size' => ['name' => 'Größe', 'type' => 'dropdown', 'options' => 'S,M,L', 'index' => 1, 'name_en' => 'Size (asked)'],
            'color' => ['name' => 'Farbe', 'type' => 'string', 'index' => 2, 'name_en' => 'Colour'],
            'blank' => ['name' => '', 'type' => 'string', 'index' => 3],
            'given' => ['name' => 'Ort', 'name_en' => 'Place', 'type' => 'string', 'index' => 4],
        ]), $this->storedFields($event, 'Asked'));
        $this->assertNull($this->storedFields($event, 'Plain'));
        // The glossary's term goes with the names that use it, from the schedule's language to its translation's.
        $this->assertSame(["Use these exact translations for the following terms:\n- \"Größe\" => \"Size\"\n\n".$this->askFor(['Größe', 'Farbe'])], $this->prompts);

        // Saved again: the field whose name did not change keeps its English name without asking;
        // the renamed one is asked for, alone.
        $ticket = Ticket::where('event_id', $event->id)->where('type', 'Asked')->firstOrFail();
        $this->prompts = [];
        $this->answer = ['Farben' => 'Colours'];
        $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [
                ['id' => $ticket->id, 'type' => 'Asked', 'price' => '10', 'quantity' => '5', 'custom_fields' => json_encode([
                    'size' => ['name' => 'Größe', 'type' => 'dropdown', 'options' => 'S,M,L', 'index' => 1],
                    'color' => ['name' => 'Farben', 'type' => 'string', 'index' => 2],
                ])],
            ],
        ], $event);

        $this->assertSame(json_encode([
            'size' => ['name' => 'Größe', 'type' => 'dropdown', 'options' => 'S,M,L', 'index' => 1, 'name_en' => 'Size (asked)'],
            'color' => ['name' => 'Farben', 'type' => 'string', 'index' => 2, 'name_en' => 'Colours'],
        ]), $this->storedFields($event, 'Asked'));
        $this->assertSame([$this->askFor(['Farben'])], $this->prompts);
    }

    /**
     * A failure to reach the translator while it is being asked (here, reading the glossary) is
     * logged and the save goes on, the fields keeping no English names.
     */
    public function test_a_failed_translation_does_not_stop_the_save(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent', ['language_code' => 'de', 'translation_language_code' => 'en']);
        TranslationGlossary::save($schedule, [['term' => 'Größe', 'translation' => 'Size']]);
        TranslationGlossaryEntry::retrieved(function () {
            throw new \RuntimeException('the glossary broke');
        });

        $event = $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [
                ['type' => 'Asked', 'price' => '10', 'quantity' => '5', 'custom_fields' => json_encode([
                    'size' => ['name' => 'Größe', 'type' => 'string', 'index' => 1],
                ])],
            ],
        ]);

        $this->assertSame(json_encode(['size' => ['name' => 'Größe', 'type' => 'string', 'index' => 1]]), $this->storedFields($event, 'Asked'));
        $this->assertSame([], $this->prompts);
    }

    /**
     * Two answer fields on one index: the later is moved to the first index still free, counting
     * from 1; a field with no index is left without one.
     */
    public function test_answer_fields_sharing_an_index_are_moved_apart(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent', ['language_code' => 'en', 'translation_language_code' => 'en']);

        $event = $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [
                ['type' => 'Asked', 'price' => '10', 'quantity' => '5', 'custom_fields' => json_encode([
                    'a' => ['name' => 'A', 'type' => 'string', 'index' => 2],
                    'b' => ['name' => 'B', 'type' => 'string', 'index' => 2],
                    'c' => ['name' => 'C', 'type' => 'string'],
                    'd' => ['name' => 'D', 'type' => 'string', 'index' => 3],
                    'e' => ['name' => 'E', 'type' => 'string', 'index' => 3],
                ])],
            ],
        ]);

        $this->assertSame([2, 1, null, 3, 4], array_map(
            fn ($field) => $field['index'] ?? null,
            array_values(json_decode($this->storedFields($event, 'Asked'), true))
        ));
    }

    /**
     * A discount sent is tidied (numbers as numbers, unknown keys dropped); one sent empty clears
     * the stored one; a row that does not say leaves it, even on a ticket type that was removed.
     */
    public function test_volume_discounts_sent_cleared_and_kept(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['tickets_enabled' => true, 'creator_role_id' => $schedule->id]);
        $rule = ['min_quantity' => 4, 'type' => 'fixed', 'value' => 2.5];
        $cleared = $this->createTicket($event, ['type' => 'Cleared', 'price' => 10, 'volume_discount' => $rule]);
        $removed = $this->createTicket($event, ['type' => 'Removed', 'price' => 10, 'volume_discount' => $rule, 'is_deleted' => true]);

        $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [
                ['type' => 'Sent', 'price' => '10', 'quantity' => '5', 'volume_discount' => json_encode(['min_quantity' => '3', 'type' => 'percentage', 'value' => '10', 'extra' => 'x'])],
                ['id' => $cleared->id, 'type' => 'Cleared', 'price' => '10', 'quantity' => '5', 'volume_discount' => null],
                ['id' => $removed->id, 'type' => 'Removed', 'price' => '10', 'quantity' => '5'],
            ],
        ], $event);

        $this->assertSame(['type' => 'percentage', 'value' => 10, 'min_quantity' => 3], Ticket::where('event_id', $event->id)->where('type', 'Sent')->firstOrFail()->volume_discount);
        $this->assertNull($cleared->fresh()->volume_discount);
        $this->assertEquals($rule, $removed->fresh()->volume_discount);
    }

    /**
     * On a plan without passes, a row that names another event's pass is not read as a pass: the
     * event keeps one sale per attendee, which a pass would have switched off.
     */
    public function test_a_row_naming_another_events_pass_is_not_a_pass_here(): void
    {
        $owner = $this->createOwner();
        $free = $this->createFreeRole($owner, 'talent');
        $event = $this->createEvent($free, ['tickets_enabled' => true, 'individual_tickets' => true, 'creator_role_id' => $free->id]);
        $elsewhere = $this->createEvent($this->createRole($this->createOwner(), 'talent'), ['tickets_enabled' => true]);
        $pass = $this->createTicket($elsewhere, ['type' => 'Their pass', 'is_pass' => true, 'pass_usage_type' => 'total']);

        $this->save($owner, $free, [
            'tickets_enabled' => '1',
            'individual_tickets' => '1',
            'tickets' => [
                ['type' => 'Seat', 'price' => '0', 'quantity' => '5'],
                ['id' => $pass->id, 'type' => 'Their pass', 'price' => '0', 'quantity' => '5', 'is_pass' => '1'],
            ],
        ], $event);

        $this->assertTrue((bool) $event->fresh()->individual_tickets);
        $this->assertTrue((bool) $pass->fresh()->is_pass);
    }

    /**
     * Every pass setting on a series, each kept only where it applies: a season pass with no usage
     * named stays per date and to its own event, whatever else was sent, and with no late-cancel
     * policy named it forfeits; a ticket that is no pass
     * keeps none of the pass's numbers (its late-cancel policy is kept as sent); a pass for named
     * events keeps only ids that decode. One pass anywhere in the list switches one sale per
     * attendee off, even when the last row is an ordinary ticket.
     */
    public function test_pass_settings_are_kept_only_where_they_apply(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $group = $this->createGroup($schedule);
        $own = $this->createEvent($schedule, ['name' => 'Own night']);
        $event = $this->createEvent($schedule, ['tickets_enabled' => true, 'individual_tickets' => true, 'creator_role_id' => $schedule->id]);

        $this->save($owner, $schedule, [
            'schedule_type' => 'recurring',
            'recurring_frequency' => 'weekly',
            'days_of_week_2' => '1',
            'tickets_enabled' => '1',
            'individual_tickets' => '1',
            'tickets' => [
                ['type' => 'Season', 'price' => '80', 'quantity' => '10', 'is_pass' => '1',
                    'pass_max_uses' => '5', 'pass_valid_days' => '30', 'pass_scope_group_id' => UrlUtils::encodeId($group->id),
                    'pass_event_ids' => json_encode([UrlUtils::encodeId($own->id)]), 'pass_allow_booking' => '0',
                    'pass_seats_per_occurrence' => '3', 'pass_cancel_cutoff_hours' => '',
                    'pass_admits_per_event' => '0', 'max_per_order' => '4'],
                ['type' => 'Total', 'price' => '50', 'quantity' => '10', 'is_pass' => '1', 'pass_usage_type' => 'total', 'pass_max_uses' => '3',
                    'pass_scope' => 'specific_events', 'pass_event_ids' => json_encode(['not-an-id']), 'pass_allow_booking' => '1',
                    'pass_seats_per_occurrence' => '2', 'pass_cancel_cutoff_hours' => '0', 'pass_admits_per_event' => '2'],
                ['type' => 'Plain', 'price' => '10', 'quantity' => '10', 'pass_usage_type' => 'total', 'pass_max_uses' => '5',
                    'pass_allow_booking' => '1', 'pass_seats_per_occurrence' => '4', 'pass_cancel_cutoff_hours' => '5',
                    'pass_late_cancel_policy' => 'block', 'pass_admits_per_event' => '3', 'max_per_order' => '6'],
            ],
        ], $event);

        $columns = ['is_pass', 'pass_usage_type', 'pass_max_uses', 'pass_valid_days', 'pass_scope', 'pass_scope_group_id', 'pass_event_ids',
            'pass_allow_booking', 'pass_seats_per_occurrence', 'pass_cancel_cutoff_hours', 'pass_late_cancel_policy', 'pass_admits_per_event', 'max_per_order'];
        $rows = DB::table('tickets')->where('event_id', $event->id)->where('is_deleted', false)->orderBy('type')->get(array_merge(['type'], $columns));

        $this->assertSame([
            ['type' => 'Plain', 'is_pass' => 0, 'pass_usage_type' => 'per_occurrence', 'pass_max_uses' => null, 'pass_valid_days' => null,
                'pass_scope' => 'this_event', 'pass_scope_group_id' => null, 'pass_event_ids' => null, 'pass_allow_booking' => 0,
                'pass_seats_per_occurrence' => null, 'pass_cancel_cutoff_hours' => null, 'pass_late_cancel_policy' => 'block',
                'pass_admits_per_event' => null, 'max_per_order' => 6],
            ['type' => 'Season', 'is_pass' => 1, 'pass_usage_type' => 'per_occurrence', 'pass_max_uses' => null, 'pass_valid_days' => 30,
                'pass_scope' => 'this_event', 'pass_scope_group_id' => null, 'pass_event_ids' => null, 'pass_allow_booking' => 0,
                'pass_seats_per_occurrence' => null, 'pass_cancel_cutoff_hours' => null, 'pass_late_cancel_policy' => 'forfeit',
                'pass_admits_per_event' => 1, 'max_per_order' => 1],
            ['type' => 'Total', 'is_pass' => 1, 'pass_usage_type' => 'total', 'pass_max_uses' => 3, 'pass_valid_days' => null,
                'pass_scope' => 'specific_events', 'pass_scope_group_id' => null, 'pass_event_ids' => '[]', 'pass_allow_booking' => 1,
                'pass_seats_per_occurrence' => 2, 'pass_cancel_cutoff_hours' => 0, 'pass_late_cancel_policy' => 'forfeit',
                'pass_admits_per_event' => 2, 'max_per_order' => 1],
        ], $rows->map(fn ($row) => (array) $row)->all());
        $this->assertFalse((bool) $event->fresh()->individual_tickets);
    }

    private function standingPlan(Role $venue, array $bands, bool $deleted = false): SeatingPlan
    {
        $plan = SeatingPlan::create(['role_id' => $venue->id, 'name' => 'House', 'is_deleted' => $deleted]);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground']);
        foreach ($bands as $band => $capacity) {
            SeatingSection::create([
                'seating_plan_id' => $plan->id, 'seating_level_id' => $level->id,
                'name' => $band, 'band' => $band, 'kind' => 'standing', 'capacity' => $capacity,
            ]);
        }

        return $plan;
    }

    /**
     * The band a ticket type sells on a seated event: trimmed, its quantity read from the plan
     * (the plan read once for the whole list), a band the plan does not have keeping the quantity
     * sent; a pass keeps the band it had, whatever is sent, as does a row that does not send one;
     * a plan that was deleted gives no quantities.
     */
    public function test_bands_and_their_quantities(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $plan = $this->standingPlan($venue, ['Standing' => 50, 'Floor' => 30]);
        $event = $this->createEvent($venue, ['tickets_enabled' => true, 'seating_plan_id' => $plan->id, 'creator_role_id' => $venue->id]);
        $storedPass = $this->createTicket($event, ['type' => 'D', 'quantity' => 6, 'seating_band' => 'Floor', 'is_pass' => true, 'pass_usage_type' => 'total', 'pass_max_uses' => 2]);
        $removed = $this->createTicket($event, ['type' => 'F', 'quantity' => 8, 'seating_band' => 'Floor', 'is_deleted' => true]);

        $planReads = 0;
        DB::listen(function ($query) use (&$planReads) {
            if (str_starts_with($query->sql, 'select * from `seating_plans`')) {
                $planReads++;
            }
        });

        $this->save($owner, $venue, [
            'tickets_enabled' => '1',
            'seating_plan_id' => $plan->id,
            'tickets' => [
                ['type' => 'A', 'price' => '10', 'quantity' => '5', 'seating_band' => ' Standing '],
                ['type' => 'B', 'price' => '10', 'quantity' => '7', 'seating_band' => 'Balcony'],
                ['type' => 'C', 'price' => '10', 'quantity' => '9', 'seating_band' => 'Floor', 'is_pass' => '1', 'pass_usage_type' => 'total', 'pass_max_uses' => '2'],
                ['id' => $storedPass->id, 'type' => 'D', 'price' => '10', 'quantity' => '6', 'seating_band' => '', 'is_pass' => '1', 'pass_usage_type' => 'total', 'pass_max_uses' => '2'],
                ['type' => 'E', 'price' => '10', 'quantity' => '3', 'seating_band' => 'Floor'],
                ['id' => $removed->id, 'type' => 'F', 'price' => '10', 'quantity' => '8'],
            ],
        ], $event);

        $this->assertSame([
            'A' => ['Standing', 50], 'B' => ['Balcony', 7], 'C' => [null, 9], 'D' => ['Floor', 6], 'E' => ['Floor', 30], 'F' => ['Floor', 8],
        ], DB::table('tickets')->where('event_id', $event->id)->orderBy('type')->get()
            ->mapWithKeys(fn ($row) => [$row->type => [$row->seating_band, (int) $row->quantity]])->all());
        $this->assertSame(1, $planReads);

        $gone = $this->standingPlan($venue, ['Standing' => 50], true);
        $second = $this->createEvent($venue, ['tickets_enabled' => true, 'seating_plan_id' => $gone->id, 'creator_role_id' => $venue->id]);
        $this->save($owner, $venue, [
            'tickets_enabled' => '1',
            'seating_plan_id' => $gone->id,
            'tickets' => [['type' => 'X', 'price' => '10', 'quantity' => '4', 'seating_band' => 'Standing']],
        ], $second);

        $this->assertSame(4, (int) DB::table('tickets')->where('event_id', $second->id)->value('quantity'));
    }

    /** A ticket type's sales dates are written on an update as on a create. */
    public function test_sales_dates_are_written_on_an_update(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['tickets_enabled' => true, 'creator_role_id' => $schedule->id]);
        $ticket = $this->createTicket($event, ['type' => 'Dated', 'price' => 10]);

        $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [['id' => $ticket->id, 'type' => 'Dated', 'price' => '10', 'quantity' => '5',
                'sales_start_at' => '2026-08-01 10:00:00', 'sales_end_at' => '2026-08-14 22:00:00']],
        ], $event);

        $row = DB::table('tickets')->where('id', $ticket->id)->first(['sales_start_at', 'sales_end_at']);
        $this->assertSame(['2026-08-01 10:00:00', '2026-08-14 22:00:00'], [$row->sales_start_at, $row->sales_end_at]);
    }

    /** A price sent blank by a door that does not turn it into null is saved as no price, not refused. */
    public function test_a_blank_price_is_no_price(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');

        $event = $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [['type' => 'Blank', 'price' => '', 'quantity' => '5']],
        ]);

        $this->assertNull(DB::table('tickets')->where('event_id', $event->id)->value('price'));
    }

    /** A schedule that is not translated asks nobody, and its answer fields keep no English names. */
    public function test_a_schedule_without_a_translation_asks_nobody(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent', ['language_code' => 'en', 'translation_language_code' => 'en']);

        $event = $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [
                ['type' => 'Asked', 'price' => '10', 'quantity' => '5', 'custom_fields' => json_encode([
                    'size' => ['name' => 'Size', 'type' => 'string', 'index' => 1],
                ])],
            ],
        ]);

        $this->assertSame(json_encode(['size' => ['name' => 'Size', 'type' => 'string', 'index' => 1]]), $this->storedFields($event, 'Asked'));
        $this->assertSame([], $this->prompts);
    }
}
