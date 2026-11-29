<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Three things a customer asked of the event page (2026-11-29):
 *
 * - Share gives the event's short link (/{slug}, no id) when that address can only open this
 *   event (App\Services\Events\EventShareLink), and the page's own address otherwise. A bare slug
 *   is read as a social link, a sub-schedule, another schedule's subdomain and "the next event
 *   with that slug" before it is read as this event, so each of those keeps the long address.
 * - The line above the title writes the date in the language's own order, as the facts row
 *   under it does ("8. Dez.", not "Dez. 8").
 * - The way back carries the schedule's logo.
 */
class EventPageShareAndHeadTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function page(Event $event, Role $role): string
    {
        return $this->get($event->fresh()->getGuestUrl($role->subdomain))->assertOk()->getContent();
    }

    private function shareUrls(string $html): array
    {
        preg_match_all('/data-share-url="([^"]*)"/', $html, $m);

        return $m[1];
    }

    public function test_share_gives_the_short_link_and_it_opens_this_event(): void
    {
        $role = $this->createRole($this->createOwner(), 'curator');
        $event = $this->createEvent($role, ['name' => 'Elvis Night', 'slug' => 'elvis-08-12', 'creator_role_id' => $role->id]);

        $short = $event->getGuestUrl($role->subdomain, false, true, false);
        $this->assertStringEndsWith('/elvis-08-12', $short);

        // Both Share buttons: the one beside the main button and the phone's bar.
        $this->assertSame([$short, $short], $this->shareUrls($this->page($event, $role)));

        $this->get($short)->assertOk()->assertSee('Elvis Night');
    }

    public function test_a_slug_another_event_of_the_schedule_carries_keeps_the_long_address(): void
    {
        $role = $this->createRole($this->createOwner(), 'curator');
        $event = $this->createEvent($role, ['slug' => 'elvis-08-12', 'creator_role_id' => $role->id]);
        // Next year's show under the same {day}-{month} slug.
        $this->createEvent($role, ['slug' => 'elvis-08-12', 'creator_role_id' => $role->id, 'starts_at' => now()->addYear()->format('Y-m-d H:i:s')]);

        $this->assertSame([], $this->shareUrls($this->page($event, $role)));
    }

    public function test_a_recurring_event_keeps_the_long_address(): void
    {
        $role = $this->createRole($this->createOwner(), 'curator');
        $start = now()->addDays(7)->setTime(12, 0);
        // One flag per weekday, Sunday first: the series falls on the day it starts.
        $days = str_repeat('0', 7);
        $days[$start->dayOfWeek] = '1';
        $event = $this->createEvent($role, ['slug' => 'weekly-jam', 'creator_role_id' => $role->id, 'starts_at' => $start->format('Y-m-d H:i:s'), 'days_of_week' => $days]);

        $this->assertSame([], $this->shareUrls($this->page($event, $role)));
    }

    public function test_a_slug_a_sub_schedule_or_a_social_link_answers_keeps_the_long_address(): void
    {
        $role = $this->createRole($this->createOwner(), 'curator', ['social_links' => json_encode([(object) ['url' => 'https://facebook.com/emek']])]);
        $role->groups()->create(['name' => 'Jazz', 'slug' => 'jazz']);

        $jazz = $this->createEvent($role, ['slug' => 'jazz', 'creator_role_id' => $role->id]);
        $facebook = $this->createEvent($role, ['slug' => 'facebook', 'creator_role_id' => $role->id]);

        $this->assertSame([], $this->shareUrls($this->page($jazz, $role)));
        $this->assertSame([], $this->shareUrls($this->page($facebook, $role)));
    }

    public function test_a_slug_that_is_another_schedules_subdomain_keeps_the_long_address(): void
    {
        $role = $this->createRole($this->createOwner(), 'curator');
        $other = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['slug' => $other->subdomain, 'creator_role_id' => $role->id]);

        $this->assertSame([], $this->shareUrls($this->page($event, $role)));
    }

    public function test_the_dateline_writes_the_date_in_the_languages_order(): void
    {
        $role = $this->createRole($this->createOwner(), 'curator', ['language_code' => 'de']);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'starts_at' => now()->addYear()->setDate(now()->addYear()->year, 12, 8)->setTime(19, 0)->format('Y-m-d H:i:s')]);

        $html = $this->page($event, $role);
        $line = substr($html, strpos($html, 'data-event-dateline'), 600);

        $this->assertStringContainsString('8. Dez.', $line);
        $this->assertStringNotContainsString('Dez. 8', $line);
    }

    public function test_the_way_back_carries_the_schedules_logo(): void
    {
        $owner = $this->createOwner();
        $withLogo = $this->createRole($owner, 'curator', ['profile_image_url' => 'logo.png']);
        $without = $this->createRole($owner, 'curator');

        $html = $this->page($this->createEvent($withLogo, ['creator_role_id' => $withLogo->id]), $withLogo);
        $crumbs = substr($html, strpos($html, 'id="gp-back-link"'), 1500);
        $this->assertStringContainsString('class="gk-crumb-logo"', $crumbs);
        $this->assertStringContainsString(__('messages.back_to_schedule'), $crumbs);

        $html = $this->page($this->createEvent($without, ['creator_role_id' => $without->id]), $without);
        $this->assertStringNotContainsString('gk-crumb-logo', substr($html, strpos($html, 'id="gp-back-link"'), 1500));
    }
}
