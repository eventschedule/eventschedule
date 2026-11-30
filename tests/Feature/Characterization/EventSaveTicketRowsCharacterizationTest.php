<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\Event;
use App\Models\EventPart;
use App\Models\PromoCode;
use App\Models\Role;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSection;
use App\Models\Ticket;
use App\Models\User;
use App\Repos\EventRepo;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The rows the Tickets tab saves through EventRepo::saveEvent() beyond
 * EventSaveTicketsCharacterizationTest (REFACTOR_PLAN.md S2.7): a ticket type's pass settings,
 * sales dates and volume discount, the add-ons and promo codes and their plan gate, a row that
 * names another event's id, and the agenda's parts.
 *
 * Driven by direct saveEvent() calls, so what is pinned is the save itself and not the form
 * request's validation in front of it.
 */
class EventSaveTicketRowsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function save(User $owner, Role $schedule, array $fields, ?Event $event = null): Event
    {
        $this->actingAs($owner);

        // Bound as the global request too: the recurrence section read request() (landmine L1).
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

    public function test_pass_settings_are_clamped_decoded_and_kept_to_the_schedules_own_events(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $group = $this->createGroup($schedule);
        $ownEvent = $this->createEvent($schedule, ['name' => 'Own night']);
        $other = $this->createRole($this->createOwner(), 'talent');
        $foreign = $this->createEvent($other, ['name' => 'Foreign night']);

        $event = $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [
                ['type' => 'Clamped', 'price' => '50', 'quantity' => '10', 'is_pass' => '1', 'pass_usage_type' => 'total',
                    'pass_max_uses' => '-3', 'pass_valid_days' => '-2', 'pass_allow_booking' => '1', 'pass_seats_per_occurrence' => '-1',
                    'pass_scope' => 'sub_schedule', 'pass_scope_group_id' => UrlUtils::encodeId($group->id)],
                ['type' => 'Chosen', 'price' => '50', 'quantity' => '10', 'is_pass' => '1', 'pass_usage_type' => 'unlimited',
                    'pass_scope' => 'specific_events', 'pass_event_ids' => json_encode([UrlUtils::encodeId($ownEvent->id), UrlUtils::encodeId($foreign->id)])],
            ],
        ]);

        $clamped = Ticket::where('event_id', $event->id)->where('type', 'Clamped')->firstOrFail();
        $this->assertSame(1, $clamped->pass_max_uses);
        $this->assertSame(1, $clamped->pass_valid_days);
        $this->assertTrue((bool) $clamped->pass_allow_booking);
        $this->assertSame(1, $clamped->pass_seats_per_occurrence);
        $this->assertSame('sub_schedule', $clamped->pass_scope);
        $this->assertSame($group->id, (int) $clamped->pass_scope_group_id);

        $chosen = Ticket::where('event_id', $event->id)->where('type', 'Chosen')->firstOrFail();
        $this->assertSame([$ownEvent->id], $chosen->pass_event_ids);
    }

    public function test_a_season_pass_on_a_series_stays_per_occurrence_and_scoped_to_its_event(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');

        $event = $this->save($owner, $schedule, [
            'schedule_type' => 'recurring',
            'recurring_frequency' => 'weekly',
            'days_of_week_2' => '1',
            'tickets_enabled' => '1',
            'tickets' => [
                ['type' => 'Season', 'price' => '80', 'quantity' => '10', 'is_pass' => '1',
                    'pass_usage_type' => 'per_occurrence', 'pass_scope' => 'specific_events'],
            ],
        ]);

        $this->assertDatabaseHas('tickets', [
            'event_id' => $event->id, 'type' => 'Season', 'pass_usage_type' => 'per_occurrence', 'pass_scope' => 'this_event',
        ]);
    }

    public function test_a_plan_without_passes_saves_a_new_pass_as_a_ticket_and_leaves_a_stored_pass_one(): void
    {
        $owner = $this->createOwner();
        $free = $this->createFreeRole($owner, 'talent');
        $event = $this->createEvent($free, ['tickets_enabled' => true, 'creator_role_id' => $free->id]);
        $storedPass = $this->createTicket($event, ['type' => 'Old pass', 'is_pass' => true, 'pass_usage_type' => 'total']);

        $this->save($owner, $free, [
            'tickets_enabled' => '1',
            'tickets' => [
                ['id' => $storedPass->id, 'type' => 'Old pass', 'price' => '10', 'quantity' => '5', 'is_pass' => '1', 'pass_usage_type' => 'total', 'pass_max_uses' => '5'],
                ['type' => 'New pass', 'price' => '10', 'quantity' => '5', 'is_pass' => '1', 'pass_usage_type' => 'total', 'pass_max_uses' => '5'],
            ],
        ], $event);

        $this->assertTrue((bool) $storedPass->fresh()->is_pass);
        $this->assertDatabaseHas('tickets', ['event_id' => $event->id, 'type' => 'New pass', 'is_pass' => 0]);
    }

    public function test_sales_dates_description_and_volume_discount_are_stored_and_an_unsent_discount_is_kept(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['tickets_enabled' => true]);
        $kept = $this->createTicket($event, ['type' => 'Kept', 'volume_discount' => ['min_quantity' => 4, 'type' => 'fixed', 'value' => 5.0]]);

        $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [
                ['id' => $kept->id, 'type' => 'Kept', 'price' => '10', 'quantity' => '5'],
                ['type' => 'Dated', 'price' => '10', 'quantity' => '5', 'description' => 'Front rows',
                    'sales_start_at' => '2026-07-01 09:00:00', 'sales_end_at' => '2026-08-01 18:00:00',
                    'volume_discount' => json_encode(['min_quantity' => '3', 'type' => 'percentage', 'value' => '10'])],
            ],
        ], $event);

        $this->assertEquals(['min_quantity' => 4, 'type' => 'fixed', 'value' => 5], $kept->fresh()->volume_discount);

        $dated = Ticket::where('event_id', $event->id)->where('type', 'Dated')->firstOrFail();
        $this->assertSame('Front rows', $dated->description);
        $this->assertStringStartsWith('2026-07-01 09:00', (string) $dated->sales_start_at);
        $this->assertStringStartsWith('2026-08-01 18:00', (string) $dated->sales_end_at);
        $this->assertEquals(['min_quantity' => 3, 'type' => 'percentage', 'value' => 10], $dated->volume_discount);
    }

    public function test_rows_naming_another_events_ids_change_nothing_there(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['tickets_enabled' => true]);
        $elsewhere = $this->createEvent($schedule, ['name' => 'Elsewhere', 'tickets_enabled' => true]);
        $theirTicket = $this->createTicket($elsewhere, ['type' => 'Theirs', 'price' => 30]);
        $theirAddon = $this->createTicket($elsewhere, ['type' => 'Their add-on', 'is_addon' => true, 'price' => 5]);
        $notAnAddon = $this->createTicket($event, ['type' => 'Plain', 'price' => 7]);
        $theirCode = PromoCode::create(['event_id' => $elsewhere->id, 'code' => 'THEIRS', 'type' => 'percentage', 'value' => 10, 'is_active' => true]);
        $theirPart = EventPart::create(['event_id' => $elsewhere->id, 'name' => 'Their part', 'sort_order' => 0]);

        $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [
                ['id' => $theirTicket->id, 'type' => 'Hijacked', 'price' => '1', 'quantity' => '1'],
                ['id' => $notAnAddon->id, 'type' => 'Plain', 'price' => '7', 'quantity' => '50'],
            ],
            'addons' => [
                ['id' => $theirAddon->id, 'type' => 'Hijacked add-on', 'price' => '1'],
                ['id' => $notAnAddon->id, 'type' => 'Hijacked plain', 'price' => '1'],
            ],
            'promo_codes' => [['id' => $theirCode->id, 'code' => 'mine', 'value' => '50']],
            'event_parts' => [['id' => $theirPart->id, 'name' => 'Hijacked part']],
        ], $event);

        $this->assertSame('Theirs', $theirTicket->fresh()->type);
        $this->assertSame('Their add-on', $theirAddon->fresh()->type);
        $this->assertSame('Plain', $notAnAddon->fresh()->type);
        $this->assertSame('THEIRS', $theirCode->fresh()->code);
        $this->assertSame('Their part', $theirPart->fresh()->name);
    }

    public function test_add_ons_keep_their_limits_skip_untyped_rows_and_take_and_drop_pictures(): void
    {
        Storage::fake();

        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['tickets_enabled' => true]);
        $pictured = $this->createTicket($event, ['type' => 'Pictured', 'is_addon' => true, 'image_url' => 'addon_old.png']);
        Storage::put('public/addon_old.png', 'old');

        $png = base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [['type' => 'General', 'price' => '10', 'quantity' => '5']],
            'addons' => [
                ['id' => $pictured->id, 'type' => 'Pictured', 'price' => '3', 'remove_image' => '1'],
                ['type' => 'Parking', 'price' => '5', 'quantity' => '20', 'max_per_order' => '2', 'url' => 'https://park.example/info'],
                ['type' => '', 'price' => '1'],
                ['type' => 'Poster', 'price' => '8'],
            ],
            'addon_image_data' => [3 => 'data:image/png;base64,'.$png],
        ], $event);

        $this->assertNull($pictured->fresh()->getAttributes()['image_url']);
        Storage::assertMissing('public/addon_old.png');

        $this->assertDatabaseHas('tickets', ['event_id' => $event->id, 'type' => 'Parking', 'is_addon' => 1, 'max_per_order' => 2, 'url' => 'https://park.example/info', 'quantity' => 20]);
        $this->assertSame(3, Ticket::where('event_id', $event->id)->where('is_addon', true)->where('is_deleted', false)->count());

        $poster = Ticket::where('event_id', $event->id)->where('type', 'Poster')->firstOrFail();
        $file = $poster->getAttributes()['image_url'];
        $this->assertMatchesRegularExpression('/^addon_[a-z0-9]{32}\.png$/', $file);
        Storage::assertExists('public/'.$file);
    }

    public function test_tickets_switched_off_retire_add_ons_on_a_plan_with_them_and_leave_them_on_one_without(): void
    {
        $owner = $this->createOwner();
        $pro = $this->createRole($owner, 'talent');
        $proEvent = $this->createEvent($pro, ['tickets_enabled' => true]);
        $proAddon = $this->createTicket($proEvent, ['type' => 'Pro add-on', 'is_addon' => true]);

        $this->save($owner, $pro, ['tickets_enabled' => '0'], $proEvent);
        $this->assertTrue((bool) $proAddon->fresh()->is_deleted);

        $free = $this->createFreeRole($owner, 'talent');
        $freeEvent = $this->createEvent($free, ['tickets_enabled' => true, 'creator_role_id' => $free->id]);
        $freeAddon = $this->createTicket($freeEvent, ['type' => 'Dormant add-on', 'is_addon' => true]);
        $freeCode = PromoCode::create(['event_id' => $freeEvent->id, 'code' => 'KEEP', 'type' => 'percentage', 'value' => 10, 'is_active' => true]);

        $this->save($owner, $free, ['tickets_enabled' => '0'], $freeEvent);
        $this->assertFalse((bool) $freeAddon->fresh()->is_deleted);

        // Tickets on, on a plan without extras: posted add-ons and codes are not saved, stored ones stay.
        $this->save($owner, $free, [
            'tickets_enabled' => '1',
            'tickets' => [['type' => 'General', 'price' => '10', 'quantity' => '5']],
            'addons' => [['type' => 'Posted add-on', 'price' => '2']],
            'promo_codes' => [['code' => 'posted', 'value' => '5']],
        ], $freeEvent);
        $this->assertDatabaseMissing('tickets', ['type' => 'Posted add-on']);
        $this->assertDatabaseMissing('promo_codes', ['code' => 'POSTED']);
        $this->assertFalse((bool) $freeAddon->fresh()->is_deleted);
        $this->assertNotNull($freeCode->fresh());
    }

    public function test_a_listing_curator_that_may_not_see_the_tickets_leaves_add_ons_and_codes_alone(): void
    {
        $creatorOwner = $this->createOwner();
        $creator = $this->createRole($creatorOwner, 'talent');
        $event = $this->createEvent($creator, ['tickets_enabled' => true, 'creator_role_id' => $creator->id]);
        $this->createTicket($event, ['type' => 'General']);
        $addon = $this->createTicket($event, ['type' => 'Creator add-on', 'is_addon' => true]);
        $code = PromoCode::create(['event_id' => $event->id, 'code' => 'CREATOR', 'type' => 'percentage', 'value' => 10, 'is_active' => true]);

        $curatorOwner = $this->createOwner();
        $curator = $this->createCurator($curatorOwner);
        $event->roles()->attach($curator->id, ['is_accepted' => true]);

        $this->assertFalse($curatorOwner->canViewEventData($event->fresh()));

        $this->save($curatorOwner, $curator, ['tickets_enabled' => '1', 'addons' => [], 'promo_codes' => []], $event->fresh());

        $this->assertFalse((bool) $addon->fresh()->is_deleted);
        $this->assertNotNull($code->fresh());
    }

    public function test_promo_codes_default_to_percentage_skip_codeless_rows_and_drop_a_cached_invoice_ninja_subscription(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, [
            'tickets_enabled' => true,
            'invoiceninja_subscription_id' => 'sub_1',
            'invoiceninja_subscription_url' => 'https://in.example/sub_1',
        ]);

        $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [['type' => 'General', 'price' => '10', 'quantity' => '5']],
            'promo_codes' => [
                ['code' => 'early', 'value' => '15', 'is_active' => '1'],
                ['code' => '', 'value' => '99'],
            ],
        ], $event);

        $this->assertSame(1, PromoCode::where('event_id', $event->id)->count());
        // Read off the model: the column's collation would match 'early' to 'EARLY' in a query.
        $code = PromoCode::where('event_id', $event->id)->firstOrFail();
        $this->assertSame('EARLY', $code->code);
        $this->assertSame('percentage', $code->type);
        $this->assertDatabaseHas('events', ['id' => $event->id, 'invoiceninja_subscription_id' => null, 'invoiceninja_subscription_url' => null]);
    }

    public function test_parts_are_created_with_their_times_and_reordered_on_an_update(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule);
        $first = EventPart::create(['event_id' => $event->id, 'name' => 'First', 'sort_order' => 0]);

        $this->save($owner, $schedule, [
            'event_parts' => [
                ['name' => 'Opening', 'start_time' => '19:00', 'end_time' => '19:30', 'description' => 'Doors'],
                ['id' => $first->id, 'name' => 'First'],
            ],
        ], $event);

        $this->assertSame(1, (int) $first->fresh()->sort_order);
        $opening = EventPart::where('event_id', $event->id)->where('name', 'Opening')->firstOrFail();
        $this->assertSame(0, (int) $opening->sort_order);
        $this->assertStringStartsWith('19:00', (string) $opening->start_time);
        $this->assertStringStartsWith('19:30', (string) $opening->end_time);
        $this->assertSame('Doors', $opening->description);
    }

    public function test_a_band_sent_blank_is_cleared_on_a_seated_event(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $plan = SeatingPlan::create(['role_id' => $venue->id, 'name' => 'House']);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground']);
        SeatingSection::create([
            'seating_plan_id' => $plan->id, 'seating_level_id' => $level->id,
            'name' => 'Standing', 'band' => 'Standing', 'kind' => 'standing', 'capacity' => 50,
        ]);
        $event = $this->createEvent($venue, ['tickets_enabled' => true, 'seating_plan_id' => $plan->id, 'creator_role_id' => $venue->id]);
        $ticket = $this->createTicket($event, ['type' => 'Standing', 'seating_band' => 'Standing', 'quantity' => 50]);

        $this->save($owner, $venue, [
            'tickets_enabled' => '1',
            'seating_plan_id' => $plan->id,
            'tickets' => [['id' => $ticket->id, 'type' => 'Standing', 'price' => '10', 'quantity' => '40', 'seating_band' => '']],
        ], $event);

        $this->assertNull($ticket->fresh()->seating_band);
        $this->assertSame(40, (int) $ticket->fresh()->quantity);
    }
}
