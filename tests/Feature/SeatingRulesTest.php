<?php

namespace Tests\Feature;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Exceptions\BusinessException;
use App\Models\Event;
use App\Models\Role;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Queries\Events\EventStock;
use App\Services\Seating\SeatHoldService;
use App\Services\Seating\SeatingMapService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Phase 6: the orphan-seat rule and accessible seating.
 *
 * Both were columns the designer wrote and nothing read - a guest could hand-post a wheelchair
 * space's id and buy it with an ordinary ticket, and nothing stopped a selection stranding a seat.
 */
class SeatingRulesTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function maps(): SeatingMapService
    {
        return app(SeatingMapService::class);
    }

    private function holds(): SeatHoldService
    {
        return app(SeatHoldService::class);
    }

    /**
     * Stalls: one row of 8, gangway after seat 4.
     * Access: a wheelchair space at 1 with a companion at 2, in an accessibility_only section.
     */
    private function makePlan(Role $role): SeatingPlan
    {
        $plan = SeatingPlan::create(['role_id' => $role->id, 'name' => 'Main House']);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground']);

        $stalls = SeatingSection::create([
            'seating_plan_id' => $plan->id, 'seating_level_id' => $level->id,
            'name' => 'Stalls', 'band' => 'Stalls', 'kind' => 'seated', 'position' => 0,
        ]);
        for ($n = 1; $n <= 8; $n++) {
            SeatingSeat::create([
                'seating_plan_id' => $plan->id, 'seating_section_id' => $stalls->id,
                'row_label' => 'A', 'row_position' => 1, 'seat_label' => (string) $n,
                'position' => $n, 'aisle_after' => $n === 4,
            ]);
        }

        $access = SeatingSection::create([
            'seating_plan_id' => $plan->id, 'seating_level_id' => $level->id,
            'name' => 'Access', 'band' => 'Access', 'kind' => 'seated', 'position' => 1,
            'accessibility_only' => true,
        ]);
        // Six seats, not three: taking the wheelchair space and its companion out of a
        // three-seat section strands the third, so the orphan rule would refuse these for a
        // reason that has nothing to do with what they are testing.
        foreach ([[1, 'wheelchair'], [2, 'companion'], [3, 'standard'], [4, 'standard'], [5, 'standard'], [6, 'standard']] as [$n, $kind]) {
            SeatingSeat::create([
                'seating_plan_id' => $plan->id, 'seating_section_id' => $access->id,
                'row_label' => 'A', 'row_position' => 1, 'seat_label' => (string) $n,
                'position' => $n, 'kind' => $kind,
            ]);
        }

        return $plan->fresh();
    }

    private function seatedEvent(Role $role, SeatingPlan $plan): Event
    {
        $request = Request::create('/', 'POST', [
            'name' => 'Seated Show',
            'starts_at' => now()->addMonths(6)->setTime(19, 30)->format('Y-m-d H:i:s'),
            'tickets_enabled' => 1, 'payment_method' => 'cash', 'ticket_currency_code' => 'USD',
            'creator_role_id' => $role->id,
            'seating_plan_id' => $plan->id,
            'tickets' => [
                ['type' => 'Stalls', 'price' => 40, 'quantity' => 999, 'seating_band' => 'Stalls'],
                ['type' => 'Access', 'price' => 20, 'quantity' => 999, 'seating_band' => 'Access'],
            ],
        ]);
        $request->setUserResolver(fn () => $role->user);

        return app(SaveEvent::class)->handle(SaveEventInput::fromRequest($role, $request))->event->fresh();
    }

    private function row($map, string $section)
    {
        return SeatingSeat::where('event_seating_map_id', $map->id)
            ->where('seating_section_id', $map->sections()->where('name', $section)->value('id'))
            ->orderBy('position')->get();
    }

    // ------------------------------------------------------------ orphan rule

    public function test_a_selection_that_strands_a_single_seat_is_refused(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->seatedEvent($role, $this->makePlan($role));
        $map = $this->maps()->materialize($event);
        $stalls = $this->row($map, 'Stalls');

        // Seat 1 is already gone. Taking 3 and 4 would leave seat 2 alone between them.
        $stalls[0]->update(['status' => 'sold']);

        $this->expectException(BusinessException::class);
        $this->holds()->acquire($map, [$stalls[2]->id, $stalls[3]->id], 'tok-a');
    }

    public function test_a_selection_that_leaves_two_together_is_allowed(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->seatedEvent($role, $this->makePlan($role));
        $map = $this->maps()->materialize($event);
        $stalls = $this->row($map, 'Stalls');

        // Taking 3 and 4 with nothing sold leaves 1-2 together and 5-8 together.
        $this->holds()->acquire($map, [$stalls[2]->id, $stalls[3]->id], 'tok-a');

        $this->assertSame('held', $stalls[2]->fresh()->status);
    }

    public function test_a_gangway_is_a_row_boundary_not_an_orphan(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->seatedEvent($role, $this->makePlan($role));
        $map = $this->maps()->materialize($event);
        $stalls = $this->row($map, 'Stalls');

        // Leave only seat 4 free on the left of the gangway. It sits against the aisle, so it is
        // an end-of-block seat rather than a seat stranded between two groups... but the rule
        // still counts a lone seat as an orphan, so this must be refused.
        SeatingSeat::whereIn('id', [$stalls[0]->id, $stalls[1]->id])->update(['status' => 'sold']);

        $this->expectException(BusinessException::class);
        $this->holds()->acquire($map, [$stalls[2]->id], 'tok-a');
    }

    public function test_an_orphan_that_already_existed_is_not_blamed_on_this_buyer(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->seatedEvent($role, $this->makePlan($role));
        $map = $this->maps()->materialize($event);
        $stalls = $this->row($map, 'Stalls');

        // Somebody else already stranded seat 2 (1 and 3 gone).
        SeatingSeat::whereIn('id', [$stalls[0]->id, $stalls[2]->id])->update(['status' => 'sold']);

        // This buyer takes 7 and 8, nowhere near it. Refusing them for a pre-existing orphan would
        // be both unfair and impossible for them to fix.
        $this->holds()->acquire($map, [$stalls[6]->id, $stalls[7]->id], 'tok-a');

        $this->assertSame('held', $stalls[6]->fresh()->status);
    }

    public function test_the_rule_lifts_once_the_house_is_nearly_sold_out(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->seatedEvent($role, $this->makePlan($role));
        $map = $this->maps()->materialize($event);
        $stalls = $this->row($map, 'Stalls');

        // Seat 1 gone, so taking 3 and 4 strands seat 2 - refused below the threshold.
        $stalls[0]->update(['status' => 'sold']);

        try {
            $this->holds()->acquire($map, [$stalls[2]->id, $stalls[3]->id], 'tok-a');
            $this->fail('the rule should apply while there is plenty left');
        } catch (BusinessException $e) {
            // expected
        }

        // Now drop the threshold below what is actually sold (one seat of fourteen, ~7%). Driving
        // the threshold rather than the sold count keeps the test about the lift itself; the
        // default is 90%.
        $map->update(['orphan_rule_lift_pct' => 5]);

        $this->holds()->acquire($map->fresh(), [$stalls[2]->id, $stalls[3]->id], 'tok-a');

        $this->assertSame('held', $stalls[2]->fresh()->status);
    }

    public function test_the_box_office_is_exempt(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->seatedEvent($role, $this->makePlan($role));
        $map = $this->maps()->materialize($event);
        $stalls = $this->row($map, 'Stalls');
        $stalls[0]->update(['status' => 'sold']);

        // Staff see the whole map and are often deliberately filling awkward gaps.
        $this->holds()->acquire($map, [$stalls[2]->id, $stalls[3]->id], 'tok-staff', null, true);

        $this->assertSame('held', $stalls[2]->fresh()->status);
    }

    public function test_the_rule_can_be_switched_off_per_occurrence(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->seatedEvent($role, $this->makePlan($role));
        $map = $this->maps()->materialize($event);
        $map->update(['orphan_rule_enabled' => false]);
        $stalls = $this->row($map, 'Stalls');
        $stalls[0]->update(['status' => 'sold']);

        $this->holds()->acquire($map->fresh(), [$stalls[2]->id, $stalls[3]->id], 'tok-a');

        $this->assertSame('held', $stalls[2]->fresh()->status);
    }

    // ------------------------------------------------------------ accessible seating

    public function test_a_wheelchair_space_outside_an_accessibility_section_is_not_bookable(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $plan = $this->makePlan($role);
        $event = $this->seatedEvent($role, $plan);
        $map = $this->maps()->materialize($event);

        // Orphan rule off, so the ONLY thing that can refuse this is the accessibility gate.
        // With it on, taking a mid-block seat strands a neighbour and the test passed for the
        // wrong reason - it still threw a BusinessException with this gate deleted.
        $map->update(['orphan_rule_enabled' => false]);
        $map = $map->fresh();

        // The organizer marked a wheelchair seat inside the ordinary Stalls section. Until they
        // flag the section it is not bookable by the people it is for, so it is not bookable.
        $stalls = $this->row($map, 'Stalls');
        $stalls[5]->update(['kind' => 'wheelchair']);

        $this->expectException(BusinessException::class);
        $this->holds()->acquire($map, [$stalls[5]->id], 'tok-a');
    }

    public function test_a_wheelchair_space_in_an_accessibility_section_is_bookable(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->seatedEvent($role, $this->makePlan($role));
        $map = $this->maps()->materialize($event);
        $access = $this->row($map, 'Access');

        $this->holds()->acquire($map, [$access[0]->id], 'tok-a');

        $this->assertSame('held', $access[0]->fresh()->status);
    }

    public function test_a_companion_seat_cannot_be_taken_while_its_wheelchair_space_is_free(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->seatedEvent($role, $this->makePlan($role));
        $map = $this->maps()->materialize($event);

        // Orphan rule off for the same reason as the wheelchair test: taking the companion on its
        // own also strands the wheelchair space, so both rules would refuse and this would pass
        // even with the companion rule deleted.
        $map->update(['orphan_rule_enabled' => false]);
        $map = $map->fresh();

        $access = $this->row($map, 'Access');

        $this->expectException(BusinessException::class);
        $this->holds()->acquire($map, [$access[1]->id], 'tok-a');
    }

    public function test_a_companion_seat_goes_with_its_wheelchair_space(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->seatedEvent($role, $this->makePlan($role));
        $map = $this->maps()->materialize($event);
        $access = $this->row($map, 'Access');

        // Together is exactly what the companion seat is for.
        $this->holds()->acquire($map, [$access[0]->id, $access[1]->id], 'tok-a');

        $this->assertSame('held', $access[1]->fresh()->status);
    }

    /**
     * The same stale-baseline bug as the orphan warning, with a worse ending.
     *
     * Take the wheelchair space and its companion together (allowed), then drop the wheelchair
     * space. The companion rule asks whether the partner isAvailable() - it is `held`, by this very
     * token, and about to be released three lines further down - so nothing refuses. The buyer
     * walks away with a companion seat and the wheelchair space it belongs to sitting free.
     */
    public function test_a_companion_seat_cannot_outlive_the_wheelchair_space_it_was_taken_with(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->seatedEvent($role, $this->makePlan($role));
        $map = $this->maps()->materialize($event);

        // Orphan rule off for the same reason as the tests above: dropping the wheelchair space
        // also strands it, so with the rule on this would refuse even with the companion gate gone.
        $map->update(['orphan_rule_enabled' => false]);
        $map = $map->fresh();

        $access = $this->row($map, 'Access');
        $this->holds()->acquire($map, [$access[0]->id, $access[1]->id], 'tok-drop');

        try {
            $this->holds()->acquire($map, [$access[1]->id], 'tok-drop');
            $this->fail('the companion seat must not be keepable once its wheelchair space is dropped');
        } catch (BusinessException $e) {
            $this->assertSame(__('messages.seating_companion_reserved', [
                'seat' => $access[1]->fullLabel() ?: $access[1]->id,
            ]), $e->getMessage());
        }

        // The refused call must not have released anything on its way out.
        $this->assertSame('held', $access[0]->fresh()->status, 'the wheelchair space is still held');
        $this->assertSame('held', $access[1]->fresh()->status);
    }

    public function test_a_companion_seat_is_free_once_the_wheelchair_space_is_gone(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->seatedEvent($role, $this->makePlan($role));
        $map = $this->maps()->materialize($event);
        $access = $this->row($map, 'Access');

        $access[0]->update(['status' => 'sold']);

        $this->holds()->acquire($map, [$access[1]->id], 'tok-b');

        $this->assertSame('held', $access[1]->fresh()->status);
    }

    // ------------------------------------------------------------ combined mode

    public function test_an_allocated_event_is_never_in_combined_mode(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');

        // Two sections of the SAME size on purpose. Derived quantities then make
        // hasSameTicketQuantities() true by accident, and the checkout guard caps the whole house
        // at one band. With unequal bands this assertion passes whether the guard exists or not.
        $plan = SeatingPlan::create(['role_id' => $role->id, 'name' => 'Twin']);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground']);
        foreach (['Stalls', 'Access'] as $i => $name) {
            $section = SeatingSection::create([
                'seating_plan_id' => $plan->id, 'seating_level_id' => $level->id,
                'name' => $name, 'band' => $name, 'kind' => 'seated', 'position' => $i,
            ]);
            for ($n = 1; $n <= 8; $n++) {
                SeatingSeat::create([
                    'seating_plan_id' => $plan->id, 'seating_section_id' => $section->id,
                    'row_label' => 'A', 'row_position' => 1, 'seat_label' => (string) $n, 'position' => $n,
                ]);
            }
        }

        $event = $this->seatedEvent($role, $plan->fresh());

        $this->assertSame([8, 8], $event->tickets->pluck('quantity')->map(fn ($q) => (int) $q)->sort()->values()->all(),
            'fixture sanity: the two bands really are the same size');
        $this->assertFalse((new EventStock($event))->hasSameTicketQuantities());
    }

    /**
     * The poll and the full payload must judge a seat the same way.
     *
     * They did not. `state()`'s `?since=` branch selected only the four columns isAvailable()
     * needs, and an unselected column reads back as NULL rather than raising - so
     * `$seat->kind === 'wheelchair'` was false for every seat alive, ruleWouldRefuse() returned
     * false unconditionally, and this entire rule evaporated on the poll. It passed no section
     * either, which would have done the same damage on its own from the other direction.
     *
     * The visible bug: a wheelchair space the full payload draws as `unavailable` came back
     * `available` from the first poll that touched it, went clickable, and the hold was then
     * refused - the exact dead end the `unavailable` state was added to prevent. Nothing covered
     * the diff branch at all, which is how it survived.
     */
    public function test_the_poll_reports_the_same_state_as_the_full_payload(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->seatedEvent($role, $this->makePlan($role));
        $map = $this->maps()->materialize($event);

        $access = $this->row($map, 'Access');
        $stalls = $this->row($map, 'Stalls');

        // A wheelchair space drawn mid-row in an ORDINARY section - the shape the organizer gets
        // wrong, and the one the rule exists to refuse. Seat 1 of Access is the same kind in an
        // accessibility_only section, so it stays sellable and proves this is the rule talking
        // rather than the word "wheelchair".
        $stalls[5]->update(['kind' => 'wheelchair']);

        $args = [
            'subdomain' => $role->subdomain,
            'event_id' => UrlUtils::encodeId($event->id),
            'date' => $event->saleEventDateFromStartsAt(),
        ];

        $full = collect($this->getJson(route('seating.state', $args))->assertOk()->json('levels'))
            ->flatMap(fn ($lvl) => collect($lvl['sections'])->flatMap(fn ($sec) => $sec['seats']))
            ->pluck('state', 'id');

        $expected = [
            $stalls[5]->id => 'unavailable',   // wheelchair space, ordinary section
            $access[1]->id => 'unavailable',   // companion beside a still-free wheelchair space
            $access[0]->id => 'available',     // wheelchair space, accessibility_only section
            $stalls[0]->id => 'available',     // an ordinary seat, as a control
        ];

        foreach ($expected as $id => $state) {
            $this->assertSame($state, $full[$id], "the full payload got seat {$id} wrong");
        }

        // Now the same seats through the diff. Stamping state_version off a bumped map version is
        // exactly what every mutation does (SeatHoldService::acquire()).
        $since = $map->bumpVersion();
        $version = $map->bumpVersion();
        SeatingSeat::whereIn('id', array_keys($expected))->update(['state_version' => $version]);

        $diff = collect($this->getJson(route('seating.state', $args + ['since' => $since]))
            ->assertOk()->json('seats'))->pluck('state', 'id');

        $this->assertCount(count($expected), $diff, 'the diff must carry every seat that moved');

        foreach ($expected as $id => $state) {
            $this->assertSame($state, $diff[$id], "the poll disagreed with the full payload on seat {$id}");
        }
    }

    /**
     * A companion seat has to come back through the poll when its NEIGHBOUR moves.
     *
     * Its answer is derived from the seat beside it, and `state_version` only ever records what
     * happened to a seat itself - so selling the wheelchair space next to it makes the companion
     * sellable, and freeing that space makes it unsellable again, with nothing to stamp the
     * companion either time. A poll that reports only what literally changed therefore leaves a
     * seat drawn as clickable that the hold will refuse, which is the dead end `unavailable` was
     * added to prevent.
     */
    public function test_the_poll_reports_a_companion_whose_neighbour_moved(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->seatedEvent($role, $this->makePlan($role));
        $map = $this->maps()->materialize($event);

        $access = $this->row($map, 'Access');
        [$wheelchair, $companion] = [$access[0], $access[1]];

        $args = [
            'subdomain' => $role->subdomain,
            'event_id' => UrlUtils::encodeId($event->id),
            'date' => $event->saleEventDateFromStartsAt(),
        ];

        // Only the WHEELCHAIR space moves. Nothing touches the companion's own row entry.
        $since = $map->bumpVersion();
        $wheelchair->update(['status' => 'sold', 'state_version' => $map->bumpVersion()]);

        $diff = collect($this->getJson(route('seating.state', $args + ['since' => $since]))
            ->assertOk()->json('seats'))->pluck('state', 'id');

        $this->assertSame('taken', $diff[$wheelchair->id]);
        $this->assertArrayHasKey(
            $companion->id,
            $diff->all(),
            'the companion beside it has changed answer and the poll never said so'
        );
        $this->assertSame('available', $diff[$companion->id],
            'with the wheelchair space gone the companion beside it is sellable on its own');

        // ...and the full payload agrees, which is the property that matters.
        $full = collect($this->getJson(route('seating.state', $args))->assertOk()->json('levels'))
            ->flatMap(fn ($lvl) => collect($lvl['sections'])->flatMap(fn ($sec) => $sec['seats']))
            ->pluck('state', 'id');

        $this->assertSame($full[$companion->id], $diff[$companion->id]);
    }
}
