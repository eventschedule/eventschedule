<?php

namespace Tests\Browser;

use App\Models\Role;
use App\Models\TranslationGlossaryEntry;
use App\Models\User;
use App\Services\Translation\TranslationGlossary;
use App\Services\Translation\TranslationTargets;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The schedule form's translation switch and its glossary (Details), as an owner uses them: turning
 * translation off asks first when the schedule had it on, and hides the language and the glossary
 * row; turning it on again chooses a language the schedule is not written in; the "Translate into"
 * picker never offers the language the schedule is written in; the glossary's second column is named
 * after the language chosen, before Save too; the hint under the switch opens the glossary; terms are
 * added, removed and saved, and the save bar says what Save will translate again.
 */
class ScheduleTranslationJourneyTest extends DuskTestCase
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
            'subdomain' => 'wordsvenue', 'user_id' => $this->owner->id, 'type' => 'venue', 'name' => 'Words Venue',
            'email' => 'wordsvenue@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'),
            'address1' => '1 Main Street', 'city' => 'Springfield', 'country_code' => 'us',
            'language_code' => 'en', 'translation_language_code' => 'en',
        ])->save();
        $venue->users()->attach($this->owner->id, ['level' => 'owner']);
        $this->venue = $venue->fresh();
    }

    private function translated(string $code): void
    {
        $this->venue->forceFill(['translation_language_code' => $code])->save();
    }

    private function open(Browser $browser, string $hash = 'section-details'): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/wordsvenue/edit?visit='.uniqid().'#'.$hash)
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->pause(150);
        // Every question and every line Save is told is written down; a question is answered as told.
        $browser->script('
            window.__asked = []; window.__answer = true; window.__says = [];
            window.confirm = function (message) { window.__asked.push(message); return window.__answer; };
            document.addEventListener("formkit:says", function (e) { window.__says.push(e.detail.key + "=" + e.detail.text); });
        ');
    }

    private function js(Browser $browser, string $expression)
    {
        return $browser->script('return '.$expression.';')[0];
    }

    private function press(Browser $browser, string $selector): void
    {
        $browser->script('document.querySelector('.json_encode($selector).').click();');
        $browser->pause(150);
    }

    private function choose(Browser $browser, string $selector, string $value): void
    {
        $browser->script('var el = document.querySelector('.json_encode($selector).'); el.value = '.json_encode($value).'; el.dispatchEvent(new Event("change", { bubbles: true }));');
        $browser->pause(100);
    }

    private function type(Browser $browser, string $selector, string $value): void
    {
        $browser->script('var el = document.querySelector('.json_encode($selector).'); el.value = '.json_encode($value).'; el.dispatchEvent(new Event("input", { bubbles: true }));');
        $browser->pause(100);
    }

    /** What the switch, the language, the picker and the glossary row show. */
    private function state(Browser $browser): array
    {
        return $this->js($browser, '(function () {
            var target = document.getElementById("translation_language_code");
            var row = document.querySelector("button[data-row-group=\"details\"][data-tab=\"glossary\"]");
            return {
                on: document.getElementById("translation_enabled").checked,
                language: ! document.getElementById("translation-language-wrapper").classList.contains("hidden"),
                target: target.value,
                offered: Array.from(target.options).filter(function (o) { return ! o.disabled && ! o.hidden && o.value; }).map(function (o) { return o.value; }),
                closed: Array.from(target.options).filter(function (o) { return o.disabled && o.hidden; }).map(function (o) { return o.value; }),
                row: ! row.hidden,
                pane: ! document.getElementById("details-tab-glossary").hidden,
                expanded: row.getAttribute("aria-expanded"),
                asked: window.__asked.slice(),
            };
        })()');
    }

    private function glossaryNames(Browser $browser): array
    {
        return $this->js($browser, '(function () {
            var template = document.getElementById("glossary-row-template").content;
            return {
                head: document.querySelector("[data-glossary-language]").textContent.trim(),
                rows: Array.from(document.querySelectorAll("#glossary-items [name$=\"[translation]\"]")).map(function (i) { return i.getAttribute("aria-label"); }),
                template: template.querySelector("[data-glossary-field=\"translation\"]").getAttribute("aria-label"),
            };
        })()');
    }

    private function save(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
        $browser->waitForLocation('/wordsvenue/schedule', 30);
    }

    public function test_turning_translation_off_asks_first_and_hides_the_glossary(): void
    {
        $this->translated('es');
        $warning = __('messages.translation_disable_warning');

        $this->browse(function (Browser $browser) use ($warning) {
            $this->open($browser, 'details-tab-glossary');
            $state = $this->state($browser);
            $this->assertTrue($state['on'] && $state['language'] && $state['row'] && $state['pane'], 'on, with its language and its glossary open');
            $this->assertSame('es', $state['target']);
            $this->assertSame(['en'], $state['closed'], 'the language it is written in is not offered');

            // Turning it off asks first; said no, nothing changes.
            $browser->script('window.__answer = false;');
            $this->press($browser, '#translation_enabled');
            $state = $this->state($browser);
            $this->assertSame([$warning], $state['asked']);
            $this->assertTrue($state['on'] && $state['language'] && $state['row'] && $state['pane'], 'said no: still on, nothing hidden');
            $this->assertSame('true', $state['expanded']);

            // Said yes: off, the language and the glossary row are put away, the row closed.
            $browser->script('window.__answer = true;');
            $this->press($browser, '#translation_enabled');
            $state = $this->state($browser);
            $this->assertSame([$warning, $warning], $state['asked']);
            $this->assertFalse($state['on']);
            $this->assertFalse($state['language'], 'the language is put away');
            $this->assertFalse($state['row'], 'the glossary row is put away');
            $this->assertFalse($state['pane'], 'and closed');
            $this->assertSame('false', $state['expanded']);

            // On again: nothing asked, the language and the row are back (closed), the choice kept.
            $this->press($browser, '#translation_enabled');
            $state = $this->state($browser);
            $this->assertCount(2, $state['asked'], 'turning it on asks nothing');
            $this->assertTrue($state['on'] && $state['language'] && $state['row']);
            $this->assertFalse($state['pane']);
            $this->assertSame('es', $state['target']);

            // Off again asks again (it was on when the page opened), and is saved off.
            $this->press($browser, '#translation_enabled');
            $this->assertCount(3, $this->state($browser)['asked']);
            $this->save($browser);
        });

        $this->assertNotSame('es', $this->venue->fresh()->translation_language_code, 'saved off');
    }

    public function test_turning_it_on_chooses_a_language_the_schedule_is_not_written_in(): void
    {
        // A schedule in Mexico is offered Spanish first.
        $this->venue->forceFill(['country_code' => 'mx'])->save();
        $suggested = TranslationTargets::suggest($this->venue->fresh());
        $this->assertSame('es', $suggested);
        $names = TranslationTargets::options();

        $this->browse(function (Browser $browser) use ($names) {
            $this->open($browser);
            $state = $this->state($browser);
            $this->assertFalse($state['on'] || $state['language'] || $state['row'], 'off: no language, no glossary row');
            $this->assertSame('es', $state['target'], 'the suggestion is chosen beforehand');

            // On: nothing asked (it was off when the page opened); the suggestion stays.
            $this->press($browser, '#translation_enabled');
            $state = $this->state($browser);
            $this->assertSame([], $state['asked']);
            $this->assertTrue($state['on'] && $state['language'] && $state['row']);
            $this->assertSame('es', $state['target']);

            // Off again asks nothing either.
            $this->press($browser, '#translation_enabled');
            $this->assertSame([], $this->state($browser)['asked']);
            $this->assertFalse($this->state($browser)['language']);

            // Written in Spanish: Spanish is no longer offered and the choice goes back to "Choose a
            // language" (the suggestion is the language it is now written in), never to the first.
            $this->choose($browser, '#language_code', 'es');
            $state = $this->state($browser);
            $this->assertSame(['es'], $state['closed']);
            $this->assertContains('en', $state['offered']);
            $this->assertSame('', $state['target']);

            // On, with no language chosen: none is chosen for it.
            $this->press($browser, '#translation_enabled');
            $this->assertSame('', $this->state($browser)['target']);

            // French chosen, then the schedule written in French: back to the suggestion.
            $this->choose($browser, '#translation_language_code', 'fr');
            $this->assertSame('fr', $this->state($browser)['target']);
            $this->choose($browser, '#language_code', 'fr');
            $state = $this->state($browser);
            $this->assertSame(['fr'], $state['closed']);
            $this->assertSame('es', $state['target'], 'back to the suggestion');
            $this->assertSame($names['es'], $this->glossaryNames($browser)['head'], 'the glossary heard the change');

            // A choice that is still offered is kept when the written language changes.
            $this->choose($browser, '#translation_language_code', 'de');
            $this->choose($browser, '#language_code', 'en');
            $state = $this->state($browser);
            $this->assertSame(['en'], $state['closed']);
            $this->assertSame('de', $state['target']);

            // Turned on over a choice that is not offered (the language it is written in): the suggestion.
            $this->press($browser, '#translation_enabled');
            $browser->script('document.getElementById("translation_language_code").value = "en";');
            $this->press($browser, '#translation_enabled');
            $this->assertSame('es', $this->state($browser)['target'], 'a choice not offered goes back to the suggestion');

            // Written in Italian: the Spanish chosen is kept.
            $this->choose($browser, '#language_code', 'it');
            $state = $this->state($browser);
            $this->assertSame(['it'], $state['closed']);
            $this->assertSame('es', $state['target']);
            $this->save($browser);
        });

        $this->assertSame('it', $this->venue->fresh()->language_code);
        $this->assertSame('es', $this->venue->fresh()->translation_language_code);
    }

    public function test_the_glossary_names_the_chosen_language_and_its_hint_opens_it(): void
    {
        $this->translated('es');
        TranslationGlossaryEntry::create(['role_id' => $this->venue->id, 'term' => 'Main Hall', 'translation' => 'Sala Principal', 'position' => 0]);
        $names = TranslationTargets::options();
        $label = fn ($code) => __('messages.glossary_translation_into', ['language' => $names[$code]]);

        $this->browse(function (Browser $browser) use ($names, $label) {
            $this->open($browser);
            $this->assertSame(['head' => $names['es'], 'rows' => [$label('es')], 'template' => $label('es')], $this->glossaryNames($browser));

            // The hint under the switch opens the glossary and brings its row into view, without
            // following its link.
            $this->assertFalse($this->state($browser)['pane']);
            $browser->script('window.__scrolled = []; var real = Element.prototype.scrollIntoView; Element.prototype.scrollIntoView = function (o) { window.__scrolled.push((this.getAttribute("data-tab") || this.id) + " " + JSON.stringify(o)); return real.apply(this, arguments); };');
            $hash = $this->js($browser, 'window.location.hash');
            $entries = $this->js($browser, 'window.history.length');
            $this->press($browser, '[data-open-glossary]');
            $browser->pause(300);
            $this->assertTrue($this->state($browser)['pane'], 'the hint opens the glossary');
            $this->assertSame($hash, $this->js($browser, 'window.location.hash'), 'the link is not followed');
            $this->assertSame($entries, $this->js($browser, 'window.history.length'), 'and adds no step to Back');
            $this->assertContains('glossary {"block":"start","behavior":"smooth"}', $this->js($browser, 'window.__scrolled'));

            // Another language chosen: the column, every box and the template are named after it.
            $this->choose($browser, '#translation_language_code', 'fr');
            $this->press($browser, '#add-glossary-term');
            $this->assertSame(['head' => $names['fr'], 'rows' => [$label('fr'), $label('fr')], 'template' => $label('fr')], $this->glossaryNames($browser));

            // "Choose a language" names nothing: the names stay as they were.
            $browser->script('var t = document.getElementById("translation_language_code"); t.value = ""; t.dispatchEvent(new Event("change", { bubbles: true }));');
            $browser->pause(100);
            $this->assertSame($names['fr'], $this->glossaryNames($browser)['head']);
        });
    }

    public function test_a_full_glossary_opens_with_no_add(): void
    {
        $this->translated('es');
        foreach (range(1, TranslationGlossary::MAX_ENTRIES) as $i) {
            TranslationGlossaryEntry::create(['role_id' => $this->venue->id, 'term' => 'Term '.$i, 'translation' => null, 'position' => $i]);
        }

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'details-tab-glossary');
            $this->assertSame(TranslationGlossary::MAX_ENTRIES, $this->js($browser, 'document.querySelectorAll("#glossary-items [data-list-row]").length'));
            $this->assertTrue($this->js($browser, 'document.getElementById("add-glossary-term").hidden'), 'full: no Add');
            $browser->script('document.querySelector("#glossary-items [data-list-row] [data-action=\\"remove-glossary-term\\"]").click();');
            $browser->pause(150);
            $this->assertFalse($this->js($browser, 'document.getElementById("add-glossary-term").hidden'), 'room for one');
        });
    }

    public function test_glossary_terms_are_added_removed_and_saved(): void
    {
        $this->translated('es');
        TranslationGlossaryEntry::create(['role_id' => $this->venue->id, 'term' => 'Main Hall', 'translation' => 'Sala Principal', 'position' => 0]);
        TranslationGlossaryEntry::create(['role_id' => $this->venue->id, 'term' => 'Brand', 'translation' => null, 'position' => 1]);
        $says = __('messages.glossary_says_retranslate');

        $this->browse(function (Browser $browser) use ($says) {
            $this->open($browser, 'details-tab-glossary');
            $rows = fn () => $this->js($browser, 'Array.from(document.querySelectorAll("#glossary-items [data-list-row]")).map(function (r) { return Array.from(r.querySelectorAll("input")).map(function (i) { return i.name + "=" + i.value; }).join(" "); })');
            $this->assertSame(['glossary[0][term]=Main Hall glossary[0][translation]=Sala Principal', 'glossary[1][term]=Brand glossary[1][translation]='], $rows());
            $this->assertSame([], $this->js($browser, 'window.__says'));

            // Added: a new row after the stored ones, named after them, its first box focused.
            $this->press($browser, '#add-glossary-term');
            $this->assertSame('glossary[2][term]= glossary[2][translation]=', $rows()[2]);
            $this->assertSame('glossary[2][term]', $this->js($browser, 'document.activeElement.name'));
            $this->assertSame([], $this->js($browser, 'window.__says'), 'an empty row changes nothing');

            // A term typed: Save will translate again; taken back: it will not.
            $this->type($browser, '[name="glossary[2][term]"]', 'Stage');
            $this->assertSame('glossary='.$says, $this->js($browser, 'window.__says[window.__says.length - 1]'));
            $this->assertStringContainsString($says, $this->js($browser, 'document.getElementById("form-save-bar").innerText'));
            $this->type($browser, '[name="glossary[2][term]"]', '');
            $this->assertSame('glossary=', $this->js($browser, 'window.__says[window.__says.length - 1]'));
            $this->type($browser, '[name="glossary[0][translation]"]', 'Gran Sala');
            $this->assertSame('glossary='.$says, $this->js($browser, 'window.__says[window.__says.length - 1]'));
            $this->type($browser, '[name="glossary[0][translation]"]', 'Sala Principal');
            $this->assertSame('glossary=', $this->js($browser, 'window.__says[window.__says.length - 1]'));
            // Spaces round a term change nothing.
            $this->type($browser, '[name="glossary[0][term]"]', '  Main Hall ');
            $this->assertSame('glossary=', $this->js($browser, 'window.__says[window.__says.length - 1]'), 'spaces are not a change');
            $this->type($browser, '[name="glossary[0][term]"]', 'Main Hall');

            // The list stops at its limit, and a removal makes room again.
            $browser->script('document.getElementById("add-glossary-term").dataset.max = "4";');
            $this->press($browser, '#add-glossary-term');
            $this->assertSame('glossary[3][term]= glossary[3][translation]=', $rows()[3]);
            $this->assertTrue($this->js($browser, 'document.getElementById("add-glossary-term").hidden'), 'at the limit: no Add');
            $this->type($browser, '[name="glossary[3][term]"]', 'Stage');
            $this->type($browser, '[name="glossary[3][translation]"]', 'Escenario');
            $count = count($this->js($browser, 'window.__says'));
            $browser->script('document.querySelectorAll("#glossary-items [data-list-row]")[1].querySelector("[data-action=\"remove-glossary-term\"]").click();');
            $browser->pause(150);
            $this->assertFalse($this->js($browser, 'document.getElementById("add-glossary-term").hidden'), 'room again');
            $this->assertCount($count + 1, $this->js($browser, 'window.__says'), 'a removal is told');
            $this->assertSame('glossary='.$says, $this->js($browser, 'window.__says[window.__says.length - 1]'));
            $this->assertSame(['glossary[0][term]=Main Hall glossary[0][translation]=Sala Principal', 'glossary[2][term]= glossary[2][translation]=', 'glossary[3][term]=Stage glossary[3][translation]=Escenario'], $rows());

            // A row added after a removal does not reuse a name.
            $this->press($browser, '#add-glossary-term');
            $this->assertSame('glossary[4][term]= glossary[4][translation]=', $rows()[3]);
            $this->type($browser, '[name="glossary[4][term]"]', 'Lobby');
            $this->save($browser);
        });

        $saved = TranslationGlossaryEntry::where('role_id', $this->venue->id)->orderBy('position')->get()->map(fn ($e) => [$e->term, $e->translation])->all();
        $this->assertSame([['Main Hall', 'Sala Principal'], ['Stage', 'Escenario'], ['Lobby', null]], $saved);
    }
}
