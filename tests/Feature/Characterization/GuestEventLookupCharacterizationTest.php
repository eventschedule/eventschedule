<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Queries\Events\GuestEventLookup;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The event a guest address names (getEvent()), rung by rung (docs/REFACTOR_PLAN.md S3.1): by id
 * (the slug may be an encoded id), by a second schedule's subdomain (a venue and its act), by slug
 * on a date or without one, and by date alone. Each rung accepts only published events on accepted
 * pivots; dates are days in the schedule's own zone.
 *
 * Found while writing this: the "UTC day" second tries after each dated rung could never run (both
 * dates were parsed from the same Y-m-d string, so their formatted days were always equal). They
 * were removed on 2026-11-30, after the 112 guest-page test files and every HTML snapshot were run
 * with each of them made to throw and none did.
 */
class GuestEventLookupCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-08-01 12:00:00', 'UTC'));
    }

    private function find(Role $role, string $slug, ?string $date = null, $id = null): ?Event
    {
        return app(GuestEventLookup::class)->getEvent($role->subdomain, $slug, $date, $id, $role);
    }

    private function eventOn(Role $role, string $startsUtc, array $attrs = []): Event
    {
        return $this->createEvent($role, $attrs + ['creator_role_id' => $role->id, 'starts_at' => $startsUtc, 'slug' => 'night-'.Str::lower(Str::random(6))]);
    }

    public function test_an_encoded_id_in_the_slug_finds_a_published_accepted_event_only(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->eventOn($role, '2026-08-10 20:00:00');
        $draft = $this->eventOn($role, '2026-08-11 20:00:00', ['is_draft' => true]);
        $pending = $this->eventOn($role, '2026-08-12 20:00:00', ['is_accepted' => false]);

        $this->assertSame($event->id, $this->find($role, UrlUtils::encodeId($event->id))?->id);
        $this->assertNull($this->find($role, UrlUtils::encodeId($draft->id)));
        $this->assertNull($this->find($role, UrlUtils::encodeId($pending->id)));
    }

    public function test_a_venue_and_its_act_find_their_shared_event_by_date_or_the_next_one(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue', ['timezone' => 'America/New_York']);
        $act = $this->createRole($owner, 'talent');
        // 22:00 in New York on the 10th is 02:00 UTC on the 11th.
        $show = $this->eventOn($venue, '2026-08-11 02:00:00');
        $show->roles()->attach($act->id, ['is_accepted' => true]);
        $later = $this->eventOn($venue, '2026-08-20 20:00:00');
        $later->roles()->attach($act->id, ['is_accepted' => true]);

        $this->assertSame($show->id, $this->find($venue, $act->subdomain, '2026-08-10')?->id);
        $this->assertSame($show->id, $this->find($venue, $act->subdomain)?->id);
    }

    public function test_a_weekly_series_of_a_venue_and_its_act_is_found_on_its_weekday_only(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue', ['timezone' => 'UTC']);
        $act = $this->createRole($owner, 'talent');
        // 2026-07-07 is a Tuesday.
        $series = $this->eventOn($venue, '2026-07-07 20:00:00', ['days_of_week' => '0010000', 'recurring_frequency' => 'weekly']);
        $series->roles()->attach($act->id, ['is_accepted' => true]);

        $this->assertSame($series->id, $this->find($venue, $act->subdomain, '2026-08-11')?->id);
        $this->assertNull($this->find($venue, $act->subdomain, '2026-08-12'));
    }

    public function test_a_second_schedule_nobody_runs_is_not_read_as_a_shared_event(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $placeholder = new Role;
        $placeholder->subdomain = 'ph'.Str::lower(Str::random(10));
        $placeholder->type = 'talent';
        $placeholder->name = 'Placeholder';
        $placeholder->save();
        $show = $this->eventOn($venue, '2026-08-10 20:00:00');
        $show->roles()->attach($placeholder->id, ['is_accepted' => true]);

        $this->assertNull($this->find($venue, $placeholder->subdomain));
    }

    public function test_a_slug_is_found_on_its_local_day_and_a_weekly_series_on_its_weekday(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['timezone' => 'America/New_York']);
        $late = $this->eventOn($role, '2026-08-11 02:00:00', ['slug' => 'late-show']);
        $series = $this->eventOn($role, '2026-07-07 23:00:00', ['slug' => 'tuesday-jam', 'days_of_week' => '0010000', 'recurring_frequency' => 'weekly']);

        $this->assertSame($late->id, $this->find($role, 'late-show', '2026-08-10')?->id);
        $this->assertSame($series->id, $this->find($role, 'tuesday-jam', '2026-08-11')?->id);
        $this->assertNull($this->find($role, 'tuesday-jam', '2026-08-12'));
    }

    public function test_an_undated_slug_finds_the_next_one_else_the_latest_past_one(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $this->eventOn($role, '2026-07-12 20:00:00', ['slug' => 'reunion']);
        $recent = $this->eventOn($role, '2026-07-22 20:00:00', ['slug' => 'reunion']);
        $this->assertSame($recent->id, $this->find($role, 'reunion')?->id);

        // A series that ended on a date is past too, so a later past one-off of its slug wins.
        $this->eventOn($role, '2026-06-01 20:00:00', ['slug' => 'season', 'days_of_week' => '1111111', 'recurring_frequency' => 'weekly', 'recurring_end_type' => 'on_date', 'recurring_end_value' => '2026-07-20']);
        $oneOff = $this->eventOn($role, '2026-07-28 20:00:00', ['slug' => 'season']);
        $this->assertSame($oneOff->id, $this->find($role, 'season')?->id);

        $next = $this->eventOn($role, '2026-08-05 20:00:00', ['slug' => 'reunion']);
        $this->assertSame($next->id, $this->find($role, 'reunion')?->id);
    }

    public function test_a_date_that_is_not_a_date_is_read_as_no_date(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->eventOn($role, '2026-08-10 20:00:00', ['slug' => 'any-night']);

        $this->assertSame($event->id, $this->find($role, 'any-night', '2026-13-45')?->id);
    }

    public function test_a_date_alone_finds_the_schedules_event_that_day(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['timezone' => 'UTC']);
        $event = $this->eventOn($role, '2026-08-10 20:00:00');

        $this->assertSame($event->id, $this->find($role, 'no-such-slug', '2026-08-10')?->id);
        $this->assertNull($this->find($role, 'no-such-slug', '2026-08-09'));
    }
}
