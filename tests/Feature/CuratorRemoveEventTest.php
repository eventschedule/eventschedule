<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Where "Remove from schedule" is offered: on a curator's own calendar, on events it only lists, to
 * its owners and admins. What the press does is EventCurateDoorsCharacterizationTest's, and the press
 * itself ScheduleAdminPagesJourneyTest's.
 */
class CuratorRemoveEventTest extends TestCase
{
    use CreatesScheduleData, RefreshDatabase;

    /** @return array<string, ?string> event name => the address its button posts to */
    private function removeUrls(User $user, Role $role, string $route = 'role.admin_calendar_events'): array
    {
        $events = $this->actingAs($user)->getJson(route($route, ['subdomain' => $role->subdomain, 'month' => now()->addDays(2)->month, 'year' => now()->addDays(2)->year]))->assertOk()->json('events');

        return array_column($events, 'remove_url', 'name');
    }

    private function listed(Role $curator, string $name = 'Listed Night', array $pivot = []): Event
    {
        $event = $this->createEvent($this->createRole($this->createOwner(), 'venue'), ['name' => $name, 'starts_at' => now()->addDays(2)]);
        $event->roles()->attach($curator->id, ['is_accepted' => true] + $pivot);

        return $event;
    }

    public function test_a_curator_is_offered_it_on_what_it_lists_and_not_on_its_own(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner);
        $listed = $this->listed($curator);
        $this->createEvent($curator, ['name' => 'Own Night', 'starts_at' => now()->addDays(2)]);

        $urls = $this->removeUrls($owner, $curator);

        $this->assertNull($urls['Own Night']);
        $this->assertStringContainsString('/uncurate-event/'.UrlUtils::encodeId($listed->id), $urls['Listed Night']);

        $this->actingAs($owner)->delete($urls['Listed Night'])->assertSessionHas('message', 'Event removed from your schedule');
        $this->assertSame(['Own Night'], array_keys($this->removeUrls($owner, $curator)));
        $this->assertNotNull($listed->fresh());
    }

    /** One that came through a source would be linked again by the next sync, so it is turned down. */
    public function test_an_event_from_a_source_stays_off(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner);
        $this->listed($curator, 'Sourced Night', ['is_auto_sourced' => true]);

        $this->actingAs($owner)->delete($this->removeUrls($owner, $curator)['Sourced Night'])->assertRedirect();

        $this->assertSame([], $this->removeUrls($owner, $curator));
        $this->artisan('app:sync-curator-sources')->assertSuccessful();
        $this->assertSame([], $this->removeUrls($owner, $curator));
    }

    public function test_a_viewer_and_a_schedule_that_is_no_curator_are_not_offered_it(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner, ['plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d')]);
        $event = $this->listed($curator);

        $viewer = $this->createOwner();
        $curator->users()->attach($viewer->id, ['level' => 'viewer']);
        $this->assertSame(['Listed Night' => null], $this->removeUrls($viewer, $curator));

        // A performer on the event: its people put it there, and it is taken off in its form.
        $act = $this->createRole($actOwner = $this->createOwner(), 'talent');
        $event->roles()->attach($act->id, ['is_accepted' => true]);
        $this->assertSame(['Listed Night' => null], $this->removeUrls($actOwner, $act));
    }

    /** The curator reading its own public page is a visitor there. */
    public function test_the_public_page_never_carries_it(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner);
        $this->listed($curator);

        $this->assertSame(['Listed Night' => null], $this->removeUrls($owner, $curator, 'role.calendar_events'));
    }
}
