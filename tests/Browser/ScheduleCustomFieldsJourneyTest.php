<?php

namespace Tests\Browser;

use App\Models\Role;
use App\Models\User;
use App\Services\CustomFields\CustomFieldUtils;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The schedule form's Custom fields row (Customize > Custom fields), as an owner uses it: a field added
 * takes the next free number and key, up to ten; a field removed gives its number back; its type shows
 * and hides the options, the pattern and the filter box; "More options" folds its rarely used parts; a
 * pattern is picked from the presets and tried on a sample; the notes under a field follow its switches;
 * the note for the AI import gets an example; the Requests tab's pointer leads here; a field dragged into
 * a new place is numbered; and what is typed, saved.
 */
class ScheduleCustomFieldsJourneyTest extends DuskTestCase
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
            'subdomain' => 'fieldsvenue', 'user_id' => $this->owner->id, 'type' => 'venue', 'name' => 'Fields Venue',
            'email' => 'fieldsvenue@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'),
            'accept_requests' => true, 'address1' => '1 Main Street', 'city' => 'Springfield', 'country_code' => 'us',
            'event_custom_fields' => [
                'gear' => ['name' => 'Gear', 'type' => 'string', 'private' => true, 'index' => 1],
                'size' => ['name' => 'Size', 'type' => 'dropdown', 'options' => 'S,M,L', 'index' => 3],
                // Saved before fields were numbered, under a key the editor once made.
                'new_4' => ['name' => 'Legacy', 'type' => 'string'],
            ],
        ])->save();
        $venue->users()->attach($this->owner->id, ['level' => 'owner']);
        $this->venue = $venue->fresh();
    }

    private function open(Browser $browser, string $hash = 'customize-tab-custom-fields'): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/fieldsvenue/edit?visit='.uniqid().'#'.$hash)
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->pause(150);
    }

    private function js(Browser $browser, string $expression)
    {
        return $browser->script('return '.$expression.';')[0];
    }

    private function add(Browser $browser): void
    {
        $browser->script('document.getElementById("add-event-custom-field-btn").click();');
        $browser->pause(100);
    }

    private function remove(Browser $browser, string $key): void
    {
        $browser->script('document.querySelector(".event-custom-field-item[data-field-key=\"'.$key.'\"] [data-action=\"remove-custom-field\"]").click();');
        $browser->pause(100);
    }

    /** Sets a field's control and says so the way a browser does: input, then change. */
    private function set(Browser $browser, string $key, string $selector, string $value): void
    {
        $browser->script('
            var el = document.querySelector(".event-custom-field-item[data-field-key=\"'.$key.'\"] '.addslashes($selector).'");
            if (el.type === "checkbox") { el.checked = '.json_encode($value === '1').'; } else { el.value = '.json_encode($value).'; }
            el.dispatchEvent(new Event("input", { bubbles: true }));
            el.dispatchEvent(new Event("change", { bubbles: true }));
        ');
        $browser->pause(80);
    }

    private function state(Browser $browser): array
    {
        return $this->js($browser, '(function () {
            var c = document.getElementById("event-custom-fields-container");
            return {
                keys: Array.prototype.map.call(c.querySelectorAll(".event-custom-field-item"), function (r) { return r.dataset.fieldKey; }),
                indices: Array.prototype.map.call(c.querySelectorAll(".event-custom-field-item"), function (r) { return r.dataset.fieldIndex; }),
                posted: Array.prototype.map.call(c.querySelectorAll(".event-custom-field-item input[name$=\"[index]\"]"), function (i) { return i.value; }),
                handles: Array.prototype.map.call(c.querySelectorAll(".custom-field-drag-handle"), function (h) { return ! h.classList.contains("hidden"); }),
                addHidden: document.getElementById("add-event-custom-field-btn").classList.contains("hidden")
            };
        })()');
    }

    /** Everything a row shows and posts. */
    private function row(Browser $browser, string $key): array
    {
        return $this->js($browser, '(function () {
            var r = document.querySelector(".event-custom-field-item[data-field-key=\"'.$key.'\"]");
            var shown = function (sel) { var el = r.querySelector(sel); return el ? el.style.display !== "none" : null; };
            var help = r.querySelector(".event-field-filter-help");
            var span = r.querySelector("span.font-mono");
            return {
                inputs: Array.prototype.map.call(r.querySelectorAll("input, select, textarea"), function (i) {
                    return [i.tagName.toLowerCase(), i.type, i.name || null, i.id || null, i.type === "checkbox" ? i.checked : i.value, i.required, i.getAttribute("placeholder"), i.dataset.action || null];
                }),
                labels: Array.prototype.map.call(r.querySelectorAll("label"), function (l) { return [l.textContent.trim(), l.getAttribute("for")]; }),
                options: shown(".event-field-options-container"),
                regex: shown(".event-field-regex-container"),
                filter: shown(".event-field-filter-container"),
                filterDim: r.querySelector(".event-field-filter-container").classList.contains("opacity-50"),
                onEventDim: r.querySelector(".event-field-on-event-container").classList.contains("opacity-50"),
                help: help.style.display === "none" ? null : help.textContent,
                more: Array.prototype.map.call(r.querySelectorAll(".sched-field-more"), function (p) { return p.hidden; }),
                expanded: r.querySelector("[data-action=\"toggle-field-more\"]").getAttribute("aria-expanded"),
                presets: Array.prototype.map.call(r.querySelectorAll("[data-action=\"custom-field-regex-preset\"] option"), function (o) { return [o.value, o.textContent.trim()]; }),
                variable: span ? span.textContent : null,
                ai: r.querySelector(".ai-prompt-textarea").placeholder,
                result: [r.querySelector(".event-field-regex-result").textContent, r.querySelector(".event-field-regex-result").className]
            };
        })()');
    }

    private function examples(): array
    {
        return array_map(fn ($i) => __('messages.eg').' '.__("messages.ai_prompt_example_$i"), range(1, 20));
    }

    private function save(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
        $browser->waitForLocation('/fieldsvenue/schedule', 30);
    }

    public function test_a_field_is_added_numbered_and_removed_up_to_ten(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->assertTrue($this->js($browser, 'typeof window.addEventCustomField === "function" && typeof window.updateEventFieldFilterState === "function"'));

            $start = $this->state($browser);
            $this->assertSame(['gear', 'size', 'new_4'], $start['keys']);
            $this->assertSame(['1', '3', ''], $start['indices']);
            $this->assertSame([true, true, true], $start['handles']);
            $this->assertFalse($start['addHidden']);

            // Each saved field's note for the AI import is given an example, a different one each.
            $ai = [$this->row($browser, 'gear')['ai'], $this->row($browser, 'size')['ai'], $this->row($browser, 'new_4')['ai']];
            foreach ($ai as $placeholder) {
                $this->assertContains($placeholder, $this->examples());
            }
            $this->assertCount(3, array_unique($ai));

            // A saved private field says so as the page opens, with both boxes beside it dimmed.
            $gear = $this->row($browser, 'gear');
            $this->assertSame(__('messages.field_filter_private_note'), $gear['help']);
            $this->assertTrue($gear['filterDim']);
            $this->assertTrue($gear['onEventDim']);
            $this->assertNull($this->row($browser, 'size')['help']);

            // A new field: the key after the highest the page holds, the lowest free number.
            $this->add($browser);
            $s = $this->state($browser);
            $this->assertSame(['gear', 'size', 'new_4', 'new_5'], $s['keys']);
            $this->assertSame(['1', '3', '', '2'], $s['indices']);
            $this->assertSame(['1', '3', '', '2'], $s['posted']);
            $this->assertSame([true, true, true, true], $s['handles']);

            $new = $this->row($browser, 'new_5');
            $this->assertSame('→ {custom_2}', $new['variable']);
            $this->assertSame([
                ['input', 'text', 'event_custom_fields[new_5][name]', null, '', true, null, null],
                ['select', 'select-one', 'event_custom_fields[new_5][type]', null, 'string', false, null, 'toggle-field-options'],
                ['input', 'text', 'event_custom_fields[new_5][options]', null, '', false, __('messages.options_placeholder'), null],
                ['select', 'select-one', null, null, '', false, null, 'custom-field-regex-preset'],
                ['input', 'text', 'event_custom_fields[new_5][regex]', null, '', false, __('messages.field_regex_placeholder'), 'custom-field-regex-input'],
                ['input', 'text', null, null, '', false, __('messages.field_regex_test'), 'custom-field-regex-test'],
                ['input', 'text', 'event_custom_fields[new_5][regex_hint]', null, '', false, __('messages.field_regex_hint_placeholder'), null],
                ['textarea', 'textarea', 'event_custom_fields[new_5][ai_prompt]', null, '', false, $new['ai'], null],
                ['input', 'checkbox', 'event_custom_fields[new_5][required]', 'event_field_required_new_5', false, false, null, null],
                ['input', 'checkbox', 'event_custom_fields[new_5][private]', 'event_field_private_new_5', false, false, null, 'custom-field-private-toggle'],
                ['input', 'hidden', 'event_custom_fields[new_5][show_on_request]', null, '0', false, null, null],
                ['input', 'checkbox', 'event_custom_fields[new_5][show_on_request]', 'event_field_show_on_request_new_5', true, false, null, 'custom-field-on-request-toggle'],
                ['input', 'checkbox', 'event_custom_fields[new_5][show_on_event]', 'event_field_show_on_event_new_5', false, false, null, 'custom-field-on-event-toggle'],
                ['input', 'hidden', 'event_custom_fields[new_5][filter]', null, '0', false, null, null],
                ['input', 'checkbox', 'event_custom_fields[new_5][filter]', 'event_field_filter_new_5', false, false, null, 'custom-field-filter-toggle'],
                ['input', 'hidden', 'event_custom_fields[new_5][index]', null, '2', false, null, null],
            ], $new['inputs']);
            $this->assertSame([
                [__('messages.field_name'), null], [__('messages.field_type'), null], [__('messages.field_options'), null],
                [__('messages.field_regex'), null], [__('messages.field_regex_hint'), null], [__('messages.ai_prompt_custom_field'), null],
                [__('messages.field_required'), 'event_field_required_new_5'], [__('messages.field_private'), 'event_field_private_new_5'],
                [__('messages.field_show_on_request'), 'event_field_show_on_request_new_5'],
                [__('messages.field_show_on_event'), 'event_field_show_on_event_new_5'],
                [__('messages.field_show_as_filter'), 'event_field_filter_new_5'],
            ], $new['labels']);
            $presets = [['', __('messages.field_regex_preset')]];
            foreach (CustomFieldUtils::regexPresets() as $label => $pattern) {
                $presets[] = [$pattern, $label];
            }
            $this->assertSame($presets, $new['presets']);
            $this->assertFalse($new['options']);
            $this->assertTrue($new['regex']);
            $this->assertTrue($new['filter']);
            $this->assertNull($new['help']);
            $this->assertSame([true], $new['more']);
            $this->assertSame('false', $new['expanded']);
            $this->assertContains($new['ai'], $this->examples());
            $this->assertNotContains($new['ai'], $ai, 'a new field is given an example no other field shows');

            // Up to ten: the button goes with the tenth, and nothing adds an eleventh.
            for ($i = 0; $i < 6; $i++) {
                $this->add($browser);
            }
            $s = $this->state($browser);
            $this->assertCount(10, $s['keys']);
            $this->assertSame(['1', '3', '', '2', '4', '5', '6', '7', '8', '9'], $s['indices']);
            $this->assertTrue($s['addHidden']);
            $browser->script('window.addEventCustomField();');
            $this->assertCount(10, $this->state($browser)['keys']);

            // A field removed gives its number back, and the button returns.
            $this->remove($browser, 'size');
            $s = $this->state($browser);
            $this->assertCount(9, $s['keys']);
            $this->assertFalse($s['addHidden']);
            $this->add($browser);
            $s = $this->state($browser);
            $this->assertSame('new_12', end($s['keys']));
            $this->assertSame('3', end($s['indices']));
            $this->assertSame('→ {custom_3}', $this->row($browser, 'new_12')['variable']);

            // The lowest free number again.
            $this->remove($browser, 'new_5');
            $this->remove($browser, 'gear');
            $this->add($browser);
            $last = $this->state($browser);
            $this->assertSame('new_13', end($last['keys']));
            $this->assertSame('1', end($last['indices']));
            $this->assertSame('→ {custom_1}', $this->row($browser, 'new_13')['variable']);

            // Down to one: its handle goes.
            foreach (array_slice($last['keys'], 0, -1) as $key) {
                $this->remove($browser, $key);
            }
            $s = $this->state($browser);
            $this->assertSame(['new_13'], $s['keys']);
            $this->assertSame([false], $s['handles']);
            $this->assertFalse($s['addHidden']);
            $this->add($browser);
            $this->assertSame([true, true], $this->state($browser)['handles']);
        });
    }

    public function test_the_type_more_options_and_the_pattern_tester(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->add($browser);

            $this->set($browser, 'new_5', 'select[data-action="toggle-field-options"]', 'dropdown');
            $r = $this->row($browser, 'new_5');
            $this->assertSame([true, false, true], [$r['options'], $r['regex'], $r['filter']]);
            $this->assertTrue($this->js($browser, 'document.getElementById("event_field_filter_new_5").checked'), 'an option list is a filter until the owner says otherwise');

            $this->set($browser, 'new_5', 'select[data-action="toggle-field-options"]', 'multiselect');
            $r = $this->row($browser, 'new_5');
            $this->assertSame([true, false, true], [$r['options'], $r['regex'], $r['filter']]);
            $this->assertTrue($this->js($browser, 'document.getElementById("event_field_filter_new_5").checked'));
            $this->assertNull($r['help'], 'a list needs no advice about spelling');

            $this->set($browser, 'new_5', 'select[data-action="toggle-field-options"]', 'multiline_string');
            $r = $this->row($browser, 'new_5');
            $this->assertSame([false, true, false], [$r['options'], $r['regex'], $r['filter']]);

            foreach (['switch', 'date'] as $type) {
                $this->set($browser, 'new_5', 'select[data-action="toggle-field-options"]', $type);
                $r = $this->row($browser, 'new_5');
                $this->assertSame([false, false, false], [$r['options'], $r['regex'], $r['filter']], $type);
                $this->assertNull($r['help'], 'a Yes/No that is not on the event page needs no note');
            }
            $this->set($browser, 'new_5', 'select[data-action="toggle-field-options"]', 'string');
            $r = $this->row($browser, 'new_5');
            $this->assertSame([false, true, true], [$r['options'], $r['regex'], $r['filter']]);

            // A saved row's type is wired the same way.
            $this->set($browser, 'size', 'select[data-action="toggle-field-options"]', 'string');
            $r = $this->row($browser, 'size');
            $this->assertSame([false, true, true], [$r['options'], $r['regex'], $r['filter']]);

            // More options: this field's rarely used parts, and no other field's.
            $browser->script('document.querySelector(".event-custom-field-item[data-field-key=\"new_5\"] [data-action=\"toggle-field-more\"]").click();');
            $this->assertSame([false], $this->row($browser, 'new_5')['more']);
            $this->assertSame('true', $this->row($browser, 'new_5')['expanded']);
            $this->assertSame([true], $this->row($browser, 'gear')['more']);
            $browser->script('document.querySelector(".event-custom-field-item[data-field-key=\"new_5\"] [data-action=\"toggle-field-more\"]").click();');
            $this->assertSame([true], $this->row($browser, 'new_5')['more']);
            $this->assertSame('false', $this->row($browser, 'new_5')['expanded']);

            // A preset fills the pattern; the tester says nothing until there is a sample.
            $email = CustomFieldUtils::regexPresets()[__('messages.field_regex_preset_email')];
            $this->set($browser, 'new_5', '[data-action="custom-field-regex-preset"]', $email);
            $this->assertSame($email, $this->js($browser, 'document.querySelector("[name=\"event_custom_fields[new_5][regex]\"]").value'));
            $base = 'event-field-regex-result text-xs whitespace-nowrap';
            $this->assertSame(['', $base], $this->row($browser, 'new_5')['result']);

            $this->set($browser, 'new_5', '.event-field-regex-test', 'ana@example.com');
            $this->assertSame(['✓ '.__('messages.field_regex_matches'), $base.' text-green-600 dark:text-green-400'], $this->row($browser, 'new_5')['result']);
            $this->set($browser, 'new_5', '.event-field-regex-test', 'ana@example');
            $this->assertSame(['✗ '.__('messages.field_regex_does_not_match'), $base.' text-red-600 dark:text-red-400'], $this->row($browser, 'new_5')['result']);
            // Anchored as the server anchors it: a match inside the sample is not a match.
            $this->set($browser, 'new_5', '.event-field-regex-input', '[0-9]+');
            $this->set($browser, 'new_5', '.event-field-regex-test', 'a12');
            $this->assertSame('✗ '.__('messages.field_regex_does_not_match'), $this->row($browser, 'new_5')['result'][0]);
            $this->set($browser, 'new_5', '.event-field-regex-test', '12');
            $this->assertSame('✓ '.__('messages.field_regex_matches'), $this->row($browser, 'new_5')['result'][0]);
            $this->set($browser, 'new_5', '.event-field-regex-input', '  [0-9]+  ');
            $this->assertSame('✓ '.__('messages.field_regex_matches'), $this->row($browser, 'new_5')['result'][0], 'the pattern is read trimmed');
            $this->set($browser, 'new_5', '.event-field-regex-input', '(');
            $this->assertSame([__('messages.field_regex_invalid'), $base.' text-red-600 dark:text-red-400'], $this->row($browser, 'new_5')['result']);
            $this->set($browser, 'new_5', '.event-field-regex-input', '');
            $this->assertSame(['', $base], $this->row($browser, 'new_5')['result']);
            $this->set($browser, 'new_5', '.event-field-regex-input', '[0-9]+');
            $this->set($browser, 'new_5', '.event-field-regex-test', '');
            $this->assertSame(['', $base], $this->row($browser, 'new_5')['result']);
            // Unicode: the u flag.
            $this->set($browser, 'new_5', '.event-field-regex-input', '\p{L}+');
            $this->set($browser, 'new_5', '.event-field-regex-test', 'Café');
            $this->assertSame('✓ '.__('messages.field_regex_matches'), $this->row($browser, 'new_5')['result'][0]);

            // A preset chosen beside a sample is tried on it at once.
            $this->set($browser, 'new_5', '[data-action="custom-field-regex-preset"]', '[0-9]+');
            $this->assertSame('✗ '.__('messages.field_regex_does_not_match'), $this->row($browser, 'new_5')['result'][0]);

            // The empty preset leaves the pattern alone; a saved row's preset list is the server's.
            $this->set($browser, 'new_5', '[data-action="custom-field-regex-preset"]', '');
            $this->assertSame('[0-9]+', $this->js($browser, 'document.querySelector("[name=\"event_custom_fields[new_5][regex]\"]").value'));
            $this->set($browser, 'gear', '[data-action="custom-field-regex-preset"]', '[0-9]+');
            $this->assertSame('[0-9]+', $this->js($browser, 'document.querySelector("[name=\"event_custom_fields[gear][regex]\"]").value'));
            $this->set($browser, 'gear', '.event-field-regex-test', '7');
            $this->assertSame('✓ '.__('messages.field_regex_matches'), $this->row($browser, 'gear')['result'][0]);
        });
    }

    public function test_the_notes_follow_the_switches(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->add($browser);
            $help = fn () => $this->row($browser, 'new_5')['help'];

            $this->set($browser, 'new_5', '[data-action="custom-field-on-event-toggle"]', '1');
            $this->assertSame(__('messages.field_request_answer_public_note'), $help(), 'free text a stranger types, printed once accepted');
            $this->set($browser, 'new_5', '[data-action="custom-field-on-request-toggle"]', '0');
            $this->assertNull($help());
            $this->set($browser, 'new_5', '[data-action="custom-field-on-request-toggle"]', '1');
            $this->set($browser, 'new_5', '[data-action="custom-field-filter-toggle"]', '1');
            $this->assertSame(__('messages.field_show_as_filter_help').' '.__('messages.field_request_answer_public_note'), $help());

            // A box the owner clicked is theirs: the type no longer moves it.
            $this->set($browser, 'new_5', 'select[data-action="toggle-field-options"]', 'dropdown');
            $this->assertTrue($this->js($browser, 'document.getElementById("event_field_filter_new_5").checked'));
            $this->set($browser, 'new_5', '[data-action="custom-field-filter-toggle"]', '0');
            $this->set($browser, 'new_5', 'select[data-action="toggle-field-options"]', 'multiselect');
            $this->assertFalse($this->js($browser, 'document.getElementById("event_field_filter_new_5").checked'));
            $this->assertNull($help(), 'a list needs no note');

            $this->set($browser, 'new_5', 'select[data-action="toggle-field-options"]', 'switch');
            $this->assertSame(__('messages.field_show_on_event_switch_note'), $help());
            $this->set($browser, 'new_5', 'select[data-action="toggle-field-options"]', 'multiline_string');
            $this->assertSame(__('messages.field_request_answer_public_note'), $help());

            $this->set($browser, 'new_5', '[data-action="custom-field-private-toggle"]', '1');
            $r = $this->row($browser, 'new_5');
            $this->assertSame(__('messages.field_filter_private_note'), $r['help']);
            $this->assertTrue($r['filterDim']);
            $this->assertTrue($r['onEventDim']);
            $this->set($browser, 'new_5', '[data-action="custom-field-private-toggle"]', '0');
            $r = $this->row($browser, 'new_5');
            $this->assertFalse($r['filterDim']);
            $this->assertFalse($r['onEventDim']);
            $this->set($browser, 'new_5', '[data-action="custom-field-on-event-toggle"]', '0');
            $this->assertNull($help());

            // The saved private field: unticked, its note goes and its boxes light up.
            $this->set($browser, 'gear', '[data-action="custom-field-private-toggle"]', '0');
            $gear = $this->row($browser, 'gear');
            $this->assertNull($gear['help']);
            $this->assertFalse($gear['filterDim']);
        });
    }

    public function test_the_requests_pointer_opens_the_custom_fields(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, 'engagement-tab-requests');
            $this->assertTrue($this->js($browser, 'document.getElementById("customize-tab-custom-fields").hidden'));
            $browser->script('window.scrollTo(0, 0); document.querySelector("[data-action=\"goto-custom-fields\"]").click();');
            $browser->pause(900);
            $this->assertTrue($this->js($browser, 'document.getElementById("section-subschedules").offsetParent !== null'));
            $this->assertFalse($this->js($browser, 'document.getElementById("section-engagement").offsetParent !== null'));
            $this->assertFalse($this->js($browser, 'document.getElementById("customize-tab-custom-fields").hidden'));
            // Brought into view: the page, at its top before the press, moved down to the row.
            $this->assertGreaterThan(100, $this->js($browser, 'window.scrollY'), 'scrolled to the row');
            $this->assertTrue($this->js($browser, '(function () { var r = document.getElementById("event-custom-fields-container").getBoundingClientRect(); return r.top < window.innerHeight && r.bottom > 0; })()'), 'brought into view');
        });
    }

    public function test_a_field_dragged_into_place_is_numbered_and_what_is_typed_is_saved(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);

            // The field with no number is dropped first: Sortable calls its onEnd, which numbers it.
            $this->assertTrue($this->js($browser, 'typeof Sortable !== "undefined" && !! Sortable.get(document.getElementById("event-custom-fields-container"))'));
            $this->assertSame(['.custom-field-drag-handle', 150, 'opacity-50'], $this->js($browser, '(function () { var o = Sortable.get(document.getElementById("event-custom-fields-container")).options; return [o.handle, o.animation, o.ghostClass]; })()'));
            $browser->script('
                var c = document.getElementById("event-custom-fields-container");
                var legacy = c.querySelector("[data-field-key=\"new_4\"]");
                c.insertBefore(legacy, c.firstElementChild);
                Sortable.get(c).options.onEnd({});
            ');
            $s = $this->state($browser);
            $this->assertSame(['new_4', 'gear', 'size'], $s['keys']);
            $this->assertSame(['2', '1', '3'], $s['indices']);
            $this->assertSame(['2', '1', '3'], $s['posted']);

            $this->add($browser);
            $this->set($browser, 'new_5', 'input[name$="[name]"]', 'Shoe size');
            $this->set($browser, 'new_5', 'select[data-action="toggle-field-options"]', 'dropdown');
            $this->set($browser, 'new_5', 'input[name$="[options]"]', 'S, M');
            $this->set($browser, 'new_5', 'input[name$="[required]"]', '1');
            $this->set($browser, 'new_5', '[data-action="custom-field-on-event-toggle"]', '1');
            $this->set($browser, 'new_5', 'textarea', 'The size, if any');
            $this->save($browser);
        });

        $fields = $this->venue->fresh()->event_custom_fields;
        $this->assertSame(['new_4', 'gear', 'size', 'new_5'], array_keys($fields));
        // The posted number is kept as it was posted (a string): what matters is which.
        $this->assertEquals(2, $fields['new_4']['index']);
        $this->assertEquals(1, $fields['gear']['index']);
        $this->assertEquals(3, $fields['size']['index']);
        $this->assertEquals(['name' => 'Shoe size', 'type' => 'dropdown', 'required' => true, 'private' => false, 'show_on_request' => true, 'show_on_event' => true, 'filter' => true, 'regex' => '', 'regex_hint' => '', 'options' => 'S,M', 'ai_prompt' => 'The size, if any', 'index' => 4], $fields['new_5']);
    }

    public function test_a_field_on_a_schedule_in_another_language_has_its_second_name(): void
    {
        $this->venue->forceFill(['language_code' => 'es', 'translation_language_code' => 'en'])->save();

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->add($browser);
            $r = $this->row($browser, 'new_5');
            $this->assertSame([true, true], $r['more']);
            $this->assertSame(['input', 'text', 'event_custom_fields[new_5][name_en]', null, '', false, __('messages.auto_translated_placeholder'), null], $r['inputs'][2]);
            $this->assertSame($this->js($browser, 'document.querySelector(".event-custom-field-item[data-field-key=\"gear\"] .sched-field-more label").textContent.trim()'), $r['labels'][2][0]);
            $browser->script('document.querySelector(".event-custom-field-item[data-field-key=\"new_5\"] [data-action=\"toggle-field-more\"]").click();');
            $this->assertSame([false, false], $this->row($browser, 'new_5')['more']);
        });
    }

    /**
     * The form posts a field's number as text and the save keeps it as posted, so on a schedule saved
     * from the form a field added was shown {custom_1}, whichever field held it, and saved under
     * another number; and a field removed did not give its number back.
     */
    public function test_a_field_added_after_a_save_takes_a_free_number(): void
    {
        $this->venue->forceFill(['event_custom_fields' => [
            'gear' => ['name' => 'Gear', 'type' => 'string', 'index' => '1'],
            'size' => ['name' => 'Size', 'type' => 'dropdown', 'options' => 'S,M,L', 'index' => '3'],
        ]])->save();

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->add($browser);
            $this->assertSame(['1', '3', '2'], $this->state($browser)['indices']);
            $this->assertSame('→ {custom_2}', $this->row($browser, 'new_0')['variable']);

            $this->remove($browser, 'size');
            $this->add($browser);
            $this->assertSame(['1', '2', '3'], $this->state($browser)['indices']);
            $this->assertSame('→ {custom_3}', $this->row($browser, 'new_1')['variable']);
        });
    }

    /** A field numbered by a drop holds its number: the next field added does not take it too. */
    public function test_a_field_added_after_a_drop_takes_a_free_number(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->script('
                var c = document.getElementById("event-custom-fields-container");
                c.insertBefore(c.querySelector("[data-field-key=\"new_4\"]"), c.firstElementChild);
                Sortable.get(c).options.onEnd({});
            ');
            $this->add($browser);
            $this->assertSame(['2', '1', '3', '4'], $this->state($browser)['indices']);
            $this->assertSame('→ {custom_4}', $this->row($browser, 'new_5')['variable']);
        });
    }

    /**
     * A save the server refuses for another field brings the fields back as they were typed: the row
     * drew what was stored, so a field added was gone, a field changed was back and a field removed
     * was there again, and the next save stored that.
     */
    public function test_a_refused_save_brings_the_fields_back_as_typed(): void
    {
        $other = new Role;
        $other->forceFill([
            'subdomain' => 'takenfields', 'user_id' => $this->owner->id, 'type' => 'talent', 'name' => 'Taken',
            'email' => 'takenfields@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
        ])->save();

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->add($browser);
            $this->set($browser, 'new_5', 'input[name$="[name]"]', 'Shoe size');
            $this->set($browser, 'new_5', 'select[data-action="toggle-field-options"]', 'dropdown');
            $this->set($browser, 'new_5', 'input[name$="[options]"]', 'S, M');
            $this->set($browser, 'gear', 'input[name$="[name]"]', 'Kit');
            $this->set($browser, 'gear', '[data-action="custom-field-private-toggle"]', '0');
            $this->set($browser, 'size', '[data-action="custom-field-filter-toggle"]', '0');
            $this->remove($browser, 'new_4');
            $browser->script('window.toggleSubdomainEdit(); var s = document.getElementById("new_subdomain"); s.value = "takenfields"; s.dispatchEvent(new Event("input", { bubbles: true }));');
            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitUntil('document.readyState === "complete" && window.FormKit !== undefined && window.FormKit.isArmed() && document.querySelector("ul.text-red-600, ul.text-red-400") !== null', 30)->pause(300);

            $s = $this->state($browser);
            $this->assertSame(['gear', 'size', 'new_5'], $s['keys'], 'the field added is back and the one removed is not');
            $this->assertSame(['1', '3', '2'], $s['indices']);
            $this->assertSame('Kit', $this->js($browser, 'document.querySelector("[name=\"event_custom_fields[gear][name]\"]").value'));
            $gear = $this->row($browser, 'gear');
            $this->assertFalse($this->js($browser, 'document.getElementById("event_field_private_gear").checked'));
            $this->assertNull($gear['help']);
            $this->assertFalse($this->js($browser, 'document.getElementById("event_field_filter_size").checked'));
            $new = $this->row($browser, 'new_5');
            $this->assertSame('Shoe size', $new['inputs'][0][4]);
            $this->assertSame('dropdown', $new['inputs'][1][4]);
            $this->assertTrue($new['options']);
            $this->assertSame('→ {custom_2}', $new['variable']);

            // A field added now takes the next key and a free number.
            $this->add($browser);
            $s = $this->state($browser);
            $this->assertSame('new_6', end($s['keys']));
            $this->assertSame('4', end($s['indices']));
            $this->remove($browser, 'new_6');

            $browser->script('var s = document.getElementById("new_subdomain"); s.value = "fieldsvenue"; s.dispatchEvent(new Event("input", { bubbles: true }));');
            $this->save($browser);
        });

        $fields = $this->venue->fresh()->event_custom_fields;
        $this->assertSame(['gear', 'size', 'new_5'], array_keys($fields));
        $this->assertSame('Kit', $fields['gear']['name']);
        $this->assertFalse($fields['gear']['private']);
        $this->assertFalse($fields['size']['filter']);
        $this->assertSame(['Shoe size', 'dropdown', 'S,M'], [$fields['new_5']['name'], $fields['new_5']['type'], $fields['new_5']['options']]);
        $this->assertEquals(2, $fields['new_5']['index']);
    }
}
