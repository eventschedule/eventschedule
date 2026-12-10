<?php

namespace Tests\Feature\Characterization;

use App\Models\Setting;
use App\Services\Realtime\RealtimeSoFar;
use App\Services\Realtime\RealtimeTracker;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pins the usual week the "So far" card sets the last 7 days against (RealtimeSoFar::periodSeries()),
 * ahead of its becoming a step of its own: the four weeks before this one, each cut at the same
 * clock time, a week before counting began left out rather than read as empty, shown only from two
 * known weeks, with the lowest and highest beside the mean. RealtimeSoFarTest holds the rest.
 */
class RealtimeUsualWeekCharacterizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        // Thursday 2026-11-12, 14:30 in Jerusalem (UTC+2).
        $this->travelTo(CarbonImmutable::parse('2026-11-12 12:30:00', 'UTC'));
        Setting::set('realtime_enabled', '1');
    }

    private function visits(int $days, int $count, string $surface = 'gp'): void
    {
        $at = CarbonImmutable::now('Asia/Jerusalem')->startOfDay()->subDays($days)->utc()->startOfHour();
        $rows = [];
        while ($at->lte(now())) {
            $rows[] = ['hour' => RealtimeTracker::ts($at), 'surface' => $surface, 'page_views' => $count * 2, 'visits' => $count];
            $at = $at->addHour();
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('realtime_hourly')->insert($chunk);
        }
    }

    private function usual(): ?array
    {
        return (new RealtimeSoFar(null, 'Asia/Jerusalem', '7d'))->build()['metrics']['visits']['compare']['usual'];
    }

    public function test_four_known_weeks_give_the_mean_and_the_band(): void
    {
        // Ten visits an hour for sixty days; one of the four weeks holds October 25's 25-hour day.
        $this->visits(60, 10);

        $this->assertSame(['expected' => 1587.5, 'low' => 1585, 'high' => 1595, 'available' => 4], $this->usual());
    }

    public function test_this_week_is_not_one_of_the_four(): void
    {
        // The same, and this week busier (on the app's own pages): the usual week is the weeks before it.
        $this->visits(60, 10);
        $this->visits(6, 5, 'ap');

        $this->assertSame(['expected' => 1587.5, 'low' => 1585, 'high' => 1595, 'available' => 4], $this->usual());
    }

    public function test_weeks_before_counting_began_are_left_out(): void
    {
        // Counting began 20 days ago: the two weeks before are unknown, not quiet. The second week
        // back holds October 25's 25-hour day.
        $this->visits(20, 10);

        $this->assertSame(['expected' => 1590.0, 'low' => 1585, 'high' => 1595, 'available' => 2], $this->usual());
    }

    public function test_one_known_week_is_not_a_usual_week(): void
    {
        $this->visits(16, 10);

        $this->assertNull($this->usual());
    }
}
