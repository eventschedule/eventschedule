<?php

namespace Tests\Browser;

use App\Models\Event;
use App\Models\EventSeatingMap;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Services\Seating\SeatingMapService;
use App\Utils\UrlUtils;
use Facebook\WebDriver\WebDriverBy;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\Browser\Traits\AccountSetupTrait;
use Tests\DuskTestCase;

/**
 * The three allocated-seating screens, in a real browser.
 *
 * Every one of them is a Vue app that a Feature test cannot reach: the designer holds the whole
 * plan client-side until Save, the picker mounts itself into a placeholder rendered by a different
 * Vue runtime, and the box office repaints from a poll. A build error, a failed mount or a broken
 * bundle leaves all three rendering an empty div and returning 200 - which is exactly what the
 * Feature suite would call a pass.
 *
 * Each journey therefore ends on a database assertion rather than on pixels: what matters is that
 * clicking through the screen wrote the row it claims to have written.
 */
class SeatingTest extends DuskTestCase
{
    use AccountSetupTrait;
    use DatabaseTruncation;

    /**
     * A plan with one section of six seats, written directly.
     *
     * Building it through the designer is test one's job; the other two need a house to sell, not
     * another pass over the same screen.
     *
     * `$withCircle` adds a SECOND section, which only the removal journey wants. The designer
     * auto-selects `sections[0]` on load, so a plan with one section cannot tell "the press
     * selected it" from "it was already selected" - see that test.
     */
    private function makePlan(Role $role, int $rows = 1, bool $withCircle = false): SeatingPlan
    {
        $plan = SeatingPlan::create(['role_id' => $role->id, 'name' => 'Main House']);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground', 'position' => 0]);
        $section = SeatingSection::create([
            'seating_plan_id' => $plan->id, 'seating_level_id' => $level->id,
            'name' => 'Stalls', 'band' => 'Stalls', 'kind' => 'seated', 'position' => 0,
            'color' => '#4E81FA', 'x' => 40, 'y' => 40,
        ]);

        $this->fillSection($plan, $section, $rows);

        if ($withCircle) {
            // TWO rows, and six seats to a row. Even x even is what puts the section box's CENTRE
            // in the gap between four seats rather than on top of one, which is what lets a real
            // press land on section background - the same geometry the drag journey above relies
            // on. At 26 x 30 spacing the centre sits 13 units clear horizontally and 15
            // vertically, against a seat radius of 8. Make either number odd and the press hits a
            // seat, `onSeatDown` wins, and the failure reads as "the wrong section was selected".
            //
            // `y` 200 keeps it well clear of the stalls, so neither box overlaps the other.
            $circle = SeatingSection::create([
                'seating_plan_id' => $plan->id, 'seating_level_id' => $level->id,
                'name' => 'Circle', 'band' => 'Circle', 'kind' => 'seated', 'position' => 1,
                'color' => '#22D3EE', 'x' => 40, 'y' => 200,
            ]);

            $this->fillSection($plan, $circle, 2);
        }

        return $plan->fresh();
    }

    /** Six seats to a row, `$rows` rows, spaced the way the designer's own presets space them. */
    private function fillSection(SeatingPlan $plan, SeatingSection $section, int $rows): void
    {
        for ($rp = 1; $rp <= $rows; $rp++) {
            for ($n = 1; $n <= 6; $n++) {
                SeatingSeat::create([
                    'seating_plan_id' => $plan->id, 'seating_section_id' => $section->id,
                    'row_label' => chr(64 + $rp), 'row_position' => $rp, 'seat_label' => (string) $n,
                    'position' => $n, 'x' => $n * 26, 'y' => ($rp - 1) * 30, 'kind' => 'standard',
                ]);
            }
        }
    }

    /**
     * A real click on a seat, then the seat's own answer. toggle() sets aria-pressed the moment it
     * runs, before the hold goes out, so this proves the click arrived without waiting on the
     * server; a fixed pause after the click proved nothing and raced the next one.
     */
    private function pressSeat(Browser $browser, int $seatId, bool $selected = true): void
    {
        $seat = '#seat-1-'.$seatId;

        $browser->scrollIntoView($seat)->click($seat);
        $browser->waitUntil('document.querySelector('.json_encode($seat).').getAttribute("aria-pressed") === "'.($selected ? 'true' : 'false').'"', 10);
    }

    /**
     * Turn the trait's plain ticketed event into an allocated one.
     *
     * The band on the ticket is what makes it allocated - without it the form renders the ordinary
     * quantity select and the picker never mounts.
     *
     * @return array{0: Event, 1: SeatingPlan}
     */
    private function makeSeated(string $slug = 'talent', int $rows = 1, bool $withCircle = false): array
    {
        $role = Role::subdomain($slug)->firstOrFail();

        // The plan lives on the VENUE even when the event is the talent's - plan routes are
        // venue-only, and the occurrence designer resolves through the subdomain in the URL.
        $venue = Role::subdomain('venue')->firstOrFail();
        $this->upgradeToEnterprise('venue');
        $this->upgradeToEnterprise($slug);
        $plan = $this->makePlan($venue->fresh(), $rows, $withCircle);

        $event = $role->events()->latest('events.id')->firstOrFail();
        $event->seating_plan_id = $plan->id;
        $event->save();

        $ticket = $event->tickets()->firstOrFail();
        $ticket->seating_band = 'Stalls';
        $ticket->save();

        return [$event->fresh(), $plan];
    }

