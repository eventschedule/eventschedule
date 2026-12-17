<?php

namespace Tests\Browser;

use App\Models\Event;
use App\Models\Role;
use App\Models\RoleSource;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The schedule form's lists of other schedules and of places to import from, as someone uses them:
 * a curator's event sources (their own tab: a row added with its sub-schedule list, a schedule found by
 * typing and picked from the list, a suggested schedule added by its chip), the approved schedules
 * under Engagement > Requests (the same picker, asking for claimed schedules), the import addresses
 * and cities under Integrations > Auto import with their Test button and its results dialog, and the
 * AI import form's fields under Settings > New events, whose "Required" shows only beside a field
 * that is on.
 *
 * The network is stubbed in the page (window.fetch, every call recorded), so nothing is searched or
 * imported; the saves at the end are real.
 */
class ScheduleImportListsJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private User $owner;

    private Role $curator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $this->curator = $this->role('importcurator', [
            'type' => 'curator', 'name' => 'Import Curator',
            'accept_requests' => true, 'require_approval' => true, 'approved_subdomains' => ['savedhall'],
        ]);
        $this->curator->groups()->create(['name' => 'Jazz <nights> & more', 'slug' => 'jazz-nights']);
        $this->curator->groups()->create(['name' => 'Folk', 'slug' => 'folk']);

        $saved = $this->role('savedhall', ['type' => 'venue', 'name' => 'Saved Hall']);
        RoleSource::create(['role_id' => $this->curator->id, 'source_role_id' => $saved->id]);

        // A venue the curator has shared an event with, so it is offered as a suggested source.
        $linked = $this->role('linkedvenue', ['type' => 'venue', 'name' => 'Linked Venue']);
        $this->role('otherhall', ['type' => 'venue', 'name' => 'Other Hall']);
        $event = new Event;
        $event->user_id = $this->owner->id;
        $event->creator_role_id = $linked->id;
        $event->name = 'Shared Night';
        $event->slug = 'shared-night';
        $event->starts_at = Carbon::now()->addDays(10)->setTime(19, 0)->format('Y-m-d H:i:s');
        $event->duration = 3;
        $event->save();
        $event->roles()->attach($linked->id, ['is_accepted' => true]);
        $event->roles()->attach($this->curator->id, ['is_accepted' => true]);
    }

    private function role(string $sub, array $attrs = []): Role
    {
        $role = new Role;
        $role->forceFill(array_merge([
            'subdomain' => $sub, 'user_id' => $this->owner->id, 'type' => 'talent', 'name' => ucfirst($sub),
            'email' => $sub.'@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'),
        ], $attrs))->save();
        $role->users()->attach($this->owner->id, ['level' => 'owner']);

        return $role->fresh();
    }

    /** Opens the form on a section, with the network stubbed: each call recorded, each answer set by the test. */
    private function open(Browser $browser, string $section): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/importcurator/edit?visit='.uniqid().'#'.$section)
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->pause(100);
        $browser->script('
            window.__calls = []; window.__mode = "answer"; window.__reply = { ok: true, data: [] };
            window.fetch = function (url, options) {
                options = options || {};
                window.__calls.push({ url: String(url), method: options.method || "GET", headers: options.headers || {}, body: options.body === undefined ? null : options.body });
                if (window.__mode === "throw") { return Promise.reject(new Error("offline")); }
                if (window.__mode === "hold") {
                    return new Promise(function (resolve) {
                        window.__settle = function (reply) { resolve({ ok: reply.ok, json: function () { return Promise.resolve(reply.data); } }); };
                    });
                }
                var reply = window.__reply;
                return Promise.resolve({ ok: reply.ok, json: function () { return Promise.resolve(reply.data); } });
            };
        ');
    }

    private function row(Browser $browser, string $selector): void
    {
        $browser->script('document.querySelector('.json_encode($selector).').scrollIntoView({ block: "center" });');
        $browser->pause(150);
        $browser->script('document.querySelector('.json_encode($selector).').click();');
        $browser->pause(250);
    }

    private function click(Browser $browser, string $selector): void
    {
        $browser->script('document.querySelector('.json_encode($selector).').click();');
        $browser->pause(200);
    }

    /** Types into a search box as a person would: the value set, then the input event. */
    private function typeIn(Browser $browser, string $expression, string $value): void
    {
        $browser->script('var el = '.$expression.'; el.value = '.json_encode($value).'; el.dispatchEvent(new Event("input", { bubbles: true }));');
    }

    private function js(Browser $browser, string $expression)
    {
        return $browser->script('return '.$expression.';')[0];
    }

    private function calls(Browser $browser): array
    {
        return $this->js($browser, 'window.__calls.slice()');
    }

    public function test_a_source_is_added_found_picked_and_suggested(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, 'section-sources');

            // The saved row: its search box listens too (only a script can type in it, it is read-only).
            $this->assertSame(1, $this->js($browser, 'document.querySelectorAll("#source-schedule-items [data-source-row]").length'));
            $this->typeIn($browser, 'document.querySelector("#source-schedule-items [data-source-search]")', 'Sa');
            $browser->pause(500);
            $this->assertCount(1, $this->calls($browser));
            $this->assertSame(route('role.search-subdomains').'?q=Sa&types=talent,venue&exclude[]=importcurator', $this->calls($browser)[0]['url']);
            $browser->script('window.__calls = [];');

            // A new row: the search box, an empty hidden value, the sub-schedule list with None first,
            // names escaped, and the focus in the search box.
            $this->click($browser, '[data-action="add-source-schedule"]');
            $row = 'document.querySelectorAll("#source-schedule-items [data-source-row]")[1]';
            $this->assertSame(2, $this->js($browser, 'document.querySelectorAll("#source-schedule-items [data-source-row]").length'));
            $this->assertSame('mb-4 relative', $this->js($browser, $row.'.className'));
            $this->assertSame('', $this->js($browser, $row.'.querySelector("input[name=\"source_schedules[]\"]").value'));
            $this->assertSame(__('messages.search_schedules_autocomplete'), $this->js($browser, $row.'.querySelector("[data-source-search]").placeholder'));
            $this->assertFalse($this->js($browser, $row.'.querySelector("[data-source-search]").readOnly'));
            $this->assertTrue($this->js($browser, 'document.activeElement === '.$row.'.querySelector("[data-source-search]")'));
            $options = $this->js($browser, 'Array.from('.$row.'.querySelectorAll("select[name=\"source_groups[]\"] option")).map(function (o) { return [o.value, o.textContent]; })');
            $this->assertCount(3, $options);
            $this->assertSame(['', __('messages.none')], $options[0]);
            $names = array_column($options, 1);
            $this->assertContains('Jazz <nights> & more', $names);
            $this->assertContains('Folk', $names);
            $this->assertStringContainsString('Jazz &lt;nights&gt; &amp; more', $this->js($browser, $row.'.querySelector("select").innerHTML'));
            $this->assertTrue($this->js($browser, $row.'.querySelector("[data-source-dropdown]").classList.contains("hidden")'));

            // One letter asks nothing; two ask once, after a pause, without the schedules already chosen.
            $search = $row.'.querySelector("[data-source-search]")';
            $this->typeIn($browser, $search, 'L');
            $browser->pause(450);
            $this->assertCount(0, $this->calls($browser));
            $browser->script('window.__reply = { ok: true, data: [
                { name: "<b>Bold</b> & Co", subdomain: "otherhall", city: "<i>Paris</i>" },
                { name: null, subdomain: "linkedvenue", city: null }
            ] };');
            $this->typeIn($browser, $search, 'Li');
            $this->typeIn($browser, $search, ' Lin ');
            $browser->pause(150);
            $this->assertCount(0, $this->calls($browser));
            $browser->pause(400);
            $calls = $this->calls($browser);
            $this->assertCount(1, $calls);
            $this->assertSame(route('role.search-subdomains').'?q=Lin&types=talent,venue&exclude[]=importcurator&exclude[]=savedhall', $calls[0]['url']);
            $this->assertSame(['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'], $calls[0]['headers']);

            // The list: one line per schedule, its name and city as text, its address under it.
            $dropdown = $row.'.querySelector("[data-source-dropdown]")';
            $this->assertFalse($this->js($browser, $dropdown.'.classList.contains("hidden")'));
            $this->assertSame(2, $this->js($browser, $dropdown.'.children.length'));
            $first = $dropdown.'.children[0]';
            $this->assertSame('px-3 py-2 cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-700', $this->js($browser, $first.'.className'));
            $this->assertSame(
                '<div class="font-medium text-sm text-gray-900 dark:text-gray-100" dir="auto">&lt;b&gt;Bold&lt;/b&gt; &amp; Co <span class="text-xs text-gray-400">&lt;i&gt;Paris&lt;/i&gt;</span></div><div class="text-xs text-gray-500 dark:text-gray-400">otherhall</div>',
                $this->js($browser, $first.'.innerHTML')
            );
            $this->assertSame(
                '<div class="font-medium text-sm text-gray-900 dark:text-gray-100" dir="auto">linkedvenue</div><div class="text-xs text-gray-500 dark:text-gray-400">linkedvenue</div>',
                $this->js($browser, $dropdown.'.children[1].innerHTML')
            );

            // A click outside closes the list.
            $this->click($browser, '#section-sources h2');
            $this->assertTrue($this->js($browser, $dropdown.'.classList.contains("hidden")'));
            $this->assertSame('', $this->js($browser, $dropdown.'.innerHTML'));

            // Asked again and picked: the value is kept, the box says the name and is read-only.
            $this->typeIn($browser, $search, 'Bo');
            $browser->pause(500);
            $browser->script($dropdown.'.children[0].click();');
            $browser->pause(150);
            $this->assertSame('otherhall', $this->js($browser, $row.'.querySelector("input[name=\"source_schedules[]\"]").value'));
            $this->assertSame('<b>Bold</b> & Co (otherhall)', $this->js($browser, $search.'.value'));
            $this->assertTrue($this->js($browser, $search.'.readOnly'));
            $this->assertTrue($this->js($browser, $search.'.classList.contains("bg-gray-50") && '.$search.'.classList.contains("dark:bg-gray-800")'));
            $this->assertTrue($this->js($browser, $dropdown.'.classList.contains("hidden")'));
            $this->assertSame('', $this->js($browser, $dropdown.'.innerHTML'));

            // Nothing found: the list stays closed.
            $browser->script('window.__reply = { ok: true, data: [] }; window.__calls = [];');
            $this->click($browser, '[data-action="add-source-schedule"]');
            $third = 'document.querySelectorAll("#source-schedule-items [data-source-row]")[2]';
            $this->typeIn($browser, $third.'.querySelector("[data-source-search]")', 'Zz');
            $browser->pause(500);
            $this->assertSame(route('role.search-subdomains').'?q=Zz&types=talent,venue&exclude[]=importcurator&exclude[]=savedhall&exclude[]=otherhall', $this->calls($browser)[0]['url']);
            $this->assertTrue($this->js($browser, $third.'.querySelector("[data-source-dropdown]").classList.contains("hidden")'));
            $this->assertSame('', $this->js($browser, $third.'.querySelector("[data-source-dropdown]").innerHTML'));
            // Back under two letters: closed and emptied.
            $browser->script($third.'.querySelector("[data-source-dropdown]").classList.remove("hidden"); '.$third.'.querySelector("[data-source-dropdown]").innerHTML = "<div>x</div>";');
            $this->typeIn($browser, $third.'.querySelector("[data-source-search]")', 'Z');
            $browser->pause(100);
            $this->assertTrue($this->js($browser, $third.'.querySelector("[data-source-dropdown]").classList.contains("hidden")'));
            $this->assertSame('', $this->js($browser, $third.'.querySelector("[data-source-dropdown]").innerHTML'));
            $browser->script($third.'.querySelector("[data-action=\"remove-parent-item\"]").click();');
            $browser->pause(150);

            // The suggested schedule's chip adds a row already picked, and goes.
            $chip = '[data-action="add-suggested-source"][data-subdomain="linkedvenue"]';
            $this->assertSame(1, $this->js($browser, 'document.querySelectorAll('.json_encode($chip).').length'));
            $this->click($browser, $chip);
            $this->assertSame(0, $this->js($browser, 'document.querySelectorAll('.json_encode($chip).').length'));
            $added = 'document.querySelectorAll("#source-schedule-items [data-source-row]")[2]';
            $this->assertSame('linkedvenue', $this->js($browser, $added.'.querySelector("input[name=\"source_schedules[]\"]").value'));
            $this->assertSame('Linked Venue (linkedvenue)', $this->js($browser, $added.'.querySelector("[data-source-search]").value'));
            $this->assertTrue($this->js($browser, $added.'.querySelector("[data-source-search]").readOnly'));
            $this->assertTrue($this->js($browser, $added.'.querySelector("[data-source-search]").classList.contains("bg-gray-50")'));
            $this->assertFalse($this->js($browser, 'document.activeElement === '.$added.'.querySelector("[data-source-search]")'));

            // Saved: the three sources, the second under its sub-schedule.
            $browser->script('document.querySelectorAll("#source-schedule-items [data-source-row]")[1].querySelector("select").selectedIndex = 2;');
            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitForLocation('/importcurator/schedule', 30);
        });

        $sources = $this->curator->sources()->with('sourceRole')->get();
        $this->assertEqualsCanonicalizing(['savedhall', 'otherhall', 'linkedvenue'], $sources->map(fn ($s) => $s->sourceRole->subdomain)->all());
        $this->assertNotNull($sources->first(fn ($s) => $s->sourceRole->subdomain === 'otherhall')->group_id);
    }

    public function test_an_approved_schedule_is_found_and_picked(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, 'section-engagement');
            $this->row($browser, 'button.engagement-tab[data-tab="requests"]');
            $items = '#approved-subdomains-items';

            // The saved row listens too.
            $this->typeIn($browser, 'document.querySelector("'.$items.' [data-subdomain-search]")', 'Sa');
            $browser->pause(500);
            $this->assertSame([route('role.search-subdomains').'?q=Sa&claimed=1&exclude[]=importcurator'], array_column($this->calls($browser), 'url'));
            $browser->script('window.__calls = [];');

            $this->click($browser, '[data-action="add-approved-subdomain"]');
            $row = 'document.querySelectorAll("'.$items.' > div")[1]';
            $this->assertSame('mb-2 relative', $this->js($browser, $row.'.className'));
            $this->assertSame('', $this->js($browser, $row.'.querySelector("input[name=\"approved_subdomains[]\"]").value'));
            $this->assertSame(__('messages.search_schedules_autocomplete'), $this->js($browser, $row.'.querySelector("[data-subdomain-search]").placeholder'));
            $this->assertTrue($this->js($browser, 'document.activeElement === '.$row.'.querySelector("[data-subdomain-search]")'));

            $search = $row.'.querySelector("[data-subdomain-search]")';
            $dropdown = $row.'.querySelector("[data-subdomain-dropdown]")';
            $this->typeIn($browser, $search, 'O');
            $browser->pause(450);
            $this->assertCount(0, $this->calls($browser));
            $browser->script('window.__reply = { ok: true, data: [
                { name: "Other <Hall>", subdomain: "otherhall", city: "Lyon & co" },
                { name: "", subdomain: "linkedvenue" }
            ] };');
            $this->typeIn($browser, $search, ' Ot ');
            $browser->pause(150);
            $this->typeIn($browser, $search, 'Oth');
            $browser->pause(500);
            $calls = $this->calls($browser);
            $this->assertCount(1, $calls);
            $this->assertSame(route('role.search-subdomains').'?q=Oth&claimed=1&exclude[]=importcurator&exclude[]=savedhall', $calls[0]['url']);
            $this->assertSame(['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'], $calls[0]['headers']);
            $this->assertFalse($this->js($browser, $dropdown.'.classList.contains("hidden")'));
            $this->assertSame(
                '<div class="font-medium text-sm text-gray-900 dark:text-gray-100">Other &lt;Hall&gt; <span class="text-xs text-gray-400">Lyon &amp; co</span></div><div class="text-xs text-gray-500 dark:text-gray-400">otherhall.eventschedule.com</div>',
                $this->js($browser, $dropdown.'.children[0].innerHTML')
            );
            $this->assertSame('px-3 py-2 cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-700', $this->js($browser, $dropdown.'.children[0].className'));
            $this->assertSame(
                '<div class="font-medium text-sm text-gray-900 dark:text-gray-100">linkedvenue</div><div class="text-xs text-gray-500 dark:text-gray-400">linkedvenue.eventschedule.com</div>',
                $this->js($browser, $dropdown.'.children[1].innerHTML')
            );

            // A click outside closes it; asked again and picked.
            $this->click($browser, '#approved_subdomains_section p');
            $this->assertTrue($this->js($browser, $dropdown.'.classList.contains("hidden")'));
            $this->assertSame('', $this->js($browser, $dropdown.'.innerHTML'));
            $this->typeIn($browser, $search, 'Oth');
            $browser->pause(500);
            $browser->script($dropdown.'.children[0].click();');
            $browser->pause(150);
            $this->assertSame('otherhall', $this->js($browser, $row.'.querySelector("input[name=\"approved_subdomains[]\"]").value'));
            $this->assertSame('Other <Hall> (otherhall)', $this->js($browser, $search.'.value'));
            $this->assertTrue($this->js($browser, $search.'.readOnly'));
            $this->assertTrue($this->js($browser, $search.'.classList.contains("bg-gray-50") && '.$search.'.classList.contains("dark:bg-gray-800")'));
            $this->assertTrue($this->js($browser, $dropdown.'.classList.contains("hidden")'));

            // A third row leaves out both chosen ones; nothing found keeps it closed; one letter empties it.
            $browser->script('window.__reply = { ok: true, data: [] }; window.__calls = [];');
            $this->click($browser, '[data-action="add-approved-subdomain"]');
            $third = 'document.querySelectorAll("'.$items.' > div")[2]';
            $this->typeIn($browser, $third.'.querySelector("[data-subdomain-search]")', 'Zz');
            $browser->pause(500);
            $this->assertSame(route('role.search-subdomains').'?q=Zz&claimed=1&exclude[]=importcurator&exclude[]=savedhall&exclude[]=otherhall', $this->calls($browser)[0]['url']);
            $this->assertTrue($this->js($browser, $third.'.querySelector("[data-subdomain-dropdown]").classList.contains("hidden")'));
            $browser->script($third.'.querySelector("[data-subdomain-dropdown]").classList.remove("hidden"); '.$third.'.querySelector("[data-subdomain-dropdown]").innerHTML = "<div>x</div>";');
            $this->typeIn($browser, $third.'.querySelector("[data-subdomain-search]")', 'Z');
            $browser->pause(100);
            $this->assertTrue($this->js($browser, $third.'.querySelector("[data-subdomain-dropdown]").classList.contains("hidden")'));
            $this->assertSame('', $this->js($browser, $third.'.querySelector("[data-subdomain-dropdown]").innerHTML'));
            $browser->script($third.'.querySelector("[data-action=\"remove-parent-item\"]").click();');
            $browser->pause(150);

            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitForLocation('/importcurator/schedule', 30);
        });

        $this->assertSame(['savedhall', 'otherhall'], $this->curator->fresh()->approved_subdomains);
    }

    public function test_import_addresses_and_cities_are_added_and_tested(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, 'section-integrations');
            $this->row($browser, 'button.integration-tab[data-tab="auto-import"]');

            // Nothing to test: said beside the button, once, however often it is pressed.
            $this->click($browser, '#test-import-btn');
            $this->click($browser, '#test-import-btn');
            $this->assertSame(1, $this->js($browser, 'document.querySelectorAll("#test-import-note").length'));
            $this->assertSame(__('messages.please_enter_urls_or_cities'), $this->js($browser, 'document.getElementById("test-import-note").textContent'));
            $this->assertSame('sched-inline-error', $this->js($browser, 'document.getElementById("test-import-note").className'));
            $this->assertSame('alert', $this->js($browser, 'document.getElementById("test-import-note").getAttribute("role")'));
            $this->assertSame('test-import-note', $this->js($browser, 'document.getElementById("test-import-btn").nextElementSibling.id'));
            $this->assertCount(0, $this->calls($browser));

            // An address row and a city row, each with its label, field and Remove.
            $this->click($browser, '[data-action="add-import-url"]');
            $url = 'document.querySelector("#import-url-items").lastElementChild';
            $this->assertSame('mb-4 p-4 border border-gray-200 dark:border-gray-700 rounded-lg', $this->js($browser, $url.'.className'));
            $this->assertMatchesRegularExpression('/^import_urls\[new_0_\d+\]$/', $this->js($browser, $url.'.querySelector("input").name'));
            $this->assertSame('url', $this->js($browser, $url.'.querySelector("input").type'));
            $this->assertSame($this->js($browser, $url.'.querySelector("input").id'), $this->js($browser, $url.'.querySelector("label").htmlFor'));
            $this->assertMatchesRegularExpression('/^import_url_new_0_\d+$/', $this->js($browser, $url.'.querySelector("input").id'));
            $this->assertSame(__('messages.url'), trim($this->js($browser, $url.'.querySelector("label").textContent')));
            $this->assertSame(__('messages.remove'), trim($this->js($browser, $url.'.querySelector("[data-action=\"remove-parent-item\"]").textContent')));

            $this->click($browser, '[data-action="add-import-city"]');
            $city = 'document.querySelector("#import-city-items").lastElementChild';
            $this->assertSame('mb-4 p-4 border border-gray-200 dark:border-gray-700 rounded-lg', $this->js($browser, $city.'.className'));
            $this->assertMatchesRegularExpression('/^import_cities\[new_0_\d+\]$/', $this->js($browser, $city.'.querySelector("input").name'));
            $this->assertMatchesRegularExpression('/^import_city_new_0_\d+$/', $this->js($browser, $city.'.querySelector("input").id'));
            $this->assertSame('text', $this->js($browser, $city.'.querySelector("input").type'));
            $this->assertSame(__('messages.placeholder_city'), $this->js($browser, $city.'.querySelector("input").placeholder'));
            $this->assertSame(__('messages.city'), trim($this->js($browser, $city.'.querySelector("label").textContent')));
            $this->assertSame(__('messages.remove'), trim($this->js($browser, $city.'.querySelector("[data-action=\"remove-parent-item\"]").textContent')));

            // A second row of each counts on, and Remove takes one away.
            $this->click($browser, '[data-action="add-import-url"]');
            $this->assertMatchesRegularExpression('/^import_urls\[new_1_\d+\]$/', $this->js($browser, $url.'.querySelector("input").name'));
            $browser->script($url.'.querySelector("[data-action=\"remove-parent-item\"]").click();');
            $browser->pause(150);
            $this->assertSame(1, $this->js($browser, 'document.querySelectorAll("#import-url-items > div").length'));

            // Only a city, padded: tested with the city alone; the button waits, then the dialog says it.
            $browser->script('var c = document.querySelector("#import-city-items input"); c.value = "  Berlin  ";');
            $browser->script('window.__mode = "hold";');
            $button = 'document.getElementById("test-import-btn")';
            $label = $this->js($browser, $button.'.textContent');
            $this->click($browser, '#test-import-btn');
            $this->assertSame('', $this->js($browser, 'document.getElementById("test-import-note").textContent'));
            $this->assertSame(__('messages.testing').'...', $this->js($browser, $button.'.textContent'));
            $this->assertTrue($this->js($browser, $button.'.disabled'));
            $calls = $this->calls($browser);
            $this->assertCount(1, $calls);
            $this->assertSame(route('role.test_import', ['subdomain' => 'importcurator']), $calls[0]['url']);
            $this->assertSame('POST', $calls[0]['method']);
            $this->assertSame('application/json', $calls[0]['headers']['Content-Type']);
            $this->assertSame($this->js($browser, 'document.querySelector("meta[name=\"csrf-token\"]").getAttribute("content")'), $calls[0]['headers']['X-CSRF-TOKEN']);
            $this->assertSame(['urls' => [], 'cities' => ['Berlin']], json_decode($calls[0]['body'], true));
            $this->assertSame('{"urls":[],"cities":["Berlin"]}', $calls[0]['body']);

            $browser->script('window.__settle({ ok: true, data: { success: true, message: "Imported <b>2</b>", output: "line <one>\nline & two" } });');
            $browser->pause(200);
            $this->assertSame($label, $this->js($browser, $button.'.textContent'));
            $this->assertFalse($this->js($browser, $button.'.disabled'));
            $modal = 'document.getElementById("import-output-modal")';
            $this->assertSame('fixed inset-0 bg-gray-600/50 overflow-y-auto h-full w-full z-50', $this->js($browser, $modal.'.className'));
            $this->assertTrue($this->js($browser, $modal.'.parentElement === document.body'));
            $this->assertSame(__('messages.import_test_results'), trim($this->js($browser, $modal.'.querySelector("h3").textContent')));
            $this->assertSame('Imported <b>2</b>', $this->js($browser, $modal.'.querySelector("span.font-medium").innerHTML.trim()'));
            $this->assertSame('font-medium text-green-700 dark:text-green-400', trim(preg_replace('/\s+/', ' ', $this->js($browser, $modal.'.querySelector("span.font-medium").className'))));
            $this->assertTrue($this->js($browser, $modal.'.querySelector(".w-3.h-3").classList.contains("bg-green-500")'));
            $this->assertSame(__('messages.console_output').':', $this->js($browser, $modal.'.querySelector("h4").textContent'));
            $this->assertSame("line <one>\nline & two", $this->js($browser, $modal.'.querySelector("pre").textContent'));
            $this->assertSame(__('messages.close'), trim($this->js($browser, $modal.'.querySelector("[data-action=\"close-import-output\"]").textContent')));
            $this->click($browser, '#import-output-modal [data-action="close-import-output"]');
            $this->assertSame(0, $this->js($browser, 'document.querySelectorAll("#import-output-modal").length'));

            // An address too: both sent, each trimmed, empty ones left out. A refusal is red, with no output.
            $browser->script('document.querySelector("#import-url-items input").value = " https://example.org/events ";');
            $this->click($browser, '[data-action="add-import-url"]');
            $this->click($browser, '[data-action="add-import-city"]');
            $browser->script('window.__mode = "answer"; window.__reply = { ok: true, data: { success: false, message: "Nothing found" } }; window.__calls = [];');
            $this->click($browser, '#test-import-btn');
            $this->assertSame(['urls' => ['https://example.org/events'], 'cities' => ['Berlin']], json_decode($this->calls($browser)[0]['body'], true));
            $this->assertSame('Nothing found', trim($this->js($browser, $modal.'.querySelector("span.font-medium").textContent')));
            $this->assertTrue($this->js($browser, $modal.'.querySelector(".w-3.h-3").classList.contains("bg-red-500")'));
            $this->assertStringContainsString('text-red-700', $this->js($browser, $modal.'.querySelector("span.font-medium").className'));
            $this->assertSame(0, $this->js($browser, $modal.'.querySelectorAll("pre").length'));
            $this->click($browser, '#import-output-modal [data-action="close-import-output"]');

            // A refusal with output shows it.
            $browser->script('window.__reply = { ok: true, data: { success: false, message: "Failed", output: "trace" } };');
            $this->click($browser, '#test-import-btn');
            $this->assertSame('trace', $this->js($browser, $modal.'.querySelector("pre").textContent'));
            $this->click($browser, '#import-output-modal [data-action="close-import-output"]');

            // A failed request and no answer at all: the error, red, and the button back.
            $browser->script('window.__reply = { ok: false, data: {} };');
            $this->click($browser, '#test-import-btn');
            $this->assertSame(__('messages.import_test_error').': Request failed', trim($this->js($browser, $modal.'.querySelector("span.font-medium").textContent')));
            $this->assertTrue($this->js($browser, $modal.'.querySelector(".w-3.h-3").classList.contains("bg-red-500")'));
            $this->click($browser, '#import-output-modal [data-action="close-import-output"]');
            $browser->script('window.__mode = "throw";');
            $this->click($browser, '#test-import-btn');
            $this->assertSame(__('messages.import_test_error').': offline', trim($this->js($browser, $modal.'.querySelector("span.font-medium").textContent')));
            $this->assertSame($label, $this->js($browser, $button.'.textContent'));
            $this->assertFalse($this->js($browser, $button.'.disabled'));
            $this->click($browser, '#import-output-modal [data-action="close-import-output"]');
            $this->assertSame(0, $this->js($browser, 'document.querySelectorAll("#import-output-modal").length'));

            // Saved: the address and the city.
            $browser->script('document.querySelector("#import-url-items").lastElementChild.querySelector("[data-action=\"remove-parent-item\"]").click();');
            $browser->script('document.querySelector("#import-city-items").lastElementChild.querySelector("[data-action=\"remove-parent-item\"]").click();');
            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitForLocation('/importcurator/schedule', 30);
        });

        $config = $this->curator->fresh()->import_config;
        $this->assertSame(['https://example.org/events'], array_values($config['urls'] ?? []));
        // The server keeps a city in lower case.
        $this->assertSame(['berlin'], array_values($config['cities'] ?? []));
    }

    public function test_an_import_field_shows_required_only_while_it_is_on(): void
    {
        $this->curator->forceFill(['import_config' => ['fields' => ['description' => true], 'required_fields' => ['description' => true]]])->save();

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'section-settings');
            $this->row($browser, 'button.settings-tab[data-tab="events"]');

            $shown = fn (string $field) => $this->js($browser, 'document.getElementById("required_label_'.$field.'").style.display');
            $required = fn (string $field) => $this->js($browser, 'document.querySelector("#required_label_'.$field.' input[type=checkbox]").checked');
            $this->assertSame('', $shown('description'));
            $this->assertTrue($required('description'));
            $this->assertSame('none', $shown('ticket_price'));

            // Off: the "Required" goes, and is unticked.
            $browser->script('document.getElementById("import_field_description").click();');
            $browser->pause(150);
            $this->assertSame('none', $shown('description'));
            $this->assertFalse($required('description'));

            // On: it is back, unticked.
            $browser->script('document.getElementById("import_field_description").click(); document.getElementById("import_field_ticket_price").click();');
            $browser->pause(150);
            $this->assertSame('', $shown('description'));
            $this->assertFalse($required('description'));
            $this->assertSame('', $shown('ticket_price'));

            $browser->script('document.querySelector("#required_label_ticket_price input[type=checkbox]").click();');
            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitForLocation('/importcurator/schedule', 30);
        });

        $config = $this->curator->fresh()->import_config;
        $this->assertFalse((bool) ($config['required_fields']['description'] ?? false));
        $this->assertTrue((bool) ($config['required_fields']['ticket_price'] ?? false));
        $this->assertTrue((bool) ($config['fields']['ticket_price'] ?? false));
    }
}
