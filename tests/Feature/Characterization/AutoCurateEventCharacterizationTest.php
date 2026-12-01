<?php

namespace Tests\Feature\Characterization;

use App\Actions\Schedules\AutoCurateEvent;
use App\Models\Event;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins how a schedule pushes a new event onto the curators its owner picked
 * (roles.default_curator_ids), ahead of the move of Role::autoCurateEvent() to an Action
 * (REFACTOR_PLAN.md P-B group W): which picked schedules are skipped (missing, deleted, not a
 * curator, already on the event, each without stopping the rest), and whether each new row lands
 * accepted (true) or pending (null, never false), from the acting user and from this schedule.
 */
class AutoCurateEventCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function pivot(Event $event, Role $role): ?object
    {
        return DB::table('event_role')->where('event_id', $event->id)->where('role_id', $role->id)->first();
    }

    public function test_an_event_is_pushed_onto_each_picked_curator(): void
    {
        $venueOwner = $this->createOwner();
        $stranger = $this->createOwner();

        $alreadyOn = $this->createCurator($stranger, ['accept_requests' => true, 'require_approval' => false]);
        $deleted = $this->createCurator($stranger, ['accept_requests' => true, 'require_approval' => false, 'is_deleted' => true]);
        $notCurator = $this->createRole($stranger, 'talent', ['accept_requests' => true, 'require_approval' => false]);
        $open = $this->createCurator($stranger, ['accept_requests' => true, 'require_approval' => false]);
        $moderated = $this->createCurator($stranger, ['accept_requests' => true, 'require_approval' => true]);
        $mine = $this->createCurator($venueOwner, ['accept_requests' => true, 'require_approval' => true]);

        $venue = $this->createRole($venueOwner, 'venue');
        $trusting = $this->createCurator($stranger, ['accept_requests' => true, 'require_approval' => true, 'approved_subdomains' => [$venue->subdomain]]);
        $venue->default_curator_ids = [999999, $alreadyOn->id, $deleted->id, $notCurator->id, $open->id, $moderated->id, $mine->id, $trusting->id];
        $venue->save();

        $event = $this->createEvent($venue);
        $event->roles()->attach($alreadyOn->id, ['is_accepted' => false]);

        app(AutoCurateEvent::class)->handle($venue->fresh(), $event, $venueOwner);

        $this->assertSame(0, (int) $this->pivot($event, $alreadyOn)->is_accepted);
        $this->assertSame(1, DB::table('event_role')->where('event_id', $event->id)->where('role_id', $alreadyOn->id)->count());
        $this->assertNull($this->pivot($event, $deleted));
        $this->assertNull($this->pivot($event, $notCurator));
        $this->assertSame(1, (int) $this->pivot($event, $open)->is_accepted);
        $this->assertNotNull($this->pivot($event, $moderated));
        $this->assertNull($this->pivot($event, $moderated)->is_accepted);
        $this->assertSame(1, (int) $this->pivot($event, $mine)->is_accepted);
        $this->assertSame(1, (int) $this->pivot($event, $trusting)->is_accepted);

        // The same push with nobody signed in: only what the curators' own settings accept.
        $second = $this->createEvent($venue);
        app(AutoCurateEvent::class)->handle($venue->fresh(), $second);
        $this->assertSame(1, (int) $this->pivot($second, $open)->is_accepted);
        $this->assertNull($this->pivot($second, $mine)->is_accepted);
        $this->assertSame(1, (int) $this->pivot($second, $trusting)->is_accepted);
        $this->assertNotNull($this->pivot($second, $alreadyOn));
    }

    public function test_nothing_is_pushed_without_picked_curators(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner, ['accept_requests' => true, 'require_approval' => false]);

        foreach ([null, []] as $picked) {
            $venue = $this->createRole($owner, 'venue', ['default_curator_ids' => $picked]);
            $event = $this->createEvent($venue);
            app(AutoCurateEvent::class)->handle($venue, $event, $owner);
            $this->assertNull($this->pivot($event, $curator));
        }
    }
}