    /**
     * The designer: build a house from a preset and save it.
     *
     * Nothing exists server-side until Save fires one PUT carrying the whole structure, so a plan
     * with sections and seats in the database is proof the client state survived the round trip.
     */
    public function test_the_designer_saves_the_plan_it_drew(): void
    {
        $this->browse(function (Browser $browser) {
            $this->setupTestAccount($browser);
            // A VENUE schedule: seating plans are a drawing of a room, so the Seating tab and
            // every plan route are venue-only.
            $this->createTestVenue($browser);
            $this->upgradeToEnterprise('venue');

            // Creating a plan redirects straight into the designer.
            // The tab has no name field: New plan creates an "Untitled plan" and redirects into
            // the designer, where the toolbar's name box is focused and selected.
            $browser->visit('/venue/seating')
                ->waitFor('form[action*="/seating"] button[type="submit"]', 15);
            // assertPathIs does not wait - it reads getCurrentURL() once - and the URL only
            // becomes .../design after POST -> 302 -> GET. waitForReload watches for the new
            // document, which is what the rest of this suite does after a requestSubmit().
            $browser->waitForReload(function (Browser $b) {
                $b->script('document.querySelector(\'form[action*="/seating"] button[type="submit"]\').form.requestSubmit();');
            }, 20);

            // #seating-loading is v-if="loading" INSIDE the component, so waiting for it to go
            // before Vue has mounted passes instantly and proves nothing. Mount first, load second.
            $browser->assertPathIs('/venue/seating/*/design')
                ->waitFor('#seating-designer', 20)
                ->waitUntilMissing('#seating-loading', 20)
                ->waitFor('button[data-preset="theatre"]', 20);

            // The empty state offers presets rather than a blank canvas. Theatre lays out stalls
            // and a balcony and generates the rows for both.
            $browser->script('document.querySelector(\'button[data-preset="theatre"]\').click();');

            // The preset only touches client state, so the toolbar must say so before saving.
            $browser->waitFor('#seating-dirty', 15);

            // Naming happens HERE now, not on the tab: New plan creates an "Untitled plan" and
            // the designer's toolbar box is where it gets its real name.
            $browser->assertPresent('#seating-plan-name')
                ->type('#seating-plan-name', 'Main House');

            // Save posts whatever the box holds when it is pressed, so wait for the box to hold the
            // name. A fixed pause here let Save go with the keystrokes still on their way.
            $browser->waitUntil('document.getElementById("seating-plan-name").value === "Main House"', 10);

            $browser->script('document.querySelector(\'#seating-save\').click();');

            // Save clears the dirty flag once the PUT comes back OK - a precise signal, where a
            // fixed pause would pass a save that silently failed.
            $browser->waitUntilMissing('#seating-dirty', 30)
                ->assertMissing('#seating-error');

            $role = Role::subdomain('venue')->firstOrFail();
            $plan = SeatingPlan::where('role_id', $role->id)->firstOrFail();

            $this->assertSame('Main House', $plan->name, 'the name typed in the designer never saved');
            $this->assertGreaterThan(1, SeatingLevel::where('seating_plan_id', $plan->id)->count(), 'the balcony never saved');
            $this->assertGreaterThan(0, SeatingSection::where('seating_plan_id', $plan->id)->count());
            $this->assertGreaterThan(20, SeatingSeat::where('seating_plan_id', $plan->id)->count(), 'the generated rows never saved');
        });
    }

    /**
     * Dragging a section moves the section, and ONLY the section.
     *
     * The shared viewport pans on `pointerdown` on the <svg>, and the draggable elements stop
     * `pointerdown` of their own. They were on `mousedown` once, which is a DIFFERENT event that
     * fired second, so for one commit a press on a section started a pan as well and the whole view
     * slid out from under the thing being dragged. What separates them now is the child's `.stop`
     * plus `if (! panFromChildren && evt.target !== evt.currentTarget) return;` in
     * seat-map-viewport.js - not the event type. Nothing else can catch this: a Feature test cannot
     * reach a drag, and the journey above drives the screen through script() clicks.
     *
     * Reads the two `transform` attributes rather than component state, because a <script setup>
     * SFC exposes nothing on the proxy in a production build.
     */
    public function test_dragging_a_section_does_not_pan_the_canvas(): void
    {
        $this->browse(function (Browser $browser) {
            $this->setupTestAccount($browser);
            // A VENUE schedule: seating plans are a drawing of a room, so the Seating tab and
            // every plan route are venue-only.
            $this->createTestVenue($browser);
            $this->upgradeToEnterprise('venue');

            // The tab has no name field: New plan creates an "Untitled plan" and redirects into
            // the designer, where the toolbar's name box is focused and selected.
            $browser->visit('/venue/seating')
                ->waitFor('form[action*="/seating"] button[type="submit"]', 15);
            $browser->waitForReload(function (Browser $b) {
                $b->script('document.querySelector(\'form[action*="/seating"] button[type="submit"]\').form.requestSubmit();');
            }, 20);

            // One level, one section - the least there is to grab hold of. The presets are not
            // offered until the plan has loaded, so clicking one cannot be undone by the fetch -
            // but only if the wait for that load happens after Vue has mounted.
            $browser->assertPathIs('/venue/seating/*/design')
                ->waitFor('#seating-designer', 20)
                ->waitUntilMissing('#seating-loading', 20)
                ->waitFor('button[data-preset="rows"]', 20);
            $browser->script('document.querySelector(\'button[data-preset="rows"]\').click();');
            // The preset only touches client state, so the toolbar saying so is proof the layout
            // was built, where a bare pause is a guess.
            $browser->waitFor('#seating-dirty', 15)
                ->waitFor('#seating-designer svg > g > g > rect', 15)
                ->pause(700);

            $read = 'return {'
                .' pan: document.querySelector("#seating-designer svg > g").getAttribute("transform"),'
                .' section: document.querySelector("#seating-designer svg > g > g").getAttribute("transform")'
                .'};';

            $before = $browser->script($read)[0];

            $rect = $browser->driver->findElement(
                WebDriverBy::cssSelector('#seating-designer svg > g > g > rect')
            );
            // A real WebDriver drag, so the browser emits the pointer and mouse events itself in
            // the order it really would - which is the whole point.
            //
            // clickAndHold($el) presses the element's CENTRE, and that has to be section
            // background rather than a seat, or the seat's own @pointerdown.stop wins and the
            // section never moves. It is, by construction: sectionBox() is the seat extent plus
            // 16 units of padding, so a preset with an EVEN number of rows and an even number of
            // seats per row centres in the gap between four seats. `rows` is 8 x 10, spaced 26 x
            // 30, giving a centre of (117, 105) - 13 units clear horizontally, 15 vertically.
            // Change those preset numbers to odd ones and this test fails on "the section did not
            // move", which is the readable failure to fix by aiming at the padding ring instead.
            $browser->driver->action()->clickAndHold($rect)->moveByOffset(60, 40)->release()->perform();
            $browser->pause(500);

            $after = $browser->script($read)[0];

            $this->assertNotSame($before['section'], $after['section'], 'the section did not move');
            $this->assertSame($before['pan'], $after['pan'], 'dragging a section also panned the canvas');
        });
    }

