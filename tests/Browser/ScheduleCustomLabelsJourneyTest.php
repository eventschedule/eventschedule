<?php

namespace Tests\Browser;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The schedule form's Custom labels row as someone uses it: a word picked from the list, added in its
 * place in the alphabet with the focus on its field, taken off the list, and Add put back to sleep;
 * a row removed, its word back on the list in its place; a second field where the schedule is in
 * another language; and what is typed, saved.
 */
class ScheduleCustomLabelsJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private User $owner;

    private Role $talent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $role = new Role;
        $role->forceFill([
            'subdomain' => 'labelsquartet', 'user_id' => $this->owner->id, 'type' => 'talent', 'name' => 'Labels Quartet',
            'email' => 'labelsquartet@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'),
            'custom_labels' => ['tickets' => ['value' => 'Passes', 'value_en' => '']],
        ])->save();
        $role->users()->attach($this->owner->id, ['level' => 'owner']);
        $this->talent = $role->fresh();
    }

    private function open(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/labelsquartet/edit?visit='.uniqid().'#section-subschedules')
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->pause(100);
        $this->press($browser, 'button.customize-tab[data-tab="custom-labels"]');
    }

    private function press(Browser $browser, string $selector): void
    {
        $browser->script('document.querySelector('.json_encode($selector).').scrollIntoView({ block: "center" });');
        $browser->pause(150)->click($selector)->pause(200);
    }

    /** Picks a word on the real select, as the searchable list does: its value, then `change`. */
    private function pick(Browser $browser, string $key): void
    {
        $browser->script('var s = document.getElementById("custom-label-select"); s.value = '.json_encode($key).'; s.dispatchEvent(new Event("change", { bubbles: true }));');
        $browser->pause(150);
    }

    private function state(Browser $browser): array
    {
        return $browser->script('
            var btn = document.querySelector("[data-action=\"add-custom-label\"]");
            var select = document.getElementById("custom-label-select");
            return {
                rows: Array.prototype.map.call(document.querySelectorAll("#custom-labels-list > .custom-label-item"), function (r) { return r.dataset.labelKey; }),
                names: Array.prototype.map.call(document.querySelectorAll("#custom-labels-list > .custom-label-item span"), function (s) { return s.textContent.trim(); }),
                options: Array.prototype.map.call(select.options, function (o) { return o.value; }),
                optionNames: Array.prototype.map.call(select.options, function (o) { return o.textContent.trim(); }),
                value: select.value,
                disabled: btn.disabled,
                dim: btn.classList.contains("opacity-50") && btn.classList.contains("cursor-not-allowed"),
                lit: ! btn.classList.contains("opacity-50") && ! btn.classList.contains("cursor-not-allowed"),
                focus: document.activeElement ? document.activeElement.name : null
            };
        ')[0];
    }

    private function row(Browser $browser, string $key): array
    {
        return $browser->script('
            var row = document.querySelector(".custom-label-item[data-label-key=\"'.$key.'\"]");
            var span = row.querySelector("span");
            var remove = row.querySelector("button");
            return {
                cls: row.className,
                listRow: row.hasAttribute("data-list-row"),
                span: span.className, rowName: span.hasAttribute("data-row-name"), name: span.textContent,
                fields: row.querySelector("div").className,
                inputs: Array.prototype.map.call(row.querySelectorAll("input"), function (i) {
                    return [i.name, i.type, i.getAttribute("aria-label"), i.getAttribute("placeholder"), i.getAttribute("maxlength"), i.className.indexOf("block w-full") !== -1 && i.className.indexOf("rounded-lg shadow-sm") !== -1];
                }),
                remove: [remove.getAttribute("type"), remove.dataset.action, remove.getAttribute("title"), remove.getAttribute("aria-label"), remove.className]
            };
        ')[0];
    }

    public function test_a_word_is_added_in_its_place_and_removed_back_to_the_list(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $start = $this->state($browser);
            $this->assertSame(['tickets'], $start['rows']);
            $this->assertTrue($start['disabled']);
            $this->assertNotContains('tickets', $start['options']);

            $this->pick($browser, 'schedule');
            $this->assertFalse($this->state($browser)['disabled'], 'a word picked wakes Add');
            $this->assertTrue($this->state($browser)['lit'], 'neither dimmed nor marked as not allowed');
            $this->pick($browser, '');
            $this->assertTrue($this->state($browser)['disabled'], 'no word, no Add');
            $this->assertTrue($this->state($browser)['dim']);

            $this->pick($browser, 'schedule');
            $this->press($browser, '[data-action="add-custom-label"]');
            $after = $this->state($browser);
            $this->assertSame(__('messages.schedule'), $this->row($browser, 'schedule')['name']);
            $sorted = $after['names'];
            $copy = $sorted;
            usort($copy, fn ($a, $b) => strcmp($a, $b));
            $this->assertSame($copy, $sorted, 'in its place in the alphabet');
            $this->assertSame(['schedule', 'tickets'], $after['rows']);
            $this->assertNotContains('schedule', $after['options'], 'taken off the list');
            $this->assertSame('', $after['value']);
            $this->assertTrue($after['disabled']);
            $this->assertTrue($after['dim']);
            $this->assertSame('custom_labels[schedule][value]', $after['focus']);

            $row = $this->row($browser, 'schedule');
            $this->assertSame('event-list-row custom-label-item', $row['cls']);
            $this->assertTrue($row['listRow']);
            $this->assertSame('sched-label-name', $row['span']);
            $this->assertTrue($row['rowName']);
            $this->assertSame('sched-label-fields', trim($row['fields']));
            $this->assertSame([['custom_labels[schedule][value]', 'text', __('messages.schedule'), __('messages.schedule'), '200', true]], $row['inputs']);
            $this->assertSame(['button', 'remove-custom-label', __('messages.remove'), __('messages.remove'), 'event-icon-btn is-remove'], $row['remove']);

            // A word that sorts last goes at the end.
            $this->pick($browser, 'venue');
            $this->press($browser, '[data-action="add-custom-label"]');
            $this->assertSame(['schedule', 'tickets', 'venue'], $this->state($browser)['rows']);
            // The same word twice is not added twice.
            $browser->script('var s = document.getElementById("custom-label-select"); var o = document.createElement("option"); o.value = "venue"; o.textContent = "Venue"; s.appendChild(o); s.value = "venue"; s.dispatchEvent(new Event("change", { bubbles: true }));');
            $this->press($browser, '[data-action="add-custom-label"]');
            $this->assertSame(['schedule', 'tickets', 'venue'], $this->state($browser)['rows']);
            $browser->script('var s = document.getElementById("custom-label-select"); s.querySelector("option[value=venue]").remove(); s.value = ""; s.dispatchEvent(new Event("change", { bubbles: true }));');

            // The stored one removed: its word is back on the list, in its place.
            $this->press($browser, '.custom-label-item[data-label-key="tickets"] [data-action="remove-custom-label"]');
            $back = $this->state($browser);
            $this->assertSame(['schedule', 'venue'], $back['rows']);
            $this->assertContains('tickets', $back['options']);
            $this->assertSame('', $back['options'][0], 'the placeholder stays first');
            $names = array_slice($back['optionNames'], 1);
            $copy = $names;
            usort($copy, fn ($a, $b) => strcmp($a, $b));
            $this->assertSame($copy, $names, 'the word goes back in its place');

            $browser->script('var el = document.querySelector("input[name=\"custom_labels[schedule][value]\"]"); el.value = "Calendar"; el.dispatchEvent(new Event("input", { bubbles: true })); var v = document.querySelector("input[name=\"custom_labels[venue][value]\"]"); v.value = "Hall"; v.dispatchEvent(new Event("input", { bubbles: true }));');
            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitForLocation('/labelsquartet/schedule', 30);
        });

        $labels = $this->talent->fresh()->custom_labels;
        $this->assertSame('Calendar', $labels['schedule']['value']);
        $this->assertSame('Hall', $labels['venue']['value']);
        $this->assertArrayNotHasKey('tickets', $labels);
    }

    public function test_a_schedule_in_another_language_gets_a_second_field(): void
    {
        $this->talent->forceFill(['language_code' => 'es', 'translation_language_code' => 'en'])->save();

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $stored = $this->row($browser, 'tickets');
            $this->assertSame('sched-label-fields has-second', trim($stored['fields']), 'a stored row has the second field too');
            $this->assertSame('custom_labels[tickets][value_en]', $stored['inputs'][1][0]);
            $this->pick($browser, 'schedule');
            $this->press($browser, '[data-action="add-custom-label"]');
            $row = $this->row($browser, 'schedule');
            $this->assertSame('sched-label-fields has-second', trim($row['fields']));
            $this->assertCount(2, $row['inputs']);
            $this->assertSame(['custom_labels[schedule][value_en]', 'text', __('messages.name').' ('.__('messages.english').')', __('messages.auto_translated_placeholder'), '200', true], $row['inputs'][1]);
            $this->assertSame('custom_labels[schedule][value]', $this->state($browser)['focus']);

            $browser->script('var set = function (n, v) { var el = document.querySelector("input[name=\"" + n + "\"]"); el.value = v; el.dispatchEvent(new Event("input", { bubbles: true })); }; set("custom_labels[schedule][value]", "Calendario"); set("custom_labels[schedule][value_en]", "Calendar");');
            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitForLocation('/labelsquartet/schedule', 30);
        });

        $labels = $this->talent->fresh()->custom_labels;
        $this->assertSame('Calendario', $labels['schedule']['value']);
        $this->assertSame('Calendar', $labels['schedule']['value_en']);
    }

    /**
     * Where a word goes when it sorts first, between two, or last, and when the list is shown in
     * another language; and nothing added with no word picked.
     */
    public function test_words_keep_their_place_in_the_alphabet(): void
    {
        // Stored out of order, drawn in order.
        $this->talent->forceFill(['custom_labels' => [
            'venue' => ['value' => 'Hall', 'value_en' => ''],
            'view_full_schedule' => ['value' => 'Everything', 'value_en' => ''],
            'add_comment' => ['value' => 'Say it', 'value_en' => ''],
            'tickets' => ['value' => 'Passes', 'value_en' => ''],
        ]])->save();

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->assertSame(['add_comment', 'tickets', 'venue', 'view_full_schedule'], $this->state($browser)['rows'], 'the stored rows are drawn in the alphabet');

            // A word between two goes between them, and only there.
            $this->pick($browser, 'schedule');
            $this->press($browser, '[data-action="add-custom-label"]');
            $this->assertSame(['add_comment', 'schedule', 'tickets', 'venue', 'view_full_schedule'], $this->state($browser)['rows']);
            // One that sorts first goes first.
            $this->pick($browser, 'about');
            $this->press($browser, '[data-action="add-custom-label"]');
            $this->assertSame(['about', 'add_comment', 'schedule', 'tickets', 'venue', 'view_full_schedule'], $this->state($browser)['rows']);

            // Nothing is added with no word picked, even if Add is pressed.
            $browser->script('var b = document.querySelector("[data-action=\\"add-custom-label\\"]"); b.disabled = false; b.click();');
            $browser->pause(200);
            $this->assertCount(6, $this->state($browser)['rows']);

            // A word that sorts before the list's prompt goes back under it, one that sorts last goes back at the end.
            $this->press($browser, '.custom-label-item[data-label-key="about"] [data-action="remove-custom-label"]');
            $state = $this->state($browser);
            $this->assertSame('', $state['options'][0], 'the prompt stays first');
            $this->assertSame('about', $state['options'][1]);
            $this->press($browser, '.custom-label-item[data-label-key="view_full_schedule"] [data-action="remove-custom-label"]');
            $state = $this->state($browser);
            $this->assertSame('view_full_schedule', end($state['options']), 'the last word goes back at the end');
        });
    }

    public function test_a_page_in_another_language_names_the_words_in_it(): void
    {
        $this->owner->forceFill(['language_code' => 'es'])->save();

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->pick($browser, 'schedule');
            $this->press($browser, '[data-action="add-custom-label"]');
            $row = $this->row($browser, 'schedule');
            $this->assertSame(trans('messages.schedule', [], 'es'), $row['name']);
            $this->assertSame(trans('messages.schedule', [], 'es'), $row['inputs'][0][2]);
            $this->press($browser, '.custom-label-item[data-label-key="schedule"] [data-action="remove-custom-label"]');
            $this->assertContains(trans('messages.schedule', [], 'es'), $this->state($browser)['optionNames'], 'it goes back on the list by its name in the page\'s language');
        });
    }

    /**
     * A save the server refuses for another field brings the labels back as they were typed: the row
     * drew what was stored, so a word added was gone and a word changed was back, and the next save
     * stored that.
     */
    public function test_a_refused_save_brings_the_labels_back_as_typed(): void
    {
        $other = new Role;
        $other->forceFill([
            'subdomain' => 'takenlabels', 'user_id' => $this->owner->id, 'type' => 'talent', 'name' => 'Taken',
            'email' => 'takenlabels@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
        ])->save();

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->pick($browser, 'schedule');
            $this->press($browser, '[data-action="add-custom-label"]');
            $browser->script('var set = function (n, v) { var el = document.querySelector("input[name=\"" + n + "\"]"); el.value = v; el.dispatchEvent(new Event("input", { bubbles: true })); }; set("custom_labels[schedule][value]", "Calendar"); set("custom_labels[tickets][value]", "Seats");');
            $browser->script('window.toggleSubdomainEdit(); var s = document.getElementById("new_subdomain"); s.value = "takenlabels"; s.dispatchEvent(new Event("input", { bubbles: true }));');
            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitUntil('document.readyState === "complete" && window.FormKit !== undefined && window.FormKit.isArmed() && document.querySelector("ul.text-red-600, ul.text-red-400") !== null', 30)->pause(300);

            $state = $this->state($browser);
            $this->assertSame(['schedule', 'tickets'], $state['rows'], 'the word added is back, in its place');
            $this->assertNotContains('schedule', $state['options'], 'and not offered again');
            $this->assertSame('Calendar', $browser->script('return document.querySelector("input[name=\"custom_labels[schedule][value]\"]").value;')[0]);
            $this->assertSame('Seats', $browser->script('return document.querySelector("input[name=\"custom_labels[tickets][value]\"]").value;')[0]);

            $browser->script('var s = document.getElementById("new_subdomain"); s.value = "labelsquartet"; s.dispatchEvent(new Event("input", { bubbles: true }));');
            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitForLocation('/labelsquartet/schedule', 30);
        });

        $labels = $this->talent->fresh()->custom_labels;
        $this->assertSame('Calendar', $labels['schedule']['value']);
        $this->assertSame('Seats', $labels['tickets']['value']);
    }

    /**
     * A label left empty is refused, and the page opens where it can be fixed: on Customize, the
     * Custom labels row open, the message in words under that word's row. The row had no place for a
     * message, so the page opened on Details and nothing on it said what was wrong.
     */
    public function test_an_empty_label_is_refused_with_a_message_in_its_row(): void
    {
        $message = __('messages.custom_label_value_required', ['label' => __('messages.tickets')]);

        $this->browse(function (Browser $browser) use ($message) {
            $this->open($browser);
            $browser->script('var el = document.querySelector("input[name=\"custom_labels[tickets][value]\"]"); el.value = ""; el.dispatchEvent(new Event("input", { bubbles: true }));');
            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitUntil('document.readyState === "complete" && window.FormKit !== undefined && window.FormKit.isArmed() && document.querySelector("ul.text-red-600, ul.text-red-400") !== null', 30)->pause(600);

            $seen = $browser->script('
                var pane = document.getElementById("customize-tab-custom-labels");
                var row = document.querySelector(".custom-label-item[data-label-key=\"tickets\"]");
                var list = row ? row.querySelector("ul.text-red-600, ul.text-red-400") : null;
                var section = document.getElementById("section-subschedules");
                return {
                    path: location.pathname,
                    paneOpen: pane && ! pane.hidden,
                    sectionShown: section && section.offsetParent !== null,
                    message: list ? list.textContent.trim() : null,
                    visible: list ? list.offsetParent !== null : false,
                    value: row ? row.querySelector("input[name=\"custom_labels[tickets][value]\"]").value : null
                };
            ')[0];
            $this->assertSame('/labelsquartet/edit', $seen['path'], 'refused, back on the form');
            $this->assertTrue($seen['sectionShown'], 'on Customize');
            $this->assertTrue($seen['paneOpen'], 'with the Custom labels row open');
            $this->assertSame($message, $seen['message'], 'saying what is wrong, in words, under the row');
            $this->assertTrue($seen['visible']);
            $this->assertSame('', $seen['value'], 'the row as it was sent');
        });

        $this->assertSame('Passes', $this->talent->fresh()->custom_labels['tickets']['value'], 'nothing was stored');
    }
}
