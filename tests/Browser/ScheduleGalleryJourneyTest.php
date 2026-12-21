<?php

namespace Tests\Browser;

use App\Models\GalleryImage;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The schedule form's photo gallery (Page content > Gallery), an editor started as an island of its own inside
 * the form, as an owner uses it: it starts with the stored photos and the row's line counts them; a photo added
 * is uploaded at once, counted, said to be unsaved and makes the tab a change; Save waits for a photo still on
 * its way (the save bar says so, and a second press waits with it) and then saves it; and a photo that could not
 * be uploaded stops the save, says so, and opens Page content > Gallery where it can be retried or removed.
 */
class ScheduleGalleryJourneyTest extends DuskTestCase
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
            'subdomain' => 'galleryvenue', 'user_id' => $this->owner->id, 'type' => 'venue', 'name' => 'Gallery Venue',
            'email' => 'galleryvenue@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'),
            'address1' => '1 Main Street', 'city' => 'Springfield', 'country_code' => 'us',
        ])->save();
        $venue->users()->attach($this->owner->id, ['level' => 'owner']);
        $this->venue = $venue->fresh();
    }

    private function stored(): GalleryImage
    {
        return GalleryImage::create(['role_id' => $this->venue->id, 'user_id' => $this->owner->id, 'filename' => 'gallery_stored.jpg', 'width' => 1200, 'height' => 800, 'sort_order' => 0]);
    }

    /** The committed photos of the schedule, in order. */
    private function committed(): array
    {
        return GalleryImage::where('role_id', $this->venue->id)->whereNull('draft_token')->orderBy('sort_order')->pluck('id')->all();
    }

    private function open(Browser $browser, string $hash = 'page-tab-gallery'): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/galleryvenue/edit?visit='.uniqid().'#'.$hash)
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->pause(300);
        // Every error, every word the save bar is told, and the gallery's uploads (held on request).
        $browser->script('
            window.__errors = []; window.__saving = []; window.__held = []; window.__hold = false; window.__uploads = 0;
            window.addEventListener("error", function (e) { window.__errors.push(String(e.message)); });
            window.addEventListener("unhandledrejection", function (e) { window.__errors.push("rejection " + String(e.reason)); });
            document.addEventListener("formkit:saving", function (e) { window.__saving.push(JSON.stringify(e.detail)); });
            var realOpen = XMLHttpRequest.prototype.open, realSend = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url) { this.__url = String(url); return realOpen.apply(this, arguments); };
            XMLHttpRequest.prototype.send = function (body) {
                if (this.__url.indexOf("/gallery/upload") !== -1) {
                    window.__uploads++;
                    if (window.__hold) { window.__held.push({ xhr: this, body: body }); return; }
                }
                return realSend.apply(this, arguments);
            };
            window.__release = function () { window.__held.splice(0).forEach(function (h) { realSend.call(h.xhr, h.body); }); };
            window.__fail = function () { window.__held.splice(0).forEach(function (h) { h.xhr.onerror(); }); };
        ');
    }

    private function js(Browser $browser, string $expression)
    {
        return $browser->script('return '.$expression.';')[0];
    }

    /** Hands the editor a real one-pixel PNG, the way its file box does. */
    private function addPhoto(Browser $browser, string $name = 'one.png'): void
    {
        $browser->script('
            var input = document.querySelector("#gallery-editor-app input[type=file]");
            var b = atob("'.self::PNG.'");
            var u = new Uint8Array(b.length);
            for (var i = 0; i < b.length; i++) { u[i] = b.charCodeAt(i); }
            var dt = new DataTransfer();
            dt.items.add(new File([u], '.json_encode($name).', { type: "image/png" }));
            input.files = dt.files;
            input.dispatchEvent(new Event("change", { bubbles: true }));
        ');
    }

    private function state(Browser $browser): array
    {
        $state = $this->js($browser, '(function () {
            var app = document.getElementById("gallery-editor-app");
            var field = document.querySelector("#gallery-editor-app input[name=gallery_images]");
            var token = document.querySelector("#gallery-editor-app input[name=gallery_draft_token]");
            var dot = document.querySelector("a[data-section=section-page] .section-nav-dot");
            return {
                mounted: app.dataset.mounted || null,
                tiles: document.querySelectorAll("#gallery-editor-app .es-gallery-tile").length,
                posted: field ? JSON.parse(field.value).length : null,
                token: token ? /^[0-9a-f]{32}$/.test(token.value) : null,
                summary: document.querySelector(\'[data-summary="page:gallery"]\').textContent.trim(),
                bar: document.querySelector("#form-save-bar .event-save-status").innerText.replace(/\s+/g, " ").trim(),
                dirty: !! dot && getComputedStyle(dot).display !== "none",
                editor: app.innerText.replace(/\s+/g, " "),
                errors: window.__errors.slice(),
            };
        })()');
        ksort($state);

        return $state;
    }

    private function onPage(Browser $browser): bool
    {
        return str_ends_with(parse_url($browser->driver->getCurrentURL(), PHP_URL_PATH), '/galleryvenue/edit');
    }

    public function test_a_photo_added_is_uploaded_counted_and_saved(): void
    {
        $first = $this->stored();

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $state = $this->state($browser);
            $this->assertSame(['1', 1, 1, true, trans_choice('messages.gallery_photo_count', 1, ['count' => 1]), 'No unsaved changes', false, []],
                [$state['mounted'], $state['tiles'], $state['posted'], $state['token'], $state['summary'], $state['bar'], $state['dirty'], $state['errors']]);
            $this->assertStringNotContainsString(__('messages.gallery_unsaved_schedule'), $state['editor']);

            $this->addPhoto($browser);
            $browser->waitUntil('JSON.parse(document.querySelector("#gallery-editor-app input[name=gallery_images]").value).length === 2', 20)->pause(300);
            $state = $this->state($browser);
            $this->assertSame([2, 2, trans_choice('messages.gallery_photo_count', 2, ['count' => 2]), 'Unsaved: Page content', true, []],
                [$state['tiles'], $state['posted'], $state['summary'], $state['bar'], $state['dirty'], $state['errors']]);
            $this->assertStringContainsString(__('messages.gallery_unsaved_schedule'), $state['editor']);
            $this->assertSame(1, $this->js($browser, 'window.__uploads'));

            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitForLocation('/galleryvenue/schedule', 30);
        });

        $committed = $this->committed();
        $this->assertCount(2, $committed);
        $this->assertSame($first->id, $committed[0]);
    }

    public function test_save_waits_for_a_photo_still_uploading(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $state = $this->state($browser);
            $this->assertSame(['1', 0, 0, __('messages.gallery_add_first')], [$state['mounted'], $state['tiles'], $state['posted'], $state['summary']]);
            $browser->script('window.__hold = true;');
            $this->addPhoto($browser);
            $browser->waitUntil('window.__held.length === 1', 20);
            $this->assertSame('Unsaved: Page content', $this->state($browser)['bar'], 'a photo on its way is already a change');

            // Save waits, and the bar says what for.
            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->pause(400);
            $waiting = str_replace(':count', '1', __('messages.gallery_finishing'));
            $this->assertSame([json_encode(['saving' => true, 'waiting' => $waiting])], $this->js($browser, 'window.__saving'));
            $this->assertStringContainsString($waiting, $this->js($browser, 'document.getElementById("form-save-bar").innerText'));
            $this->assertTrue($this->onPage($browser));

            // A second press waits with the first.
            $browser->script('document.getElementById("edit-form").requestSubmit();');
            $browser->pause(400);
            $this->assertCount(1, $this->js($browser, 'window.__saving'));
            $this->assertTrue($this->onPage($browser));
            $this->assertSame([], $this->state($browser)['errors']);

            // The photo arrives, and the save goes on by itself.
            $browser->script('window.__release();');
            $browser->waitForLocation('/galleryvenue/schedule', 30);
        });

        $this->assertCount(1, $this->committed());
    }

    public function test_a_photo_that_failed_stops_the_save_and_opens_its_row(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->script('window.__hold = true;');
            $this->addPhoto($browser);
            $browser->waitUntil('window.__held.length === 1', 20);

            // Another row of Page content opened, so Gallery's is closed; then saved from another tab.
            $browser->script('document.querySelector(\'button[data-row-group="page"][data-tab="videos"]\').click();');
            $browser->pause(300);
            $this->assertTrue((bool) $this->js($browser, 'document.getElementById("page-tab-gallery").hidden'), 'sanity check: the gallery row is closed');
            $browser->script('document.querySelector(\'a[data-section="section-details"]\').click();');
            $browser->waitUntil('document.getElementById("section-details").style.display === "block"', 10);
            $this->assertFalse((bool) $this->js($browser, '! document.getElementById("page-tab-gallery").hidden && document.getElementById("page-tab-gallery").offsetParent !== null'));
            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->pause(300);
            $browser->script('window.__fail();');
            $browser->pause(800);

            $this->assertTrue($this->onPage($browser), 'not saved');
            $waiting = str_replace(':count', '1', __('messages.gallery_finishing'));
            $this->assertSame([json_encode(['saving' => true, 'waiting' => $waiting]), json_encode(['saving' => false])], $this->js($browser, 'window.__saving'));
            $this->assertSame('section-page', $this->js($browser, 'Array.prototype.filter.call(document.querySelectorAll(".section-content"), function (s) { return s.style.display === "block"; }).map(function (s) { return s.id; }).join(",")'));
            $this->assertTrue((bool) $this->js($browser, '! document.getElementById("page-tab-gallery").hidden && document.getElementById("page-tab-gallery").offsetParent !== null'), 'Page content > Gallery is open');
            $state = $this->state($browser);
            $this->assertStringContainsString(str_replace(':count', '1', __('messages.gallery_failed_before_save')), $state['editor']);
            $this->assertSame([1, 0, []], [$state['tiles'], $state['posted'], $state['errors']]);
            $this->assertSame(1, $this->js($browser, 'window.__uploads'));

            // The next save waits again for a photo on its way.
            $this->addPhoto($browser, 'two.png');
            $browser->waitUntil('window.__held.length === 1', 20);
            $browser->script('document.getElementById("edit-form").requestSubmit();');
            $browser->pause(400);
            $this->assertSame(json_encode(['saving' => true, 'waiting' => $waiting]), $this->js($browser, 'window.__saving[2]'));
            $this->assertTrue($this->onPage($browser));
            $browser->script('window._skipUnsavedWarning = true;');
        });

        $this->assertSame([], $this->committed());
    }

    public function test_a_stored_photo_taken_off_is_removed_by_save(): void
    {
        $this->stored();

        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $browser->script('document.querySelector(\'#gallery-editor-app .es-gallery-tile button[aria-label^="\' + '.json_encode(__('messages.gallery_remove')).' + \'"]\').click();');
            $browser->pause(400);
            $state = $this->state($browser);
            $this->assertSame([0, 0, __('messages.gallery_add_first'), 'Unsaved: Page content', true, []],
                [$state['tiles'], $state['posted'], $state['summary'], $state['bar'], $state['dirty'], $state['errors']]);

            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitForLocation('/galleryvenue/schedule', 30);
        });

        $this->assertSame([], $this->committed());
    }
}
