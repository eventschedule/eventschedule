<?php

namespace Tests\Feature\Characterization;

use App\Queries\Schedules\ScheduleConnections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins which schedules count as connected to a schedule, ahead of the move of
 * Role::connectedRoleIds() (REFACTOR_PLAN.md P-B group Q): those of the asked type that share an
 * event with it, each once, pending links included, and never a deleted one, another type, or a
 * schedule that only shares an event with somebody else.
 */
class ScheduleConnectionsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_the_schedules_of_a_type_that_share_an_event(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createRole($owner, 'curator');
        $venue = $this->createRole($owner, 'venue');
        $pending = $this->createRole($owner, 'venue');
        $deleted = $this->createRole($owner, 'venue', ['is_deleted' => true]);
        $elsewhere = $this->createRole($owner, 'venue');
        $talent = $this->createRole($owner, 'talent');
        $other = $this->createRole($owner, 'curator');

        // Two events at the same venue: it is listed once.
        foreach ([1, 2] as $i) {
            $event = $this->createEvent($curator);
            $event->roles()->attach($venue->id, ['is_accepted' => true]);
        }
        $event->roles()->attach($talent->id, ['is_accepted' => true]);
        $event->roles()->attach($deleted->id, ['is_accepted' => true]);

        $asked = $this->createEvent($curator);
        $asked->roles()->attach($pending->id, ['is_accepted' => null]);

        $theirs = $this->createEvent($other);
        $theirs->roles()->attach($elsewhere->id, ['is_accepted' => true]);

        $venues = (new ScheduleConnections($curator))->connectedRoleIds('venue');
        $this->assertSame([$venue->id, $pending->id], $venues->sort()->values()->all());
        $this->assertSame([$talent->id], (new ScheduleConnections($curator))->connectedRoleIds('talent')->all());
        $this->assertSame([], (new ScheduleConnections($other))->connectedRoleIds('talent')->all());
    }
}
