<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Queries\Events\EventConstraints;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The where-clauses event queries share, called directly, where the planted breaks of the nets
 * for moving them out of the model found nothing holding them (REFACTOR_PLAN.md P-B). The
 * sitemap window, discovery and password tests hold the rest.
 */
class EventConstraintsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** @return int[] */
    private function ids(callable $constrain): array
    {
        return $constrain(Event::query())->orderBy('id')->pluck('id')->all();
    }

    public function test_an_owned_event_is_not_from_the_curator_it_was_first_listed_on(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $curator = $this->createCurator($owner);
        $owned = $this->createEvent($curator, ['creator_role_id' => $venue->id]);
        $legacy = $this->createEvent($curator, ['creator_role_id' => null]);

        $this->assertSame([$legacy->id], $this->ids(fn ($q) => EventConstraints::constrainFromSchedule($q, $curator->id)));
        $this->assertSame([$owned->id], $this->ids(fn ($q) => EventConstraints::constrainFromSchedule($q, $venue->id)));
    }

    public function test_occurrences_since_a_moment_read_it_in_utc_and_include_it(): void
    {
        $venue = $this->createRole($this->createOwner(), 'venue');
        $atTheCut = $this->createEvent($venue, ['starts_at' => '2026-07-10 23:00:00']);
        $before = $this->createEvent($venue, ['starts_at' => '2026-07-10 22:59:59']);

        $tokyo = Carbon::parse('2026-07-11 08:00:00', 'Asia/Tokyo');
        $this->assertSame([$atTheCut->id], $this->ids(fn ($q) => EventConstraints::constrainToOccurrencesSince($q, $tokyo)));
        $this->assertSame([$atTheCut->id], $this->ids(fn ($q) => EventConstraints::constrainToOccurrencesSince($q, Carbon::parse('2026-07-10 23:00:00', 'UTC'))));
        $this->assertNotContains($before->id, $this->ids(fn ($q) => EventConstraints::constrainToOccurrencesSince($q, $tokyo)));
    }

    public function test_which_events_still_have_an_occurrence(): void
    {
        $venue = $this->createRole($this->createOwner(), 'venue');
        $since = Carbon::parse('2026-07-10 12:00:00', 'UTC');
        $series = fn (array $attributes) => $this->createEvent($venue, $attributes + ['starts_at' => '2026-06-01 21:00:00', 'days_of_week' => '0010000']);

        $expected = [
            'a long event still running' => [$this->createEvent($venue, ['starts_at' => '2026-07-09 12:00:00', 'duration' => 30]), true],
            'a series ending on no date' => [$series(['recurring_end_type' => 'on_date', 'recurring_end_value' => null]), true],
            'a series ending on "0"' => [$series(['recurring_end_type' => 'on_date', 'recurring_end_value' => '0']), true],
            'a series ending today' => [$series(['recurring_end_type' => 'on_date', 'recurring_end_value' => '2026-07-10']), true],
            'a series ending yesterday' => [$series(['recurring_end_type' => 'on_date', 'recurring_end_value' => '2026-07-09']), false],
            'never, with a stale value' => [$series(['recurring_end_type' => 'never', 'recurring_end_value' => '2020-01-01']), true],
            'no days, an empty include list' => [$empty = $series(['days_of_week' => '0000000']), false],
            'monthly ignores the days' => [$series(['days_of_week' => '0000000', 'recurring_frequency' => 'monthly_date']), true],
            'daily, ten from the 1st' => [$series(['starts_at' => '2026-07-01 21:00:00', 'recurring_frequency' => 'daily', 'recurring_end_type' => 'after_events', 'recurring_end_value' => '10']), true],
            'every four weeks, three' => [$series(['starts_at' => '2026-06-05 21:00:00', 'recurring_frequency' => 'every_n_weeks', 'recurring_interval' => 4, 'recurring_end_type' => 'after_events', 'recurring_end_value' => '3']), true],
            'yearly, a hundred thousand' => [$series(['starts_at' => '2000-01-01 21:00:00', 'recurring_frequency' => 'yearly', 'recurring_end_type' => 'after_events', 'recurring_end_value' => '100000']), true],
        ];

        DB::table('events')->where('id', $empty->id)->update(['recurring_include_dates' => '[]']);
        $found = $this->ids(fn ($q) => EventConstraints::constrainToOccurrencesSince($q, $since));
        foreach ($expected as $label => [$event, $in]) {
            $this->assertSame($in, in_array($event->id, $found, true), $label);
        }
    }

    public function test_the_table_must_be_a_name(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Not a table name: events e');

        EventConstraints::constrainToOccurrencesSince(Event::query(), Carbon::now('UTC'), 'events e');
    }
}
