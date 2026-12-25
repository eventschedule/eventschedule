<?php

namespace Tests\Browser;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Blade;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The schedule form's address check, as a venue's owner uses it (Address): View map opens a map search for what is
 * typed, or says beside the button that there is nothing to look up; Validate asks the server about the address
 * and says its answer; Accept takes that answer into the fields. And "Update all events" beside the event URL
 * pattern (Settings > New events), which gives the pattern to every event there is.
 *
 * The server draws Validate and Accept only where a Google key is set, and no test may hold one: the page would
 * ask Google. So the two buttons are put on the page here, as the server draws them (ScheduleAddressCheckFormTest holds
 * that it does), before any of its scripts run, and what the page asks /validate_address is answered here too.
 */
class ScheduleAddressCheckJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private const FIELDS = ['address1', 'city', 'state', 'postal_code', 'country_code'];

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now()]);
    }

    private function role(string $sub, array $attrs = []): Role
    {
        $role = new Role;
        $role->forceFill(array_merge([
            'subdomain' => $sub, 'user_id' => $this->owner->id, 'type' => 'venue', 'name' => ucfirst($sub),
            'email' => $sub.'@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'),
            'address1' => '1 Main Street', 'city' => 'Springfield', 'country_code' => 'us',
        ], $attrs))->save();
        $role->users()->attach($this->owner->id, ['level' => 'owner']);

        return $role->fresh();
    }

    /**
     * Opens the form with the two buttons a Google key brings (unless told otherwise), every POST to
     * /validate_address or update-all-slugs held in window.__calls until window.__answer(status, body) or
     * window.__fail(), window.open recorded, and every error the page throws from its first line on.
     */
    private function open(Browser $browser, string $sub, string $hash, bool $buttons = true): void
    {
        $markup = $buttons ? Blade::render('<x-secondary-button id="validate_button">{{ __("messages.validate_address") }}</x-secondary-button><x-secondary-button id="accept_button" class="hidden">{{ __("messages.accept") }}</x-secondary-button>') : '';
        $this->cdp($browser, 'Page.addScriptToEvaluateOnNewDocument', ['source' => '(function () { var markup = '.json_encode($markup).';'.<<<'JS'
            window.__calls = [];
            window.__opened = [];
            window.__errors = [];
            window.addEventListener('error', function (e) { window.__errors.push(String(e.message)); });
            window.addEventListener('unhandledrejection', function (e) { window.__errors.push(String(e.reason)); });
            window.open = function (url, target) { window.__opened.push([url, target]); return null; };
            var real = window.fetch;
            window.__hold = true;
            window.fetch = function (url, options) {
                if (! window.__hold || ! /\/(validate_address|update-all-slugs)$/.test(String(url))) { return real.apply(this, arguments); }
                window.__calls.push({ url: String(url), method: options.method, headers: options.headers, body: options.body });
                return new Promise(function (resolve, reject) {
                    window.__answer = function (status, body) {
                        resolve(new Response(status === 204 ? null : JSON.stringify(body), { status: status, headers: { 'Content-Type': 'application/json' } }));
                    };
                    window.__fail = function () { reject(new Error('The line is down')); };
                });
            };
            document.addEventListener('DOMContentLoaded', function () {
                var map = document.getElementById('view_map_button');
                if (map && markup && ! document.getElementById('validate_button')) { map.insertAdjacentHTML('afterend', markup); }
            });
        })();
        JS]);
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/'.$sub.'/edit?visit='.uniqid().'#'.$hash)
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->pause(150);
    }

    private array $scripts = [];

    private function cdp(Browser $browser, string $command, array $params): void
    {
        $send = fn (string $cmd, array $with) => $browser->driver->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', ['cmd' => $cmd, 'params' => $with]);
        foreach ($this->scripts as $id) {
            $send('Page.removeScriptToEvaluateOnNewDocument', ['identifier' => $id]);
        }
        $this->scripts = [$send($command, $params)['identifier']];
    }

    protected function tearDown(): void
    {
        // The browser is the next test's too: it must not find this one's network.
        if ($this->scripts) {
            $this->browse(function (Browser $browser) {
                foreach ($this->scripts as $id) {
                    $browser->driver->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', ['cmd' => 'Page.removeScriptToEvaluateOnNewDocument', 'params' => ['identifier' => $id]]);
                }
            });
        }

        parent::tearDown();
    }

    private function js(Browser $browser, string $expression)
    {
        return $browser->script('return '.$expression.';')[0];
    }

    private function press(Browser $browser, string $id): void
    {
        $browser->script('document.getElementById('.json_encode($id).').click();');
    }

    private function answer(Browser $browser, int $status, array $body = []): void
    {
        $browser->script('window.__answer('.$status.', '.json_encode($body).');');
        $browser->pause(100);
    }

    private function type(Browser $browser, array $values): void
    {
        foreach ($values as $id => $value) {
            $browser->script('var f = document.getElementById("'.$id.'"); f.value = '.json_encode($value).'; f.dispatchEvent(new Event("input", { bubbles: true }));');
        }
    }

    /** What the address fields hold, in the form's order. */
    private function fields(Browser $browser): array
    {
        return $this->js($browser, json_encode(self::FIELDS).'.map(function (id) { return document.getElementById(id).value; })');
    }

    /** The answer line and Accept: what the line says, and whether each is on screen. */
    private function check(Browser $browser): array
    {
        return $this->js($browser, '(function () {
            var line = document.getElementById("address_response"), accept = document.getElementById("accept_button");
            return [line.textContent, line.offsetParent !== null, accept.offsetParent !== null];
        })()');
    }

    public function test_view_map_opens_what_is_typed_and_says_when_there_is_nothing_to_look_up(): void
    {
        $this->role('mapvenue', ['state' => 'IL', 'postal_code' => '62701', 'country_code' => 'de']);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'mapvenue', 'section-address');
            $this->press($browser, 'view_map_button');
            $address = '1 Main Street, Springfield, IL, 62701, '.$this->js($browser, 'window.getCountryInput("country_code").getSelectedCountryData().name');
            $this->assertStringContainsString('Germany', $address);
            $this->assertSame([['https://www.google.com/maps/search/?api=1&query='.rawurlencode($address), '_blank']], $this->js($browser, 'window.__opened'));

            // A part left empty leaves no gap.
            $this->type($browser, ['city' => '', 'state' => '', 'postal_code' => '']);
            $this->press($browser, 'view_map_button');
            $this->assertStringStartsWith('https://www.google.com/maps/search/?api=1&query=1%20Main%20Street%2C%20Germany', $this->js($browser, 'window.__opened[1][0]'));

            // Nothing at all, the country picker's list not there either: said under the buttons, the street in focus.
            $this->type($browser, ['address1' => '']);
            $browser->script('window.__picker = window.getCountryInput; window.getCountryInput = function () { return null; }; document.activeElement.blur();');
            $this->press($browser, 'view_map_button');
            $this->assertCount(2, $this->js($browser, 'window.__opened'));
            $this->assertSame(__('messages.please_enter_address'), $this->js($browser, 'document.getElementById("address_note").textContent'));
            $this->assertTrue($this->js($browser, 'document.getElementById("address_note").offsetParent !== null'));
            $this->assertSame('address1', $this->js($browser, 'document.activeElement.id'));

            // The next press of a button beside it takes the sentence away.
            $browser->script('window.getCountryInput = window.__picker;');
            $this->press($browser, 'view_map_button');
            $this->assertSame('', $this->js($browser, 'document.getElementById("address_note").textContent'));
            $this->assertCount(3, $this->js($browser, 'window.__opened'));
            $this->assertSame([], $this->js($browser, 'window.__errors'));
        });
    }

    public function test_validate_asks_about_what_is_typed_and_says_each_answer(): void
    {
        $this->role('checkvenue', ['state' => 'IL', 'postal_code' => '62701', 'country_code' => 'de']);
        $found = ['success' => true, 'data' => ['address1' => '1 Main St', 'city' => 'Springfield', 'state' => 'Illinois', 'postal_code' => '62704', 'formatted_address' => '1 Main St Springfield Illinois <b>62704</b>']];

        $this->browse(function (Browser $browser) use ($found) {
            $this->open($browser, 'checkvenue', 'section-address');
            $searching = __('messages.searching').'...';
            $error = __('messages.an_error_occurred');
            $this->assertSame(['', false, false], $this->check($browser));

            // Accept with nothing found yet takes nothing.
            $before = $this->fields($browser);
            $this->press($browser, 'accept_button');
            $this->assertSame($before, $this->fields($browser));

            $this->type($browser, ['address1' => '1 main & co']);
            $this->press($browser, 'validate_button');
            $this->assertSame([$searching, true, false], $this->check($browser));
            $call = $this->js($browser, 'window.__calls[0]');
            $this->assertSame(route('validate_address', [], false), parse_url($call['url'], PHP_URL_PATH));
            $this->assertSame('POST', $call['method']);
            parse_str($call['body'], $sent);
            $this->assertSame([
                '_token' => $this->js($browser, 'document.querySelector("meta[name=\"csrf-token\"]").content'),
                'address1' => '1 main & co', 'city' => 'Springfield', 'state' => 'IL', 'postal_code' => '62701', 'country_code' => 'de',
            ], $sent);

            $this->answer($browser, 200, $found);
            $this->assertSame(['1 Main St Springfield Illinois <b>62704</b>', true, true], $this->check($browser));

            // Asked again: Accept goes while the page waits, and a refusal does not bring it back.
            $this->press($browser, 'validate_button');
            $this->assertSame([$searching, true, false], $this->check($browser));
            $this->answer($browser, 500, ['error' => 'Failed to validate address']);
            $this->assertSame([$error, true, false], $this->check($browser), 'not the address\'s fault');

            $this->press($browser, 'validate_button');
            $browser->script('window.__fail();');
            $browser->pause(100);
            $this->assertSame([$error, true, false], $this->check($browser), 'no answer at all');

            $this->press($browser, 'validate_button');
            $this->answer($browser, 204);
            $this->assertSame([__('messages.address_not_found'), true, false], $this->check($browser), 'an answer with nothing in it');

            // The country is the picker's own, and none when there is no picker.
            $browser->script('window.getCountryInput("country_code").setCountry("gb");');
            $this->press($browser, 'validate_button');
            $browser->script('window.getCountryInput = function () { return null; };');
            $this->press($browser, 'validate_button');
            $this->assertSame(['country_code=gb', 'country_code='], array_map(fn ($body) => substr($body, strrpos($body, '&') + 1), $this->js($browser, 'window.__calls.slice(-2).map(function (c) { return c.body; })')));

            // A find with no sentence of its own can still be taken.
            $this->answer($browser, 200, ['data' => ['address1' => '2 Side St', 'city' => 'Leeds', 'state' => '', 'postal_code' => 'LS1']]);
            $this->assertSame([$searching, true, true], $this->check($browser));
            $this->assertSame([], $this->js($browser, 'window.__errors'));
        });
    }

    public function test_accept_takes_the_address_that_was_found_and_save_keeps_it(): void
    {
        $venue = $this->role('takevenue', ['state' => 'IL', 'postal_code' => '62701', 'country_code' => 'us']);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'takevenue', 'section-address');
            $this->type($browser, ['address1' => '131 west third', 'city' => 'nyc']);
            $this->press($browser, 'validate_button');
            $this->answer($browser, 200, ['success' => true, 'data' => ['address1' => '131 West 3rd Street', 'city' => 'New York', 'state' => 'New York', 'postal_code' => '10012', 'country' => 'US', 'formatted_address' => '131 West 3rd Street New York New York 10012']]);
            $this->assertSame(['131 west third', 'nyc', 'IL', '62701', 'us'], $this->fields($browser), 'offered, not taken');

            // The press is the button's alone.
            $this->assertTrue($this->js($browser, '! document.getElementById("accept_button").dispatchEvent(new MouseEvent("click", { bubbles: true, cancelable: true }))'));
            $this->assertSame(['131 West 3rd Street', 'New York', 'New York', '10012', 'us'], $this->fields($browser));
            $this->assertSame(['131 West 3rd Street New York New York 10012', false, false], $this->check($browser), 'both put away');

            // And back for the next question.
            $this->press($browser, 'validate_button');
            $this->assertSame([__('messages.searching').'...', true, false], $this->check($browser));
            $this->assertSame([], $this->js($browser, 'window.__errors'));

            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitForLocation('/takevenue/schedule', 30);
        });

        $venue->refresh();
        $this->assertSame(['131 West 3rd Street', 'New York', 'New York', '10012', 'us'], array_map(fn ($field) => $venue->$field, self::FIELDS));
    }

    /** The server answers both with a 400 (ValidateAddressCharacterizationTest); every other refusal is not about what was typed. */
    public function test_an_address_nobody_knows_is_said_to_be_that(): void
    {
        $this->role('nowherevenue');

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'nowherevenue', 'section-address');
            $this->press($browser, 'validate_button');
            $this->answer($browser, 400, ['error' => 'Address validation failed']);
            $this->assertSame([__('messages.address_not_found'), true, false], $this->check($browser));

            // Nothing typed but the country, which is always there: nothing was looked for.
            $this->type($browser, ['address1' => '', 'city' => '']);
            $this->press($browser, 'validate_button');
            $this->answer($browser, 400, ['error' => 'No address provided']);
            $this->assertSame([__('messages.please_enter_address'), true, false], $this->check($browser));

            // View map has the country to open, so it never has nothing to say an older answer would stand above.
            $this->press($browser, 'view_map_button');
            $this->assertStringEndsWith('query=United%20States', $this->js($browser, 'window.__opened[0][0]'));
            $this->assertSame('', $this->js($browser, 'document.getElementById("address_note").textContent'));

            // Any one part is an address to look for.
            foreach (['address1', 'city', 'state', 'postal_code'] as $part) {
                $this->type($browser, ['address1' => '', 'city' => '', 'state' => '', 'postal_code' => '', $part => 'Nowhere']);
                $this->press($browser, 'validate_button');
                $this->answer($browser, 400, ['error' => 'Address validation failed']);
                $this->assertSame(__('messages.address_not_found'), $this->check($browser)[0], $part);
            }
            foreach ([419, 429, 500] as $status) {
                $this->press($browser, 'validate_button');
                $this->answer($browser, $status, ['message' => 'x']);
                $this->assertSame(__('messages.an_error_occurred'), $this->check($browser)[0], $status);
            }
            $this->assertSame([], $this->js($browser, 'window.__errors'));
        });
    }

    /** The country is a part of the address that was found: a street in London was kept in the United States. */
    public function test_accept_takes_the_country_too(): void
    {
        $venue = $this->role('abroadvenue');

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'abroadvenue', 'section-address');
            $found = ['address1' => '10 Downing Street', 'city' => 'London', 'state' => 'England', 'postal_code' => 'SW1A 2AA'];
            $shown = 'window.getCountryInput("country_code").getSelectedCountryData().iso2';

            // An answer that names none, or one the picker does not know, leaves the one chosen.
            foreach (['', 'ZZ'] as $country) {
                $this->press($browser, 'validate_button');
                $this->answer($browser, 200, ['data' => $found + ['country' => $country, 'formatted_address' => 'London']]);
                $this->press($browser, 'accept_button');
                $this->assertSame(['10 Downing Street', 'us', 'us'], [$this->fields($browser)[0], $this->fields($browser)[4], $this->js($browser, $shown)], $country);
            }

            $this->press($browser, 'validate_button');
            $this->answer($browser, 200, ['data' => $found + ['country' => 'GB', 'formatted_address' => 'London']]);
            $this->press($browser, 'accept_button');
            $this->assertSame([...array_values($found), 'gb'], $this->fields($browser));
            $this->assertSame('gb', $this->js($browser, $shown), 'the picker shows it');
            $this->assertSame([], $this->js($browser, 'window.__errors'));

            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitForLocation('/abroadvenue/schedule', 30);
        });

        $this->assertSame('gb', $venue->fresh()->country_code);
    }

    public function test_the_buttons_stand_apart_in_every_direction(): void
    {
        $this->role('rowvenue');

        $this->browse(function (Browser $browser) {
            foreach (['en' => 'ltr', 'he' => 'rtl'] as $language => $direction) {
                $this->owner->forceFill(['language_code' => $language])->save();
                $this->open($browser, 'rowvenue', 'section-address');
                $this->press($browser, 'validate_button');
                $this->answer($browser, 200, ['data' => ['formatted_address' => 'Somewhere']]);
                $gaps = $this->js($browser, '(function () {
                    var at = ["view_map_button", "validate_button", "accept_button"].map(function (id) { return document.getElementById(id).getBoundingClientRect(); }).sort(function (a, b) { return a.left - b.left; });
                    return [getComputedStyle(document.getElementById("view_map_button")).direction, Math.round(at[1].left - at[0].right), Math.round(at[2].left - at[1].right)];
                })()');
                $this->assertSame([$direction, 16, 16], $gaps);
            }
        });
    }

    /** An answer taken by a press is a change like one typed: the tab is marked, the save bar and the tab's line follow. */
    public function test_an_address_taken_by_accept_is_a_change_the_form_knows_about(): void
    {
        $this->role('barvenue', ['state' => 'IL', 'postal_code' => '62701']);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'barvenue', 'section-address');
            $dot = '! document.querySelector(\'.section-nav-link [data-dirty-dot="section-address"]\').hidden';
            $line = 'document.querySelector(\'.section-nav-link [data-summary="section-address"]\').textContent.trim()';
            $bar = 'document.querySelector("#form-save-bar .event-save-status").innerText.trim()';
            $this->press($browser, 'validate_button');
            $this->answer($browser, 200, ['data' => ['address1' => '1 Main St', 'city' => 'West Springfield', 'state' => 'IL', 'postal_code' => '62704', 'formatted_address' => '1 Main St West Springfield IL 62704']]);
            $saved = $this->js($browser, $bar);
            $this->assertSame([[], false, '1 Main Street, Springfield'], [$this->js($browser, 'window.FormKit.dirtySections()'), $this->js($browser, $dot), $this->js($browser, $line)], 'asking changes nothing');

            $this->press($browser, 'accept_button');
            $browser->pause(100);
            $this->assertSame([['section-address'], true, '1 Main St, West Springfield'], [$this->js($browser, 'window.FormKit.dirtySections()'), $this->js($browser, $dot), $this->js($browser, $line)]);
            $this->assertNotSame($saved, $this->js($browser, $bar), 'the bar says there is something to save');
            $this->assertSame([], $this->js($browser, 'window.__errors'));
        });
    }

    public function test_the_country_the_picker_shows_is_the_one_posted_and_a_page_without_the_buttons_opens_clean(): void
    {
        $this->role('nocountry', ['country_code' => null]);
        // Past the model, which keeps codes it knows: an old row may hold anything.
        Role::whereKey($this->role('oddcountry', ['type' => 'curator'])->id)->toBase()->update(['country_code' => 'zz']);
        $this->role('addresstalent', ['type' => 'talent', 'country_code' => 'de']);
        $country = fn (Browser $browser) => $this->js($browser, 'document.getElementById("country_code").value');

        $this->browse(function (Browser $browser) use ($country) {
            $this->open($browser, 'nocountry', 'section-address', false);
            $this->assertSame('us', $country($browser), 'none stored: the picker opens on one, and that one is posted');
            $this->assertNull($this->js($browser, 'document.getElementById("validate_button")'));
            $this->assertSame([], $this->js($browser, 'window.__errors'));

            $this->open($browser, 'oddcountry', 'section-details');
            $this->assertSame('us', $country($browser), 'a code the picker does not know');

            // An event schedule has a country and no address. The two names the page keeps on window answer there too.
            $this->open($browser, 'addresstalent', 'section-details');
            $this->assertSame('de', $country($browser));
            $this->assertNull($this->js($browser, 'document.getElementById("view_map_button")'));
            $browser->script('window.viewMap(); window.onValidateClick();');
            $this->assertStringContainsString('query=Germany', $this->js($browser, 'window.__opened[0][0]'));
            foreach ([[200, ['data' => ['formatted_address' => 'Somewhere']]], [204, []], [500, []]] as [$status, $body]) {
                $this->answer($browser, $status, $body);
                $browser->script('window.onValidateClick();');
            }
            $browser->script('window.getCountryInput = function () { return null; }; window.viewMap();');
            $this->assertCount(4, $this->js($browser, 'window.__calls'));
            $this->assertSame([], $this->js($browser, 'window.__errors'));
        });
    }

    /** The pattern's button and the line beside it. */
    private function slugs(Browser $browser): array
    {
        return $this->js($browser, '(function () {
            var button = document.getElementById("update-all-slugs-btn"), result = document.getElementById("update-all-slugs-result");
            return [button.style.display, button.textContent.trim(), button.disabled, result.style.display, result.textContent, result.className];
        })()');
    }

    public function test_another_event_url_pattern_can_be_given_to_every_event(): void
    {
        $venue = $this->role('slugvenue', ['slug_pattern' => '{event_name}']);
        $event = new Event;
        $event->user_id = $this->owner->id;
        $event->creator_role_id = $venue->id;
        $event->name = 'Quiet Night';
        $event->slug = 'quiet-night';
        $event->starts_at = Carbon::now()->addDays(10)->setTime(19, 0)->format('Y-m-d H:i:s');
        $event->duration = 3;
        $event->save();
        $event->roles()->attach($venue->id, ['is_accepted' => true]);

        $this->browse(function (Browser $browser) use ($event, $venue) {
            $this->open($browser, 'slugvenue', 'settings-tab-events');
            $words = __('messages.update_all_events_slugs');
            $green = 'ml-2 text-sm text-green-600 dark:text-green-400';
            $red = 'ml-2 text-sm text-red-600 dark:text-red-400';

            // Offered for another pattern than the stored one, an empty one too, and only then.
            $this->assertSame('none', $this->slugs($browser)[0]);
            foreach (['live-{event_name}' => '', '{event_name}' => 'none', '' => ''] as $pattern => $display) {
                $this->type($browser, ['slug_pattern' => $pattern]);
                $this->assertSame($display, $this->slugs($browser)[0], $pattern);
            }

            $this->type($browser, ['slug_pattern' => 'live-{event_name}']);
            $this->press($browser, 'update-all-slugs-btn');
            $this->assertSame(['', '...', true, 'none', '', 'text-sm text-green-600 dark:text-green-400'], $this->slugs($browser));
            $call = $this->js($browser, 'window.__calls[0]');
            $this->assertSame(route('role.update_all_slugs', ['subdomain' => 'slugvenue'], false), parse_url($call['url'], PHP_URL_PATH));
            $this->assertSame('POST', $call['method']);
            $this->assertSame('application/json', $call['headers']['Content-Type']);
            $this->assertSame($this->js($browser, 'document.querySelector("meta[name=\"csrf-token\"]").content'), $call['headers']['X-CSRF-TOKEN']);
            $this->assertSame(['slug_pattern' => 'live-{event_name}'], json_decode($call['body'], true));

            $browser->script('window.__fail();');
            $browser->pause(100);
            $this->assertSame(['', $words, false, '', 'The line is down', $red], $this->slugs($browser));

            $this->press($browser, 'update-all-slugs-btn');
            $this->assertSame('none', $this->slugs($browser)[3], 'asked again, the last answer goes');
            // The red left by the failure before it would hide a colour not set: this refusal sets its own.
            $browser->script('document.getElementById("update-all-slugs-result").className = "";');
            $this->answer($browser, 200, ['success' => false, 'message' => 'Not <this> one']);
            $this->assertSame(['', $words, false, '', 'Not <this> one', $red], $this->slugs($browser));

            // Typing clears what was said; the real server then does it.
            $this->type($browser, ['slug_pattern' => 'show-{event_name}']);
            $this->assertSame('none', $this->slugs($browser)[3]);
            $browser->script('window.__hold = false;');
            $this->press($browser, 'update-all-slugs-btn');
            $browser->waitUntil('document.getElementById("update-all-slugs-result").style.display === "" && ! document.getElementById("update-all-slugs-btn").disabled', 10);
            $this->assertSame(['none', $words, false, '', __('messages.events_slugs_updated', ['count' => 1]), $green], $this->slugs($browser));
            $this->assertSame('show-quiet-night', $event->fresh()->slug);
            $this->assertSame('show-{event_name}', $venue->fresh()->slug_pattern);

            // What every event has now is what the field is measured against.
            $this->type($browser, ['slug_pattern' => '{event_name}']);
            $this->assertSame('', $this->slugs($browser)[0]);
            $this->type($browser, ['slug_pattern' => 'show-{event_name}']);
            $this->assertSame('none', $this->slugs($browser)[0]);
            $this->assertSame([], $this->js($browser, 'window.__errors'));
        });
    }
}