    /**
     * The picker: a buyer takes two seats and checks out.
     *
     * Choosing a quantity asks for best-available, which holds the seats before the form is even
     * submitted. Checkout then has to convert that hold into a sale - so the seats must come out
     * sold and bound to it, not merely held.
     */
    public function test_a_buyer_picks_seats_and_checks_out(): void
    {
        $this->browse(function (Browser $browser) {
            $this->setupTestAccount($browser);
            $this->createTestVenue($browser);
            $this->createTestTalent($browser);
            $this->createTestEventWithTickets($browser);

            [$event] = $this->makeSeated();

            $browser->visit('/talent/venue')
                ->waitForText('Buy tickets', 15)
                ->pause(500);
            $browser->script("window.dispatchEvent(new CustomEvent('show-event-form'))");

            // The picker mounts itself into a placeholder the ticket form renders, so waiting on
            // the form is not enough - wait for the picker's own map. It loads when the picker
            // first becomes visible, which is the moment the form is revealed above.
            $browser->waitFor('.seating-picker-mount svg circle[role="button"]', 20)
                ->pause(1000);

            // Two seats, chosen by clicking them. There is no quantity step and no best-available
            // shortcut any more: the click IS the quantity.
            //
            // Dusk's own click(), NOT ->script(): a synthetic click event bypasses pointer capture
            // entirely, which is precisely how a bug that made clicking a seat do nothing at all
            // survived a CDP pass. Only a real WebDriver click exercises the path a buyer uses.
            $seats = SeatingSeat::whereNotNull('event_seating_map_id')
                ->orderBy('row_position')->orderBy('position')
                ->take(2)->pluck('id');
            $this->assertCount(2, $seats, 'the occurrence map was never materialized');

            foreach ($seats as $seatId) {
                $this->pressSeat($browser, $seatId);
            }

            // The hold is a POST, and the hidden inputs are what the checkout will claim. waitFor()
            // is no use here: it requires isDisplayed(), and a type="hidden" input never is.
            $browser->waitUntil('document.querySelectorAll(\'input[name="seat_ids[]"]\').length === 2', 20)
                ->pause(500);

            $this->assertSame(2, SeatingSeat::whereNotNull('hold_token')->count(), 'the picker never held the seats');

            $browser->scrollIntoView('#ticket-selector button[type="submit"]');
            $browser->script('document.querySelector(\'#ticket-selector button[type="submit"]\').click()');
            $browser->waitForText('ATTENDEE', 30);

            $sold = SeatingSeat::where('status', 'sold')->get();

            $this->assertCount(2, $sold, 'checkout did not convert the hold into a sale');
            $this->assertNotNull($sold->first()->sale_id);
            $this->assertNotNull($sold->first()->sale_ticket_id);
            $this->assertNull($sold->first()->hold_token, 'a sold seat still carries a cart token');

            // ...and against the right occurrence, not merely against the event.
            $map = $sold->first()->eventSeatingMap;
            $this->assertSame($event->saleEventDateFromStartsAt(), $map->event_date);
        });
    }

