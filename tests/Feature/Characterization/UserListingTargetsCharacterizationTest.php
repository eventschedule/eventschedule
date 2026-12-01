<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\User;
use App\Queries\Schedules\ListingTargets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The schedules a person may put an event on, as the event form's "Also list on" and the schedule
 * form's default curators offer them: allCurators() (curators they own or administer, and
 * curators they follow that take requests) and availableEventSchedules() (any schedule somebody
 * runs and has verified, at owner, admin or viewer, or followed and taking requests). Pinned ahead
 * of their move out of App\Models\User (REFACTOR_PLAN.md P-B).
 */
class UserListingTargetsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function join(User $user, Role $role, string $level): void
    {
        $user->roles()->attach($role->id, ['level' => $level, 'created_at' => now()]);
    }

    private function names($roles): array
    {
        return $roles->pluck('name')->all();
    }

    public function test_all_curators(): void
    {
        $user = $this->createOwner();
        $other = $this->createOwner();

        $owned = $this->createCurator($user, ['name' => 'C owned']);
        $administered = $this->createCurator($other, ['name' => 'A administered']);
        $viewed = $this->createCurator($other, ['name' => 'B viewed']);
        $followedOpen = $this->createCurator($other, ['name' => 'D followed open', 'accept_requests' => true]);
        $followedClosed = $this->createCurator($other, ['name' => 'E followed closed', 'accept_requests' => false]);
        $venue = $this->createRole($other, 'venue', ['name' => 'F venue admin']);
        $deleted = $this->createCurator($other, ['name' => 'G deleted']);
        $this->createCurator($other, ['name' => 'H not joined', 'accept_requests' => true]);

        $this->join($user, $administered, 'admin');
        $this->join($user, $viewed, 'viewer');
        $this->join($user, $followedOpen, 'follower');
        $this->join($user, $followedClosed, 'follower');
        $this->join($user, $venue, 'admin');
        $this->join($user, $deleted, 'admin');
        Role::whereKey($deleted->id)->update(['is_deleted' => true]);

        $this->assertSame(['A administered', 'C owned', 'D followed open'], $this->names((new ListingTargets($user->fresh()))->allCurators()));
        $this->assertSame(['A administered', 'B viewed', 'D followed open', 'E followed closed', 'H not joined'], $this->names((new ListingTargets($other->fresh()))->allCurators()));
    }

    public function test_available_event_schedules(): void
    {
        $user = $this->createOwner();
        $other = $this->createOwner();

        $owned = $this->createRole($user, 'venue', ['name' => 'D owned']);
        $administered = $this->createRole($other, 'talent', ['name' => 'A administered']);
        $viewed = $this->createCurator($other, ['name' => 'B viewed']);
        $followedOpen = $this->createRole($other, 'venue', ['name' => 'C followed open', 'accept_requests' => true]);
        $followedClosed = $this->createRole($other, 'venue', ['name' => 'E followed closed', 'accept_requests' => false]);
        $phoneOnly = $this->createRole($other, 'talent', ['name' => 'F phone only', 'email_verified_at' => null, 'phone_verified_at' => now()]);
        $unverified = $this->createRole($other, 'talent', ['name' => 'G unverified', 'email_verified_at' => null]);
        $ownerless = $this->createRole($other, 'talent', ['name' => 'H ownerless']);
        Role::whereKey($ownerless->id)->update(['user_id' => null]);
        $deleted = $this->createRole($other, 'venue', ['name' => 'I deleted']);

        $this->join($user, $administered, 'admin');
        $this->join($user, $viewed, 'viewer');
        $this->join($user, $followedOpen, 'follower');
        $this->join($user, $followedClosed, 'follower');
        $this->join($user, $phoneOnly, 'admin');
        $this->join($user, $unverified, 'admin');
        $this->join($user, $ownerless, 'admin');
        $this->join($user, $deleted, 'admin');
        Role::whereKey($deleted->id)->update(['is_deleted' => true]);

        $this->assertSame(['A administered', 'B viewed', 'C followed open', 'D owned', 'F phone only'], $this->names((new ListingTargets($user->fresh()))->availableEventSchedules()));
    }
}
