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

    public function test_a_curator_the_saver_only_follows_is_never_taken_off_by_a_box(): void
    {
        [$owner, $venue, $curator] = $this->setUpSource();

        $this->postCreateEvent($owner, $venue, [
            'starts_at' => now()->addDays(10)->format('Y-m-d').' 20:00:00',
            'curators_submitted' => 1,
            'curators' => [],
        ]);
        $event = $this->latestEvent();

        // Saved again with the box ticked, and with it unticked: neither takes it off.
        foreach ([[UrlUtils::encodeId($curator->id)], []] as $ticked) {
            $this->putUpdateEvent($owner, $venue, $event, [
                'starts_at' => now()->addDays(10)->format('Y-m-d').' 20:00:00',
                'curators_submitted' => 1,
                'curators' => $ticked,
            ])->assertSessionHasNoErrors();
            $this->assertSame(1, (int) $this->listing($curator, $event)->is_accepted);
        }

        app(CuratorSourceService::class)->reconcile();
        $this->assertSame(1, (int) $this->listing($curator, $event)->is_accepted);
    }

    public function test_the_form_names_an_automatic_listing_instead_of_offering_its_box(): void
    {
        [$owner, $venue, $curator] = $this->setUpSource();

        $this->postCreateEvent($owner, $venue, [
            'starts_at' => now()->addDays(10)->format('Y-m-d').' 20:00:00',
            'curators_submitted' => 1,
            'curators' => [],
        ]);
        $event = $this->latestEvent();

        $html = $this->actingAs($owner)
            ->get(route('event.edit', ['subdomain' => $venue->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('id="curator_'.UrlUtils::encodeId($curator->id).'"', $html);
        $this->assertStringContainsString('data-auto-listed', $html);
    }

    public function test_a_curator_the_saver_runs_can_still_be_unticked(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $curator = $this->createCurator($owner);
        RoleSource::create(['role_id' => $curator->id, 'source_role_id' => $venue->id]);

        $this->postCreateEvent($owner, $venue, [
            'starts_at' => now()->addDays(10)->format('Y-m-d').' 20:00:00',
            'curators_submitted' => 1,
            'curators' => [UrlUtils::encodeId($curator->id)],
        ]);
        $event = $this->latestEvent();
        $this->assertSame(1, (int) $this->listing($curator, $event)->is_accepted);

        $this->putUpdateEvent($owner, $venue, $event, [
            'starts_at' => now()->addDays(10)->format('Y-m-d').' 20:00:00',
            'curators_submitted' => 1,
            'curators' => [],
        ]);
        $this->assertSame(0, (int) $this->listing($curator, $event)->is_accepted, 'a box the saver runs is a removal');

        app(CuratorSourceService::class)->reconcile();
        $this->assertSame(0, (int) $this->listing($curator, $event)->is_accepted);
    }
}
