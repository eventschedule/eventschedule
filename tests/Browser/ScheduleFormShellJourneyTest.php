<?php

namespace Tests\Browser;

use App\Models\Group;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Blade;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The shell of the schedule form: the tabs and which one a link opens, what a refused save points at, the
 * page held at its top until it has settled, links from one tab into another, the two notes that say how the
 * other's switch stands, the verification of a phone number, and the one handler the page's buttons and fields
 * answer to. The order in which the page's script asks for things and starts to listen is behaviour (an old
 * address is rewritten before the tabs and the Help link read it): it is recorded and held here as a list.
 */
class ScheduleFormShellJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private User $owner;

    /** Ids of the scripts that run ahead of each page's own. */
    private array $scripts = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now()]);
    }

    protected function tearDown(): void
    {
        // The browser is the next test's too.
        if ($this->scripts) {
            $this->browse(fn (Browser $browser) => $this->forget($browser));
        }

        parent::tearDown();
    }

    private function schedule(string $type = 'talent', array $attrs = []): Role
    {
        $role = new Role;
        $role->forceFill(array_merge([
            'subdomain' => 'shellquartet', 'user_id' => $this->owner->id, 'type' => $type, 'name' => 'Shell Quartet',
            'email' => 'shellquartet@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'), 'country_code' => 'us',
        ], $attrs))->save();
        $role->users()->attach($this->owner->id, ['level' => 'owner']);

        return $role->fresh();
    }

    private function cdp(Browser $browser, string $command, array $params)
    {
        return $browser->driver->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', ['cmd' => $command, 'params' => (object) $params]);
    }

    private function beforeEveryPage(Browser $browser, string $source): void
    {
        $this->scripts[] = $this->cdp($browser, 'Page.addScriptToEvaluateOnNewDocument', ['source' => '(function () {'.$source.'})();'])['identifier'];
    }

    private function forget(Browser $browser): void
    {
        foreach ($this->scripts as $id) {
            $this->cdp($browser, 'Page.removeScriptToEvaluateOnNewDocument', ['identifier' => $id]);
        }
        $this->scripts = [];
    }

    private function open(Browser $browser, string $fragment = '', string $query = ''): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/shellquartet/edit?visit='.uniqid().$query.$fragment)
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->pause(150);
    }

    private function js(Browser $browser, string $expression)
    {
        return $browser->script('return '.$expression.';')[0];
    }

    /** What is shown of the tabs: the section, the marked link, the marked phone header, the address. */
    private function shown(Browser $browser): array
    {
        return $this->js($browser, '(function () {
            var of = function (selector, test) { return Array.prototype.filter.call(document.querySelectorAll(selector), test).map(function (e) { return e.id || e.dataset.section; }).join(","); };
            return [
                of(".section-content", function (s) { return s.style.display !== "none"; }),
                of(".section-nav-link", function (l) { return l.classList.contains("nav-active"); }),
                of(".mobile-section-header", function (h) { return h.classList.contains("active"); }),
                window.location.hash,
            ];
        })()');
    }

    private function tab(string $id): array
    {
        return [$id, $id, $id, '#'.$id];
    }

    /** The tabs marked as holding something wrong: their links, and their headers on a phone. */
    private function marked(Browser $browser): array
    {
        return $this->js($browser, '[".section-nav-link", ".mobile-section-header"].map(function (s) { return Array.prototype.map.call(document.querySelectorAll(s + ".validation-error"), function (e) { return e.dataset.section; }).join(","); })');
    }

    private function openRows(Browser $browser): array
    {
        return $this->js($browser, 'Array.prototype.map.call(document.querySelectorAll("button[data-row-group][aria-expanded=true]"), function (b) { return b.getAttribute("aria-controls"); })');
    }

    private function field(Browser $browser, string $selector, string $value, string $event = 'input'): void
    {
        $browser->script('var f = document.querySelector('.json_encode($selector).'); f.value = '.json_encode($value).'; f.dispatchEvent(new Event("'.$event.'", { bubbles: true }));');
        $browser->pause(60);
    }

    public function test_a_tab_is_shown_by_its_link_its_phone_header_and_the_address(): void
    {
        $this->schedule();
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->assertSame($this->tab('section-details'), $this->shown($browser), 'the first tab, and its address');
            $prevented = 'document.querySelector("a[data-section=section-style]").dispatchEvent(new MouseEvent("click", { bubbles: true, cancelable: true }))';
            $this->assertFalse($this->js($browser, $prevented), 'the link does not travel');
            $this->assertSame($this->tab('section-style'), $this->shown($browser));
            $browser->script('document.querySelector(".mobile-section-header[data-section=section-engagement]").click();');
            $this->assertSame($this->tab('section-engagement'), $this->shown($browser));
            // Pressing the tab you are on leaves its open row alone.
            $browser->script('document.querySelector("button[aria-controls=engagement-tab-requests]").click(); document.querySelector("a[data-section=section-engagement]").click();');
            $this->assertSame(['engagement-tab-requests'], $this->openRows($browser));
            // Neither press moved the history on.
            $length = $this->js($browser, 'window.history.length');
            $browser->script('window.FormKit.showSection("section-tickets");');
            $this->assertSame($this->tab('section-tickets'), $this->shown($browser));
            $this->assertSame($length, $this->js($browser, 'window.history.length'));
            // An address changed in place is followed, one that names nothing is not.
            $browser->script('window.location.hash = "integration-tab-auto-import";');
            $browser->pause(150);
            $this->assertSame('section-integrations', $this->shown($browser)[0]);
            $this->assertContains('integration-tab-auto-import', $this->openRows($browser));
            $browser->script('window.location.hash = "nothing-here";');
            $browser->pause(150);
            $this->assertSame('section-integrations', $this->shown($browser)[0]);
        });
    }

    /** What a link asks for beside the address: a row of Settings, a row of Integrations, the Email row by its old links. */
    public function test_a_link_can_ask_for_a_row_or_a_field(): void
    {
        $role = $this->schedule();
        $this->browse(function (Browser $browser) use ($role) {
            // The Email row is drawn on the hosted install alone: a row like it, there before the page's script looks.
            $this->beforeEveryPage($browser, 'document.addEventListener("DOMContentLoaded", function () {
                if (! document.getElementById("integration-tab-email")) {
                    document.getElementById("section-integrations").insertAdjacentHTML("beforeend", "<button type=button data-row-group=integration data-tab=email aria-controls=integration-tab-email aria-expanded=false>Email</button><div id=integration-tab-email class=event-subrow-body hidden>x</div>");
                }
                ["detailsActiveTab", "linksActiveTab", "customizeActiveTab", "settingsActiveTab", "engagementActiveTab", "integrationActiveTab", "styleActiveTab", "somethingElse"].forEach(function (k) { localStorage.setItem(k, "x"); });
            });');
            foreach ([
                ['', '&settings_tab=notifications', 'section-details', ['settings-tab-notifications']],
                ['#section-settings', '&settings_tab=nothing', 'section-settings', []],
                ['#section-integrations', '&tab=email', 'section-integrations', ['integration-tab-email']],
                ['#section-integrations', '', 'section-integrations', []],
                ['#section-style', '&tab=email', 'section-style', []],
                // The row an old address opened is not taken over by the Email row.
                ['#section-auto-import', '&tab=email', 'section-integrations', ['integration-tab-auto-import']],
                ['', '&integration_tab=email', 'section-integrations', ['integration-tab-email']],
                ['', '&integration_tab=nothing', 'section-details', []],
                ['', '&integration_tab=auto-import', 'section-details', []],
            ] as [$fragment, $query, $tab, $rows]) {
                $this->open($browser, $fragment, $query);
                $this->assertSame([$tab, $rows], [$this->shown($browser)[0], $this->openRows($browser)], $fragment.$query);
            }
            $this->assertSame(['somethingElse'], $this->js($browser, 'Object.keys(localStorage).filter(function (k) { return /ActiveTab$|somethingElse/.test(k); })'), 'the keys of the old strips go, and nothing else');
            $browser->script('localStorage.removeItem("somethingElse");');

            // The mail about a calendar sync calls Outlook by its name.
            $role->forceFill(['microsoft_sync_direction' => 'to'])->save();
            $this->open($browser, '', '&integration_tab=outlook');
            $this->assertSame(['section-integrations', ['integration-tab-microsoft']], [$this->shown($browser)[0], $this->openRows($browser)]);

            // While mail is failing the Email row opens by itself, for a link to the tab alone.
            $role->forceFill(['email_settings_failed_at' => now()->subHour()])->save();
            $this->open($browser, '#section-integrations');
            $this->assertSame(['integration-tab-email'], $this->openRows($browser));
            $this->open($browser, '#section-tickets');
            $this->assertSame([], $this->openRows($browser));
        });
    }

    /** Until the page has settled it stays at its top; a field a link asked for is then brought into view. */
    public function test_the_page_is_held_at_its_top_until_it_has_settled(): void
    {
        $this->schedule();
        $this->browse(function (Browser $browser) {
            $this->beforeEveryPage($browser, 'window.__at = [];
                window.addEventListener("load", function () {
                    setTimeout(function () { window.scrollTo(0, 250); setTimeout(function () { window.__at.push(Math.round(window.scrollY)); }, 60); }, 120);
                    setTimeout(function () { window.__before = Math.round(window.scrollY); window.scrollTo(0, 250); setTimeout(function () { window.__at.push(Math.round(window.scrollY)); }, 100); }, 900);
                });');
            $this->open($browser);
            $browser->waitUntil('window.__at.length === 2', 5);
            $this->assertSame([0, 250], $this->js($browser, 'window.__at'));
            $this->assertNotSame('name', $this->js($browser, 'document.activeElement.id'), 'a schedule that exists does not take the keyboard');

            // A field to land on, once it may scroll; only the two that links ask for. (In a low window, where it is out of view.)
            $browser->resize(1400, 520);
            foreach (['links-tab-social_links' => ['#page-tab-gallery', true], 'name' => ['', false]] as $id => [$fragment, $moves]) {
                $this->open($browser, $fragment, '&focus='.$id);
                $browser->waitUntil('window.__at.length === 2', 5);
                $this->assertSame($moves, $this->js($browser, 'window.__before > 0'), $id);
            }
            $this->assertNotSame('name', $this->js($browser, 'document.activeElement.id'), 'an address cannot name any field it likes');

            $browser->resize(1920, 1080);
        });
    }

    public function test_a_save_the_browser_stops_points_at_every_tab_and_shows_the_first(): void
    {
        $this->schedule();
        $this->browse(function (Browser $browser) {
            $this->open($browser, '#section-tickets');
            $browser->script('
                window.__said = []; window.__sent = [];
                ["errors", "saving"].forEach(function (n) { document.addEventListener("formkit:" + n, function (e) { window.__said.push([n, JSON.stringify(e.detail)]); }); });
                document.addEventListener("submit", function (e) { window.__sent.push(e.defaultPrevented); e.preventDefault(); });
                var website = document.getElementById("website"); website.value = "not an address";
                // Not fields of the form, each of them wrong: no name, disabled, outside every tab.
                document.getElementById("section-style").insertAdjacentHTML("beforeend", "<input id=probe-noname type=email value=x><input id=probe-off name=probe_off type=email value=x disabled>");
                document.getElementById("edit-form").insertAdjacentHTML("afterbegin", "<input id=probe-out name=probe_out type=email value=x hidden>");
                window.__save = function () { window.__said = []; window.__sent = []; window.__goes = document.getElementById("edit-form").dispatchEvent(new Event("submit", { bubbles: true, cancelable: true })); };
                // What is done to the field that is shown: the keyboard first, or the message closes again.
                window.__done = [];
                ["focus", "scrollIntoView", "reportValidity"].forEach(function (n) { var own = website[n]; website[n] = function () { window.__done.push(n); return own.apply(this, arguments); }; });
                window.__save();
            ');
            $browser->pause(250);
            $this->assertSame(['section-details', 'section-details'], $this->marked($browser));
            $this->assertSame([[['errors', '{"sections":["section-details"]}']], []], [$this->js($browser, 'window.__said'), $this->js($browser, 'window.__sent')], 'said once, and nobody else hears the save');
            $this->assertFalse($this->js($browser, 'window.__goes'), 'the browser is told not to send it');
            $this->assertSame(['focus', 'scrollIntoView', 'reportValidity'], $this->js($browser, 'window.__done'));
            $this->assertSame(['section-details', 'website'], [$this->shown($browser)[0], $this->js($browser, 'document.activeElement.id')], 'shown, and the keyboard is in it');

            // Two tabs: both are named, in the page's order, and the first field is the one shown.
            $browser->script('document.getElementById("name").value = ""; document.getElementById("new_subdomain").value = "Not One"; window.FormKit.showSection("section-style"); window.__save();');
            $browser->pause(250);
            $this->assertSame(['section-details,section-settings', 'section-details,section-settings'], $this->marked($browser));
            $this->assertSame([['errors', '{"sections":["section-details","section-settings"]}']], $this->js($browser, 'window.__said'));
            $this->assertSame('name', $this->js($browser, 'document.activeElement.id'));

            // The address editor is folded away until Edit: it is opened for the field inside it.
            $browser->script('document.getElementById("name").value = "Shell"; document.getElementById("website").value = ""; window.__save();');
            $browser->pause(250);
            $this->assertSame(['section-settings', 'new_subdomain', false], [$this->shown($browser)[0], $this->js($browser, 'document.activeElement.id'), $this->js($browser, 'document.getElementById("subdomain-edit").classList.contains("hidden")')]);

            // Nothing in the way: the bar is told that nothing is wrong, then that it is saving.
            $browser->script('document.getElementById("new_subdomain").value = "one"; window.__save();');
            $this->assertSame([[['errors', '{"sections":[]}'], ['saving', '{"saving":true}']], [false]], [$this->js($browser, 'window.__said'), $this->js($browser, 'window.__sent')]);
        });
    }

    /** A field the browser itself calls invalid marks its tab, and a required one put right takes the mark away. */
    public function test_a_field_put_right_takes_its_tabs_mark_away(): void
    {
        $this->schedule();
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->assertSame(['', ''], $this->marked($browser));
            $this->field($browser, '#name', '');
            $this->assertSame(['section-details', 'section-details'], $this->marked($browser));
            $this->field($browser, '#name', 'Shell', 'change');
            $this->assertSame(['', ''], $this->marked($browser));
        });
    }

    /** What the page points at is let go once it is put right, field by field: the tab's mark, and "Check: ..." in the save bar. */
    public function test_a_tab_put_right_is_no_longer_pointed_at(): void
    {
        $this->schedule();
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $bar = fn () => trim(preg_replace('/\s+/', ' ', $this->js($browser, 'document.querySelector("#form-save-bar .event-save-status").innerText')));
            $check = fn (string ...$tabs) => __('messages.check_tabs').': '.implode(' · ', $tabs);
            // The website is not a required field, and the last to be put right. Nothing is sent: the last listener stops it.
            $browser->script('document.addEventListener("submit", function (e) { e.preventDefault(); });');
            $this->field($browser, '#website', 'not an address');
            $this->field($browser, '#email', 'nobody');
            $this->field($browser, '#new_subdomain', '');
            $browser->script('document.getElementById("new_subdomain").setAttribute("minlength", "3"); document.getElementById("new_subdomain").required = false; document.getElementById("new_subdomain").setCustomValidity("Too short"); document.getElementById("edit-form").dispatchEvent(new Event("submit", { bubbles: true, cancelable: true }));');
            $browser->pause(200);
            $this->assertSame(['section-details,section-settings', 'section-details,section-settings'], $this->marked($browser));
            $this->assertSame($check(__('messages.details'), __('messages.schedule_settings')), $bar());

            // One of the two in Details is still wrong, whatever else is typed there.
            $this->field($browser, '#email', 'shell@gmail.com');
            $this->field($browser, '#name', 'Shell');
            $this->assertSame('section-details,section-settings', $this->marked($browser)[0]);
            $this->field($browser, '#website', 'https://example.org', 'change');
            $this->assertSame(['section-settings', 'section-settings'], $this->marked($browser));
            $this->assertSame($check(__('messages.schedule_settings')), $bar());
            $browser->script('document.getElementById("new_subdomain").setCustomValidity("");');
            $this->field($browser, '#new_subdomain', 'shellquartet');
            $this->assertSame(['', ''], $this->marked($browser));
            $this->assertStringNotContainsString(__('messages.check_tabs'), $bar());
        });
    }

    /** A save the server refused: every tab with a message is marked, the first is shown, the bar names them. */
    public function test_a_save_the_server_refused_marks_every_tab_with_a_message(): void
    {
        $this->schedule();
        $this->browse(function (Browser $browser) {
            $this->beforeEveryPage($browser, 'window.__said = []; document.addEventListener("formkit:errors", function (e) { window.__said.push(e.detail.sections); });
                document.addEventListener("DOMContentLoaded", function () { if (! /plant=1/.test(location.search)) { return; }
                    document.getElementById("new_subdomain").insertAdjacentHTML("afterend", "<ul class=text-red-600><li>Taken</li></ul>");
                    document.getElementById("integration-tab-auto-import").insertAdjacentHTML("beforeend", "<ul class=text-red-400><li>No</li></ul>");
                });
                // What the page writes in its own fields as it starts is no change made by the reader.
                window.addEventListener("load", function () { if (/plant=1/.test(location.search)) { window.__early = ! window.FormKit.isArmed(); document.getElementById("new_subdomain").dispatchEvent(new Event("input", { bubbles: true })); } });');
            $this->open($browser, '#section-style', '&plant=1');
            $this->assertSame('section-settings', $this->shown($browser)[0], 'the message wins over the address');
            $this->assertTrue($this->js($browser, 'window.__early'), 'the field was written before the page had started');
            $this->assertSame(['section-settings,section-integrations', 'section-settings,section-integrations'], $this->marked($browser));
            $this->assertSame([['section-settings', 'section-integrations']], $this->js($browser, 'window.__said'));
            $this->assertFalse($this->js($browser, 'document.getElementById("subdomain-edit").classList.contains("hidden")'), 'the address editor is open, its message can be read');
            // The next change in one of them lets that one go.
            $this->field($browser, '#new_subdomain', 'another');
            $this->assertSame(['section-integrations', 'section-integrations'], $this->marked($browser));
            $this->assertSame(['section-integrations'], $this->js($browser, 'window.__said[window.__said.length - 1]'));
        });
    }

    /** Links from one tab into another, by an ordinary press only; the Help link hears that the address changed. */
    public function test_a_link_inside_the_form_goes_where_it_says(): void
    {
        $this->schedule();
        $this->browse(function (Browser $browser) {
            $this->open($browser, '#section-style');
            $browser->script('
                window.__pops = 0; window.addEventListener("popstate", function () { window.__pops++; });
                window.__scrolls = []; window.scrollTo = function (o) { window.__scrolls.push(["top", o && o.top, o && o.behavior]); };
                Element.prototype.scrollIntoView = function (o) { window.__scrolls.push([this.getAttribute("aria-controls") || this.dataset.section, o.block, o.behavior]); };
                document.getElementById("section-style").insertAdjacentHTML("beforeend",
                    "<a id=j-tab data-form-jump=section-tickets href=\"#section-tickets\"><b>x</b></a><a id=j-row data-form-jump=engagement-tab-requests href=\"#x\">x</a>"
                    + "<a id=j-none data-form-jump=no-such href=\"#x\">x</a><a id=j-mail class=js-email-settings-link href=\"#section-integrations\">x</a><a id=j-social href=\"#links-tab-social_links\">x</a>");
                // Whether the press was taken over, and where it led.
                window.__press = function (selector, init) {
                    window.__scrolls = []; window.__pops = 0;
                    window.addEventListener("click", function (e) { window.__taken = e.defaultPrevented; e.preventDefault(); }, { once: true });
                    document.querySelector(selector).dispatchEvent(new MouseEvent("click", Object.assign({ bubbles: true, cancelable: true }, init || {})));
                    return [window.__taken, window.__scrolls, window.__pops];
                };
            ');
            foreach (['metaKey' => true, 'ctrlKey' => true, 'shiftKey' => true, 'button' => 1] as $key => $value) {
                $this->assertSame([false, [], 0], $this->js($browser, 'window.__press("#j-tab b", '.json_encode([$key => $value]).')'), $key.': the browser has its own way with it');
            }
            $this->assertSame('section-style', $this->shown($browser)[0]);
            $this->assertSame([true, [['top', 0, 'smooth']], 1], $this->js($browser, 'window.__press("#j-tab b")'));
            $this->assertSame($this->tab('section-tickets'), $this->shown($browser));
            $this->assertSame([true, [['engagement-tab-requests', 'start', 'smooth']], 1], $this->js($browser, 'window.__press("#j-row")'));
            $this->assertSame(['section-engagement', '#engagement-tab-requests'], [$this->shown($browser)[0], $this->shown($browser)[3]]);
            $this->assertSame([true, [], 0], $this->js($browser, 'window.__press("#j-none")'));
            $this->assertSame('section-engagement', $this->shown($browser)[0]);
            // The accounts: something inside a row that is not the row itself.
            $this->assertSame([true, [['top', 0, 'smooth']], 1], $this->js($browser, 'window.__press("#j-social")'));
            $this->assertSame(['section-page', '#links-tab-social_links'], [$this->shown($browser)[0], $this->shown($browser)[3]]);
            // Email settings: the tab alone where there is no Email row, and the row where there is one.
            $this->assertTrue($this->js($browser, 'window.__press("#j-mail")')[0]);
            $this->assertSame($this->tab('section-integrations'), $this->shown($browser));
            $browser->script('document.getElementById("section-integrations").insertAdjacentHTML("beforeend", "<button type=button data-row-group=integration data-tab=email aria-controls=integration-tab-email aria-expanded=false>Email</button><div id=integration-tab-email class=event-subrow-body hidden>x</div>"); window.FormKit.showSection("section-style");');
            $this->assertSame([true, [['integration-tab-email', 'start', 'smooth']], 1], $this->js($browser, 'window.__press("#j-mail")'));
            $this->assertContains('integration-tab-email', $this->openRows($browser));

            // On a phone a tab opens below the others: its header is what is brought into view.
            $browser->resize(390, 844)->pause(200);
            $this->assertSame([true, [['section-tickets', 'start', 'smooth']], 1], $this->js($browser, 'window.__press("#j-tab b")'));
            $browser->resize(1920, 1080);
        });
    }

    /** Help follows to the two lists of links: Videos is a row, Social links stands open and is reached by its address. */
    public function test_help_follows_to_the_lists_of_links(): void
    {
        $this->schedule();
        $this->browse(function (Browser $browser) {
            $help = fn () => $this->js($browser, 'document.querySelector(".js-help-link").href.replace(/^.*\/docs/, "/docs")');
            $this->open($browser, '#section-page');
            $browser->script('document.querySelector("button[data-row-group][aria-controls=page-tab-videos]").click();');
            $this->assertSame('/docs/creating-schedules#videos', $help());
            foreach (['links-tab-social_links' => 'social-links', 'links-tab-youtube_videos' => 'videos'] as $id => $anchor) {
                $this->open($browser, '#'.$id);
                $this->assertSame('/docs/creating-schedules#'.$anchor, $help(), $id);
            }
        });
    }

    /** Mailing list and Notifications each say how the other's switch stands, from the moment the page is there. */
    public function test_each_of_two_notes_says_how_the_others_switch_stands(): void
    {
        $this->schedule('talent', ['announce_new_events' => true, 'show_subscribe_panel' => true]);
        $this->browse(function (Browser $browser) {
            // A browser that restores a form ticks a switch without a word, before the page's script looks.
            $this->beforeEveryPage($browser, 'document.addEventListener("DOMContentLoaded", function () { if (/restored=1/.test(location.search)) { document.querySelector("input[type=checkbox][name=announce_new_events]").checked = false; document.querySelector("input[type=checkbox][name=show_subscribe_panel]").checked = false; } });');
            $notes = '["mailing-list-note", "announce-list-note"].map(function (id) { return document.querySelector("#" + id + " [data-note-text]").textContent.trim(); })';
            $on = [__('messages.mailing_list_note_on'), __('messages.announce_list_panel_on')];
            $off = [__('messages.mailing_list_note_off'), __('messages.announce_list_panel_off')];
            $this->open($browser, '', '&restored=1');
            $this->assertSame($off, $this->js($browser, $notes));
            $this->open($browser);
            $this->assertSame($on, $this->js($browser, $notes));
            $switch = fn (string $name) => $browser->script('document.querySelector("input[type=checkbox][name='.$name.']").click();');
            $switch('announce_new_events');
            $this->assertSame([$off[0], $on[1]], $this->js($browser, $notes));
            $switch('show_subscribe_panel');
            $this->assertSame($off, $this->js($browser, $notes));
            $switch('announce_new_events');
            $this->assertSame([$on[0], $off[1]], $this->js($browser, $notes));
        });
    }

    /** The verification of the schedule's phone, drawn on the hosted install: its markup put where it stands, its two addresses answered here. */
    public function test_a_phone_number_is_verified_by_its_code(): void
    {
        $this->schedule('talent', ['phone' => '+12125550123']);
        $markup = Blade::render('<div id="role-phone-verify-section" data-no-dirty><p>Not verified</p><x-secondary-button type="button" id="role-phone-send-code-btn">{{ __("messages.verify") }}</x-secondary-button>
            <div id="role-phone-code-input" style="display: none;"><input type="text" id="role-phone-verification-code" maxlength="6"><x-secondary-button type="button" id="role-phone-verify-code-btn">{{ __("messages.verify") }}</x-secondary-button></div>
            <p id="role-phone-verify-message" style="display: none;"></p></div>');
        $this->browse(function (Browser $browser) use ($markup) {
            $this->beforeEveryPage($browser, 'var markup = '.json_encode($markup).'; window.__calls = [];
                document.addEventListener("DOMContentLoaded", function () { document.getElementById("role_phone").closest(".mb-6").insertAdjacentHTML("beforeend", markup); });
                var real = window.fetch;
                window.fetch = function (url, options) {
                    if (! /\/phone\/(send|verify)-code$/.test(String(url))) { return real.apply(this, arguments); }
                    window.__calls.push([String(url).replace(location.origin, ""), options.method, options.headers["X-CSRF-TOKEN"] === document.querySelector("meta[name=csrf-token]").content, options.headers.Accept, options.headers["Content-Type"], options.body || null]);
                    return new Promise(function (resolve, reject) { window.__answer = function (body) { body ? resolve(new Response(JSON.stringify(body), { status: 200 })) : reject(new Error("down")); }; });
                };');
            $this->open($browser);
            $state = '(function () { var m = document.getElementById("role-phone-verify-message"), s = document.getElementById("role-phone-send-code-btn"), v = document.getElementById("role-phone-verify-code-btn");
                return [m.style.display, m.textContent, (m.className.match(/text-(red|green)-600/) || ["", ""])[1], s.disabled, s.textContent.trim(), s.style.display, document.getElementById("role-phone-code-input").style.display, v.disabled]; })()';
            $verify = __('messages.verify');
            $press = function (string $id, ?array $answer) use ($browser) {
                $browser->script('document.getElementById("'.$id.'").click();');
                $browser->pause(50);
                $browser->script('window.__held = [document.getElementById("'.$id.'").disabled, document.getElementById("'.$id.'").textContent.trim()]; window.__answer('.json_encode($answer).');');
                $browser->pause(100);

                return $this->js($browser, 'window.__held');
            };
            // The line is down, the server refuses, the code is sent.
            $this->assertSame([true, '...'], $press('role-phone-send-code-btn', null));
            $this->assertSame(['none', '', '', false, $verify, '', 'none', false], $this->js($browser, $state));
            $press('role-phone-send-code-btn', ['success' => false, 'message' => 'Wait a little']);
            $this->assertSame(['', 'Wait a little', 'red', false, $verify, '', 'none', false], $this->js($browser, $state));
            $press('role-phone-send-code-btn', ['success' => true, 'message' => 'On its way']);
            $this->assertSame(['', 'On its way', 'green', true, '...', 'none', '', false], $this->js($browser, $state));

            // The code is asked about at once and is no part of a save: typing it leaves nothing unsaved.
            $this->field($browser, '#role-phone-verification-code', '123456');
            $this->assertSame([], $this->js($browser, 'window.FormKit.dirtySections()'));
            $this->assertSame([true, $verify], $press('role-phone-verify-code-btn', null));
            $this->assertFalse($this->js($browser, $state)[7]);
            $press('role-phone-verify-code-btn', ['success' => false, 'message' => 'Not it']);
            $this->assertSame(['', 'Not it', 'red', false], [...array_slice($this->js($browser, $state), 0, 3), $this->js($browser, $state)[7]]);
            $press('role-phone-verify-code-btn', ['success' => true, 'message' => 'Verified <b>']);
            $this->assertSame(['Verified <b>', 1, true], $this->js($browser, '(function () { var s = document.getElementById("role-phone-verify-section"); return [s.textContent, s.children.length, /text-green-600/.test(s.firstChild.className)]; })()'));

            $calls = $this->js($browser, 'window.__calls');
            $this->assertSame(['/shellquartet/phone/send-code', 'POST', true, 'application/json', 'application/json', null], $calls[0]);
            $this->assertSame(['/shellquartet/phone/verify-code', 'POST', true, 'application/json', 'application/json', '{"code":"123456"}'], $calls[3]);
            $this->assertCount(6, $calls);
        });
    }

    /** Enter in the box of the code asks about the code: it sent the whole form, and the code with nobody. */
    public function test_enter_in_the_code_box_verifies_and_does_not_save(): void
    {
        $this->schedule('talent', ['phone' => '+12125550123']);
        $this->browse(function (Browser $browser) {
            $this->beforeEveryPage($browser, 'window.__calls = []; window.__sent = 0;
                document.addEventListener("DOMContentLoaded", function () {
                    document.getElementById("name").insertAdjacentHTML("afterend", "<input type=text id=role-phone-verification-code maxlength=6><button type=button id=role-phone-verify-code-btn>Verify</button><p id=role-phone-verify-message></p>");
                });
                document.addEventListener("submit", function (e) { window.__sent++; e.preventDefault(); });
                var real = window.fetch;
                window.fetch = function (url, options) { if (! /verify-code$/.test(String(url))) { return real.apply(this, arguments); } window.__calls.push(options.body); return new Promise(function () {}); };');
            $this->open($browser);
            $browser->type('#role-phone-verification-code', '123456');
            // An Enter that ends a word being composed is not a press.
            $browser->script('document.getElementById("role-phone-verification-code").dispatchEvent(new KeyboardEvent("keydown", { key: "Enter", isComposing: true, bubbles: true, cancelable: true }));');
            $this->assertSame([], $this->js($browser, 'window.__calls'));
            $browser->keys('#role-phone-verification-code', '{enter}')->pause(200);
            $this->assertSame([['{"code":"123456"}'], 0], $this->js($browser, '[window.__calls, window.__sent]'));
        });
    }

    /** Copy says so for a moment. Pressed again in that moment it kept saying so for good. */
    public function test_copy_pressed_twice_gives_the_button_back(): void
    {
        $role = $this->schedule('talent', ['gift_cards_enabled' => true, 'gift_card_amounts' => [25], 'gift_card_payment_method' => 'cash']);
        $group = new Group;
        $group->forceFill(['role_id' => $role->id, 'name' => 'Main stage', 'slug' => 'main-stage'])->save();
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->script('Object.defineProperty(navigator, "clipboard", { configurable: true, value: { writeText: function () { return Promise.resolve(); } } });
                document.getElementById("section-details").insertAdjacentHTML("beforeend", "<button type=button data-action=copy-vanity-url data-url=x><b>Copy</b></button><button type=button data-action=copy-hostname><b>Copy</b></button>");
                window.__buttons = ["#copy-schedule-link-btn", "[data-action=copy-role-url]", "[data-action=copy-hostname]", "[data-action=copy-group-url]", "[data-action=copy-vanity-url]", "#copy-gift-card-url", ".js-copy-feed-url[data-feed=rss_feed_url]"].map(function (s) { return [s, document.querySelector(s)]; });
                window.__was = window.__buttons.map(function (b) { return b[1].innerHTML; });
                window.__press = function () { window.__buttons.forEach(function (b) { b[1].click(); }); };
                window.__changed = function () { return window.__buttons.filter(function (b, i) { return b[1].innerHTML !== window.__was[i]; }).map(function (b) { return b[0]; }); };');
            $all = $this->js($browser, 'window.__buttons.map(function (b) { return b[0]; })');
            $browser->script('window.__press();');
            $browser->pause(1000);
            $this->assertSame($all, $this->js($browser, 'window.__changed()'), 'each says so');
            $browser->script('window.__press();');
            $browser->pause(1200);
            $this->assertSame($all, $this->js($browser, 'window.__changed()'), 'and for its whole moment from the last press');
            $browser->pause(1300);
            $this->assertSame([], $this->js($browser, 'window.__changed()'), 'then each is what it was');
        });
    }

    /** The buttons and fields that answer through the page's one handler and that no other journey presses. */
    public function test_the_small_buttons_and_fields_answer(): void
    {
        $this->schedule();
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->script('
                window.__copied = []; Object.defineProperty(navigator, "clipboard", { configurable: true, value: { writeText: function (t) { window.__copied.push(t); return Promise.resolve(); } } });
                document.getElementById("section-details").insertAdjacentHTML("beforeend",
                    "<div id=p-outer><div><button type=button id=p-parent data-action=remove-parent-item><i>x</i></button></div></div>"
                    + "<div id=p-row data-list-row><p><button type=button id=p-list data-action=remove-list-row>x</button></p></div>"
                    + "<button type=button id=p-copy data-action=copy-vanity-url data-url=\"https://example.org/x\"><b>Copy</b></button>"
                    + "<button type=button id=p-none data-action=no-such-thing>x</button>");
                ["p-none", "p-copy"].forEach(function (id) { document.getElementById(id).click(); });
                document.querySelector("#p-parent i").click();
            ');
            $browser->pause(80);
            $this->assertSame([false, true], $this->js($browser, '[document.getElementById("p-outer") !== null, document.getElementById("p-row") !== null]'), 'its own row goes, and no other');
            $browser->script('document.getElementById("p-list").click();');
            $this->assertNull($this->js($browser, 'document.getElementById("p-row")'));
            $this->assertSame([['https://example.org/x'], true], [$this->js($browser, 'window.__copied'), $this->js($browser, '/<svg/.test(document.getElementById("p-copy").innerHTML)')]);
            $browser->pause(1700);
            $this->assertSame('<b>Copy</b>', $this->js($browser, 'document.getElementById("p-copy").innerHTML'));

            // The address as it is typed, and the angle of a gradient beside its slider.
            $this->field($browser, '#new_subdomain', 'My Own_Place-9!');
            $this->assertSame('myownplace-9', $this->js($browser, 'document.getElementById("new_subdomain").value'));
            $this->field($browser, '[data-action="rotation-input"]', '45');
            $this->assertSame('45°', $this->js($browser, 'document.getElementById("rotation_value").textContent'));

            // Choosing a picture opens the field it belongs to, without emptying it first.
            $this->assertSame(['profile_image'], $this->js($browser, '(function () { var pressed = []; HTMLInputElement.prototype.click = function () { pressed.push(this.id); }; document.getElementById("profile_image_tile").click(); delete HTMLInputElement.prototype.click; return pressed; })()'));
        });
    }

    /** Order is behaviour here: everything the page's own script starts to listen to, as it starts, and what stands between. */
    public function test_the_page_starts_in_its_own_order(): void
    {
        $role = $this->schedule();
        $group = new Group;
        $group->forceFill(['role_id' => $role->id, 'name' => 'Main stage', 'slug' => 'main-stage'])->save();
        $this->browse(function (Browser $browser) {
            $this->beforeEveryPage($browser, self::RECORDER);
            $this->open($browser, '#section-gallery');
            $trace = $this->js($browser, 'window.__trace');
            if (getenv('SHELL_TRACE')) {
                file_put_contents(getenv('SHELL_TRACE'), implode("\n", $trace)."\n");
            }
            $landmarks = array_values(array_filter($trace, fn (string $step) => preg_match(self::LANDMARKS, $step)));
            $this->assertSame(self::START, $landmarks);
        });
    }

    /** Writes down what the page's own script (and no other) looks up, listens to, scrolls and says, in order. */
    private const RECORDER = <<<'JS'
        window.__trace = [];
        Error.stackTraceLimit = 60;
        var note = function (what) { if (/\/role-edit-[\w-]+\.js/.test(new Error().stack)) { window.__trace.push(what); } };
        var named = function (t) { return t === window ? 'window' : t === document ? 'document' : (t.id ? '#' + t.id : (t.tagName || String(t)).toLowerCase()); };
        var wrap = function (on, name, say) { var real = on[name]; on[name] = function () { note(say.apply(this, arguments)); return real.apply(this, arguments); }; };
        wrap(EventTarget.prototype, 'addEventListener', function (type, f, o) { return named(this) + ' hears ' + type + (o === true || (o && o.capture) ? ' first' : ''); });
        wrap(EventTarget.prototype, 'removeEventListener', function (type) { return named(this) + ' stops hearing ' + type; });
        wrap(EventTarget.prototype, 'dispatchEvent', function (e) { return named(this) + ' is told ' + e.type; });
        wrap(Document.prototype, 'getElementById', function (id) { return '#' + id; });
        wrap(Document.prototype, 'querySelector', function (s) { return s; });
        wrap(Document.prototype, 'querySelectorAll', function (s) { return 'all ' + s; });
        wrap(Storage.prototype, 'removeItem', function (k) { return 'forgets ' + k; });
        wrap(History.prototype, 'replaceState', function (a, b, url) { return 'address ' + String(url).replace(/^.*#/, '#'); });
        wrap(window, 'scrollTo', function () { return 'to the top'; });
        ['DOMContentLoaded', 'load'].forEach(function (n) { (n === 'load' ? window : document).addEventListener(n, function () { window.__trace.push('-- ' + n); }); });
    JS;

    private const LANDMARKS = '/^--|^(window|document|#edit-form) (hears|stops)|^forgets details|^address|^#(view_map_button|role-phone-send-code-btn)$|^all \.(section-nav-link|mobile-section-header)$/';

    private const START = [
        'document hears style:sync',
        'document hears DOMContentLoaded',
        'document hears DOMContentLoaded',
        'document hears DOMContentLoaded',
        'document hears DOMContentLoaded',
        'address #page-tab-gallery',
        'window hears hashchange',
        'document hears paste',
        'document hears keydown',
        'document hears click',
        '#edit-form hears submit first',
        'window hears scroll',
        'document hears click first',
        'document hears DOMContentLoaded',
        'document hears DOMContentLoaded',
        'document hears DOMContentLoaded',
        'document hears DOMContentLoaded',
        'document hears DOMContentLoaded',
        'document hears DOMContentLoaded',
        'document hears DOMContentLoaded',
        'window hears load',
        'document hears DOMContentLoaded',
        'document hears DOMContentLoaded',
        'document hears DOMContentLoaded',
        'document hears DOMContentLoaded',
        '-- DOMContentLoaded',
        'document hears click',
        'all .section-nav-link',
        'all .mobile-section-header',
        'window hears hashchange',
        'address #section-page',
        '#edit-form hears invalid first',
        '#edit-form hears submit',
        '#edit-form hears input',
        '#edit-form hears change',
        'forgets detailsActiveTab',
        'document hears click',
        'document hears change',
        'document hears style:ready',
        'document hears change',
        'document hears change',
        'document hears click',
        'window hears load',
        '#edit-form hears input',
        '#edit-form hears change',
        'window hears load',
        'document hears click first',
        'document hears mouseup',
        'document hears touchend',
        'document hears keydown',
        'document hears keyup',
        'document hears mouseup',
        'document hears touchend',
        'document hears keydown',
        'document hears keyup',
        'document hears click',
        'document hears input',
        'document hears click',
        'document hears change',
        'document hears change',
        '#view_map_button',
        '#role-phone-send-code-btn',
        '-- load',
        'window stops hearing scroll',
    ];
}
