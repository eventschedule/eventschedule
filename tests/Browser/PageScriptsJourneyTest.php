<?php

namespace Tests\Browser;

use App\Models\AnalyticsDaily;
use App\Models\AnalyticsReferrersDaily;
use App\Models\AppointmentType;
use App\Models\Event;
use App\Models\EventFeedback;
use App\Models\EventPart;
use App\Models\NewsletterSegment;
use App\Models\ParticipantBooking;
use App\Models\ParticipantBookingContact;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketWaitlist;
use App\Models\TranslationOverride;
use App\Models\TranslationSuggestion;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Translation\TranslationOverrideService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * What the long scripts of the portal's pages do, pinned from the outside before each moves from
 * the page into a Vite module (lane I, the inline script budget: tests/Unit/InlineScriptBudgetTest).
 * A moved script is strict, runs once the page is parsed and names nothing on window, so the
 * mistakes a move can make are a script that never starts, one that stops on its first error, and
 * one that starts before or after something it depended on. Each journey ends at something the
 * script DID on its page, and every page is held to no error at all: an error thrown, a promise
 * refused with nobody listening, or one Vue reported (it catches what is thrown while it mounts
 * and only says so in the console).
 */
class PageScriptsJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private function person(string $name, string $email): User
    {
        return User::factory()->create(['name' => $name, 'email' => $email, 'email_verified_at' => now()]);
    }

    private function role(User $user, string $type, string $subdomain, string $name): Role
    {
        $role = new Role;
        $role->subdomain = $subdomain;
        $role->user_id = $user->id;
        $role->type = $type;
        $role->name = $name;
        $role->email = $subdomain.'@gmail.com';
        $role->timezone = 'America/New_York';
        $role->email_verified_at = now();
        $role->plan_type = 'enterprise';
        $role->plan_expires = now()->addYear()->format('Y-m-d');
        $role->save();
        $role->users()->attach($user->id, ['level' => 'owner']);

        return $role->fresh();
    }

    /**
     * From the next page on, every error the page meets is written down before any of its own
     * scripts runs (Chrome's own hook for a new document, so a script at the top of the head is
     * covered too). Read with errors().
     */
    private function watchErrors(Browser $browser): void
    {
        $browser->driver->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', [
            'cmd' => 'Page.addScriptToEvaluateOnNewDocument',
            'params' => ['source' => <<<'JS'
                (function () {
                    var seen = window.__laneIErrors = [];
                    window.addEventListener('error', function (e) {
                        // A picture or a script that failed to load is an error on its element, not a thrown one.
                        if (e.target && e.target !== window) return;
                        seen.push('error: ' + (e.message || e.error) + ' at ' + e.filename + ':' + e.lineno);
                    }, true);
                    window.addEventListener('unhandledrejection', function (e) {
                        var r = e.reason;
                        // A fetch the page refused or that the server answered with an error is the
                        // page's own business; what is held here is code that threw.
                        if (r && typeof r === 'object' && 'status' in r && 'ok' in r) return;
                        seen.push('unhandled rejection: ' + (r && r.stack ? r.stack : r));
                    });
                    var original = console.error;
                    console.error = function () {
                        var text = Array.prototype.map.call(arguments, function (a) { return a && a.stack ? a.stack : String(a); }).join(' ');
                        seen.push('console.error: ' + text);
                        return original.apply(console, arguments);
                    };
                })();
            JS],
        ]);
    }

    private function assertNoErrors(Browser $browser, string $where): void
    {
        $errors = $browser->script('return window.__laneIErrors || ["the error watch was not installed"];')[0];
        $this->assertSame([], $errors, $where.': the page met errors');
    }

    /**
     * The Web tab of /analytics (resources/js/pages/analytics.js): the chart drawn from what the tab pushed onto
     * window.anCharts, a date the server wrote in one order written again in the reader's, a
     * card's switch and its "Show more", the event picker (a Vue app of its own) and the two
     * filters that reload the page with a new selection.
     */
    public function test_the_analytics_page_draws_its_chart_and_answers_its_controls(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $role = $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');
        $this->role($owner, 'venue', 'springfieldhall', 'Springfield Hall');

        foreach ([1, 2, 3, 4] as $daysAgo) {
            AnalyticsDaily::create(['role_id' => $role->id, 'date' => now()->subDays($daysAgo)->toDateString(), 'desktop_views' => $daysAgo * 3, 'mobile_views' => 1, 'tablet_views' => 0, 'unknown_views' => 0]);
        }
        foreach (range(1, 8) as $i) {
            AnalyticsReferrersDaily::create(['role_id' => $role->id, 'date' => now()->subDays(2)->toDateString(), 'source' => 'search', 'domain' => 'site'.$i.'.example.com', 'views' => 10 + $i]);
        }
        Cache::flush();

        $encoded = UrlUtils::encodeId($role->id);

        $this->browse(function (Browser $browser) use ($owner, $encoded) {
            $this->watchErrors($browser);
            $browser->loginAs($owner)->visit('/analytics?role_id='.$encoded.'&range=last_30_days')
                ->waitFor('#viewsChart');

            // The chart was drawn, not only registered: it has an area and a point per day.
            $browser->waitUsing(10, 100, fn () => $browser->script('var c = document.getElementById("viewsChart"); var ch = c && window.Chart ? Chart.getChart(c) : null; return !! (ch && ch.chartArea);')[0], 'The views chart was never drawn.');
            $this->assertGreaterThan(0, $browser->script('return Chart.getChart(document.getElementById("viewsChart")).getDatasetMeta(0).data.length;')[0]);

            // The busiest day, printed as "Oct 6, 2026", is written again with its weekday.
            $this->assertMatchesRegularExpression('/^(Mon|Tue|Wed|Thu|Fri|Sat|Sun), /', trim($browser->text('[data-an-date]')));

            // The sources card's switch: the second panel shows, the first hides.
            $browser->click('#an-src-tab-sites')
                ->assertAttribute('#an-src-tab-sites', 'aria-selected', 'true')
                ->assertAttribute('#an-src-tab-channels', 'aria-selected', 'false');
            $this->assertSame([true, false], $browser->script('return [document.getElementById("an-src-channels").hidden, document.getElementById("an-src-sites").hidden];')[0]);

            // "Show more" opens the rest of the sites list and says so.
            $more = '#an-src-sites [data-an-more]';
            $browser->assertAttribute($more, 'aria-expanded', 'false')
                ->click($more)
                ->assertAttribute($more, 'aria-expanded', 'true');
            $this->assertSame(0, $browser->script('return document.querySelectorAll("#an-src-sites [data-an-extra][hidden]").length;')[0]);

            // The event picker is Vue's: pressing the box opens its list, which starts with
            // "every event" (and has no search field here: the schedule has no event to search).
            $browser->script('document.querySelector("#event-selector-dropdown select").dispatchEvent(new MouseEvent("mousedown", { bubbles: true, cancelable: true }));');
            $browser->waitFor('#event-selector-dropdown [data-event-idx="-1"]');

            $this->assertNoErrors($browser, 'analytics, Web tab');

            // The date range reloads the page with the new range.
            $browser->script('var s = document.getElementById("date-range"); s.value = "last_7_days"; s.dispatchEvent(new Event("change"));');
            $browser->waitUsing(10, 100, fn () => str_contains($browser->driver->getCurrentURL(), 'range=last_7_days'), 'The range never reached the address.');
            $browser->waitFor('#viewsChart');
            $this->assertNoErrors($browser, 'analytics, Web tab after a new range');

            // The schedule filter does the same with the schedule.
            $browser->script('var s = document.getElementById("role-filter"); s.selectedIndex = s.selectedIndex === 0 ? 1 : 0; s.dispatchEvent(new Event("change"));');
            $browser->waitUsing(10, 100, fn () => ! str_contains($browser->driver->getCurrentURL(), 'role_id='.$encoded), 'The schedule never reached the address.');
            $browser->waitFor('#date-range');
            $this->assertNoErrors($browser, 'analytics after a new schedule');
        });
    }

    /** The Realtime tab of /analytics (resources/js/pages/analytics-realtime.js) starts and draws its chart. */
    public function test_the_analytics_realtime_tab_starts_without_an_error(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');
        Setting::set('realtime_enabled', '1');
        Setting::set('realtime_owner_view', '1');
        Cache::flush();

        $this->browse(function (Browser $browser) use ($owner) {
            $this->watchErrors($browser);
            $browser->loginAs($owner)->visit('/analytics?tab=realtime')
                ->waitFor('#schedule-realtime section')
                ->assertSeeIn('#schedule-realtime', __('messages.realtime_live'));
            $browser->waitUsing(10, 100, fn () => $browser->script('var c = document.querySelector("#schedule-realtime canvas"); var ch = c && window.Chart ? Chart.getChart(c) : null; return !! (ch && ch.chartArea);')[0], 'The chart was never drawn.');
            $this->assertNoErrors($browser, 'analytics, Realtime tab');
        });
    }

    /**
     * /admin/dashboard (resources/js/pages/admin-dashboard.js): the live part is a Vue app that
     * draws from its first poll and then tells the cards under it to start; the cards fetch each
     * panel as it nears the screen; the range of the live cards is a switch that writes itself into
     * the address.
     */
    public function test_the_admin_dashboard_draws_its_live_part_and_its_cards(): void
    {
        $admin = $this->person('Marge Simpson', 'marge@gmail.com');
        $admin->is_admin = true;
        $admin->save();
        $this->role($admin, 'talent', 'margesimpson', 'Marge Simpson Band');
        Setting::set('realtime_enabled', '1');
        Cache::flush();

        $this->browse(function (Browser $browser) use ($admin) {
            $this->watchErrors($browser);
            $browser->loginAs($admin)->visit('/admin/dashboard')
                ->waitFor('#password')
                ->type('#password', 'password')
                ->press(__('messages.confirm'))
                ->waitForLocation('/admin/dashboard');

            $browser->waitUsing(15, 100, fn () => $browser->script('return window.adminDashboardLiveDrawn === true;')[0], 'The live part never said it was drawn.');
            $browser->assertMissing('#realtime-app[v-cloak]');

            // The cards are fetched once the live part is drawn, each as it nears the screen: the
            // page is scrolled down until none is waiting, and each holds what the server sent,
            // not the box that says it failed.
            $browser->waitUsing(30, 300, fn () => $browser->script('var waiting = document.querySelector("#admin-dashboard [data-dash-panel][aria-busy=\"true\"]");'
                .' if (waiting) waiting.scrollIntoView(); return ! waiting;')[0], 'A card never arrived.');
            $this->assertSame(0, $browser->script('return document.querySelectorAll("#admin-dashboard [data-dash-panel] > :not([data-dash-fragment])").length;')[0], 'A card failed to arrive.');
            $this->assertGreaterThan(0, $browser->script('return document.querySelectorAll("#admin-dashboard [data-dash-fragment]").length;')[0]);
            $browser->script('document.getElementById("realtime-app").scrollIntoView();');

            // The range switch of the live cards writes itself into the address.
            $group = '#realtime-app [role="group"][aria-label="'.e(__('messages.realtime_cards_range')).'"]';
            $browser->waitFor($group);
            $browser->script('var g = document.querySelector('.json_encode($group).'); g.scrollIntoView();'
                .' Array.prototype.find.call(g.querySelectorAll("button"), function (b) { return b.textContent.trim() === '.json_encode(__('messages.realtime_range_7d')).'; }).click();');
            $browser->waitUsing(10, 100, fn () => str_contains($browser->driver->getCurrentURL(), 'cards=7d'), 'The range never reached the address.');

            $this->assertNoErrors($browser, 'admin dashboard');
        });
    }

    private function platformAdmin(): User
    {
        $admin = $this->person('Marge Simpson', 'marge@gmail.com');
        $admin->is_admin = true;
        $admin->save();
        $this->role($admin, 'talent', 'margesimpson', 'Marge Simpson Band');

        return $admin;
    }

    /** A platform admin's page asks for the password again first. */
    private function visitAsAdmin(Browser $browser, User $admin, string $path): void
    {
        $browser->loginAs($admin)->visit($path);
        if (str_contains($browser->driver->getCurrentURL(), '/admin/confirm-password')) {
            $browser->type('#password', 'password')
                ->press(__('messages.confirm'))
                ->waitForLocation(parse_url($path, PHP_URL_PATH));
        }
    }

    /**
     * /admin/translations (its Vue app): the strings arrive from their own address, a search
     * narrows them, a typed translation is marked unsaved, and Save stores it and marks it so.
     */
    public function test_the_translation_manager_loads_searches_and_saves(): void
    {
        $admin = $this->platformAdmin();
        Cache::flush();

        // Saving publishes the override as a file the server reads (TranslationOverrideService::publish()),
        // which outlives the database's truncation: it is taken back however the journey ends.
        try {
            $this->browse(function (Browser $browser) use ($admin) {
                $this->watchErrors($browser);
                $this->visitAsAdmin($browser, $admin, '/admin/translations');
                $browser->waitFor('#translations-app tbody tr', 20);

                $browser->type('#tr-search', 'realtime_cards_range')
                    ->waitUsing(10, 100, fn () => count($browser->elements('#translations-app tbody tr')) === 1, 'The search never narrowed the list to one string.')
                    ->assertSeeIn('#translations-app tbody tr', 'realtime_cards_range');

                $browser->type('#translations-app tbody tr textarea', 'Span of time')
                    ->waitForTextIn('#translations-app tbody tr', __('messages.unsaved'));
                $browser->script('Array.prototype.find.call(document.querySelectorAll("#translations-app button"), function (b) { return b.textContent.trim() === '.json_encode(__('messages.save')).'; }).click();');
                $browser->waitForTextIn('#translations-app tbody tr', __('messages.customized'), 15);

                $this->assertNoErrors($browser, 'translation manager');
            });

            $this->assertSame('Span of time', TranslationOverride::query()->where('key', 'realtime_cards_range')->value('value'));
        } finally {
            app(TranslationOverrideService::class)->revert('en', 'messages', ['realtime_cards_range']);
        }
    }

    /**
     * /admin/translations/suggestions (its Vue app): what other installs suggested arrives from
     * its own address, a filter asks again, and approving a row takes it off the pending list.
     */
    public function test_the_suggestions_page_lists_filters_and_approves(): void
    {
        $admin = $this->platformAdmin();
        TranslationSuggestion::create([
            'instance_id' => (string) Str::uuid(),
            'locale' => 'fr',
            'group' => 'messages',
            'key' => 'home',
            'suggested_value' => 'Maison',
            'shipped_value' => 'Accueil',
            'app_version' => 'v1.0.118',
            'status' => 'pending',
        ]);
        Cache::flush();

        $this->browse(function (Browser $browser) use ($admin) {
            $this->watchErrors($browser);
            $this->visitAsAdmin($browser, $admin, '/admin/translations/suggestions');
            $browser->waitForTextIn('#suggestions-app tbody', 'Maison', 20);

            // A filter asks again: a language with nothing suggested is the empty state.
            $browser->script('var s = document.getElementById("sg-locale"); s.value = "de"; s.dispatchEvent(new Event("change"));');
            $browser->waitFor('#suggestions-app .page-empty', 15);
            $browser->script('var s = document.getElementById("sg-locale"); s.value = "fr"; s.dispatchEvent(new Event("change"));');
            $browser->waitForTextIn('#suggestions-app tbody', 'Maison', 15);

            $browser->script('Array.prototype.find.call(document.querySelectorAll("#suggestions-app tbody button"), function (b) { return b.textContent.trim() === '.json_encode(__('messages.approve')).'; }).click();');
            $browser->waitUsing(15, 200, fn () => TranslationSuggestion::query()->where('status', 'approved')->exists(), 'Approving never reached the server.');

            $this->assertNoErrors($browser, 'translation suggestions');
        });
    }

    /**
     * /admin/users: its charts are drawn (the sign-up methods both ways, the sources a sign-up
     * named, the onboarding funnel), and the Organizers / All switch redraws the trend and
     * rewrites the figures under it.
     */
    public function test_the_users_page_draws_its_charts_and_answers_its_switch(): void
    {
        $admin = $this->platformAdmin();
        foreach (['Bart' => 'newsletter', 'Lisa' => 'reddit'] as $name => $source) {
            $user = $this->person($name.' Simpson', strtolower($name).'@gmail.com');
            $user->utm_source = $source;
            $user->save();
        }
        Cache::flush();

        $this->browse(function (Browser $browser) use ($admin) {
            $this->watchErrors($browser);
            $this->visitAsAdmin($browser, $admin, '/admin/users');

            $drawn = fn (string $id) => $browser->script('var c = document.getElementById('.json_encode($id).'); var ch = c && window.Chart ? Chart.getChart(c) : null; return !! (ch && ch.chartArea);')[0];
            foreach (['signupMethodChart', 'signupMethodTrendChart', 'utmSourcesChart', 'utmTopSourcesChart'] as $id) {
                $browser->waitUsing(10, 100, fn () => $drawn($id), "The chart {$id} was never drawn.");
            }
            if ($browser->script('return !! document.getElementById("onboardingFunnelChart");')[0]) {
                $this->assertTrue($drawn('onboardingFunnelChart'), 'The funnel chart was never drawn.');
            }

            // All: the switch says so, and the figures under the chart are the "all" ones.
            $browser->script('document.querySelector("#signup-segments [data-segment=\"all\"]").click();');
            $browser->assertAttribute('#signup-segments [data-segment="all"]', 'aria-pressed', 'true')
                ->assertAttribute('#signup-segments [data-segment="organizers"]', 'aria-pressed', 'false');
            $figures = $browser->script('return Array.prototype.map.call(document.querySelectorAll(".page-stat-value[data-organizers]"), function (f) { return [f.textContent.trim(), f.dataset.all]; });')[0];
            $this->assertNotEmpty($figures);
            foreach ($figures as [$shown, $all]) {
                $this->assertSame(number_format((int) $all), $shown);
            }

            $this->assertNoErrors($browser, 'admin users');
        });
    }

    /**
     * A guest books an appointment (appointments/book-type, its Vue app): the open times of the
     * first day with any are listed, a time is armed and confirmed, the form asks for a name and
     * an address, and the booking is made and opens the guest's own page.
     */
    public function test_a_guest_books_an_appointment(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $role = $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');
        $type = new AppointmentType;
        $type->role_id = $role->id;
        $type->name = 'Saxophone lesson';
        $type->slug = 'saxophone-lesson';
        $type->duration_minutes = 30;
        $type->weekly_windows = array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['start' => '09:00', 'end' => '17:00']]);
        $type->price = 0;
        $type->payment_method = 'cash';
        $type->is_active = true;
        $type->save();
        Cache::flush();

        $this->browse(function (Browser $browser) {
            $this->watchErrors($browser);
            $browser->visit('/lisasimpson/book/saxophone-lesson')
                ->waitFor('#booking-app .gk-p-slot-row button', 20)
                ->click('#booking-app .gk-p-slot-row button')
                ->waitFor('#booking-app .gk-p-next')
                ->click('#booking-app .gk-p-next')
                ->waitFor('#booking-name')
                ->type('#booking-name', 'Milhouse Van Houten')
                ->type('#booking-email', 'milhouse@gmail.com');
            $this->assertNoErrors($browser, 'appointment booking');
            $browser->script('document.querySelector("#booking-app form button[type=submit]").click();');
            $browser->waitUsing(20, 200, fn () => str_contains($browser->driver->getCurrentURL(), '/appointment/view/'), 'The booking never opened the guest\'s page.');
        });

        $this->assertSame(1, Sale::query()->where('email', 'milhouse@gmail.com')->count());
    }

    /**
     * /following (role/index): the filter asks for the list again and narrows it, Clear brings it
     * back, a press on a row ticks it and the bulk button says what it will do, and Select all
     * ticks every row.
     */
    public function test_the_following_page_filters_and_ticks(): void
    {
        $other = $this->person('Homer Simpson', 'homer@gmail.com');
        // A schedule of his own, or the portal sends him to the first-run steps instead.
        $fan = $this->person('Bart Simpson', 'bart@gmail.com');
        $this->role($fan, 'talent', 'bartsimpson', 'El Barto');
        foreach ([['venue', 'springfieldhall', 'Springfield Hall'], ['talent', 'shelbyvilleband', 'Shelbyville Band']] as [$type, $subdomain, $name]) {
            $this->role($other, $type, $subdomain, $name)->users()->attach($fan->id, ['level' => 'follower']);
        }
        Cache::flush();

        $this->browse(function (Browser $browser) use ($fan) {
            $this->watchErrors($browser);
            $rows = fn () => count($browser->elements('#following-table tbody tr'));
            $browser->loginAs($fan)->visit('/following')->waitFor('#following-table tbody tr');
            $this->assertSame(2, $rows());

            $browser->type('#filter', 'Springfield')
                ->waitUsing(10, 100, fn () => $rows() === 1, 'The filter never narrowed the list.')
                ->assertSeeIn('#following-table tbody', 'Springfield Hall')
                ->click('#clear-filter')
                ->waitUsing(10, 100, fn () => $rows() === 2, 'Clear never brought the list back.');

            $browser->script('document.querySelector("#following-table tbody tr").dispatchEvent(new MouseEvent("click", { bubbles: true }));');
            $browser->waitUsing(5, 100, fn () => ! $browser->script('return document.getElementById("bulk-action-btn").hidden;')[0], 'Ticking a row never showed the bulk button.');
            $this->assertStringContainsString('(1)', $browser->text('#bulk-action-btn'));

            $browser->script('var a = document.getElementById("select-all"); a.checked = true; a.dispatchEvent(new Event("change", { bubbles: true }));');
            $this->assertStringContainsString('(2)', $browser->text('#bulk-action-btn'));

            $this->assertNoErrors($browser, 'following');
        });
    }

    /**
     * Importing addresses into a newsletter segment (newsletter/import, its Vue app): pasted lines
     * are read into the form's rows, the segment is named, and Confirm posts them and makes the
     * segment with both.
     */
    public function test_the_newsletter_import_reads_pasted_addresses_and_posts_them(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $role = $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');
        Cache::flush();

        $this->browse(function (Browser $browser) use ($owner, $role) {
            $this->watchErrors($browser);
            $browser->loginAs($owner)->visit('/newsletter-import?role_id='.UrlUtils::encodeId($role->id))
                ->waitFor('#import-emails-app input[type=email]')
                ->type('#import-emails-app input[type=text]', 'Springfield neighbours')
                ->click('#import-tab-paste')
                ->type('#import-pane-paste textarea', "Ned Flanders <ned@gmail.com>\nmaude@gmail.com");
            $browser->script('Array.prototype.find.call(document.querySelectorAll("#import-pane-paste button"), function (b) { return b.textContent.trim() === '.json_encode(__('messages.parse_emails')).'; }).click();');
            $browser->waitUsing(5, 100, fn () => $browser->script('return Array.prototype.map.call(document.querySelectorAll("#import-pane-form input[type=email]"), function (i) { return i.value; }).join(",");')[0] === 'ned@gmail.com,maude@gmail.com', 'The pasted lines never reached the form.');
            $this->assertNoErrors($browser, 'newsletter import');

            $browser->script('Array.prototype.find.call(document.querySelectorAll("#import-pane-form button"), function (b) { return b.textContent.trim() === '.json_encode(__('messages.confirm_import')).'; }).click();');
            $browser->waitUsing(15, 200, fn () => NewsletterSegment::query()->where('name', 'Springfield neighbours')->exists(), 'The import never reached the server.');
        });

        $segment = NewsletterSegment::query()->where('name', 'Springfield neighbours')->firstOrFail();
        $this->assertSame(['maude@gmail.com', 'ned@gmail.com'], $segment->segmentUsers()->pluck('email')->map(fn ($e) => strtolower($e))->sort()->values()->all());
    }

    /**
     * Import from Eventbrite (event/import-eventbrite, its Vue app): a token connects, the events
     * it lists can be ticked, and Import sends each one and shows its links. Both requests the page
     * makes would reach Eventbrite through this server, so the browser answers them itself (and
     * keeps what was sent): what is held is the page's own flow, not Eventbrite's.
     */
    public function test_the_eventbrite_import_connects_lists_and_imports(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');
        Cache::flush();

        $this->browse(function (Browser $browser) use ($owner) {
            $this->watchErrors($browser);
            $browser->driver->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', [
                'cmd' => 'Page.addScriptToEvaluateOnNewDocument',
                'params' => ['source' => <<<'JS'
                    (function () {
                        var sent = window.__laneIEventbrite = [];
                        var real = window.fetch;
                        var answer = function (body) {
                            return Promise.resolve(new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } }));
                        };
                        window.fetch = function (url, options) {
                            var u = String(url);
                            if (/\/import\/eventbrite\/connect$/.test(u)) {
                                sent.push(['connect', JSON.parse(options.body)]);
                                return answer({ user_name: 'Lisa', events: [{ eventbrite_id: '101', name: 'Jazz Night', status: 'live', is_upcoming: true, start_local: '2030-01-05 20:00:00', duration: 2, tickets: [], venue: null, is_online: false }] });
                            }
                            if (/\/import\/eventbrite\/import$/.test(u)) {
                                sent.push(['import', JSON.parse(options.body)]);
                                return answer({ success: true, event: { view_url: '/lisasimpson/jazz-night', edit_url: '/lisasimpson/edit-event/x' } });
                            }
                            return real.apply(this, arguments);
                        };
                    })();
                JS],
            ]);

            $browser->loginAs($owner)->visit('/lisasimpson/import/eventbrite')
                ->waitFor('#eventbrite-app.loaded #eventbrite-token')
                ->type('#eventbrite-token', 'secret-token');
            $browser->script('document.getElementById("eventbrite-token").dispatchEvent(new KeyboardEvent("keyup", { key: "Enter", bubbles: true }));');
            $browser->waitForText('Jazz Night', 10);
            $browser->script('document.querySelector("#eventbrite-app input[type=checkbox][value=\"101\"]").click();');
            $label = __('messages.eventbrite_import_selected', ['count' => 1]);
            $browser->script('Array.prototype.find.call(document.querySelectorAll("#eventbrite-app button"), function (b) { return b.textContent.trim() === '.json_encode($label).'; }).click();');
            $browser->waitFor('#eventbrite-app a[href$="/lisasimpson/jazz-night"]', 10);

            $sent = $browser->script('return window.__laneIEventbrite;')[0];
            $this->assertSame([['connect', ['token' => 'secret-token']]], array_slice($sent, 0, 1));
            $this->assertSame('import', $sent[1][0] ?? null);
            $this->assertSame(['101', 'Jazz Night', 'secret-token'], [$sent[1][1]['eventbrite_id'], $sent[1][1]['name'], $sent[1][1]['token']]);
            $this->assertNoErrors($browser, 'eventbrite import');
        });
    }

    /**
     * The sign-up form on an event page (event/rsvp, its Vue app): two guests chosen draws a form for
     * each, a multi-choice answer is ticked, and the sign-up makes a sale for each guest with the
     * answer kept. That fills the event, so the next visitor gets the waitlist, which posts by fetch
     * and says it worked in the page. Without the app the native form would still post, so what is
     * held is what only the app does: the guests' forms, the joined answer, the waitlist.
     */
    public function test_the_rsvp_form_signs_up_two_guests_and_then_offers_the_waitlist(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $role = $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');

        $event = new Event;
        $event->user_id = $owner->id;
        $event->creator_role_id = $role->id;
        $event->name = 'Jazz Night';
        $event->slug = 'jazz-night';
        $event->starts_at = Carbon::now()->addDays(10)->setTime(19, 0)->format('Y-m-d H:i:s');
        $event->duration = 2;
        $event->rsvp_enabled = true;
        $event->rsvp_limit = 2;
        $event->individual_tickets = true;
        $event->custom_fields = ['f1' => ['name' => 'Snacks', 'type' => 'multiselect', 'options' => 'Popcorn,Pretzels,Nachos', 'required' => false, 'index' => 1]];
        $event->save();
        $event->roles()->attach($role->id, ['is_accepted' => true]);
        $event = $event->fresh();
        $path = parse_url($event->getGuestUrl('lisasimpson'), PHP_URL_PATH);
        Cache::flush();

        $this->browse(function (Browser $browser) use ($path) {
            $this->watchErrors($browser);
            $browser->visit($path.'?rsvp=true')
                ->waitFor('#rsvp-form #rsvp_quantity');

            // One guest: the single form, no per-guest forms.
            $this->assertSame([true, false], $browser->script('return [!! document.getElementById("name"), !! document.getElementById("guest_name_0")];')[0]);

            $browser->select('#rsvp_quantity', '2')
                ->waitFor('#guest_name_1');
            $this->assertFalse($browser->script('return !! document.getElementById("name");')[0], 'the single form gives way to the guests\' forms');

            $browser->type('#guest_name_0', 'Ned Flanders')
                ->type('#guest_email_0', 'ned@gmail.com')
                ->type('#guest_name_1', 'Rod Flanders')
                ->type('#guest_email_1', 'rod@gmail.com');
            // One press at a time, as a person makes them: two in one task both read the list Vue
            // last drew, so the second would undo the first.
            $browser->script('document.querySelector("#rsvp-form input[type=checkbox][value=Popcorn]").click();');
            $browser->pause(100);
            $browser->script('document.querySelector("#rsvp-form input[type=checkbox][value=Nachos]").click();');
            $browser->pause(100);
            $this->assertSame('Popcorn, Nachos', $browser->script('return document.querySelector("#rsvp-form input[name=\"event_custom_values[f1]\"]").value;')[0]);
            $this->assertNoErrors($browser, 'rsvp form');

            $browser->script('document.querySelector("#rsvp-form button[type=submit]").click();');
            $browser->waitUsing(15, 200, fn () => Sale::query()->count() === 2, 'The sign-up never made its two sales.');
        });

        $sales = Sale::query()->orderBy('id')->get();
        $this->assertSame([['Ned Flanders', 'ned@gmail.com'], ['Rod Flanders', 'rod@gmail.com']], $sales->map(fn ($s) => [$s->name, $s->email])->all());
        $this->assertSame('Popcorn, Nachos', $sales[0]->custom_value1);
        $this->assertSame($sales[0]->id, $sales[1]->group_id);

        $this->browse(function (Browser $browser) use ($path, $event) {
            $browser->driver->manage()->deleteAllCookies();
            $browser->visit($path.'?rsvp=true&full='.uniqid())
                ->waitFor('#rsvp-form #waitlist_name')
                ->type('#waitlist_name', 'Maude Flanders')
                ->type('#waitlist_email', 'maude@gmail.com');
            $label = __('messages.join_waitlist');
            $browser->script('Array.prototype.find.call(document.querySelectorAll("#rsvp-form button"), function (b) { return b.textContent.trim() === '.json_encode($label).'; }).click();');
            $browser->waitForText(__('messages.waitlist_rsvp_joined'), 10);
            $this->assertNoErrors($browser, 'waitlist');

            $this->assertSame([['Maude Flanders', 'maude@gmail.com', $event->id]], TicketWaitlist::query()->get()->map(fn ($w) => [$w->name, $w->email, $w->event_id])->all());
        });
    }

    /**
     * A participant's booking card (role/participant-booking): Add contact draws a numbered row from
     * the template, an agency named on another booking fills in its details, the promo text opens,
     * and the files and links (a Vue app of its own) add a link through the server. Save keeps the
     * contact with what was filled in for it.
     */
    public function test_the_participant_booking_card_adds_a_contact_and_a_link(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $venue = $this->role($owner, 'venue', 'springfieldhall', 'Springfield Hall');

        $act = new Role;
        $act->subdomain = 'theband'.strtolower(Str::random(6));
        $act->type = 'talent';
        $act->name = 'The Band';
        $act->timezone = 'America/New_York';
        $act->save();
        $owner->roles()->attach($act->id, ['level' => 'follower']);

        $event = new Event;
        $event->user_id = $owner->id;
        $event->creator_role_id = $venue->id;
        $event->name = 'Jazz Night';
        $event->slug = 'jazz-night';
        $event->starts_at = Carbon::now()->addDays(10)->setTime(19, 0)->format('Y-m-d H:i:s');
        $event->duration = 2;
        $event->save();
        $event->roles()->attach($venue->id, ['is_accepted' => true]);
        $event->roles()->attach($act->id, ['is_accepted' => null]);

        // Another booking of the venue's, whose agency the new contact names.
        $other = new ParticipantBooking(['name' => 'Other Act']);
        $other->role_id = $venue->id;
        $other->save();
        $agent = new ParticipantBookingContact(['label' => 'Agent', 'name' => 'Dana', 'organisation' => 'Big Agency', 'email_address' => 'dana@agency.test', 'phone' => '+1 555 0100', 'website' => 'https://agency.test']);
        $agent->participant_booking_id = $other->id;
        $agent->save();
        Cache::flush();

        $url = route('participant_booking.show', ['subdomain' => 'springfieldhall', 'by' => 'p', 'ref' => UrlUtils::encodeId($act->id)], false);

        $this->browse(function (Browser $browser) use ($owner, $url) {
            $this->watchErrors($browser);
            $browser->loginAs($owner)->visit($url)
                ->waitFor('#participant-add-link')
                ->waitUntil('! document.querySelector("#participant-items-app[v-cloak]")', 10);

            $rows = fn () => $browser->script('return Array.prototype.map.call(document.querySelectorAll("#participant-contacts .participant-contact legend"), function (l) { return l.textContent.trim(); });')[0];
            $before = count($rows());
            $browser->script('document.getElementById("participant-contact-add").scrollIntoView({ block: "center" });');
            $browser->click('#participant-contact-add');
            $legends = $rows();
            $this->assertCount($before + 1, $legends, 'Add contact draws a row');
            $this->assertSame(__('messages.participant_booking_contact').' '.count($legends), end($legends), 'and numbers it');

            // The agency from the other booking fills in what this row left empty.
            $browser->script('
                var rows = document.querySelectorAll("#participant-contacts .participant-contact");
                var row = rows[rows.length - 1];
                row.querySelector("input[name$=\"[name]\"]").value = "Moe";
                var org = row.querySelector("[data-contact-organisation]");
                org.value = "big agency";
                org.dispatchEvent(new Event("change", { bubbles: true }));
            ');
            $this->assertSame(['dana@agency.test', '+1 555 0100', 'https://agency.test'], $browser->script('
                var rows = document.querySelectorAll("#participant-contacts .participant-contact");
                var row = rows[rows.length - 1];
                return ["email_address", "phone", "website"].map(function (f) { return row.querySelector("[data-contact-field=" + f + "]").value; });
            ')[0]);
            $this->assertSame(__('messages.participant_booking_filled_from'), $browser->text('#participant-org-filled'));

            // The promo text opens in place of its button.
            $browser->script('document.getElementById("participant-promo-open").scrollIntoView({ block: "center" });');
            $browser->click('#participant-promo-open');
            $this->assertSame([false, false], $browser->script('return [document.getElementById("participant-promo-body").hidden, !! document.getElementById("participant-promo-open")];')[0]);

            // A link, through the files and links app and the server.
            $browser->script('document.getElementById("participant-add-link").scrollIntoView({ block: "center" });');
            $browser->click('#participant-add-link')
                ->waitFor('#participant-item-url')
                ->type('#participant-item-label', 'Stage plot')
                ->type('#participant-item-url', 'https://example.com/plot');
            $browser->script('Array.prototype.find.call(document.querySelectorAll("#participant-items-app button"), function (b) { return b.textContent.trim() === '.json_encode(__('messages.add')).'; }).click();');
            $browser->waitFor('#participant-items-app a[href="https://example.com/plot"]', 10);
            $this->assertNoErrors($browser, 'participant booking');

            $browser->script('document.getElementById("participant-booking-form").requestSubmit();');
            $browser->waitUsing(15, 200, fn () => ParticipantBookingContact::query()->where('name', 'Moe')->exists(), 'The save never kept the contact.');
        });

        $moe = ParticipantBookingContact::query()->where('name', 'Moe')->firstOrFail();
        $this->assertSame(['Big agency', 'dana@agency.test', '+1 555 0100', 'https://agency.test'], [ucfirst(strtolower($moe->organisation)), $moe->email_address, $moe->phone, $moe->website]);
        $booking = ParticipantBooking::query()->where('participant_id', $act->id)->firstOrFail();
        $this->assertSame([['link', 'Stage plot', 'https://example.com/plot']], $booking->items()->get()->map(fn ($i) => [$i->kind, $i->label, $i->url])->all());
    }

    /**
     * Import attendees (ticket/import_attendees, its Vue app): a CSV read in the browser fills the
     * form's rows through the column mapping, a row is typed beside them, and Import posts them all
     * as sales of the chosen ticket type.
     */
    public function test_the_attendee_import_reads_a_csv_and_imports_the_rows(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $role = $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');

        $event = new Event;
        $event->user_id = $owner->id;
        $event->creator_role_id = $role->id;
        $event->name = 'Jazz Night';
        $event->slug = 'jazz-night';
        $event->starts_at = Carbon::now()->addDays(10)->setTime(19, 0)->format('Y-m-d H:i:s');
        $event->duration = 2;
        $event->tickets_enabled = true;
        $event->ticket_currency_code = 'USD';
        $event->save();
        $event->roles()->attach($role->id, ['is_accepted' => true]);

        $ticket = new Ticket;
        $ticket->event_id = $event->id;
        $ticket->type = 'Balcony';
        $ticket->quantity = 50;
        $ticket->price = 0;
        $ticket->save();
        Cache::flush();

        $url = '/sales/import?role_id='.UrlUtils::encodeId($role->id).'&event_id='.UrlUtils::encodeId($event->id);

        $this->browse(function (Browser $browser) use ($owner, $url) {
            $this->watchErrors($browser);
            $browser->loginAs($owner)->visit($url)
                ->waitFor('#import-tab-csv')
                ->waitUntil('! document.querySelector("#import-attendees-app[v-cloak]")', 10);

            $browser->click('#import-tab-csv');
            $browser->script('
                var input = document.querySelector("#import-pane-csv input[type=file]");
                var data = new DataTransfer();
                data.items.add(new File(["Full name,E-mail\nMaude Flanders,maude@gmail.com\nNed Flanders,ned@gmail.com\n"], "guests.csv", { type: "text/csv" }));
                input.files = data.files;
                input.dispatchEvent(new Event("change", { bubbles: true }));
            ');
            $browser->waitFor('#import-pane-csv select');
            $browser->script('
                var selects = document.querySelectorAll("#import-pane-csv select");
                selects[0].value = "name"; selects[0].dispatchEvent(new Event("change", { bubbles: true }));
                selects[1].value = "email"; selects[1].dispatchEvent(new Event("change", { bubbles: true }));
            ');
            $browser->pause(100);
            $browser->script('Array.prototype.find.call(document.querySelectorAll("#import-pane-csv button"), function (b) { return b.textContent.trim() === '.json_encode(__('messages.next')).'; }).click();');
            $browser->waitUsing(10, 100, fn () => $browser->script('return Array.prototype.map.call(document.querySelectorAll("#import-pane-form input[type=email]"), function (i) { return i.value; }).indexOf("ned@gmail.com") !== -1;')[0], 'The CSV never filled the form.');

            // One more row, typed.
            $browser->script('Array.prototype.find.call(document.querySelectorAll("#import-pane-form button"), function (b) { return b.textContent.indexOf('.json_encode(__('messages.add_attendee_row')).') !== -1; }).click();');
            $browser->pause(100);
            $browser->script('
                var names = document.querySelectorAll("#import-pane-form input[type=text][aria-label=\"'.__('messages.name').'\"]");
                var emails = document.querySelectorAll("#import-pane-form input[type=email]");
                var n = names[names.length - 1], e = emails[emails.length - 1];
                n.value = "Rod Flanders"; n.dispatchEvent(new Event("input", { bubbles: true }));
                e.value = "rod@gmail.com"; e.dispatchEvent(new Event("input", { bubbles: true }));
            ');
            $browser->pause(100);
            $this->assertNoErrors($browser, 'attendee import');

            $browser->script('Array.prototype.find.call(document.querySelectorAll("#import-attendees-app button"), function (b) { return b.textContent.trim() === '.json_encode(__('messages.save_n_attendees')).'; }).click();');
            $browser->waitUsing(15, 200, fn () => Sale::query()->count() === 3, 'The import never made its three sales.');
        });

        $this->assertSame(['maude@gmail.com', 'ned@gmail.com', 'rod@gmail.com'], Sale::query()->orderBy('email')->pluck('email')->all());
        $this->assertSame(['Maude Flanders', 'Ned Flanders', 'Rod Flanders'], Sale::query()->orderBy('email')->pluck('name')->all());
    }

    /**
     * A recurring event's attendee import (ticket/import_attendees) offers its dates in a date picker,
     * and the date chosen there is the one the sales are recorded for. The app mounted before app.js
     * had brought flatpickr and skipped the picker, so the box was plain text nothing read and every
     * import went to the series' first date (found in the v1.0.155 review).
     */
    public function test_a_recurring_events_import_records_the_date_chosen(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $role = $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');

        $event = new Event;
        $event->user_id = $owner->id;
        $event->creator_role_id = $role->id;
        $event->name = 'Jazz Night';
        $event->slug = 'jazz-night';
        $event->starts_at = Carbon::now()->subDays(3)->setTime(19, 0)->format('Y-m-d H:i:s');
        $event->duration = 2;
        $event->days_of_week = '1111111';
        $event->tickets_enabled = true;
        $event->ticket_currency_code = 'USD';
        $event->save();
        $event->roles()->attach($role->id, ['is_accepted' => true]);

        $ticket = new Ticket;
        $ticket->event_id = $event->id;
        $ticket->type = 'Balcony';
        $ticket->quantity = 50;
        $ticket->price = 0;
        $ticket->save();
        Cache::flush();

        $url = '/sales/import?role_id='.UrlUtils::encodeId($role->id).'&event_id='.UrlUtils::encodeId($event->id);
        $chosen = null;

        $this->browse(function (Browser $browser) use ($owner, $url, &$chosen) {
            $this->watchErrors($browser);
            $browser->loginAs($owner)->visit($url)
                ->waitUntil('! document.querySelector("#import-attendees-app[v-cloak]")', 10);
            $browser->waitUsing(10, 100, fn () => $browser->script('return document.readyState === "complete";')[0], 'The page never finished loading.');

            $picker = $browser->script('var i = document.querySelector("#import-attendees-app .page-filters input"); return i && i._flatpickr ? i._flatpickr.config.enable.length : null;')[0];
            $this->assertNotNull($picker, 'A recurring event\'s date has no date picker.');

            // The second date the picker offers.
            $chosen = $browser->script('var fp = document.querySelector("#import-attendees-app .page-filters input")._flatpickr; var d = fp.config.enable[1]; var s = typeof d === "string" ? d : fp.formatDate(d, "Y-m-d"); fp.setDate(s, true); return s;')[0];
            $browser->pause(100);

            $browser->script('
                var n = document.querySelector("#import-pane-form input[type=text][aria-label=\"'.__('messages.name').'\"]");
                var e = document.querySelector("#import-pane-form input[type=email]");
                n.value = "Rod Flanders"; n.dispatchEvent(new Event("input", { bubbles: true }));
                e.value = "rod@gmail.com"; e.dispatchEvent(new Event("input", { bubbles: true }));
            ');
            $browser->pause(100);
            $this->assertNoErrors($browser, 'attendee import, recurring');

            $browser->script('Array.prototype.find.call(document.querySelectorAll("#import-attendees-app button"), function (b) { return b.textContent.trim() === '.json_encode(__('messages.save_n_attendees')).'; }).click();');
            $browser->waitUsing(15, 200, fn () => Sale::query()->count() === 1, 'The import never made its sale.');
        });

        $this->assertNotNull($chosen);
        $this->assertSame($chosen, Sale::query()->value('event_date'));
    }

    /**
     * The door scanner (ticket/scan, its Vue app). A test browser has no camera, so the code a camera
     * would read is handed to the app's own decode step: it takes the event and the secret out of the
     * ticket's address, asks the server, and shows the verdict; the ticket is checked in. A code that
     * is not a ticket's address is refused in the page. What is held is the app's own path from a
     * code to a verdict, which a script that never starts or that lost a value the server wrote into
     * it would break.
     */
    public function test_the_scanner_checks_in_a_ticket_it_is_handed(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $role = $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');
        $role->timezone = 'UTC';
        $role->save();

        $event = new Event;
        $event->user_id = $owner->id;
        $event->creator_role_id = $role->id;
        $event->name = 'Jazz Night';
        $event->slug = 'jazz-night';
        $event->starts_at = Carbon::now('UTC')->format('Y-m-d H:i:s');
        $event->duration = 3;
        $event->tickets_enabled = true;
        $event->ticket_currency_code = 'USD';
        $event->save();
        $event->roles()->attach($role->id, ['is_accepted' => true]);

        $ticket = new Ticket;
        $ticket->event_id = $event->id;
        $ticket->type = 'Balcony';
        $ticket->quantity = 50;
        $ticket->price = 0;
        $ticket->save();

        $sale = new Sale;
        $sale->event_id = $event->id;
        $sale->subdomain = 'lisasimpson';
        $sale->name = 'Ned Flanders';
        $sale->email = 'ned@gmail.com';
        $sale->event_date = $event->fresh()->saleEventDateFromStartsAt();
        $sale->status = 'paid';
        $sale->payment_method = 'cash';
        $sale->payment_amount = 0;
        $sale->secret = strtolower(Str::random(32));
        $sale->save();
        $line = new SaleTicket;
        $line->sale_id = $sale->id;
        $line->ticket_id = $ticket->id;
        $line->quantity = 1;
        $line->seats = json_encode([1 => null]);
        $line->save();
        Cache::flush();

        $code = route('ticket.view', ['event_id' => UrlUtils::encodeId($event->id), 'secret' => $sale->secret]);

        $this->browse(function (Browser $browser) use ($owner, $code) {
            $this->watchErrors($browser);
            $browser->loginAs($owner)->visit('/scan')
                ->waitFor('#app .scan-stage')
                ->waitUntil('document.getElementById("app").__vue_app__ !== undefined', 10);

            // The root component, as the production build leaves it on the mounted element.
            $vm = 'document.getElementById("app")._vnode.component.proxy';
            $browser->script($vm.'.onDecode("not a ticket");');
            $browser->waitUntil($vm.'.result && '.$vm.'.result.state === "done"', 10);
            $this->assertSame(['error', 'error'], $browser->script('return ['.$vm.'.result.verdict, '.$vm.'.tone];')[0], 'a code that is not a ticket\'s address');
            // Cleared by hand: Scan again would start the camera, which a test browser does not have.
            $browser->script($vm.'.result = null;');

            $browser->script($vm.'.onDecode('.json_encode($code).');');
            $browser->waitUntil($vm.'.result && '.$vm.'.result.state === "done"', 15);
            $this->assertSame(['checked_in', 'success'], $browser->script('return ['.$vm.'.result.verdict, '.$vm.'.tone];')[0]);
            $this->assertStringContainsString('Ned Flanders', $browser->script('return document.getElementById("app").textContent;')[0]);
            $this->assertNoErrors($browser, 'scanner');
        });

        $seats = json_decode((string) SaleTicket::query()->where('sale_id', $sale->id)->value('seats'), true);
        $this->assertNotNull($seats[1] ?? null, 'the ticket is checked in');
    }

    /**
     * The backup tool on the settings page (profile/partials/backup-restore-form, a Vue app of its
     * own): an address that names one of its two rows opens that row, which is where the Help link
     * and the user guide point. The page's own start-up rewrites the address to the section's, so
     * the tool must read the address it was opened with, not the one it finds later.
     */
    public function test_the_backup_tool_opens_the_row_an_address_names(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');

        $this->browse(function (Browser $browser) use ($owner) {
            $this->watchErrors($browser);
            foreach (['export' => 'import', 'import' => 'export'] as $tab => $other) {
                $browser->loginAs($owner)->visit('/settings?row='.$tab.'#backup-tab-'.$tab)
                    ->waitFor('#backup-tab-'.$tab, 10)
                    ->assertAttribute('#backup-app button.event-subrow[data-tab="'.$tab.'"]', 'aria-expanded', 'true')
                    ->assertAttribute('#backup-app button.event-subrow[data-tab="'.$other.'"]', 'aria-expanded', 'false')
                    ->assertMissing('#backup-tab-'.$other);
                $this->assertNoErrors($browser, 'backup '.$tab);
            }
            // The export row lists the account's schedule, ticked.
            $this->assertSame([true], $browser->script('return Array.prototype.map.call(document.querySelectorAll("#backup-app input[type=checkbox][value]"), function (b) { return b.checked; }).slice(0, 1);')[0] ?? null);
        });
    }

    /**
     * The settings page's profile card (profile/partials/update-profile-information-form): a picture
     * picked for the profile is named and shown before it is saved, and one that is not square says
     * so in the page's notice; the Localization row says what it holds. These run from the card's own
     * script, which starts beside the settings page's start-up and must not depend on its order.
     */
    public function test_the_profile_card_previews_a_picked_picture_and_says_what_its_rows_hold(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');

        $this->browse(function (Browser $browser) use ($owner) {
            $this->watchErrors($browser);
            $browser->loginAs($owner)->visit('/settings#section-profile')
                ->waitFor('#name', 10)
                ->waitUntil('window.FormKit && window.FormKit.isArmed()', 10);

            $summary = trim($browser->script('return document.querySelector(\'button.profile-tab[data-tab="localization"] .event-row-summary\').textContent;')[0]);
            $this->assertNotSame('', $summary, 'the Localization row says what it holds');

            $browser->script('
                var canvas = document.createElement("canvas");
                canvas.width = 40; canvas.height = 20;
                canvas.getContext("2d").fillRect(0, 0, 40, 20);
                var bytes = atob(canvas.toDataURL("image/png").split(",")[1]);
                var array = new Uint8Array(bytes.length);
                for (var i = 0; i < bytes.length; i++) { array[i] = bytes.charCodeAt(i); }
                var data = new DataTransfer();
                data.items.add(new File([array], "wide.png", { type: "image/png" }));
                var input = document.getElementById("profile_image");
                input.files = data.files;
                input.dispatchEvent(new Event("change", { bubbles: true }));
            ');
            $browser->waitUntil('! document.getElementById("profile_image_size_warning").hidden', 10);
            $this->assertSame('wide.png', trim($browser->script('return document.getElementById("profile_image_filename").textContent;')[0]));
            $this->assertStringStartsWith('data:image/png', $browser->script('return document.getElementById("profile_image_preview").src;')[0]);
            $this->assertStringContainsString(__('messages.image_not_square'), $browser->script('return document.getElementById("profile_image_size_warning").textContent;')[0]);
            $this->assertNoErrors($browser, 'profile card');
        });
    }

    /** A ticketed event on the schedule, with one ticket type, for the sales page's journeys. */
    private function salesEvent(User $owner, Role $role): array
    {
        $event = new Event;
        $event->user_id = $owner->id;
        $event->creator_role_id = $role->id;
        $event->name = 'Jazz Night';
        $event->slug = 'jazz-night';
        $event->starts_at = Carbon::now()->addDays(10)->setTime(19, 0)->format('Y-m-d H:i:s');
        $event->duration = 2;
        $event->tickets_enabled = true;
        $event->ticket_currency_code = 'USD';
        $event->save();
        $event->roles()->attach($role->id, ['is_accepted' => true]);

        $ticket = new Ticket;
        $ticket->event_id = $event->id;
        $ticket->type = 'Balcony';
        $ticket->quantity = 500;
        $ticket->price = 0;
        $ticket->save();

        return [$event->fresh(), $ticket];
    }

    private function salesSale(Event $event, Ticket $ticket, string $name, array $extra = []): Sale
    {
        $sale = new Sale;
        $sale->forceFill($extra + [
            'event_id' => $event->id,
            'subdomain' => 'lisasimpson',
            'name' => $name,
            'email' => Str::slug($name).'@gmail.com',
            'event_date' => $event->saleEventDateFromStartsAt(),
            'status' => 'paid',
            'payment_method' => 'cash',
            'payment_amount' => 0,
            'secret' => strtolower(Str::random(32)),
        ]);
        $sale->save();
        $line = new SaleTicket;
        $line->sale_id = $sale->id;
        $line->ticket_id = $ticket->id;
        $line->quantity = 1;
        $line->seats = json_encode([1 => null]);
        $line->save();

        return $sale;
    }

    /** The text of the rows of one list on the sales page, each row's first cell. */
    private function firstCells(Browser $browser, string $table): array
    {
        return $browser->script('return Array.prototype.map.call(document.querySelectorAll("'.$table.' table.page-table tbody tr"), function (r) { var c = r.querySelector("td"); return c ? c.textContent.trim() : ""; });')[0];
    }

    /**
     * The sales page (ticket/sales) with all of its tabs: the Waitlist and Feedback panes are
     * fetched the first time their tab is pressed, sorted by a heading (the page's sort handler,
     * which sits outside the tabs' own code and calls their loaders), paged by their own links,
     * and act on a row (Remove someone waiting, Resend a feedback request). An address that names
     * a tab opens it as the page loads.
     */
    public function test_the_sales_page_tabs_load_sort_page_and_act(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $role = $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');
        [$event, $ticket] = $this->salesEvent($owner, $role);
        $date = $event->saleEventDateFromStartsAt();

        // 51 waiting, one page and one more: the oldest is the one the second page holds.
        TicketWaitlist::forceCreate(['event_id' => $event->id, 'event_date' => $date, 'name' => 'Zelda Oldest', 'email' => 'zelda@gmail.com',
            'subdomain' => 'lisasimpson', 'status' => 'waiting', 'locale' => 'en', 'created_at' => now()->subHours(5), 'updated_at' => now()]);
        foreach (range(1, 50) as $i) {
            TicketWaitlist::forceCreate(['event_id' => $event->id, 'event_date' => $date, 'name' => sprintf('Waiter %02d', $i), 'email' => 'waiter'.$i.'@gmail.com',
                'subdomain' => 'lisasimpson', 'status' => 'waiting', 'locale' => 'en', 'created_at' => now()->subMinutes(60 - $i), 'updated_at' => now()]);
        }

        // 51 answers, the same shape, and one guest asked who has not answered.
        foreach (array_merge(['Oldest Rater'], array_map(fn ($i) => sprintf('Rater %02d', $i), range(1, 50))) as $n => $name) {
            $sale = $this->salesSale($event, $ticket, $name, ['feedback_sent_at' => now()->subDays(2)]);
            $feedback = new EventFeedback;
            $feedback->forceFill(['event_id' => $event->id, 'sale_id' => $sale->id, 'event_date' => $date, 'rating' => 4, 'comment' => 'Lovely '.$name,
                'created_at' => now()->subMinutes(120 - $n), 'updated_at' => now()]);
            $feedback->save();
        }
        $this->salesSale($event, $ticket, 'Awaiting Buyer', ['feedback_sent_at' => now()->subDay()]);
        Cache::flush();

        $this->browse(function (Browser $browser) use ($owner) {
            $this->watchErrors($browser);
            $browser->loginAs($owner)->visit('/sales')->waitFor('#sales-tabs');
            $browser->script('window.confirm = function () { return true; };');

            // Waitlist: pressed, fetched, newest first.
            $browser->click('#tab-waitlist');
            $browser->waitUsing(10, 100, fn () => count($this->firstCells($browser, '#waitlist-table')) === 50, 'The waitlist was never fetched.');
            $browser->assertAttribute('#tab-waitlist', 'aria-selected', 'true');
            $this->assertFalse($browser->script('return document.getElementById("waitlist-panel").hidden;')[0]);
            $this->assertStringContainsString('Waiter 50', $this->firstCells($browser, '#waitlist-table')[0]);

            // Sorted by name: the page's sort handler asks the waitlist again.
            $browser->script('document.querySelector("#waitlist-table [data-sort=\"name\"]").click();');
            $browser->waitUsing(10, 100, fn () => str_contains($this->firstCells($browser, '#waitlist-table')[0] ?? '', 'Waiter 01'), 'The waitlist was never sorted.');

            // Its second page, fetched in place, holds the one left.
            $browser->script('Array.prototype.find.call(document.querySelectorAll("#waitlist-table nav[role=navigation] a"), function (a) { return /[?&]page=2/.test(a.href); }).click();');
            $browser->waitUsing(10, 100, fn () => count($this->firstCells($browser, '#waitlist-table')) === 1, 'The waitlist\'s second page never came.');
            $this->assertStringContainsString('Zelda Oldest', $this->firstCells($browser, '#waitlist-table')[0]);
            $this->assertStringContainsString('/sales', $browser->driver->getCurrentURL(), 'paged in place');

            // Removed: the row's own button, the server, a toast, the list asked again.
            $browser->script('document.querySelector("#waitlist-table .js-waitlist-remove").click();');
            $browser->waitUsing(10, 100, fn () => TicketWaitlist::query()->count() === 50, 'Remove never reached the server.');
            $browser->waitUsing(10, 100, fn () => str_contains($browser->script('return Array.prototype.map.call(document.querySelectorAll(".toastify"), function (t) { return t.textContent; }).join(" ");')[0], __('messages.waitlist_removed')), 'No toast said it was removed.');
            $this->assertNoErrors($browser, 'waitlist tab');

            // Feedback: pressed, fetched, newest first, with the guest still to answer.
            $browser->click('#tab-feedback');
            $browser->waitFor('#feedback-table [data-resend-feedback]', 10);
            $this->assertTrue($browser->script('return document.getElementById("waitlist-panel").hidden;')[0]);
            $this->assertStringContainsString('Rater 50', $browser->script('return document.getElementById("feedback-table").textContent;')[0]);

            // Sorted by who answered, then its second page: the last name in that order.
            $browser->script('document.querySelector("#feedback-table [data-sort=\"attendee_name\"]").click();');
            $browser->waitUsing(10, 100, fn () => str_contains(implode('|', $this->firstCells($browser, '#feedback-table')), 'Oldest Rater'), 'The feedback was never sorted.');
            $browser->script('Array.prototype.find.call(document.querySelectorAll("#feedback-table nav[role=navigation] a"), function (a) { return /feedback_page=2/.test(a.href); }).click();');
            $browser->waitUsing(10, 100, fn () => ! str_contains($browser->script('return document.getElementById("feedback-table").textContent;')[0], 'Rater 49'), 'The feedback\'s second page never came.');
            $this->assertStringContainsString('Lovely Rater 50', $browser->script('return document.getElementById("feedback-table").textContent;')[0]);

            // Resend: the server answers (sent, or this install sends no mail) and the page says so.
            $browser->script('document.querySelectorAll(".toastify").forEach(function (t) { t.remove(); });');
            $browser->script('document.querySelector("#feedback-table [data-resend-feedback]").click();');
            $browser->waitUsing(10, 100, function () use ($browser) {
                $said = $browser->script('return Array.prototype.map.call(document.querySelectorAll(".toastify"), function (t) { return t.textContent; }).join(" ");')[0];

                return str_contains($said, __('messages.email_not_configured')) || str_contains($said, __('messages.email_sent_successfully'));
            }, 'Resend never said what happened.');
            $this->assertNoErrors($browser, 'feedback tab');

            // An address that names a tab opens it on arrival.
            $browser->visit('/sales?tab=feedback')->waitFor('#feedback-table [data-resend-feedback]', 10)
                ->assertAttribute('#tab-feedback', 'aria-selected', 'true')
                ->assertAttribute('#tab-sales', 'aria-selected', 'false');
            $this->assertNoErrors($browser, 'feedback by address');
        });
    }

    /**
     * The sales page as an account that runs no schedule (no tabs at all: the page's tab code is
     * left out) and as an owner with no one waiting (tabs, but no Waitlist tab): the list's own
     * controls still answer, and the parts left out do not run.
     */
    public function test_the_sales_page_without_tabs_or_a_waitlist(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $role = $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');
        [$event, $ticket] = $this->salesEvent($owner, $role);
        $this->salesSale($event, $ticket, 'Ned Flanders');
        $buyer = $this->person('Bart Simpson', 'bart@gmail.com');
        Cache::flush();

        $this->browse(function (Browser $browser) use ($owner, $buyer) {
            $this->watchErrors($browser);

            $browser->loginAs($buyer)->visit('/sales')->waitFor('#filter')
                ->assertMissing('#sales-tabs')
                ->assertMissing('#export-sales');
            $this->assertTrue($browser->script('return document.getElementById("clear-filter").hidden;')[0]);
            $browser->type('#filter', 'Ned');
            $this->assertFalse($browser->script('return document.getElementById("clear-filter").hidden;')[0], 'typing shows Clear');
            $browser->script('document.getElementById("clear-filter").click();');
            $this->assertTrue($browser->script('return document.getElementById("clear-filter").hidden;')[0]);
            $this->assertSame('', $browser->value('#filter'));
            $this->assertNoErrors($browser, 'sales without tabs');

            $browser->logout();
            $browser->loginAs($owner)->visit('/sales')->waitFor('#sales-tabs')
                ->assertMissing('#tab-waitlist')
                ->assertPresent('#tab-feedback');
            $browser->waitForText('Ned Flanders', 10);
            // The filter asks the server again: a name nobody has empties the list.
            $browser->type('#filter', 'Nobody Here');
            $browser->waitUsing(10, 100, fn () => ! str_contains($browser->script('return document.getElementById("sales-table").textContent;')[0], 'Ned Flanders'), 'The filter never asked again.');
            $browser->click('#tab-feedback');
            $browser->waitUsing(10, 100, fn () => $browser->script('return document.getElementById("feedback-table").children.length > 0;')[0], 'The feedback was never fetched.');
            $this->assertNoErrors($browser, 'sales without a waitlist');
        });
    }

    /**
     * An order's menu has Send email, which mails the buyer their tickets again. On an install that
     * sends no mail the server answers 422 with the reason ("set up email first"), as the Feedback
     * tab's resend shows it; this one threw on any answer that was not 200, so it said only "Failed
     * to send email" and put "Request failed" in the console.
     */
    public function test_the_order_menus_send_email_says_what_the_server_said(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $role = $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');
        [$event, $ticket] = $this->salesEvent($owner, $role);
        $sale = $this->salesSale($event, $ticket, 'Ned Flanders');
        Cache::flush();

        $this->browse(function (Browser $browser) use ($owner, $sale) {
            $this->watchErrors($browser);
            $browser->loginAs($owner)->visit('/sales')->waitForText('Ned Flanders', 10);
            $id = UrlUtils::encodeId($sale->id);
            $browser->script('document.querySelector("[data-resend-email=\"'.$id.'\"]").click();');

            $toasts = fn () => $browser->script('return Array.prototype.map.call(document.querySelectorAll(".toastify"), function (t) { return t.textContent; }).join(" ");')[0];
            $browser->waitUsing(10, 100, fn () => $toasts() !== '', 'Send email never said anything.');
            $said = $toasts();
            $this->assertTrue(str_contains($said, __('messages.email_not_configured')) || str_contains($said, __('messages.email_sent_successfully')), 'Send email said: '.$said);
            $this->assertNoErrors($browser, 'send email');
        });
    }

    /**
     * The agenda scanner (event/scan-agenda, its Vue app). A test browser has no camera and the
     * picture would be read by an outside service, so both are stood in for in the browser before
     * the page loads: the camera is a drawn canvas, and the request that reads the picture answers
     * from here, first "too many requests" and then two parts. What is held is the app's own path:
     * the camera starts, a picture is taken and sent with the event and the schedule's prompt, the
     * refusal is said and the camera offered again, the parts come back as rows, one is added by
     * hand, and Save stores them on the event at the server.
     */
    public function test_the_agenda_scanner_reads_a_picture_and_saves_its_parts(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $role = $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');
        $role->agenda_ai_prompt = 'Read the timetable';
        $role->save();
        [$event] = $this->salesEvent($owner, $role);
        Cache::flush();

        $this->browse(function (Browser $browser) use ($owner, $event) {
            $this->watchErrors($browser);
            $browser->driver->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', [
                'cmd' => 'Page.addScriptToEvaluateOnNewDocument',
                'params' => ['source' => <<<'JS'
                    (function () {
                        var canvas = null;
                        function picture() {
                            if (! canvas) {
                                canvas = document.createElement('canvas');
                                canvas.width = 320; canvas.height = 240;
                                setInterval(function () {
                                    var ctx = canvas.getContext('2d');
                                    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, 320, 240);
                                    ctx.fillStyle = '#000'; ctx.fillText('19:00 Opening act ' + Date.now(), 20, 40);
                                }, 50);
                            }
                            return canvas.captureStream(10);
                        }
                        if (navigator.mediaDevices) {
                            navigator.mediaDevices.getUserMedia = function () { return Promise.resolve(picture()); };
                            navigator.mediaDevices.enumerateDevices = function () {
                                return Promise.resolve([{ kind: 'videoinput', deviceId: 'lanei-camera', label: 'Test camera', groupId: 'g' }]);
                            };
                        }
                        var sent = window.__laneIParse = [];
                        var realFetch = window.fetch;
                        window.fetch = function (url, options) {
                            if (String(url).indexOf('/parse-event-parts') === -1) {
                                return realFetch.apply(this, arguments);
                            }
                            var seen = {};
                            options.body.forEach(function (value, key) { seen[key] = typeof value === 'string' ? value : 'file:' + value.size; });
                            sent.push(seen);
                            if (sent.length === 1) {
                                return Promise.resolve(new Response('{}', { status: 429, headers: { 'Content-Type': 'application/json' } }));
                            }
                            return Promise.resolve(new Response(JSON.stringify({ parts: [
                                { name: 'Opening act', description: 'Warm up', start_time: '19:00', end_time: '19:30' },
                                { name: 'Main set', start_time: '19:45', end_time: '21:00' },
                            ] }), { status: 200, headers: { 'Content-Type': 'application/json' } }));
                        };
                    })();
                JS],
            ]);

            $press = fn (string $text) => $browser->script('Array.prototype.find.call(document.querySelectorAll("#scan-agenda-app button"), function (b) { return b.textContent.indexOf('.json_encode($text).') !== -1; }).click();');
            $videoReady = 'var v = document.querySelector("#scan-agenda-app video"); return !! (v && v.videoWidth > 0);';

            $browser->loginAs($owner)->visit('/lisasimpson/scan-agenda')->waitFor('#scan-agenda-app button', 10);
            $this->assertStringContainsString('Jazz Night', $browser->script('return document.getElementById("scan-agenda-app").textContent;')[0], 'the event is chosen');

            $press(__('messages.start_camera'));
            $browser->waitUsing(10, 100, fn () => $browser->script($videoReady)[0], 'The camera never started.');
            $press(__('messages.capture_photo'));

            // Refused for now: said in the page, and the camera is offered again.
            $browser->waitForText(__('messages.ai_rate_limit'), 10);
            $this->assertSame(['console.error: Parse error: Error: '.__('messages.ai_rate_limit')], array_map(fn ($e) => preg_replace('/\n.*/s', '', $e), $browser->script('return window.__laneIErrors;')[0]), 'the refusal is the only error, logged as the page logs it');
            $browser->script('window.__laneIErrors.length = 0;');

            $press(__('messages.start_camera'));
            $browser->waitUsing(10, 100, fn () => $browser->script($videoReady)[0], 'The camera never started again.');
            $press(__('messages.capture_photo'));
            $browser->waitUsing(10, 100, fn () => in_array('Main set', $browser->script('return Array.prototype.map.call(document.querySelectorAll("#scan-agenda-app input[type=text]"), function (i) { return i.value; });')[0], true), 'The parts never came back as rows.');

            $sent = $browser->script('return window.__laneIParse;')[0];
            $this->assertCount(2, $sent);
            $this->assertSame(UrlUtils::encodeId($event->id), $sent[1]['event_id']);
            $this->assertSame('Read the timetable', $sent[1]['ai_prompt']);
            $this->assertStringStartsWith('file:', $sent[1]['parts_image']);
            // The schedule keeps no picture of its agendas (agenda_save_image unset), so none is asked for.
            // (The driver hands the object back with its keys sorted.)
            $this->assertSame(['ai_prompt', 'event_id', 'parts_image'], array_keys($sent[1]));

            // One more, typed.
            $press('+ '.__('messages.add'));
            $browser->script('
                var names = document.querySelectorAll("#scan-agenda-app input[placeholder=\"'.__('messages.name').'\"]");
                var last = names[names.length - 1];
                last.value = "Encore"; last.dispatchEvent(new Event("input", { bubbles: true }));
            ');
            $browser->pause(100);
            $this->assertNoErrors($browser, 'agenda scanner');

            $press(__('messages.save'));
            $browser->waitUsing(15, 200, fn () => EventPart::query()->where('event_id', $event->id)->count() === 3, 'Save never stored the parts.');
            $browser->waitUsing(10, 100, fn () => str_contains($browser->driver->getCurrentURL(), '#gp-agenda'), 'Save never went on to the event\'s agenda.');
        });

        $parts = EventPart::query()->where('event_id', $event->id)->orderBy('sort_order')->get();
        $this->assertSame(['Opening act', 'Main set', 'Encore'], $parts->pluck('name')->all());
        $this->assertSame('Warm up', $parts[0]->description);
        $this->assertSame('19:00', substr((string) $parts[0]->start_time, 0, 5));
    }

    /**
     * A type that already has a date override opens in the Appointments tab's editor
     * (role/partials/appointment-editor) with that date in the same date picker a new override
     * row gets ("M j, Y" shown, Y-m-d posted), and Save keeps it. The editor's script ran while
     * the page was being read, before app.js had brought flatpickr, so the saved dates were left
     * plain text boxes holding "2027-03-01" while an added row had a calendar.
     */
    public function test_a_saved_override_date_opens_with_its_date_picker(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $role = $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');
        $type = new AppointmentType;
        $type->role_id = $role->id;
        $type->name = 'Saxophone lesson';
        $type->slug = 'saxophone-lesson';
        $type->duration_minutes = 30;
        $type->weekly_windows = array_fill_keys(['1', '2', '3', '4', '5'], [['start' => '09:00', 'end' => '17:00']]);
        $type->date_overrides = ['2027-03-01' => [], '2027-03-02' => [['start' => '10:00', 'end' => '12:00']]];
        $type->price = 0;
        $type->payment_method = 'cash';
        $type->is_active = true;
        $type->save();
        $url = '/lisasimpson/appointments?edit='.$type->hashedId();

        $this->browse(function (Browser $browser) use ($owner, $url) {
            $this->watchErrors($browser);
            $browser->loginAs($owner)->visit($url)->waitFor('#appt-editor-form');
            // Once the page has finished loading, so a picker given late is still counted. A row's
            // first date box is the one Save reads; the picker draws a second, which shows the date.
            $browser->waitUsing(10, 100, fn () => $browser->script('return document.readyState === "complete" && typeof window.flatpickr === "function";')[0], 'The page never finished loading.');

            $dates = fn () => $browser->script('return Array.prototype.map.call(document.querySelectorAll("#date-overrides .override-row"), function (r) { var i = r.querySelector(".appt-override-date"); return [i.value, !! i._flatpickr, i._flatpickr && i._flatpickr.altInput ? i._flatpickr.altInput.value : null]; });')[0];
            $this->assertSame([['2027-03-01', true, 'Mar 1, 2027'], ['2027-03-02', true, 'Mar 2, 2027']], $dates(), 'A saved override date has no date picker.');

            $browser->script('document.getElementById("add-override").click();');
            $added = $dates()[2] ?? null;
            $this->assertSame(['', true], $added ? [$added[0], $added[1]] : null, 'An added override row has no date picker.');

            $this->assertNoErrors($browser, 'appointment editor');
            $browser->script('document.querySelector("#appt-editor-form button[type=submit]").click();');
            $browser->waitUsing(15, 200, fn () => ! str_contains($browser->driver->getCurrentURL(), 'edit='), 'Save never left the editor.');
        });

        $this->assertEquals(['2027-03-01' => [], '2027-03-02' => [['start' => '10:00', 'end' => '12:00']]], $type->fresh()->date_overrides);
    }

    /**
     * A new type in the Appointments tab's editor (role/partials/appointment-editor), every control
     * its script drives: a duration chip writes the minutes and a typed number lights its chip; a
     * day gets a second range, is copied onto the week, and a day switched off can no longer be
     * copied from; an override date is opened, given hours and a second one left closed; the
     * location type shows its own field only; Paid shows the amount and the methods and Free posts
     * a zero; asking for a phone offers requiring it; the host names the hours; a change arms the
     * leave guard. Save stores what the page showed.
     */
    public function test_the_appointment_editor_sets_up_a_type_and_saves_it(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $role = $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');

        $this->browse(function (Browser $browser) use ($owner) {
            $this->watchErrors($browser);
            $browser->loginAs($owner)->visit('/lisasimpson/appointments?new=1')->waitFor('#appt-editor-form');
            $browser->waitUsing(10, 100, fn () => $browser->script('return document.readyState === "complete";')[0], 'The page never finished loading.');
            $run = fn (string $js) => $browser->script($js)[0] ?? null;
            $leaveAsks = fn () => $run('var e = new Event("beforeunload", { cancelable: true }); window.dispatchEvent(e); return e.defaultPrevented;');
            $this->assertFalse($leaveAsks(), 'The leave guard asked before anything changed.');
            // A change event alone arms it, and so does an input event alone; saving disarms it
            // (a submit event that is not a real one runs the page's listeners without leaving).
            $saved = fn () => $run('document.getElementById("appt-editor-form").dispatchEvent(new Event("submit", { cancelable: true }));');
            $run('document.getElementById("slot_interval_minutes").dispatchEvent(new Event("change", { bubbles: true }));');
            $this->assertTrue($leaveAsks(), 'A change event did not arm the leave guard.');
            $saved();
            $this->assertFalse($leaveAsks(), 'Saving left the leave guard armed.');
            $run('document.getElementById("appt_name").dispatchEvent(new Event("input", { bubbles: true }));');
            $this->assertTrue($leaveAsks(), 'An input event did not arm the leave guard.');
            $saved();

            // Duration: a chip writes the number, a typed number lights its chip.
            $pressed = fn () => $run('return Array.prototype.filter.call(document.querySelectorAll(".duration-chip"), function (c) { return c.classList.contains("bg-white"); }).map(function (c) { return c.dataset.duration; });');
            $this->assertSame(['30'], $pressed());
            $run('document.querySelector(".duration-chip[data-duration=\'60\']").click();');
            $this->assertSame('60', $run('return document.getElementById("duration_minutes").value;'));
            $this->assertSame(['60'], $pressed());
            $run('var d = document.getElementById("duration_minutes"); d.value = "45"; d.dispatchEvent(new Event("input", { bubbles: true }));');
            $this->assertSame(['45'], $pressed());

            // Weekly hours: Monday gets a second range and is copied onto the week.
            $day = fn (string $n) => 'document.querySelector("#weekly-hours .day-row[data-day=\''.$n.'\']")';
            $copyOff = fn () => $run('return Array.prototype.map.call(document.querySelectorAll("#weekly-hours .day-row"), function (r) { return r.dataset.day + ":" + (r.querySelector(".copy-to-days").disabled ? "off" : "on"); });');
            $this->assertSame(['1:on', '2:on', '3:on', '4:on', '5:on', '6:off', '0:off'], $copyOff());
            // A range added to a day that is off switches the day on.
            $run($day('0').'.querySelector(".add-range").click();');
            $this->assertSame([true, 1], $run('var r = '.$day('0').'; return [r.querySelector(".day-enabled").checked, r.querySelectorAll(".range-row").length];'));
            $this->assertSame(['1:on', '2:on', '3:on', '4:on', '5:on', '6:off', '0:on'], $copyOff());
            $run($day('1').'.querySelector(".add-range").click();');
            $run('var rows = '.$day('1').'.querySelectorAll(".range-row"); rows[0].querySelector(".range-end").value = "12:00"; rows[1].querySelector(".range-start").value = "18:00"; rows[1].querySelector(".range-end").value = "20:00";');
            $run($day('1').'.querySelector(".copy-to-days").click();');
            $this->assertSame(['1:on', '2:on', '3:on', '4:on', '5:on', '6:on', '0:on'], $copyOff());
            $run($day('6').'.querySelector(".day-enabled").click();');
            $this->assertSame(['1:on', '2:on', '3:on', '4:on', '5:on', '6:off', '0:on'], $copyOff());
            $run($day('2').'.querySelectorAll(".remove-range")[1].click();');

            // Date overrides: one with hours, one closed, one added and removed.
            $run('var b = document.getElementById("add-override"); b.click(); b.click(); b.click();');
            $this->assertSame(3, $run('return document.querySelectorAll("#date-overrides .override-row").length;'));
            $run('document.querySelectorAll("#date-overrides .override-row")[2].querySelector(".remove-override").click();');
            $this->assertSame(2, $run('return document.querySelectorAll("#date-overrides .override-row").length;'));
            $run('var rows = document.querySelectorAll("#date-overrides .override-row"); rows[0].querySelector(".appt-override-date")._flatpickr.setDate("2027-04-05", true); rows[1].querySelector(".appt-override-date")._flatpickr.setDate("2027-04-06", true);');
            $first = 'document.querySelectorAll("#date-overrides .override-row")[0]';
            $closedParts = fn () => $run('var r = '.$first.'; return [r.querySelector(".ranges").classList.contains("hidden"), r.querySelector(".add-range").classList.contains("hidden")];');
            $this->assertSame([true, true], $closedParts());
            $run($first.'.querySelector(".override-closed").click();');
            $this->assertSame([false, false], $closedParts());
            $run($first.'.querySelector(".add-range").click();');
            $run('var rr = '.$first.'.querySelector(".range-row"); rr.querySelector(".range-start").value = "13:00"; rr.querySelector(".range-end").value = "15:00";');
            // The second is given hours and closed again: closed posts no hours, whatever is under it.
            $second = 'document.querySelectorAll("#date-overrides .override-row")[1]';
            $run($second.'.querySelector(".override-closed").click(); '.$second.'.querySelector(".add-range").click(); '.$second.'.querySelector(".override-closed").click();');
            $this->assertSame([1, true], $run('var r = '.$second.'; return [r.querySelectorAll(".range-row").length, r.querySelector(".ranges").classList.contains("hidden")];'));

            // Location: the chosen type's field only, the others switched off.
            $locs = fn () => $run('return ["location_address", "location_url", "location_phone"].map(function (id) { var f = document.getElementById(id); return id + ":" + (f.disabled ? "off" : "on") + ":" + f.closest(".loc-group").style.display; });');
            $this->assertSame(['location_address:on:block', 'location_url:off:none', 'location_phone:off:none'], $locs());
            $run('document.querySelector("input[name=location_type][value=online]").click();');
            $this->assertSame(['location_address:off:none', 'location_url:on:block', 'location_phone:off:none'], $locs());
            $run('document.getElementById("location_url").value = "https://meet.example.com/lisa";');

            // Price: Paid shows the amount and the methods, Free posts a zero and hides them.
            $priceShown = fn () => $run('return [document.getElementById("price-fields").style.display, document.getElementById("payment-methods").style.display, Array.prototype.filter.call(document.querySelectorAll(".price-mode-chip"), function (c) { return c.classList.contains("bg-white"); }).map(function (c) { return c.dataset.priceMode; }).join()];');
            $this->assertSame(['none', 'none', 'free'], $priceShown());
            $run('document.querySelector(".price-mode-chip[data-price-mode=paid]").click();');
            $this->assertSame(['', '', 'paid'], $priceShown());
            $run('document.getElementById("price_input").value = "20";');
            $run('document.querySelector(".price-mode-chip[data-price-mode=free]").click();');
            $this->assertSame(['none', 'none', 'free'], $priceShown());
            $this->assertSame('0', $run('return document.getElementById("price_input").value;'));
            $run('document.querySelector(".price-mode-chip[data-price-mode=paid]").click(); document.getElementById("price_input").value = "20"; document.getElementById("currency_code").value = "USD";');

            // The phone: requiring it is offered once it is asked for.
            $this->assertTrue($run('return document.getElementById("require-phone-row").classList.contains("hidden");'));
            $run('document.getElementById("ask_phone").click();');
            $this->assertFalse($run('return document.getElementById("require-phone-row").classList.contains("hidden");'));
            $run('document.getElementById("require_phone").click();');

            // The host names the hours, the help line and what guests see.
            $this->assertSame(__('messages.appointments_weekly_hours'), $run('return document.getElementById("appt-hours-heading").textContent;'));
            $run('var s = document.getElementById("host_user_id"); s.value = '.json_encode(UrlUtils::encodeId($owner->id)).'; s.dispatchEvent(new Event("change", { bubbles: true }));');
            $this->assertSame([
                __('messages.appointments_host_hours', ['name' => 'Lisa Simpson']),
                __('messages.appointments_host_help', ['name' => 'Lisa Simpson']),
                __('messages.appointments_host_guests_see', ['text' => __('messages.appointments_with_host', ['name' => 'Lisa Simpson'])]),
                false,
            ], $run('return [document.getElementById("appt-hours-heading").textContent, document.getElementById("appt-host-help").textContent, document.getElementById("appt-host-guests").textContent, document.getElementById("appt-host-more").classList.contains("hidden")];'));

            $this->assertTrue($leaveAsks(), 'A change did not arm the leave guard.');
            // Cancel leaves through the app-wide flag, and saving disarms the guard: a submit event
            // that is not a real one runs the page's listeners without leaving it.
            $run('window._skipUnsavedWarning = true;');
            $this->assertFalse($leaveAsks(), 'The leave guard asked after Cancel.');
            $run('window._skipUnsavedWarning = false;');
            $run('document.getElementById("appt-editor-form").dispatchEvent(new Event("submit", { cancelable: true }));');
            $this->assertFalse($leaveAsks(), 'Saving left the leave guard armed.');
            $this->assertNoErrors($browser, 'appointment editor');
            $run('document.querySelector("#appt-editor-form button[type=submit]").click();');
            $browser->waitUsing(15, 200, fn () => ! str_contains($browser->driver->getCurrentURL(), 'new=1'), 'Save never left the editor.');
        });

        $type = AppointmentType::query()->where('role_id', $role->id)->sole();
        $both = [['start' => '09:00', 'end' => '12:00'], ['start' => '18:00', 'end' => '20:00']];
        $windows = $type->weekly_windows;
        ksort($windows);
        $this->assertEquals([0 => $both, 1 => $both, 2 => [$both[0]], 3 => $both, 4 => $both, 5 => $both, 6 => []], $windows);
        $this->assertEquals(['2027-04-05' => [['start' => '13:00', 'end' => '15:00']], '2027-04-06' => []], $type->date_overrides);
        $this->assertSame(45, (int) $type->duration_minutes);
        $this->assertSame(['online', 'https://meet.example.com/lisa', null], [$type->location_type, $type->location_url, $type->location_address]);
        $this->assertSame([20.0, 'USD', 'cash'], [(float) $type->price, $type->currency_code, $type->payment_method]);
        $this->assertSame([true, true], [(bool) $type->ask_phone, (bool) $type->require_phone]);
        $this->assertSame($owner->id, (int) $type->host_user_id);
    }

    /**
     * The settings page's own script (profile/edit): with nothing stored it opens the first
     * section and writes it into the address, holding the page at the top while it loads; a
     * section pressed (in the list or a phone's header) is shown alone, marked in both, written
     * into the address and remembered for the next visit; an address changed in place opens what
     * it names; ?tab= opens a row of the profile and ?highlight= rings the field it names; a
     * [data-reveal] link shows and hides what it names and puts the cursor in it; a form saved
     * from inside a row opens that row again on the next page, once, and a save called off is
     * not remembered. What ProfileTest holds already (an address naming a row, a field or a
     * block, a refused save, the dots) is not repeated here.
     */
    public function test_the_settings_page_opens_remembers_and_reopens_its_sections(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');
        Webhook::create(['user_id' => $owner->id, 'url' => 'https://hooks.example.org/in', 'secret' => 's1', 'is_active' => true]);

        $this->browse(function (Browser $browser) use ($owner) {
            $this->watchErrors($browser);
            $run = fn (string $js) => $browser->script($js)[0] ?? null;
            $settled = 'window._settingsLoading === false';
            $open = function (string $query) use ($browser, $settled) {
                $browser->visit('/settings?'.$query)->waitUntil('document.readyState === "complete" && '.$settled, 10);
            };
            $shown = fn () => $run('return Array.prototype.filter.call(document.querySelectorAll(".section-content"), function (s) { return s.style.display === "block"; }).map(function (s) { return s.id; });');
            $marked = fn () => $run('return [".section-nav-link.nav-active", ".mobile-section-header.active"].map(function (q) { return Array.prototype.map.call(document.querySelectorAll(q), function (a) { return a.dataset.section; }).join(); });');

            $browser->loginAs($owner)->visit('/settings?v=clear')->waitUntil('document.readyState === "complete" && '.$settled, 10);
            // The two keys rows used to be remembered by are cleared, since rows start closed.
            $run('localStorage.removeItem("lastSettingsSection"); sessionStorage.removeItem("settingsOpenRow"); localStorage.setItem("profileActiveTab", "localization"); localStorage.setItem("paymentActiveTab", "payment-url");');

            // Nothing stored: the first section, named in the address, the page at the top, the
            // profile's save bar with it.
            $open('v=1');
            $this->assertSame(['section-profile'], $shown());
            $this->assertSame(['section-profile', 'section-profile'], $marked());
            $this->assertSame(['#section-profile', 0, false], $run('return [window.location.hash, window.scrollY, document.getElementById("profile-save-bar-wrap").hidden];'));
            $this->assertSame([null, null], $run('return [localStorage.getItem("profileActiveTab"), localStorage.getItem("paymentActiveTab")];'));

            // A section pressed in the list: shown alone, marked, in the address, remembered.
            $run('document.querySelector(".section-nav-link[data-section=\'section-security\']").click();');
            $this->assertSame(['section-security'], $shown());
            $this->assertSame(['section-security', 'section-security'], $marked());
            $this->assertSame(['#section-security', 'section-security', true], $run('return [window.location.hash, localStorage.getItem("lastSettingsSection"), document.getElementById("profile-save-bar-wrap").hidden];'));
            $open('v=2');
            $this->assertSame(['section-security'], $shown(), 'The section visited last was not opened again.');

            // A phone's header, and an address changed in place.
            $run('document.querySelector(".mobile-section-header[data-section=\'section-developers\']").click();');
            $this->assertSame(['section-developers'], $shown());
            $this->assertSame(['section-developers', 'section-developers'], $marked());
            $run('window.location.hash = "#section-payment-methods";');
            $browser->waitUsing(5, 100, fn () => $shown() === ['section-payment-methods'], 'A changed address did not open its section.');

            // ?tab= opens a row of the profile; ?highlight= rings the field it names.
            $open('tab=localization');
            $this->assertSame(['section-profile'], $shown());
            $browser->assertAttribute('button.profile-tab[data-tab="localization"]', 'aria-expanded', 'true');
            // With another section remembered, so the profile is shown only because the field is in it.
            $run('document.querySelector(".section-nav-link[data-section=\'section-security\']").click();');
            $open('highlight=suggestions');
            $this->assertSame(['section-profile'], $shown());
            $this->assertTrue($run('return document.getElementById("suggestions-field").classList.contains("ring-2");'), 'The field was not ringed.');

            // A [data-reveal] link shows what it names, with the cursor in it, and hides it again.
            $browser->visit('/settings?v=3#section-webhooks')->waitFor('#section-webhooks', 10)->waitUntil($settled, 10);
            $reveal = fn () => $run('var f = document.getElementById("webhook-add-form"); var b = document.querySelector("[data-reveal=\'webhook-add-form\']"); return [f.hidden, b.getAttribute("aria-expanded"), document.activeElement ? document.activeElement.id : null];');
            $this->assertSame([true, 'false'], array_slice($reveal(), 0, 2));
            $run('document.querySelector("[data-reveal=\'webhook-add-form\']").click();');
            $this->assertSame([false, 'true', 'webhook_url_new'], $reveal());
            $run('document.querySelector("[data-reveal=\'webhook-add-form\']").click();');
            $this->assertSame([true, 'false'], array_slice($reveal(), 0, 2));

            // A form saved from inside a row: that row opens again on the next page, once. A submit
            // event is dispatched, not a real one, so nothing is posted; one called off is not kept.
            $browser->visit('/settings?v=4#payment-tab-payment-url')->waitFor('#payment_url', 10)->waitUntil($settled, 10);
            $run('var f = document.querySelector("#payment-tab-payment-url form"); f.addEventListener("submit", function (e) { e.preventDefault(); }, { once: true }); f.dispatchEvent(new Event("submit", { bubbles: true, cancelable: true }));');
            $this->assertNull($run('return sessionStorage.getItem("settingsOpenRow");'), 'A save called off was remembered.');
            $run('document.querySelector("#payment-tab-payment-url form").dispatchEvent(new Event("submit", { bubbles: true, cancelable: true }));');
            $this->assertSame('payment:payment-url', $run('return sessionStorage.getItem("settingsOpenRow");'));
            $open('v=5');
            $this->assertSame(['section-payment-methods'], $shown());
            $browser->assertAttribute('button.payment-tab[data-tab="payment-url"]', 'aria-expanded', 'true');
            $this->assertNull($run('return sessionStorage.getItem("settingsOpenRow");'));
            $open('v=6');
            $browser->assertAttribute('button.payment-tab[data-tab="payment-url"]', 'aria-expanded', 'false');

            $this->assertNoErrors($browser, 'settings page');
        });
    }

    /**
     * The embed dialog every tab of a schedule carries (components/embed-modal): Embed Schedule in
     * the actions menu opens it on the calendar with its address, its code and its preview built
     * from the pickers; each picker rewrites all three; the signup form shows its own parts, its
     * own code and a preview the form sizes; Copy copies and says so; Escape, a press outside and
     * Close shut it; an address ending in #embed opens it named for what the setup guide asked,
     * now or later, and closing it takes the #embed off; the Followers tab opens it on the form.
     */
    public function test_the_embed_dialog_builds_its_code_from_the_pickers(): void
    {
        $owner = $this->person('Lisa Simpson', 'lisa@gmail.com');
        $this->role($owner, 'talent', 'lisasimpson', 'Lisa Simpson Quartet');
        $base = 'http://127.0.0.1:8000/lisasimpson?embed=true';

        $this->browse(function (Browser $browser) use ($owner, $base) {
            $this->watchErrors($browser);
            $run = fn (string $js) => $browser->script($js)[0] ?? null;
            $state = fn () => $run('var m = document.getElementById("embed-modal"); var f = document.getElementById("embed-preview-iframe"); var shown = []; Array.prototype.forEach.call(m.querySelectorAll("[data-embed-for]"), function (e) { var v = e.getAttribute("data-embed-for"); if (! e.hidden && shown.indexOf(v) === -1) shown.push(v); }); return { open: ! m.classList.contains("hidden"), widget: document.getElementById("embed-widget").value, url: document.getElementById("embed-url").value, code: document.getElementById("iframe-code").value, preview: f.getAttribute("src") || "", height: f.getAttribute("height"), box: document.getElementById("embed-preview-box").style.height, shown: shown, overflow: document.body.style.overflow };');
            $pick = function (string $id, string $value) use ($run) {
                $run('var s = document.getElementById("'.$id.'"); s.value = "'.$value.'"; s.dispatchEvent(new Event("change", { bubbles: true }));');
            };
            $ready = 'document.readyState === "complete"';

            $browser->loginAs($owner)->visit('/lisasimpson/schedule')->waitFor('#admin-tabs')->waitUntil($ready, 10);
            $this->assertFalse($state()['open']);

            // Embed Schedule: the calendar, shown on the website by default.
            $run('document.getElementById("embed-schedule-link").click();');
            $s = $state();
            $this->assertTrue($s['open']);
            $this->assertSame(['calendar', $base.'&events=onsite', $base.'&events=onsite', '800', '300px', ['calendar'], 'hidden'], [$s['widget'], $s['url'], $s['preview'], $s['height'], $s['box'], $s['shown'], $s['overflow']]);
            $this->assertStringStartsWith('<iframe src="'.$base.'&events=onsite" title="', $s['code']);
            $this->assertStringContainsString("</iframe>\n<script src=\"http://127.0.0.1:8000/embed.js\" async></script>", $s['code']);

            // Each picker rewrites the address, the code and the preview.
            $pick('embed-layout', 'list');
            $this->assertSame([$base.'&layout=list&events=onsite', $base.'&layout=list&events=onsite'], [$state()['url'], $state()['preview']]);
            $pick('embed-events', '');
            $s = $state();
            $this->assertSame($base.'&layout=list', $s['url']);
            $this->assertStringNotContainsString('embed.js', $s['code'], 'Events opened in a new tab need no script beside the frame.');
            $pick('embed-theme', 'dark');
            $this->assertSame($base.'&layout=list&dark=true', $state()['url']);
            $pick('embed-theme', 'light');
            $this->assertSame($base.'&layout=list&dark=false', $state()['url']);

            // The signup form: its own parts, code and preview, which the form sizes itself.
            $pick('embed-widget', 'subscribe');
            $s = $state();
            $this->assertSame([$base.'&form=subscribe&dark=false', '520', 'auto', ['subscribe']], [$s['url'], $s['height'], $s['box'], $s['shown']]);
            $this->assertStringContainsString('height="520"', $s['code']);
            $this->assertStringContainsString('e.data.type!=="eventschedule:resize"', $s['code']);
            $browser->waitUsing(15, 200, fn () => (bool) preg_match('/^\d+px$/', (string) $run('return document.getElementById("embed-preview-iframe").style.height;')), 'The signup form never sized its preview.');
            $pick('embed-widget', 'calendar');
            $this->assertSame(['', '800', '300px'], [$run('return document.getElementById("embed-preview-iframe").style.height;'), $state()['height'], $state()['box']]);

            // Copy copies, and its button says so for a moment.
            $run('Object.defineProperty(navigator, "clipboard", { configurable: true, value: { writeText: function (t) { window.__copied = t; return Promise.resolve(); } } });');
            $run('document.getElementById("embed-url-btn").click();');
            $browser->waitUsing(5, 100, fn () => $run('return window.__copied;') === $base.'&layout=list&dark=false', 'The address was not copied.');
            $this->assertStringContainsString('M4.5 12.75l6 6 9-13.5', $run('return document.getElementById("embed-url-btn").innerHTML;'));
            $run('document.getElementById("iframe-code-btn").click();');
            $browser->waitUsing(5, 100, fn () => $run('return window.__copied;') === $state()['code'], 'The code was not copied.');

            // Escape shuts it and gives the page its scroll back.
            $run('document.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape", bubbles: true }));');
            $this->assertSame([false, 'auto'], [$state()['open'], $state()['overflow']]);

            // Opened again with nothing changed, the preview is not fetched again.
            $browser->waitUsing(15, 200, fn () => $run('var f = document.getElementById("embed-preview-iframe"); try { return f.contentWindow.location.href === f.src && f.contentDocument.readyState === "complete"; } catch (e) { return false; }'), 'The preview never loaded.');
            $run('document.getElementById("embed-preview-iframe").contentWindow.__laneIMark = 1;');
            $run('document.getElementById("embed-schedule-link").click();');
            $browser->pause(1500);
            $this->assertSame(1, $run('var w = document.getElementById("embed-preview-iframe").contentWindow; return w.__laneIMark || null;'), 'The preview was fetched again.');
            $run('document.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape", bubbles: true }));');

            // Opened again after the signup form was picked: Embed Schedule always means the calendar.
            $run('document.getElementById("embed-schedule-link").click();');
            $pick('embed-widget', 'subscribe');
            $run('document.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape", bubbles: true }));');
            $run('document.getElementById("embed-schedule-link").click();');
            $this->assertSame([true, 'calendar', ['calendar']], [$state()['open'], $state()['widget'], $state()['shown']]);
            // A press inside the dialog leaves it open; one outside it shuts it.
            $run('document.getElementById("embed-url").click();');
            $this->assertTrue($state()['open']);
            $run('document.getElementById("admin-tabs").click();');
            $this->assertFalse($state()['open']);

            // #embed (the setup guide's link): opened on load, named for what was asked, with the
            // copy button's words; Close takes the #embed off so the same link opens it again.
            $browser->visit('/lisasimpson/schedule?v=2#embed')->waitFor('#admin-tabs')->waitUntil($ready, 10);
            $s = $state();
            $this->assertSame([true, 'calendar'], [$s['open'], $s['widget']]);
            $this->assertSame(__('messages.import_panel_embed'), $run('return document.querySelector("#modal-title [data-embed-for=\'calendar\']").textContent;'));
            $this->assertSame(__('messages.setup_guide_copy_code'), $run('var l = document.querySelector("#iframe-code-btn [data-embed-copy-label]"); return l ? l.textContent : null;'));
            $run('document.querySelector("#embed-modal .js-close-embed-modal").click();');
            $this->assertSame([false, ''], [$state()['open'], $run('return window.location.hash;')]);
            $run('window.location.hash = "#embed";');
            $browser->waitUsing(5, 100, fn () => $state()['open'], 'A changed address did not open the dialog.');
            $this->assertSame(1, $run('return document.querySelectorAll("#iframe-code-btn [data-embed-copy-label]").length;'), 'The copy button\'s words are added once.');
            $this->assertNoErrors($browser, 'embed dialog');

            // The Followers tab, with nobody following yet: its button opens the signup form.
            $browser->visit('/lisasimpson/followers')->waitFor('.js-open-subscribe-embed')->waitUntil($ready, 10);
            $run('document.querySelector(".js-open-subscribe-embed").click();');
            $s = $state();
            $this->assertSame([true, 'subscribe', ['subscribe'], $base.'&form=subscribe'], [$s['open'], $s['widget'], $s['shown'], $s['url']]);
            $this->assertNoErrors($browser, 'embed dialog from the Followers tab');
        });
    }
}