    /**
     * The stranded-seat warning has to survive the buyer changing their mind.
     *
     * Reported as "I can click and then unclick a seat to clear the error". acquire() validated
     * before releasing the token's own cart holds, so the seat being dropped was still `held` and
     * counted as taken - both orphan passes saw the same room and the warning quietly vanished
     * while the selection was still stranding a seat.
     *
     * Real WebDriver clicks throughout, for the same reason as the checkout journey: this whole
     * area has already shipped one bug that only a real press could see.
     */
    public function test_a_stranded_seat_warning_comes_back_when_the_buyer_changes_their_mind(): void
    {
        $this->browse(function (Browser $browser) {
            $this->setupTestAccount($browser);
            $this->createTestVenue($browser);
            $this->createTestTalent($browser);
            $this->createTestEventWithTickets($browser);

            // Two rows, so the map holds twelve seats. With a single row of six, filling it would
            // put the map at 100% taken and the orphan rule lifts itself once nearly sold out -
            // the test would then pass whatever the code did.
            [$event] = $this->makeSeated('talent', 2);

            $browser->visit('/talent/venue')
                ->waitForText('Buy tickets', 15)
                ->pause(500);
            $browser->script("window.dispatchEvent(new CustomEvent('show-event-form'))");

            $browser->waitFor('.seating-picker-mount svg circle[role="button"]', 20)
                ->pause(1000);

            $rowA = SeatingSeat::whereNotNull('event_seating_map_id')
                ->where('row_position', 1)->orderBy('position')->pluck('id');
            $this->assertCount(6, $rowA, 'the occurrence map was never materialized');

            // Five of six: the sixth is left on its own.
            foreach ($rowA->take(5) as $seatId) {
                $this->pressSeat($browser, $seatId);
            }

            $browser->waitFor('#seatpick-warning', 15);
            $this->assertCount(1, $browser->elements('#seatpick-warning'), 'the notice must not double up');

            // Taking the sixth as well strands nobody, so the warning clears.
            $this->pressSeat($browser, $rowA[5]);
            $browser->waitUntil('document.querySelectorAll("#seatpick-warning").length === 0', 15);

            // ...and letting it go again strands it once more. THIS is the reported bug.
            $this->pressSeat($browser, $rowA[5], false);
            $browser->waitFor('#seatpick-warning', 15);

            $browser->waitUntil('document.querySelectorAll(\'input[name="seat_ids[]"]\').length === 5', 15);
            $this->assertSame(5, SeatingSeat::whereNotNull('hold_token')->count(), 'the buyer keeps the five seats they chose');
        });
    }

    /**
     * A stranded selection has to stop the buyer moving forward, and has to still be stopping them
     * after a reload.
     *
     * Both halves were reported together: "if an error is shown i'm still able to add the seats to
     * my cart and/or checkout" and "if I refresh the page I still have the seats but no invalid
     * error". The warning lived only on a hold response, so nothing else in the page knew about it.
     */
    public function test_a_stranded_selection_blocks_checkout_and_survives_a_reload(): void
    {
        $this->browse(function (Browser $browser) {
            $this->setupTestAccount($browser);
            $this->createTestVenue($browser);
            $this->createTestTalent($browser);
            $this->createTestEventWithTickets($browser);

            [$event] = $this->makeSeated('talent', 2);

            $this->openSeatedForm($browser);

            $rowA = SeatingSeat::whereNotNull('event_seating_map_id')
                ->where('row_position', 1)->orderBy('position')->pluck('id');

            // Five of six strands the sixth.
            foreach ($rowA->take(5) as $seatId) {
                $this->pressSeat($browser, $seatId);
            }

            // The hold first, then the verdict it produces: a bare wait on the notice cannot tell
            // "the seats were never held" from "they were held and nothing warned about them".
            $browser->waitUntil('document.querySelectorAll(\'input[name="seat_ids[]"]\').length === 5', 20);
            $browser->waitFor('#seatpick-warning', 15);
            $this->assertStringContainsString('6', $browser->text('#seatpick-warning'), 'the notice must name the stranded seat');

            $this->assertBlocked($browser, true);

            // Add to cart must refuse too - it is client-side only, so nothing else would stop it.
            // Add to cart is client-side only, so nothing but this guard would stop it. It stays
            // on its resting label rather than flipping to "ADDED TO CART".
            $browser->scrollIntoView('@add-to-cart')->click('@add-to-cart')->pause(700);
            $browser->assertSeeIn('@add-to-cart', __('messages.add_to_cart'));

            // THE RELOAD. The seats come back; so must the reason.
            $browser->refresh();
            $this->openSeatedForm($browser);

            $browser->waitUntil('document.querySelectorAll(\'input[name="seat_ids[]"]\').length === 5', 20);
            $browser->waitFor('#seatpick-warning', 15);
            $this->assertBlocked($browser, true);

            // The one-click remedy: take the seat the notice named.
            $browser->scrollIntoView('#seatpick-fix')->click('#seatpick-fix')->pause(900);
            $browser->waitUntil('document.querySelectorAll("#seatpick-warning").length === 0', 15);
            $this->assertBlocked($browser, false);

            $browser->waitUntil('document.querySelectorAll(\'input[name="seat_ids[]"]\').length === 6', 15);
            $this->assertSame(6, SeatingSeat::whereNotNull('hold_token')->count());
        });
    }

    /**
     * The client guard is an affordance. The server is the authority.
     *
     * Strips the block and submits anyway, which is what a hand-posted form does - the buyer must
     * still be turned away, and no half-seated sale may be written.
     */
    public function test_the_server_still_refuses_a_stranded_selection_when_the_block_is_forced(): void
    {
        $this->browse(function (Browser $browser) {
            $this->setupTestAccount($browser);
            $this->createTestVenue($browser);
            $this->createTestTalent($browser);
            $this->createTestEventWithTickets($browser);

            $this->makeSeated('talent', 2);
            $this->openSeatedForm($browser);

            $rowA = SeatingSeat::whereNotNull('event_seating_map_id')
                ->where('row_position', 1)->orderBy('position')->pluck('id');

            foreach ($rowA->take(5) as $seatId) {
                $this->pressSeat($browser, $seatId);
            }

            // As above: prove the hold landed before asking what it should have warned about.
            $browser->waitUntil('document.querySelectorAll(\'input[name="seat_ids[]"]\').length === 5', 20);
            $browser->waitFor('#seatpick-warning', 15);
            $this->assertBlocked($browser, true);

            // Defeat the guard exactly as a determined buyer or a scripted post would.
            // form.submit() fires no submit EVENT, so validateForm() never runs - the same thing a
            // hand-rolled POST does.
            //
            // waitForReload, never a fixed pause: the assertions below check the post did NOTHING,
            // so on their own they cannot tell "the server refused it" from "it never arrived". A
            // pause also lets the response land after the NEXT test has already cleared its
            // cookies, which re-installs this test's session cookie and poisons that test's signup.
            $browser->waitForReload(function (Browser $b) {
                $b->script('document.querySelector(\'#ticket-selector form\').submit();');
            }, 30);
            $browser->waitUntil('document.readyState === "complete"', 15);

            $this->assertSame(0, Sale::count(), 'a stranded selection must never become a sale');
            $this->assertSame(0, SeatingSeat::where('status', 'sold')->count());
            $this->assertSame(5, SeatingSeat::whereNotNull('hold_token')->count(), 'the buyer keeps their seats to fix');
        });
    }

