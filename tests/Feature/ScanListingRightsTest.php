<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Events\EventRights;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Listing an event is not running it, and a schedule that said no to an event has no say over it
 * (CLAUDE.md). Scanning shows a buyer's name and admits the ticket, so a viewer of a curator that
 * only lists the event, or of a schedule that declined it, may not scan it, as that schedule's
 * admins may not: not by EventRights::canScanEvent(), not by the scan POST
 * (TicketScanController::scanned()), and the /scan picker (Event::scopeScannableBy()) does not
 * offer it. A viewer of the event's own schedule, or of a venue or performer that accepted it,
 * still scans it.
 */
class ScanListingRightsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private Event $event;

    private Role $owning;

    /** @var array<string, User> */
    private array $viewers = [];

    protected function setUp(): void
    {
        parent::setUp();

        $owner = $this->createOwner();
        $this->owning = $this->createRole($owner, 'talent', ['name' => 'Act']);
        $curator = $this->createCurator($this->createOwner(), ['name' => 'Lister']);
        $declined = $this->createRole($this->createOwner(), 'venue', ['name' => 'Declined']);
        $accepted = $this->createRole($this->createOwner(), 'venue', ['name' => 'Accepted']);

        $this->event = $this->createEvent($this->owning, [
            'name' => 'The Show',
            'user_id' => $owner->id,
            'creator_role_id' => $this->owning->id,
        ]);
        $this->event->roles()->attach($curator->id, ['is_accepted' => true]);
        $this->event->roles()->attach($declined->id, ['is_accepted' => false]);
        $this->event->roles()->attach($accepted->id, ['is_accepted' => true]);

        foreach (['own' => $this->owning, 'curator' => $curator, 'declined' => $declined, 'accepted' => $accepted] as $key => $role) {
            $viewer = $this->createOwner();
            $this->followRole($viewer, $role, 'viewer');
            $this->viewers[$key] = $viewer;
        }
    }

    private function sale(): Sale
    {
        $ticket = $this->createTicket($this->event, ['type' => 'GA']);
        $date = Carbon::parse($this->event->starts_at, 'UTC')->setTimezone('America/New_York')->format('Y-m-d');

        return $this->createSale($this->event, $this->owning, ['event_date' => $date], $ticket, 1);
    }

    private function scanAs(User $user): array
    {
        return $this->actingAs($user)->postJson(route('ticket.scanned', [
            'event_id' => UrlUtils::encodeId($this->event->id),
            'secret' => $this->sale()->secret,
        ]))->assertOk()->json();
    }

    private function offeredTo(User $user): bool
    {
        $events = collect($this->actingAs($user)->get(route('ticket.scan'))->assertOk()->viewData('events'));

        return $events->pluck('name')->contains('The Show');
    }

    public function test_a_viewer_of_a_curator_that_only_lists_the_event_may_not_scan_it(): void
    {
        $viewer = $this->viewers['curator'];

        $this->assertFalse((new EventRights($viewer->fresh()))->canScanEvent(Event::find($this->event->id)));
        $this->assertSame('unauthorized', $this->scanAs($viewer)['reason'] ?? null);
        $this->assertFalse($this->offeredTo($viewer));
    }

    public function test_a_viewer_of_a_schedule_that_declined_the_event_may_not_scan_it(): void
    {
        $viewer = $this->viewers['declined'];

        $this->assertFalse((new EventRights($viewer->fresh()))->canScanEvent(Event::find($this->event->id)));
        $this->assertSame('unauthorized', $this->scanAs($viewer)['reason'] ?? null);
        $this->assertFalse($this->offeredTo($viewer));
    }

    public function test_a_viewer_of_the_events_own_schedule_scans_it(): void
    {
        $viewer = $this->viewers['own'];

        $this->assertTrue((new EventRights($viewer->fresh()))->canScanEvent(Event::find($this->event->id)));
        $this->assertNotSame('unauthorized', $this->scanAs($viewer)['reason'] ?? null);
        $this->assertTrue($this->offeredTo($viewer));
    }

    public function test_a_viewer_of_a_venue_that_accepted_the_event_scans_it(): void
    {
        $viewer = $this->viewers['accepted'];

        $this->assertTrue((new EventRights($viewer->fresh()))->canScanEvent(Event::find($this->event->id)));
        $this->assertNotSame('unauthorized', $this->scanAs($viewer)['reason'] ?? null);
        $this->assertTrue($this->offeredTo($viewer));
    }

    public function test_a_curators_own_event_is_scanned_by_its_viewer(): void
    {
        $curator = $this->createCurator($this->createOwner(), ['name' => 'Own Curator']);
        $own = $this->createEvent($curator, ['name' => 'Curated Night', 'creator_role_id' => $curator->id]);
        $viewer = $this->createOwner();
        $this->followRole($viewer, $curator, 'viewer');

        $this->assertTrue((new EventRights($viewer->fresh()))->canScanEvent(Event::find($own->id)));
    }

    public function test_on_hosted_a_viewer_on_a_plan_without_team_access_is_refused_as_before(): void
    {
        config(['app.hosted' => true]);
        Role::whereKey($this->owning->id)->update(['plan_type' => 'pro']);

        $this->assertFalse((new EventRights($this->viewers['own']->fresh()))->canScanEvent(Event::find($this->event->id)));
        $this->assertTrue((new EventRights($this->viewers['accepted']->fresh()))->canScanEvent(Event::find($this->event->id)));
    }
}
