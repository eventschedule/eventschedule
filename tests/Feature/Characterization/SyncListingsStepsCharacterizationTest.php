<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\Event;
use App\Models\Role;
use App\Models\RoleSource;
use App\Models\TicketPreset;
use App\Models\User;
use App\Services\Ticketing\TicketPresets;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The schedules an event is on after a save, as Save\SyncListings::handle() decides them (docs/
 * REFACTOR_PLAN.md, lane 14g), for the breaks planted in it that the event-save tests did not
 * catch: what "Also list on" takes off, the reused participant it keeps, the creator's own row,
 * the accept loop's exception for the creator, the sub-schedules each schedule is filed under, and
 * the curator removal only a tick undoes. A schedule that turned the event down keeping its no is
 * DeclinedScheduleKeepsItsAnswerTest's.
 *
 * Driven by direct SaveEvent calls, the handed request bound as the global one too.
 *
 * Planted breaks this file does not hold, because nothing reachable can tell them apart:
 * - A `new_` member key decoded into the stale-precheck list, a reused member left out of it, and
 *   every earlier performer taken out of the ticked list: each only changes whether a schedule that
 *   is already in $roleIds (named by the participants section) is ALSO in the ticked list, which
 *   adds it to $roles a second time. sync() keys by id, the accept loop is idempotent, and the one
 *   other reader of $roles, SaveEvent::inviteUnclaimedSchedules(), skips a claimed schedule, while
 *   an unclaimed one is never offered as a box to tick.
 * - The preservation loop without its "already named" skip: the same second copy, for an attached
 *   schedule the saver cannot see; and the event form, the one door that sends the invitation
 *   switches, posts venue_submitted and members_submitted on every save, whose skips come next.
 * - The detach without the matching $roles filter, the closing array_unique(), and a returned
 *   list without its curators: sync() runs on $roleIds alone, updateExistingPivot() on a row
 *   sync() removed is a no-op, and inviteUnclaimedSchedules() invites venues and performers only,
 *   each one claimed when the saver can see it (ListingTargets::availableEventSchedules() asks for
 *   a verified, owned schedule, which is Role::isClaimed()).
 */
class SyncListingsStepsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function save(User $actor, Role $schedule, array $fields, ?Event $event = null): Event
    {
        $this->actingAs($actor);

        $request = new Request(array_merge([
            'name' => $event?->name ?? 'Listing Night',
            'starts_at' => '2027-03-15 20:00:00',
            'duration' => 2,
            'schedule_type' => 'one_time',
        ], $fields));
        $request->setUserResolver(fn () => $actor);
        $this->app->instance('request', $request);

        return app(SaveEvent::class)->handle(SaveEventInput::fromRequest($schedule, $request, $event?->fresh(), true, $schedule->timezone))->event;
    }

    private function pivot(Event $event, Role $role): ?object
    {
        return DB::table('event_role')->where('event_id', $event->id)->where('role_id', $role->id)->first();
    }

    /**
     * An existing event saved naming the venue it is at, with neither the venue field's marker
     * (venue_submitted) nor the venue in curators[], is taken off that venue when the saver can
     * see it: "Also list on" is authoritative for what it can see and does not name it.
     *
     * No door saves an event that way, which is why this is a net and not a bug: the event form
     * posts venue_submitted on every save (outside every condition in event/edit.blade.php), the
     * API's update puts the venue it names or keeps in curators[] as well (Save\KeepUnsent::
     * keepAttachments()), and every other door that reaches SaveEvent (the feeds, the Eventbrite,
     * AI, WhatsApp and curator imports, guest submissions) only ever makes a new event.
     */
    public function test_a_venue_named_without_its_marker_or_a_tick_is_taken_off(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $venue = $this->createRole($owner, 'venue', ['name' => 'Visible Hall']);
        $venueId = UrlUtils::encodeId($venue->id);
        $event = $this->save($owner, $talent, ['venue_id' => $venueId, 'venue_submitted' => '1']);
        $this->assertNotNull($this->pivot($event, $venue), 'fixture: at the venue');

        $this->save($owner, $talent, ['venue_id' => $venueId, 'venue_submitted' => '1'], $event);
        $this->assertNotNull($this->pivot($event, $venue), 'the marker keeps it');

        $this->save($owner, $talent, ['venue_id' => $venueId, 'curators' => [$venueId]], $event);
        $this->assertNotNull($this->pivot($event, $venue), 'a tick keeps it');

        $this->save($owner, $talent, ['venue_id' => $venueId], $event);
        $this->assertNull($this->pivot($event, $venue));
    }

    /** A performer the saver typed in again as "Someone new", and so reused, stays on the event. */
    public function test_a_reused_performer_is_not_taken_off(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $act = $this->createRole($owner, 'talent', ['name' => 'Reused Act']);
        $event = $this->save($owner, $venue, ['members' => [UrlUtils::encodeId($act->id) => ['name' => 'Reused Act']], 'members_submitted' => '1']);
        $this->assertNotNull($this->pivot($event, $act), 'fixture: on the event');

        $this->save($owner, $venue, ['members' => ['new_1' => ['name' => 'Reused Act']], 'members_submitted' => '1'], $event);

        $this->assertNotNull($this->pivot($event, $act));
        $this->assertSame(1, Role::where('name', 'Reused Act')->count(), 'reused, not made again');
    }

    /** The creator schedule keeps its row when nothing in the save names it, unless it was deleted. */
    public function test_the_creator_keeps_its_row_unless_it_is_deleted(): void
    {
        $talent = $this->createRole($this->createOwner(), 'talent');
        $venueOwner = $this->createOwner();
        $venue = $this->createRole($venueOwner, 'venue');
        $fields = ['venue_id' => UrlUtils::encodeId($venue->id), 'venue_submitted' => '1', 'members_submitted' => '1'];

        $kept = $this->createEvent($talent, ['creator_role_id' => $talent->id, 'name' => 'Kept Night']);
        $kept->roles()->attach($venue->id, ['is_accepted' => true]);
        $this->save($venueOwner, $venue, $fields, $kept);
        $this->assertNotNull($this->pivot($kept, $talent));

        $gone = $this->createEvent($talent, ['creator_role_id' => $talent->id, 'name' => 'Gone Night']);
        $gone->roles()->attach($venue->id, ['is_accepted' => true]);
        DB::table('roles')->where('id', $talent->id)->update(['is_deleted' => true]);
        $this->save($venueOwner, $venue, $fields, $gone);
        $this->assertNull($this->pivot($gone, $talent));
    }

    /**
     * A team member the ticket preset switch binds who adds an event with tickets on the binding
     * schedule itself: the schedule made the event, so it is accepted there at once.
     */
    public function test_a_bound_members_event_with_tickets_is_accepted_on_the_schedule_that_made_it(): void
    {
        config(['app.hosted' => false]);
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $member = $this->createOwner();
        $venue->users()->attach($member->id, ['level' => 'admin']);
        TicketPreset::create(['role_id' => $venue->id, 'name' => 'Regular', 'kind' => 'tickets', 'is_default' => true, 'sort_order' => 0, 'settings' => [
            'currency_code' => 'EUR', 'payment_method' => 'cash', 'tickets' => [['type' => 'Entry', 'price' => 5, 'quantity' => null]],
        ]]);
        TicketPresets::setTeamUsesPresets($venue, true);
        $this->assertTrue(TicketPresets::lockedFor($member, $venue->fresh()), 'fixture: the switch binds the member');

        $event = $this->save($member, $venue->fresh(), ['tickets_enabled' => '1']);

        $this->assertTrue((bool) $event->fresh()->tickets_enabled, 'fixture: it sells');
        $this->assertSame(1, (int) $this->pivot($event, $venue)->is_accepted);
    }

    /** curator_groups files a CURATOR under its sub-schedule, never a venue keyed there. */
    public function test_curator_groups_file_only_a_curator(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $venue = $this->createRole($owner, 'venue');
        $room = $this->createGroup($venue, ['name' => 'Back Room']);
        $venueId = UrlUtils::encodeId($venue->id);

        $event = $this->save($owner, $talent, [
            'venue_id' => $venueId, 'venue_submitted' => '1',
            'curator_groups' => [$venueId => UrlUtils::encodeId($room->id)],
        ]);

        $this->assertNotNull($this->pivot($event, $venue), 'fixture: at the venue');
        $this->assertNull($this->pivot($event, $venue)->group_id);
    }

    /** current_role_group_id is written on the schedule that owns the sub-schedule, and nowhere else. */
    public function test_the_chosen_sub_schedule_goes_on_its_own_schedules_row_only(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $set = $this->createGroup($talent, ['name' => 'Acoustic Set']);
        $venue = $this->createRole($owner, 'venue');

        $event = $this->save($owner, $talent, [
            'venue_id' => UrlUtils::encodeId($venue->id), 'venue_submitted' => '1',
            'current_role_group_id' => UrlUtils::encodeId($set->id),
        ]);

        $this->assertSame($set->id, (int) $this->pivot($event, $talent)->group_id);
        $this->assertNull($this->pivot($event, $venue)->group_id);
    }

    /**
     * A curator's removal of a sourced event is undone only by ticking it again on the form. The
     * saver's own curator that nobody can tick (not verified, so never in the list) is carried over
     * by the save and accepted again by the accept loop, as one of the saver's schedules; the
     * removal is then put back, because what was carried over is not what was ticked.
     */
    public function test_a_curator_carried_over_is_not_a_curator_ticked_again(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $curator = $this->createCurator($owner, ['email_verified_at' => null, 'phone_verified_at' => null]);
        $event = $this->createEvent($venue, ['creator_role_id' => $venue->id, 'name' => 'Sourced Night']);
        RoleSource::create(['role_id' => $curator->id, 'source_role_id' => $venue->id]);
        $event->roles()->attach($curator->id, ['is_accepted' => false, 'is_auto_sourced' => true]);

        $this->save($owner, $venue, ['venue_id' => UrlUtils::encodeId($venue->id), 'venue_submitted' => '1', 'curators_submitted' => '1'], $event);

        $this->assertNotNull($this->pivot($event, $curator), 'still linked');
        $this->assertSame(0, (int) $this->pivot($event, $curator)->is_accepted);
    }
}
