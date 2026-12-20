<?php

namespace Tests\Browser;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The schedule form's Sponsors row (Page content > Sponsors), as an owner uses it: the form opens from its
 * link and closes once it has done its work; a sponsor needs a logo; one added is drawn as a card with its
 * tier and link and posted as four fields of its own; a stored sponsor is edited in the same form, given a
 * new logo (which makes it a new upload) or removed; the list is dragged into order; the background of the
 * strip follows its select; the list stops at its limit and warns before too many uploads wait for a save;
 * and what the row holds, saved.
 */
class ScheduleSponsorsJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private User $owner;

    private Role $venue;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $venue = new Role;
        $venue->forceFill([
            'subdomain' => 'sponsorvenue', 'user_id' => $this->owner->id, 'type' => 'venue', 'name' => 'Sponsor Venue',
            'email' => 'sponsorvenue@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'),
            'address1' => '1 Main Street', 'city' => 'Springfield', 'country_code' => 'us',
        ])->save();
        $venue->users()->attach($this->owner->id, ['level' => 'owner']);
        $this->venue = $venue->fresh();
    }

    private function stored(array $sponsors, ?string $background = null): void
    {
        $this->venue->forceFill(['sponsor_logos' => json_encode($sponsors), 'sponsor_background_color' => $background])->save();
    }

    private function sponsors(int $count): array
    {
        return array_map(fn ($i) => ['name' => 'Sponsor '.$i, 'logo' => 'sponsor_s'.$i.'.png', 'url' => null, 'tier' => ''], range(1, $count));
    }

    private function open(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/sponsorvenue/edit?visit='.uniqid().'#page-tab-sponsors')
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->pause(150);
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

    /** Presses a button inside the card of the sponsor with this name. */
    private function pressOn(Browser $browser, string $name, string $action): void
    {
        $browser->script('
            var item = Array.prototype.find.call(document.querySelectorAll("#sponsors-list .sponsor-item"), function (i) { return JSON.parse(i.dataset.sponsor).name === '.json_encode($name).'; });
            item.querySelector("[data-action=\"'.$action.'\"]").click();
        ');
        $browser->pause(200);
    }

    private function type(Browser $browser, string $selector, string $value): void
    {
        $browser->script('var el = document.querySelector('.json_encode($selector).'); el.value = '.json_encode($value).'; el.dispatchEvent(new Event("input", { bubbles: true })); el.dispatchEvent(new Event("change", { bubbles: true }));');
        $browser->pause(50);
    }

    /** Chooses a logo in the form's file box (a real one-pixel PNG), or none. */
    private function logo(Browser $browser, ?string $fileName): void
    {
        $browser->script('
            var input = document.getElementById("new_sponsor_logo_input");
            var dt = new DataTransfer();
            var name = '.json_encode($fileName).';
            if (name) {
                var b = atob("'.self::PNG.'");
                var u = new Uint8Array(b.length);
                for (var i = 0; i < b.length; i++) { u[i] = b.charCodeAt(i); }
                dt.items.add(new File([u], name, { type: "image/png" }));
            }
            input.files = dt.files;
            input.dispatchEvent(new Event("change", { bubbles: true }));
        ');
        $browser->pause(200);
    }

    /** Adds a sponsor through the form, opening it first. */
    private function add(Browser $browser, string $name, string $url = '', string $tier = '', string $file = 'logo.png'): void
    {
        $count = $this->js($browser, 'document.querySelectorAll("#sponsors-list .sponsor-item").length');
        $this->press($browser, '#sponsor-form-open');
        $this->type($browser, '#new_sponsor_name_input', $name);
        $this->type($browser, '#new_sponsor_url_input', $url);
        $this->type($browser, '#new_sponsor_tier_input', $tier);
        $this->logo($browser, $file);
        $this->press($browser, '#sponsor-action-btn');
        $browser->waitUntil('document.querySelectorAll("#sponsors-list .sponsor-item").length === '.($count + 1), 10);
        $browser->pause(100);
    }

    private function state(Browser $browser): array
    {
        return $this->js($browser, '(function () {
            var byId = function (id) { return document.getElementById(id); };
            var shown = function (el) { return !! el && ! el.hidden && ! el.classList.contains("hidden") && getComputedStyle(el).display !== "none"; };
            return {
                cards: Array.prototype.map.call(document.querySelectorAll("#sponsors-list .sponsor-item"), function (i) {
                    var img = i.querySelector("img");
                    var badge = i.querySelector(".flex-1 span");
                    var link = i.querySelector(".flex-1 .text-xs.truncate");
                    return {
                        data: JSON.stringify(JSON.parse(i.dataset.sponsor)),
                        newIdx: i.dataset.newIdx === undefined ? null : i.dataset.newIdx,
                        logoUrl: (i.dataset.logoUrl || "").slice(0, 22),
                        img: img ? img.getAttribute("src").slice(0, 22) : null,
                        name: i.querySelector(".flex-1 .text-sm").textContent.trim(),
                        badge: badge ? [badge.textContent.trim(), badge.className.replace(/\s+/g, " ").trim()] : null,
                        link: link ? link.textContent.trim() : null,
                        ring: i.classList.contains("ring-2") && i.classList.contains("ring-[var(--brand-blue)]"),
                        buttons: Array.prototype.map.call(i.querySelectorAll("button"), function (b) { return b.dataset.action; }),
                        handle: !! i.querySelector(".drag-handle")
                    };
                }),
                existing: JSON.parse(byId("existing_sponsors_input").value),
                existingRaw: byId("existing_sponsors_input").value,
                hidden: Array.prototype.map.call(byId("new-sponsor-inputs-container").querySelectorAll("input"), function (h) {
                    return [h.name, h.type, h.type === "file" ? (h.files.length ? h.files[0].name : "") : h.value, h.style.display];
                }),
                shell: shown(byId("sponsor-form-shell")),
                openLink: shown(byId("sponsor-form-open")),
                addForm: ! byId("add-sponsor-form").classList.contains("hidden"),
                empty: shown(byId("sponsors-empty")),
                background: shown(byId("sponsor-background-controls")),
                limit: shown(byId("sponsor-limit-message")),
                pending: shown(byId("sponsor-pending-uploads-message")),
                note: byId("sponsor-form-note").textContent,
                fields: [byId("new_sponsor_name_input").value, byId("new_sponsor_url_input").value, byId("new_sponsor_tier_input").value, byId("new_sponsor_logo_input").files.length],
                preview: [byId("sponsor_logo_preview").style.display, byId("sponsor_logo_preview").getAttribute("src").slice(0, 22)],
                action: [byId("sponsor-action-text").textContent.trim(), byId("sponsor-action-icon").innerHTML.trim()],
                cancelEdit: shown(byId("cancel-edit-sponsor-btn")),
                close: shown(byId("sponsor-form-close")),
                showSwitch: !! document.querySelector("input[name=show_sponsors]"),
                focus: document.activeElement ? document.activeElement.id : null
            };
        })()');
    }

    /** Associative arrays come back from the browser with their keys sorted. */
    private function sorted(array $a): array
    {
        if (! array_is_list($a)) {
            ksort($a);
        }

        return array_map(fn ($v) => is_array($v) ? $this->sorted($v) : $v, $a);
    }

    private function save(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
        $browser->waitForLocation('/sponsorvenue/schedule', 30);
    }

    private function storedSponsors(): array
    {
        return json_decode($this->venue->fresh()->sponsor_logos ?? '[]', true) ?: [];
    }

    public function test_a_sponsor_is_added_from_its_form_and_saved(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);

            $s = $this->state($browser);
            $this->assertSame([], $s['cards']);
            $this->assertTrue($s['empty'], 'an empty list says so');
            $this->assertFalse($s['background'], 'no background before there is a sponsor');
            $this->assertFalse($s['shell'], 'the form is behind its link');
            $this->assertTrue($s['openLink']);
            $this->assertTrue($s['addForm']);
            $this->assertFalse($s['limit']);
            $this->assertFalse($s['pending']);
            $this->assertSame([], $s['existing']);
            $this->assertFalse($s['showSwitch'], 'nothing to hide yet');
            $this->assertSame([__('messages.add_sponsor'), '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>'], $s['action']);
            $this->assertFalse($s['cancelEdit']);
            $this->assertTrue($s['close']);

            $this->press($browser, '#sponsor-form-open');
            $s = $this->state($browser);
            $this->assertTrue($s['shell'], 'the link opens the form');
            $this->assertFalse($s['openLink'], 'and is not offered while it is open');
            $this->assertSame('new_sponsor_name_input', $s['focus']);

            // No logo: Add says why and the form stays open.
            $this->type($browser, '#new_sponsor_name_input', 'Acme');
            $this->press($browser, '#sponsor-action-btn');
            $s = $this->state($browser);
            $this->assertSame(__('messages.sponsor_needs_logo'), $s['note']);
            $this->assertTrue($s['shell']);
            $this->assertSame([], $s['cards']);
            $this->assertSame([], $s['hidden']);
            $this->assertSame(['Acme', '', '', 0], $s['fields'], 'what was typed stays');

            // A logo chosen is previewed; none chosen hides the preview again.
            $this->logo($browser, 'acme.png');
            $this->assertSame(['block', 'data:image/png;base64,'], $this->state($browser)['preview']);
            $this->logo($browser, null);
            $this->assertSame(['none', '#'], $this->state($browser)['preview']);

            $this->type($browser, '#new_sponsor_url_input', '  https://acme.test  ');
            $this->type($browser, '#new_sponsor_tier_input', 'gold');
            $this->logo($browser, 'acme.png');
            $this->type($browser, '#new_sponsor_name_input', '  Acme <b>Co</b>  ');
            $this->press($browser, '#sponsor-action-btn');
            $browser->waitUntil('document.querySelectorAll("#sponsors-list .sponsor-item").length === 1', 10);
            $browser->pause(100);

            $s = $this->state($browser);
            $this->assertSame($this->sorted([[
                'data' => '{"name":"Acme <b>Co</b>","logo":"","url":"https://acme.test","tier":"gold"}',
                'newIdx' => '0', 'logoUrl' => 'data:image/png;base64,', 'img' => 'data:image/png;base64,',
                'name' => 'Acme <b>Co</b>',
                'badge' => [__('messages.gold'), 'inline-block text-xs px-1.5 py-0.5 rounded bg-yellow-100 dark:bg-yellow-900/30 text-yellow-800 dark:text-yellow-300'],
                'link' => 'https://acme.test', 'ring' => false, 'buttons' => ['edit-sponsor', 'remove-sponsor'], 'handle' => true,
            ]]), $s['cards']);
            $this->assertSame([
                ['new_sponsor_logos[0]', 'file', 'acme.png', 'none'],
                ['new_sponsor_names[0]', 'hidden', 'Acme <b>Co</b>', ''],
                ['new_sponsor_urls[0]', 'hidden', 'https://acme.test', ''],
                ['new_sponsor_tiers[0]', 'hidden', 'gold', ''],
            ], $s['hidden']);
            $this->assertSame([], $s['existing'], 'a new sponsor is posted on its own, not in the stored list');
            $this->assertSame(['', '', '', 0], $s['fields'], 'the form is emptied');
            $this->assertSame('', $s['note']);
            $this->assertFalse($s['shell'], 'and closed');
            $this->assertTrue($s['openLink']);
            $this->assertFalse($s['empty']);
            $this->assertTrue($s['background'], 'the background is offered once there is a sponsor');

            $this->add($browser, 'Beta');
            $this->add($browser, 'Gamma', '', 'silver', 'gamma.png');
            $s = $this->state($browser);
            $this->assertSame(['0', '1', '2'], array_column($s['cards'], 'newIdx'));
            $this->assertNull($s['cards'][1]['badge'], 'no tier, no badge');
            $this->assertSame('{"name":"Beta","logo":"","url":null,"tier":""}', $s['cards'][1]['data']);
            $this->assertNull($s['cards'][1]['link'], 'no link, no line');
            $this->assertSame([__('messages.silver'), 'inline-block text-xs px-1.5 py-0.5 rounded bg-gray-200 dark:bg-gray-600 text-gray-700 dark:text-gray-300'], $s['cards'][2]['badge']);
            $this->assertSame(['new_sponsor_urls[1]', 'hidden', '', ''], $s['hidden'][6]);

            // Removing a new sponsor takes its four fields with it.
            $this->pressOn($browser, 'Beta', 'remove-sponsor');
            $s = $this->state($browser);
            $this->assertSame(['Acme <b>Co</b>', 'Gamma'], array_column($s['cards'], 'name'));
            $this->assertSame(['new_sponsor_logos[0]', 'new_sponsor_names[0]', 'new_sponsor_urls[0]', 'new_sponsor_tiers[0]', 'new_sponsor_logos[2]', 'new_sponsor_names[2]', 'new_sponsor_urls[2]', 'new_sponsor_tiers[2]'], array_column($s['hidden'], 0));
            $this->assertSame([], $s['existing']);

            $this->save($browser);
        });

        $saved = $this->storedSponsors();
        $this->assertCount(2, $saved);
        $this->assertSame(['Acme <b>Co</b>', 'https://acme.test', 'gold'], [$saved[0]['name'], $saved[0]['url'], $saved[0]['tier']]);
        $this->assertSame(['Gamma', null, 'silver'], [$saved[1]['name'], $saved[1]['url'], $saved[1]['tier']]);
        $this->assertMatchesRegularExpression('/^sponsor_[a-z0-9]{32}\.png$/', $saved[0]['logo']);
        $this->assertMatchesRegularExpression('/^sponsor_[a-z0-9]{32}\.png$/', $saved[1]['logo']);
    }

    public function test_a_stored_sponsor_is_edited_given_a_new_logo_dragged_and_removed(): void
    {
        $this->stored([
            ['name' => 'One', 'logo' => 'sponsor_one.png', 'url' => 'https://one.test', 'tier' => 'gold'],
            ['name' => 'Two', 'logo' => 'sponsor_two.png', 'url' => null, 'tier' => ''],
            ['name' => 'Three', 'logo' => 'sponsor_three.png', 'url' => null, 'tier' => 'bronze'],
        ]);

        $this->browse(function (Browser $browser) {
            $this->open($browser);

            $s = $this->state($browser);
            $this->assertSame(['One', 'Two', 'Three'], array_column($s['cards'], 'name'));
            $this->assertSame([__('messages.bronze'), 'inline-block text-xs px-1.5 py-0.5 rounded bg-orange-100 dark:bg-orange-900/30 text-orange-800 dark:text-orange-300'], $s['cards'][2]['badge']);
            $this->assertFalse($s['empty']);
            $this->assertTrue($s['background']);
            $this->assertTrue($s['showSwitch']);
            $this->assertSame('One', $s['existing'][0]['name']);

            // Dragged into a new order: the stored list follows.
            $this->assertTrue($this->js($browser, 'typeof Sortable !== "undefined" && !! Sortable.get(document.getElementById("sponsors-list"))'));
            $this->assertSame(['.drag-handle', 150, 'opacity-50'], $this->js($browser, '(function () { var o = Sortable.get(document.getElementById("sponsors-list")).options; return [o.handle, o.animation, o.ghostClass]; })()'));
            $browser->script('
                var list = document.getElementById("sponsors-list");
                list.insertBefore(list.lastElementChild, list.firstElementChild);
                Sortable.get(list).options.onEnd({});
            ');
            $browser->pause(150);
            $this->assertSame(['Three', 'One', 'Two'], array_column($this->state($browser)['existing'], 'name'));

            // Edit opens the form with the sponsor in it.
            $this->pressOn($browser, 'One', 'edit-sponsor');
            $s = $this->state($browser);
            $this->assertTrue($s['shell'], 'Edit opens the form');
            $this->assertSame(['One', 'https://one.test', 'gold', 0], $s['fields']);
            $this->assertTrue($s['cards'][1]['ring'], 'the card being edited is marked');
            $this->assertSame([__('messages.save'), '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>'], $s['action']);
            $this->assertTrue($s['cancelEdit']);
            $this->assertFalse($s['close'], "one Cancel at a time: the edit's own");

            $this->type($browser, '#new_sponsor_name_input', ' One B ');
            $this->type($browser, '#new_sponsor_url_input', '');
            $this->type($browser, '#new_sponsor_tier_input', 'silver');
            $this->press($browser, '#sponsor-action-btn');
            $s = $this->state($browser);
            $this->assertSame('{"name":"One B","logo":"sponsor_one.png","url":null,"tier":"silver"}', $s['cards'][1]['data']);
            $this->assertSame('One B', $s['cards'][1]['name']);
            $this->assertNull($s['cards'][1]['link']);
            $this->assertSame(__('messages.silver'), $s['cards'][1]['badge'][0]);
            $this->assertStringEndsWith('/storage/sponsor_one.png', $this->js($browser, 'document.querySelectorAll("#sponsors-list .sponsor-item")[1].querySelector("img").getAttribute("src")'), 'the stored logo is kept');
            $this->assertFalse($s['cards'][1]['ring']);
            $this->assertSame(['Three', 'One B', 'Two'], array_column($s['existing'], 'name'));
            $this->assertSame('[{"name":"Three","logo":"sponsor_three.png","url":null,"tier":"bronze"},{"name":"One B","logo":"sponsor_one.png","url":null,"tier":"silver"},{"name":"Two","logo":"sponsor_two.png","url":null,"tier":""}]', $s['existingRaw']);
            $this->assertSame([__('messages.add_sponsor'), '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>'], $s['action']);
            $this->assertFalse($s['cancelEdit']);
            $this->assertSame(['', '', '', 0], $s['fields']);
            $this->assertFalse($s['shell'], 'Save closes the form');

            // Edit on another card while one is being edited: the mark moves with it.
            $this->pressOn($browser, 'One B', 'edit-sponsor');
            $this->pressOn($browser, 'Two', 'edit-sponsor');
            $s = $this->state($browser);
            $this->assertSame([false, false, true], array_column($s['cards'], 'ring'));
            $this->assertSame(['Two', '', '', 0], $s['fields']);
            $this->press($browser, '#cancel-edit-sponsor-btn');

            // The edit's own Cancel leaves the sponsor as it was.
            $this->pressOn($browser, 'Two', 'edit-sponsor');
            $this->type($browser, '#new_sponsor_name_input', 'Not this');
            $this->press($browser, '#cancel-edit-sponsor-btn');
            $s = $this->state($browser);
            $this->assertSame('Two', $s['cards'][2]['name']);
            $this->assertFalse($s['cards'][2]['ring']);
            $this->assertSame(['', '', '', 0], $s['fields']);
            $this->assertFalse($s['shell']);
            $this->assertFalse($s['cancelEdit']);

            // The form's own Cancel, pressed while editing, ends the edit too.
            $this->pressOn($browser, 'Two', 'edit-sponsor');
            $this->press($browser, '#sponsor-form-close');
            $s = $this->state($browser);
            $this->assertFalse($s['cards'][2]['ring']);
            $this->assertSame(['', '', '', 0], $s['fields']);
            $this->assertFalse($s['shell']);

            // A new logo makes a stored sponsor a new upload: off the stored list, onto its own fields.
            $this->pressOn($browser, 'Three', 'edit-sponsor');
            $this->logo($browser, 'three.png');
            $this->assertSame('block', $this->state($browser)['preview'][0]);
            $this->press($browser, '#sponsor-action-btn');
            $browser->pause(200);
            $s = $this->state($browser);
            $this->assertSame('{"name":"Three","logo":"","url":null,"tier":"bronze"}', $s['cards'][0]['data']);
            $this->assertSame('0', $s['cards'][0]['newIdx']);
            $this->assertSame('data:image/png;base64,', $s['cards'][0]['img']);
            $this->assertSame('data:image/png;base64,', $s['cards'][0]['logoUrl']);
            $this->assertSame(['One B', 'Two'], array_column($s['existing'], 'name'));
            $this->assertSame([
                ['new_sponsor_logos[0]', 'file', 'three.png', 'none'],
                ['new_sponsor_names[0]', 'hidden', 'Three', ''],
                ['new_sponsor_urls[0]', 'hidden', '', ''],
                ['new_sponsor_tiers[0]', 'hidden', 'bronze', ''],
            ], $s['hidden']);
            $this->assertSame(['none', '#'], $s['preview']);
            $this->assertSame(['', '', '', 0], $s['fields']);
            $this->assertSame([__('messages.bronze'), 'inline-block text-xs px-1.5 py-0.5 rounded bg-orange-100 dark:bg-orange-900/30 text-orange-800 dark:text-orange-300'], $s['cards'][0]['badge']);

            // Edited again while it waits to be saved: its own fields change.
            $this->pressOn($browser, 'Three', 'edit-sponsor');
            $this->assertSame(['Three', '', 'bronze', 0], $this->state($browser)['fields']);
            $this->type($browser, '#new_sponsor_name_input', 'Three B');
            $this->type($browser, '#new_sponsor_url_input', 'https://three.test');
            $this->logo($browser, 'three-b.png');
            $this->press($browser, '#sponsor-action-btn');
            $browser->pause(200);
            $s = $this->state($browser);
            $this->assertSame('{"name":"Three B","logo":"","url":"https://three.test","tier":"bronze"}', $s['cards'][0]['data']);
            $this->assertSame('https://three.test', $s['cards'][0]['link']);
            $this->assertSame([
                ['new_sponsor_logos[0]', 'file', 'three-b.png', 'none'],
                ['new_sponsor_names[0]', 'hidden', 'Three B', ''],
                ['new_sponsor_urls[0]', 'hidden', 'https://three.test', ''],
                ['new_sponsor_tiers[0]', 'hidden', 'bronze', ''],
            ], $s['hidden']);
            $this->assertFalse($s['cards'][0]['ring']);

            // And edited once more with no new logo: the picture it has stays.
            $this->pressOn($browser, 'Three B', 'edit-sponsor');
            $this->type($browser, '#new_sponsor_tier_input', 'gold');
            $this->press($browser, '#sponsor-action-btn');
            $s = $this->state($browser);
            $this->assertSame('data:image/png;base64,', $s['cards'][0]['img']);
            $this->assertSame(['new_sponsor_tiers[0]', 'hidden', 'gold', ''], $s['hidden'][3]);
            $this->assertSame(['One B', 'Two'], array_column($s['existing'], 'name'));

            // Removing a stored sponsor takes it off the stored list; removing the one being edited ends the edit.
            $this->pressOn($browser, 'Two', 'edit-sponsor');
            $this->pressOn($browser, 'Two', 'remove-sponsor');
            $s = $this->state($browser);
            $this->assertSame(['Three B', 'One B'], array_column($s['cards'], 'name'));
            $this->assertSame(['One B'], array_column($s['existing'], 'name'));
            $this->assertSame(['', '', '', 0], $s['fields']);
            $this->assertFalse($s['shell'], 'the form closes when the list changes');
            $this->assertFalse($s['cancelEdit']);
            $this->assertSame(__('messages.add_sponsor'), $s['action'][0]);

            $this->save($browser);
        });

        $saved = $this->storedSponsors();
        $this->assertCount(2, $saved);
        $this->assertSame(['name' => 'One B', 'logo' => 'sponsor_one.png', 'url' => null, 'tier' => 'silver'], $saved[0]);
        $this->assertSame(['Three B', 'https://three.test', 'gold'], [$saved[1]['name'], $saved[1]['url'], $saved[1]['tier']]);
        $this->assertMatchesRegularExpression('/^sponsor_[a-z0-9]{32}\.png$/', $saved[1]['logo']);
    }

    public function test_the_background_follows_its_select_and_is_saved(): void
    {
        $this->stored([['name' => 'One', 'logo' => 'sponsor_one.png', 'url' => null, 'tier' => '']]);

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $read = fn () => $this->js($browser, '[document.getElementById("sponsor_background_mode").value, ! document.getElementById("sponsor_background_color_wrapper").classList.contains("hidden"), document.getElementById("sponsor_background_color").value, document.getElementById("sponsor_background_color_input").value]');

            $this->assertSame(['default', false, '', '#ffffff'], $read());
            $this->type($browser, '#sponsor_background_mode', 'transparent');
            $this->assertSame(['transparent', false, 'transparent', '#ffffff'], $read());
            $this->type($browser, '#sponsor_background_mode', 'custom');
            $this->assertSame(['custom', true, '#ffffff', '#ffffff'], $read());
            // The colour box says what it holds on input as well as on change.
            $browser->script('var c = document.getElementById("sponsor_background_color_input"); c.value = "#123456"; c.dispatchEvent(new Event("input", { bubbles: true }));');
            $this->assertSame(['custom', true, '#123456', '#123456'], $read());
            $this->type($browser, '#sponsor_background_mode', 'default');
            $this->assertSame(['default', false, '', '#123456'], $read());
            $this->type($browser, '#sponsor_background_mode', 'custom');
            $browser->script('var c = document.getElementById("sponsor_background_color_input"); c.value = "#abcdef"; c.dispatchEvent(new Event("change", { bubbles: true }));');
            $this->assertSame(['custom', true, '#abcdef', '#abcdef'], $read());
            $this->save($browser);

            $this->open($browser);
            $this->assertSame(['custom', true, '#abcdef', '#abcdef'], $read());
            $this->type($browser, '#sponsor_background_mode', 'transparent');
            $this->save($browser);
        });

        $this->assertSame('transparent', $this->venue->fresh()->sponsor_background_color);
    }

    public function test_the_list_stops_at_its_limit(): void
    {
        $max = (int) config('app.max_sponsors');
        $this->stored($this->sponsors($max));

        $this->browse(function (Browser $browser) use ($max) {
            $this->open($browser);

            $s = $this->state($browser);
            $this->assertCount($max, $s['cards']);
            $this->assertTrue($s['limit'], 'a full list says so');
            $this->assertFalse($s['addForm'], 'and the form is put away');
            $this->assertFalse($s['openLink'], 'and its link');
            $this->assertFalse($s['pending'], 'stored sponsors are not uploads waiting');

            // Edit still works on a full list: the form doubles as the edit form.
            $this->pressOn($browser, 'Sponsor 2', 'edit-sponsor');
            $s = $this->state($browser);
            $this->assertTrue($s['addForm']);
            $this->assertTrue($s['shell']);
            $this->assertSame('Sponsor 2', $s['fields'][0]);
            $this->press($browser, '#cancel-edit-sponsor-btn');
            $s = $this->state($browser);
            $this->assertFalse($s['addForm'], 'put away again when the edit ends');
            $this->assertTrue($s['limit'], 'the list still says it is full');
            $this->assertFalse($s['pending'], 'and stored sponsors are not uploads waiting');

            // A press of Add on a full list (the form forced open) says why and adds nothing.
            $browser->script('document.getElementById("sponsor-form-shell").hidden = false; document.getElementById("add-sponsor-form").classList.remove("hidden");');
            $this->type($browser, '#new_sponsor_name_input', 'One too many');
            $this->logo($browser, 'many.png');
            $this->press($browser, '#sponsor-action-btn');
            $s = $this->state($browser);
            $this->assertSame(__('messages.max_sponsors_reached', ['count' => $max]), $s['note']);
            $this->assertCount($max, $s['cards']);
            $this->assertSame([], $s['hidden']);
            $this->assertTrue($s['shell'], 'the form stays open with its reason');

            $this->pressOn($browser, 'Sponsor 1', 'remove-sponsor');
            $s = $this->state($browser);
            $this->assertCount($max - 1, $s['cards']);
            $this->assertFalse($s['limit']);
            $this->assertTrue($s['addForm']);
            $this->assertTrue($s['openLink']);
            $this->assertCount($max - 1, $s['existing']);
        });
    }

    public function test_too_many_uploads_waiting_for_a_save_are_warned_about(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);

            for ($i = 1; $i <= 14; $i++) {
                $this->add($browser, 'New '.$i);
            }
            $this->assertFalse($this->state($browser)['pending'], 'fourteen waiting is fine');
            $this->add($browser, 'New 15');
            $s = $this->state($browser);
            $this->assertTrue($s['pending'], 'fifteen waiting asks for a save first');
            $this->assertCount(60, $s['hidden']);

            $this->pressOn($browser, 'New 3', 'remove-sponsor');
            $this->assertFalse($this->state($browser)['pending']);
        });
    }

    /**
     * A save the server refuses for another field brings the sponsors back as they were left: the row drew
     * what was stored, so a sponsor removed was back, one renamed had its old name and the order dragged was
     * undone, and the next save stored that. (A logo chosen is a file, which no page can put back.)
     */
    public function test_a_refused_save_brings_the_sponsors_back_as_left(): void
    {
        $this->stored([
            ['name' => 'One', 'logo' => 'sponsor_one.png', 'url' => 'https://one.test', 'tier' => 'gold'],
            ['name' => 'Two', 'logo' => 'sponsor_two.png', 'url' => null, 'tier' => ''],
            ['name' => 'Three', 'logo' => 'sponsor_three.png', 'url' => null, 'tier' => 'bronze'],
        ]);
        $other = new Role;
        $other->forceFill([
            'subdomain' => 'takensponsors', 'user_id' => $this->owner->id, 'type' => 'talent', 'name' => 'Taken',
            'email' => 'takensponsors@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
        ])->save();

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->script('var list = document.getElementById("sponsors-list"); list.insertBefore(list.lastElementChild, list.firstElementChild); Sortable.get(list).options.onEnd({});');
            $this->pressOn($browser, 'One', 'edit-sponsor');
            $this->type($browser, '#new_sponsor_name_input', 'One B');
            $this->press($browser, '#sponsor-action-btn');
            $this->pressOn($browser, 'Two', 'remove-sponsor');
            $this->assertSame(['Three', 'One B'], array_column($this->state($browser)['existing'], 'name'));

            $browser->script('window.toggleSubdomainEdit(); var s = document.getElementById("new_subdomain"); s.value = "takensponsors"; s.dispatchEvent(new Event("input", { bubbles: true }));');
            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitUntil('document.readyState === "complete" && window.FormKit !== undefined && window.FormKit.isArmed() && document.querySelector("ul.text-red-600, ul.text-red-400") !== null', 30)->pause(300);

            $s = $this->state($browser);
            $this->assertSame(['Three', 'One B'], array_column($s['cards'], 'name'), 'the cards as they were left');
            $this->assertSame('[{"name":"Three","logo":"sponsor_three.png","url":null,"tier":"bronze"},{"name":"One B","logo":"sponsor_one.png","url":"https://one.test","tier":"gold"}]', $s['existingRaw']);
            $this->assertStringEndsWith('/storage/sponsor_three.png', $this->js($browser, 'document.querySelector("#sponsors-list .sponsor-item img").getAttribute("src")'), 'with their logos');
            $this->assertTrue($s['showSwitch'], 'the switch is about what is stored');

            $browser->script('var s = document.getElementById("new_subdomain"); s.value = "sponsorvenue"; s.dispatchEvent(new Event("input", { bubbles: true }));');
            $this->save($browser);
        });

        $this->assertSame([
            ['name' => 'Three', 'logo' => 'sponsor_three.png', 'url' => null, 'tier' => 'bronze'],
            ['name' => 'One B', 'logo' => 'sponsor_one.png', 'url' => 'https://one.test', 'tier' => 'gold'],
        ], $this->storedSponsors());
    }
}
