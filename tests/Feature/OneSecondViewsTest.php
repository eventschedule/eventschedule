<?php

namespace Tests\Feature;

use App\Models\AnalyticsDaily;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Analytics\GuestViewBeacon;
use App\Services\Analytics\OneSecondViews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Finder\Finder;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\ReportsGuestViews;
use Tests\TestCase;

/**
 * The measurement of January 2027 (App\Services\Analytics\OneSecondViews): how many more views a
 * rule of one second would count. Goes when it does.
 */
class OneSecondViewsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use ReportsGuestViews;

    private const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1';

    private const BROWSER = ['User-Agent' => self::PHONE, 'Accept-Language' => 'en-GB,en;q=0.9', 'Accept' => 'text/html,application/xhtml+xml'];

    private Role $role;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-05 12:00:00');
        config(['app.is_nexus' => true]);
        $this->role = $this->createRole($this->createOwner(), 'venue');
        $this->event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
    }

    private function page(): TestResponse
    {
        return $this->get($this->event->fresh()->getGuestUrl($this->role->subdomain), self::BROWSER)->assertOk();
    }

    /** What the page's second script posts after one second: the context alone. */
    private function openForOneSecond(?array $context = null, array $server = [], string $ip = '203.0.113.60'): TestResponse
    {
        return $this->call('POST', '/api/guest-view-one-second', [], [], [], $server + [
            'HTTP_USER_AGENT' => self::PHONE, 'HTTP_ACCEPT' => '*/*', 'HTTP_ACCEPT_LANGUAGE' => 'en-GB,en;q=0.9',
            'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_CF_CONNECTING_IP' => $ip, 'REMOTE_ADDR' => $ip,
        ], json_encode(['c' => $context ?? GuestViewBeacon::context($this->role, $this->event)]));
    }

    private function atOneSecond(string $column = 'mobile_views'): int
    {
        return (int) DB::table('one_second_views_daily')->where('role_id', $this->role->id)->sum($column);
    }

    private function counted(): int
    {
        return (int) AnalyticsDaily::where('role_id', $this->role->id)->sum('mobile_views');
    }

    public function test_a_page_left_before_five_seconds_is_in_the_measurement_and_is_no_view(): void
    {
        $this->openForOneSecond()->assertNoContent();

        $this->assertSame([1, 0], [$this->atOneSecond(), $this->counted()]);
        $this->assertSame(0, DB::table('analytics_events_daily')->count() + DB::table('analytics_referrers_daily')->count());
        $this->assertNull(GuestViewBeacon::countedSince());
    }

    /** What owners are shown is the same with the measurement as without it, the day's limit included. */
    public function test_the_real_count_is_what_it_was(): void
    {
        $count = function (bool $measured): array {
            config(['app.is_nexus' => $measured]);
            AnalyticsDaily::query()->delete();
            Cache::flush();

            for ($i = 0; $i < 12; $i++) {
                $page = $this->page();
                $this->openForOneSecond();
                $this->reportGuestView($page, server: ['HTTP_USER_AGENT' => self::PHONE]);
            }

            return [$this->counted(), (int) DB::table('analytics_events_daily')->sum('mobile_views')];
        };

        $without = $count(false);
        $this->assertSame([10, 3], $without);
        $this->assertSame(0, $this->atOneSecond());

        DB::table('analytics_events_daily')->delete();
        $this->assertSame($without, $count(true));
        $this->assertSame(10, $this->atOneSecond(), 'the same ten a day for one visitor, or the two do not compare');
    }

    public function test_it_passes_the_filters_a_view_passes(): void
    {
        $context = GuestViewBeacon::context($this->role, $this->event);

        $this->openForOneSecond(server: ['HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)']);
        $this->openForOneSecond(server: ['HTTP_ACCEPT_LANGUAGE' => '']);
        $this->openForOneSecond(server: ['HTTP_SEC_FETCH_SITE' => 'cross-site']);
        $this->openForOneSecond(['sig' => ''] + $context);
        $this->openForOneSecond([])->assertNoContent();
        $this->call('POST', '/api/guest-view-one-second', content: 'text')->assertStatus(422);
        $this->call('POST', '/api/guest-view-one-second', content: json_encode(['c' => $context, 'x' => str_repeat('a', 9000)]))->assertStatus(422);
        $this->assertSame(0, DB::table('one_second_views_daily')->count());

        $this->openForOneSecond(server: ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/140.0 Safari/537.36']);
        $this->assertSame([1, 0], [$this->atOneSecond('desktop_views'), $this->atOneSecond()]);
    }

    public function test_the_page_carries_it_only_where_its_view_counts_and_only_while_it_runs(): void
    {
        $this->assertStringContainsString('guest-view-one-second', $this->page()->getContent());

        $this->actingAs($this->role->user);
        $this->assertStringNotContainsString('guest-view-one-second', $this->page()->getContent(), 'its own team');
        $this->actingAs(User::factory()->create());

        config(['app.is_nexus' => false]);
        $this->assertStringNotContainsString('guest-view-one-second', $this->page()->getContent(), 'an install of somebody else');

        config(['app.is_nexus' => true]);
        $this->travelTo(OneSecondViews::UNTIL.' 23:00:00');
        $this->assertStringContainsString('guest-view-one-second', $this->page()->getContent());
        $this->travel(2)->hours();
        $this->assertStringNotContainsString('guest-view-one-second', $this->page()->getContent());
        $this->openForOneSecond()->assertNoContent();
        $this->assertSame(0, DB::table('one_second_views_daily')->count());
    }

    /** A registration link opened straight away is a view under either rule (RegistrationLinkViewTest). */
    public function test_a_view_no_page_reports_counts_on_both_sides(): void
    {
        config(['app.hosted' => false]);
        $this->role->update(['direct_registration' => true]);
        $this->event->update(['registration_url' => 'https://tickets.example.org/e/44']);

        // call(), because get() takes the slash off.
        $this->call('GET', $this->guestEventUrl($this->role->fresh(), $this->event->fresh()).'/?ref=flyer', server: [
            'HTTP_USER_AGENT' => self::PHONE, 'HTTP_ACCEPT' => 'text/html', 'HTTP_ACCEPT_LANGUAGE' => 'en-GB,en;q=0.9', 'REMOTE_ADDR' => '203.0.113.60',
        ])->assertRedirect('https://tickets.example.org/e/44');

        $this->assertSame([1, 1], [$this->atOneSecond(), $this->counted()]);
    }

    /** A day's totals for a schedule, and not a column that could hold more. */
    public function test_it_keeps_totals_and_nobody_reads_them(): void
    {
        $this->assertEqualsCanonicalizing(
            ['role_id', 'date', 'desktop_views', 'mobile_views', 'tablet_views', 'unknown_views'],
            Schema::getColumnListing('one_second_views_daily')
        );

        $naming = collect(Finder::create()->files()->in([app_path(), resource_path(), base_path('routes')])->contains('/one_second_view|OneSecondView|guest-view-one-second/'))
            ->map(fn ($file) => str_replace(base_path().'/', '', $file->getRealPath()))->values()->all();

        $this->assertEqualsCanonicalizing([
            'app/Console/Commands/PrunePersonalData.php',
            'app/Http/Controllers/OneSecondViewController.php',
            'app/Http/Controllers/RoleGuestController.php',
            'app/Providers/AppServiceProvider.php',
            'app/Services/Analytics/OneSecondViews.php',
            'resources/views/layouts/app.blade.php',
            'resources/views/partials/guest-view-one-second.blade.php',
            'routes/api.php',
        ], $naming, 'what has to go with it, and no page, export or figure an owner sees');
    }

    public function test_it_is_forgotten_by_the_daily_pruning(): void
    {
        $this->openForOneSecond();
        $this->travel(OneSecondViews::KEEP_DAYS)->days();
        $this->artisan('app:prune-personal-data')->assertSuccessful();
        $this->assertSame(1, $this->atOneSecond());

        $this->travel(1)->days();
        $this->artisan('app:prune-personal-data')->assertSuccessful();
        $this->assertSame(0, $this->atOneSecond());
    }

    public function test_it_has_a_budget_of_its_own(): void
    {
        $this->assertContains('throttle:one_second_view', Route::getRoutes()->getByName('guest_view.one_second')->gatherMiddleware());
    }

    public function test_the_result_compares_whole_days_of_real_schedules(): void
    {
        $demo = $this->createRole($this->createOwner(), 'venue', ['subdomain' => 'demo-hall']);
        $day = fn (Role $role, string $date, array $one, array $five) => [
            DB::table('one_second_views_daily')->insert(['role_id' => $role->id, 'date' => $date] + $one),
            AnalyticsDaily::insert(['role_id' => $role->id, 'date' => $date] + $five),
        ];

        $this->assertNull(OneSecondViews::result(), 'nothing yet');

        $day($this->role, '2027-01-05', ['mobile_views' => 1], ['mobile_views' => 90]);
        $day($this->role, '2027-01-06', ['mobile_views' => 66, 'desktop_views' => 44], ['mobile_views' => 60, 'desktop_views' => 40]);
        $day($this->role, '2027-01-07', ['mobile_views' => 110], ['mobile_views' => 100]);
        $day($demo, '2027-01-06', ['mobile_views' => 5], ['mobile_views' => 500]);
        $day($this->role, '2027-01-08', ['mobile_views' => 1], ['mobile_views' => 1]);
        $this->travelTo('2027-01-08 09:00:00');

        $result = OneSecondViews::result();

        $this->assertSame(['2027-01-06', '2027-01-07', 200, 220, 10.0],
            [$result['from'], $result['to'], $result['at_five_seconds'], $result['at_one_second'], $result['extra_percent']]);
        $this->assertSame(['at_five_seconds' => 40, 'at_one_second' => 44, 'extra_percent' => 10.0], $result['devices']['desktop']);
        $this->assertSame(['2027-01-06' => 10.0, '2027-01-07' => 10.0], $result['days']);
        $this->assertSame(100.0, $result['ten_schedules_share_of_extra']);
    }
}
