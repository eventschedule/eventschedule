<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * /analytics ran out of memory for a schedule with tens of thousands of upcoming events (512 MB,
 * a 45k-event curator on a copy of production, 2026-12): the event picker loaded every event of
 * the window whole, each with its creator and every schedule it is on (descriptions and all),
 * and printed them all into a dropdown nobody could scroll anyway; Top events beside it loaded
 * them all again to read their ids. Here, 1,200 events loaded 2,401 models and held 148 MB. The
 * picker now lists the first AnalyticsService::PICKER_LIMIT in the order it always had and says
 * how many there are, and Top events asks with a subquery, so what the page loads stops growing
 * with the schedule.
 */
class AnalyticsPickerScaleTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const EVENTS = 1200;

    private User $owner;

    private Role $curator;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-09-01 12:00:00', 'UTC'));

        $this->owner = $this->createOwner();
        $long = str_repeat('Lorem ipsum dolor sit amet, consectetur. ', 300);
        $this->curator = $this->createRole($this->owner, 'curator', ['description' => $long, 'description_html' => '<p>'.$long.'</p>']);
        $venue = $this->createRole($this->owner, 'venue');

        // One a day from tomorrow, each on the curator that made it and on a venue, as a feed
        // fills a big curator. Inserted in bulk: the point is the count, not the fixture.
        $rows = [];
        for ($i = 0; $i < self::EVENTS; $i++) {
            $rows[] = [
                'user_id' => $this->owner->id, 'creator_role_id' => $this->curator->id, 'name' => 'Show '.$i,
                'slug' => 'show-'.$i.'-'.strtolower(Str::random(4)),
                'starts_at' => now()->addDays(1 + $i)->setTime(18, 0), 'duration' => 2,
                'is_draft' => false, 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        foreach (array_chunk($rows, 400) as $chunk) {
            DB::table('events')->insert($chunk);
        }
        $links = [];
        foreach (DB::table('events')->pluck('id') as $id) {
            $links[] = ['event_id' => $id, 'role_id' => $this->curator->id, 'is_accepted' => true];
            $links[] = ['event_id' => $id, 'role_id' => $venue->id, 'is_accepted' => true];
        }
        foreach (array_chunk($links, 800) as $chunk) {
            DB::table('event_role')->insert($chunk);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_picker_of_a_big_schedule_loads_a_bounded_number_of_events(): void
    {
        $loaded = 0;
        Event::retrieved(function () use (&$loaded) {
            $loaded++;
        });
        DB::disableQueryLog();
        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_usage();

        $response = $this->actingAs($this->owner)
            ->get(route('analytics', ['role_id' => UrlUtils::encodeId($this->curator->id)]));
        $megabytes = (memory_get_peak_usage() - $before) / 1048576;

        $response->assertOk();
        $this->assertLessThanOrEqual(AnalyticsService::PICKER_LIMIT + 5, $loaded, "the page loaded {$loaded} events");
        // 148 MB here before (and 90 MB at the limit with the schedules eager loaded per event);
        // about 20 MB with each schedule loaded once.
        $this->assertLessThan(50, $megabytes, sprintf('the page held %.1f MB', $megabytes));

        // The soonest ones, in the order the picker always had, and the page says what it left out.
        $events = $response->viewData('events');
        $this->assertCount(AnalyticsService::PICKER_LIMIT, $events);
        $this->assertSame('Show 0', $events->first()['name']);
        $this->assertSame('Show '.(AnalyticsService::PICKER_LIMIT - 1), $events->last()['name']);
        $response->assertViewHas('eventsTotal', self::EVENTS);
        $response->assertSeeText(__('messages.showing_entries', [
            'shown' => number_format(AnalyticsService::PICKER_LIMIT),
            'total' => number_format(self::EVENTS),
        ]));
    }

    public function test_a_schedule_under_the_limit_lists_every_event_and_says_nothing_more(): void
    {
        DB::table('events')->where('name', 'like', 'Show 1%')->delete();
        $left = Event::count();
        $this->assertLessThan(AnalyticsService::PICKER_LIMIT, $left);

        $response = $this->actingAs($this->owner)
            ->get(route('analytics', ['role_id' => UrlUtils::encodeId($this->curator->id)]));

        $response->assertOk();
        $this->assertCount($left, $response->viewData('events'));
        $response->assertViewHas('eventsTotal', $left);
        $response->assertDontSeeText(__('messages.showing_entries', ['shown' => number_format($left), 'total' => number_format($left)]));
    }
}
