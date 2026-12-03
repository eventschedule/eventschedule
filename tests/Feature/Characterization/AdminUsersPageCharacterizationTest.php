<?php

namespace Tests\Feature\Characterization;

use App\Models\AnalyticsEventsDaily;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\DemoService;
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
 * the trend series (AdminReportPeriods::getTrendData(), daily, weekly and monthly), with the demo
 * account, unverified accounts and the demo's schedules and events left out.
 * A golden master: see AdminReportGolden.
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
            $user = User::factory()->create(['name' => $name, 'email' => strtolower(str_replace(' ', '.', $name)).'@gmail.com', 'email_verified_at' => $at] + $attrs);
            DB::table('users')->where('id', $user->id)->update(['created_at' => $at, 'updated_at' => $at]);

            return $user->fresh();
        };

        $ada = $person('Ada Email', '2026-12-01 10:00:00', ['utm_source' => 'reddit', 'utm_medium' => 'social', 'utm_campaign' => 'launch', 'utm_content' => 'post', 'utm_term' => 'events', 'referrer_url' => 'https://www.reddit.com/r/events?y=1', 'landing_page' => '/pricing']);
        $ben = $person('Ben Google', '2026-11-28 09:00:00', ['password' => null, 'google_oauth_id' => 'g-2', 'signup_intent' => 'organizer', 'utm_source' => 'google', 'referrer_url' => 'http://google.com/search?q=x']);
        $cy = $person('Cy Hybrid', '2026-11-20 08:00:00', ['google_oauth_id' => 'g-3', 'signup_intent' => 'buyer', 'admin_newsletter_unsubscribed_at' => '2026-11-21 00:00:00', 'utm_source' => 'reddit', 'utm_medium' => 'social', 'utm_campaign' => 'launch']);
        $person('Di Buyer', '2026-11-10 07:00:00', ['signup_intent' => 'follower', 'referrer_url' => 'https://www.reddit.com/']);
        $ed = $person('Ed Prev', '2026-10-20 06:00:00', ['signup_intent' => 'organizer', 'utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => 'fall']);
        $person('Flo Old', '2026-08-15 05:00:00', ['password' => null, 'google_oauth_id' => 'g-6', 'utm_source' => 'reddit', 'referrer_url' => 'https://news.ycombinator.com/item?id=1']);
        $person('Gus Unverified', '2026-11-25 04:00:00', ['email_verified_at' => null, 'utm_source' => 'reddit', 'referrer_url' => 'https://www.reddit.com/']);
        $demoUser = User::factory()->create(['name' => 'Demo', 'email' => DemoService::DEMO_EMAIL, 'utm_source' => 'reddit', 'referrer_url' => 'https://www.reddit.com/']);
        DB::table('users')->where('id', $demoUser->id)->update(['created_at' => '2026-11-26 03:00:00']);
        $hal = $person('Hal Hybrid Org', '2026-11-29 02:00:00', ['google_oauth_id' => 'g-9', 'signup_intent' => 'organizer', 'referrer_url' => '']);
        $person('Ivy Blocked', '2026-11-15 01:00:00', ['blocked_at' => '2026-11-16 00:00:00', 'signup_intent' => 'subscriber']);
        $person('Jo Phone', '2026-11-27 12:00:00', ['password' => null, 'signup_intent' => 'organizer', 'schedule_form_viewed_at' => '2026-11-27 12:05:00', 'event_form_viewed_at' => '2026-11-27 12:10:00']);
        for ($i = 1; $i <= 20; $i++) {
            $person(sprintf('Filler %02d', $i), Carbon::parse('2026-11-03 00:00:00')->addHours($i * 7)->format('Y-m-d H:i:s'), ['signup_intent' => $i % 3 ? 'organizer' : null, 'utm_source' => $i % 4 ? null : 'src'.($i % 3)]);
        }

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
        $schedule($hal, DemoService::DEMO_ROLE_SUBDOMAIN, '2026-11-13 10:00:00');
        $schedule($ed, 'oldie', '2026-07-01 10:00:00');
        $eur = $schedule($hal, 'euro', '2026-10-05 10:00:00');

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

        foreach ([[$first, '2026-11-30', 12.5], [$first, '2026-10-30', 7.25], [$demoEvent, '2026-11-20', 100], [$euroEvent, '2026-11-21', 40], [$first, '2026-08-01', 3]] as [$on, $date, $revenue]) {
            AnalyticsEventsDaily::create(['event_id' => $on->id, 'date' => $date, 'revenue' => $revenue, 'sales_count' => 1]);
        }

        $this->goldenLabel(['users', 'roles', 'events']);

        foreach ([null, 'last_7_days', 'last_90_days', 'all', 'last_30_days&page=2', 'last_30_days&onboarding_page=2'] as $range) {
            $url = '/admin/users'.($range ? '?range='.$range : '');
            $this->goldenRecordResponse($url, $this->goldenGet($admin, $url));
        }
        $this->goldenRecordResponse('/admin/users as a member', $this->goldenGet($cy, '/admin/users'));

        $this->goldenAssert('admin_users_page.json');
    }
}
