<?php

namespace Tests\Browser;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The schedule form's Gift cards row (Tickets > Gift cards), as an owner uses it: the switch folds away
 * what a gift card needs and brings it back; + Add amount adds an empty amount at the end of the list and
 * puts the cursor in it; × takes its own amount off and nothing else; the list is saved as it was left;
 * and Copy puts the purchase link on the clipboard (or, with no clipboard to write to, selects it and
 * copies it the old way), says so on the button for two seconds and then gives the button its words back.
 */
class ScheduleGiftCardsJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private User $owner;

    private Role $venue;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $venue = new Role;
        $venue->forceFill([
            'subdomain' => 'giftvenue', 'user_id' => $this->owner->id, 'type' => 'venue', 'name' => 'Gift Venue',
            'email' => 'giftvenue@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'),
            'address1' => '1 Main Street', 'city' => 'Springfield', 'country_code' => 'us',
            'gift_cards_enabled' => true, 'gift_card_amounts' => [25, 50], 'gift_card_payment_method' => 'cash',
        ])->save();
        $venue->users()->attach($this->owner->id, ['level' => 'owner']);
        $this->venue = $venue->fresh();
    }

    private function open(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/giftvenue/edit?visit='.uniqid().'#tickets-tab-gift-cards')
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->pause(150);
        // Every error the page throws is written down.
        $browser->script('
            window.__errors = [];
            window.addEventListener("error", function (e) { window.__errors.push(String(e.message)); });
            window.addEventListener("unhandledrejection", function (e) { window.__errors.push("rejection " + String(e.reason)); });
        ');
    }

    private function js(Browser $browser, string $expression)
    {
        return $browser->script('return '.$expression.';')[0];
    }

    /** An object the page answers, in the order its keys are named here (the driver sorts them). */
    private function ordered(array $state, array $keys): array
    {
        return array_merge(array_flip($keys), $state);
    }

    /**
     * What the browser reported as uncaught since it was last asked (a rejected promise nobody handles is one;
     * the page's own handler of unhandled rejections keeps it from the listener open() adds).
     */
    private function uncaught(Browser $browser): array
    {
        return array_values(array_map(fn ($entry) => $entry['message'], array_filter($browser->driver->manage()->getLog('browser'), fn ($entry) => $entry['level'] === 'SEVERE' && str_contains($entry['message'], 'Uncaught'))));
    }

    private function press(Browser $browser, string $selector): void
    {
        $browser->script('document.querySelector('.json_encode($selector).').click();');
        $browser->pause(150);
    }

    private function save(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
        $browser->waitForLocation('/giftvenue/schedule', 30);
    }

    /** The amounts list: each row's markup, the values, and which field has the cursor. */
    private function amounts(Browser $browser): array
    {
        return $this->ordered($this->js($browser, '(function () {
            var rows = document.querySelectorAll("#gift-card-amounts-items > *");
            return {
                rows: Array.prototype.map.call(rows, function (r) { return r.hasAttribute("data-gift-card-amount-row") ? r.className : "other"; }),
                values: Array.prototype.map.call(document.querySelectorAll("#gift-card-amounts-items input"), function (i) { return i.name + "=" + i.value; }),
                focused: Array.prototype.indexOf.call(document.querySelectorAll("#gift-card-amounts-items input"), document.activeElement),
                posted: new FormData(document.getElementById("edit-form")).getAll("gift_card_amounts[]"),
            };
        })()'), ['rows', 'values', 'focused', 'posted']);
    }

    private function shown(Browser $browser): bool
    {
        return (bool) $this->js($browser, '(function () { var d = document.getElementById("gift-card-details"); return ! d.hidden && d.offsetParent !== null; })()');
    }

    private function giftSwitch(Browser $browser, bool $on): void
    {
        $browser->script('var box = document.querySelector(\'input[type="checkbox"][name="gift_cards_enabled"]\'); box.checked = '.($on ? 'true' : 'false').'; box.dispatchEvent(new Event("change", { bubbles: true }));');
        $browser->pause(150);
    }

    public function test_the_switch_folds_the_settings_away_and_brings_them_back(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->assertTrue($this->shown($browser), 'stored on: the settings are shown');

            $this->giftSwitch($browser, false);
            $this->assertFalse($this->shown($browser), 'off folds them away');
            $this->assertTrue((bool) $this->js($browser, 'document.getElementById("gift-card-details").hidden'), 'by the hidden attribute');
            $this->assertSame(['25', '50'], $this->amounts($browser)['posted'], 'and they are still posted');

            $this->giftSwitch($browser, true);
            $this->assertTrue($this->shown($browser), 'on brings them back');

            // Another switch's change leaves them alone.
            $browser->script('var box = document.querySelector(\'input[type="checkbox"][name="gift_cards_enabled"]\'); box.checked = false; document.getElementById("gift_card_valid_days").dispatchEvent(new Event("change", { bubbles: true }));');
            $browser->pause(150);
            $this->assertTrue($this->shown($browser), 'only the switch\'s own change folds them');
            $this->assertSame([], $this->js($browser, 'window.__errors'));
        });
    }

    public function test_amounts_are_added_and_taken_off_and_saved_as_left(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->assertSame(['rows' => ['flex items-center gap-2', 'flex items-center gap-2'], 'values' => ['gift_card_amounts[]=25', 'gift_card_amounts[]=50'], 'focused' => -1, 'posted' => ['25', '50']], $this->amounts($browser));

            // A new amount is an empty row at the end, drawn as the stored ones are, with the cursor in it.
            $this->press($browser, '#add-gift-card-amount');
            $this->assertSame(['rows' => array_fill(0, 3, 'flex items-center gap-2'), 'values' => ['gift_card_amounts[]=25', 'gift_card_amounts[]=50', 'gift_card_amounts[]='], 'focused' => 2, 'posted' => ['25', '50', '']], $this->amounts($browser));
            $this->assertSame(
                '<input type="number" name="gift_card_amounts[]" min="0.01" step="0.01" class="block w-40 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">'
                .'<button type="button" data-remove-gift-card-amount="" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 text-lg leading-none">×</button>',
                $this->js($browser, 'document.querySelectorAll("#gift-card-amounts-items > *")[2].innerHTML')
            );
            $this->assertSame('DIV', $this->js($browser, 'document.querySelectorAll("#gift-card-amounts-items > *")[2].tagName'));
            $browser->script('var f = document.querySelectorAll("#gift-card-amounts-items input")[2]; f.value = "75"; f.dispatchEvent(new Event("input", { bubbles: true }));');

            // A second one, and the cursor goes to it.
            $this->press($browser, '#add-gift-card-amount');
            $this->assertSame(3, $this->amounts($browser)['focused']);
            $browser->script('var f = document.querySelectorAll("#gift-card-amounts-items input")[3]; f.value = "100"; f.dispatchEvent(new Event("input", { bubbles: true }));');

            // × takes off its own amount: the first stored one, then the first added.
            $browser->script('document.querySelectorAll("#gift-card-amounts-items [data-remove-gift-card-amount]")[0].click();');
            $browser->pause(150);
            $this->assertSame(['gift_card_amounts[]=50', 'gift_card_amounts[]=75', 'gift_card_amounts[]=100'], $this->amounts($browser)['values']);
            $browser->script('document.querySelectorAll("#gift-card-amounts-items [data-remove-gift-card-amount]")[1].click();');
            $browser->pause(150);
            $this->assertSame(['gift_card_amounts[]=50', 'gift_card_amounts[]=100'], $this->amounts($browser)['values']);

            // A press anywhere else in the list (a field, the list itself) takes nothing off.
            $browser->script('document.querySelectorAll("#gift-card-amounts-items input")[0].click(); document.getElementById("gift-card-amounts-items").click(); document.querySelector("#gift-card-amounts-items [data-gift-card-amount-row]").click();');
            $browser->pause(150);
            $this->assertSame(['gift_card_amounts[]=50', 'gift_card_amounts[]=100'], $this->amounts($browser)['values']);
            $this->assertSame([], $this->js($browser, 'window.__errors'));

            $this->save($browser);
        });

        $this->assertEquals([50, 100], $this->venue->fresh()->gift_card_amounts);
    }

    public function test_every_amount_taken_off_is_saved_as_none(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->script('document.querySelectorAll("#gift-card-amounts-items [data-remove-gift-card-amount]")[1].click();');
            $browser->pause(100);
            $browser->script('document.querySelectorAll("#gift-card-amounts-items [data-remove-gift-card-amount]")[0].click();');
            $browser->pause(150);
            $this->assertSame([], $this->amounts($browser)['values']);
            $this->save($browser);
        });

        $this->assertEmpty($this->venue->fresh()->gift_card_amounts);
    }

    /** The Copy button: its words, and what it wrote or selected. */
    private function copyState(Browser $browser): array
    {
        return $this->ordered($this->js($browser, '(function () {
            var input = document.getElementById("gift-card-purchase-url");
            return {
                button: document.getElementById("copy-gift-card-url").textContent,
                written: window.__written.slice(),
                commands: window.__commands.slice(),
                selected: document.activeElement === input && input.selectionStart === 0 && input.selectionEnd === input.value.length,
                errors: window.__errors.slice(),
            };
        })()'), ['button', 'written', 'commands', 'selected', 'errors']);
    }

    /**
     * Sets up what Copy meets: a clipboard that takes the text ("yes"), one that refuses it ("no"), or none,
     * and an old copy command that works ("yes") or throws ("no").
     */
    private function clipboard(Browser $browser, ?string $clipboard, string $command = 'yes'): void
    {
        $browser->script('
            window.__written = []; window.__commands = [];
            var mode = '.json_encode($clipboard).';
            var board = mode === null ? undefined : { writeText: function (text) { window.__written.push(text); return mode === "yes" ? Promise.resolve() : Promise.reject(new Error("denied")); } };
            Object.defineProperty(navigator, "clipboard", { value: board, configurable: true });
            var works = '.json_encode($command).' === "yes";
            document.execCommand = function (name) { window.__commands.push(name); if (! works) { throw new Error("no copy"); } return true; };
            document.getElementById("copy-gift-card-url").blur();
            document.body.focus();
        ');
    }

    public function test_copy_puts_the_purchase_link_on_the_clipboard_and_says_so(): void
    {
        $url = route('gift_card.purchase', ['subdomain' => 'giftvenue']);
        $copied = __('messages.copied');

        $this->browse(function (Browser $browser) use ($url, $copied) {
            $this->open($browser);
            $words = $this->js($browser, 'document.getElementById("copy-gift-card-url").textContent');
            $this->assertSame(__('messages.copy'), trim($words));
            $this->assertSame($url, $this->js($browser, 'document.getElementById("gift-card-purchase-url").value'));
            $this->uncaught($browser);

            // The clipboard takes it: the button says so for two seconds, then has its own words back.
            $this->clipboard($browser, 'yes');
            $this->press($browser, '#copy-gift-card-url');
            $this->assertSame(['button' => $copied, 'written' => [$url], 'commands' => [], 'selected' => false, 'errors' => []], $this->copyState($browser));
            $browser->pause(1500);
            $this->assertSame($copied, $this->copyState($browser)['button'], 'still saying so after a second and a half');
            $browser->pause(600);
            $this->assertSame($words, $this->copyState($browser)['button'], 'its words back, exactly, after two seconds');

            // The clipboard refuses: nothing is said, and nothing else is tried.
            $this->clipboard($browser, 'no');
            $this->press($browser, '#copy-gift-card-url');
            $browser->pause(300);
            $this->assertSame(['button' => $words, 'written' => [$url], 'commands' => [], 'selected' => false, 'errors' => []], $this->copyState($browser));

            // No clipboard to write to: the link is selected and copied the old way.
            $this->clipboard($browser, null);
            $this->press($browser, '#copy-gift-card-url');
            $this->assertSame(['button' => $copied, 'written' => [], 'commands' => ['copy'], 'selected' => true, 'errors' => []], $this->copyState($browser));
            $browser->pause(2200);
            $this->assertSame($words, $this->copyState($browser)['button']);

            // ...and when that fails too, nothing is said.
            $this->clipboard($browser, null, 'no');
            $this->press($browser, '#copy-gift-card-url');
            $browser->pause(300);
            $this->assertSame(['button' => $words, 'written' => [], 'commands' => ['copy'], 'selected' => true, 'errors' => []], $this->copyState($browser));
            $this->assertSame([], $this->uncaught($browser), 'nothing left uncaught, a refused clipboard included');
        });
    }
}
