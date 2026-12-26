<?php

namespace Tests\Browser;

use App\Models\Group;
use App\Models\Role;
use App\Models\RoleSource;
use App\Models\User;
use App\Services\Venues\VenueMap;
use App\Utils\MoneyUtils;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The one line under each tab of the schedule form and beside each of its rows, which the page works
 * out from its fields; the lists it watches, so that a row taken away by a button is named by the save
 * bar before Save removes it; and the four small things that start with them (the Style tab's fallback,
 * the two switches that show what belongs to them, the note under the address and the Copy button).
 *
 * A line is read as it is drawn: "~" before one that is quiet (nothing set), "!" before a warning.
 */
class ScheduleSummariesJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now()]);
    }

    private function schedule(string $type, array $attrs = []): Role
    {
        $role = new Role;
        $role->forceFill(array_merge([
            'subdomain' => 'sayings', 'user_id' => $this->owner->id, 'type' => $type, 'name' => 'Sayings',
            'email' => 'sayings@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'), 'country_code' => 'us',
        ], $attrs))->save();
        $role->users()->attach($this->owner->id, ['level' => 'owner']);

        return $role->fresh();
    }

    private function open(Browser $browser, string $hash = 'section-details', ?User $as = null, bool $armed = true): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($as ?? $this->owner)
            ->visit('/sayings/edit?visit='.uniqid().'#'.$hash)
            ->waitFor('#edit-form', 15);
        if ($armed) {
            $browser->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)->pause(200);
        }
    }

    /** Runs a script ahead of each page's own, until it is forgotten. */
    private function beforeEveryPage(Browser $browser, string $source): string
    {
        return $browser->driver->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', ['cmd' => 'Page.addScriptToEvaluateOnNewDocument', 'params' => ['source' => $source]])['identifier'];
    }

    private function forget(Browser $browser, string $identifier): void
    {
        $browser->driver->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', ['cmd' => 'Page.removeScriptToEvaluateOnNewDocument', 'params' => ['identifier' => $identifier]]);
    }

    private function js(Browser $browser, string $expression)
    {
        return $browser->script('return '.$expression.';')[0];
    }

    private function bar(Browser $browser): string
    {
        return trim(preg_replace('/\s+/', ' ', (string) $this->js($browser, 'document.querySelector("#form-save-bar .event-save-status").innerText')));
    }

    /**
     * Puts values in the page's fields without a word (true and false tick a box, "radio" picks one),
     * has the lines drawn again and reads them. Every place a line is drawn must say the same.
     */
    private function lines(Browser $browser, array $keys, array $set = []): array
    {
        $said = $this->js($browser, '(function (set, keys) {
            Object.keys(set).forEach(function (selector) {
                var el = document.querySelector(selector);
                if (! el) { throw new Error("no field " + selector); }
                if (el.type === "checkbox" || el.type === "radio") { el.checked = set[selector]; } else { el.value = set[selector]; }
            });
            window.FormKit.refresh();
            var said = {};
            keys.forEach(function (key) {
                var texts = Array.prototype.map.call(document.querySelectorAll("[data-summary=\"" + key + "\"]"), function (slot) {
                    return (slot.classList.contains("is-warn") ? "!" : "") + (slot.classList.contains("is-empty") ? "~" : "") + slot.textContent.trim();
                });
                said[key] = texts.filter(function (t, i) { return texts.indexOf(t) === i; }).join(" | ");
            });
            return said;
        })('.json_encode((object) $set).', '.json_encode($keys).')');

        // In the order asked for: the driver hands an object back with its keys sorted.
        return array_replace(array_flip($keys), $said);
    }

    /** One line, after the fields are set. */
    private function line(Browser $browser, string $key, array $set = []): string
    {
        return $this->lines($browser, [$key], $set)[$key];
    }

    private function box(string $name): string
    {
        return 'input[type="checkbox"][name="'.$name.'"]';
    }

    private function radio(string $name, string $value): string
    {
        return 'input[type="radio"][name="'.$name.'"][value="'.$value.'"]';
    }

    private function m(string $key, array $with = []): string
    {
        return __('messages.'.$key, $with);
    }

    public function test_details_and_settings_say_what_they_hold(): void
    {
        $this->schedule('talent');
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $chosen = fn (string $id) => trim($this->js($browser, 'document.getElementById("'.$id.'").selectedOptions[0].textContent'));

            // The zone by its city and the language; both languages once there are two.
            $this->assertSame(['section-details' => 'Buenos Aires · English', 'details:localization' => 'English · Buenos Aires · '.$this->m('settings_12_hour')],
                $this->lines($browser, ['section-details', 'details:localization'], ['#timezone' => 'America/Argentina/Buenos_Aires', $this->box('translation_enabled') => false, $this->box('use_24_hour_time') => false]));
            $said = $this->lines($browser, ['section-details', 'details:localization'], [
                $this->box('translation_enabled') => true, '#translation_language_code' => 'fr', $this->box('use_24_hour_time') => true, '#first_day_of_week' => '1',
            ]);
            $second = $chosen('translation_language_code');
            $this->assertNotSame('', $second);
            $this->assertSame('Buenos Aires · English + '.$second, $said['section-details']);
            $this->assertSame('English + '.$second.' · Buenos Aires · '.$this->m('settings_24_hour').' · '.$this->m('summary_week_starts', ['day' => $chosen('first_day_of_week')]), $said['details:localization']);

            // An announcement that is on is what the tab says, by its first line and without its Markdown.
            $this->assertSame('~'.$this->m('summary_off'), $this->line($browser, 'details:announcement', [$this->box('banner_enabled') => false, '#banner_message' => 'Not shown']));
            $said = $this->lines($browser, ['section-details', 'details:announcement'], [$this->box('banner_enabled') => true, '#banner_message' => "**Doors** at [seven](https://a.example/x)\nSecond line"]);
            $this->assertSame(['section-details' => $this->m('summary_announcement').': Doors at seven', 'details:announcement' => 'Doors at seven'], $said);
            $this->assertSame(str_repeat('a', 80), $this->line($browser, 'details:announcement', ['#banner_message' => str_repeat('a', 95)]));
            $said = $this->lines($browser, ['section-details', 'details:announcement'], ['#banner_message' => '']);
            $this->assertSame(['section-details' => $this->m('summary_announcement').': '.$this->m('summary_on'), 'details:announcement' => $this->m('summary_on')], $said);

            // Contact: the address of the website without its scheme.
            $this->assertSame('hello@example.org · +15551234567 · hall.example.org', $this->line($browser, 'details:contact', ['#email' => 'hello@example.org', '#role_phone' => '+15551234567', '#website' => 'https://hall.example.org']));
            $this->assertSame('~'.$this->m('none'), $this->line($browser, 'details:contact', ['#email' => '', '#role_phone' => '', '#website' => '']));

            // Settings: what a new event starts as, only when it is not the usual Public.
            $said = $this->lines($browser, ['section-settings', 'settings:events'], ['#default_event_visibility' => 'public', '#default_category_id' => '', $this->box('add_performers') => true]);
            $this->assertSame(['section-settings' => '~'.$this->m('settings_group_new_events').', '.$this->m('notifications'), 'settings:events' => $this->m('public')], $said);
            $browser->script('document.getElementById("default_category_id").selectedIndex = 1;');
            $said = $this->lines($browser, ['section-settings', 'settings:events'], ['#default_event_visibility' => 'draft', $this->box('add_performers') => false]);
            $this->assertSame($this->m('settings_group_new_events').': '.$this->m('draft'), $said['section-settings']);
            $this->assertSame($this->m('draft').' · '.$chosen('default_category_id').' · '.$this->m('summary_performers_off'), $said['settings:events']);

            // (The promotions switch and the network's list are drawn only where the install has them.)
            $browser->script('var pane = document.getElementById("section-settings");
                if (! document.querySelector("input[type=checkbox][name=promotions_opt_out]")) { pane.insertAdjacentHTML("beforeend", "<input type=checkbox name=promotions_opt_out>"); }
                if (! document.getElementById("federation_enabled")) { pane.insertAdjacentHTML("beforeend", "<select id=federation_enabled><option value=\"\"></option><option value=1></option><option value=0></option></select>"); }');
            $this->assertSame('~'.$this->m('summary_all_off'), $this->line($browser, 'settings:advanced', [$this->box('show_accessibility_widget') => false, $this->box('promotions_opt_out') => false, '#federation_enabled' => '0']));
            $this->assertSame($this->m('summary_accessibility_widget').', '.$this->m('summary_promotions_hidden').', '.$this->m('summary_on_network'), $this->line($browser, 'settings:advanced', [$this->box('show_accessibility_widget') => true, $this->box('promotions_opt_out') => true, '#federation_enabled' => '1']));

            // Notifications: all, none, and one name said once though two switches carry it.
            $all = fn (bool $on) => $browser->script('document.querySelectorAll("#settings-tab-notifications input[type=checkbox]").forEach(function (b) { b.checked = '.($on ? 'true' : 'false').'; });');
            $all(true);
            $this->assertSame($this->m('summary_all_on'), $this->line($browser, 'settings:notifications'));
            $all(false);
            $this->assertSame('~'.$this->m('summary_all_off'), $this->line($browser, 'settings:notifications'));
            $this->assertSame($this->m('notify_new_request').', '.$this->m('notify_new_sale'), $this->line($browser, 'settings:notifications', [
                $this->box('notification_new_request') => true, $this->box('notification_new_sale') => true, $this->box('notification_email_new_request') => true,
            ]));
        });
    }

    public function test_style_says_what_is_not_the_usual_and_shows_its_chips(): void
    {
        $this->schedule('talent');
        $this->browse(function (Browser $browser) {
            $this->open($browser, 'section-style');
            $browser->waitUntil('window.StyleStudio !== undefined', 15);
            $keys = ['section-style', 'style:advanced', 'style:background', 'style:animation'];
            $chosen = fn (string $id) => trim($this->js($browser, 'document.getElementById("'.$id.'").selectedOptions[0].textContent'));
            $chip = fn (string $key) => $this->js($browser, '(function () { var c = document.querySelector(\'[data-summary="'.$key.'"] .event-row-chip\'); return [c.hidden, c.style.background !== ""]; })()');

            $said = $this->lines($browser, $keys, [
                $this->radio('background', 'solid') => true, '#background_color' => '#aabbcc', $this->radio('header_style', 'banner') => true, '#header_image' => 'none', '#font_family' => 'Roboto',
                $this->radio('event_layout', 'list') => true, $this->radio('list_animation', 'none') => true, $this->box('hide_past_events') => false, $this->box('show_next_event') => true,
            ]);
            $this->assertSame([
                'section-style' => $this->m('background').': '.$this->m('solid'), 'style:advanced' => $this->m('header_style_banner'),
                'style:background' => $this->m('solid').' · #AABBCC', 'style:animation' => $this->m('list'),
            ], $said);

            // What is not the default is named, and a gradient is named with its chip.
            $browser->script('document.getElementById("background_colors").selectedIndex = 1; var header = document.getElementById("header_image");
                header.selectedIndex = Array.prototype.findIndex.call(header.options, function (o) { return ["", "none", "gradient", "logos"].indexOf(o.value) === -1; });
                header.dispatchEvent(new Event("change", { bubbles: true }));
                var font = document.getElementById("font_family"); font.selectedIndex = Array.prototype.findIndex.call(font.options, function (o) { return o.value !== "" && o.value !== "Roboto"; });');
            $said = $this->lines($browser, $keys, [
                $this->radio('background', 'gradient') => true, $this->radio('event_layout', 'calendar') => true, $this->radio('list_animation', 'rise') => true, $this->box('hide_past_events') => true, $this->box('show_next_event') => false,
            ]);
            $this->assertSame([
                'section-style' => $this->m('background').': '.$this->m('gradient').' · '.$chosen('font_family'), 'style:advanced' => $this->m('header_style_banner').' · '.$chosen('header_image'),
                'style:background' => $this->m('gradient').' · '.$chosen('background_colors'),
                'style:animation' => $this->m('calendar').' · '.$this->m('summary_past_events_hidden').' · '.$this->m('summary_next_event_hidden').' · '.$this->m('list_animation_rise'),
            ], $said);
            $this->assertSame([false, true], $chip('style:background'), 'the gradient is shown beside its name');
            $this->assertSame([false, true], $chip('style:advanced'), 'and the picture of the header');

            // Compact has no header image, so neither its name nor its chip; a picture and Aurora by name.
            $browser->script('document.getElementById("background_image").selectedIndex = 1;');
            $said = $this->lines($browser, $keys, [$this->radio('header_style', 'compact') => true, $this->radio('background', 'image') => true]);
            $this->assertSame($this->m('header_style_compact'), $said['style:advanced']);
            $this->assertTrue($chip('style:advanced')[0]);
            $this->assertSame($this->m('background').': '.$this->m('image').' · '.$this->m('header_style_compact').' · '.$chosen('font_family'), $said['section-style']);
            $this->assertSame($this->m('image').' · '.$chosen('background_image'), $said['style:background']);
            $moving = $this->line($browser, 'style:background', [$this->radio('background', 'aurora') => true, $this->box('aurora_motion') => true]);
            $this->assertSame($this->m('aurora').' · '.$chosen('aurora_palette'), $moving);
            $this->assertSame($moving.' · '.$this->m('aurora_still'), $this->line($browser, 'style:background', [$this->box('aurora_motion') => false]));

            // The stylesheet by its first line.
            $this->assertSame('~'.$this->m('none'), $this->line($browser, 'style:css', ['#custom_css' => "  \n "]));
            $this->assertSame('.a { color: red }', $this->line($browser, 'style:css', ['#custom_css' => "\n.a { color: red } \n.b { color: blue }"]));
            $this->assertSame(str_repeat('b', 60), $this->line($browser, 'style:css', ['#custom_css' => str_repeat('b', 70)]));

            // The islands say when they have started, and the lines are drawn again.
            $browser->script('document.querySelector(\'[data-summary="style:background"] bdi\').textContent = "stale"; document.dispatchEvent(new CustomEvent("style:ready"));');
            $this->assertStringNotContainsString('stale', $this->js($browser, 'document.querySelector(\'[data-summary="style:background"]\').textContent'));
        });
    }

    public function test_page_content_and_customize_say_what_is_there(): void
    {
        $role = $this->schedule('talent', [
            'sponsor_logos' => json_encode([['name' => 'Oak Bank', 'logo' => '', 'url' => '', 'tier' => ''], ['name' => 'Pine Radio', 'logo' => '', 'url' => '', 'tier' => '']]),
            'event_custom_fields' => ['field1' => ['name' => 'Room', 'type' => 'string', 'index' => 1]],
            'custom_labels' => ['venue' => ['value' => 'Hall']],
        ]);
        foreach (['Main stage', 'Late shows'] as $name) {
            $group = new Group;
            $group->forceFill(['role_id' => $role->id, 'name' => $name, 'slug' => str()->slug($name)])->save();
        }
        $this->browse(function (Browser $browser) {
            $this->open($browser, 'section-page');
            $videos = 'input[name="youtube_links"]';
            $links = 'input[name="social_links"]';
            $some = fn (int $n) => json_encode(array_map(fn ($i) => $i === 2 ? ['url' => 'https://youtu.be/'.$i] : ['name' => 'Film '.$i, 'url' => 'https://youtu.be/'.$i], range(1, $n)));

            // Videos: three names at most, then "…"; one with no name by its address; a broken list is none.
            $this->assertSame('~'.$this->m('none'), $this->line($browser, 'page:videos', [$videos => '']));
            $this->assertSame('Film 1, https://youtu.be/2, Film 3', $this->line($browser, 'page:videos', [$videos => $some(3)]));
            $this->assertSame('Film 1, https://youtu.be/2, Film 3, …', $this->line($browser, 'page:videos', [$videos => $some(4)]));
            $this->assertSame('~'.$this->m('none'), $this->line($browser, 'page:videos', [$videos => '{not json']));

            // Sponsors by name, counted when no card has one, and "Hidden" when the switch is off.
            $this->assertSame('Oak Bank, Pine Radio', $this->line($browser, 'page:sponsors', [$this->box('show_sponsors') => true]));
            $this->assertSame('Oak Bank, Pine Radio · '.$this->m('sponsors_hidden'), $this->line($browser, 'page:sponsors', [$this->box('show_sponsors') => false]));
            $this->assertSame($this->m('sponsors'), $this->line($browser, 'section-page', [$this->box('show_sponsors') => true]));
            $browser->script('document.querySelectorAll("#sponsors-list .sponsor-item").forEach(function (i, n) { i.dataset.sponsor = n ? "{broken" : "{}"; });');
            $this->assertSame($this->m('sponsors').': 2', $this->line($browser, 'page:sponsors'));

            // The tab names what the page shows, in the order of its rows.
            $this->assertSame($this->m('social_links').', '.$this->m('videos').', '.$this->m('sponsors'), $this->line($browser, 'section-page', [$videos => $some(1), $links => '[{"url":"https://example.org"}]']));
            $this->assertSame('~'.$this->m('summary_nothing_added'), $this->line($browser, 'section-page', [$videos => '', $links => '', $this->box('show_sponsors') => false]));
            $this->assertSame('~'.$this->m('gallery_add_first'), $this->line($browser, 'page:gallery'));

            // The switch dims the list and says so, by a press.
            $dim = '[document.getElementById("sponsors-hidden-note").hidden, document.getElementById("sponsors-list").classList.contains("opacity-50")]';
            $press = fn (string $name, bool $on) => $browser->script('var b = document.querySelector(\''.$this->box($name).'\'); b.checked = '.($on ? 'true' : 'false').'; b.dispatchEvent(new Event("change", { bubbles: true }));');
            $press('show_sponsors', true);
            $this->assertSame([true, false], $this->js($browser, $dim));
            $press('show_sponsors', false);
            $this->assertSame([false, true], $this->js($browser, $dim));

            // Customize: the rows by name, the tab by count. The categories a schedule starts with are not a change.
            $count = $this->js($browser, 'document.querySelectorAll("#event-categories-container .event-category-name").length');
            $keys = ['customize:subschedules', 'customize:custom-fields', 'customize:custom-labels', 'customize:categories', 'section-subschedules'];
            $counted = $this->m('subschedules').': 2 · '.$this->m('custom_fields').': 1 · ';
            $this->assertSame([
                'customize:subschedules' => 'Main stage, Late shows', 'customize:custom-fields' => 'Room', 'customize:custom-labels' => 'Hall',
                'customize:categories' => $this->m('default_categories_summary', ['count' => $count]), 'section-subschedules' => $counted.$this->m('custom_labels').': 1',
            ], $this->lines($browser, $keys));
            $said = $this->lines($browser, $keys, ['#event-categories-container .event-category-name' => 'Aardvark night']);
            $this->assertStringStartsWith('Aardvark night, ', $said['customize:categories']);
            $this->assertSame($counted.$this->m('categories').': '.$count.' · '.$this->m('custom_labels').': 1', $said['section-subschedules']);
            $browser->script('["#group-items", "#event-custom-fields-container", "#custom-labels-list", "#event-categories-container"].forEach(function (s) { document.querySelector(s).replaceChildren(); });');
            $said = $this->lines($browser, $keys);
            $this->assertSame(array_fill(0, 4, '~'.$this->m('none')), array_values(array_slice($said, 0, 4)));
            $this->assertSame($this->m('categories').': 0', $said['section-subschedules'], 'every default category removed is a change');
        });
    }

    public function test_an_untouched_schedule_says_the_defaults(): void
    {
        $this->schedule('venue');
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->assertSame([
                'section-subschedules' => '~'.$this->m('summary_defaults'), 'section-page' => '~'.$this->m('summary_nothing_added'), 'section-tickets' => '~'.$this->m('summary_not_set_up'),
                'section-integrations' => '~'.$this->m('settings_none_connected'), 'section-address' => '~'.$this->m('summary_prompt_address'), 'page:sponsors' => '~'.$this->m('none'),
            ], $this->lines($browser, ['section-subschedules', 'section-page', 'section-tickets', 'section-integrations', 'section-address', 'page:sponsors'], ['#address1' => '', '#city' => '']));
            $this->assertSame('1 Main Street, Springfield', $this->line($browser, 'section-address', ['#address1' => '1 Main Street', '#city' => 'Springfield']));
            $this->assertSame('Springfield', $this->line($browser, 'section-address', ['#address1' => '']));
        });
    }

    public function test_engagement_and_tickets_say_what_is_on(): void
    {
        $this->schedule('venue', ['gift_cards_enabled' => true, 'gift_card_amounts' => [25, 1500.5], 'gift_card_payment_method' => 'cash', 'gift_card_currency_code' => 'USD']);
        $this->browse(function (Browser $browser) {
            $this->open($browser, 'section-engagement');
            $rows = ['engagement:requests', 'engagement:mailing-list', 'engagement:fan_content', 'engagement:feedback', 'engagement:carpool', 'section-engagement'];
            $switches = ['accept_requests', 'require_approval', 'show_subscribe_panel', 'show_event_interest', 'fan_comments_enabled', 'fan_photos_enabled', 'fan_videos_enabled', 'feedback_enabled', 'carpool_enabled'];
            $off = '~'.$this->m('summary_off');
            $none = '~'.$this->m('summary_all_off');
            $this->assertSame(array_combine($rows, [$off, $none, $none, $off, $off, $none]), $this->lines($browser, $rows, array_fill_keys(array_map($this->box(...), $switches), false)));
            $on = $this->m('summary_on');
            $said = $this->lines($browser, $rows, array_fill_keys(array_map($this->box(...), $switches), true));
            $delay = trim($this->js($browser, 'document.getElementById("feedback_delay_hours").selectedOptions[0].textContent'));
            $this->assertSame(array_combine($rows, [
                $on.' · '.$this->m('summary_approval_required'), $this->m('summary_signup_panel').', '.$this->m('summary_notify_card'),
                $this->m('fan_comments_enabled').', '.$this->m('fan_photos_enabled').', '.$this->m('fan_videos_enabled'), $on.' · '.$delay, $on,
                implode(', ', [$this->m('requests'), $this->m('engagement_row_mailing_list'), $this->m('fan_content'), $this->m('feedback'), $this->m('carpool')]),
            ]), $said);
            $said = $this->lines($browser, $rows, [$this->box('require_approval') => false, $this->box('show_subscribe_panel') => false, $this->box('fan_photos_enabled') => false]);
            $this->assertSame([$on, $this->m('summary_notify_card'), $this->m('fan_comments_enabled').', '.$this->m('fan_videos_enabled')], array_slice(array_values($said), 0, 3));
            $this->assertStringContainsString($this->m('engagement_row_mailing_list'), $said['section-engagement'], 'one of the two is enough');

            // Money as the app writes it: no ".00", a comma between thousands, the code where there is no symbol.
            $on = $this->m('summary_on');
            foreach (['USD', 'JPY', 'CHF'] as $currency) {
                $this->assertSame($on.' · '.MoneyUtils::format(25, $currency).', '.MoneyUtils::format(1500.5, $currency), $this->line($browser, 'tickets:gift-cards', ['#gift_card_currency_code' => $currency]), $currency);
            }
            $this->assertSame($this->m('tickets_row_gift_cards'), $this->line($browser, 'section-tickets'));
            $said = $this->lines($browser, ['tickets:gift-cards', 'section-tickets', 'tickets:presets'], [$this->box('gift_cards_enabled') => false]);
            $this->assertSame([$off, '~'.$this->m('summary_not_set_up'), '~'.$this->m('none')], array_values($said));

            // The presets as the island draws them: the names alone on the tab, the default marked in the row.
            $browser->script('var host = document.getElementById("ticket-preset-items"); host.replaceChildren(); host.insertAdjacentHTML("beforeend",
                "<div data-list-row><span data-row-name>Usual \n night</span><span class=event-chip>x</span></div><div data-list-row><span data-row-name>Gala</span></div><div data-list-row></div>");');
            $said = $this->lines($browser, ['tickets:presets', 'section-tickets'], [$this->box('gift_cards_enabled') => true]);
            $this->assertSame(['tickets:presets' => 'Usual night ('.$this->m('ticket_preset_default').'), Gala', 'section-tickets' => 'Usual night, Gala · '.$this->m('tickets_row_gift_cards')], $said);
            $this->assertStringEndsWith('Gala · '.$this->m('ticket_presets_team_summary'), $this->line($browser, 'tickets:presets', ['#ticket_presets_team' => true]));
            // Before it has drawn them, the server's words.
            $browser->script('var host = document.getElementById("ticket-preset-items"); delete host.dataset.mounted; host.dataset.summary = "Said (by the server)"; host.dataset.names = "Said";');
            $this->assertSame(['tickets:presets' => 'Said (by the server)', 'section-tickets' => 'Said · '.$this->m('tickets_row_gift_cards')], $this->lines($browser, ['tickets:presets', 'section-tickets']));

            $this->assertSame($off, $this->line($browser, 'tickets:reminders', [$this->box('ticket_reminders_enabled') => false]));
            $this->assertSame($this->m('ticket_reminders_3_hours'), $this->line($browser, 'tickets:reminders', [$this->box('ticket_reminders_enabled') => true, '#ticket_reminders_hours' => '3']));
        });
    }

    public function test_integrations_say_what_is_connected_and_which_way(): void
    {
        $this->owner->forceFill(['google_token' => 'x', 'microsoft_token' => 'x'])->save();
        $role = $this->schedule('venue', [
            'sync_direction' => 'to', 'microsoft_sync_direction' => 'both', 'caldav_sync_direction' => 'from',
            'caldav_settings' => ['server_url' => 'https://dav.example.com/x', 'username' => 'lisa', 'password' => 'secret', 'calendar_url' => 'https://dav.example.com/x/a/'],
        ]);
        $this->browse(function (Browser $browser) use ($role) {
            // The page asks for the account's calendars as it opens: answered here, so no provider is ever reached.
            $stub = $this->beforeEveryPage($browser, 'var real = window.fetch; window.fetch = function (url) {
                return /-calendar\/|\/caldav\//.test(String(url && url.url || url)) ? Promise.resolve(new Response("{\"calendars\":[]}", { status: 200, headers: { "Content-Type": "application/json" } })) : real.apply(this, arguments);
            };');
            // The email row is drawn on the hosted install alone: its line and its two fields, put where they would be.
            $email = 'document.getElementById("section-integrations").insertAdjacentHTML("beforeend", "<span data-summary=\"integration:email\"><bdi></bdi></span><input id=email_settings_host name=\"email_settings[host]\"><input id=email_settings_from_address name=\"email_settings[from_address]\">");';
            $this->open($browser, 'section-integrations');
            $browser->script($email);
            $to = fn (string $calendar) => $this->m('sync_summary_to', ['calendar' => $calendar]);
            $from = fn (string $calendar) => $this->m('sync_summary_from', ['calendar' => $calendar]);
            $this->assertSame([
                'integration:caldav' => $from('CalDAV'), 'section-integrations' => 'Google, Outlook, CalDAV', 'integration:email' => '~'.$this->m('summary_default_sender'),
                'integration:advanced' => '~'.$this->m('summary_default_text').' · iCal, RSS',
            ], $this->lines($browser, ['integration:caldav', 'section-integrations', 'integration:email', 'integration:advanced'], ['#calendar_description_template' => '']));
            // Which way, as the radio stands and not as it was saved.
            foreach (['to' => $to('CalDAV'), 'both' => $this->m('sync_summary_both'), '' => '~'.$this->m('sync_summary_off')] as $value => $expected) {
                $this->assertSame($expected, $this->line($browser, 'integration:caldav', [$this->radio('caldav_sync_direction', (string) $value) => true]));
            }
            $this->assertSame($from('Outlook'), $this->line($browser, 'integration:microsoft', [$this->radio('microsoft_sync_direction', 'from') => true]));
            $said = $this->lines($browser, ['integration:email', 'integration:advanced', 'section-integrations'], [
                '#email_settings_host' => 'smtp.example.org', '#calendar_description_template' => '{description}',
            ]);
            $this->assertSame(['integration:email' => 'smtp.example.org', 'integration:advanced' => $this->m('summary_custom_text').' · iCal, RSS', 'section-integrations' => $this->m('email').', Google, Outlook, CalDAV'], $said);
            $this->assertSame('box@example.org', $this->line($browser, 'integration:email', ['#email_settings_from_address' => 'box@example.org']));

            // Somebody else who runs the schedule has no radios: what is saved is what is said.
            $member = User::factory()->create(['email_verified_at' => now()]);
            $role->users()->attach($member->id, ['level' => 'admin']);
            $role->forceFill(['email_settings_failed_at' => now()->subHour()])->save();
            $this->open($browser, 'section-integrations', $member);
            $browser->script($email);
            $said = $this->lines($browser, ['integration:google', 'integration:microsoft', 'integration:email', 'section-integrations']);
            $failing = '!'.$this->m('email_settings_failed_warning_title');
            $this->assertSame([$to('Google'), $this->m('sync_summary_both'), $failing, $failing], array_values($said));

            // The owner, whose account is no longer connected, is not told that it syncs.
            $this->owner->forceFill(['google_token' => null, 'microsoft_token' => null])->save();
            $this->open($browser, 'section-integrations');
            $not = '~'.$this->m('settings_not_connected');
            $this->assertSame([$not, $not], array_values($this->lines($browser, ['integration:google', 'integration:microsoft'])));
            $this->forget($browser, $stub);
        });
    }

    public function test_a_curators_sources_map_and_imports_are_said(): void
    {
        $curator = $this->schedule('curator', ['import_config' => ['urls' => ['https://a.example/list'], 'cities' => ['Springfield']]]);
        $source = new Role;
        $source->forceFill(['subdomain' => 'sourcehall', 'user_id' => $this->owner->id, 'type' => 'venue', 'name' => 'Source Hall', 'email' => 'sourcehall@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(), 'country_code' => 'us'])->save();
        RoleSource::create(['role_id' => $curator->id, 'source_role_id' => $source->id]);
        // On, so that the list of venues is on the page (nothing asks the address search here).
        VenueMap::saveSettings($curator, true, false);
        $this->browse(function (Browser $browser) {
            $this->open($browser, 'section-page');
            $rows = ['venues-map-open-row', 'venue-map-venues'];
            $hidden = 'Array.prototype.map.call('.json_encode($rows).', function (id) { return document.getElementById(id).hidden; })';
            $press = fn (bool $on) => $browser->script('var b = document.querySelector(\''.$this->box('show_venues_map').'\'); b.checked = '.($on ? 'true' : 'false').'; b.dispatchEvent(new Event("change", { bubbles: true }));');
            // (The first is not drawn on an install that fetches street images and asks nobody, as this one does.)
            $browser->script('if (! document.getElementById("venues-map-open-row")) { document.getElementById("page-tab-map").insertAdjacentHTML("beforeend", "<div id=venues-map-open-row><input type=checkbox name=venues_map_open></div>"); }');
            $press(false);
            $this->assertSame([true, true], $this->js($browser, $hidden));
            $this->assertSame('~'.$this->m('summary_off'), $this->line($browser, 'page:map'));
            $press(true);
            $this->assertSame([false, false], $this->js($browser, $hidden));
            $this->assertSame($this->m('summary_on'), $this->line($browser, 'page:map', [$this->box('venues_map_open') => false]));
            $this->assertSame($this->m('summary_on').' · '.$this->m('venue_map_starts_open'), $this->line($browser, 'page:map', [$this->box('venues_map_open') => true]));
            $this->assertStringContainsString($this->m('venue_map'), $this->line($browser, 'section-page'));

            $this->assertSame('Source Hall (sourcehall)', $this->line($browser, 'section-sources'));
            $browser->script('document.querySelector(\'#source-schedule-items [data-action="remove-parent-item"]\').click();');
            $browser->pause(200);
            $this->assertSame('~'.$this->m('summary_prompt_sources'), $this->line($browser, 'section-sources'));
            $this->assertSame($this->m('saving_removes').': Source Hall (sourcehall)', $this->bar($browser));

            $this->assertSame('a.example/list, Springfield', $this->line($browser, 'integration:auto-import'));
            $this->assertSame($this->m('auto_import_settings'), $this->line($browser, 'section-integrations'));
            $this->assertSame('~'.$this->m('none'), $this->line($browser, 'integration:auto-import', ['input[name^="import_urls["]' => '', 'input[name^="import_cities["]' => '']));
        });
    }

    /** A row taken away by a button is named by the bar, and its tab is marked; a redraw or a new row is not a removal. */
    public function test_each_list_is_watched(): void
    {
        $role = $this->schedule('curator', [
            'gift_cards_enabled' => true, 'gift_card_amounts' => [25, 50], 'gift_card_payment_method' => 'cash', 'accept_requests' => true, 'require_approval' => true, 'approved_subdomains' => ['friendhall'],
            'import_config' => ['urls' => ['https://a.example/list'], 'cities' => ['Springfield']],
            'sponsor_logos' => json_encode([['name' => 'Oak Bank', 'logo' => '', 'url' => '', 'tier' => '']]),
            'event_custom_fields' => ['field1' => ['name' => 'Room', 'type' => 'string', 'index' => 1]], 'custom_labels' => ['venue' => ['value' => 'Hall']],
            'youtube_links' => json_encode([['name' => 'Film 1', 'url' => 'https://youtu.be/1']]),
        ]);
        $group = new Group;
        $group->forceFill(['role_id' => $role->id, 'name' => 'Main stage', 'slug' => 'main-stage'])->save();
        $this->browse(function (Browser $browser) {
            $dirty = 'window.FormKit.dirtySections()';
            foreach ([
                '#group-items' => ['section-subschedules', 'Main stage'],
                '#event-custom-fields-container' => ['section-subschedules', 'Room'],
                '#custom-labels-list' => ['section-subschedules', null],
                '#sponsors-list' => ['section-page', 'Oak Bank'],
                '#approved-subdomains-items' => ['section-engagement', 'friendhall'],
                '#gift-card-amounts-items' => ['section-tickets', '25'],
                '#import-url-items' => ['section-integrations', 'https://a.example/list'],
                '#import-city-items' => ['section-integrations', 'Springfield'],
            ] as $list => [$section, $name]) {
                $this->open($browser);
                $this->assertSame([], $this->js($browser, $dirty), $list.': nothing is unsaved on arrival');
                $browser->script('window.__removes = null; window.__told = 0; window._markFormDirty = function () { window.__told++; }; document.addEventListener("formkit:removes", function (e) { window.__removes = e.detail; });');
                // Added first: marked, and nothing is lost by it.
                $browser->script('document.querySelector("'.$list.'").appendChild(document.createElement("div"));');
                $browser->pause(80);
                $this->assertSame([[$section], ['items' => [], 'sections' => []], 1], [$this->js($browser, $dirty), $this->sorted($this->js($browser, 'window.__removes')), $this->js($browser, 'window.__told')], $list);
                $browser->script('window.__first = document.querySelector("'.$list.'").firstElementChild; window.__first.remove();');
                $browser->pause(80);
                $removes = $this->sorted($this->js($browser, 'window.__removes'));
                $this->assertSame([$section], $removes['sections'], $list);
                $this->assertCount(1, $removes['items'], $list);
                $this->assertSame($section, $removes['items'][0]['section']);
                if ($name !== null) {
                    $this->assertSame($name, $removes['items'][0]['name'], $list);
                }
                // Dragged elsewhere or put back, it is not removed.
                $browser->script('document.querySelector("'.$list.'").appendChild(window.__first);');
                $browser->pause(80);
                $this->assertSame([], $this->js($browser, 'window.__removes.items'), $list.': put back');
            }

            // The link lists are redrawn whole on every change: marked, and never a removal.
            $this->open($browser, 'section-page');
            $browser->script('window.__removes = null; document.addEventListener("formkit:removes", function (e) { window.__removes = e.detail; });
                document.querySelector("#links-tab-youtube_videos").firstElementChild.appendChild(document.createElement("i"));');
            $browser->pause(80);
            $this->assertSame(['section-page'], $this->js($browser, $dirty), 'a change inside a row is one too');
            $browser->script('document.querySelector("#links-tab-youtube_videos").lastElementChild.remove();');
            $browser->pause(80);
            $this->assertSame([], $this->js($browser, 'window.__removes.items'));
        });
    }

    private function sorted(array $detail): array
    {
        ksort($detail);

        return $detail;
    }

    /** What the page draws while it sets itself up is nobody's change; the fields come back if the Style islands never start. */
    public function test_the_start_is_not_a_change_and_the_style_fields_come_back(): void
    {
        $role = $this->schedule('talent');
        $group = new Group;
        $group->forceFill(['role_id' => $role->id, 'name' => 'Main stage', 'slug' => 'main-stage'])->save();
        $this->browse(function (Browser $browser) {
            $slow = $this->beforeEveryPage($browser, '
                (function () {
                    window.__seen = {};
                    Object.defineProperty(window, "StyleStudio", { configurable: true, get: function () { return undefined; }, set: function () {} });
                    // The first draw is the one this looks at, not the one the Style islands ask for when they start.
                    window.addEventListener("style:ready", function (e) { e.stopImmediatePropagation(); }, true);
                    // A page that names no starting categories.
                    document.addEventListener("DOMContentLoaded", function () { document.getElementById("event-categories-container").dataset.defaultCategories = ""; });
                    window.addEventListener("DOMContentLoaded", function () { window.__seen.lineAtStart = document.querySelector("[data-summary=\"section-details\"]").textContent.trim(); });
                    window.addEventListener("load", function () {
                        var at = performance.now();
                        window.__seen.armedAtLoad = window.FormKit.isArmed();
                        window.__seen.lineAtLoad = document.querySelector("[data-summary=\"section-details\"]").textContent.trim();
                        // Drawn late by the page itself, before it listens.
                        document.getElementById("group-items").appendChild(document.createElement("div"));
                        var look = setInterval(function () {
                            var style = document.getElementById("section-style");
                            if (window.__seen.armedAfter === undefined && window.FormKit.isArmed()) { window.__seen.armedAfter = performance.now() - at; window.__seen.dirty = window.FormKit.dirtySections(); }
                            if (window.__seen.fieldsAfter === undefined && ! style.classList.contains("st-js")) { window.__seen.fieldsAfter = performance.now() - at; }
                            if (window.__seen.fieldsAfter !== undefined && window.__seen.armedAfter !== undefined) { clearInterval(look); }
                        }, 10);
                    });
                })();
            ');
            $this->open($browser);
            $browser->waitUntil('window.__seen.fieldsAfter !== undefined', 15);
            $this->forget($browser, $slow);
            $seen = $this->js($browser, 'window.__seen');
            $this->assertFalse($seen['armedAtLoad']);
            $this->assertSame(['New York · English', 'New York · English'], [$seen['lineAtStart'], $seen['lineAtLoad']], 'the lines are there before the page has loaded');
            $this->assertSame([], $seen['dirty']);
            $this->assertGreaterThanOrEqual(590, $seen['armedAfter']);
            $this->assertLessThan(3000, $seen['armedAfter']);
            $this->assertGreaterThanOrEqual(4900, $seen['fieldsAfter']);
            // With no starting categories to compare with, none is none and not "0 defaults".
            $browser->script('document.getElementById("event-categories-container").innerHTML = "";');
            $this->assertSame('~'.$this->m('none'), $this->line($browser, 'customize:categories'));

            // With the islands running, the tab keeps its look.
            $this->open($browser);
            $browser->waitUntil('window.StyleStudio !== undefined', 15)->pause(5300);
            $this->assertTrue($this->js($browser, 'document.getElementById("section-style").classList.contains("st-js")'));
        });
    }

    /** A change in the form marks its tab; the box that belongs to another form does not. The address is copied and says so. */
    public function test_typing_marks_the_tab_and_the_address_is_copied(): void
    {
        $this->schedule('venue');
        $this->browse(function (Browser $browser) {
            $this->open($browser, 'section-details');
            $browser->script('var stray = document.createElement("input"); stray.setAttribute("form", "merge-form"); stray.id = "stray"; document.getElementById("section-details").appendChild(stray); stray.dispatchEvent(new Event("input", { bubbles: true }));');
            $this->assertSame([], $this->js($browser, 'window.FormKit.dirtySections()'));
            $browser->script('var own = document.createElement("input"); own.setAttribute("form", "edit-form"); document.getElementById("section-details").appendChild(own); own.dispatchEvent(new Event("input", { bubbles: true }));');
            $this->assertSame(['section-details'], $this->js($browser, 'window.FormKit.dirtySections()'));

            // The note is emptied before either address button does its work, and by nothing else.
            // (Validate and Accept are drawn only where a Google key is set.)
            $browser->script('window.__note = []; var note = document.getElementById("address_note");
                ["validate_button", "accept_button"].forEach(function (id) { if (! document.getElementById(id)) { note.insertAdjacentHTML("afterend", "<button type=button id=" + id + "></button>"); } });
                ["view_map_button", "validate_button", "accept_button"].forEach(function (id) {
                    note.textContent = "old"; var b = document.getElementById(id);
                    b.addEventListener("click", function (e) { window.__note.push(note.textContent); e.stopImmediatePropagation(); e.preventDefault(); }, { capture: true, once: true });
                    b.click();
                });
                note.textContent = "kept"; document.getElementById("address1").click(); window.__note.push(note.textContent);');
            $this->assertSame(['', '', '', 'kept'], $this->js($browser, 'window.__note'));

            $browser->script('window.__copied = []; Object.defineProperty(navigator, "clipboard", { configurable: true, value: { writeText: function (t) { window.__copied.push(t); return Promise.resolve(); } } }); document.getElementById("copy-schedule-link-btn").click();');
            $browser->pause(150);
            $label = 'document.getElementById("copy-schedule-link-btn").textContent.trim()';
            $this->assertSame($this->m('copied'), $this->js($browser, $label));
            $this->assertSame([$this->js($browser, 'document.getElementById("copy-schedule-link-btn").getAttribute("data-copy-text")')], $this->js($browser, 'window.__copied'));
            $browser->pause(2100);
            $this->assertSame($this->m('copy'), $this->js($browser, $label));
            // A browser that refuses the clipboard says nothing and breaks nothing. (In a script of the page's own:
            // a browser does not report what a driver's script left unanswered, as the first of the two shows.)
            $browser->script('var own = document.createElement("script"); own.nonce = document.querySelector("script[nonce]").nonce;
                own.textContent = "window.__errors = 0; window.addEventListener(\"unhandledrejection\", function () { window.__errors++; }); window.__refuse = function () { return Promise.reject(new Error(\"no\")); }; window.__refuse();";
                document.body.appendChild(own);');
            $browser->pause(150);
            $this->assertSame(1, $this->js($browser, 'window.__errors'), 'an unanswered refusal is heard here');
            $browser->script('window.__errors = 0; navigator.clipboard.writeText = window.__refuse; document.getElementById("copy-schedule-link-btn").click();');
            $browser->pause(150);
            $this->assertSame([$this->m('copy'), 0], [$this->js($browser, $label), $this->js($browser, 'window.__errors')]);
        });
    }
}
