<?php

namespace Tests\Browser;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The schedule form's Categories row as someone uses it: a category added at the end, drawn with the
 * fields a stored one has and focused; one in use asked about before it goes, one that is not removed
 * at once; Reset putting the twelve back after asking; a second name on a schedule in another language;
 * and what is left, saved. ScheduleCategoriesTest holds the save of a new schedule's first category.
 */
class ScheduleCategoriesJourneyTest extends DuskTestCase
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
            'subdomain' => 'catsquartet', 'user_id' => $this->owner->id, 'type' => 'talent', 'name' => 'Cats Quartet',
            'email' => 'catsquartet@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'),
        ])->save();
        $role->users()->attach($this->owner->id, ['level' => 'owner']);
        $this->talent = $role->fresh();
    }

    private function open(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/catsquartet/edit?visit='.uniqid().'#section-subschedules')
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->pause(100);
        $this->press($browser, 'button.customize-tab[data-tab="categories"]');
        $browser->script('window.__asked = []; window.__answer = true; window.confirm = function (m) { window.__asked.push(m); return window.__answer; };');
    }

    private function press(Browser $browser, string $selector): void
    {
        $browser->script('document.querySelector('.json_encode($selector).').scrollIntoView({ block: "center" });');
        $browser->pause(150)->click($selector)->pause(300);
    }

    private function save(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
        $browser->waitForLocation('/catsquartet/schedule', 30);
    }

    /** Every row as drawn: id, key, custom, name, count, second name, picker. */
    private function rows(Browser $browser): array
    {
        return $browser->script('
            return Array.prototype.map.call(document.querySelectorAll("#event-categories-container > div"), function (row) {
                var id = row.querySelector("input.event-category-id");
                var name = row.querySelector("input.event-category-name");
                var en = row.querySelector("input[name$=\"[name_en]\"]");
                var picker = row.querySelector(".vue-color-picker");
                var remove = row.querySelector("button[data-action=\"remove-event-category\"]");
                return {
                    cls: row.className, listRow: row.hasAttribute("data-list-row"), catId: row.dataset.categoryId, custom: row.dataset.isCustom,
                    id: [id.type, id.name, id.value],
                    name: [name.name, name.value, name.getAttribute("maxlength"), name.dataset.eventsCount, name.getAttribute("aria-label"), name.getAttribute("placeholder"), name.classList.contains("rounded-lg") || name.classList.contains("block")],
                    en: en ? [en.name, en.getAttribute("maxlength"), en.getAttribute("aria-label"), en.getAttribute("placeholder")] : null,
                    line: row.querySelector(".sched-sub-line").className.replace(/\s+/g, " ").trim(),
                    picker: [picker.getAttribute("title"), picker.getAttribute("data-props")],
                    mounted: !! row.querySelector("input[type=hidden][name$=\"[color]\"]"),
                    styled: name.classList.contains("rounded-lg") && name.classList.contains("shadow-sm") && name.classList.contains("w-full"),
                    remove: remove ? [remove.getAttribute("type"), remove.getAttribute("title"), remove.getAttribute("aria-label"), remove.className] : null,
                    focus: document.activeElement === name
                };
            });
        ')[0];
    }

    private function nextId(Browser $browser): int
    {
        return (int) $browser->script('return document.getElementById("event-categories-container").dataset.nextId;')[0];
    }

    public function test_a_category_added_is_drawn_like_a_stored_one_focused_and_saved(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $before = $this->rows($browser);
            $this->assertCount(12, $before);
            $next = $this->nextId($browser);

            $this->press($browser, '#add-event-category-btn');
            $rows = $this->rows($browser);
            $this->assertCount(13, $rows);
            $row = $rows[12];
            $this->assertSame('event-list-row event-category-item', $row['cls']);
            $this->assertTrue($row['listRow']);
            $this->assertSame((string) $next, $row['catId']);
            $this->assertSame('1', $row['custom']);
            $this->assertSame(['hidden', 'event_categories[new_'.$next.'][id]', (string) $next], $row['id']);
            $this->assertSame(['event_categories[new_'.$next.'][name]', '', '80', '0', __('messages.name'), __('messages.name'), true], $row['name']);
            $this->assertNull($row['en'], 'no second name on an English schedule');
            $this->assertSame('sched-sub-line no-second', $row['line']);
            $this->assertSame(__('messages.color'), $row['picker'][0]);
            $this->assertSame(['name' => 'event_categories[new_'.$next.'][color]', 'initialColor' => '', 'colors' => ['#EF4444', '#F97316', '#EAB308', '#84CC16', '#22C55E', '#14B8A6', '#06B6D4', '#0EA5E9', '#3B82F6', '#6366F1', '#A855F7', '#EC4899', '#F43F5E', '#6B7280'], 'clearLabel' => __('messages.clear'), 'label' => __('messages.color'), 'align' => 'end'], json_decode($row['picker'][1], true));
            $this->assertTrue($row['mounted'], 'the colour picker is mounted on the new row');
            $this->assertTrue($row['styled'], 'the name field looks like a stored one');
            $this->assertSame(['button', __('messages.remove'), __('messages.remove'), 'event-icon-btn is-remove'], $row['remove']);
            $this->assertTrue($row['focus']);
            $this->assertSame($next + 1, $this->nextId($browser));

            $this->press($browser, '#add-event-category-btn');
            $this->assertSame('event_categories[new_'.($next + 1).'][name]', $this->rows($browser)[13]['name'][0]);

            $browser->script('var rows = document.querySelectorAll("#event-categories-container > div"); var set = function (row, v) { var i = row.querySelector(".event-category-name"); i.value = v; i.dispatchEvent(new Event("input", { bubbles: true })); }; set(rows[12], "Workshop"); set(rows[13], "Matinee");');
            $browser->script('document.querySelector("input[name=\"event_categories[new_'.$next.'][color]\"]").value = "#22C55E";');
            $this->save($browser);
        });

        $saved = collect($this->talent->fresh()->event_categories);
        $this->assertSame('#22C55E', $saved->firstWhere('name', 'Workshop')['color'] ?? null);
        $this->assertNotNull($saved->firstWhere('name', 'Matinee'));
        $this->assertCount(14, $saved);
    }

    public function test_one_in_use_is_asked_about_and_one_that_is_not_goes_at_once(): void
    {
        $event = new Event;
        $event->forceFill(['user_id' => $this->owner->id, 'creator_role_id' => $this->talent->id, 'name' => 'Night', 'slug' => 'night', 'starts_at' => now()->addMonth()->format('Y-m-d 20:00:00'), 'duration' => 2, 'category_id' => 1])->save();
        $event->roles()->attach($this->talent->id, ['is_accepted' => true]);

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $used = collect($this->rows($browser))->firstWhere('catId', '1');
            $this->assertSame('1', $used['name'][3], 'the row knows its events');
            $name = $used['name'][1];

            $browser->script('window.__answer = false;');
            $this->press($browser, '#event-categories-container > div[data-category-id="1"] [data-action="remove-event-category"]');
            $want = str_replace([':count', ':name'], ['1', $name], __('messages.remove_category_in_use_confirm'));
            $this->assertSame([$want], $browser->script('return window.__asked;')[0]);
            $this->assertCount(12, $this->rows($browser), 'kept when the answer is no');

            $browser->script('window.__answer = true;');
            $this->press($browser, '#event-categories-container > div[data-category-id="1"] [data-action="remove-event-category"]');
            $this->assertCount(11, $this->rows($browser));
            $this->assertNull(collect($this->rows($browser))->firstWhere('catId', '1'));

            // One with no events goes without a question; a click on its row elsewhere does nothing.
            $browser->script('window.__asked = [];');
            $browser->script('document.querySelector("#event-categories-container > div[data-category-id=\"2\"] .event-category-name").click();');
            $this->assertCount(11, $this->rows($browser));
            $this->press($browser, '#event-categories-container > div[data-category-id="2"] [data-action="remove-event-category"]');
            $this->assertSame([], $browser->script('return window.__asked;')[0]);
            $this->assertCount(10, $this->rows($browser));
            $this->save($browser);
        });

        $ids = collect($this->talent->fresh()->event_categories)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertNotContains(1, $ids);
        $this->assertNotContains(2, $ids);
        $this->assertCount(10, $ids);
    }

    public function test_reset_asks_and_puts_the_twelve_back(): void
    {
        $event = new Event;
        $event->forceFill(['user_id' => $this->owner->id, 'creator_role_id' => $this->talent->id, 'name' => 'Night', 'slug' => 'night', 'starts_at' => now()->addMonth()->format('Y-m-d 20:00:00'), 'duration' => 2, 'category_id' => 3])->save();
        $event->roles()->attach($this->talent->id, ['is_accepted' => true]);

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $defaults = array_map(fn ($r) => [$r['catId'], $r['name'][1]], $this->rows($browser));
            $next = $this->nextId($browser);
            $this->press($browser, '#add-event-category-btn');
            $browser->script('var rows = document.querySelectorAll("#event-categories-container > div"); rows[rows.length - 1].querySelector(".event-category-name").value = "Workshop"; rows[0].querySelector(".event-category-name").value = "Renamed"; rows[1].remove();');

            $browser->script('window.__answer = false;');
            $this->press($browser, '#reset-event-categories-btn');
            $this->assertSame([__('messages.reset_categories_confirm')], $browser->script('return window.__asked;')[0]);
            $this->assertCount(12, $this->rows($browser), 'nothing changes when the answer is no');
            $this->assertSame('Renamed', $this->rows($browser)[0]['name'][1]);

            $browser->script('window.__answer = true;');
            $this->press($browser, '#reset-event-categories-btn');
            $rows = $this->rows($browser);
            $this->assertSame($defaults, array_map(fn ($r) => [$r['catId'], $r['name'][1]], $rows), 'the twelve, in order, by their own names');
            foreach ($rows as $row) {
                $this->assertSame('0', $row['custom']);
                $this->assertSame('event_categories[d_'.$row['catId'].'][name]', $row['name'][0]);
                $this->assertSame(['hidden', 'event_categories[d_'.$row['catId'].'][id]', $row['catId']], $row['id']);
                $this->assertSame($row['catId'] === '3' ? '1' : '0', $row['name'][3], 'the count stays, so the question does too');
                $this->assertTrue($row['mounted']);
            }
            $this->assertSame($next + 1, $this->nextId($browser), 'the next id is not wound back');

            // After a reset, the in-use row still asks.
            $browser->script('window.__asked = []; window.__answer = false;');
            $this->press($browser, '#event-categories-container > div[data-category-id="3"] [data-action="remove-event-category"]');
            $this->assertCount(1, $browser->script('return window.__asked;')[0]);
            $this->save($browser);
        });

        $saved = collect($this->talent->fresh()->event_categories);
        $this->assertCount(12, $saved);
        $this->assertNull($saved->firstWhere('name', 'Workshop'));
        $this->assertNull($saved->firstWhere('name', 'Renamed'));
    }

    public function test_a_schedule_in_another_language_asks_each_row_for_its_second_name(): void
    {
        $this->talent->forceFill(['language_code' => 'es', 'translation_language_code' => 'en'])->save();

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->press($browser, '#add-event-category-btn');
            $rows = $this->rows($browser);
            $row = $rows[12];
            $label = __('messages.name').' ('.__('messages.english').')';
            $this->assertSame([preg_replace('/\[name\]$/', '[name_en]', $row['name'][0]), '80', $label, $label], $row['en']);
            $this->assertSame('sched-sub-line', $row['line']);
            $browser->script('window.__answer = true;');
            $this->press($browser, '#reset-event-categories-btn');
            $this->assertNotNull($this->rows($browser)[0]['en'], 'reset rows have it too');

            $this->press($browser, '#add-event-category-btn');
            $browser->script('var rows = document.querySelectorAll("#event-categories-container > div"); var r = rows[rows.length - 1]; r.querySelector(".event-category-name").value = "Taller"; r.querySelector("input[name$=\"[name_en]\"]").value = "Workshop";');
            $this->save($browser);
        });

        $this->assertSame('Workshop', collect($this->talent->fresh()->event_categories)->firstWhere('name', 'Taller')['name_en'] ?? null);
    }

    /** A name with markup in it is drawn as text by a reset, not as markup. */
    public function test_names_are_drawn_as_text(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->script('var c = document.getElementById("event-categories-container"); var d = JSON.parse(c.dataset.defaultCategories); d[0].name = "<b id=\"cat-inject\">X</b> & \"Y\""; c.dataset.defaultCategories = JSON.stringify(d); window.__answer = true;');
            $this->press($browser, '#reset-event-categories-btn');
            $this->assertFalse($browser->script('return !! document.getElementById("cat-inject");')[0]);
            $this->assertSame('<b id="cat-inject">X</b> & "Y"', $this->rows($browser)[0]['name'][1]);
        });
    }

    /** A schedule with categories of its own counts on from the last one the server gave out. */
    public function test_a_new_category_takes_the_next_id_after_the_schedules_own(): void
    {
        $this->talent->forceFill(['event_categories' => [
            ['id' => 1, 'name' => 'Art & Culture'],
            ['id' => 100, 'name' => 'Jazz'],
            ['id' => 101, 'name' => 'Blues'],
        ]])->save();

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->assertSame(102, $this->nextId($browser));
            $this->press($browser, '#add-event-category-btn');
            $rows = $this->rows($browser);
            $this->assertSame('102', end($rows)['catId']);
            $this->assertSame(['hidden', 'event_categories[new_102][id]', '102'], end($rows)['id']);
            $this->assertSame(['1', '101', '100'], array_column(array_slice($rows, 0, 3), 'catId'), 'stored ones in the alphabet');
        });
    }

    /**
     * A save the server refuses for another field brings the categories back as they were typed: the
     * row drew what was stored, so one added was gone, one renamed had its old name and one removed was
     * back, and the next save stored that.
     */
    public function test_a_refused_save_brings_the_categories_back_as_typed(): void
    {
        $other = new Role;
        $other->forceFill([
            'subdomain' => 'takencats', 'user_id' => $this->owner->id, 'type' => 'talent', 'name' => 'Taken',
            'email' => 'takencats@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
        ])->save();

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $next = $this->nextId($browser);
            $this->press($browser, '#add-event-category-btn');
            $browser->script('var rows = document.querySelectorAll("#event-categories-container > div"); rows[rows.length - 1].querySelector(".event-category-name").value = "Workshop"; document.querySelector("#event-categories-container > div[data-category-id=\"2\"] .event-category-name").value = "Renamed"; document.querySelector("#event-categories-container > div[data-category-id=\"3\"]").remove();');
            $browser->script('window.toggleSubdomainEdit(); var s = document.getElementById("new_subdomain"); s.value = "takencats"; s.dispatchEvent(new Event("input", { bubbles: true }));');
            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitUntil('document.readyState === "complete" && window.FormKit !== undefined && window.FormKit.isArmed() && document.querySelector("ul.text-red-600, ul.text-red-400") !== null', 30)->pause(300);

            $rows = collect($this->rows($browser));
            $this->assertCount(12, $rows, 'eleven of the twelve and the one added');
            $this->assertNull($rows->firstWhere('catId', '3'), 'the one removed stays removed');
            $this->assertSame('Renamed', $rows->firstWhere('catId', '2')['name'][1]);
            $added = $rows->firstWhere('catId', (string) $next);
            $this->assertNotNull($added, 'the one added is back');
            $this->assertSame('Workshop', $added['name'][1]);
            $this->assertSame('1', $added['custom']);
            $this->assertGreaterThan($next, $this->nextId($browser), 'and the next one added gets an id of its own');

            $browser->script('var s = document.getElementById("new_subdomain"); s.value = "catsquartet"; s.dispatchEvent(new Event("input", { bubbles: true }));');
            $this->save($browser);
        });

        $saved = collect($this->talent->fresh()->event_categories);
        $this->assertSame('Renamed', $saved->firstWhere('id', 2)['name'] ?? null);
        $this->assertNotNull($saved->firstWhere('name', 'Workshop'));
        $this->assertNull($saved->firstWhere('id', 3));
    }
}
