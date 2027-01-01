<?php

namespace Tests\Feature;

use App\Models\AnalyticsDaily;
use App\Models\AnalyticsEventsDaily;
use App\Models\AnalyticsReferrersDaily;
use App\Models\AnalyticsUtmDaily;
use App\Models\Event;
use App\Models\Role;
use App\Models\Setting;
use App\Services\Analytics\AnalyticsService;
use App\Services\Analytics\GuestViewBeacon;
use App\Services\Dashboard\HomeDashboard;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\ReportsGuestViews;
use Tests\TestCase;

/**
 * A guest page's view counts when a browser says the page is open (GuestViewBeacon), never as the
 * page is sent: a scraper that sends a browser's headers downloaded the page and was a visitor.
 */
class GuestViewBeaconTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use ReportsGuestViews;

    private const BROWSER = [
        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36',
        'Accept-Language' => 'en-US,en;q=0.9',
        'Accept' => 'text/html,application/xhtml+xml',
    ];

    private Role $role;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->role = $this->createRole($this->createOwner(), 'venue');
        $this->event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
    }

    private function views(): int
    {
        return (int) AnalyticsDaily::where('role_id', $this->role->id)->sum(DB::raw('desktop_views + mobile_views + tablet_views + unknown_views'));
    }

    private function eventPage()
    {
        return $this->get($this->event->fresh()->getGuestUrl($this->role->subdomain), self::BROWSER)->assertOk();
    }

    public function test_downloading_a_page_counts_nothing_and_opening_it_counts_one_view(): void
    {
        $page = $this->eventPage();
        $this->assertSame(0, $this->views(), 'a page that was only downloaded');

        $this->reportGuestView($page)->assertNoContent();

        $this->assertSame(1, $this->views());
        $this->assertSame(1, (int) AnalyticsEventsDaily::where('event_id', $this->event->id)->sum('desktop_views'));

        $this->reportGuestView($this->get('/'.$this->role->subdomain, self::BROWSER)->assertOk());
        $this->assertSame(2, $this->views(), 'the schedule page');
        $this->assertSame(1, (int) AnalyticsEventsDaily::where('event_id', $this->event->id)->sum('desktop_views'));
    }

    public function test_the_view_is_filed_under_the_address_the_page_was_opened_from(): void
    {
        $this->reportGuestView($this->eventPage(), with: [
            'r' => 'https://www.google.com/',
            'q' => ['utm_source' => 'poster', 'utm_campaign' => ['not', 'text'], 'other' => 'x'],
        ]);

        $this->assertSame(1, AnalyticsReferrersDaily::where('role_id', $this->role->id)->where('source', 'search')->count());
        $this->assertSame(['poster'], AnalyticsUtmDaily::where('role_id', $this->role->id)->pluck('param_value')->all());

        $this->reportGuestView($this->eventPage(), '203.0.113.61', ['q' => ['promo' => 'EARLY']]);
        $this->assertSame(1, AnalyticsReferrersDaily::where('role_id', $this->role->id)->where('source', 'promo')->count());
    }

    public function test_its_own_team_is_given_nothing_to_report(): void
    {
        $this->actingAs($this->role->user);

        $this->assertNull($this->guestViewContext($this->eventPage()));
    }

    /** The signature is what keeps a script from raising a schedule's numbers without its page. */
    public function test_a_post_that_no_page_here_made_counts_nothing(): void
    {
        $other = $this->createRole($this->createOwner(), 'venue');
        $context = GuestViewBeacon::context($this->role, $this->event);

        foreach ([
            'another schedule' => ['r' => (string) UrlUtils::encodeId($other->id)] + $context,
            'another source' => ['s' => 'embed'] + $context,
            'no signature' => ['sig' => ''] + $context,
            'a list for a signature' => ['sig' => []] + $context,
            'a list for a schedule' => ['r' => []] + $context,
            'a time that is no number' => ['t' => 'now'] + $context,
            'nothing' => [],
        ] as $what => $posted) {
            $this->assertNull(GuestViewBeacon::read($posted), $what);
            $this->postGuestView(['c' => $posted])->assertNoContent();
        }

        $this->postGuestView('text')->assertStatus(422);
        $this->postGuestView(['c' => $context, 'r' => str_repeat('a', 9000)])->assertStatus(422);
        $this->postGuestView(['c' => $context], server: ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertNoContent();
        $this->postGuestView(['c' => $context], server: ['HTTP_USER_AGENT' => 'python-requests/2.32'])->assertNoContent();
        $this->assertSame(0, AnalyticsDaily::count());

        $this->travel(2)->days();
        $this->assertNull(GuestViewBeacon::read($context), 'a page from the day before yesterday');
    }

    public function test_a_schedule_or_an_event_that_is_gone_counts_nothing(): void
    {
        $context = GuestViewBeacon::context($this->role, $this->event);
        $this->assertNotNull(GuestViewBeacon::read($context));

        $this->event->delete();
        $this->assertNull(GuestViewBeacon::read($context));

        $context = GuestViewBeacon::context($this->role, null);
        $this->assertNotNull(GuestViewBeacon::read($context));
        Role::whereKey($this->role->id)->update(['is_deleted' => true]);
        $this->assertNull(GuestViewBeacon::read($context));
    }

    /**
     * Views counted the old way and the new are not one trend: no percentage until both windows
     * are counted the new way, and the page says when it changed.
     */
    public function test_views_counted_two_ways_are_not_compared(): void
    {
        $owner = $this->role->user;
        $ids = collect([$this->role->id]);
        AnalyticsDaily::create(['role_id' => $this->role->id, 'date' => now()->subDays(40)->toDateString(), 'desktop_views' => 500]);

        $change = fn () => [
            app(AnalyticsService::class)->getPeriodComparison($owner, 'last_30_days', now()->subDays(29)->startOfDay(), now()->endOfDay(), $this->role->id)['percentage_change'],
            (new HomeDashboard)->views($ids, 30)['change'],
        ];
        $this->assertSame([-100.0, -100.0], $change());

        $this->reportGuestView($this->eventPage());

        $this->assertSame(now()->toDateString(), GuestViewBeacon::countedSince());
        $this->assertSame([null, null], $change());
        $this->actingAs($owner)->get(route('analytics', ['range' => 'last_30_days']))->assertOk()->assertSee('data-views-counted-since', false);

        // A schedule made after the change has one kind of view, and nothing to be told.
        $this->travel(5)->days();
        $new = $this->createRole($owner, 'venue');
        AnalyticsDaily::create(['role_id' => $new->id, 'date' => now()->toDateString(), 'desktop_views' => 3]);
        $this->assertFalse(GuestViewBeacon::mixedFrom(now()->subDays(59), collect([$new->id])));
        $this->assertTrue(GuestViewBeacon::mixedFrom(now()->subDays(59), $ids));

        // The day is written once, whatever a request that could not read the settings makes of it.
        $since = GuestViewBeacon::countedSince();
        Setting::setOnce('guest_views_confirmed_since', now()->toDateString());
        $this->assertSame($since, GuestViewBeacon::countedSince());

        $this->travel(61)->days();
        $this->assertNotNull($change()[0], 'both windows are counted the new way');
        $this->actingAs($owner)->get(route('analytics', ['range' => 'last_30_days']))->assertOk()->assertDontSee('data-views-counted-since', false);
    }

    /** A lower number read as fewer visitors is what the notice is there to prevent, in every language. */
    public function test_the_notice_says_what_changed_and_what_the_drop_does_not_mean(): void
    {
        $this->travelTo('2026-12-28 12:00:00');
        AnalyticsDaily::create(['role_id' => $this->role->id, 'date' => '2026-12-20', 'desktop_views' => 500]);
        $this->reportGuestView($this->eventPage());

        $this->actingAs($this->role->user)->get(route('analytics', ['range' => 'last_30_days']))->assertOk()->assertSee(
            'We changed how page views are counted on Dec 28, 2026. A view now counts when someone keeps the page on screen for five seconds, or taps, clicks, types or scrolls. Before that, many automated visits were counted too, so newer numbers are lower. The drop on that date does not by itself mean fewer people are visiting.'
        );

        foreach (array_keys(config('app.supported_languages')) as $language) {
            $notice = trans('messages.views_counted_since', [], $language);

            $this->assertSame(1, substr_count($notice, ':date'), $language);
            $this->assertSame(4, preg_match_all('/\.(?=\s|$)/u', $notice), "{$language}: all four sentences");
            $this->assertSame($language === 'en', str_contains($notice, 'We changed'), $language);
        }
    }

    public function test_an_install_with_nothing_counted_before_has_nothing_to_explain(): void
    {
        $this->reportGuestView($this->eventPage());

        $this->assertNull(GuestViewBeacon::countedSince());
        $this->assertFalse(GuestViewBeacon::mixedFrom(now()->subYear(), collect([$this->role->id])));
        $this->travel(1)->days();
        $this->reportGuestView($this->eventPage());
        $this->assertNull(GuestViewBeacon::countedSince(), 'decided once');
    }

    public function test_the_beacon_has_a_budget_of_its_own_per_real_visitor_address(): void
    {
        $this->assertContains('throttle:guest_view', Route::getRoutes()->getByName('guest_view.beacon')->gatherMiddleware());
        $limiter = RateLimiter::limiter('guest_view');
        $key = fn (string $ip) => $limiter(Request::create('/api/guest-view', 'POST', server: ['REMOTE_ADDR' => $ip]))->key;

        config(['app.hosted' => false]);
        $this->assertNotSame($key('203.0.113.9'), $key('203.0.113.10'));
        $this->assertStringNotContainsString('203.0.113.9', $key('203.0.113.9'));
    }
}
