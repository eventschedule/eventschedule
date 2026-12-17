<?php

namespace Tests\Browser;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The schedule form's address (Settings) and its copy buttons as someone uses them: the schedule's
 * address copied, with a tick for two seconds; Edit opening the address editor with the focus in the
 * subdomain field, and Cancel folding it again; the editor showing the parts for the domain mode and
 * the domain typed, and asking for the subdomain only where it is used; and the calendar feed
 * addresses copied (Integrations). The clipboard is stubbed in the page.
 *
 * The mode buttons and the hostname's copy button are drawn on hosted only (the hostname only with a
 * DigitalOcean app): tests/Feature/ScheduleAddressEditorTest.php pins what their script reads.
 */
class ScheduleAddressJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $this->role('addressquartet');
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

    private function open(Browser $browser, string $sub, string $section = 'section-settings'): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/'.$sub.'/edit?visit='.uniqid().'#'.$section)
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->pause(100);
        $browser->script('window.__copied = []; window.__refuse = false; navigator.clipboard.writeText = function (t) { window.__copied.push(t); return window.__refuse ? Promise.reject(new Error("denied")) : Promise.resolve(); };');
    }

    private function click(Browser $browser, string $selector): void
    {
        $browser->script('document.querySelector('.json_encode($selector).').click();');
        $browser->pause(200);
    }

    private function html(Browser $browser, string $selector): string
    {
        return $browser->script('return document.querySelector('.json_encode($selector).').innerHTML;')[0];
    }

    public function test_the_address_is_copied_and_edited_in_place(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, 'addressquartet');
            $button = '[data-action="copy-role-url"]';
            $before = $this->html($browser, $button);

            // Copied, with a tick for two seconds, then the button as it was.
            $this->click($browser, $button);
            $this->assertSame([url('/addressquartet')], $browser->script('return window.__copied;')[0]);
            $tick = $this->html($browser, $button);
            $this->assertStringContainsString('M4.5 12.75l6 6 9-13.5', $tick);
            $this->assertStringContainsString('class="w-5 h-5"', $tick);
            $this->assertStringNotContainsString('text-green-500', $tick);
            $browser->pause(1000);
            $this->assertSame($tick, $this->html($browser, $button), 'still the tick after a second');
            $browser->pause(1300);
            $this->assertSame($before, $this->html($browser, $button), 'and the button back after two');

            // A clipboard that refuses changes nothing.
            $browser->script('window.__refuse = true;');
            $this->click($browser, $button);
            $this->assertSame($before, $this->html($browser, $button));
            $browser->script('window.__refuse = false;');

            // Edit: the address folds away, the editor opens, the focus in the subdomain.
            $state = 'return { display: document.getElementById("url-display").classList.contains("hidden"), edit: document.getElementById("subdomain-edit").classList.contains("hidden"), focus: document.activeElement ? document.activeElement.id : null, required: document.getElementById("new_subdomain").required, mode: document.getElementById("custom_domain_mode").value };';
            $this->assertSame(['display' => false, 'edit' => true], array_intersect_key($browser->script($state)[0], ['display' => 1, 'edit' => 1]));
            $this->click($browser, '#url-display [data-action="toggle-subdomain-edit"]');
            $s = $browser->script($state)[0];
            $this->assertTrue($s['display']);
            $this->assertFalse($s['edit']);
            $this->assertSame('new_subdomain', $s['focus']);
            $this->assertTrue($s['required'], 'a schedule served on its subdomain needs one');
            $this->assertSame('', $s['mode'], 'the subdomain mode is posted as nothing');

            // Cancel folds it again; window.toggleSubdomainEdit does the same.
            $this->click($browser, '#subdomain-edit [data-action="toggle-subdomain-edit"]');
            $s = $browser->script($state)[0];
            $this->assertFalse($s['display']);
            $this->assertTrue($s['edit']);
            $browser->script('window.toggleSubdomainEdit();');
            $this->assertFalse($browser->script($state)[0]['edit']);
        });
    }

    public function test_the_editor_shows_the_parts_for_the_domain_mode_and_what_is_typed(): void
    {
        $this->role('redirectquartet', ['custom_domain' => 'https://events.example.org/', 'custom_domain_mode' => 'redirect']);
        $this->role('directquartet', ['custom_domain' => 'https://shows.example.net', 'custom_domain_mode' => 'direct', 'custom_domain_status' => 'active']);

        $parts = 'var shown = function (name) { return Array.prototype.map.call(document.querySelectorAll("#subdomain-edit [data-domain-part=\"" + name + "\"]"), function (p) { return ! p.hidden; }); };
            var typed = document.querySelector("#subdomain-edit [data-domain-typed]");
            return { custom: shown("custom"), typed: shown("typed"), direct: shown("direct"), field: shown("subdomain-field"), required: document.getElementById("new_subdomain").required, mode: document.getElementById("custom_domain_mode").value, said: typed ? typed.textContent : null };';
        $type = function (Browser $browser, string $value) {
            $browser->script('var d = document.getElementById("custom_domain"); d.value = '.json_encode($value).'; d.dispatchEvent(new Event("input", { bubbles: true }));');
            $browser->pause(150);
        };

        $this->browse(function (Browser $browser) use ($parts, $type) {
            // Redirect: the domain's parts, the subdomain still asked for, nothing of direct.
            $this->open($browser, 'redirectquartet');
            $this->click($browser, '#url-display [data-action="toggle-subdomain-edit"]');
            $s = $browser->script($parts)[0];
            $this->assertSame([true, true], $s['custom']);
            $this->assertSame([true], $s['typed']);
            $this->assertSame([false], $s['direct']);
            $this->assertSame([true], $s['field']);
            $this->assertTrue($s['required']);
            $this->assertSame('redirect', $s['mode']);
            $this->assertSame('events.example.org', $s['said'], 'the domain as typed, without its scheme or last slash');

            // Emptied: what depends on a domain folds away; typed again, it is said as typed.
            $type($browser, '');
            $s = $browser->script($parts)[0];
            $this->assertSame([false], $s['typed']);
            $this->assertSame('', $s['said']);
            $type($browser, 'http://www.new.example.com/');
            $s = $browser->script($parts)[0];
            $this->assertSame([true], $s['typed']);
            $this->assertSame('www.new.example.com', $s['said']);
            $this->assertSame('redirect', $s['mode']);

            // Spaces are not a domain, and do not ride along with one.
            $type($browser, '   ');
            $this->assertSame([false], $browser->script($parts)[0]['typed']);
            $type($browser, '  https://pad.example.com/  ');
            $s = $browser->script($parts)[0];
            $this->assertSame([true], $s['typed']);
            $this->assertSame('pad.example.com', $s['said']);

            // Direct, the domain the main address: no subdomain field, and none asked for.
            $this->open($browser, 'directquartet');
            $this->click($browser, '#url-display [data-action="toggle-subdomain-edit"]');
            $s = $browser->script($parts)[0];
            $this->assertSame([true, true], $s['custom']);
            $this->assertSame([true], $s['direct']);
            $this->assertSame([false], $s['field']);
            $this->assertFalse($s['required']);
            $this->assertSame('direct', $s['mode']);
            $this->assertSame('shows.example.net', $s['said']);

            // The subdomain made the main address: its field is back, and asked for.
            $browser->script('var r = document.querySelector("[data-main-address][value=\"subdomain\"]"); r.checked = true; r.dispatchEvent(new Event("change", { bubbles: true }));');
            $browser->pause(150);
            $s = $browser->script($parts)[0];
            $this->assertSame([true], $s['field']);
            $this->assertTrue($s['required']);
            $browser->script('var r = document.querySelector("[data-main-address][value=\"custom\"]"); r.checked = true; r.dispatchEvent(new Event("change", { bubbles: true }));');
            $browser->pause(150);
            $this->assertSame([false], $browser->script($parts)[0]['field']);
        });
    }

    public function test_the_calendar_feed_addresses_are_copied(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, 'addressquartet', 'section-integrations');
            foreach (['ical_feed_url', 'rss_feed_url'] as $feed) {
                $button = '.js-copy-feed-url[data-feed="'.$feed.'"]';
                $value = $browser->script('return document.getElementById("'.$feed.'").value;')[0];
                $this->assertStringContainsString('addressquartet', $value);
                $before = $this->html($browser, $button);
                $browser->script('window.__copied = [];');
                $this->click($browser, $button);
                $this->assertSame([$value], $browser->script('return window.__copied;')[0], $feed.' copied as its box holds it');
                $tick = $this->html($browser, $button);
                $this->assertStringContainsString('M4.5 12.75l6 6 9-13.5', $tick);
                $this->assertStringContainsString('class="w-4 h-4 text-green-500"', $tick);
                $browser->pause(2300);
                $this->assertSame($before, $this->html($browser, $button));
            }

            // A click on the icon inside the button is the button's.
            $browser->script('window.__copied = []; document.querySelector(".js-copy-feed-url[data-feed=\"rss_feed_url\"] svg").dispatchEvent(new MouseEvent("click", { bubbles: true }));');
            $browser->pause(200);
            $this->assertCount(1, $browser->script('return window.__copied;')[0]);
        });
    }
}