    /**
     * A poll that answers late must not wipe a warning that is newer than it.
     *
     * The advisory reaches the picker from two places - the hold response and the 5-second diff
     * poll - and for one commit whichever answered LAST won. The poll carries `warning` only when
     * its diff is non-empty, and an absent key means "unchanged", so once a stale poll cleared a
     * live notice nothing ever put it back: every later poll had an empty diff and returned before
     * calling a listener. The buyer was left holding a stranded selection with no warning and no
     * block on the checkout button.
     *
     * Two things had to line up for that to happen, which is why it only ever showed on CI: a poll
     * in flight across the last click, and a server able to answer the two requests out of order.
     * `php artisan serve` is single-worker and serializes every request, so the second half is
     * impossible locally - the workflow runs it with PHP_CLI_SERVER_WORKERS=4 and --no-reload.
     * Rather than depend on that, this holds the poll's RESPONSE back in the browser: the request
     * goes out on time and is answered against the four-seat selection, and lands after the fifth
     * click has already raised the notice. That is the same ordering, made deterministic.
     */
    public function test_a_late_poll_cannot_wipe_a_live_warning(): void
    {
        $this->browse(function (Browser $browser) {
            $this->setupTestAccount($browser);
            $this->createTestVenue($browser);
            $this->createTestTalent($browser);
            $this->createTestEventWithTickets($browser);

            $this->makeSeated('talent', 2);
            $this->openSeatedForm($browser);

            // Only `since=` requests - the diff poll. The map's own first load has already
            // happened, and the holds must stay prompt or there is no race to observe. After the
            // first delayed answer lands, later polls are parked for good: with responses held
            // back, `map.version` never advances, so a SECOND poll would ask the same stale
            // question, get the five-seat answer and repair the notice - an artefact of this
            // harness, not of the app, and it would mask exactly what is being measured.
            $browser->script(<<<'JS'
                window.__pollsIssued = 0;
                window.__pollsDone = 0;
                const realFetch = window.fetch;
                window.fetch = function (url, opts) {
                    if (! String(url).includes('since=')) return realFetch.apply(window, arguments);
                    if (window.__pollsDone > 0) return new Promise(function () {});

                    window.__pollsIssued++;
                    return realFetch.apply(window, arguments).then(function (res) {
                        return new Promise(function (resolve) {
                            setTimeout(function () { window.__pollsDone++; resolve(res); }, 8000);
                        });
                    });
                };
            JS);

            $rowA = SeatingSeat::whereNotNull('event_seating_map_id')
                ->where('row_position', 1)->orderBy('position')->pluck('id');
            $this->assertCount(6, $rowA, 'the occurrence map was never materialized');

            // Four seats strand nobody: a run of two is not an orphan at the default gap of 1.
            foreach ($rowA->take(4) as $seatId) {
                $this->pressSeat($browser, $seatId);
            }

            // Wait for a poll to actually be in flight before the click that changes the verdict,
            // rather than hoping the five-second timer lands in the right gap.
            $browser->waitUntil('window.__pollsIssued >= 1', 20);

            // The fifth strands the sixth, and the hold answers straight away.
            $this->pressSeat($browser, $rowA[4]);
            $browser->waitFor('#seatpick-warning', 15);

            // ...and now the four-seat answer arrives.
            $browser->waitUntil('window.__pollsDone >= 1', 20);

            $browser->assertPresent('#seatpick-warning');
            $this->assertBlocked($browser, true);
        });
    }

