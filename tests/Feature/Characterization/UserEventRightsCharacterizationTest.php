<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Events\EventRights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What a person may do to an event, one rule at a time, asked of the model directly:
 * canEditEvent() (the venue and the performers too, never a curator that only lists it or a
 * schedule that said no), runsEvent() (the maker and the owning schedule's owners and admins),
 * canScanEvent() (plus viewers), canViewEventData() (the money: never an unowned curator, never a
 * schedule that has not accepted) and canViewEventTraffic() (the same but for curators). Pinned
 * ahead of the move of these rules out of App\Models\User (REFACTOR_PLAN.md P-B).
 */
class UserEventRightsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function attachAt(User $user, Role $role, string $level): void
    {
        $user->roles()->attach($role->id, ['level' => $level, 'created_at' => now()]);
    }

    /** An event owned by $owning (creator_role_id set), also linked to $others at the given answers. */
    private function eventOf(Role $owning, User $maker, array $others = [], array $attrs = []): Event
    {
        $event = $this->createEvent($owning, $attrs + ['user_id' => $maker->id, 'creator_role_id' => $owning->id]);
        foreach ($others as [$role, $accepted]) {
            $event->roles()->attach($role->id, ['is_accepted' => $accepted]);
        }

        return $event->fresh();
    }

    /** @return array{0: bool, 1: bool, 2: bool, 3: bool, 4: bool} */
    private function rights(User $user, Event $event): array
    {
        $user = $user->fresh();
        $event = Event::find($event->id);

        return [
            $user->canEditEvent($event),
            $user->runsEvent($event),
            (new EventRights($user))->canScanEvent($event),
            $user->canViewEventData($event),
            $user->canViewEventTraffic($event),
        ];
    }

    public function test_the_owning_schedules_owner_admin_viewer_and_follower(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->eventOf($schedule, $owner);
        $admin = $this->createOwner();
        $viewer = $this->createOwner();
        $follower = $this->createOwner();
        $this->attachAt($admin, $schedule, 'admin');
        $this->attachAt($viewer, $schedule, 'viewer');
        $this->attachAt($follower, $schedule, 'follower');

        $this->assertSame([true, true, true, true, true], $this->rights($owner, $event));
        $this->assertSame([true, true, true, true, true], $this->rights($admin, $event));
        $this->assertSame([false, false, true, false, false], $this->rights($viewer, $event));
        $this->assertSame([false, false, false, false, false], $this->rights($follower, $event));
        $this->assertSame([false, false, false, false, false], $this->rights($this->createOwner(), $event));
    }

    public function test_the_maker_keeps_rights_only_while_still_running_the_owning_schedule(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $maker = $this->createOwner();
        $event = $this->eventOf($schedule, $maker);

        // Made it, and no longer on the team at all.
        $this->assertSame([false, false, false, false, false], $this->rights($maker, $event));

        // Made it, and only a viewer now: scans as a viewer, nothing more.
        $this->attachAt($maker, $schedule, 'viewer');
        $this->assertSame([false, false, true, false, false], $this->rights($maker, $event));

        // Made it, and an admin again.
        DB::table('role_user')->where('user_id', $maker->id)->update(['level' => 'admin']);
        $this->assertSame([true, true, true, true, true], $this->rights($maker, $event));
    }

    public function test_an_event_with_no_schedule_of_its_own_stays_its_makers(): void
    {
        $maker = $this->createOwner();
        $event = new Event;
        $event->user_id = $maker->id;
        $event->name = 'Loose Event';
        $event->slug = 'loose-event-'.uniqid();
        $event->starts_at = now()->addWeek()->format('Y-m-d H:i:s');
        $event->duration = 1;
        $event->save();

        $this->assertSame([true, true, true, true, true], $this->rights($maker, $event));
        $this->assertSame([false, false, false, false, false], $this->rights($this->createOwner(), $event));
    }

    public function test_an_event_from_before_creator_role_id_belongs_to_the_schedule_it_was_first_put_on(): void
    {
        $first = $this->createOwner();
        $firstSchedule = $this->createRole($first, 'talent');
        $second = $this->createOwner();
        $secondSchedule = $this->createRole($second, 'venue');
        $maker = $this->createOwner();
        // Another event's rows come first in event_role: the fallback reads this event's own.
        $this->createEvent($secondSchedule, ['creator_role_id' => $secondSchedule->id]);

        $event = $this->createEvent($firstSchedule, ['user_id' => $maker->id]);
        $event->roles()->attach($secondSchedule->id, ['is_accepted' => true]);
        $this->assertNull($event->fresh()->creator_role_id);

        // The first schedule stands in as the owner.
        $this->assertSame([true, true, true, true, true], $this->rights($first, $event));
        // The venue it was put on later edits it and reads its data, but does not run it.
        $this->assertSame([true, false, true, true, true], $this->rights($second, $event));
        // The maker is no member of the first schedule: no rights left.
        $this->assertSame([false, false, false, false, false], $this->rights($maker, $event));
        $this->attachAt($maker, $firstSchedule, 'admin');
        $this->assertSame([true, true, true, true, true], $this->rights($maker, $event));

        // Taken by the second schedule's row order instead: the maker no longer runs it.
        DB::table('event_role')->where('event_id', $event->id)->where('role_id', $firstSchedule->id)->delete();
        $event->roles()->attach($firstSchedule->id, ['is_accepted' => true]);
        $this->assertSame([true, false, true, true, true], $this->rights($maker, $event));
        $this->assertSame([true, true, true, true, true], $this->rights($second, $event));
    }

    public function test_the_owning_schedule_is_the_recorded_one_not_the_first_it_was_put_on(): void
    {
        $talentOwner = $this->createOwner();
        $talent = $this->createRole($talentOwner, 'talent');
        $venueOwner = $this->createOwner();
        $venue = $this->createRole($venueOwner, 'venue');
        $maker = $this->createOwner();
        $this->attachAt($maker, $venue, 'admin');

        // Put on the talent first, but owned by the venue.
        $event = $this->createEvent($talent, ['user_id' => $maker->id, 'creator_role_id' => $venue->id]);
        $event->roles()->attach($venue->id, ['is_accepted' => true]);

        $this->assertSame([true, true, true, true, true], $this->rights($venueOwner, $event));
        $this->assertSame([true, true, true, true, true], $this->rights($maker, $event));
        $this->assertSame([true, false, true, true, true], $this->rights($talentOwner, $event));
    }

    public function test_a_curator_that_only_lists_the_event_and_one_that_owns_it(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $curatorOwner = $this->createOwner();
        $curator = $this->createCurator($curatorOwner);
        $event = $this->eventOf($schedule, $owner, [[$curator, true]]);

        $this->assertSame([false, false, false, false, true], $this->rights($curatorOwner, $event));

        $ownCurator = $this->createOwner();
        $ownSchedule = $this->createCurator($ownCurator);
        $own = $this->eventOf($ownSchedule, $ownCurator);
        $this->assertSame([true, true, true, true, true], $this->rights($ownCurator, $own));

        // A curator's admin who made the event and still runs the curator.
        $admin = $this->createOwner();
        $this->attachAt($admin, $ownSchedule, 'admin');
        $made = $this->eventOf($ownSchedule, $admin);
        $this->assertSame([true, true, true, true, true], $this->rights($admin, $made));
    }

    public function test_a_venue_that_accepted_was_invited_or_declined(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $accepted = $this->createRole($this->createOwner(), 'venue');
        $invited = $this->createRole($this->createOwner(), 'venue');
        $declined = $this->createRole($this->createOwner(), 'venue');
        $event = $this->eventOf($schedule, $owner, [[$accepted, true], [$invited, null], [$declined, false]]);

        $this->assertSame([true, false, true, true, true], $this->rights(User::find($accepted->user_id), $event));
        // Not answered yet is no refusal for editing, and no accept for the money.
        $this->assertSame([true, false, true, false, false], $this->rights(User::find($invited->user_id), $event));
        $this->assertSame([false, false, false, false, false], $this->rights(User::find($declined->user_id), $event));
    }

    public function test_a_viewer_of_another_schedule_on_the_event_scans_it(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $venue = $this->createRole($this->createOwner(), 'venue');
        $declined = $this->createRole($this->createOwner(), 'venue');
        $event = $this->eventOf($schedule, $owner, [[$venue, true], [$declined, false]]);
        $viewer = $this->createOwner();
        $this->attachAt($viewer, $venue, 'viewer');
        $declinedViewer = $this->createOwner();
        $this->attachAt($declinedViewer, $declined, 'viewer');

        $this->assertSame([false, false, true, false, false], $this->rights($viewer, $event));
        // A viewer of a schedule the event is not on scans nothing.
        $elsewhere = $this->createOwner();
        $this->attachAt($elsewhere, $this->createRole($this->createOwner(), 'venue'), 'viewer');
        $this->assertSame([false, false, false, false, false], $this->rights($elsewhere, $event));
        // A schedule that said no has no say over the event: its viewers do not scan it.
        $this->assertSame([false, false, false, false, false], $this->rights($declinedViewer, $event));

        // Nor does a curator that only lists it.
        $curator = $this->createCurator($this->createOwner());
        $event->roles()->attach($curator->id, ['is_accepted' => true]);
        $curatorViewer = $this->createOwner();
        $this->attachAt($curatorViewer, $curator, 'viewer');
        $this->assertSame([false, false, false, false, false], $this->rights($curatorViewer, $event));
    }

    public function test_the_owning_schedule_keeps_its_rights_whatever_its_own_answer(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'venue');
        // An appointment booking waits for approval at null on the schedule's own event.
        $waiting = $this->createEvent($schedule, ['user_id' => $owner->id, 'creator_role_id' => $schedule->id, 'is_accepted' => null]);
        $refused = $this->createEvent($schedule, ['user_id' => $owner->id, 'creator_role_id' => $schedule->id, 'is_accepted' => false]);
        $admin = $this->createOwner();
        $this->attachAt($admin, $schedule, 'admin');

        $this->assertSame([true, true, true, true, true], $this->rights($admin, $waiting));
        $this->assertSame([true, true, true, true, true], $this->rights($admin, $refused));
    }

    public function test_on_hosted_a_team_member_acts_only_while_the_schedule_is_enterprise(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent', ['plan_type' => 'pro']);
        $venueOwner = $this->createOwner();
        $venue = $this->createRole($venueOwner, 'venue', ['plan_type' => 'pro']);
        $maker = $this->createOwner();
        $event = $this->eventOf($schedule, $maker, [[$venue, true]]);
        $admin = $this->createOwner();
        $viewer = $this->createOwner();
        $venueAdmin = $this->createOwner();
        $venueViewer = $this->createOwner();
        $this->attachAt($admin, $schedule, 'admin');
        $this->attachAt($maker, $schedule, 'admin');
        $this->attachAt($viewer, $schedule, 'viewer');
        $this->attachAt($venueAdmin, $venue, 'admin');
        $this->attachAt($venueViewer, $venue, 'viewer');

        // Their own schedules: the plan does not matter.
        $this->assertSame([true, true, true, true, true], $this->rights($owner, $event));
        $this->assertSame([true, false, true, true, true], $this->rights($venueOwner, $event));
        // Somebody else's Pro schedule: a team member has nothing.
        foreach ([$admin, $maker, $viewer, $venueAdmin, $venueViewer] as $member) {
            $this->assertSame([false, false, false, false, false], $this->rights($member, $event));
        }

        Role::whereKey([$schedule->id, $venue->id])->update(['plan_type' => 'enterprise']);
        $this->assertSame([true, true, true, true, true], $this->rights($admin, $event));
        $this->assertSame([true, true, true, true, true], $this->rights($maker, $event));
        $this->assertSame([false, false, true, false, false], $this->rights($viewer, $event));
        $this->assertSame([true, false, true, true, true], $this->rights($venueAdmin, $event));
        $this->assertSame([false, false, true, false, false], $this->rights($venueViewer, $event));
    }

    public function test_a_deleted_schedule_gives_nothing(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $venue = $this->createRole($this->createOwner(), 'venue');
        $event = $this->eventOf($schedule, $this->createOwner(), [[$venue, true]]);
        Role::whereKey($venue->id)->update(['is_deleted' => true]);

        $this->assertSame([false, false, false, false, false], $this->rights(User::find($venue->user_id), $event));
        $this->assertSame([true, true, true, true, true], $this->rights($owner, $event));
    }
}
