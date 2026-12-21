<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\RoleSource;
use App\Services\Schedules\CuratorSourceService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Characterization\Concerns\SavesEventsOverHttp;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A curator sources a venue, and the venue's owner follows that curator (which takes requests), so
 * it is in the event form's "Also list on" list. It sat there unticked on every NEW event and every
 * copy, and the save read the untouched box as "take it off": the listing its source had just made
 * was turned off on each event the owner made (2026-12: 28 of a curator's 40 coming events). Only a
 * box the form showed ticked, on an event already listed there, can be unticked.
 */
class FollowedCuratorSourceKeepsNewEventsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SavesEventsOverHttp;

    /** The venue's owner, the venue, and a curator somebody else runs that sources it and is followed. */
    private function setUpSource(): array
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $curator = $this->createCurator($this->createOwner(), ['accept_requests' => true]);
        $owner->roles()->attach($curator->id, ['level' => 'follower', 'created_at' => now()]);

        RoleSource::create(['role_id' => $curator->id, 'source_role_id' => $venue->id]);

        return [$owner, $venue, $curator];
    }

    private function listing(Role $curator, Event $event): ?object
    {
        return DB::table('event_role')->where('role_id', $curator->id)->where('event_id', $event->id)->first();
    }

    public function test_a_new_event_saved_from_the_form_stays_on_the_curator_that_sources_its_venue(): void
    {
        [$owner, $venue, $curator] = $this->setUpSource();

        // The form as drawn: the tab rendered (curators_submitted), the followed curator unticked.
        $this->postCreateEvent($owner, $venue, [
            'starts_at' => now()->addDays(10)->format('Y-m-d').' 20:00:00',
            'curators_submitted' => 1,
            'curators' => [],
        ])->assertSessionHasNoErrors();

        $event = $this->latestEvent();
        $row = $this->listing($curator, $event);

        $this->assertNotNull($row, 'the source links the new event');
        $this->assertSame(1, (int) $row->is_accepted, 'an untouched, unticked box is not a removal');
    }

    public function test_saving_it_again_as_the_form_draws_it_keeps_it_and_unticking_it_still_removes_it(): void
    {
        [$owner, $venue, $curator] = $this->setUpSource();

        $this->postCreateEvent($owner, $venue, [
            'starts_at' => now()->addDays(10)->format('Y-m-d').' 20:00:00',
            'curators_submitted' => 1,
            'curators' => [],
        ]);
        $event = $this->latestEvent();

        // The edit form ticks a curator the event is on, so a re-save posts it.
        $this->putUpdateEvent($owner, $venue, $event, [
            'starts_at' => now()->addDays(10)->format('Y-m-d').' 20:00:00',
            'curators_submitted' => 1,
            'curators' => [UrlUtils::encodeId($curator->id)],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, (int) $this->listing($curator, $event)->is_accepted);

        // Unticking a box the form showed ticked is a removal, and it sticks.
        $this->putUpdateEvent($owner, $venue, $event, [
            'starts_at' => now()->addDays(10)->format('Y-m-d').' 20:00:00',
            'curators_submitted' => 1,
            'curators' => [],
        ]);
        $this->assertSame(0, (int) $this->listing($curator, $event)->is_accepted);

        app(CuratorSourceService::class)->reconcile();
        $this->assertSame(0, (int) $this->listing($curator, $event)->is_accepted);
    }
}
