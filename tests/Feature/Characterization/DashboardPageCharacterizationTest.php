<?php

namespace Tests\Feature\Characterization;

use App\Models\AnalyticsDaily;
use App\Models\AnalyticsEventsDaily;
use App\Models\AnalyticsReferrersDaily;
use App\Models\BoostCampaign;
use App\Models\Newsletter;
use App\Models\Role;
use App\Models\User;
use App\Services\DemoService;
use App\Services\FederationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Support\QueryGuard;
use Tests\TestCase;

/**
 * What /dashboard hands its view (HomeController::home(), home.blade.php), pinned before the page's
 * reads move to a view-model (lane 12e): every name the view is given, the month calendar's events,
 * the saved Customize config as the page reads it, the optional cards, and the lists and defaults
 * beside them. HomeDashboardTest, DashboardNextStepsTest, the Federation* tests and HomeScheduleTest
 * hold what the cards and prompts say; this holds what the controller gives them.
 */
class DashboardPageCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A Wednesday, noon UTC. July 2026 starts on a Wednesday, so its grid opens on 28 June.
        Carbon::setTestNow(Carbon::parse('2026-07-15 12:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** An event as the app makes one: owned by the schedule it is made on. */
    private function event(Role $role, array $attrs = [])
    {
        return $this->createEvent($role, $attrs + ['creator_role_id' => $role->id]);
    }

    private function open(User $user, string $query = '')
    {
        app()->forgetInstance('userRoles');

        return $this->actingAs($user)->get(route('home').$query)->assertOk()->assertViewIs('home');
    }

    public function test_the_view_is_given_exactly_these_names(): void
    {
        $owner = $this->createOwner();
        $this->createRole($owner, 'talent');

        $data = $this->open($owner)->original->getData();

        $this->assertSame([
            'events', 'month', 'year', 'startOfMonth', 'roleIds', 'dashboard', 'showCalendar', 'viewsInPeriod',
            'viewsChange', 'viewsChangeLabel', 'dashboardConfig', 'panelSettings', 'topEvents', 'latestNewsletters',
            'boostCampaigns', 'trafficSources', 'canCreateSchedule', 'defaultCurrency',
            'pendingActionItems', 'nextStepItems', 'nextStepsDismissedBefore',
            // A release waiting for a selfhost install (lane 23c, DashboardPage::appUpdate()).
            'appUpdate',
            'federationListingSchedules', 'homeSchedulePrompt',
            'federationInvite', 'federationLiveCount',
            // Written by AppServiceProvider's composers. The 'home' composer's schedule lists were
            // also computed by home() with the same expressions until lane 12e (b), and written over.
            'schedules', 'venues', 'curators', 'runsNewsletters', 'hasTickets', 'hasCarpoolActivity', 'siteDefaults',
        ], array_values(array_filter(array_keys($data), fn ($key) => ! in_array($key, ['__env', 'app', 'errors'], true))));
    }

    /**
     * ?graphic=1 renders a schedule's month as a picture to share (role/partials/calendar-graphic,
     * the guest page and the embed). The dashboard has no schedule, and the picture's first line
     * reads one, so the dashboard's picture is a 500 whatever is in the month: the events home()
     * reads for it are never drawn. BUG (reported, lane 12e): nothing links there; pinned as it is.
     */
    public function test_the_picture_mode_fails_with_or_without_events(): void
    {
        $owner = $this->createOwner();
        $mine = $this->createRole($owner, 'talent');

        $this->actingAs($owner)->get(route('home').'?graphic=1')->assertStatus(500);

        $this->event($mine, ['name' => 'Mid July', 'starts_at' => '2026-07-16 18:00:00']);
        $this->event($this->createRole($this->createOwner(), 'venue'), ['name' => 'Submitted', 'starts_at' => '2026-07-17 18:00:00', 'user_id' => $owner->id, 'is_accepted' => false]);
        app()->forgetInstance('userRoles');

        // The partial walks the events before it fails, and asks for each one's parts: a page that
        // never renders is not one to measure.
        $from = count(QueryGuard::pending());
        QueryGuard::$enforce = false;
        try {
            $response = $this->actingAs($owner)->get(route('home').'?graphic=1')->assertStatus(500);
        } finally {
            QueryGuard::$enforce = null;
            QueryGuard::takePendingSince($from);
        }
        $this->assertStringContainsString('displayLanguageCode() on null', $response->exception->getMessage());

        // Without ?graphic the calendar loads its events itself.
        $this->assertCount(0, $this->open($owner)->viewData('events'));
    }

    public function test_the_month_on_screen_is_read_from_the_address_and_starts_in_the_viewers_zone(): void
    {
        $owner = $this->createOwner();
        $owner->forceFill(['timezone' => 'Asia/Tokyo'])->save();
        $this->createRole($owner, 'talent');

        $page = $this->open($owner, '?month=8&year=2027');
        $this->assertSame(8, $page->viewData('month'));
        $this->assertSame(2027, $page->viewData('year'));
        $start = $page->viewData('startOfMonth');
        $this->assertSame('2027-08-01 00:00:00', $start->format('Y-m-d H:i:s'));
        $this->assertSame('Asia/Tokyo', $start->getTimezone()->getName());

        $odd = $this->open($owner, '?month=13&year=99999');
        $this->assertSame(7, $odd->viewData('month'));
        $this->assertSame(2026, $odd->viewData('year'));

        DB::table('users')->where('id', $owner->id)->update(['timezone' => null]);
        $utc = $this->open($owner->fresh());
        $this->assertSame('UTC', $utc->viewData('startOfMonth')->getTimezone()->getName());
    }

    public function test_the_schedule_ids_and_lists_are_by_level_and_type(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent', ['name' => 'Band']);
        $venue = $this->createRole($owner, 'venue', ['name' => 'Hall']);
        $curator = $this->createRole($owner, 'curator', ['name' => 'Guide']);
        $adminOf = $this->createRole($this->createOwner(), 'venue', ['name' => 'Club']);
        $adminOf->users()->attach($owner->id, ['level' => 'admin']);
        $viewerOf = $this->createRole($this->createOwner(), 'talent', ['name' => 'Choir']);
        $viewerOf->users()->attach($owner->id, ['level' => 'viewer']);
        $followed = $this->createRole($this->createOwner(), 'talent', ['name' => 'Followed']);
        $followed->users()->attach($owner->id, ['level' => 'follower']);

        $page = $this->open($owner);

        $this->assertEqualsCanonicalizing([$talent->id, $venue->id, $curator->id, $adminOf->id], $page->viewData('roleIds')->all());
        $this->assertEqualsCanonicalizing([$talent->id, $viewerOf->id], $page->viewData('schedules')->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$venue->id, $adminOf->id], $page->viewData('venues')->pluck('id')->all());
        $this->assertSame([$curator->id], $page->viewData('curators')->pluck('id')->values()->all());
    }

    public function test_the_default_currency_is_guessed_from_the_first_schedule_with_a_country(): void
    {
        $owner = $this->createOwner();
        $this->createRole($owner, 'talent', ['country_code' => null]);

        $this->assertSame('USD', $this->open($owner)->viewData('defaultCurrency'));

        $this->createRole($owner, 'venue', ['country_code' => 'GB']);
        $this->createRole($owner, 'curator', ['country_code' => 'DE']);

        $this->assertSame('GBP', $this->open($owner)->viewData('defaultCurrency'));
    }

    public function test_a_hosted_account_may_add_schedules_until_it_owns_fifty(): void
    {
        $owner = $this->createOwner();
        $this->createRole($owner, 'talent');

        $this->assertTrue($this->open($owner)->viewData('canCreateSchedule'));

        config(['app.hosted' => true]);
        $this->assertTrue($this->open($owner)->viewData('canCreateSchedule'));

        $rows = [];
        for ($i = 0; $i < 49; $i++) {
            $rows[] = ['subdomain' => 'many'.$i, 'user_id' => $owner->id, 'type' => 'talent', 'name' => 'Many '.$i, 'email' => 'schedule@gmail.com', 'timezone' => 'UTC', 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('roles')->insert($rows);
        foreach (DB::table('roles')->where('subdomain', 'like', 'many%')->pluck('id') as $id) {
            DB::table('role_user')->insert(['role_id' => $id, 'user_id' => $owner->id, 'level' => 'owner', 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->assertFalse($this->open($owner)->viewData('canCreateSchedule'));
    }

    /** "Needs attention" counts each free schedule's priced events that cannot sell, schedule by schedule. */
    public function test_each_free_schedule_is_told_how_many_of_its_priced_events_cannot_sell(): void
    {
        $owner = $this->createOwner();
        $free = fn (string $name) => $this->createFreeRole($owner, 'venue', ['name' => $name]);
        $first = $free('First Free');
        $second = $free('Second Free');
        $free('Nothing Priced');
        foreach ([$first, $first, $second] as $role) {
            $event = $this->event($role, ['tickets_enabled' => true, 'starts_at' => now()->addDays(5)->format('Y-m-d H:i:s')]);
            $this->createTicket($event, ['price' => 10]);
        }
        $this->event($second, ['tickets_enabled' => true, 'is_draft' => true]);

        $quota = $this->open($owner)->viewData('pendingActionItems')->where('type', 'ticket_quota')->values();

        $this->assertEqualsCanonicalizing([['First Free', 2], ['Second Free', 1]], $quota->map(fn ($item) => [$item['subtitle'], $item['count']])->all());
    }

    public function test_the_saved_config_is_read_with_defaults_and_cleaned(): void
    {
        $owner = $this->createOwner();
        $this->createRole($owner, 'talent');

        $plain = $this->open($owner);
        $defaults = $plain->viewData('dashboardConfig')['defaultPanels'];
        $this->assertSame($defaults, $plain->viewData('dashboardConfig')['panels']);
        $this->assertSame(['upcoming_count', 'views', 'followers', 'revenue', 'upcoming_events', 'recent_activity', 'top_events', 'newsletters', 'boosts', 'traffic_sources', 'calendar'], array_column($defaults, 'id'));
        $this->assertSame(['id' => 'top_events', 'visible' => false, 'size' => 2, 'count' => 3, 'period' => 30], $defaults[6]);
        $this->assertSame(['id' => 'calendar', 'visible' => true], $defaults[10]);
        $this->assertSame('vs_previous_30_days', $plain->viewData('viewsChangeLabel'));

        $owner->dashboard_config = ['panels' => [
            ['id' => 'views', 'visible' => true, 'period' => 14, 'size' => '2'],
            ['id' => 'views', 'visible' => false],
            ['id' => 'nonsense', 'visible' => true],
            ['visible' => true],
            ['id' => 'followers', 'count' => 10, 'period' => 7],
            ['id' => 'upcoming_events', 'visible' => 0, 'count' => '5'],
            ['id' => 'calendar', 'visible' => false],
        ]];
        $owner->save();

        $page = $this->open($owner->fresh());
        $panels = $page->viewData('dashboardConfig')['panels'];

        $this->assertSame([
            ['id' => 'views', 'visible' => true, 'size' => 2, 'period' => 14],
            ['id' => 'followers', 'visible' => true, 'size' => 1],
            ['id' => 'upcoming_events', 'visible' => false, 'size' => 2, 'count' => 5],
            ['id' => 'calendar', 'visible' => false],
        ], array_slice($panels, 0, 4));
        $this->assertSame(['upcoming_count', 'revenue', 'recent_activity', 'top_events', 'newsletters', 'boosts', 'traffic_sources'], array_column(array_slice($panels, 4), 'id'));
        $this->assertSame($panels[0], $page->viewData('panelSettings')['views']);
        $this->assertSame(array_column($panels, 'id'), array_keys($page->viewData('panelSettings')));
        $this->assertSame('vs_previous_14_days', $page->viewData('viewsChangeLabel'));
        $this->assertSame(14, $page->viewData('dashboard')['period']);
        $this->assertFalse($page->viewData('showCalendar'));

        // A config with no list of panels is read as none saved.
        $owner->dashboard_config = ['layout' => 'old'];
        $owner->save();
        $bare = $this->open($owner->fresh());
        $this->assertSame($defaults, $bare->viewData('dashboardConfig')['panels']);

        // A period no caption has is read as thirty days.
        $owner->dashboard_config = ['panels' => [['id' => 'views', 'visible' => true, 'period' => 45]]];
        $owner->save();
        $odd = $this->open($owner->fresh());
        $this->assertSame(45, $odd->viewData('panelSettings')['views']['period']);
        $this->assertSame('vs_previous_30_days', $odd->viewData('viewsChangeLabel'));
    }

    public function test_the_optional_cards_are_read_only_when_switched_on_for_an_organizer_with_numbers(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $other = $this->createRole($this->createOwner(), 'talent');
        $events = [];
        foreach ([1, 2, 3, 4] as $n) {
            $events[$n] = $this->event($role, ['name' => 'Night '.$n]);
            AnalyticsEventsDaily::create(['event_id' => $events[$n]->id, 'date' => now()->subDays($n)->toDateString(), 'desktop_views' => 10 * $n, 'mobile_views' => 0, 'tablet_views' => 0, 'unknown_views' => 0]);
        }
        // Outside a seven-day period.
        AnalyticsEventsDaily::create(['event_id' => $events[1]->id, 'date' => now()->subDays(10)->toDateString(), 'desktop_views' => 500, 'mobile_views' => 0, 'tablet_views' => 0, 'unknown_views' => 0]);
        AnalyticsDaily::create(['role_id' => $role->id, 'date' => now()->subDay()->toDateString(), 'desktop_views' => 3, 'mobile_views' => 0, 'tablet_views' => 0, 'unknown_views' => 0]);
        foreach (['google.com' => 9, 'facebook.com' => 7, 'x.com' => 5] as $domain => $views) {
            AnalyticsReferrersDaily::create(['role_id' => $role->id, 'date' => now()->subDays(2)->toDateString(), 'source' => 'search', 'domain' => $domain, 'views' => $views]);
        }
        AnalyticsReferrersDaily::create(['role_id' => $role->id, 'date' => now()->subDays(20)->toDateString(), 'source' => 'search', 'domain' => 'old.example', 'views' => 99]);
        // A newsletter on its way out has its send time already, and is not sent yet.
        foreach ([['Fourth', 'sent', 7], ['First', 'sent', 5], ['Second', 'sent', 3], ['Third', 'sent', 1], ['Draft', 'draft', null], ['Sending', 'sending', 0]] as [$subject, $status, $days]) {
            Newsletter::create(['role_id' => $role->id, 'user_id' => $owner->id, 'subject' => $subject, 'status' => $status, 'template' => 'modern', 'sent_at' => $days !== null ? now()->subDays($days) : null]);
        }
        Newsletter::create(['role_id' => $other->id, 'user_id' => $owner->id, 'subject' => 'Not Ours', 'status' => 'sent', 'template' => 'modern', 'sent_at' => now()]);
        foreach ([['Boost A', 'active', 3], ['Boost B', 'paused', 2], ['Boost C', 'completed', 1], ['Boost D', 'active', 0], ['Boost E', 'paused', 5]] as [$name, $status, $ago]) {
            $boost = BoostCampaign::create([
                'event_id' => $events[1]->id, 'role_id' => $role->id, 'user_id' => $owner->id, 'channel' => 'network', 'name' => $name,
                'status' => $status, 'moderation_status' => 'approved', 'billing_status' => 'charged', 'user_budget' => 100,
                'total_charged' => 100, 'pricing_model' => 'cpm', 'unit_rate_micros' => 2000000, 'budget_micros' => 100000000,
            ]);
            $boost->forceFill(['created_at' => now()->subHours($ago)])->save();
        }

        // All off, the default: nothing read.
        $off = $this->open($owner);
        foreach (['topEvents', 'latestNewsletters', 'boostCampaigns', 'trafficSources'] as $card) {
            $this->assertCount(0, $off->viewData($card), $card);
        }

        $owner->dashboard_config = ['panels' => [
            ['id' => 'views', 'visible' => true, 'period' => 7],
            ['id' => 'top_events', 'visible' => true, 'count' => 3],
            ['id' => 'newsletters', 'visible' => true, 'count' => 3],
            ['id' => 'boosts', 'visible' => true, 'count' => 3],
            ['id' => 'traffic_sources', 'visible' => true, 'count' => 3],
        ]];
        $owner->save();

        $on = $this->open($owner->fresh());
        $this->assertSame([$events[4]->id, $events[3]->id, $events[2]->id], $on->viewData('topEvents')->pluck('event.id')->all());
        $this->assertSame(['Third', 'Second', 'First'], $on->viewData('latestNewsletters')->pluck('subject')->all());
        $this->assertSame(['Boost D', 'Boost B', 'Boost A'], $on->viewData('boostCampaigns')->pluck('name')->all());
        $this->assertSame(['google.com', 'facebook.com', 'x.com'], $on->viewData('trafficSources')->pluck('domain')->all());

        // A count of five is five.
        $owner->dashboard_config = ['panels' => [
            ['id' => 'newsletters', 'visible' => true, 'count' => 5],
            ['id' => 'boosts', 'visible' => true, 'count' => 5],
        ]];
        $owner->save();
        $five = $this->open($owner->fresh());
        $this->assertSame(['Third', 'Second', 'First', 'Fourth'], $five->viewData('latestNewsletters')->pluck('subject')->all());
        $this->assertSame(['Boost D', 'Boost B', 'Boost A', 'Boost E'], $five->viewData('boostCampaigns')->pluck('name')->all());

        // The counts are the card's own.
        $owner->dashboard_config = ['panels' => [
            ['id' => 'top_events', 'visible' => true],
            ['id' => 'newsletters', 'visible' => true],
            ['id' => 'boosts', 'visible' => true],
            ['id' => 'traffic_sources', 'visible' => true],
        ]];
        $owner->save();
        $defaults = $this->open($owner->fresh());
        $this->assertCount(3, $defaults->viewData('topEvents'));
        $this->assertCount(3, $defaults->viewData('latestNewsletters'));
        $this->assertCount(3, $defaults->viewData('boostCampaigns'));
        // Five by default, and over thirty days the old referrer counts too.
        $this->assertSame(['old.example', 'google.com', 'facebook.com', 'x.com'], $defaults->viewData('trafficSources')->pluck('domain')->all());
    }

    public function test_the_optional_cards_are_not_read_for_a_fresh_organizer_or_a_viewer(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        Newsletter::create(['role_id' => $role->id, 'user_id' => $owner->id, 'subject' => 'Sent', 'status' => 'sent', 'template' => 'modern', 'sent_at' => now()]);
        $owner->dashboard_config = ['panels' => [['id' => 'newsletters', 'visible' => true]]];
        $owner->save();

        $fresh = $this->open($owner->fresh());
        $this->assertTrue($fresh->viewData('dashboard')['fresh']);
        $this->assertCount(0, $fresh->viewData('latestNewsletters'));

        AnalyticsDaily::create(['role_id' => $role->id, 'date' => now()->subDay()->toDateString(), 'desktop_views' => 3, 'mobile_views' => 0, 'tablet_views' => 0, 'unknown_views' => 0]);
        $this->assertCount(1, $this->open($owner->fresh())->viewData('latestNewsletters'));

        $viewer = $this->createOwner();
        $role->users()->attach($viewer->id, ['level' => 'viewer']);
        $viewer->dashboard_config = ['panels' => [['id' => 'newsletters', 'visible' => true]]];
        $viewer->save();
        $this->assertCount(0, $this->open($viewer->fresh())->viewData('latestNewsletters'));
    }

    public function test_the_calendar_shows_for_an_organizer_by_choice_and_for_anyone_else_with_an_event_of_their_own(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $this->assertTrue($this->open($owner)->viewData('showCalendar'));

        $viewer = $this->createOwner();
        $role->users()->attach($viewer->id, ['level' => 'viewer']);
        $this->assertFalse($this->open($viewer)->viewData('showCalendar'));

        $this->event($this->createRole($this->createOwner(), 'venue'), ['user_id' => $viewer->id, 'is_accepted' => false]);
        $this->assertTrue($this->open($viewer)->viewData('showCalendar'));
    }

    public function test_the_viewers_figures_come_from_the_dashboard(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        AnalyticsDaily::create(['role_id' => $role->id, 'date' => now()->subDays(2)->toDateString(), 'desktop_views' => 6, 'mobile_views' => 0, 'tablet_views' => 0, 'unknown_views' => 0]);
        AnalyticsDaily::create(['role_id' => $role->id, 'date' => now()->subDays(40)->toDateString(), 'desktop_views' => 3, 'mobile_views' => 0, 'tablet_views' => 0, 'unknown_views' => 0]);

        $page = $this->open($owner);
        $this->assertSame($page->viewData('dashboard')['views']['total'], $page->viewData('viewsInPeriod'));
        $this->assertSame(6, $page->viewData('viewsInPeriod'));
        $this->assertSame($page->viewData('dashboard')['views']['change'], $page->viewData('viewsChange'));
        $this->assertEquals(100, $page->viewData('viewsChange'));

        // Someone who runs nothing has no views card: zeros.
        $nobody = User::factory()->create(['email_verified_at' => now(), 'signup_intent' => 'follow']);
        $empty = $this->open($nobody);
        $this->assertSame(0, $empty->viewData('viewsInPeriod'));
        $this->assertSame(0, $empty->viewData('viewsChange'));
    }

    public function test_a_booking_request_begun_before_signing_up_is_finished_here(): void
    {
        $venue = $this->createRole($this->createOwner(), 'venue', ['subdomain' => 'bookhere']);
        $booker = $this->createOwner();

        // No pending_follow: the request alone goes through the follow address's door.
        $this->actingAs($booker)->withSession(['pending_request' => 'bookhere'])->get(route('home'))
            ->assertRedirect(app_url(route('new', ['type' => 'talent'], false)));
        $this->assertSame('bookhere', session('pending_request'));
        // Through the follow door, which follows on the way (RoleFollowController::follow()).
        $this->assertSame('follower', $booker->roles()->where('roles.id', $venue->id)->first()?->pivot->level);
    }

    public function test_a_follow_of_a_schedule_that_is_gone_is_a_404(): void
    {
        $this->actingAs($this->createOwner())->withSession(['pending_follow' => 'nosuchschedule'])->get(route('home'))
            ->assertNotFound();
    }

    public function test_a_new_organizer_goes_to_the_type_they_chose_and_the_choice_is_used_up(): void
    {
        $fresh = User::factory()->create(['email_verified_at' => now(), 'signup_intent' => 'organizer']);

        $this->actingAs($fresh)->withSession(['signup_role_type' => 'curator'])->get(route('home'))
            ->assertRedirect(route('new', ['type' => 'curator']));
        $this->assertNull(session('signup_role_type'));

        $this->actingAs($fresh)->withSession(['signup_role_type' => 'vendor'])->get(route('home'))
            ->assertRedirect(route('getting-started'));

        // Somebody with a schedule: the choice is dropped all the same.
        $owner = $this->createOwner();
        $this->createRole($owner, 'talent');
        $this->actingAs($owner)->withSession(['signup_role_type' => 'venue'])->get(route('home'))->assertOk();
        $this->assertNull(session('signup_role_type'));
    }

    public function test_a_ticket_holder_or_the_demo_account_keeps_the_dashboard(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->event($role);
        $holder = User::factory()->create(['email_verified_at' => now(), 'signup_intent' => null]);
        $this->createSale($event, $role, ['user_id' => $holder->id]);

        $this->actingAs($holder)->get(route('home'))->assertOk()->assertViewIs('home');

        $demo = User::factory()->create(['email_verified_at' => now(), 'signup_intent' => null, 'email' => DemoService::DEMO_EMAIL]);
        $this->actingAs($demo)->get(route('home'))->assertOk()->assertViewIs('home');
    }

    public function test_the_invitation_carries_its_picture_and_a_picture_that_fails_costs_only_the_picture(): void
    {
        config(['app.is_nexus' => false]);
        $admin = $this->createOwner(true);
        $admin->forceFill(['created_at' => now()->subDays(10)])->saveQuietly();
        $role = $this->createRole($admin, 'venue');
        $this->event($role, ['name' => 'Jazz on the Roof', 'flyer_image_url' => 'flyer.jpg', 'starts_at' => now()->addDays(30)->setTime(20, 0)->format('Y-m-d H:i:s')]);

        $invite = $this->open($admin->fresh())->viewData('federationInvite');
        $this->assertSame('Jazz on the Roof', $invite['poster']['name'] ?? null);

        $other = $this->createOwner(true);
        $other->forceFill(['created_at' => now()->subDays(10)])->saveQuietly();
        $this->event($this->createRole($other, 'venue'), ['flyer_image_url' => 'flyer.jpg', 'starts_at' => now()->addDays(30)->setTime(20, 0)->format('Y-m-d H:i:s')]);
        $this->partialMock(FederationService::class, fn ($mock) => $mock->shouldReceive('invitePoster')->andThrow(new \RuntimeException('no picture')));

        $this->assertSame(['poster' => null], $this->open($other->fresh())->viewData('federationInvite'));
        $this->assertSame(1, (int) $other->fresh()->federation_invite_count);
    }

    public function test_one_ask_per_visit_and_nothing_asked_over_owed_work(): void
    {
        $owner = $this->createOwner();
        $this->createRole($owner, 'talent');

        $page = $this->open($owner);
        $this->assertNull($page->viewData('federationInvite'));
        $this->assertNull($page->viewData('federationLiveCount'));
        $this->assertCount(0, $page->viewData('federationListingSchedules'));
        $this->assertNull($page->viewData('homeSchedulePrompt'));
        $this->assertInstanceOf(Collection::class, $page->viewData('pendingActionItems'));
        $this->assertInstanceOf(Collection::class, $page->viewData('nextStepItems'));
    }
}
