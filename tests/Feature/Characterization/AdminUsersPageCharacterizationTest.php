<?php

namespace Tests\Feature\Characterization;

use App\Models\AnalyticsEventsDaily;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Demo\DemoService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Characterization\Concerns\AdminReportGolden;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The platform admin's users page (/admin/users), held before its reads move to a page view-model
 * (lane 14h): the counts of accounts in and before the window, by sign-up method and for
 * organizers, the newsletter and attribution figures, the referrers, both pagers, the funnel, and
 * the trend series (App\Queries\Admin\PlatformTrends::series(), daily and monthly), with the demo
 * account, unverified accounts and the demo's schedules and events left out.
 * A golden master: see AdminReportGolden.
 *
 * Three changes it cannot see, because they change nothing: the onboarding queue's column list
 * (withCount() has already selected users.*, and the builder reads a column list only when nothing
 * is selected yet), the trend labels' fallback to the bare period (Carbon parses every '%Y-%m-%d'
 * and '%Y-%m' period, and a weekly one is labelled before it is parsed), and the weekly label's
 * week number (no range the page offers is weekly: a window starts at midnight and ends now, so
 * 30 days is 30 and a part, daily, and 90 days is 90 and a part, monthly).
 */
class AdminUsersPageCharacterizationTest extends TestCase
{
    use AdminReportGolden;
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['app.hosted' => true, 'app.is_nexus' => true]);
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));
        $this->goldenVolatile[] = 'referral_code';
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_users_page_shows_what_it_did(): void
    {
        $admin = $this->goldenAdmin();
        DB::table('users')->where('id', $admin->id)->update(['created_at' => '2024-01-01 00:00:00']);

        $person = function (string $name, string $at, array $attrs = []): User {
            $user = User::factory()->create($attrs + ['name' => $name, 'email' => strtolower(str_replace(' ', '.', $name)).'@gmail.com', 'email_verified_at' => $at]);
            // Touched since: a series grouped on updated_at instead of created_at would show it.
            DB::table('users')->where('id', $user->id)->update(['created_at' => $at, 'updated_at' => '2026-12-02 14:00:00']);

            return $user->fresh();
        };

        $ada = $person('Ada Email', '2026-12-01 10:00:00', ['utm_source' => 'reddit', 'utm_medium' => 'social', 'utm_campaign' => 'launch', 'utm_content' => 'post', 'utm_term' => 'events', 'referrer_url' => 'https://www.reddit.com/r/events?y=1', 'landing_page' => '/pricing']);
        $ben = $person('Ben Google', '2026-11-28 09:00:00', ['password' => null, 'google_oauth_id' => 'g-2', 'signup_intent' => 'organizer', 'utm_source' => 'google', 'referrer_url' => 'http://google.com/search?q=x']);
        $cy = $person('Cy Hybrid', '2026-11-20 08:00:00', ['google_oauth_id' => 'g-3', 'signup_intent' => 'buyer', 'admin_newsletter_unsubscribed_at' => '2026-11-21 00:00:00', 'utm_source' => 'reddit', 'utm_medium' => 'social', 'utm_campaign' => 'launch']);
        $person('Di Buyer', '2026-11-10 07:00:00', ['signup_intent' => 'follower', 'referrer_url' => 'https://www.reddit.com/']);
        $ed = $person('Ed Prev', '2026-10-20 06:00:00', ['signup_intent' => 'organizer', 'utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => 'fall']);
        $person('Flo Old', '2026-08-15 05:00:00', ['password' => null, 'google_oauth_id' => 'g-6', 'utm_source' => 'reddit', 'referrer_url' => 'https://news.ycombinator.com/item?id=1']);
        $person('Gus Unverified', '2026-11-25 04:00:00', ['email_verified_at' => null, 'utm_source' => 'reddit', 'referrer_url' => 'https://www.reddit.com/']);
        // The demo account: verified, hybrid, unsubscribed, attributed, in the window; left out of every figure.
        $demoUser = User::factory()->create(['name' => 'Demo', 'email' => DemoService::DEMO_EMAIL, 'utm_source' => 'reddit', 'utm_campaign' => 'launch', 'utm_medium' => 'social',
            'referrer_url' => 'https://www.reddit.com/', 'google_oauth_id' => 'g-demo', 'admin_newsletter_unsubscribed_at' => '2026-11-27 00:00:00']);
        DB::table('users')->where('id', $demoUser->id)->update(['created_at' => '2026-11-26 03:00:00']);
        $hal = $person('Hal Hybrid Org', '2026-11-29 02:00:00', ['google_oauth_id' => 'g-9', 'signup_intent' => 'organizer', 'referrer_url' => '']);
        $person('Ivy Blocked', '2026-11-15 01:00:00', ['blocked_at' => '2026-11-16 00:00:00', 'signup_intent' => 'subscriber']);
        // Two more in the window before: three there with Ed.
        $person('Kim Prev', '2026-10-05 06:00:00', ['signup_intent' => 'organizer']);
        $person('Lou Prev', '2026-10-10 06:00:00', ['referrer_url' => 'https://example.org?ref=1']);
        $person('Jo Phone', '2026-11-27 12:00:00', ['password' => null, 'signup_intent' => 'organizer', 'schedule_form_viewed_at' => '2026-11-27 12:05:00', 'event_form_viewed_at' => '2026-11-27 12:10:00']);
        for ($i = 1; $i <= 20; $i++) {
            $person(sprintf('Filler %02d', $i), Carbon::parse('2026-11-03 00:00:00')->addHours($i * 7)->format('Y-m-d H:i:s'), ['signup_intent' => $i % 3 ? 'organizer' : null, 'utm_source' => $i % 4 ? null : 'src'.($i % 3)]);
        }
        // One more in the last 30 days and not the last 7: 28 against 3 before, so the change is
        // 833.3 percent and its rounding shows.
        $person('Mo Mid', '2026-11-18 10:00:00', ['signup_intent' => 'buyer']);

        // Schedules and events for the trends and the onboarding queue.
        $schedule = function (User $owner, string $subdomain, string $at, array $attrs = []): Role {
            $role = $this->createRole($owner, 'talent', ['subdomain' => $subdomain, 'name' => ucfirst($subdomain)] + $attrs);
            DB::table('roles')->where('id', $role->id)->update(['created_at' => $at]);

            return $role->fresh();
        };
        $alpha = $schedule($ada, 'alpha', '2026-11-30 10:00:00');
        $schedule($ben, 'bravo', '2026-11-29 10:00:00', ['email_verified_at' => null]);
        $schedule($ben, 'charlie', '2026-11-12 10:00:00', ['email_verified_at' => null, 'phone_verified_at' => '2026-11-12 11:00:00', 'phone' => '+15555550100']);
        $demo = $schedule($ed, 'demo-zone', '2026-11-12 10:00:00');
        $realDemo = $schedule($hal, DemoService::DEMO_ROLE_SUBDOMAIN, '2026-11-13 10:00:00');
        $schedule($ed, 'oldie', '2026-07-01 10:00:00');
        $eur = $schedule($hal, 'euro', '2026-10-05 10:00:00');
        // A verified schedule nobody owns counts in no trend.
        $orphan = $schedule($ed, 'orphan', '2026-11-14 10:00:00');
        DB::table('roles')->where('id', $orphan->id)->update(['user_id' => null]);

        $event = function (Role $on, string $name, string $at, array $attrs = []): Event {
            $event = $this->createEvent($on, ['name' => $name, 'slug' => $name] + $attrs);
            DB::table('events')->where('id', $event->id)->update(['created_at' => $at]);

            return $event->fresh();
        };
        $first = $event($alpha, 'first', '2026-11-30 11:00:00');
        $event($alpha, 'second', '2026-11-05 11:00:00');
        $event($alpha, 'old', '2026-10-01 11:00:00');
        $demoEvent = $event($demo, 'demo-show', '2026-11-20 11:00:00');
        $euroEvent = $event($eur, 'euro-show', '2026-11-21 11:00:00', ['ticket_currency_code' => 'EUR']);
        $blankCurrency = $event($alpha, 'blank-currency', '2026-11-22 11:00:00');
        DB::table('events')->where('id', $blankCurrency->id)->update(['ticket_currency_code' => '']);
        // Ada's event on the demo schedule (the one demo content is known by: its subdomain): her
        // onboarding row counts her events but this one.
        $event($realDemo, 'ada-on-demo', '2026-11-23 11:00:00', ['user_id' => $ada->id]);

        foreach ([[$first, '2026-11-30', 12.5], [$first, '2026-10-30', 7.25], [$demoEvent, '2026-11-20', 100], [$euroEvent, '2026-11-21', 40], [$first, '2026-08-01', 3], [$blankCurrency, '2026-11-22', 6.5], [$first, '2026-12-02', 2.25]] as [$on, $date, $revenue]) {
            AnalyticsEventsDaily::create(['event_id' => $on->id, 'date' => $date, 'revenue' => $revenue, 'sales_count' => 1]);
        }

        // Who was active, as ActiveDays records it: one this week, one only this month.
        DB::table('user_active_days')->insert([['user_id' => $ada->id, 'date' => '2026-11-15', 'counted' => true], ['user_id' => $ben->id, 'date' => '2026-11-29', 'counted' => true]]);

        $this->goldenLabel(['users', 'roles', 'events']);

        foreach ([null, 'last_7_days', 'last_90_days', 'all', 'last_30_days&page=2', 'last_30_days&onboarding_page=2'] as $range) {
            $url = '/admin/users'.($range ? '?range='.$range : '');
            $this->goldenRecordResponse($url, $this->goldenGet($admin, $url));
        }
        $this->goldenRecordResponse('/admin/users as a member', $this->goldenGet($cy, '/admin/users'));

        $this->goldenAssert('admin_users_page.json');
    }
}
