<?php

namespace Tests\Feature;

use App\Models\Role;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A schedule with no accepted event and no description is a name over an empty calendar, and
 * many of them are a thin-content signal for the whole property. Its own page answers
 * noindex and its own sitemap has nothing to list; one event, past or coming, or a description,
 * and it is indexed again. The global sitemap already leaves out a schedule with no event.
 */
class EmptySchedulePageNoindexTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const INDEX = 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';

    private function robotsOf(string $url): ?string
    {
        $content = $this->get($url)->assertOk()->getContent();

        return preg_match('/<meta name="robots" content="([^"]*)"/', $content, $m) ? $m[1] : null;
    }

    private function emptySchedule(array $attrs = []): Role
    {
        return $this->createRole($this->createOwner(), 'venue', array_merge(['name' => 'Quiet Room'], $attrs));
    }

    public function test_a_schedule_with_no_event_and_no_description_is_noindex(): void
    {
        $role = $this->emptySchedule();

        $this->assertSame('noindex, nofollow', $this->robotsOf('/'.$role->subdomain));
        $this->get('/'.$role->subdomain.'/sitemap.xml')->assertNotFound();
    }

    public function test_a_description_keeps_the_page_indexed(): void
    {
        $role = $this->emptySchedule(['description' => 'A small room above the bakery that hosts readings.']);
        $short = $this->emptySchedule(['short_description' => 'Readings above the bakery.']);

        $this->assertSame(self::INDEX, $this->robotsOf('/'.$role->subdomain));
        $this->assertSame(self::INDEX, $this->robotsOf('/'.$short->subdomain));
        $this->get('/'.$role->subdomain.'/sitemap.xml')->assertOk();
    }

    public function test_any_accepted_event_keeps_the_page_indexed_a_past_one_too(): void
    {
        $role = $this->emptySchedule();
        $this->createEvent($role, ['starts_at' => Carbon::now()->subYears(2)->setTime(12, 0)->format('Y-m-d H:i:s')]);

        $this->assertSame(self::INDEX, $this->robotsOf('/'.$role->subdomain));
    }

    public function test_an_event_the_schedule_has_not_accepted_does_not_count(): void
    {
        $role = $this->emptySchedule();
        $other = $this->createRole($this->createOwner(), 'talent');
        $event = $this->createEvent($other);
        $event->roles()->attach($role->id, ['is_accepted' => false]);

        $this->assertSame('noindex, nofollow', $this->robotsOf('/'.$role->subdomain));
    }

    public function test_an_events_page_keeps_its_own_rule(): void
    {
        $role = $this->emptySchedule();
        $event = $this->createEvent($role);

        // The schedule has an event now, so both are indexed; the event's page never asked.
        $this->assertSame(self::INDEX, $this->robotsOf('/'.$role->subdomain));
        $this->assertSame(self::INDEX, $this->robotsOf($this->guestEventUrl($role, $event)));
    }
}
