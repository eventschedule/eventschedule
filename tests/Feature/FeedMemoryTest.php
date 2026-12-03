<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Queries\Schedules\ScheduleListColumns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A big curator's iCal feed ran out of memory on production (Sentry, /feed/ical, 2026-11-14 and
 * again on 2026-12-02, after the feed had already been paged). Each event's schedules came back
 * whole, long descriptions included, once per event; and a finished page was freed only when PHP
 * next looked for reference cycles. On this calendar the iCal feed held about 197 MB and the RSS
 * feed 106 MB (256 MB at 1,500 events); with the fixes about 44 MB and 15 MB, and neither grows
 * with the number of events. The ceilings below sit well under the old figures.
 */
class FeedMemoryTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private Role $curator;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = $this->createOwner();
        $long = fn (int $kb) => str_repeat('Lorem ipsum dolor sit amet, consectetur. ', (int) ($kb * 1024 / 42));
        $this->curator = $this->createRole($owner, 'curator', ['description' => $long(30), 'description_html' => '<p>'.$long(30).'</p>']);
        $others = [];
        foreach (['venue', 'venue', 'talent', 'talent', 'talent'] as $type) {
            $others[] = $this->createRole($owner, $type, ['description' => $long(15), 'description_html' => '<p>'.$long(15).'</p>']);
        }

        // 600 events, 50 of them daily series, each on the curator, a venue and a performer.
        $rows = [];
        for ($i = 0; $i < 600; $i++) {
            $rows[] = [
                'user_id' => $owner->id, 'creator_role_id' => $this->curator->id, 'name' => 'Event '.$i,
                'slug' => 'event-'.$i.'-'.strtolower(Str::random(4)),
                'starts_at' => now()->addDays(1 + $i % 300)->setTime(18, 0), 'duration' => 2,
                'description' => $long(2), 'description_html' => '<p>'.$long(2).'</p>',
                'days_of_week' => $i < 50 ? '1111111' : null,
                'is_draft' => false, 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('events')->insert($chunk);
        }
        $links = [];
        foreach (DB::table('events')->pluck('id') as $k => $id) {
            $links[] = ['event_id' => $id, 'role_id' => $this->curator->id, 'is_accepted' => true];
            $links[] = ['event_id' => $id, 'role_id' => $others[$k % 2]->id, 'is_accepted' => true];
            $links[] = ['event_id' => $id, 'role_id' => $others[2 + $k % 3]->id, 'is_accepted' => true];
        }
        foreach (array_chunk($links, 600) as $chunk) {
            DB::table('event_role')->insert($chunk);
        }
    }

    public function test_a_big_curators_ical_feed_fits_in_memory(): void
    {
        [$response, $megabytes] = $this->measure(route('feed.ical', ['subdomain' => $this->curator->subdomain]));

        $response->assertOk();
        // Every one-off event, and the series written out by date.
        $this->assertSame(550, preg_match_all('/^UID:event-\d+@/m', $response->getContent()));
        $this->assertGreaterThan(0, preg_match_all('/^UID:event-\d+-\d{4}-\d{2}-\d{2}@/m', $response->getContent()));
        $this->assertLessThan(80, $megabytes, sprintf('the iCal feed held %.1f MB', $megabytes));
    }

    public function test_a_big_curators_rss_feed_fits_in_memory(): void
    {
        [$response, $megabytes] = $this->measure(route('feed.rss', ['subdomain' => $this->curator->subdomain]));

        $response->assertOk();
        $this->assertSame(50, substr_count($response->getContent(), '<item>'));
        $this->assertLessThan(40, $megabytes, sprintf('the RSS feed held %.1f MB', $megabytes));
    }

    public function test_the_columns_left_out_exist_and_the_ones_a_feed_reads_do_not_go(): void
    {
        $columns = Schema::getColumnListing('roles');

        // A column renamed or dropped would quietly stop being left out.
        $this->assertSame([], array_values(array_diff(ScheduleListColumns::LEFT_OUT, $columns)));

        $kept = array_map(fn ($column) => substr($column, strlen('roles.')), ScheduleListColumns::select());
        foreach (['id', 'name', 'subdomain', 'type', 'timezone', 'user_id', 'email_verified_at', 'phone_verified_at', 'address1', 'city', 'profile_image_url', 'custom_domain'] as $needed) {
            $this->assertContains($needed, $kept);
        }
    }

    /** @return array{0: TestResponse, 1: float} */
    private function measure(string $url): array
    {
        DB::disableQueryLog();
        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_usage();

        $response = $this->get($url);

        return [$response, (memory_get_peak_usage() - $before) / 1048576];
    }
}