    /**
     * A poll that lands while a hold is on the wire must not drop the seat being held.
     *
     * A seat just clicked is selected but not yet marked as the buyer's on the map, and the poll
     * kept only the buyer's seats, so it dropped it; the next click then posted the selection
     * without it and the server let it go. On CI that was five clicks ending with four seats.
     * Here the holds are parked in the browser, which makes the slow answer certain, and another
     * buyer's sale gives the poll something to say.
     */
    public function test_a_poll_during_a_hold_keeps_the_seat_being_held(): void
    {
        $this->browse(function (Browser $browser) {
            $this->setupTestAccount($browser);
            $this->createTestVenue($browser);
            $this->createTestTalent($browser);
            $this->createTestEventWithTickets($browser);

            $this->makeSeated('talent', 2);
            $this->openSeatedForm($browser);

            $rowA = SeatingSeat::whereNotNull('event_seating_map_id')
                ->where('row_position', 1)->orderBy('position')->pluck('id');
            $seated = 'document.querySelectorAll(\'input[name="seat_ids[]"]\').length';

            $this->pressSeat($browser, $rowA[0]);
            $browser->waitUntil($seated.' === 1', 15);
            $this->waitForHolds(1);

            // From here a hold is sent only when the test says so, one at a time and in order.
            $browser->script(<<<'JS'
                window.__polls = 0;
                window.__parked = [];
                const realFetch = window.fetch;
                window.fetch = function (url) {
                    const args = arguments;
                    if (String(url).includes('since=')) {
                        return realFetch.apply(window, args).then(function (res) { window.__polls++; return res; });
                    }
                    if (! String(url).includes('/seating/hold')) return realFetch.apply(window, args);

                    return new Promise(function (resolve) {
                        window.__parked.push(function () {
                            const sent = realFetch.apply(window, args);
                            resolve(sent);
                            return sent.then(function (res) { return res.clone().text(); }).catch(function () {});
                        });
                    });
                };
                window.__release = function () {
                    window.__released = false;
                    window.__parked.splice(0).reduce(function (p, go) { return p.then(go); }, Promise.resolve())
                        .then(function () { window.__released = true; });
                };
            JS);

            $this->pressSeat($browser, $rowA[1]);

            // Another buyer moves the room, and a poll comes back with it.
            $map = EventSeatingMap::findOrFail(SeatingSeat::findOrFail($rowA[0])->event_seating_map_id);
            $other = SeatingSeat::where('event_seating_map_id', $map->id)
                ->where('row_position', 2)->orderBy('position')->firstOrFail();
            $other->update(['status' => 'sold', 'state_version' => $map->fresh()->bumpVersion()]);
            $browser->script('window.__polls = 0;');
            $browser->waitUntil('window.__polls >= 2', 20)->pause(500);

            $this->assertSame(2, (int) $browser->script('return '.$seated.';')[0], 'the poll dropped the seat whose hold was on the wire');

            $this->pressSeat($browser, $rowA[2]);
            $browser->script('window.__release();');
            $browser->waitUntil('window.__released === true', 20)->pause(500);

            $browser->waitUntil($seated.' === 3', 15);
            $this->waitForHolds(3);
        });
    }

    /** The server holds exactly $count seats, within a few seconds. */
    private function waitForHolds(int $count): void
    {
        $deadline = microtime(true) + 10;
        while (SeatingSeat::whereNotNull('hold_token')->count() !== $count && microtime(true) < $deadline) {
            usleep(200000);
        }
        $this->assertSame($count, SeatingSeat::whereNotNull('hold_token')->count());
    }

    /** Reveal the ticket form and wait for the picker to draw itself. */
    private function openSeatedForm(Browser $browser): void
    {
        $browser->visit('/talent/venue')
            ->waitForText('Buy tickets', 15)
            ->pause(500);
        $browser->script("window.dispatchEvent(new CustomEvent('show-event-form'))");
        $browser->waitFor('.seating-picker-mount svg circle[role="button"]', 20)->pause(1200);
    }

    /** The checkout button carries aria-disabled, not disabled - see the note in tickets.blade.php. */
    private function assertBlocked(Browser $browser, bool $blocked): void
    {
        $browser->waitUntil(sprintf(
            '(document.querySelector(\'#ticket-selector button[type="submit"]\')?.getAttribute("aria-disabled") === "true") === %s',
            $blocked ? 'true' : 'false',
        ), 15);

        $blocked
            ? $browser->waitFor('#seats-blocked-reason', 10)
            : $browser->waitUntil('document.querySelectorAll("#seats-blocked-reason").length === 0', 10);
    }

