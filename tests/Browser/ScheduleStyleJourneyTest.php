<?php

namespace Tests\Browser;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * What the schedule form's own script does on the Style tab, under the tab's pickers: the fields it seeds as the page
 * gets ready, the fonts a language leaves, the pane each background type opens, the pictures (chosen, warned
 * about, taken back, deleted), the logo wall's order, and what the AI style and AI details dialogs hand to the
 * form. The pickers themselves, which are views of these fields, are in ScheduleFormJourneyTest.
 *
 * Every change is told to whoever draws from the fields by one event, `style:sync`; window.__syncs counts it.
 */
class ScheduleStyleJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private const PANES = ['style_background_aurora', 'style_background_image', 'style_background_gradient', 'style_background_solid'];

    /** The field a schedule not saved yet has in its form. */
    private const TYPE_FIELD = 'document.getElementById("edit-form").insertAdjacentHTML("afterbegin", "<input type=\\"hidden\\" name=\\"type\\" value=\\"curator\\">");';

    /** Keeps every event of the fields the AI style dialog fills, in their order. */
    private const HEAR = 'window.__heard = []; ["accent_color", "font_family", "header_image", "background_image", "background_type_image"].forEach(function (id) { ["input", "change", "action"].forEach(function (t) { document.addEventListener(t, function (e) { if (e.target.id === id) { window.__heard.push(id + " " + t + (e.detail ? " " + e.detail : "")); } }); }); });';

    private User $owner;

    private array $scripts = [];

    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now()]);
    }

    protected function tearDown(): void
    {
        array_map('unlink', $this->files);
        // The browser is the next test's too: it must not find this one's network.
        if ($this->scripts) {
            $this->browse(fn (Browser $browser) => $this->beforeThePage($browser, null));
        }

        parent::tearDown();
    }

    private function role(string $sub, array $attrs = []): Role
    {
        $role = new Role;
        $role->forceFill(array_merge([
            'subdomain' => $sub, 'user_id' => $this->owner->id, 'type' => 'talent', 'name' => ucfirst($sub),
            'email' => $sub.'@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'),
            'accent_color' => '#007bff', 'font_family' => 'Roboto', 'background' => 'solid', 'background_color' => '#888888',
        ], $attrs))->save();
        $role->users()->attach($this->owner->id, ['level' => 'owner']);

        return $role->fresh();
    }

    private function cdp(Browser $browser, string $command, array $params)
    {
        return $browser->driver->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', ['cmd' => $command, 'params' => $params]);
    }

    private function beforeThePage(Browser $browser, ?string $source): void
    {
        foreach ($this->scripts as $id) {
            $this->cdp($browser, 'Page.removeScriptToEvaluateOnNewDocument', ['identifier' => $id]);
        }
        $this->scripts = $source === null ? [] : [$this->cdp($browser, 'Page.addScriptToEvaluateOnNewDocument', ['source' => $source])['identifier']];
    }

    /**
     * Opens the Style tab with every `style:sync` counted, every error the page throws kept from its first line
     * on, and a stored picture's delete held in window.__calls until window.__answer(status) (the page's question
     * answered by window.__yes). With $ai, the page's island says AI is on, as it does where a key is set: no
     * test may hold one, and the dialogs themselves are not needed to call what they call.
     */
    private function open(Browser $browser, string $sub, bool $ai = false): void
    {
        $this->beforeThePage($browser, '(function () { var ai = '.json_encode($ai).';'.<<<'JS'
            window.__syncs = 0; window.__removed = 0; window.__calls = []; window.__asked = []; window.__alerts = []; window.__errors = []; window.__yes = true;
            window.addEventListener('error', function (e) { window.__errors.push(String(e.message)); });
            window.addEventListener('unhandledrejection', function (e) { window.__errors.push(String(e.reason)); });
            document.addEventListener('style:sync', function () { window.__syncs++; });
            document.addEventListener('style:image-removed', function () { window.__removed++; window.__syncsAtRemoval = window.__syncs; });
            window.confirm = function (question) { window.__asked.push(question); return window.__yes; };
            window.alert = function (words) { window.__alerts.push(words); };
            var real = window.fetch;
            window.fetch = function (url, options) {
                if (! /\/delete-image/.test(String(url))) { return real.apply(this, arguments); }
                window.__calls.push({ url: String(url), method: options.method, headers: options.headers });
                return new Promise(function (resolve) {
                    window.__answer = function (status) { resolve(new Response('{}', { status: status })); };
                });
            };
            if (ai) {
                var island;
                Object.defineProperty(window, 'RoleEditConfig', { get: function () { return island; }, set: function (value) { value.ai = true; island = value; } });
            }
        })();
        JS);
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/'.$sub.'/edit?visit='.uniqid().'#section-style')
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->waitUntil('!! window.StyleStudio && window.StyleStudio.state.ready === true', 15)
            ->pause(150);
    }

    private function js(Browser $browser, string $expression)
    {
        return $browser->script('return '.$expression.';')[0];
    }

    private function act(Browser $browser, string $script, int $pause = 150): void
    {
        $browser->script($script);
        $browser->pause($pause);
    }

    private function press(Browser $browser, string $selector): void
    {
        $this->act($browser, 'document.querySelector('.json_encode($selector).').click();', 200);
    }

    /** Which of these are drawn, by the style the script writes: '' (or a value of its own) is drawn, none is not. */
    private function drawn(Browser $browser, array $ids): array
    {
        return $this->js($browser, json_encode($ids).'.filter(function (id) { var el = document.getElementById(id); return el && el.style.display !== "none" && ! el.hidden; })');
    }

    private function text(Browser $browser, string $id): string
    {
        return trim((string) $this->js($browser, 'document.getElementById('.json_encode($id).').textContent'));
    }

    /** How many times whoever draws from the fields was told, over what $do does. */
    private function syncs(Browser $browser, callable $do): int
    {
        $before = $this->js($browser, 'window.__syncs');
        $do();

        return $this->js($browser, 'window.__syncs') - $before;
    }

    /** One event, as the page would hear it from a field that has just been given a value. */
    private function say(Browser $browser, string $id, string $event, ?string $value = null): void
    {
        $this->act($browser, 'var f = document.getElementById('.json_encode($id).');'.($value === null ? '' : ' f.value = '.json_encode($value).';').' f.dispatchEvent(new Event('.json_encode($event).', { bubbles: true }));');
    }

    private function barText(Browser $browser): string
    {
        return trim(preg_replace('/\s+/', ' ', (string) $this->js($browser, 'document.querySelector("#form-save-bar .event-save-status").innerText')));
    }

    private function assertClean(Browser $browser): void
    {
        $this->assertSame([], $this->js($browser, 'window.FormKit.dirtySections()'));
        $this->assertSame(__('messages.no_unsaved_changes'), $this->barText($browser));
    }

    private function assertStyleDirty(Browser $browser): void
    {
        $this->assertSame(['section-style'], $this->js($browser, 'window.FormKit.dirtySections()'));
        $this->assertSame(__('messages.unsaved').': '.__('messages.schedule_style'), $this->barText($browser));
    }

    private function noErrors(Browser $browser): void
    {
        $this->assertSame([], $this->js($browser, 'window.__errors'));
    }

    /** A picture of this size on disk, and of this many bytes when that is asked (a PNG ends before what follows it). */
    private function picture(int $width, int $height, int $bytes = 0): string
    {
        $path = $this->files[] = sys_get_temp_dir().'/style-'.uniqid().'.png';
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 40, 120, 200));
        imagepng($image, $path);
        if ($bytes > filesize($path)) {
            file_put_contents($path, str_repeat("\0", $bytes - filesize($path)), FILE_APPEND);
        }

        return $path;
    }

    /** Chooses a file and waits until it is drawn and measured. */
    private function choose(Browser $browser, string $input, string $preview, string $path): void
    {
        $this->act($browser, 'var p = document.getElementById("'.$preview.'"); window.__was = p.getAttribute("src"); window.__drawn = false; p.addEventListener("load", function () { window.__drawn = true; }, { once: true });', 0);
        $browser->attach('#'.$input, $path)->waitUntil('window.__drawn && /^data:image/.test(document.getElementById("'.$preview.'").getAttribute("src"))', 10)->pause(350);
    }

    public function test_the_tab_opens_on_the_saved_look_and_that_is_no_change(): void
    {
        $this->role('ownlook', [
            'background' => 'gradient', 'background_colors' => '#112233, #445566', 'font_family' => 'Bangers',
            'timezone' => 'Europe/Paris', 'language_code' => 'fr', 'header_image' => 'none',
        ]);
        $this->role('hebrewlook', ['language_code' => 'he', 'font_family' => 'Bangers', 'background' => 'image', 'background_image' => 'Autumn', 'header_image' => 'logos']);
        $this->role('keptlook', ['background' => 'image', 'background_image' => 'Autumn', 'background_image_url' => 'demo_header_circus.jpg']);
        $this->role('auroralook', ['background' => 'aurora', 'header_style' => 'compact', 'header_image' => 'none']);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'ownlook');
            // A gradient that is none of the ready ones is the first choice, Custom, which is really chosen.
            $this->assertSame(['', 0], $this->js($browser, '(function () { var s = document.getElementById("background_colors"); return [s.value, s.selectedIndex]; })()'));
            $this->assertSame(['#112233', '#445566'], $this->js($browser, '["custom_color1", "custom_color2"].map(function (id) { return document.getElementById(id).value; })'));
            $this->assertSame(['Bangers', 'fr', 'Europe/Paris'], $this->js($browser, '["font_family", "language_code", "timezone"].map(function (id) { return document.getElementById(id).value; })'));
            $this->assertSame(['style_background_gradient', 'custom_colors'], $this->drawn($browser, [...self::PANES, 'custom_colors', 'aurora_custom_colors']));
            $this->assertSame(['style_header_image'], $this->drawn($browser, ['style_header_image', 'style_header_image_note', 'custom_header_input', 'logo_wall_settings']));
            $this->assertClean($browser);
            $this->noErrors($browser);

            // A face with no Hebrew letters gives way to one that has them. That is the page getting ready, not a change.
            $this->open($browser, 'hebrewlook');
            $this->assertNotSame('Bangers', $browser->value('#font_family'));
            $this->assertSame(0, $this->js($browser, 'document.getElementById("font_family").selectedIndex'));
            $this->assertSame(['style_background_image', 'background_builtin_note'], $this->drawn($browser, [...self::PANES, 'background_builtin_note', 'custom_image_input']));
            $this->assertSame(['style_header_image', 'logo_wall_settings'], $this->drawn($browser, ['style_header_image', 'style_header_image_note', 'custom_header_input', 'logo_wall_settings']));
            $this->assertClean($browser);
            $this->noErrors($browser);

            // A stored picture behind a built-in one is out of sight as the page opens.
            $this->open($browser, 'keptlook');
            $this->assertSame(['background_builtin_note'], $this->drawn($browser, ['background_image_existing', 'custom_image_input', 'background_builtin_note']));
            $this->assertClean($browser);

            $this->open($browser, 'auroralook');
            $this->assertSame(['style_background_aurora'], $this->drawn($browser, [...self::PANES, 'aurora_custom_colors']));
            $this->assertSame(['style_header_image_note'], $this->drawn($browser, ['style_header_image', 'style_header_image_note', 'custom_header_input', 'logo_wall_settings']));
            $this->assertClean($browser);
            $this->noErrors($browser);
        });
    }

    public function test_a_language_leaves_the_fonts_that_have_its_letters(): void
    {
        $this->role('fontlook', ['font_family' => 'Rubik']);
        $faces = json_decode(file_get_contents(storage_path('fonts.json')), true);
        $with = fn (string $subset) => array_values(array_filter($faces, fn ($face) => in_array($subset, $face['subsets'] ?? [])));
        $label = fn (array $list) => array_map(fn ($face) => [$face['value'], $face['label']], $list);
        $this->assertContains('Rubik', array_column($with('hebrew'), 'value'));

        $this->browse(function (Browser $browser) use ($faces, $with, $label) {
            $this->open($browser, 'fontlook');
            $offered = 'Array.prototype.map.call(document.getElementById("font_family").options, function (o) { return [o.value, o.textContent]; })';
            $this->assertSame($label($faces), $this->js($browser, $offered));
            $this->act($browser, 'window.__fontChanges = 0; document.getElementById("font_family").addEventListener("change", function () { window.__fontChanges++; });', 0);

            // The face that is chosen has these letters: it stays, and nothing says it changed.
            foreach (['he' => 'hebrew', 'ar' => 'arabic', 'ru' => 'cyrillic', 'en' => null] as $language => $subset) {
                $syncs = $this->syncs($browser, fn () => $this->say($browser, 'language_code', 'change', $language));
                $this->assertGreaterThanOrEqual(1, $syncs, $language);
                $this->assertSame($label($subset ? $with($subset) : $faces), $this->js($browser, $offered), $language);
                $this->assertSame('Rubik', $browser->value('#font_family'), $language);
            }
            $this->assertSame(0, $this->js($browser, 'window.__fontChanges'));

            // One that has not gives way to the first that has, and the tab is marked: this one is a change.
            $this->act($browser, 'document.getElementById("font_family").value = "Bangers";', 0);
            $this->say($browser, 'language_code', 'change', 'ar');
            $this->assertSame($with('arabic')[0]['value'], $browser->value('#font_family'));
            $this->assertSame(1, $this->js($browser, 'window.__fontChanges'));
            $this->assertContains('section-style', $this->js($browser, 'window.FormKit.dirtySections()'));
            $this->assertSame(1, $this->syncs($browser, fn () => $this->say($browser, 'font_family', 'change', $with('arabic')[1]['value'])));
            $this->noErrors($browser);
        });
    }

    public function test_each_background_opens_its_own_pane(): void
    {
        $this->role('panes', ['background_rotation' => 30]);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'panes');
            $this->assertSame(['style_background_solid'], $this->drawn($browser, self::PANES));
            foreach (['aurora', 'image', 'gradient', 'solid'] as $type) {
                $this->assertSame(1, $this->syncs($browser, fn () => $this->press($browser, '#background_type_'.$type)), $type);
                $this->assertSame(['style_background_'.$type], $this->drawn($browser, self::PANES));
            }
            $this->assertStyleDirty($browser);

            // Aurora asks for three colours of the owner's own on Custom alone, by either event.
            foreach (['input', 'change'] as $event) {
                $this->assertSame(1, $this->syncs($browser, fn () => $this->say($browser, 'aurora_palette', $event, 'custom')));
                $this->assertSame(['aurora_custom_colors'], $this->drawn($browser, ['aurora_custom_colors']));
                $this->say($browser, 'aurora_palette', $event, 'ember');
                $this->assertSame([], $this->drawn($browser, ['aurora_custom_colors']));
            }

            // And a gradient for two.
            foreach (['input', 'change'] as $event) {
                $this->assertSame(1, $this->syncs($browser, fn () => $this->say($browser, 'background_colors', $event, '')));
                $this->assertSame(['custom_colors'], $this->drawn($browser, ['custom_colors']));
                $this->act($browser, 'var s = document.getElementById("background_colors"); s.selectedIndex = 3; s.dispatchEvent(new Event("'.$event.'", { bubbles: true }));');
                $this->assertSame([], $this->drawn($browser, ['custom_colors']));
            }

            $this->assertSame(1, $this->syncs($browser, fn () => $this->say($browser, 'background_rotation', 'input', '215')));
            $this->assertSame('215°', $this->text($browser, 'rotation_value'));
            $this->assertSame(1, $this->syncs($browser, fn () => $this->say($browser, 'accent_color', 'input', '#ff8800')));

            // The admin's own light and dark: the preview starts in it.
            $dark = $this->js($browser, 'document.documentElement.classList.contains("dark")');
            $this->assertSame(1, $this->syncs($browser, fn () => $this->act($browser, 'document.documentElement.classList.toggle("dark");')));
            $this->act($browser, 'document.documentElement.classList.toggle("dark", '.json_encode($dark).');');
            $this->noErrors($browser);
        });
    }

    public function test_try_aurora_chooses_it_as_its_pill_would(): void
    {
        $this->role('trying', ['background' => 'image', 'background_image' => 'Autumn']);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'trying');
            $this->press($browser, '#style-tab-background');
            $this->act($browser, 'window.__pill = []; ["input", "change"].forEach(function (t) { document.getElementById("background_type_aurora").addEventListener(t, function (e) { window.__pill.push([t, e.bubbles]); }); });', 0);
            // The pill's change is heard by the page, and the button says it once more itself.
            $this->assertSame(2, $this->syncs($browser, fn () => $this->press($browser, '#background_builtin_note [data-action="try-aurora"]')));

            $this->assertTrue($this->js($browser, 'document.getElementById("background_type_aurora").checked'));
            $this->assertSame([['input', true], ['change', true]], $this->js($browser, 'window.__pill'));
            $this->assertSame(['style_background_aurora'], $this->drawn($browser, self::PANES));
            $this->assertSame('background_type_aurora', $this->js($browser, 'document.activeElement.id'));
            $this->assertStyleDirty($browser);

            // Chosen already: nothing is said twice, and the pane and the focus are put right.
            $this->act($browser, 'document.activeElement.blur(); document.getElementById("style_background_aurora").style.display = "none"; document.querySelector("#background_image_resolution_note [data-action=\"try-aurora\"]").click();');
            $this->assertCount(2, $this->js($browser, 'window.__pill'));
            $this->assertSame(['style_background_aurora'], $this->drawn($browser, self::PANES));
            $this->assertSame('background_type_aurora', $this->js($browser, 'document.activeElement.id'));
            $this->noErrors($browser);
        });
    }

    public function test_the_header_field_says_what_else_is_asked(): void
    {
        $this->role('headers', ['header_image' => 'none']);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'headers');
            $blocks = ['style_header_image', 'style_header_image_note', 'custom_header_input', 'logo_wall_settings'];
            foreach (['input', 'change'] as $event) {
                foreach (['logos' => ['style_header_image', 'logo_wall_settings'], '' => ['style_header_image', 'custom_header_input'], 'gradient' => ['style_header_image'], 'none' => ['style_header_image']] as $value => $drawn) {
                    $this->assertSame(1, $this->syncs($browser, fn () => $this->say($browser, 'header_image', $event, $value)));
                    $this->assertSame($drawn, $this->drawn($browser, $blocks), "{$event} {$value}");
                }
            }
            $this->assertSame(1, $this->syncs($browser, fn () => $this->press($browser, '#header_style_compact')));
            $this->assertSame(['style_header_image_note'], $this->drawn($browser, $blocks));
            $this->press($browser, '#header_style_banner');
            $this->assertSame(['style_header_image'], $this->drawn($browser, $blocks));

            $blocks = ['custom_image_input', 'background_builtin_note'];
            foreach (['input', 'change'] as $event) {
                $this->assertSame(1, $this->syncs($browser, fn () => $this->say($browser, 'background_image', $event, 'Autumn')));
                $this->assertSame(['background_builtin_note'], $this->drawn($browser, $blocks));
                $this->say($browser, 'background_image', $event, '');
                $this->assertSame(['custom_image_input'], $this->drawn($browser, $blocks));
            }
            $this->noErrors($browser);
        });
    }

    public function test_a_logo_is_chosen_warned_about_and_taken_back(): void
    {
        $this->role('logos', ['profile_image_url' => 'demo_profile_vinyl.jpg']);
        $this->role('nologo');

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'logos');
            $tile = ['profile_image_stored', 'profile_image_preview', 'profile_image_existing', 'profile_image_preview_clear'];
            $stored = ['profile_image_stored', 'profile_image_existing'];
            $pending = ['profile_image_preview', 'profile_image_preview_clear'];
            $empty = 'document.getElementById("profile_image_tile").classList.contains("is-empty")';
            $this->assertSame($stored, $this->drawn($browser, $tile));
            $this->assertFalse($this->js($browser, $empty));

            // The chooser is the file field's, from the tile and from the words beside it, and it leaves what was chosen alone.
            $this->act($browser, 'window.__chooser = 0; document.getElementById("profile_image").addEventListener("click", function (e) { e.preventDefault(); window.__chooser++; });', 0);
            $this->press($browser, '#profile_image_tile');
            $this->press($browser, '#profile_image_change');
            $this->assertSame(2, $this->js($browser, 'window.__chooser'));

            // A square of an ordinary size: in the tile in front of the stored one, with no warning.
            $square = $this->picture(300, 300);
            $this->choose($browser, 'profile_image', 'profile_image_preview', $square);
            $this->assertSame($pending, $this->drawn($browser, $tile));
            $this->assertSame('inline-block', $this->js($browser, 'document.getElementById("profile_image_preview_clear").style.display'));
            $this->assertSame(basename($square), $this->text($browser, 'profile_image_filename'));
            $this->assertSame([], $this->drawn($browser, ['profile_image_size_warning']));
            $this->assertStringStartsWith('data:image/png', $this->js($browser, 'window.StyleStudio.state.logo'));
            $this->assertStyleDirty($browser);

            // Large is over 2.5 MB: a file just under it is not.
            $this->choose($browser, 'profile_image', 'profile_image_preview', $this->picture(300, 300, 2_600_000));
            $this->assertSame(['', 'none'], $this->js($browser, '(function () { var w = document.getElementById("profile_image_size_warning"); return [w.textContent, w.style.display]; })()'));

            // Not a square, then not a square and too large, then too large alone, then neither.
            $warning = fn () => [$this->text($browser, 'profile_image_size_warning'), $this->js($browser, 'document.getElementById("profile_image_size_warning").style.display')];
            $this->choose($browser, 'profile_image', 'profile_image_preview', $this->picture(300, 200));
            $this->assertSame([__('messages.image_not_square'), 'block'], $warning());
            $this->choose($browser, 'profile_image', 'profile_image_preview', $this->picture(300, 200, 2_700_000));
            $this->assertSame([__('messages.image_size_warning').' '.__('messages.image_not_square'), 'block'], $warning());
            $this->choose($browser, 'profile_image', 'profile_image_preview', $this->picture(300, 300, 2_700_000));
            $this->assertSame([__('messages.image_size_warning'), 'block'], $warning());
            $this->choose($browser, 'profile_image', 'profile_image_preview', $square);
            $this->assertSame(['', 'none'], $warning());

            // Taken back: the stored one stands again.
            $syncs = $this->syncs($browser, fn () => $this->press($browser, '#profile_image_preview_clear button'));
            $this->assertSame(1, $syncs);
            $this->assertSame($stored, $this->drawn($browser, $tile));
            $this->assertSame(['', '', ''], $this->js($browser, '[document.getElementById("profile_image").value, document.getElementById("profile_image_filename").textContent, document.getElementById("profile_image_preview").getAttribute("src")]'));
            $this->assertStringContainsString('demo_profile_vinyl', $this->js($browser, 'window.StyleStudio.state.logo'));

            // A field emptied by the browser itself (a chooser confirmed with nothing in it) says the same, warning and all.
            $this->choose($browser, 'profile_image', 'profile_image_preview', $this->picture(300, 200));
            $this->assertSame('block', $warning()[1]);
            $this->assertGreaterThanOrEqual(1, $this->syncs($browser, fn () => $this->say($browser, 'profile_image', 'change', '')));
            $this->assertSame($stored, $this->drawn($browser, $tile));
            $this->assertSame(['', 'none'], $warning());
            $this->assertSame(['', ''], $this->js($browser, '[document.getElementById("profile_image_filename").textContent, document.getElementById("profile_image_preview").getAttribute("src")]'));
            $this->noErrors($browser);

            // With no logo stored the tile shows its own mark, before one is chosen and after it is taken back.
            $this->open($browser, 'nologo');
            $this->assertTrue($this->js($browser, $empty));
            $this->assertSame(__('messages.choose_file'), $this->text($browser, 'profile_image_change'));
            $this->choose($browser, 'profile_image', 'profile_image_preview', $square);
            $this->assertFalse($this->js($browser, $empty));
            $this->assertSame(__('messages.change'), $this->text($browser, 'profile_image_change'));
            $this->press($browser, '#profile_image_preview_clear button');
            $this->assertTrue($this->js($browser, $empty));
            $this->assertSame(__('messages.choose_file'), $this->text($browser, 'profile_image_change'));
            $this->noErrors($browser);
        });
    }

    public function test_a_header_and_a_background_are_chosen_measured_and_taken_back(): void
    {
        $this->role('pictures', ['background' => 'image', 'background_image' => 'Autumn', 'header_image' => 'none']);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'pictures');

            // A header arrives and is the choice; its Remove empties everything it filled.
            $header = $this->picture(900, 300, 2_700_000);
            $this->choose($browser, 'header_image_url', 'header_image_url_preview', $header);
            $this->assertSame(['', basename($header)], [$browser->value('#header_image'), $this->text($browser, 'header_image_url_filename')]);
            $this->assertSame(['header_image_url_preview_clear', 'custom_header_input'], $this->drawn($browser, ['header_image_url_preview_clear', 'custom_header_input']));
            $this->assertSame(__('messages.image_size_warning'), $this->text($browser, 'header_image_size_warning'));
            $this->assertStringStartsWith('data:image/png', $this->js($browser, 'window.StyleStudio.state.headerUpload'));
            $this->act($browser, 'var made = document.createElement("input"); made.type = "hidden"; made.id = "ai_header_image"; made.name = "ai_header_image"; document.getElementById("edit-form").appendChild(made);', 0);
            $this->assertSame(1, $this->syncs($browser, fn () => $this->press($browser, '#clear-header-file-btn')));
            $this->assertSame(['', '', '#', null, ''], $this->js($browser, '[document.getElementById("header_image_url").value, document.getElementById("header_image_url_filename").textContent, document.getElementById("header_image_url_preview").getAttribute("src"), document.getElementById("ai_header_image"), window.StyleStudio.state.headerUpload]'));
            $this->assertSame([], $this->drawn($browser, ['header_image_url_preview_clear']));

            // A background too narrow for a wide window, or standing up, is said to be, by its own width; one that is
            // neither is not. The note's sentence is about the picture, never about the built-in ones.
            $note = fn () => [$this->text($browser, 'background_image_resolution_note') === '' ? '' : trim($this->js($browser, 'document.querySelector("#background_image_resolution_note [data-resolution-text]").textContent')), $this->js($browser, 'document.getElementById("background_image_resolution_note").hidden')];
            $narrow = str_replace(':width', '800', __('messages.background_too_narrow'));
            $this->choose($browser, 'background_image_url', 'background_image_preview', $this->picture(800, 600));
            $this->assertSame('', $browser->value('#background_image'));
            $this->assertSame([$narrow, false], $note());
            $this->assertSame([], $this->drawn($browser, ['background_image_size_warning']));
            $this->choose($browser, 'background_image_url', 'background_image_preview', $this->picture(800, 900));
            $this->assertSame([$narrow.' '.__('messages.background_portrait'), false], $note());
            $this->choose($browser, 'background_image_url', 'background_image_preview', $this->picture(1920, 1920));
            $this->assertSame(['', true], $note());
            $this->choose($browser, 'background_image_url', 'background_image_preview', $this->picture(1920, 1921));
            $this->assertSame([__('messages.background_portrait'), false], $note());

            // Behind a built-in picture nothing is said, and it is said again when the owner's own is the choice.
            $this->say($browser, 'background_image', 'change', 'Autumn');
            $this->assertSame(['', true], $note());
            $this->say($browser, 'background_image', 'change', '');
            $this->assertSame([__('messages.background_portrait'), false], $note());
            // One the AI generator made has a size nobody picked.
            $this->act($browser, 'var made = document.createElement("input"); made.type = "hidden"; made.id = "ai_background_image"; made.name = "ai_background_image"; document.getElementById("edit-form").appendChild(made); document.getElementById("background_image").dispatchEvent(new Event("change", { bubbles: true }));');
            $this->assertSame(['', true], $note());
            $this->act($browser, 'document.getElementById("ai_background_image").remove(); document.getElementById("background_image").dispatchEvent(new Event("change", { bubbles: true }));');
            $this->assertFalse($note()[1]);

            // Taken back: the refusal, the note, the file and the picture.
            $this->choose($browser, 'background_image_url', 'background_image_preview', $this->picture(700, 600, 2_700_000));
            $this->assertSame([__('messages.image_size_warning'), ['background_image_size_warning']], [$this->text($browser, 'background_image_size_warning'), $this->drawn($browser, ['background_image_size_warning'])]);
            $this->act($browser, 'var made = document.createElement("input"); made.type = "hidden"; made.id = "ai_background_image"; document.getElementById("edit-form").appendChild(made);', 0);
            $this->press($browser, '[data-clear-file-input="background_image_url"]');
            $this->assertSame(['', '', '', '', null], $this->js($browser, '[document.getElementById("background_image_url").value, document.getElementById("background_image_url_filename").textContent, document.getElementById("background_image_preview").getAttribute("src"), document.getElementById("background_image_size_warning").textContent, document.getElementById("ai_background_image")]'));
            $this->assertSame([], $this->drawn($browser, ['background_image_size_warning', 'background_image_preview_clear', 'background_image_preview']));
            $this->assertSame(['', true], $note());

            // Chosen again after that, it is drawn again.
            $this->choose($browser, 'background_image_url', 'background_image_preview', $this->picture(1920, 1080));
            $this->assertSame(['background_image_preview_clear', 'background_image_preview'], $this->drawn($browser, ['background_image_preview_clear', 'background_image_preview']));
            $this->noErrors($browser);
        });
    }

    public function test_a_picture_still_on_its_way_is_measured_when_it_arrives(): void
    {
        $this->role('arriving', ['background' => 'image', 'background_image' => 'Autumn']);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'arriving');
            $this->choose($browser, 'background_image_url', 'background_image_preview', $this->picture(2000, 1000));
            $hidden = 'document.getElementById("background_image_resolution_note").hidden';
            $this->assertTrue($this->js($browser, $hidden));

            // The field is asked while the picture is not there yet; the size is said when it is, once.
            $small = 'data:image/png;base64,'.base64_encode(file_get_contents($this->picture(640, 480)));
            $this->act($browser, 'var p = document.getElementById("background_image_preview"); p.src = '.json_encode($small).'; document.getElementById("background_image").dispatchEvent(new Event("change", { bubbles: true })); window.__early = '.$hidden.';', 400);
            $this->assertTrue($this->js($browser, 'window.__early'));
            $this->assertFalse($this->js($browser, $hidden));
            $this->assertStringContainsString('640', $this->text($browser, 'background_image_resolution_note'));
            $this->noErrors($browser);
        });
    }

    public function test_a_stored_picture_is_deleted_after_the_question(): void
    {
        $role = $this->role('stored', [
            'profile_image_url' => 'demo_profile_vinyl.jpg', 'header_image' => '', 'header_image_url' => 'demo_header_bar.jpg',
            'background' => 'image', 'background_image' => '', 'background_image_url' => 'demo_header_circus.jpg',
        ]);

        $this->browse(function (Browser $browser) use ($role) {
            $this->open($browser, 'stored');
            $blocks = ['delete_header_image_button', 'custom_header_input', 'background_image_existing', 'custom_image_input', 'background_builtin_note'];
            $this->assertSame(['delete_header_image_button', 'background_image_existing'], $this->drawn($browser, $blocks));

            // Another choice puts the stored ones out of sight and keeps them.
            $this->say($browser, 'header_image', 'change', 'gradient');
            $this->say($browser, 'background_image', 'change', 'Autumn');
            $this->assertSame(['background_builtin_note'], $this->drawn($browser, $blocks));
            $this->say($browser, 'header_image', 'change', '');
            $this->say($browser, 'background_image', 'change', '');
            $this->assertSame(['delete_header_image_button', 'background_image_existing'], $this->drawn($browser, $blocks));

            // Asked, and answered no.
            $this->act($browser, 'window.__yes = false;', 0);
            $this->press($browser, '#profile_image_existing [data-delete-image-url]');
            $this->assertSame([__('messages.are_you_sure')], $this->js($browser, 'window.__asked'));
            $this->assertSame([], $this->js($browser, 'window.__calls'));

            // Yes, and the server refuses: it says so, and the picture stays.
            $this->act($browser, 'window.__yes = true;', 0);
            $this->press($browser, '#profile_image_existing [data-delete-image-url]');
            $call = $this->js($browser, 'window.__calls[0]');
            $this->assertStringEndsWith(route('role.delete_image', ['subdomain' => $role->subdomain, 'image_type' => 'profile'], false), $call['url']);
            $this->assertSame('DELETE', $call['method']);
            $this->assertSame($this->js($browser, 'document.querySelector("meta[name=csrf-token]").content'), $call['headers']['X-CSRF-TOKEN']);
            $this->assertSame('application/json', $call['headers']['Accept']);
            $this->act($browser, 'window.__answer(500);');
            $this->assertSame([__('messages.failed_to_delete_image')], $this->js($browser, 'window.__alerts'));
            $this->assertSame(['profile_image_stored', 'profile_image_existing'], $this->drawn($browser, ['profile_image_stored', 'profile_image_existing']));
            $this->assertSame(0, $this->js($browser, 'window.__removed'));

            // Deleted: the logo goes from its tile and from the preview with its block.
            $this->press($browser, '#profile_image_existing [data-delete-image-url]');
            $this->assertSame(1, $this->syncs($browser, fn () => $this->act($browser, 'window.__answer(200);', 250)));
            $this->assertSame([null, null], $this->js($browser, '[document.getElementById("profile_image_existing"), document.getElementById("profile_image_stored")]'));
            $this->assertTrue($this->js($browser, 'document.getElementById("profile_image_tile").classList.contains("is-empty")'));
            $this->assertSame('', $this->js($browser, 'window.StyleStudio.state.logo'));
            $this->assertSame(1, $this->js($browser, 'window.__removed'));

            // The background: its chooser is there again.
            $this->press($browser, '#background_image_existing [data-delete-image-url]');
            $this->act($browser, 'window.__answer(200);', 250);
            $this->assertNull($this->js($browser, 'document.getElementById("background_image_existing")'));
            $this->assertSame('', $this->js($browser, 'window.StyleStudio.state.backgroundUpload'));
            $this->assertSame(['delete_header_image_button', 'custom_image_input'], $this->drawn($browser, $blocks));

            // The header: the fields are read again before the wall is told, which then goes back to no picture.
            $this->press($browser, '#delete_header_image_button [data-delete-image-url]');
            $this->act($browser, 'window.__syncs = 0; window.__order = []; ["custom_header_input"].forEach(function (id) { new MutationObserver(function () { window.__order.push(document.getElementById(id).style.display); }).observe(document.getElementById(id), { attributes: true, attributeFilter: ["style"] }); }); window.__answer(200);', 300);
            $this->assertNull($this->js($browser, 'document.getElementById("delete_header_image_button")'));
            $this->assertSame(1, $this->js($browser, 'window.__syncsAtRemoval'));
            $this->assertSame('none', $browser->value('#header_image'));
            $this->assertStringContainsString('image_type=header', $this->js($browser, 'window.__calls[window.__calls.length - 1].url'));
            $this->assertSame([__('messages.failed_to_delete_image')], $this->js($browser, 'window.__alerts'));
            $this->noErrors($browser);

            // With another header chosen and not saved yet, the stored one's end leaves that one the choice, with its own block.
            $this->open($browser, 'stored');
            $this->choose($browser, 'header_image_url', 'header_image_url_preview', $this->picture(900, 300));
            $this->press($browser, '#delete_header_image_button [data-delete-image-url]');
            $this->act($browser, 'window.__answer(200);', 300);
            $this->assertSame('', $browser->value('#header_image'));
            $this->assertSame(['custom_header_input', 'header_image_url_preview_clear'], $this->drawn($browser, ['delete_header_image_button', 'custom_header_input', 'header_image_url_preview_clear']));
            $this->noErrors($browser);
        });
    }

    /** The wall's own Remove, under its pictures: the one an owner presses, for a picture not saved yet. */
    public function test_the_walls_remove_takes_back_a_picture_just_chosen(): void
    {
        $this->role('wallremove', ['background' => 'image', 'background_image' => 'Autumn', 'header_image' => 'none']);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'wallremove');
            foreach ([
                ['#style-tab-advanced', '#style-content-advanced', 'header_image_url', 'header_image_url_preview', 'header_image', 'none'],
                ['#style-tab-background', '#style-content-background', 'background_image_url', 'background_image_preview', 'background_image', ''],
            ] as [$row, $pane, $input, $preview, $field, $after]) {
                $this->press($browser, $row);
                $this->choose($browser, $input, $preview, $this->picture(2000, 900));
                $this->assertSame('', $browser->value('#'.$field), $field);
                $browser->waitFor($pane.' [data-own="remove"]', 5);
                $this->act($browser, 'document.querySelector("'.$pane.' [data-own=\"remove\"]").click();', 300);

                $this->assertSame([], $this->js($browser, 'window.__errors'), $field);
                $this->assertSame(['', 0], $this->js($browser, '[document.getElementById("'.$input.'").value, document.getElementById("'.$input.'").files.length]'), $field);
                $this->assertSame([], $this->drawn($browser, [$preview.'_clear']), $field);
                $this->assertSame($after, $browser->value('#'.$field), $field);
                $this->assertSame('', $this->js($browser, 'window.StyleStudio.state.'.($field === 'header_image' ? 'headerUpload' : 'backgroundUpload')), $field);
            }
        });
    }

    public function test_the_logo_walls_order_is_kept_as_it_is_dragged(): void
    {
        $role = $this->role('wallact', ['header_image' => 'logos']);
        foreach (['Attic', 'Basement', 'Cellar'] as $i => $name) {
            $venue = $this->role('wall'.strtolower($name), ['type' => 'venue', 'name' => $name, 'profile_image_url' => ['demo_profile_vinyl.jpg', 'demo_header_bar.jpg', 'demo_header_circus.jpg'][$i]]);
            $event = new Event;
            $event->forceFill(['user_id' => $this->owner->id, 'creator_role_id' => $role->id, 'name' => 'At '.$name, 'slug' => 'at-'.strtolower($name), 'starts_at' => now()->addDays(7 + $i)->format('Y-m-d H:i:s'), 'duration' => 2, 'is_draft' => false])->save();
            $event->roles()->attach([$role->id => ['is_accepted' => true], $venue->id => ['is_accepted' => true]]);
        }

        $this->browse(function (Browser $browser) use ($role) {
            $this->open($browser, 'wallact');
            $ids = 'Array.prototype.map.call(document.querySelectorAll("#logo-wall-list [data-role-id]"), function (r) { return r.dataset.roleId; })';
            $before = $this->js($browser, $ids);
            $this->assertCount(3, $before);
            $this->assertSame('', $browser->value('#logo_wall_order_input'));
            $this->assertSame(['.drag-handle', 150, 'opacity-50'], $this->js($browser, '(function () { var o = Sortable.get(document.getElementById("logo-wall-list")).options; return [o.handle, o.animation, o.ghostClass]; })()'));

            $logos = $this->js($browser, 'window.StyleStudio.state.logoWall.slice()');
            $drop = 'var list = document.getElementById("logo-wall-list"); list.insertBefore(list.lastElementChild, list.firstElementChild); Sortable.get(list).options.onEnd({});';
            $this->assertSame(1, $this->syncs($browser, fn () => $this->act($browser, $drop)));
            $after = [$before[2], $before[0], $before[1]];
            $this->assertSame($after, $this->js($browser, $ids));
            $this->assertSame(json_encode($after), $browser->value('#logo_wall_order_input'));
            $this->assertSame([$logos[2], $logos[0], $logos[1]], $this->js($browser, 'window.StyleStudio.state.logoWall.slice()'));
            $this->assertStyleDirty($browser);
            $this->noErrors($browser);

            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitForLocation('/wallact/schedule', 30);
            $stored = $role->fresh()->logo_wall_order;
            $this->assertSame($after, array_map([UrlUtils::class, 'encodeId'], is_array($stored) ? $stored : json_decode($stored, true)));
        });
    }

    public function test_the_ai_style_dialog_reads_the_fields_and_fills_them(): void
    {
        $this->role('aiplain', ['header_image' => 'none', 'short_description' => 'Songs for four']);
        $this->role('aifull', [
            'accent_color' => '#123456', 'font_family' => 'Bangers', 'profile_image_url' => 'demo_profile_vinyl.jpg',
            'header_image' => '', 'header_image_url' => 'demo_header_bar.jpg',
            'background' => 'image', 'background_image' => '', 'background_image_url' => 'demo_header_circus.jpg',
        ]);

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'aifull', true);
            $this->assertSame(['accent_color', 'font', 'profile_image', 'header_image', 'background_image'], $this->js($browser, 'window.getStyleCurrentValues()'));
            // A stored header behind another choice is not what the page shows.
            $this->say($browser, 'header_image', 'change', 'gradient');
            $this->assertNotContains('header_image', $this->js($browser, 'window.getStyleCurrentValues()'));

            $this->open($browser, 'aiplain', true);
            $this->assertSame([], $this->js($browser, 'window.getStyleCurrentValues()'));
            // A saved schedule's form has no field for its type, and the server knows it; a new one's says it.
            $asked = ['accent_color' => '#007bff', 'font_family' => 'Roboto', 'name' => 'Aiplain', 'type' => '', 'short_description' => 'Songs for four'];
            $this->assertEquals($asked, $this->js($browser, 'window.getStyleExtraData()'));
            $this->act($browser, self::TYPE_FIELD, 0);
            $this->assertEquals(['type' => 'curator'] + $asked, $this->js($browser, 'window.getStyleExtraData()'));
            foreach (['profile_image' => ['profile_image_preview', 'profile_image'], 'header_image_url' => ['header_image_url_preview', 'header_image'], 'background_image_url' => ['background_image_preview', 'background_image']] as $input => [$preview, $key]) {
                $this->choose($browser, $input, $preview, $this->picture(2000, 2000));
                $this->assertContains($key, $this->js($browser, 'window.getStyleCurrentValues()'));
            }

            // What the dialog hands over: the colour and the font, said as a person's change would be, in the open tab.
            $this->open($browser, 'aiplain', true);
            $this->press($browser, '#style-tab-background');
            $this->act($browser, self::HEAR, 0);
            $this->act($browser, 'window.handleAiStyleResults({ accent_color: "#ff8800", font_family: "Bangers" });', 250);
            $this->assertSame(['#ff8800', 'Bangers'], [$browser->value('#accent_color'), $browser->value('#font_family')]);
            $this->assertSame(['accent_color input', 'accent_color change', 'font_family input', 'font_family change', 'font_family action font-family-change'], $this->js($browser, 'window.__heard'));
            $this->assertTrue($this->js($browser, 'document.getElementById("style-content-background").hidden'), 'the row that was open is closed: what changed is above it');
            $this->assertStyleDirty($browser);
            $this->assertNull($this->js($browser, 'document.querySelector("[name^=ai_][name$=_image]")'));

            // Nothing in the answer changes nothing.
            $this->open($browser, 'aiplain', true);
            $this->assertSame(1, $this->syncs($browser, fn () => $this->act($browser, 'window.handleAiStyleResults({});')));
            $this->assertClean($browser);

            // The pictures: each a hidden field with the file's name, drawn as one just chosen, and the choice of its own field.
            $url = fn (string $name) => '/images/demo/'.$name;
            $given = fn (string $n) => ['profile_image_url' => $url('demo_profile_vinyl.jpg'), 'profile_image_filename' => 'logo-'.$n.'.png', 'header_image_url' => $url('demo_header_bar.jpg'), 'header_image_filename' => 'header-'.$n.'.png', 'background_image_url' => $url('demo_header_circus.jpg'), 'background_image_filename' => 'ground-'.$n.'.png'];
            $made = 'Array.prototype.map.call(document.getElementById("edit-form").querySelectorAll("#ai_profile_image, #ai_header_image, #ai_background_image"), function (f) { return [f.type, f.name, f.value]; })';
            $this->act($browser, self::HEAR, 0);
            $this->act($browser, 'document.getElementById("background_image").value = "Autumn"; window.__choice = {}; ["header_image", "background_image"].forEach(function (id) { document.getElementById(id).addEventListener("change", function (e) { if (! (id in window.__choice)) { window.__choice[id] = e.target.value; } }); });', 0);
            foreach (['one', 'two'] as $n) {
                $this->act($browser, 'window.__heard = []; window.handleAiStyleResults('.json_encode($given($n)).');', 350);
                $this->assertSame([['hidden', 'ai_profile_image', "logo-{$n}.png"], ['hidden', 'ai_header_image', "header-{$n}.png"], ['hidden', 'ai_background_image', "ground-{$n}.png"]], $this->js($browser, $made));
            }
            $this->assertSame(['', ''], $this->js($browser, '[window.__choice.header_image, window.__choice.background_image]'), 'the dialog makes its pictures the choice, before the walls hear of them');
            $this->assertSame(['', ''], [$browser->value('#header_image'), $browser->value('#background_image')]);
            $this->assertTrue($this->js($browser, 'document.getElementById("background_type_image").checked'));
            $this->assertSame(['header_image change', 'background_type_image change', 'background_image change'], $this->js($browser, 'window.__heard'));
            $this->assertSame(['profile_image_preview', 'profile_image_preview_clear', 'header_image_url_preview_clear', 'custom_header_input', 'background_image_preview_clear', 'custom_image_input', 'style_background_image'], $this->drawn($browser, ['profile_image_preview', 'profile_image_preview_clear', 'header_image_url_preview_clear', 'custom_header_input', 'background_image_preview_clear', 'custom_image_input', 'style_background_image']));
            $this->assertSame([$url('demo_profile_vinyl.jpg'), $url('demo_header_bar.jpg'), $url('demo_header_circus.jpg')], $this->js($browser, '["logo", "headerUpload", "backgroundUpload"].map(function (k) { return window.StyleStudio.state[k]; })'));
            // It draws them at 16:9 and under 1920 wide: nobody picked that size, so nothing is said about it.
            $this->assertSame([], $this->drawn($browser, ['background_image_resolution_note']));
            $this->assertStyleDirty($browser);

            // Taken back, the generator's picture is not in the form either.
            $this->press($browser, '#profile_image_preview_clear button');
            $this->press($browser, '#clear-header-file-btn');
            $this->press($browser, '[data-clear-file-input="background_image_url"]');
            $this->assertSame([], $this->js($browser, $made));
            $this->noErrors($browser);

            // A logo alone changes no field a person could: the tab is unsaved all the same.
            $this->open($browser, 'aiplain', true);
            $this->act($browser, 'window.handleAiStyleResults('.json_encode(array_slice($given('four'), 0, 2)).');', 250);
            $this->assertStyleDirty($browser);

            // A header in the place of the owner's own: the row's line shows the new one.
            $this->open($browser, 'aifull', true);
            $chip = '(document.querySelector("[data-summary=\\"style:advanced\\"] .event-row-chip") || { style: {} }).style.background';
            $this->assertStringContainsString('demo_header_bar', (string) $this->js($browser, $chip));
            $this->act($browser, 'window.handleAiStyleResults('.json_encode(['header_image_url' => $url('demo_header_circus.jpg'), 'header_image_filename' => 'header-five.png']).');', 350);
            $this->assertStringContainsString('demo_header_circus', (string) $this->js($browser, $chip));

            // An address with no file is not a picture; one over a stored picture stands in front of it.
            $this->open($browser, 'aifull', true);
            $this->act($browser, 'window.handleAiStyleResults({ profile_image_url: "/a.png", header_image_url: "/b.png", background_image_url: "/c.png" });');
            $this->assertSame([], $this->js($browser, $made));
            $this->assertClean($browser);
            $this->act($browser, 'window.handleAiStyleResults('.json_encode($given('three')).');', 350);
            $this->assertSame(['custom_header_input', 'custom_image_input'], $this->drawn($browser, ['custom_header_input', 'custom_image_input']));
            $this->assertStyleDirty($browser);
            $this->noErrors($browser);
        });
    }

    public function test_the_ai_details_dialog_reads_the_words_and_writes_them(): void
    {
        $this->role('aiwords', ['type' => 'venue', 'short_description' => 'A room', 'description' => 'By the **river**']);
        $this->role('aiblank');

        $this->browse(function (Browser $browser) {
            $this->open($browser, 'aiblank', true);
            $this->assertSame([], $this->js($browser, 'window.getScheduleDetailsCurrentValues()'));
            $this->act($browser, 'document.getElementById("short_description").value = "  ";', 0);
            $this->assertSame([], $this->js($browser, 'window.getScheduleDetailsCurrentValues()'));

            $this->act($browser, 'window.handleAiScheduleDetailsResults({ short_description: "One line" });');
            $this->assertSame(['section-details'], $this->js($browser, 'window.FormKit.dirtySections()'));

            $this->open($browser, 'aiwords', true);
            $browser->waitUntil('!! document.getElementById("description")._easyMDE', 10);
            $this->assertSame(['short_description', 'description'], $this->js($browser, 'window.getScheduleDetailsCurrentValues()'));
            $asked = ['name' => 'Aiwords', 'short_description' => 'A room', 'type' => '', 'description' => 'By the **river**'];
            $this->assertEquals($asked, $this->js($browser, 'window.getScheduleDetailsExtraData()'));
            $this->act($browser, self::TYPE_FIELD, 0);
            $this->assertEquals(['type' => 'curator'] + $asked, $this->js($browser, 'window.getScheduleDetailsExtraData()'));
            // What is in the editor, not what the field was opened with.
            $this->act($browser, 'document.getElementById("description")._easyMDE.value("Typed just now"); document.getElementById("description").value = "Stale";', 0);
            $this->assertSame('Typed just now', $this->js($browser, 'window.getScheduleDetailsExtraData().description'));

            $this->act($browser, 'window.handleAiScheduleDetailsResults({});');
            $this->assertSame(['A room', 'Typed just now'], $this->js($browser, '[document.getElementById("short_description").value, document.getElementById("description")._easyMDE.value()]'));
            $this->act($browser, 'window.handleAiScheduleDetailsResults({ short_description: "Two rooms", description: "Over the *bridge*" });', 250);
            $this->assertSame(['Two rooms', 'Over the *bridge*'], $this->js($browser, '[document.getElementById("short_description").value, document.getElementById("description")._easyMDE.value()]'));
            $this->assertContains('section-details', $this->js($browser, 'window.FormKit.dirtySections()'));

            // Without the editor the field itself is read and written.
            $this->act($browser, 'var field = document.getElementById("description"); field._easyMDE = null; field.value = "Plain";', 0);
            $this->assertSame('Plain', $this->js($browser, 'window.getScheduleDetailsExtraData().description'));
            $this->assertSame(['short_description', 'description'], $this->js($browser, 'window.getScheduleDetailsCurrentValues()'));
            $this->act($browser, 'window.handleAiScheduleDetailsResults({ short_description: "Three rooms" });', 0);
            $this->assertSame('Plain', $browser->value('#description'));
            $this->act($browser, 'window.handleAiScheduleDetailsResults({ description: "Plainer" });', 0);
            $this->assertSame('Plainer', $browser->value('#description'));
            $this->noErrors($browser);
        });
    }
}
