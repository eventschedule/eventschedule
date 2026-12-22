<?php

namespace Tests\Browser;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The schedule form's switches that decide what else is asked, as an owner uses them. Engagement > Requests:
 * accepting requests brings its settings; the AI import or booking form choice is there while no account is
 * asked for, and the booking form's options with it (always on an event schedule, whose guests get no other
 * form); "Field required" under the phone number only while the number is asked for; the approved schedules only
 * while requests wait for approval. Engagement > Feedback: the delay with an example of when the mail goes out,
 * Show publicly and the test button go with the switch. Details > Announcement bar: the message goes with its
 * switch. Settings > New events: "Update all events" is offered for a default category other than the one the
 * page opened with, and says how it went. What is put away is still posted, so it is saved as it was.
 */
class ScheduleRequestsJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private const SECTIONS = ['require_account', 'event_request_form', 'booking_form', 'require_approval', 'approved_subdomains', 'request_terms'];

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

    private function open(Browser $browser, string $sub, string $hash): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/'.$sub.'/edit?visit='.uniqid().'#'.$hash)
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->pause(150);
        // Every error the page throws is written down.
        $browser->script('
            window.__errors = [];
            window.addEventListener("error", function (e) { window.__errors.push(String(e.message)); });
        ');
    }

    private function js(Browser $browser, string $expression)
    {
        return $browser->script('return '.$expression.';')[0];
    }

    /** What the browser reported as uncaught since it was last asked, while the page was loading included. */
    private function uncaught(Browser $browser): array
    {
        return array_values(array_map(fn ($entry) => $entry['message'], array_filter($browser->driver->manage()->getLog('browser'), fn ($entry) => $entry['level'] === 'SEVERE' && str_contains($entry['message'], 'Uncaught'))));
    }

    /** Presses a switch or a radio button as a click does, and nothing if it stands as asked already. */
    private function set(Browser $browser, string $id, bool $on): void
    {
        $browser->script('var box = document.getElementById('.json_encode($id).'); if (box.checked !== '.($on ? 'true' : 'false').') { box.click(); }');
        $browser->pause(80);
    }

    private function pick(Browser $browser, string $form): void
    {
        $browser->script('document.querySelector(\'input[name="event_request_form"][value="'.$form.'"]\').click();');
        $browser->pause(80);
    }

    private function save(Browser $browser, string $sub): void
    {
        $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
        $browser->waitForLocation('/'.$sub.'/schedule', 30);
    }

    /** The sections of the Requests row on screen, by name. */
    private function shown(Browser $browser): array
    {
        return $this->js($browser, json_encode(self::SECTIONS).'.filter(function (name) {
            var section = document.getElementById(name + "_section");
            return section && section.offsetParent !== null;
        })');
    }

    /** What each of an element's ids is drawn as: its own display, as the page's script left it. */
    private function display(Browser $browser, array $ids): array
    {
        return $this->js($browser, json_encode($ids).'.map(function (id) { return document.getElementById(id).style.display; })');
    }

    public function test_accepting_requests_brings_its_settings_and_each_switch_what_goes_with_it(): void
    {
        $this->role('requestvenue', ['accept_requests' => true, 'require_account' => false, 'require_approval' => true, 'event_request_form' => 'import']);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'requestvenue', 'engagement-tab-requests');
            $this->assertSame(self::SECTIONS, $this->shown($browser), 'on, no account, approval: all of it');

            // An account asked for: nobody gets the form, so neither its choice nor its options are there.
            $this->set($browser, 'require_account', true);
            $this->assertSame(['require_account', 'require_approval', 'approved_subdomains', 'request_terms'], $this->shown($browser));
            $this->set($browser, 'require_account', false);
            $this->assertSame(self::SECTIONS, $this->shown($browser));

            // No approval: nobody to approve ahead.
            $this->set($browser, 'require_approval', false);
            $this->assertSame(['require_account', 'event_request_form', 'booking_form', 'require_approval', 'request_terms'], $this->shown($browser));

            // No requests: nothing, and back on it is what the other switches say.
            $this->set($browser, 'accept_requests', false);
            $this->assertSame([], $this->shown($browser));
            $this->set($browser, 'require_account', true);
            $this->set($browser, 'require_approval', true);
            $this->assertSame([], $this->shown($browser), 'the other switches bring nothing while requests are off');
            $this->set($browser, 'accept_requests', true);
            $this->assertSame(['require_account', 'require_approval', 'approved_subdomains', 'request_terms'], $this->shown($browser));
            $this->set($browser, 'require_account', false);

            // The booking form's options are there on either choice, and picking one draws them again.
            foreach (['booking', 'import'] as $form) {
                $browser->script('document.getElementById("booking_form_section").style.display = "none";');
                $this->pick($browser, $form);
                $this->assertSame(self::SECTIONS, $this->shown($browser), $form);
            }
            $this->assertSame(array_fill(0, 6, 'block'), $this->display($browser, array_map(fn ($s) => $s.'_section', self::SECTIONS)));
            $this->assertSame([], $this->js($browser, 'window.__errors'));
        });
    }

    public function test_the_page_opens_as_the_stored_switches_say(): void
    {
        $this->role('offvenue', ['accept_requests' => false, 'require_account' => false, 'require_approval' => true]);
        $this->role('accountvenue', ['type' => 'curator', 'accept_requests' => true, 'require_account' => true, 'require_approval' => false]);
        $this->role('talentsched', ['type' => 'talent', 'accept_requests' => true, 'require_account' => true, 'require_approval' => true]);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'offvenue', 'engagement-tab-requests');
            $this->assertSame([], $this->shown($browser));
            $this->assertSame(array_fill(0, 6, 'none'), $this->display($browser, array_map(fn ($s) => $s.'_section', self::SECTIONS)));

            $this->open($browser, 'accountvenue', 'engagement-tab-requests');
            $this->assertSame(['require_account', 'require_approval', 'request_terms'], $this->shown($browser));

            // An event schedule's guests always get the booking form, whatever is stored about accounts.
            // Its page has none of the parts about accounts and approval, and opens with no error for it.
            $this->uncaught($browser);
            $this->open($browser, 'talentsched', 'engagement-tab-requests');
            $this->assertSame([], $this->uncaught($browser));
            $this->assertSame(['booking_form', 'request_terms'], $this->shown($browser));
            $this->set($browser, 'accept_requests', false);
            $this->assertSame([], $this->shown($browser));
            $this->set($browser, 'accept_requests', true);
            $this->assertSame(['booking_form', 'request_terms'], $this->shown($browser));
            $this->assertSame([], $this->js($browser, 'window.__errors'));
        });
    }

    public function test_a_phone_number_can_be_required_only_while_it_is_asked_for_and_what_is_put_away_is_kept(): void
    {
        $venue = $this->role('phonevenue', [
            'accept_requests' => true, 'require_account' => false, 'require_approval' => true, 'request_terms' => 'Load in at five.',
            'approved_subdomains' => ['friendhall'],
            'booking_form_config' => ['required_fields' => ['description' => true, 'phone' => true], 'allow_online' => false, 'ask_phone' => true],
        ]);
        $this->role('friendhall', ['name' => 'Friend Hall']);
        $row = 'document.getElementById("booking-require-phone-row")';

        $this->browse(function (Browser $browser) use ($row) {
            $this->open($browser, 'phonevenue', 'engagement-tab-requests');
            $this->assertTrue($this->js($browser, $row.'.offsetParent !== null'));
            $this->set($browser, 'booking_ask_phone', false);
            $this->assertTrue($this->js($browser, $row.'.offsetParent === null && '.$row.'.classList.contains("hidden")'));
            $this->assertSame('ms-14 mt-2 hidden', $this->js($browser, $row.'.className'));
            $this->set($browser, 'booking_ask_phone', true);
            $this->assertTrue($this->js($browser, $row.'.offsetParent !== null && ! '.$row.'.classList.contains("hidden")'));
            $this->set($browser, 'booking_ask_phone', false);

            // Put away, all of it is still posted.
            $this->set($browser, 'accept_requests', false);
            $this->assertSame([], $this->shown($browser));
            $this->assertSame([], $this->js($browser, 'window.__errors'));
            $this->save($browser, 'phonevenue');
        });

        $venue->refresh();
        $this->assertFalse((bool) $venue->accept_requests);
        $this->assertTrue((bool) $venue->require_approval);
        $this->assertSame('Load in at five.', $venue->request_terms);
        $this->assertSame(['friendhall'], $venue->approved_subdomains);
        $this->assertTrue($venue->booking_form_config['required_fields']['description']);
        $this->assertTrue($venue->booking_form_config['required_fields']['phone'], 'the requirement is kept for the day the number is asked for again');
        $this->assertFalse($venue->booking_form_config['ask_phone']);
    }

    public function test_feedback_settings_go_with_the_switch_and_the_delay_says_when_the_mail_goes_out(): void
    {
        $this->role('feedbackvenue', ['feedback_enabled' => false, 'feedback_delay_hours' => 24]);
        $wrappers = ['feedback-delay-wrapper', 'feedback-public-wrapper', 'feedback-test-wrapper'];

        $this->browse(function (Browser $browser) use ($wrappers) {
            $this->open($browser, 'feedbackvenue', 'engagement-tab-feedback');
            $this->assertSame(['none', 'none', 'none'], $this->display($browser, $wrappers));

            $this->set($browser, 'feedback_enabled', true);
            $this->assertSame(['', '', ''], $this->display($browser, $wrappers));
            $this->assertTrue($this->js($browser, json_encode($wrappers).'.every(function (id) { return document.getElementById(id).offsetParent !== null; })'));

            // The example is an event that ends at eight in the evening, on the browser's own clock.
            $hint = fn (string $time) => __('messages.feedback_delay_hint', ['time' => $time]);
            $says = fn () => str_replace("\u{202F}", ' ', $this->js($browser, 'document.getElementById("feedback-delay-hint").textContent'));
            $this->assertSame($hint('8:00 PM (+1d)'), $says(), 'said as the page opens');
            foreach (['1' => '9:00 PM', '2' => '10:00 PM', '6' => '2:00 AM (+1d)', '12' => '8:00 AM (+1d)', '48' => '8:00 PM (+2d)', '24' => '8:00 PM (+1d)'] as $hours => $time) {
                $browser->script('var s = document.getElementById("feedback_delay_hours"); s.value = "'.$hours.'"; s.dispatchEvent(new Event("change", { bubbles: true }));');
                $this->assertSame($hint($time), $says(), $hours.' hours');
            }

            $this->set($browser, 'feedback_enabled', false);
            $this->assertSame(['none', 'none', 'none'], $this->display($browser, $wrappers));
            $this->assertSame([], $this->js($browser, 'window.__errors'));
        });
    }

    public function test_the_announcement_goes_with_its_switch(): void
    {
        $venue = $this->role('bannervenue', ['banner_enabled' => false]);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'bannervenue', 'details-tab-announcement');
            $this->assertSame(['none'], $this->display($browser, ['banner-message-wrapper']));
            $this->set($browser, 'banner_enabled', true);
            $this->assertSame([''], $this->display($browser, ['banner-message-wrapper']));
            $browser->type('#banner_message', 'Doors at seven.');
            $this->set($browser, 'banner_enabled', false);
            $this->assertSame(['none'], $this->display($browser, ['banner-message-wrapper']));
            $this->set($browser, 'banner_enabled', true);
            $this->assertSame([], $this->js($browser, 'window.__errors'));
            $this->save($browser, 'bannervenue');
        });

        $this->assertTrue((bool) $venue->fresh()->banner_enabled);
        $this->assertSame('Doors at seven.', $venue->fresh()->banner_message);
    }

    /** The default category's button and the line beside it. */
    private function category(Browser $browser): array
    {
        $state = $this->js($browser, '(function () {
            var button = document.getElementById("update-all-categories-btn"), result = document.getElementById("update-all-categories-result");
            return {
                button: button.style.display, words: button.textContent.trim(), busy: button.disabled,
                result: result.style.display, says: result.textContent, look: result.className,
            };
        })()');

        return array_merge(array_flip(['button', 'words', 'busy', 'result', 'says', 'look']), $state);
    }

    private function choose(Browser $browser, string $category): void
    {
        $browser->script('var s = document.getElementById("default_category_id"); s.value = "'.$category.'"; s.dispatchEvent(new Event("change", { bubbles: true }));');
        $browser->pause(80);
    }

    public function test_another_default_category_can_be_given_to_every_event(): void
    {
        $venue = $this->role('categoryvenue', ['default_category_id' => 1]);
        $event = new Event;
        $event->user_id = $this->owner->id;
        $event->creator_role_id = $venue->id;
        $event->name = 'Quiet Night';
        $event->slug = 'quiet-night';
        $event->category_id = 1;
        $event->starts_at = Carbon::now()->addDays(10)->setTime(19, 0)->format('Y-m-d H:i:s');
        $event->duration = 3;
        $event->save();
        $event->roles()->attach($venue->id, ['is_accepted' => true]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, 'categoryvenue', 'settings-tab-events');
            $words = __('messages.update_all_events_category');
            $green = 'ml-2 text-sm text-green-600 dark:text-green-400';
            $red = 'ml-2 text-sm text-red-600 dark:text-red-400';
            $put = fn (Browser $browser) => $browser->script('document.getElementById("update-all-categories-btn").click();');

            // Offered for another category than the stored one, and only then.
            $this->assertSame('none', $this->category($browser)['button']);
            $this->choose($browser, '2');
            $this->assertSame('', $this->category($browser)['button']);
            $this->choose($browser, '');
            $this->assertSame('none', $this->category($browser)['button'], 'None is not a category to give');
            $this->choose($browser, '3');
            $this->choose($browser, '1');
            $this->assertSame('none', $this->category($browser)['button'], 'back on the stored one');

            // Every answer the server can give, held until it is let go.
            $browser->script('
                window.__fetch = window.fetch; window.__calls = [];
                window.fetch = function (url, options) {
                    window.__calls.push({ url: String(url), method: options.method, headers: options.headers, body: options.body });
                    return new Promise(function (resolve, reject) {
                        window.__answer = function (data) { resolve({ json: function () { return Promise.resolve(data); } }); };
                        window.__fail = function () { reject(new Error("The line is down")); };
                    });
                };
            ');
            $this->choose($browser, '2');
            $put($browser);
            $this->assertSame(['button' => '', 'words' => '...', 'busy' => true, 'result' => 'none', 'says' => '', 'look' => 'text-sm text-green-600 dark:text-green-400'], $this->category($browser));
            $call = $this->js($browser, 'window.__calls[0]');
            $this->assertSame(route('role.update_all_categories', ['subdomain' => 'categoryvenue'], false), parse_url($call['url'], PHP_URL_PATH));
            $this->assertSame('POST', $call['method']);
            $this->assertSame('application/json', $call['headers']['Content-Type']);
            $this->assertSame($this->js($browser, 'document.querySelector("meta[name=\"csrf-token\"]").content'), $call['headers']['X-CSRF-TOKEN']);
            $this->assertSame(['category_id' => '2'], json_decode($call['body'], true));

            $browser->script('window.__fail();');
            $browser->pause(100);
            $this->assertSame(['button' => '', 'words' => $words, 'busy' => false, 'result' => '', 'says' => 'The line is down', 'look' => $red], $this->category($browser));

            $put($browser);
            $this->assertSame('none', $this->category($browser)['result'], 'asked again, the last answer goes');
            $browser->script('window.__answer({ success: false, message: "Not <this> one" });');
            $browser->pause(100);
            $this->assertSame(['button' => '', 'words' => $words, 'busy' => false, 'result' => '', 'says' => 'Not <this> one', 'look' => $red], $this->category($browser));

            // Another choice clears what was said; the real server then does it.
            $this->choose($browser, '3');
            $this->assertSame('none', $this->category($browser)['result']);
            $browser->script('window.fetch = window.__fetch;');
            $put($browser);
            $browser->waitUntil('document.getElementById("update-all-categories-result").style.display === "" && ! document.getElementById("update-all-categories-btn").disabled', 10);
            $this->assertSame(['button' => 'none', 'words' => $words, 'busy' => false, 'result' => '', 'says' => __('messages.events_category_updated', ['count' => 1]), 'look' => $green], $this->category($browser));
            $this->assertSame(3, (int) $event->fresh()->category_id);

            // What every event has now is what a choice is measured against.
            $this->choose($browser, '1');
            $this->assertSame('', $this->category($browser)['button']);
            $this->choose($browser, '3');
            $this->assertSame('none', $this->category($browser)['button']);

            // With nothing chosen a press asks for nothing.
            $browser->script('window.__calls = []; window.fetch = function (url) { window.__calls.push(String(url)); return new Promise(function () {}); }; document.getElementById("default_category_id").value = "";');
            $put($browser);
            $this->assertSame([], $this->js($browser, 'window.__calls'));
            $this->assertFalse($this->category($browser)['busy']);
            $this->assertSame([], $this->js($browser, 'window.__errors'));
        });
    }
}