    /**
     * The box office: hold a seat back with an internal note.
     *
     * The staff console is a different payload from the guest picker's - it carries the note and
     * the booker - so it gets its own journey rather than riding on the picker's.
     */
    public function test_the_box_office_holds_a_seat_back(): void
    {
        $this->browse(function (Browser $browser) {
            $this->setupTestAccount($browser);
            $this->createTestVenue($browser);
            $this->createTestTalent($browser);
            $this->createTestEventWithTickets($browser);

            [$event] = $this->makeSeated();
            $map = app(SeatingMapService::class)->materialize($event);
            $seat = SeatingSeat::where('event_seating_map_id', $map->id)->orderBy('position')->firstOrFail();
            $versionBefore = $map->version;

            $browser->visit('/talent/seating/box-office/'.UrlUtils::encodeId($event->id))
                ->assertPathBeginsWith('/talent/seating/box-office/')
                ->waitFor('#seating-box-office', 20)
                ->waitFor('#bo-seat-'.$seat->id, 20)
                ->pause(500);

            // Selecting a seat opens the hold panel.
            $browser->script('document.querySelector(\'#bo-seat-'.$seat->id.'\').dispatchEvent(new MouseEvent("click", { bubbles: true }));');
            $browser->waitFor('#bo-hold-note', 15)
                ->pause(300);

            $browser->script('
                var kind = document.getElementById("bo-hold-kind");
                kind.value = "house";
                kind.dispatchEvent(new Event("change", { bubbles: true }));
                var note = document.getElementById("bo-hold-note");
                note.value = "Held for the producer";
                note.dispatchEvent(new Event("input", { bubbles: true }));
            ');
            $browser->pause(300);
            $browser->script('document.getElementById("bo-block").click();');
            $browser->pause(2500);

            $seat->refresh();

            $this->assertSame('held', $seat->status, 'the console never blocked the seat');
            $this->assertSame('house', $seat->hold_kind);
            $this->assertSame('Held for the producer', $seat->hold_note);
            $this->assertNull($seat->hold_expires_at, 'a staff hold must not expire like a cart');

            // A house seat is off sale, so the map's version has to move or every other open
            // console keeps polling with a cursor that never returns it.
            $this->assertGreaterThan($versionBefore, $map->fresh()->version);

            // ...and this console must still be listening afterwards. applyState() used to REPLACE
            // map.value, which pointed the component at a new object while the shared poller went
            // on mutating the orphaned one - so from the first block, release or exchange onward,
            // this till showed nothing any other till did. The console is a live view of a room
            // several people are selling at once; that is the whole reason it polls.
            //
            // Sell a seat behind its back, exactly as another till would, and watch the map catch
            // up. aria-label carries the state in words, which is the only rendered signal that is
            // not a colour.
            $other = SeatingSeat::where('event_seating_map_id', $map->id)
                ->where('id', '!=', $seat->id)->orderBy('position')->firstOrFail();
            $other->update(['status' => 'sold', 'state_version' => $map->fresh()->bumpVersion()]);

            $browser->waitUntil(sprintf(
                'document.getElementById("bo-seat-%d").getAttribute("aria-label").includes(%s)',
                $other->id,
                json_encode(__('messages.seating_count_sold')),
            ), 15);
        });
    }

    /**
     * The box office asks before it takes a seat off a customer, and an armed exchange can be
     * called off.
     *
     * Both were one click from doing real damage: Release went straight through from a bare text
     * link, and once Exchange was armed the NEXT click on any other seat moved the booking, with no
     * cancel and no Escape. Neither is reachable from a Feature test - the confirm is a browser
     * dialog and the exchange is component state.
     *
     * The confirm is driven through a stub rather than through `acceptDialog()`/`dismissDialog()`.
     * On CI this failed with a bare `NoSuchAlertException` - the button was clicked and its handler
     * ran (a missed selector throws out of `script()` one line earlier), so either the dialog was
     * eaten before WebDriver could see it or headless Chrome answered `confirm()` without showing
     * one. Neither is reproducible here (same Chrome 152, and CI's build is the OLDER of the two),
     * and neither is anything this app can cause. What the test is actually for is that the console
     * ASKS and honours the answer, and the stub pins that harder than the dialog did: it asserts
     * the question names the seat and the customer, which the dialog version never checked at all.
     */
    public function test_the_box_office_guards_its_destructive_actions(): void
    {
        $this->browse(function (Browser $browser) {
            $this->setupTestAccount($browser);
            $this->createTestVenue($browser);
            $this->createTestTalent($browser);
            $this->createTestEventWithTickets($browser);

            [$event] = $this->makeSeated();
            $map = app(SeatingMapService::class)->materialize($event);
            $seats = SeatingSeat::where('event_seating_map_id', $map->id)->orderBy('position')->get();

            // A real booking to act on.
            $sale = Sale::create([
                'event_id' => $event->id, 'event_date' => $map->event_date,
                // NOT NULL with no default, and nothing fills it in - Sale's saving hook touches
                // only phone and paid_at, and there is no observer.
                'subdomain' => 'talent',
                'name' => 'Jane Smith', 'email' => 'jane@example.com',
                'status' => 'paid', 'payment_method' => 'box_office', 'secret' => Str::random(32),
            ]);
            $seats->take(2)->each(fn ($s) => $s->update(['status' => 'sold', 'sale_id' => $sale->id]));

            $sold = $seats->first();
            $other = $seats->get(4);

            $browser->visit('/talent/seating/box-office/'.UrlUtils::encodeId($event->id))
                ->assertPathBeginsWith('/talent/seating/box-office/')
                ->waitFor('#seating-box-office', 20)
                ->waitFor('#bo-seat-'.$sold->id, 20)
                ->pause(500);

            // Record what the console asks and answer it from the test.
            $browser->script('
                window.__confirms = [];
                window.__confirmAnswer = false;
                window.confirm = function (message) {
                    window.__confirms.push(String(message));
                    return window.__confirmAnswer;
                };
            ');

            // 1. Release asks, and a refused confirm changes nothing.
            $browser->script('document.querySelector(\'#bo-seat-'.$sold->id.'\').dispatchEvent(new MouseEvent("click", { bubbles: true }));');
            // getElementById, not waitFor(): waitFor needs isDisplayed(), and the inspector panel
            // this button lives in is laid out for a wide viewport.
            $browser->waitUntil('document.getElementById("bo-release") !== null', 15);
            $browser->script('document.getElementById("bo-release").click();');
            $browser->waitUntil('window.__confirms.length === 1', 10);

            $asked = $browser->script('return window.__confirms[0];')[0];
            $this->assertStringContainsString('Stalls', $asked, 'the confirm must name the seat being taken');
            $this->assertStringContainsString('Jane Smith', $asked, 'the confirm must name whose booking loses it');

            $browser->pause(1200);
            $this->assertSame('sold', $sold->fresh()->status, 'refusing the confirm still released the seat');

            // 2. An armed exchange lets go on Escape, and the next seat click is then harmless.
            $browser->script('document.getElementById("bo-exchange").click();');
            // Dispatched on window, where the listener lives, rather than through keys(): Dusk
            // resolves a keys() selector against the page root, so 'body' became 'body body' and
            // threw NoSuchElement - and a <div> is not an interactable sendKeys target either.
            $browser->pause(400);
            $browser->script('window.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape", bubbles: true }))');
            $browser->pause(300);
            $browser->script('document.querySelector(\'#bo-seat-'.$other->id.'\').dispatchEvent(new MouseEvent("click", { bubbles: true }));');
            $browser->pause(1200);

            $this->assertSame($sale->id, (int) $sold->fresh()->sale_id, 'Escape did not disarm the exchange');
            $this->assertSame('available', $other->fresh()->status, 'the booking moved after Escape');

            // 3. Accepting the confirm does release it.
            $browser->script('window.__confirmAnswer = true;');
            $browser->script('document.querySelector(\'#bo-seat-'.$sold->id.'\').dispatchEvent(new MouseEvent("click", { bubbles: true }));');
            $browser->waitUntil('document.getElementById("bo-release") !== null', 15);
            $browser->script('document.getElementById("bo-release").click();');
            $browser->waitUntil('window.__confirms.length === 2', 10);
            $browser->pause(1500);

            $this->assertSame('available', $sold->fresh()->status, 'accepting the confirm did not release the seat');
        });
    }

    /**
     * A section holding a sold seat cannot be removed, and says so straight away - while a section
     * beside it that holds nothing sold still can be.
     *
     * The server has always refused - but only at Save, after the room had been restructured. The
     * seat-by-seat path refused immediately, so deleting the section AROUND those seats being the
     * lenient one was exactly backwards. Only reachable on the occurrence editor, because a
     * template seat is never sold.
     *
     * TWO sections, and the sold seat in the SECOND one, because `load()` auto-selects
     * `sections[0]`: with a single section the Remove button is on screen from page load and the
     * selection step proves nothing. This test spent a month in exactly that state - it selected
     * the section with `new MouseEvent("mousedown")` after the rect had moved to
     * `@pointerdown.stop`, so the dispatch was a no-op and deleting the line entirely would not
     * have failed it. Hence a real WebDriver press: it emits whatever the browser really emits, so
     * renaming the event in the component cannot quietly turn this back into a no-op.
     *
     * The second section also buys the half that matters most - that the refusal is keyed to the
     * SECTION rather than refusing everything, which is what `hasSoldSeats([s])` actually
     * implements.
     */
    public function test_a_section_with_a_sold_seat_cannot_be_removed(): void
    {
        $this->browse(function (Browser $browser) {
            $this->setupTestAccount($browser);
            $this->createTestVenue($browser);
            $this->createTestTalent($browser);
            $this->createTestEventWithTickets($browser);

            [$event] = $this->makeSeated('talent', 1, true);
            $map = app(SeatingMapService::class)->materialize($event);

            // materialize() DEEP-COPIES levels, sections, tables and seats onto the snapshot, so
            // the ids the designer renders are the map's, never the template's.
            $sections = SeatingSection::where('event_seating_map_id', $map->id)->get()->keyBy('name');
            $circle = $sections['Circle'];
            $stalls = $sections['Stalls'];

            $seat = SeatingSeat::where('event_seating_map_id', $map->id)
                ->where('seating_section_id', $circle->id)->orderBy('position')->firstOrFail();
            $seat->update(['status' => 'sold']);

            $browser->visit('/venue/seating/occurrence/'.UrlUtils::encodeId($event->id).'/design?date='.$map->event_date)
                ->waitUntilMissing('#seating-loading', 20)
                ->waitFor('#seating-designer', 20)
                ->waitFor('[data-section-id="'.$circle->id.'"]', 20)
                ->pause(700);

            // Record what the designer asks rather than answering a real dialog, and answer NO, so
            // a section this test did not mean to touch cannot actually be destroyed. The sold-seat
            // guard returns BEFORE confirmRemoval, so a recorded question is itself the signal that
            // the guard did not fire.
            $browser->script('
                window.__confirms = [];
                window.confirm = function (message) { window.__confirms.push(String(message)); return false; };
            ');

            // THE PRESS. A real one, on the section background - the centre of the box is in the
            // gap between four seats by construction (see makePlan), so no seat intercepts it.
            $circleRect = '#seating-designer [data-section-id="'.$circle->id.'"] > rect';
            $browser->scrollIntoView($circleRect)->click($circleRect);

            // Prove the press did the selecting, which is the whole reason there are two sections.
            // This is the earliest readable failure: a no-op press leaves the auto-selected Stalls
            // here, and the test says so instead of timing out further down.
            $browser->waitFor('#seating-remove-section', 15)
                ->waitUntil('(document.getElementById("seating-section-name") || {}).value === "Circle"', 10);

            // Read through script(), not value(): `v-model` assigns the DOM value PROPERTY and never
            // writes the attribute, and Dusk's value() goes through getAttribute.
            $selected = 'return document.getElementById("seating-section-name").value';
            $this->assertSame('Circle', $browser->script($selected)[0], 'the press did not select the section it aimed at');

            $count = 'return document.querySelectorAll("#seating-designer svg > g > g circle, #seating-designer svg > g > g rect").length';
            $before = $browser->script($count)[0];

            $browser->script('document.getElementById("seating-remove-section").click();');
            $browser->waitFor('#seating-error', 10);

            // The TEXT, not merely the element: save() writes #seating-error too, so its presence
            // alone cannot tell a refused removal from a failed save.
            $browser->assertSeeIn('#seating-error', __('messages.seating_cannot_remove_sold_here'));
            $this->assertSame([], $browser->script('return window.__confirms;')[0], 'the sold-seat guard must refuse before the console asks to confirm');

            $this->assertSame($before, $browser->script($count)[0], 'the section was removed despite holding a sold seat');
            $this->assertSame('sold', $seat->fresh()->status);

            // ...and the section NEXT to it, holding nothing sold, gets as far as the confirm. A
            // guard that refused every section would pass every assertion above and still be wrong.
            $stallsRect = '#seating-designer [data-section-id="'.$stalls->id.'"] > rect';
            $browser->scrollIntoView($stallsRect)->click($stallsRect)->pause(500);
            $this->assertSame('Stalls', $browser->script($selected)[0]);

            $browser->script('document.getElementById("seating-remove-section").click();');
            $browser->waitUntil('window.__confirms.length === 1', 10);

            $this->assertStringContainsString('Stalls', $browser->script('return window.__confirms[0];')[0], 'the confirm must name the section being removed');
            $this->assertSame($before, $browser->script($count)[0], 'answering no to the confirm still removed the section');
        });
    }
}
