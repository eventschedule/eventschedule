<?php

namespace Tests\Browser;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The schedule form's calendar rows (Integrations > Google Calendar, Outlook and CalDAV), as an owner
 * and a team member use them: the owner's Google and Outlook lists load with the calendar the schedule
 * syncs with chosen, a refresh keeps what was chosen on the page, and each failure says what went wrong;
 * "Resync to Google Calendar" waits for a calendar that is saved, asks first and says how it went;
 * the deletion policy shows only while a calendar is read and warns before deleting; a team member's own
 * Google calendar is listed and saved; and a CalDAV server is tested, its calendars found and connected,
 * then its direction changed and disconnected.
 *
 * The network is stubbed before the page starts (the lists load as it opens), so neither Google, nor
 * Microsoft, nor a CalDAV server is ever asked: every call is recorded and answered by the test.
 */
class ScheduleCalendarsJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private User $owner;

    private Role $venue;

    private const GOOGLE = ['body' => ['calendars' => [
        ['id' => 'cal-a', 'summary' => 'Home'],
        ['id' => 'cal-b', 'summary' => 'Shows & <more>', 'primary' => true],
    ]]];

    private const OUTLOOK = ['body' => ['calendars' => [
        ['id' => 'ms-1', 'summary' => 'Work'],
        ['id' => 'ms-2', 'summary' => 'Gigs', 'primary' => true],
    ]]];

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $this->owner->forceFill(['google_token' => 'google-token', 'microsoft_token' => 'microsoft-token'])->save();
        $venue = new Role;
        $venue->forceFill([
            'subdomain' => 'calsvenue', 'user_id' => $this->owner->id, 'type' => 'venue', 'name' => 'Calendars Venue',
            'email' => 'calsvenue@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'),
            'address1' => '1 Main Street', 'city' => 'Springfield', 'country_code' => 'us',
            'sync_direction' => 'to', 'microsoft_sync_direction' => 'from',
        ])->save();
        $venue->users()->attach($this->owner->id, ['level' => 'owner', 'google_calendar_id' => 'cal-b', 'microsoft_calendar_id' => 'ms-2']);
        $this->venue = $venue->fresh();
    }

    /**
     * Stubs the network before the page starts: each call to a calendar address is recorded in
     * window.__calls and answered from window.__answers[key] (a list is taken in order, its last answer
     * kept; `reject` fails the request, `hold` waits for window.__held[key](answer)). confirm() answers
     * window.__confirmSays and records its question, alert() records its text.
     */
    private function stub(Browser $browser, array $answers): void
    {
        $browser->driver->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', [
            'cmd' => 'Page.addScriptToEvaluateOnNewDocument',
            'params' => ['source' => '(function () { var answers = '.json_encode($answers).';'.<<<'JS'
                window.__answers = answers;
                window.__calls = [];
                window.__held = {};
                window.__errors = [];
                window.__confirmSays = true;
                window.addEventListener('error', function (e) { window.__errors.push(String(e.message)); });
                window.addEventListener('unhandledrejection', function (e) { window.__errors.push(String(e.reason)); });
                window.confirm = function (m) { window.__calls.push({ key: 'confirm', body: m }); return window.__confirmSays; };
                window.alert = function (m) { window.__calls.push({ key: 'alert', body: m }); };
                var routes = [
                    [/\/google-calendar\/calendars$/, 'google'], [/\/microsoft-calendar\/calendars$/, 'microsoft'],
                    [/\/google-calendar\/force-sync-to-google\//, 'force'], [/\/google-calendar\/member-sync\//, 'member'],
                    [/\/caldav\/test-connection$/, 'test'], [/\/caldav\/discover-calendars$/, 'discover'],
                    [/\/caldav\/settings\//, 'settings'], [/\/caldav\/sync-direction\//, 'direction'], [/\/caldav\/disconnect\//, 'disconnect']
                ];
                var real = window.fetch;
                var make = function (a) {
                    if (a.reject) { return Promise.reject(new Error(a.reject)); }
                    var text = typeof a.body === 'string' ? a.body : JSON.stringify(a.body === undefined ? {} : a.body);
                    return Promise.resolve(new Response(text, { status: a.status || 200, headers: { 'Content-Type': 'application/json' } }));
                };
                window.fetch = function (url, options) {
                    var u = String(url);
                    options = options || {};
                    var hit = routes.filter(function (r) { return r[0].test(u.split('?')[0]); })[0];
                    if (! hit) { return real.apply(this, arguments); }
                    var key = hit[1];
                    window.__calls.push({ key: key, url: u, method: options.method || 'GET', headers: options.headers || {}, body: options.body === undefined ? null : options.body, credentials: options.credentials || null });
                    var list = window.__answers[key];
                    var a = Array.isArray(list) ? (list.length > 1 ? list.shift() : list[0]) : list;
                    a = a || { status: 404, body: { error: 'no answer' } };
                    if (a.hold) {
                        return new Promise(function (resolve, reject) { window.__held[key] = function (b) { make(b).then(resolve, reject); }; });
                    }
                    return make(a);
                };
            })();
            JS],
        ]);
    }

    private function open(Browser $browser, string $hash, ?User $as = null): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($as ?? $this->owner)
            ->visit('/calsvenue/edit?visit='.uniqid().'#'.$hash)
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->pause(300);
    }

    private function js(Browser $browser, string $expression)
    {
        return $browser->script('return '.$expression.';')[0];
    }

    private function click(Browser $browser, string $selector): void
    {
        $browser->script('document.querySelector('.json_encode($selector).').click();');
        $browser->pause(200);
    }

    /** Sets a control and says so the way a browser does: input, then change. */
    private function set(Browser $browser, string $selector, string $value): void
    {
        $browser->script('
            var el = document.querySelector('.json_encode($selector).');
            el.value = '.json_encode($value).';
            el.dispatchEvent(new Event("input", { bubbles: true }));
            el.dispatchEvent(new Event("change", { bubbles: true }));
        ');
        $browser->pause(200);
    }

    private function release(Browser $browser, string $key, array $answer): void
    {
        $browser->script('window.__held['.json_encode($key).']('.json_encode($answer).');');
        $browser->pause(300);
    }

    private function calls(Browser $browser, string $key): array
    {
        return $this->js($browser, 'window.__calls.filter(function (c) { return c.key === '.json_encode($key).'; })');
    }

    private function listOf(Browser $browser, string $id): array
    {
        return $this->js($browser, 'Array.prototype.map.call(document.getElementById('.json_encode($id).').options, function (o) { return [o.value, o.textContent, o.dataset.primary === undefined ? null : o.dataset.primary, o.selected]; })');
    }

    /** The resend button's state: disabled, its title, and its two dimming classes. */
    private function force(Browser $browser): array
    {
        return $this->js($browser, '(function (b) { return [b.disabled, b.title, b.classList.contains("opacity-50"), b.classList.contains("cursor-not-allowed")]; })(document.getElementById("force-google-resync-btn"))');
    }

    /** A status line: its text, whether it is hidden, and its colour classes. */
    private function statusLine(Browser $browser, string $id): array
    {
        return $this->js($browser, '(function (s) { return [s.textContent, s.classList.contains("hidden"), ["text-gray-600", "dark:text-gray-400", "text-green-600", "dark:text-green-400", "text-red-600", "dark:text-red-400"].filter(function (c) { return s.classList.contains(c); })]; })(document.getElementById('.json_encode($id).'))');
    }

    private function hidden(Browser $browser, string $selector): bool
    {
        return $this->js($browser, '(function (e) { return e.classList.contains("hidden") || e.hidden; })(document.querySelector('.json_encode($selector).'))');
    }

    private function assertNoErrors(Browser $browser): void
    {
        $this->assertSame([], $this->js($browser, 'window.__errors'));
    }

    private function csrf(Browser $browser): string
    {
        return $this->js($browser, 'document.querySelector("meta[name=\"csrf-token\"]").getAttribute("content")');
    }

    public function test_the_google_and_outlook_lists_load_and_keep_what_was_chosen(): void
    {
        $this->venue->forceFill(['sync_direction' => 'both'])->save();
        $moved = ['body' => ['calendars' => [['id' => 'cal-b', 'summary' => 'Shows & <more>', 'primary' => true]]]];

        $this->browse(function (Browser $browser) use ($moved) {
            $this->stub($browser, ['google' => [self::GOOGLE, self::GOOGLE, $moved], 'microsoft' => [self::OUTLOOK]]);
            $this->open($browser, 'integration-tab-google');
            $browser->waitUntil('document.getElementById("google-calendar-select").options.length === 3 && document.getElementById("microsoft-calendar-select").options.length === 3', 10);

            $main = ' '.__('messages.main_calendar_suffix');
            $select = __('messages.select_a_calendar');
            $this->assertSame([['', $select, null, false], ['cal-a', 'Home', '0', false], ['cal-b', 'Shows & <more>'.$main, '1', true]], $this->listOf($browser, 'google-calendar-select'));
            $this->assertSame([['', $select, null, false], ['ms-1', 'Work', '0', false], ['ms-2', 'Gigs'.$main, '1', true]], $this->listOf($browser, 'microsoft-calendar-select'));
            $this->assertSame([['GET', '/google-calendar/calendars']], array_map(fn ($c) => [$c['method'], parse_url($c['url'], PHP_URL_PATH)], $this->calls($browser, 'google')));
            $this->assertSame([['GET', '/microsoft-calendar/calendars']], array_map(fn ($c) => [$c['method'], parse_url($c['url'], PHP_URL_PATH)], $this->calls($browser, 'microsoft')));

            // The saved calendar is chosen: the resync button is open, and as the account's main calendar
            // read by the sync, the panel under each list warns about it.
            $this->assertSame([false, '', false, false], $this->force($browser));
            $this->assertFalse($this->hidden($browser, '[data-main-calendar-panel="google"]'));
            $this->assertFalse($this->hidden($browser, '[data-main-calendar-panel="microsoft"]'));

            // Another calendar chosen and not saved: the button waits, and says why.
            $this->set($browser, '#google-calendar-select', 'cal-a');
            $this->assertSame([true, __('messages.google_force_resync_save_first'), true, true], $this->force($browser));
            $this->assertTrue($this->hidden($browser, '[data-main-calendar-panel="google"]'));
            $this->set($browser, '#google-calendar-select', 'cal-b');
            $this->assertSame([false, '', false, false], $this->force($browser));
            $this->assertFalse($this->hidden($browser, '[data-main-calendar-panel="google"]'));

            // A refresh keeps the calendar chosen on the page, and the button still waits for a save.
            $this->set($browser, '#google-calendar-select', 'cal-a');
            $browser->script('window.__changes = 0; document.getElementById("google-calendar-select").addEventListener("change", function () { window.__changes++; });');
            $this->click($browser, '[data-calendar-refresh="google"]');
            $browser->waitUntil('window.__calls.filter(function (c) { return c.key === "google"; }).length === 2', 10)->pause(300);
            $this->assertSame('cal-a', $this->js($browser, 'document.getElementById("google-calendar-select").value'));
            $this->assertSame(0, $this->js($browser, 'window.__changes'));
            $this->assertSame([true, __('messages.google_force_resync_save_first'), true, true], $this->force($browser));

            // A calendar chosen and gone after a refresh: the list moves, and says so with a change.
            $this->click($browser, '[data-calendar-refresh="google"]');
            $browser->waitUntil('window.__calls.filter(function (c) { return c.key === "google"; }).length === 3', 10)->pause(300);
            $this->assertSame([['', $select, null, true], ['cal-b', 'Shows & <more>'.$main, '1', false]], $this->listOf($browser, 'google-calendar-select'));
            $this->assertSame(1, $this->js($browser, 'window.__changes'));
            $this->assertSame([true, __('messages.google_force_resync_save_first'), true, true], $this->force($browser));

            // Outlook's refresh keeps its own choice too.
            $this->set($browser, '#microsoft-calendar-select', 'ms-1');
            $this->click($browser, '[data-calendar-refresh="microsoft"]');
            $browser->waitUntil('window.__calls.filter(function (c) { return c.key === "microsoft"; }).length === 2', 10)->pause(300);
            $this->assertSame('ms-1', $this->js($browser, 'document.getElementById("microsoft-calendar-select").value'));
            $this->assertNoErrors($browser);
        });
    }

    public function test_a_list_that_cannot_load_says_why(): void
    {
        $this->browse(function (Browser $browser) {
            $this->stub($browser, [
                'google' => [['status' => 401], ['status' => 403], ['status' => 500], ['body' => ['calendars' => 'none']], ['reject' => 'offline']],
                'microsoft' => [['status' => 403], ['status' => 401], ['status' => 500], ['body' => []]],
            ]);
            $this->open($browser, 'integration-tab-google');
            $browser->waitUntil('window.__calls.filter(function (c) { return c.key === "google" || c.key === "microsoft"; }).length === 2', 10)->pause(400);

            $this->assertSame([['', __('messages.google_calendar_not_connected'), null, true]], $this->listOf($browser, 'google-calendar-select'));
            $this->assertSame([['', __('messages.access_denied_microsoft_calendar'), null, true]], $this->listOf($browser, 'microsoft-calendar-select'));
            // Nothing loaded: the resend button stays shut.
            $this->assertTrue($this->force($browser)[0]);

            $said = [];
            foreach ([2, 3, 4, 5] as $n) {
                $this->click($browser, '[data-calendar-refresh="google"]');
                $browser->waitUntil('window.__calls.filter(function (c) { return c.key === "google"; }).length === '.$n, 10)->pause(300);
                $said[] = $this->listOf($browser, 'google-calendar-select')[0][1];
            }
            $this->assertSame([__('messages.access_denied_calendar'), __('messages.error_loading_calendars'), __('messages.no_calendars_available'), __('messages.error_loading_calendars')], $said);

            $said = [];
            foreach ([2, 3, 4] as $n) {
                $this->click($browser, '[data-calendar-refresh="microsoft"]');
                $browser->waitUntil('window.__calls.filter(function (c) { return c.key === "microsoft"; }).length === '.$n, 10)->pause(300);
                $said[] = $this->listOf($browser, 'microsoft-calendar-select')[0][1];
            }
            $this->assertSame([__('messages.microsoft_calendar_not_connected'), __('messages.error_loading_calendars'), __('messages.no_calendars_available')], $said);
            $this->assertTrue($this->force($browser)[0]);
        });
    }

    public function test_resyncing_to_google_asks_first_and_says_how_it_went(): void
    {
        $this->browse(function (Browser $browser) {
            $this->stub($browser, ['google' => [self::GOOGLE], 'microsoft' => [self::OUTLOOK], 'force' => [
                ['hold' => true],
                ['status' => 500, 'body' => ['error' => 'Boom']],
                ['status' => 419, 'body' => ['message' => 'Page expired']],
                ['status' => 502, 'body' => '<html>Bad gateway</html>'],
                ['status' => 200, 'body' => ['error' => 'Nope']],
                ['reject' => 'offline'],
            ]]);
            $this->open($browser, 'integration-tab-google');
            $browser->waitUntil('document.getElementById("google-calendar-select").options.length === 3', 10)->pause(200);

            // Refused at the question: nothing is sent.
            $browser->script('window.__confirmSays = false;');
            $this->click($browser, '#force-google-resync-btn');
            $this->assertSame([__('messages.google_force_resync_confirm')], array_column($this->calls($browser, 'confirm'), 'body'));
            $this->assertSame([], $this->calls($browser, 'force'));
            $this->assertSame(['', true, ['text-gray-600', 'dark:text-gray-400']], $this->statusLine($browser, 'force-google-resync-status'));

            $browser->script('window.__confirmSays = true;');
            $this->click($browser, '#force-google-resync-btn');
            $this->assertSame([__('messages.syncing'), false, ['text-gray-600', 'dark:text-gray-400']], $this->statusLine($browser, 'force-google-resync-status'));
            $this->assertTrue($this->force($browser)[0]);
            $call = $this->calls($browser, 'force')[0];
            $this->assertSame(['POST', '/google-calendar/force-sync-to-google/calsvenue', '{}', 'same-origin'], [$call['method'], parse_url($call['url'], PHP_URL_PATH), $call['body'], $call['credentials']]);
            $this->assertEquals(['X-CSRF-TOKEN' => $this->csrf($browser), 'Content-Type' => 'application/json', 'Accept' => 'application/json'], $call['headers']);

            $this->release($browser, 'force', ['body' => ['message' => 'All sent']]);
            $this->assertSame(['All sent', false, ['text-green-600', 'dark:text-green-400']], $this->statusLine($browser, 'force-google-resync-status'));
            $this->assertFalse($this->force($browser)[0]);

            $said = [];
            foreach (range(1, 5) as $n) {
                $this->click($browser, '#force-google-resync-btn');
                $browser->waitUntil('window.__calls.filter(function (c) { return c.key === "force"; }).length === '.($n + 1).' && ! document.getElementById("force-google-resync-btn").disabled', 10)->pause(150);
                $said[] = $this->statusLine($browser, 'force-google-resync-status');
            }
            $red = ['text-red-600', 'dark:text-red-400'];
            $this->assertSame([
                ['Boom (HTTP 500)', false, $red],
                ['Page expired (HTTP 419)', false, $red],
                [__('messages.sync_error').' (HTTP 502)', false, $red],
                ['Nope (HTTP 200)', false, $red],
                [__('messages.sync_error').' (network: offline)', false, $red],
            ], $said);
        });
    }

    public function test_the_deletion_policy_follows_the_direction_and_warns_before_deleting(): void
    {
        $this->browse(function (Browser $browser) {
            $this->stub($browser, ['google' => [self::GOOGLE], 'microsoft' => [self::OUTLOOK]]);
            $this->open($browser, 'integration-tab-google');

            $group = '#google-delete-action-group';
            $this->assertTrue($this->hidden($browser, $group));
            $shown = [];
            foreach (['from', 'both', '', 'to', 'both'] as $value) {
                $this->click($browser, 'input[name="sync_direction"][value="'.$value.'"]');
                $shown[] = ! $this->hidden($browser, $group);
            }
            $this->assertSame([true, true, false, false, true], $shown);

            $warned = [];
            foreach (['delete', 'cancel', 'delete', 'ignore'] as $value) {
                $this->click($browser, '#google-delete-action-group input[name="calendar_delete_action"][value="'.$value.'"]');
                $warned[] = ! $this->hidden($browser, '#google-delete-action-group [data-delete-action-warning]');
            }
            $this->assertSame([true, false, true, false], $warned);
            $this->assertSame('ignore', $this->js($browser, 'document.querySelector("input[name=\"calendar_delete_action\"]:checked").value'));
        });

        // With no Google account the policy is asked under Outlook, and follows Outlook's direction.
        $this->owner->forceFill(['google_token' => null])->save();
        $this->browse(function (Browser $browser) {
            $this->stub($browser, ['microsoft' => [self::OUTLOOK]]);
            $this->open($browser, 'integration-tab-microsoft');

            $group = '#microsoft-delete-action-group';
            $this->assertFalse($this->hidden($browser, $group));
            $shown = [];
            foreach (['to', 'both', '', 'from'] as $value) {
                $this->click($browser, 'input[name="microsoft_sync_direction"][value="'.$value.'"]');
                $shown[] = ! $this->hidden($browser, $group);
            }
            $this->assertSame([false, true, false, true], $shown);
            $this->click($browser, '#microsoft-delete-action-group input[name="calendar_delete_action"][value="delete"]');
            $this->assertFalse($this->hidden($browser, '#microsoft-delete-action-group [data-delete-action-warning]'));
            $this->assertNoErrors($browser);
        });
    }

    public function test_a_team_member_lists_and_saves_their_own_google_calendar(): void
    {
        $member = User::factory()->create(['email_verified_at' => now()]);
        $member->forceFill(['google_token' => 'member-token'])->save();
        $this->venue->users()->attach($member->id, ['level' => 'admin', 'google_calendar_id' => 'mine-2']);
        $mine = ['body' => ['calendars' => [['id' => 'mine-1', 'summary' => 'Me', 'primary' => true], ['id' => 'mine-2', 'summary' => 'Band <b>']]]];

        $this->browse(function (Browser $browser) use ($member, $mine) {
            $this->stub($browser, ['google' => [$mine], 'member' => [
                ['hold' => true],
                ['body' => ['error' => 'Not allowed']],
                ['reject' => 'offline'],
            ]]);
            $this->open($browser, 'integration-tab-google', $member);
            $browser->waitUntil('document.getElementById("member-calendar-select").options.length === 3', 10)->pause(200);

            $this->assertFalse($this->js($browser, 'document.getElementById("google-calendar-select") !== null || document.getElementById("force-google-resync-btn") !== null'));
            $this->assertSame([
                ['', __('messages.no_sync'), null, false],
                ['mine-1', 'Me '.__('messages.main_calendar_suffix'), null, false],
                ['mine-2', 'Band <b>', null, true],
            ], $this->listOf($browser, 'member-calendar-select'));

            $this->click($browser, '#save-member-sync-btn');
            $call = $this->calls($browser, 'member')[0];
            $this->assertSame(['POST', '/google-calendar/member-sync/calsvenue', '{"google_calendar_id":"mine-2"}'], [$call['method'], parse_url($call['url'], PHP_URL_PATH), $call['body']]);
            $this->assertEquals(['X-CSRF-TOKEN' => $this->csrf($browser), 'Content-Type' => 'application/json'], $call['headers']);
            $this->assertTrue($this->statusLine($browser, 'member-sync-status')[1]);
            $this->release($browser, 'member', ['body' => ['message' => 'Saved for you']]);
            $this->assertSame(['Saved for you', false, ['text-green-600', 'dark:text-green-400']], $this->statusLine($browser, 'member-sync-status'));
            $browser->pause(3000);
            $this->assertTrue($this->statusLine($browser, 'member-sync-status')[1]);

            $this->set($browser, '#member-calendar-select', '');
            $this->click($browser, '#save-member-sync-btn');
            $browser->pause(200);
            $this->assertSame('{"google_calendar_id":""}', $this->calls($browser, 'member')[1]['body']);
            $this->assertSame(['Not allowed', false, ['text-red-600', 'dark:text-red-400']], $this->statusLine($browser, 'member-sync-status'));
            $browser->pause(3200);

            $this->click($browser, '#save-member-sync-btn');
            $browser->pause(200);
            $this->assertSame([__('messages.sync_error'), false, ['text-red-600', 'dark:text-red-400']], $this->statusLine($browser, 'member-sync-status'));
            $this->assertNoErrors($browser);
        });

        // A list that cannot load: an answer with no calendars leaves "No sync", a failed request says so.
        $cases = [
            [[['status' => 500, 'body' => ['error' => 'x']]], __('messages.no_sync')],
            [[['reject' => 'offline']], __('messages.error_loading_calendars')],
        ];
        foreach ($cases as [$answer, $said]) {
            $this->browse(function (Browser $browser) use ($member, $answer, $said) {
                $this->stub($browser, ['google' => $answer]);
                $this->open($browser, 'integration-tab-google', $member);
                $browser->pause(300);
                $this->assertSame([['', $said, null, true]], $this->listOf($browser, 'member-calendar-select'));
            });
        }
    }

    public function test_a_caldav_server_is_tested_its_calendars_found_and_connected(): void
    {
        $found = ['body' => ['success' => true, 'calendars' => [['url' => 'https://dav.example.com/a/', 'name' => 'Alpha'], ['url' => 'https://dav.example.com/b/', 'name' => 'Beta & <co>']]]];

        $this->browse(function (Browser $browser) use ($found) {
            $this->stub($browser, [
                'test' => [['body' => ['success' => false, 'message' => 'Wrong password']], ['body' => ['success' => false]], ['status' => 500], ['body' => ['success' => true]], ['body' => ['success' => true]], ['hold' => true]],
                'discover' => [['body' => ['success' => true, 'calendars' => []]], ['status' => 500], $found],
                'settings' => [['hold' => true], ['status' => 500], ['body' => ['success' => true]]],
            ]);
            $this->open($browser, 'integration-tab-caldav');

            $result = function () use ($browser) {
                return $this->js($browser, '(function (r) { return [r.textContent, r.classList.contains("hidden"), r.classList.contains("bg-red-50") ? "error" : (r.classList.contains("bg-green-50") ? "success" : "")]; })(document.getElementById("caldav-test-result"))');
            };
            $fill = function (string $url, string $user, string $password) use ($browser) {
                $browser->script('document.getElementById("caldav_server_url").value = '.json_encode($url).'; document.getElementById("caldav_username").value = '.json_encode($user).'; document.getElementById("caldav_password").value = '.json_encode($password).';');
            };

            $this->assertTrue($result()[1]);
            $this->click($browser, '#caldav-test-btn');
            $this->assertSame([__('messages.fill_all_fields'), false, 'error'], $result());
            $fill('http://dav.example.com', 'lisa', 'secret');
            $this->click($browser, '#caldav-test-btn');
            $this->assertSame([__('messages.caldav_https_required'), false, 'error'], $result());
            $fill('https://dav.example.com', 'lisa', '   ');
            $this->click($browser, '#caldav-test-btn');
            $this->assertSame([__('messages.fill_all_fields'), false, 'error'], $result());
            $this->assertSame([], $this->calls($browser, 'test'));

            $fill('  https://dav.example.com  ', ' lisa ', ' secret ');
            $said = [];
            foreach ([1, 2, 3] as $n) {
                $this->click($browser, '#caldav-test-btn');
                $browser->pause(200);
                $said[] = $result();
            }
            $this->assertSame([
                ['Wrong password', false, 'error'],
                [__('messages.connection_failed'), false, 'error'],
                [__('messages.connection_failed').': Request failed', false, 'error'],
            ], $said);
            $call = $this->calls($browser, 'test')[0];
            $this->assertSame(['POST', '/caldav/test-connection', '{"server_url":"https://dav.example.com","username":"lisa","password":"secret"}'], [$call['method'], parse_url($call['url'], PHP_URL_PATH), $call['body']]);
            $this->assertEquals(['X-CSRF-TOKEN' => $this->csrf($browser), 'Content-Type' => 'application/json'], $call['headers']);
            $this->assertSame([], $this->calls($browser, 'discover'));

            // Connected, then the calendars are asked for: none, then a failure.
            $this->click($browser, '#caldav-test-btn');
            $browser->pause(200);
            $this->assertSame([__('messages.no_calendars_found'), false, 'error'], $result());
            $this->click($browser, '#caldav-test-btn');
            $browser->pause(200);
            $this->assertSame([__('messages.error_discovering_calendars').': Request failed', false, 'error'], $result());
            $call = $this->calls($browser, 'discover')[0];
            $this->assertSame(['POST', '/caldav/discover-calendars', '{"server_url":"https://dav.example.com","username":"lisa","password":"secret"}'], [$call['method'], parse_url($call['url'], PHP_URL_PATH), $call['body']]);
            $this->assertEquals(['X-CSRF-TOKEN' => $this->csrf($browser), 'Content-Type' => 'application/json'], $call['headers']);
            $this->assertTrue($this->hidden($browser, '#caldav-calendar-select-container'));

            // While the test runs the button says so; then the calendars are listed and the rest shown.
            $this->click($browser, '#caldav-test-btn');
            $this->assertSame([true, __('messages.testing')], $this->js($browser, '[document.getElementById("caldav-test-btn").disabled, document.getElementById("caldav-test-btn").textContent]'));
            $this->release($browser, 'test', ['body' => ['success' => true]]);
            $this->assertSame([false, __('messages.test_connection')], $this->js($browser, '[document.getElementById("caldav-test-btn").disabled, document.getElementById("caldav-test-btn").textContent]'));
            $this->assertSame([__('messages.connection_successful'), false, 'success'], $result());
            $this->assertSame([
                ['', __('messages.select_a_calendar'), null, true],
                ['https://dav.example.com/a/', 'Alpha', null, false],
                ['https://dav.example.com/b/', 'Beta & <co>', null, false],
            ], $this->listOf($browser, 'caldav_calendar_url'));
            foreach (['#caldav-calendar-select-container', '#caldav-sync-direction-container', '#caldav-connect-container'] as $box) {
                $this->assertFalse($this->hidden($browser, $box), $box);
            }

            // Connect: a calendar first, then the answers.
            $this->click($browser, '#caldav-connect-btn');
            $this->assertSame([__('messages.select_a_calendar'), false, 'error'], $result());
            $this->assertSame([], $this->calls($browser, 'settings'));
            $this->set($browser, '#caldav_calendar_url', 'https://dav.example.com/b/');
            $this->click($browser, 'input[name="caldav_sync_direction_new"][value="both"]');
            $this->click($browser, '#caldav-connect-btn');
            $this->assertSame([true, __('messages.connecting')], $this->js($browser, '[document.getElementById("caldav-connect-btn").disabled, document.getElementById("caldav-connect-btn").textContent]'));
            $call = $this->calls($browser, 'settings')[0];
            $this->assertSame(['POST', '/caldav/settings/calsvenue', '{"server_url":"https://dav.example.com","username":"lisa","password":"secret","calendar_url":"https://dav.example.com/b/","sync_direction":"both"}'], [$call['method'], parse_url($call['url'], PHP_URL_PATH), $call['body']]);
            $this->assertEquals(['X-CSRF-TOKEN' => $this->csrf($browser), 'Content-Type' => 'application/json'], $call['headers']);
            $this->release($browser, 'settings', ['body' => ['success' => false, 'message' => 'Calendar is read-only']]);
            $this->assertSame([false, __('messages.connect')], $this->js($browser, '[document.getElementById("caldav-connect-btn").disabled, document.getElementById("caldav-connect-btn").textContent]'));
            $this->assertSame(['Calendar is read-only', false, 'error'], $result());

            $this->click($browser, '#caldav-connect-btn');
            $browser->pause(200);
            $this->assertSame([__('messages.failed_to_save_settings').': Request failed', false, 'error'], $result());
            $this->assertSame([false, __('messages.connect')], $this->js($browser, '[document.getElementById("caldav-connect-btn").disabled, document.getElementById("caldav-connect-btn").textContent]'));

            // Saved: said, and the page opens again on the connected state.
            $browser->script('window.__mark = 1;');
            $this->click($browser, '#caldav-connect-btn');
            $browser->pause(200);
            $this->assertSame([__('messages.caldav_settings_saved'), false, 'success'], $result());
            $this->assertSame(1, $this->js($browser, 'window.__mark || 0'));
            $browser->waitUntil('window.__mark === undefined', 10);
            $this->assertNoErrors($browser);
        });
    }

    public function test_a_connected_caldav_server_changes_direction_and_disconnects(): void
    {
        $this->venue->forceFill([
            'caldav_settings' => ['server_url' => 'https://dav.example.com/x', 'username' => 'lisa', 'password' => 'secret', 'calendar_url' => 'https://dav.example.com/x/a/'],
            'caldav_sync_direction' => 'to',
        ])->save();

        $this->browse(function (Browser $browser) {
            $this->stub($browser, [
                'direction' => [['body' => ['success' => true, 'message' => 'Updated']], ['body' => ['success' => false]], ['status' => 500]],
                'disconnect' => [['hold' => true], ['status' => 500], ['body' => ['success' => true]]],
            ]);
            $this->open($browser, 'integration-tab-caldav');

            foreach (['from', 'both', ''] as $value) {
                $this->click($browser, 'input[name="caldav_sync_direction"][value="'.$value.'"]');
            }
            $browser->pause(200);
            $sent = $this->calls($browser, 'direction');
            $this->assertSame([
                ['PATCH', '/caldav/sync-direction/calsvenue', '{"sync_direction":"from"}'],
                ['PATCH', '/caldav/sync-direction/calsvenue', '{"sync_direction":"both"}'],
                ['PATCH', '/caldav/sync-direction/calsvenue', '{"sync_direction":""}'],
            ], array_map(fn ($c) => [$c['method'], parse_url($c['url'], PHP_URL_PATH), $c['body']], $sent));
            $this->assertEquals(['X-CSRF-TOKEN' => $this->csrf($browser), 'Content-Type' => 'application/json'], $sent[0]['headers']);

            // Disconnect asks first.
            $browser->script('window.__confirmSays = false;');
            $this->click($browser, '#caldav-disconnect-btn');
            $this->assertSame([__('messages.confirm_disconnect_caldav')], array_column($this->calls($browser, 'confirm'), 'body'));
            $this->assertSame([], $this->calls($browser, 'disconnect'));

            $browser->script('window.__confirmSays = true;');
            $this->click($browser, '#caldav-disconnect-btn');
            $button = '[document.getElementById("caldav-disconnect-btn").disabled, document.getElementById("caldav-disconnect-btn").textContent.trim()]';
            $this->assertSame([true, __('messages.disconnecting')], $this->js($browser, $button));
            $call = $this->calls($browser, 'disconnect')[0];
            $this->assertSame(['DELETE', '/caldav/disconnect/calsvenue', null], [$call['method'], parse_url($call['url'], PHP_URL_PATH), $call['body']]);
            $this->assertEquals(['X-CSRF-TOKEN' => $this->csrf($browser)], $call['headers']);
            $this->release($browser, 'disconnect', ['body' => ['success' => false, 'message' => 'Busy']]);
            $this->assertSame([false, __('messages.disconnect')], $this->js($browser, $button));
            $this->assertSame(['Busy'], array_column($this->calls($browser, 'alert'), 'body'));

            $this->click($browser, '#caldav-disconnect-btn');
            $browser->pause(200);
            $this->assertSame(['Busy', __('messages.failed_to_disconnect').': Request failed'], array_column($this->calls($browser, 'alert'), 'body'));
            $this->assertSame([false, __('messages.disconnect')], $this->js($browser, $button));

            $browser->script('window.__mark = 1;');
            $this->click($browser, '#caldav-disconnect-btn');
            $browser->waitUntil('window.__mark === undefined', 10);
            $this->assertNoErrors($browser);
        });
    }
}
