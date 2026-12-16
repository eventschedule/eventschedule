<?php

namespace Tests\Browser;

use App\Models\Group;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The schedule form's Sub-schedules row as someone uses it: a row added by its button, drawn
 * with the fields a stored row has, focused and saved with its colour; the second name where the
 * schedule is in another language; and a stored row's address, copied and edited in place.
 *
 * ScheduleFormJourneyTest holds what the list does with the rest of the form (the bar that names a
 * removal, the keys after a removal and after a refused save).
 */
class ScheduleSubSchedulesJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private User $owner;

    private Role $talent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $role = new Role;
        $role->subdomain = 'subrowsquartet';
        $role->user_id = $this->owner->id;
        $role->type = 'talent';
        $role->name = 'Sub Rows Quartet';
        $role->email = 'subrowsquartet@gmail.com';
        $role->timezone = 'America/New_York';
        $role->email_verified_at = now();
        $role->plan_type = 'enterprise';
        $role->plan_expires = now()->addYear()->format('Y-m-d');
        $role->save();
        $role->users()->attach($this->owner->id, ['level' => 'owner']);
        $this->talent = $role->fresh();

        foreach (['Main stage', 'Late shows'] as $name) {
            $group = new Group;
            $group->role_id = $this->talent->id;
            $group->name = $name;
            $group->slug = Str::slug($name);
            $group->save();
        }
    }

    private function open(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/subrowsquartet/edit?visit='.uniqid().'#section-subschedules')
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->pause(100);
        $this->press($browser, 'button.customize-tab[data-tab="subschedules"]');
    }

    private function press(Browser $browser, string $selector): void
    {
        $browser->script('document.querySelector('.json_encode($selector).').scrollIntoView({ block: "center" });');
        $browser->pause(150)->click($selector)->pause(200);
    }

    private function type(Browser $browser, string $selector, string $value): void
    {
        $browser->script('var el = document.querySelector('.json_encode($selector).'); el.value = '.json_encode($value).'; el.dispatchEvent(new Event("input", { bubbles: true }));');
        $browser->pause(150);
    }

    private function save(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
        $browser->waitForLocation('/subrowsquartet/schedule', 30);
    }

    /** What a row the button added is made of, read off the page. */
    private function row(Browser $browser, int $index): array
    {
        return $browser->script('
            var row = document.querySelectorAll("#group-items > div")['.$index.'];
            var line = row.querySelector(".sched-sub-line");
            var inputs = Array.prototype.map.call(row.querySelectorAll("input[type=text]"), function (i) {
                return { name: i.name, label: i.getAttribute("aria-label"), placeholder: i.getAttribute("placeholder"), cls: i.className };
            });
            var picker = row.querySelector(".vue-color-picker");
            var remove = row.querySelector("button[data-action=\"remove-list-row\"]");
            return {
                cls: row.className,
                listRow: row.hasAttribute("data-list-row"),
                line: line.className,
                inputs: inputs,
                focused: document.activeElement === row.querySelector("input"),
                pickerTitle: picker.getAttribute("title"),
                props: JSON.parse(picker.getAttribute("data-props")),
                colorField: row.querySelector("input[type=hidden]") ? row.querySelector("input[type=hidden]").name : null,
                removeTitle: remove.getAttribute("title"),
                removeLabel: remove.getAttribute("aria-label"),
                removeType: remove.getAttribute("type"),
                parentId: row.parentElement.id,
                last: row === row.parentElement.lastElementChild
            };
        ')[0];
    }

    public function test_a_sub_schedule_added_by_its_button_is_drawn_focused_and_saved(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->press($browser, 'button[data-action="add-group-field"]');
            $this->assertSame(3, $browser->script('return document.querySelectorAll("#group-items > div").length;')[0]);

            $row = $this->row($browser, 2);
            $this->assertSame('event-list-row', $row['cls']);
            $this->assertTrue($row['listRow']);
            $this->assertSame('group-items', $row['parentId']);
            $this->assertTrue($row['last']);
            $this->assertSame('sched-sub-line no-second', trim(preg_replace('/\s+/', ' ', $row['line'])));
            $this->assertCount(1, $row['inputs'], 'no second name on an English schedule');
            $this->assertSame('groups[new_0][name]', $row['inputs'][0]['name']);
            $this->assertSame(__('messages.name'), $row['inputs'][0]['label']);
            $this->assertSame(__('messages.name'), $row['inputs'][0]['placeholder']);
            $this->assertStringContainsString('block w-full', $row['inputs'][0]['cls']);
            $this->assertStringContainsString('rounded-lg shadow-sm', $row['inputs'][0]['cls']);
            $this->assertTrue($row['focused'], 'the new name field has the focus');
            $this->assertSame(__('messages.color'), $row['pickerTitle']);
            $this->assertSame('groups[new_0][color]', $row['props']['name']);
            $this->assertSame('', $row['props']['initialColor']);
            $this->assertCount(14, $row['props']['colors']);
            $this->assertSame('#EF4444', $row['props']['colors'][0]);
            $this->assertSame('#6B7280', $row['props']['colors'][13]);
            $this->assertSame(__('messages.clear'), $row['props']['clearLabel']);
            $this->assertSame(__('messages.color'), $row['props']['label']);
            $this->assertSame('end', $row['props']['align']);
            $this->assertSame('groups[new_0][color]', $row['colorField'], 'the colour picker is mounted on the new row');
            $this->assertSame(__('messages.remove'), $row['removeTitle']);
            $this->assertSame(__('messages.remove'), $row['removeLabel']);
            $this->assertSame('button', $row['removeType']);

            // A second press counts on, and the first row keeps its key.
            $this->press($browser, 'button[data-action="add-group-field"]');
            $this->assertSame('groups[new_1][name]', $this->row($browser, 3)['inputs'][0]['name']);
            $this->assertTrue($this->row($browser, 3)['focused']);

            $this->type($browser, 'input[name="groups[new_0][name]"]', 'Workshops');
            $this->type($browser, 'input[name="groups[new_1][name]"]', 'Matinees');
            $browser->script('document.querySelector("input[name=\"groups[new_0][color]\"]").value = "#22C55E";');
            $this->assertSame('Main stage, Late shows, Workshops, Matinees', trim($browser->script('return document.querySelector(\'[data-summary="customize:subschedules"]\').textContent;')[0]));
            $this->save($browser);
        });

        $this->assertEqualsCanonicalizing(['Main stage', 'Late shows', 'Workshops', 'Matinees'], $this->talent->groups()->pluck('name')->all());
        $this->assertSame('#22C55E', $this->talent->groups()->where('name', 'Workshops')->value('color'));
    }

    public function test_a_schedule_in_another_language_asks_each_new_row_for_its_second_name(): void
    {
        $this->talent->language_code = 'es';
        $this->talent->translation_language_code = 'en';
        $this->talent->save();

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->press($browser, 'button[data-action="add-group-field"]');

            $row = $this->row($browser, 2);
            $this->assertSame('sched-sub-line', trim(preg_replace('/\s+/', ' ', $row['line'])));
            $this->assertCount(2, $row['inputs']);
            $this->assertSame('groups[new_0][name_en]', $row['inputs'][1]['name']);
            $label = __('messages.name').' ('.__('messages.english').')';
            $this->assertSame($label, $row['inputs'][1]['label']);
            $this->assertSame($label, $row['inputs'][1]['placeholder']);
            $this->assertStringContainsString('block w-full', $row['inputs'][1]['cls']);
            $this->assertTrue($row['focused'], 'the first field, not the second, has the focus');

            $this->type($browser, 'input[name="groups[new_0][name]"]', 'Talleres');
            $this->type($browser, 'input[name="groups[new_0][name_en]"]', 'Workshops');
            $this->save($browser);
        });

        $this->assertSame('Workshops', $this->talent->groups()->where('name', 'Talleres')->value('name_en'));
    }

    public function test_a_stored_rows_address_is_copied_and_its_slug_edited_in_place(): void
    {
        $main = $this->talent->groups()->where('name', 'Main stage')->first();
        $id = $main->id;

        $this->browse(function (Browser $browser) use ($id) {
            $this->open($browser);

            // The clipboard is recorded, not written: headless Chrome may refuse the real one.
            $browser->script('window.__copied = []; navigator.clipboard.writeText = function (t) { window.__copied.push(t); return Promise.resolve(); };');
            $before = $browser->script('return document.querySelector("#group-url-display-'.$id.' [data-action=\"copy-group-url\"]").innerHTML;')[0];
            $this->press($browser, '#group-url-display-'.$id.' [data-action="copy-group-url"]');
            $copied = $browser->script('return window.__copied;')[0];
            $this->assertCount(1, $copied);
            $this->assertStringEndsWith('/main-stage', $copied[0]);
            $this->assertSame($browser->script('return document.querySelector("#group-url-display-'.$id.' [data-action=\"copy-group-url\"]").dataset.copyUrl;')[0], $copied[0]);
            $shown = $browser->script('return document.querySelector("#group-url-display-'.$id.' [data-action=\"copy-group-url\"]").innerHTML;')[0];
            $this->assertStringContainsString('M4.5 12.75l6 6 9-13.5', $shown, 'a tick while it is copied');
            $this->assertStringNotContainsString('M4.5 12.75l6 6 9-13.5', $before);
            $browser->pause(1500);
            $this->assertStringContainsString('M4.5 12.75l6 6 9-13.5', $browser->script('return document.querySelector("#group-url-display-'.$id.' [data-action=\"copy-group-url\"]").innerHTML;')[0], 'still a tick before two seconds');
            $browser->pause(900);
            $this->assertSame($before, $browser->script('return document.querySelector("#group-url-display-'.$id.' [data-action=\"copy-group-url\"]").innerHTML;')[0], 'the icon is back after two seconds');

            // A clipboard that refuses changes nothing on the button.
            $browser->script('navigator.clipboard.writeText = function () { return Promise.reject(new Error("no")); };');
            $this->press($browser, '#group-url-display-'.$id.' [data-action="copy-group-url"]');
            $this->assertSame($before, $browser->script('return document.querySelector("#group-url-display-'.$id.' [data-action=\"copy-group-url\"]").innerHTML;')[0]);

            $state = 'return ["group-url-display-'.$id.'", "group-slug-edit-'.$id.'", "cancel-button-'.$id.'", "edit-button-'.$id.'"].map(function (id) { return document.getElementById(id).classList.contains("hidden"); }).concat([document.activeElement ? document.activeElement.id : ""]);';
            $this->assertSame([false, true, true, false], array_slice($browser->script($state)[0], 0, 4));

            $this->press($browser, '#edit-button-'.$id);
            $this->assertSame([true, false, false, true, 'group_slug_'.$id], $browser->script($state)[0], 'the slug field shows, with the focus, and Cancel takes the place of Edit');

            $this->press($browser, '#cancel-button-'.$id);
            $this->assertSame([false, true, true, false], array_slice($browser->script($state)[0], 0, 4), 'Cancel puts the address back');

            $this->press($browser, '#edit-button-'.$id);
            $this->type($browser, '#group_slug_'.$id, 'big-stage');
            $this->save($browser);
        });

        $this->assertSame('big-stage', $main->fresh()->slug);
    }
}
