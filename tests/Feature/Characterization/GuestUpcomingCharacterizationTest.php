<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Queries\Events\UpcomingEvents;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The guest page's list of coming events (upcomingForGuest()) and the events its month leads with
 * (leadOf(), leadRowsOf()), beyond UpcomingForGuestTest and GuestListRowsTest
 * (docs/REFACTOR_PLAN.md S3.1): what the list leaves out, the two narrowing hooks the graphics and
 * newsletter pass, the series budget's order, the cut to $limit, the per-day cache of series
 * dates, and the lead rows' category, count, order and the series met on the way.
 */
class GuestUpcomingCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function repo(): UpcomingEvents
    {
        return app(UpcomingEvents::class);
    }

    private function at(int $days, int $hour = 20): string
    {
        return Carbon::now('UTC')->addDays($days)->setTime($hour, 0)->format('Y-m-d H:i:s');
    }

    private function oneOff(Role $role, string $name, int $days, array $attrs = []): Event
    {
        return $this->createEvent($role, $attrs + ['name' => $name, 'creator_role_id' => $role->id, 'starts_at' => $this->at($days)]);
    }

    private function series(Role $role, string $name, array $attrs = []): Event
    {
        return $this->createEvent($role, $attrs + [
            'name' => $name, 'creator_role_id' => $role->id,
            'starts_at' => Carbon::now('UTC')->subWeeks(2)->setTime(12, 0)->format('Y-m-d H:i:s'),
            'days_of_week' => '1111111', 'recurring_frequency' => 'weekly',
        ]);
    }

    private function names($rows): array
    {
        return collect($rows)->map(fn ($row) => $row['event']->name)->values()->all();
    }

    public function test_a_cancelled_event_is_left_out_and_each_row_carries_its_poll_count(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $this->oneOff($role, 'On', 2);
        $this->oneOff($role, 'Called Off', 3, ['is_cancelled' => true]);

        $rows = $this->repo()->upcomingForGuest($role);

        $this->assertSame(['On'], $this->names($rows));
        $this->assertSame(0, $rows->first()['event']->polls_count);
    }

    public function test_the_two_narrowing_hooks_apply_to_every_row_and_to_one_offs_alone(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $this->oneOff($role, 'Keep One-off', 2);
        $this->oneOff($role, 'Drop One-off', 3);
        $this->series($role, 'Keep Series');
        $this->series($role, 'Drop Series');

        $narrowed = $this->repo()->upcomingForGuest($role, null, 50, 60, fn ($q) => $q->where('events.name', 'like', 'Keep%'));
        $this->assertEqualsCanonicalizing(['Keep One-off', 'Keep Series'], array_unique($this->names($narrowed)));

        $oneOffsOnly = $this->repo()->upcomingForGuest($role, null, 50, 60, null, null, fn ($q) => $q->where('events.name', 'Keep One-off'));
        $this->assertEqualsCanonicalizing(['Keep One-off', 'Keep Series', 'Drop Series'], array_unique($this->names($oneOffsOnly)));
    }

    public function test_the_list_is_cut_to_the_limit_across_one_offs_and_series(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $this->oneOff($role, 'First', 2);
        $this->oneOff($role, 'Second', 3);
        $this->series($role, 'Daily');

        $this->assertCount(2, $this->repo()->upcomingForGuest($role, null, 2));
    }

    public function test_the_series_budget_goes_to_the_earliest_started_series(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        // Made in start order: the newest rows started last, so the budget is not the newest rows.
        for ($i = 0; $i <= UpcomingEvents::UPCOMING_SERIES_LIMIT + 1; $i++) {
            $this->series($role, 'Series '.$i, [
                'starts_at' => Carbon::now('UTC')->subDays(40 - $i)->setTime(12, 0)->format('Y-m-d H:i:s'),
            ]);
        }

        $names = array_unique($this->names($this->repo()->upcomingForGuest($role, null, 500)));

        $this->assertContains('Series 0', $names);
        $this->assertNotContains('Series '.(UpcomingEvents::UPCOMING_SERIES_LIMIT + 1), $names);
    }

    public function test_a_series_added_or_edited_on_the_same_day_is_seen_at_once(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['timezone' => 'UTC']);
        $first = $this->series($role, 'Daily', ['recurring_frequency' => 'daily']);
        $before = collect($this->repo()->upcomingForGuest($role))->firstWhere('event.id', $first->id)['date'];

        $this->series($role, 'Added');
        $this->assertContains('Added', $this->names($this->repo()->upcomingForGuest($role->fresh())));

        // Edited the same day: the date it was listed under is skipped from now on.
        $this->travel(1)->seconds();
        $first->forceFill(['recurring_exclude_dates' => [$before]])->save();
        $after = collect($this->repo()->upcomingForGuest($role->fresh()))->firstWhere('event.id', $first->id)['date'];
        $this->assertNotSame($before, $after);
    }

    public function test_the_lead_rows_keep_to_the_category_and_the_count_and_are_each_event_once(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'curator');
        foreach (range(1, 5) as $i) {
            $this->oneOff($role, 'Night '.$i, $i, ['category_id' => $i % 2 ? 1 : 2]);
        }

        $upcoming = $this->repo()->upcomingForGuest($role, null, 12);

        $this->assertSame(['Night 1', 'Night 2', 'Night 3'], $this->names($this->repo()->leadRowsOf($upcoming, '', 3, $role->id)));
        $this->assertSame(['Night 1', 'Night 3', 'Night 5'], $this->names($this->repo()->leadRowsOf($upcoming, '1', 3, $role->id)));
        $this->assertSame('Night 2', $this->repo()->leadOf($upcoming, '2')['event']->name);
        $this->assertSame(['Night 1', 'Night 2'], $this->names($this->repo()->leadRowsOf($upcoming, '', 2, $role->id)));
    }

    public function test_a_series_begun_today_joins_the_lead_rows_by_its_next_date_in_time_order(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['timezone' => 'UTC']);
        $this->travelTo(Carbon::now('UTC')->addDay()->setTime(18, 0));

        $this->series($role, 'Morning Class', [
            'starts_at' => Carbon::now('UTC')->subDays(10)->setTime(9, 0)->format('Y-m-d H:i:s'),
            'recurring_frequency' => 'daily',
        ]);
        $this->createEvent($role, ['name' => 'Tonight', 'creator_role_id' => $role->id, 'starts_at' => Carbon::now('UTC')->setTime(21, 0)->format('Y-m-d H:i:s')]);
        $this->createEvent($role, ['name' => 'Early Tomorrow', 'creator_role_id' => $role->id, 'starts_at' => Carbon::now('UTC')->addDay()->setTime(8, 0)->format('Y-m-d H:i:s')]);

        $rows = $this->repo()->leadRowsOf($this->repo()->upcomingForGuest($role->fresh(), null, 12), '', 3, $role->id);

        $this->assertSame(['Tonight', 'Early Tomorrow', 'Morning Class'], $this->names($rows));
        $this->assertSame(Carbon::now('UTC')->addDay()->format('Y-m-d'), $rows[2]['date']);
    }

    public function test_an_event_already_on_leads_only_when_nothing_else_is_to_come(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['timezone' => 'UTC']);
        // A three-day festival that began yesterday, and a show the day after tomorrow.
        $this->oneOff($role, 'Festival', -1, ['duration' => 72]);

        $this->assertSame('Festival', $this->repo()->leadOf($this->repo()->upcomingForGuest($role->fresh(), null, 12))['event']->name);

        $this->oneOff($role, 'Show', 2);
        $upcoming = $this->repo()->upcomingForGuest($role->fresh(), null, 12);

        $this->assertSame(['Festival', 'Show'], $this->names($upcoming));
        $this->assertSame('Show', $this->repo()->leadOf($upcoming)['event']->name);
    }

    public function test_the_lead_is_the_soonest_by_absolute_start_even_when_the_list_puts_it_later(): void
    {
        // Rows are in order of their own local date and time, so on a page listing two time zones
        // the list puts New York's 20:00 first; the lead is the one that starts soonest, Tokyo's.
        // Until 2026-11-30 the lead was the first row not begun (the owner's decision changed it).
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner);
        $york = $this->createRole($owner, 'venue', ['timezone' => 'America/New_York']);
        $tokyo = $this->createRole($owner, 'venue', ['timezone' => 'Asia/Tokyo']);
        $day = Carbon::now('UTC')->addDays(5)->format('Y-m-d');

        // 20:00 in New York is 00:00 UTC the next day; 21:00 in Tokyo is 12:00 UTC the same day.
        $nyc = $this->createEvent($york, ['name' => 'York 20h', 'creator_role_id' => $york->id, 'starts_at' => Carbon::parse($day.' 20:00', 'America/New_York')->utc()->format('Y-m-d H:i:s')]);
        $jp = $this->createEvent($tokyo, ['name' => 'Tokyo 21h', 'creator_role_id' => $tokyo->id, 'starts_at' => Carbon::parse($day.' 21:00', 'Asia/Tokyo')->utc()->format('Y-m-d H:i:s')]);
        foreach ([$nyc, $jp] as $event) {
            $event->roles()->syncWithoutDetaching([$curator->id => ['is_accepted' => true]]);
        }

        $upcoming = $this->repo()->upcomingForGuest($curator->fresh(), null, 12);

        $this->assertSame(['York 20h', 'Tokyo 21h'], $this->names($upcoming));
        $this->assertSame('Tokyo 21h', $this->repo()->leadOf($upcoming)['event']->name);
        // The next cards follow from it, soonest first.
        $this->assertSame(['Tokyo 21h', 'York 20h'], array_map(fn ($row) => $row['event']->name, $this->repo()->leadRowsOf($upcoming)));
    }
}
