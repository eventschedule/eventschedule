<?php

namespace Tests\Browser;

use App\Models\Event;
use App\Models\EventPart;
use App\Models\EventPoll;
use App\Models\PromoCode;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Ticket;
use App\Models\TicketPreset;
use App\Models\User;
use App\Services\Dashboard\SetupGuide;
use App\Services\Ticketing\TicketPresets;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The event form as someone uses it: what and when, then where, on the first tab; tickets on a tab
 * of their own; the rest behind tabs that say what they hold; and one bar that says what Save will
 * do.
 *
 * tests/Feature/EventFormSectionsTest.php holds the markup. This runs it: almost everything here
 * is decided by the page's script (which tile is on, what a summary reads, which row is open), and
 * none of that is reachable from PHPUnit.
 */
class EventFormJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private User $owner;

    private Role $talent;

    private Role $venue;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $this->talent = $this->makeRole($this->owner, 'talent', 'journeytalent', ['name' => 'Journey Quartet']);
        $this->venue = $this->makeRole($this->owner, 'venue', 'journeyvenue', ['name' => 'Blue Note', 'address1' => '131 W 3rd St', 'city' => 'New York']);
    }

    private function makeRole(User $user, string $type, string $subdomain, array $attrs = []): Role
    {
        $role = new Role;
        $role->subdomain = $subdomain;
        $role->user_id = $user->id;
        $role->type = $type;
        $role->name = ucfirst($subdomain);
        $role->email = $subdomain.'@gmail.com';
        $role->timezone = 'America/New_York';
        $role->email_verified_at = now();
        $role->plan_type = 'enterprise';
        $role->plan_expires = now()->addYear()->format('Y-m-d');
        foreach ($attrs as $key => $value) {
            $role->{$key} = $value;
        }
        $role->save();
        $role->users()->attach($user->id, ['level' => 'owner']);

        return $role->fresh();
    }

    private function makeEvent(array $attrs = []): Event
    {
        $event = new Event;
        $event->user_id = $this->owner->id;
        $event->creator_role_id = $this->talent->id;
        $event->name = 'Jazz Night';
        $event->slug = 'jazz-night';
        $event->starts_at = Carbon::now()->addDays(10)->setTime(18, 0)->format('Y-m-d H:i:s');
        $event->duration = 2;
        foreach ($attrs as $key => $value) {
            $event->{$key} = $value;
        }
        $event->save();
        $event->roles()->attach($this->talent->id, ['is_accepted' => true]);

        return $event->fresh();
    }

    private function openNew(Browser $browser): void
    {
        $this->leave($browser);
        $browser->loginAs($this->owner)
            ->visit('/journeytalent/add-event?visit='.uniqid())
            ->waitFor('#event_name', 15)
            ->waitUntil('window.vueApp !== undefined', 15);
    }

    private function openExisting(Browser $browser, Event $event, string $fragment = ''): void
    {
        $this->leave($browser);
        $browser->loginAs($this->owner)
            ->visit('/journeytalent/edit-event/'.UrlUtils::encodeId($event->id).'?visit='.uniqid().$fragment)
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.vueApp !== undefined', 15);
    }

    /**
     * Every test here gets the same event id, so the same address, from a browser the last test
     * left on that address with a changed form. Two things follow, and both produced a page that
     * was the PREVIOUS test's: a visit that differs only by its fragment is not a page load at
     * all, and leaving a changed form asks "leave site?". The query string makes each visit a
     * load; this lets it leave.
     */
    private function leave(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
    }

    /** A name, a date and a start time, typed the way the fields take them. */
    private function fillBasics(Browser $browser, string $name): void
    {
        $browser->script('
            var set = function (el, value) { el.value = value; el.dispatchEvent(new Event("input", { bubbles: true })); };
            set(document.getElementById("event_name"), '.json_encode($name).');
            document.getElementById("event_date")._flatpickr.setDate("'.now()->addDays(5)->format('Y-m-d').'", true);
            set(document.getElementById("start_time"), "8:00 PM");
            document.getElementById("start_time").dispatchEvent(new Event("change", { bubbles: true }));
            document.getElementById("start_time").dispatchEvent(new Event("blur", { bubbles: true }));
        ');
        $browser->pause(300);
    }

    private function save(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
        $browser->waitUntil('! window.location.pathname.includes("add-event") && ! window.location.pathname.includes("edit-event")', 25);
    }

    /**
     * A real click, on an element brought to the middle of the window first: the save bar sits
     * over the bottom of the page, and a row down there is under it until the page is scrolled.
     */
    private function press(Browser $browser, string $selector): void
    {
        $browser->script('document.querySelector('.json_encode($selector).').scrollIntoView({ block: "center" });');
        $browser->pause(150)->click($selector)->pause(200);
    }

    /** What the save bar's status line reads. */
    private function barText(Browser $browser): string
    {
        return trim(preg_replace('/\s+/', ' ', $browser->script('return document.querySelector(".event-save-status").innerText;')[0]));
    }

    /** The Tickets tab, opened the way the save bar offers it. */
    private function openTickets(Browser $browser): void
    {
        $browser->script('window.showEventSection("section-tickets");');
        $browser->waitUntil('document.getElementById("section-tickets").style.display === "block"', 10);
    }

    private function ticketEvent(array $attrs = []): Event
    {
        $event = $this->makeEvent(array_merge(['tickets_enabled' => true, 'ticket_currency_code' => 'USD', 'payment_method' => 'cash'], $attrs));
        foreach ([['General', 25, 100], ['VIP', 60, 20]] as [$type, $price, $quantity]) {
            $ticket = new Ticket;
            $ticket->event_id = $event->id;
            $ticket->type = $type;
            $ticket->price = $price;
            $ticket->quantity = $quantity;
            $ticket->save();
        }

        return $event->fresh();
    }

    /** Regular (the default) and Special on the talent schedule, as Settings > Ticket presets saves them. */
    private function makePresets(): array
    {
        $regular = TicketPreset::create(['role_id' => $this->talent->id, 'name' => 'Regular', 'kind' => 'tickets', 'is_default' => true, 'sort_order' => 0, 'settings' => [
            'currency_code' => 'USD', 'payment_method' => 'cash', 'payment_instructions' => 'Pay at the door',
            'tickets' => [['type' => 'Entry', 'price' => 5], ['type' => 'Reduced', 'price' => 3]],
        ]]);
        $special = TicketPreset::create(['role_id' => $this->talent->id, 'name' => 'Special', 'kind' => 'tickets', 'is_default' => false, 'sort_order' => 1, 'settings' => [
            'currency_code' => 'USD', 'payment_method' => 'cash', 'payment_instructions' => 'Pay online before the show',
            'tickets' => [['type' => null, 'price' => 20]],
        ]]);

        return [$regular, $special];
    }

    /**
     * Sales dates belong to a ticket type, opened from its own line of links. Until 2026-10 one
     * switch in the Options row showed them on every type, was never saved, and switched off
     * emptied every type's dates on the next save without the save bar saying so.
     */
    public function test_a_ticket_types_sales_dates_are_its_own(): void
    {
        $event = $this->ticketEvent();
        $endsFriday = now()->addDays(3)->setTime(23, 59)->format('Y-m-d H:i:s');
        $vipFrom = now()->addDays(1)->setTime(9, 0)->format('Y-m-d H:i:s');
        Ticket::where('event_id', $event->id)->where('type', 'General')->update(['sales_end_at' => $endsFriday]);
        Ticket::where('event_id', $event->id)->where('type', 'VIP')->update(['sales_start_at' => $vipFrom]);
        $lateFrom = now()->addDays(4)->format('Y-m-d');

        $this->browse(function (Browser $browser) use ($event, $lateFrom) {
            $this->openExisting($browser, $event);
            $this->openTickets($browser);
            // Ticket types fold to one line once there are several (only the first starts open on
            // an event that exists); open each, as the owner would, before looking inside.
            $browser->script('window.vueApp.tickets.forEach(function (ticket) { window.vueApp.$refs.ticketTypes.openTicketCard(ticket); });');
            $browser->pause(500);

            $read = 'return window.vueApp.tickets.map(function (ticket) {
                var box = document.querySelector("[data-sales-dates-box=\"" + ticket.uid + "\"]");
                return { type: ticket.type, uid: ticket.uid, shown: box.offsetParent !== null, link: !! document.querySelector("[data-sales-dates-link=\"" + ticket.uid + "\"]") };
            });';
            $types = $browser->script($read)[0];
            $this->assertSame([true, true], array_column($types, 'shown'), 'a type with a date shows its dates');
            $this->assertSame([false, false], array_column($types, 'link'), 'and offers no link to add them');
            $this->assertSame('Sales dates', $browser->script('return document.querySelector(".event-subrow[data-tab=sales_rules] .event-row-summary").innerText.trim();')[0]);

            // A type added on the page starts without them, and opens its own.
            $browser->script('window.vueApp.$refs.ticketTypes.addTicket();');
            $browser->pause(800);
            $late = $browser->script($read)[0][2];
            $this->assertFalse($late['shown']);
            $this->assertTrue($late['link']);
            $this->press($browser, '[data-sales-dates-link="'.$late['uid'].'"]');
            $this->assertTrue($browser->script($read)[0][2]['shown']);
            $this->assertSame((string) $late['uid'], $browser->script('return document.activeElement.getAttribute("data-sales-dates-box");')[0], 'the box has the focus, not the start date, whose picker opens on focus');
            $browser->script('
                var set = function (el, value) { el.value = value; el.dispatchEvent(new Event("input", { bubbles: true })); };
                set(document.querySelector("[name=\"tickets[2][type]\"]"), "Late");
                set(document.querySelector("[name=\"tickets[2][price]\"]"), "30");
                document.querySelector(".datepicker-ticket-sales-start[data-ticket-index=\"2\"]")._flatpickr.setDate("'.$lateFrom.'", true);
            ');
            $browser->pause(300);

            // Remove on General empties General's dates, on screen too, and gives back its link.
            // The form lists the types in its own order, so General is found by its name.
            $at = array_search('General', array_column($types, 'type'), true);
            $general = $types[$at]['uid'];
            $this->press($browser, '[data-sales-dates-box="'.$general.'"] button');
            $after = $browser->script('return {
                types: ('.rtrim(substr($read, 7), ';').'),
                picker: document.querySelector(".datepicker-ticket-sales-end[data-ticket-index=\"'.$at.'\"]")._flatpickr.altInput.value,
                focused: document.activeElement.getAttribute("data-sales-dates-link"),
            };')[0];
            $shown = array_column($after['types'], 'shown', 'type');
            $this->assertSame(['VIP' => true, 'General' => false, 'Late' => true], ['VIP' => $shown['VIP'], 'General' => $shown['General'], 'Late' => $shown['Late']], 'only General lost its dates');
            $this->assertSame('', $after['picker'], 'the removed date is not left in the picker');
            $this->assertSame((string) $general, $after['focused'], 'the focus goes back to the link');

            $this->save($browser);
        });

        $saved = Ticket::where('event_id', $event->id)->get()->keyBy('type');
        $this->assertNull($saved['General']->sales_end_at, 'Remove emptied General');
        $this->assertSame($vipFrom, Carbon::parse($saved['VIP']->sales_start_at)->format('Y-m-d H:i:s'), 'and nothing else');
        $this->assertSame($lateFrom, Carbon::parse($saved['Late']->sales_start_at)->format('Y-m-d'), 'a date typed on a type added on the page is saved');
    }

    /** A preset rebuilds every type, and with them their date pickers: none is left behind. */
    public function test_a_preset_pressed_twice_leaves_no_date_picker_behind(): void
    {
        [$regular, $special] = $this->makePresets();

        $this->browse(function (Browser $browser) use ($regular, $special) {
            $this->openNew($browser);
            $this->fillBasics($browser, 'Two Presets');
            $this->openTickets($browser);
            $this->press($browser, '[data-preset-chip="'.$special->encodeId().'"]');
            $browser->pause(600);
            $this->press($browser, '[data-preset-chip="'.$regular->encodeId().'"]');
            $browser->pause(600);

            $count = $browser->script('return {
                types: window.vueApp.tickets.length,
                calendars: document.querySelectorAll(".flatpickr-calendar").length,
                pickers: Array.prototype.filter.call(document.querySelectorAll("input"), function (input) { return !! input._flatpickr; }).length,
            };')[0];
            $this->assertSame(2, $count['types']);
            $this->assertSame($count['pickers'], $count['calendars'], 'one calendar for every picker on the page, and none for the types that are gone');
            $this->leave($browser);
        });
    }

    /**
     * A date field as a person meets it: the text it shows, and whether pressing it opens a
     * calendar. The picker's own field is hidden; what is shown is the one it draws.
     */
    private function datePickerField(Browser $browser, string $selector): array
    {
        $browser->script('document.querySelectorAll(".flatpickr-calendar.open").forEach(function (c) { c.classList.remove("open"); });');
        $shown = $browser->script('var el = document.querySelector('.json_encode($selector.':not([type=hidden])').'); el.scrollIntoView({ block: "center" }); return el.value;')[0];
        $browser->click($selector.':not([type=hidden])')->pause(300);
        $opened = $browser->script('return !! document.querySelector(".flatpickr-calendar.open");')[0];
        $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::ESCAPE);
        $browser->pause(200);

        return [$shown, $opened];
    }

    /**
     * Removing a row (an included date, a ticket type, a promo code) took the date picker off every
     * row left: flatpickr's destroy() leaves the instance on its field, and the pickers are built
     * again only on a field that has none. The dates left could not be changed any more, and an
     * included date went on showing the date that was removed while it sent the one after it.
     */
    public function test_the_rows_left_after_one_is_removed_keep_their_date_pickers(): void
    {
        $includeA = now()->addDays(20)->format('Y-m-d');
        $includeB = now()->addDays(27)->format('Y-m-d');
        $excludeA = now()->addDays(13)->format('Y-m-d');
        $excludeB = now()->addDays(41)->format('Y-m-d');
        $event = $this->ticketEvent(['days_of_week' => '0000010', 'recurring_frequency' => 'weekly', 'recurring_include_dates' => [$includeA, $includeB], 'recurring_exclude_dates' => [$excludeA, $excludeB]]);
        $salesEnd = now()->addDays(3)->format('Y-m-d');
        Ticket::where('event_id', $event->id)->where('type', 'General')->update(['sales_end_at' => $salesEnd.' 20:00:00']);
        $expires = now()->addDays(4)->format('Y-m-d');
        PromoCode::create(['event_id' => $event->id, 'code' => 'EARLY', 'type' => 'percentage', 'value' => 10, 'is_active' => true, 'expires_at' => now()->addDays(2)->format('Y-m-d').' 12:00:00']);
        $friends = PromoCode::create(['event_id' => $event->id, 'code' => 'FRIENDS', 'type' => 'percentage', 'value' => 15, 'is_active' => true, 'expires_at' => $expires.' 12:00:00']);
        $newInclude = now()->addDays(34)->format('Y-m-d');
        $newEnd = now()->addDays(5)->format('Y-m-d');
        $newExpiry = now()->addDays(6)->format('Y-m-d');

        $this->browse(function (Browser $browser) use ($event, $includeB, $excludeB, $salesEnd, $expires, $newInclude, $newEnd, $newExpiry) {
            $this->openExisting($browser, $event);
            $browser->waitUntil('!! document.querySelector("#recurring-include-dates-items input.datepicker-include-date")', 10)->pause(500);
            $this->assertTrue($browser->script('return document.querySelector("#recurring-include-dates-items > div:nth-child(1) button").offsetParent !== null;')[0], 'sanity check: the included dates are on screen');

            // The first included date goes; the second is the one shown, and it can be changed.
            $browser->script('document.querySelector("#recurring-include-dates-items > div:nth-child(1)").scrollIntoView({ block: "center" });');
            $browser->click('#recurring-include-dates-items > div:nth-child(1) button')->pause(500);
            $this->assertSame([Carbon::parse($includeB)->format('M j, Y'), true], $this->datePickerField($browser, '#recurring-include-dates-items input.datepicker-include-date'));
            $browser->script('document.querySelector("#recurring-include-dates-items input.datepicker-include-date")._flatpickr.setDate("'.$newInclude.'", true);');

            // And the first excluded date.
            $browser->script('document.querySelector("#recurring-exclude-dates-items > div:nth-child(1)").scrollIntoView({ block: "center" });');
            $browser->click('#recurring-exclude-dates-items > div:nth-child(1) button')->pause(500);
            $this->assertSame([Carbon::parse($excludeB)->format('M j, Y'), true], $this->datePickerField($browser, '#recurring-exclude-dates-items input.datepicker-exclude-date'));

            // VIP goes; General keeps a sales end that can be changed.
            $this->openTickets($browser);
            $browser->script('window.vueApp.tickets.forEach(function (ticket) { window.vueApp.$refs.ticketTypes.openTicketCard(ticket); });');
            $browser->pause(300);
            $this->assertSame(['VIP', 'General'], $browser->script('return window.vueApp.tickets.map(function (ticket) { return ticket.type; });')[0]);
            $browser->script('window.vueApp.$refs.ticketTypes.removeTicket(0);');
            $browser->pause(500);
            $this->assertSame([Carbon::parse($salesEnd)->format('M j, Y'), true], $this->datePickerField($browser, 'input.datepicker-ticket-sales-end'));
            $browser->script('document.querySelector("input.datepicker-ticket-sales-end")._flatpickr.setDate("'.$newEnd.'", true);');

            // EARLY goes; FRIENDS keeps an expiry that can be changed.
            $this->press($browser, '.ticket-tab[data-tab="promo_codes"]');
            $browser->script('document.querySelector("[data-ticket-pane=promo_codes] .mb-6 > div:nth-of-type(1) button.ms-auto").scrollIntoView({ block: "center" });');
            $browser->click('[data-ticket-pane="promo_codes"] .mb-6 > div:nth-of-type(1) button.ms-auto')->pause(500);
            $this->assertSame([Carbon::parse($expires)->format('M j, Y'), true], $this->datePickerField($browser, '[data-ticket-pane="promo_codes"] input.datepicker-promo-date'));
            $browser->script('document.querySelector("[data-ticket-pane=promo_codes] input.datepicker-promo-date")._flatpickr.setDate("'.$newExpiry.'", true);');
            $browser->pause(300);

            $this->save($browser);
        });

        $saved = Event::findOrFail($event->id);
        $this->assertSame([$newInclude], $saved->recurring_include_dates);
        $this->assertSame([$excludeB], $saved->recurring_exclude_dates);
        $this->assertSame([$newEnd.' 20:00:00'], Ticket::where('event_id', $event->id)->where('is_deleted', false)->where('is_addon', false)->get()->map(fn ($ticket) => Carbon::parse($ticket->sales_end_at)->format('Y-m-d H:i:s'))->all());
        $this->assertSame(['FRIENDS'], PromoCode::where('event_id', $event->id)->pluck('code')->all());
        $this->assertSame($newExpiry.' 12:00:00', $friends->fresh()->expires_at->format('Y-m-d H:i:s'));
    }

    /**
     * A preset replaces the promo codes, and the codes' rows are drawn by their place: the first of
     * the preset's codes kept the date picker of the code it replaced, showing that code's expiry
     * while it sent none, and a code past the number there were had no date picker at all.
     */
    public function test_a_preset_over_dated_promo_codes_gives_each_code_its_own_date_picker(): void
    {
        $event = $this->ticketEvent();
        PromoCode::create(['event_id' => $event->id, 'code' => 'EARLY', 'type' => 'percentage', 'value' => 10, 'is_active' => true, 'expires_at' => now()->addDays(2)->format('Y-m-d').' 12:00:00']);
        $preset = TicketPreset::create(['role_id' => $this->talent->id, 'name' => 'Festival', 'kind' => 'tickets', 'is_default' => false, 'sort_order' => 2, 'settings' => [
            'currency_code' => 'USD', 'payment_method' => 'cash',
            'tickets' => [['type' => 'Day pass', 'price' => 30]],
            'promo_codes' => [['code' => 'FEST10', 'type' => 'percentage', 'value' => 10, 'is_active' => true], ['code' => 'FEST20', 'type' => 'percentage', 'value' => 20, 'is_active' => true]],
        ]]);
        $expiry = now()->addDays(8)->format('Y-m-d');

        $this->browse(function (Browser $browser) use ($event, $preset, $expiry) {
            $this->openExisting($browser, $event);
            $this->openTickets($browser);
            $browser->script('window.confirm = function () { return true; };');
            $this->press($browser, '[data-preset-chip="'.$preset->encodeId().'"]');
            $browser->pause(800);
            $this->press($browser, '.ticket-tab[data-tab="promo_codes"]');

            $row = '[data-ticket-pane="promo_codes"] .mb-6 > div:nth-of-type(%d) input.datepicker-promo-date';
            $this->assertSame(['', true], $this->datePickerField($browser, sprintf($row, 1)), 'no date left over from the code it replaced');
            $this->assertSame(['', true], $this->datePickerField($browser, sprintf($row, 2)), 'and a calendar for the second code too');
            $browser->script('document.querySelector('.json_encode(sprintf($row, 2)).')._flatpickr.setDate("'.$expiry.'", true);');
            $browser->pause(300);

            $this->save($browser);
        });

        $codes = PromoCode::where('event_id', $event->id)->orderBy('code')->get();
        $this->assertSame(['FEST10', 'FEST20'], $codes->pluck('code')->all());
        $this->assertNull($codes[0]->expires_at);
        $this->assertSame($expiry.' 23:59:00', $codes[1]->expires_at->format('Y-m-d H:i:s'));
    }

    public function test_a_preset_chip_fills_the_tab_and_a_hand_edit_puts_it_out(): void
    {
        [, $special] = $this->makePresets();

        $this->browse(function (Browser $browser) use ($special) {
            $this->openNew($browser);
            $this->fillBasics($browser, 'Preset Night');
            $browser->script('document.querySelector(\'a[data-section="section-tickets"]\').click();');
            $browser->waitUntil('document.getElementById("section-tickets").style.display === "block"', 10);

            // A new event starts on the default, both of its types.
            $state = $browser->script('return {
                lit: document.querySelector("[data-preset-chip].is-on") && document.querySelector("[data-preset-chip].is-on").innerText.trim(),
                prices: window.vueApp.tickets.map(function (t) { return [t.type, t.price]; }),
            };')[0];
            $this->assertSame('Regular · $3 to $5', $state['lit']);
            $this->assertSame([['Entry', 5], ['Reduced', 3]], $state['prices']);

            $this->press($browser, '[data-preset-chip="'.$special->encodeId().'"]');
            $state = $browser->script('return {
                lit: document.querySelector("[data-preset-chip].is-on").innerText.trim(),
                prices: window.vueApp.tickets.map(function (t) { return [t.type, t.price]; }),
                summary: document.querySelector("a[data-section=section-tickets] .section-nav-summary").innerText.trim(),
                posted: document.querySelector("input[name=ticket_preset_id]").value,
            };')[0];
            $this->assertSame('Special · $20', $state['lit']);
            $this->assertSame([['', 20]], $state['prices']);
            $this->assertSame('Special · $20', $state['summary']);
            $this->assertSame($special->encodeId(), $state['posted']);
            $this->assertStringContainsString('Tickets: Special · $20', $this->barText($browser));
            // The instructions box is a markdown editor that keeps its own text and writes it back
            // on submit: the preset's instructions must be in the editor, not only in the model.
            $this->assertSame('Pay online before the show', $browser->script('var f = document.getElementById("payment_instructions"); return f._easyMDE ? f._easyMDE.value() : f.value;')[0]);

            // The first change by hand: the tab no longer stands on the preset.
            $browser->script('var el = document.querySelector("input[name=\"tickets[0][price]\"]"); el.value = "18"; el.dispatchEvent(new Event("input", { bubbles: true }));');
            $browser->pause(300);
            $this->assertSame(0, $browser->script('return document.querySelectorAll("[data-preset-chip].is-on").length;')[0]);
            $this->assertSame('', $browser->script('return document.querySelector("input[name=ticket_preset_id]").value;')[0]);

            $this->save($browser);
        });

        $event = Event::where('name', 'Preset Night')->firstOrFail();
        $this->assertSame([18.0], Ticket::where('event_id', $event->id)->where('is_deleted', false)->pluck('price')->map(fn ($p) => (float) $p)->all());
        $this->assertSame('Pay online before the show', $event->payment_instructions);
        $this->assertNull($event->ticket_preset_id);
    }

    public function test_a_chip_asks_before_replacing_what_was_typed_and_the_bar_says_what_save_removes(): void
    {
        [$regular, $special] = $this->makePresets();
        $event = $this->ticketEvent();

        $this->browse(function (Browser $browser) use ($special, $event) {
            // A new event, on Regular: something typed on the tab that a chip would replace.
            $this->openNew($browser);
            $this->fillBasics($browser, 'Asked First');
            $this->openTickets($browser);
            $browser->script('window.__asked = 0; window.confirm = function () { window.__asked++; return false; };');
            $browser->script('var el = document.querySelector("input[name=terms_url]"); el.value = "https://example.org/terms"; el.dispatchEvent(new Event("input", { bubbles: true }));');
            $browser->pause(200);

            $this->press($browser, '[data-preset-chip="'.$special->encodeId().'"]');
            $state = $browser->script('return { asked: window.__asked, lit: document.querySelector("[data-preset-chip].is-on").innerText.trim(), terms: document.querySelector("input[name=terms_url]").value };')[0];
            $this->assertSame(1, $state['asked'], 'a chip asks before it replaces what was typed');
            $this->assertSame('Regular · $3 to $5', $state['lit'], 'and said no, nothing changed');
            $this->assertSame('https://example.org/terms', $state['terms']);

            // A saved event with ticket types: a chip, then Not needed. Save deletes the types,
            // and the bar says that, not that a preset replaces them.
            $this->leave($browser);
            $this->openExisting($browser, $event);
            $this->openTickets($browser);
            $this->press($browser, '[data-preset-chip="'.$special->encodeId().'"]');
            $this->assertStringContainsString('Special', $this->barText($browser));
            $this->press($browser, '#ticket_choice_none');
            $bar = $this->barText($browser);
            $this->assertStringContainsString(__('messages.saving_removes_ticket_types'), $bar);
            $this->assertStringNotContainsString('Special', $bar);
        });
    }

    public function test_a_team_member_picks_a_preset_and_never_types_a_price(): void
    {
        [, $special] = $this->makePresets();
        $member = User::factory()->create(['email_verified_at' => now()]);
        $this->talent->users()->attach($member->id, ['level' => 'admin']);
        TicketPresets::setTeamUsesPresets($this->talent, true);

        $this->browse(function (Browser $browser) use ($member, $special) {
            $this->leave($browser);
            $browser->loginAs($member)
                ->visit('/journeytalent/add-event?visit='.uniqid())
                ->waitFor('#event_name', 15)
                ->waitUntil('window.vueApp !== undefined', 15);
            $this->fillBasics($browser, 'Staff Night');
            $browser->script('document.querySelector(\'a[data-section="section-tickets"]\').click();');
            $browser->waitUntil('document.getElementById("section-tickets").style.display === "block"', 10);

            $state = $browser->script('return {
                priceFields: document.querySelectorAll("#section-tickets input[name*=price]").length,
                modeTiles: document.querySelectorAll("#section-tickets .ticket-mode-radio").length,
                lit: document.querySelector("[data-preset-tile].is-on").innerText.trim(),
            };')[0];
            $this->assertSame(0, $state['priceFields'], 'nothing on a bound member\'s tab takes a price');
            $this->assertSame(0, $state['modeTiles']);
            $this->assertStringContainsString('Regular', $state['lit']);

            $this->press($browser, '[data-preset-tile="'.$special->encodeId().'"]');
            $this->assertStringContainsString('$20', $browser->script('return document.getElementById("ticket-preset-picked").innerText;')[0]);
            $this->assertSame('1', $browser->script('return document.querySelector("input[name=ticket_preset_apply]").value;')[0]);

            $this->save($browser);
        });

        $event = Event::where('name', 'Staff Night')->firstOrFail();
        $this->assertSame([20.0], Ticket::where('event_id', $event->id)->where('is_deleted', false)->pluck('price')->map(fn ($p) => (float) $p)->all());
        $this->assertSame($this->owner->id, (int) $event->user_id, 'on the owner\'s account');
    }

    public function test_free_registration_is_one_press_on_the_tickets_tab(): void
    {
        $this->browse(function (Browser $browser) {
            $this->openNew($browser);
            $this->fillBasics($browser, 'Open Mic');

            $state = $browser->script('return {
                choice: window.vueApp.ticketChoice,
                onEventTab: document.querySelectorAll("#section-details .event-tile, #section-details [name=rsvp_limit]").length,
            };')[0];
            $this->assertNull($state['choice'], 'sanity check: a schedule with no events starts with no choice made');
            $this->assertSame(0, $state['onEventTab'], 'the Event tab asks nothing about tickets');

            // The bar says how the event will be saved, and nothing else: it used to offer "Add
            // location" and "Add tickets" as well. The way to tickets is their tab, which says
            // "No tickets" under its name.
            $this->assertSame('Visibility: Public', preg_replace('/\s+/', ' ', $this->barText($browser)));
            $this->assertSame('No tickets', $browser->script('return document.querySelector("a[data-section=section-tickets] .section-nav-summary").innerText.trim();')[0]);
            $browser->script('document.querySelector(\'a[data-section="section-tickets"]\').click();');
            $browser->waitUntil('document.getElementById("section-tickets").style.display === "block"', 10);

            $this->press($browser, '#ticket_choice_rsvp');
            $browser->pause(300);

            $state = $browser->script('return {
                pressed: document.getElementById("ticket_choice_rsvp").getAttribute("aria-pressed"),
                mode: window.vueApp.ticketMode,
                posted: [document.querySelector("input[name=rsvp_enabled]").value, document.querySelector("input[name=tickets_enabled]").value],
                summary: document.querySelector("a[data-section=section-tickets] .section-nav-summary").innerText.trim(),
                dot: getComputedStyle(document.querySelector("a[data-section=section-tickets] .section-nav-dot")).display !== "none",
                focused: document.activeElement && document.activeElement.id,
                moreRow: document.querySelector(".event-subrow[data-tab=checkout]").offsetParent !== null,
                moreTitle: document.querySelector(".event-subrow[data-tab=checkout] .event-row-title").innerText.trim(),
                salesRow: document.querySelector(".event-subrow[data-tab=sales_rules]").offsetParent !== null,
                optionsOpen: window.vueApp.activeTicketTab,
            };')[0];

            $this->assertSame('true', $state['pressed']);
            $this->assertSame('rsvp', $state['mode']);
            $this->assertSame(['1', '0'], $state['posted']);
            $this->assertSame('Free registration', $state['summary'], 'the tile\'s own name');
            $this->assertTrue($state['dot'], 'the Tickets tab shows it has an unsaved change');
            $this->assertSame('rsvp_limit', $state['focused'], 'the limit is the first thing asked, and has the caret');
            $this->assertTrue($state['moreRow'], 'the rest is one row away');
            $this->assertSame('Registration form', $state['moreTitle'], 'named for what it is on free registration');
            $this->assertFalse($state['salesRow'], 'how ticket sales run is not a question for free registration');
            $this->assertSame('tickets', $state['optionsOpen'], 'and closed until asked for');

            // Pressing the tab you are already on leaves its rows alone. It used to press the
            // first one, which opened Payment.
            $browser->script('document.querySelector(\'a[data-section="section-tickets"]\').click();');
            $browser->pause(300);
            $this->assertSame('tickets', $browser->script('return window.vueApp.activeTicketTab;')[0]);

            // A tile that is on does nothing when pressed again: switching off is "Not needed".
            $browser->type('#rsvp_limit', '40');
            $this->press($browser, '#ticket_choice_rsvp');
            $this->assertSame('rsvp', $browser->script('return window.vueApp.ticketChoice;')[0]);

            $this->save($browser);
        });

        $event = Event::where('name', 'Open Mic')->firstOrFail();
        $this->assertTrue((bool) $event->rsvp_enabled);
        $this->assertFalse((bool) $event->tickets_enabled);
        $this->assertSame(40, (int) $event->rsvp_limit);
    }

    public function test_selling_tickets_is_a_line_per_type_with_the_rest_in_rows(): void
    {
        $this->browse(function (Browser $browser) {
            $this->openNew($browser);
            $this->fillBasics($browser, 'Paid Night');
            $this->openTickets($browser);

            $this->press($browser, '#ticket_choice_tickets');
            $browser->waitFor('#section-tickets [name="tickets[0][price]"]', 5)
                ->pause(200);
            $this->assertSame('tickets[0][price]', $browser->script('return document.activeElement.getAttribute("name");')[0], 'the price has the caret');

            $browser->type('#section-tickets [name="tickets[0][type]"]', 'Door')
                ->type('#section-tickets [name="tickets[0][price]"]', '12')
                ->type('#section-tickets [name="tickets[0][quantity]"]', '80')
                ->pause(300);

            $state = $browser->script('
                var row = function (tab) { return document.querySelector(".event-subrow[data-tab=" + tab + "] .event-row-summary"); };
                var description = document.querySelector("[name=\'tickets[0][description]\']");
                return {
                    summary: document.querySelector("a[data-section=section-tickets] .section-nav-summary").innerText.trim(),
                    strip: document.querySelectorAll("#section-tickets .ticket-tab.text-center").length,
                    rows: ["payment", "checkout", "sales_rules", "promo_codes", "add_ons"].map(function (tab) { return row(tab) !== null && row(tab).offsetParent !== null; }),
                    payment: row("payment").innerText.trim(),
                    paymentWarns: row("payment").classList.contains("is-warn"),
                    descriptionShown: description.closest(".mt-4").offsetParent !== null,
                    sameLine: document.querySelector("[name=\'tickets[0][price]\']").getBoundingClientRect().top === document.querySelector("[name=\'tickets[0][type]\']").getBoundingClientRect().top,
                };
            ')[0];

            $this->assertSame('Door $12', $state['summary'], 'each type with its price, as the event page writes it');
            $this->assertSame(0, $state['strip'], 'no second row of tabs');
            $this->assertSame([true, true, true, true, true], $state['rows']);
            // The band over the types says what it costs; the row says how it stands, in its own grey.
            $this->assertSame('Stripe not connected', $state['payment'], 'a price with no way to be paid says so without being opened');
            $this->assertFalse($state['paymentWarns']);
            $this->assertFalse($state['descriptionShown'], 'an empty description stays folded');
            $this->assertTrue($state['sameLine'], 'price and type share a line');

            // A row opens in place, and opening another closes it.
            $this->press($browser, '.event-subrow[data-tab=checkout]');
            $this->assertTrue($browser->script('return document.querySelector("[data-ticket-pane=checkout]").offsetParent !== null;')[0]);
            $this->press($browser, '.event-subrow[data-tab=payment]');
            $open = $browser->script('return [document.querySelector("[data-ticket-pane=checkout]").offsetParent !== null, document.querySelector("[data-ticket-pane=payment]").offsetParent !== null];')[0];
            $this->assertSame([false, true], $open);

            // "Not needed" is the off switch, and the type typed above is still there when the
            // choice comes back on.
            $this->press($browser, '#ticket_choice_none');
            $this->assertNull($browser->script('return window.vueApp.ticketChoice;')[0]);
            $this->press($browser, '#ticket_choice_tickets');
            $this->assertSame('Door', $browser->script('return document.querySelector("[name=\'tickets[0][type]\']").value;')[0]);

            $this->save($browser);
        });

        $event = Event::where('name', 'Paid Night')->firstOrFail();
        $this->assertTrue((bool) $event->tickets_enabled);
        $ticket = Ticket::where('event_id', $event->id)->firstOrFail();
        $this->assertSame('Door', $ticket->type);
        $this->assertEquals(12, (float) $ticket->price);
        $this->assertEquals(80, (int) $ticket->quantity);
    }

    /**
     * A promo code row added and then abandoned, in a choice that is switched off before saving:
     * its empty required field used to refuse the save, with the field nowhere on screen.
     */
    public function test_a_promo_row_left_behind_does_not_refuse_a_registration_save(): void
    {
        $event = $this->ticketEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);
            $this->openTickets($browser);

            $browser->script('window.vueApp.$refs.promoCodesEditor.addPromoCode();');
            $browser->pause(300);
            $this->assertFalse($browser->script('return document.getElementById("edit-form").checkValidity();')[0], 'sanity check: while tickets are on, the empty code is a required field');

            $this->press($browser, '#ticket_choice_rsvp');
            $browser->pause(300);
            $this->assertTrue($browser->script('return document.getElementById("edit-form").checkValidity();')[0], 'with tickets off it is not asked for');

            $this->save($browser);
        });

        $saved = Event::findOrFail($event->id);
        $this->assertTrue((bool) $saved->rsvp_enabled);
        $this->assertFalse((bool) $saved->tickets_enabled);
    }

    public function test_an_empty_promo_code_opens_its_row_and_keeps_the_page_unsaved(): void
    {
        $event = $this->ticketEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);

            // On the Event tab, with every row of the Tickets tab closed.
            $browser->script('
                window.vueApp.$refs.promoCodesEditor.addPromoCode();
                window.vueApp.isDirty = true;
                window._skipUnsavedWarning = true;
            ');
            $browser->pause(300);
            $this->assertSame('tickets', $browser->script('return window.vueApp.activeTicketTab;')[0], 'sanity check: no row is open');

            $browser->script('document.getElementById("edit-form").requestSubmit();');
            $browser->pause(700);

            $state = $browser->script('return {
                onForm: window.location.pathname.includes("edit-event"),
                tab: document.getElementById("section-tickets").style.display,
                row: window.vueApp.activeTicketTab,
                fieldShown: document.querySelector("[name=\'promo_codes[0][code]\']").offsetParent !== null,
                focused: document.activeElement.getAttribute("name"),
                dirty: window.vueApp.isDirty,
            };')[0];

            $this->assertTrue($state['onForm']);
            $this->assertSame('block', $state['tab'], 'the Tickets tab is opened');
            $this->assertSame('promo_codes', $state['row'], 'and the row the field is in');
            $this->assertTrue($state['fieldShown']);
            $this->assertSame('promo_codes[0][code]', $state['focused']);
            $this->assertTrue($state['dirty'], 'a save the browser refused leaves the page unsaved');
        });

        $this->assertSame(0, PromoCode::where('event_id', $event->id)->count());
    }

    public function test_a_link_elsewhere_stays_put_while_it_is_retyped_and_comes_back_after_off(): void
    {
        $event = $this->makeEvent(['registration_url' => 'https://tickets.example.org/jazz']);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);
            $this->openTickets($browser);

            $this->assertSame('external', $browser->script('return window.vueApp.ticketChoice;')[0], 'sanity check: a saved link means that choice is on');

            // Clearing the field to retype it must not take the field away.
            $browser->script('
                var field = document.getElementById("registration_url");
                field.value = "";
                field.dispatchEvent(new Event("input", { bubbles: true }));
            ');
            $browser->pause(300);
            $state = $browser->script('return [window.vueApp.ticketChoice, document.getElementById("registration_url").offsetParent !== null];')[0];
            $this->assertSame(['external', true], $state);

            // Off clears what guests would be shown; on again brings back what was there.
            $browser->type('#registration_url', 'https://tickets.example.org/new')->pause(200);
            $this->press($browser, '#ticket_choice_none');
            $browser->pause(300);
            $off = $browser->script('return [window.vueApp.ticketChoice, window.vueApp.event.registration_url];')[0];
            $this->assertSame([null, ''], $off);

            $this->press($browser, '#ticket_choice_external');
            $browser->pause(300);
            $this->assertSame('https://tickets.example.org/new', $browser->script('return document.getElementById("registration_url").value;')[0]);
        });

        $this->assertSame('https://tickets.example.org/jazz', Event::findOrFail($event->id)->registration_url, 'nothing was saved');
    }

    /**
     * The ticket status of an event sold elsewhere (ElsewhereSaleState) is a radiogroup: a press is
     * heard on `change`, saved, and drawn again as picked; and "Starting price" shows only while a
     * price is typed and "Up to" is empty.
     */
    public function test_a_ticket_status_picked_under_tickets_elsewhere_is_saved_and_comes_back(): void
    {
        $event = $this->makeEvent(['registration_url' => 'https://tickets.example.org/jazz', 'ticket_price' => 60, 'ticket_currency_code' => 'GBP']);
        $notYet = '#section-tickets input[name="external_sale_state"][value="not_started"] + span';

        $this->browse(function (Browser $browser) use ($event, $notYet) {
            $this->openExisting($browser, $event);
            $this->openTickets($browser);

            $this->assertSame('', $browser->script('return document.querySelector(\'#section-tickets input[name="external_sale_state"]:checked\').value;')[0], 'On sale by default');
            $this->assertTrue($browser->script('return !! document.getElementById("ticket_price_from");')[0], 'a price and no top: Starting price is offered');

            $this->press($browser, $notYet);
            $this->assertSame('not_started', $browser->script('return window.vueApp.event.external_sale_state;')[0]);
            $this->assertTrue($browser->script('return window.vueApp.isDirty;')[0], 'a press is a change');
            $this->save($browser);
        });

        $this->assertSame('not_started', Event::findOrFail($event->id)->external_sale_state);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);
            $this->openTickets($browser);
            $this->assertSame('not_started', $browser->script('return document.querySelector(\'#section-tickets input[name="external_sale_state"]:checked\').value;')[0], 'still picked after a reload');

            $browser->type('#ticket_price_max', '100')->pause(300);
            $this->assertFalse($browser->script('return !! document.getElementById("ticket_price_from");')[0], 'a top makes it a range: no Starting price');
        });
    }

    /**
     * Saving with tickets off removes the event's ticket types. With people already signed up that
     * is not something a slip of the finger should do.
     */
    public function test_switching_tickets_off_under_people_who_signed_up_asks_first(): void
    {
        $event = $this->ticketEvent();
        $sale = new Sale;
        $sale->event_id = $event->id;
        $sale->subdomain = 'journeytalent';
        $sale->name = 'Buyer Name';
        // Not example.com: that is a test address, and test addresses are not counted as sign-ups.
        $sale->email = 'jazzfan@gmail.com';
        $sale->event_date = Carbon::parse($event->starts_at)->format('Y-m-d');
        $sale->status = 'paid';
        $sale->payment_method = 'cash';
        $sale->payment_amount = 25;
        $sale->secret = str_repeat('a', 32);
        $sale->save();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);
            $this->openTickets($browser);

            $this->assertGreaterThan(0, $browser->script('return window.vueApp.registrantCount;')[0], 'sanity check: the form knows somebody signed up');

            // Asked, and answered no: nothing changes.
            $browser->script('window._asked = 0; window.confirm = function () { window._asked++; return false; };');
            $this->press($browser, '#ticket_choice_none');
            $this->press($browser, '#ticket_choice_rsvp');
            $state = $browser->script('return [window._asked, window.vueApp.ticketChoice];')[0];
            $this->assertSame([2, 'tickets'], $state);

            // Answered yes: it is off, and the bar says what Save will now do.
            $browser->script('window.confirm = function () { return true; };');
            $this->press($browser, '#ticket_choice_none');
            $browser->pause(300);
            $this->assertNull($browser->script('return window.vueApp.ticketChoice;')[0]);
            $this->assertSame("Saving removes this event's ticket types.", $this->barText($browser));

            // Back on: nothing to warn about.
            $this->press($browser, '#ticket_choice_tickets');
            $browser->pause(300);
            $this->assertStringNotContainsString('removes', $this->barText($browser));
        });

        $this->assertSame(2, Ticket::where('event_id', $event->id)->where('is_deleted', false)->count(), 'nothing was saved');
    }

    public function test_a_saved_venue_is_picked_from_the_list_and_another_is_found_by_email(): void
    {
        // A venue on the platform that this account has nothing to do with yet.
        $stranger = User::factory()->create(['email_verified_at' => now()]);
        $this->makeRole($stranger, 'venue', 'findmehall', ['name' => 'Find Me Hall', 'email' => 'findme@gmail.com', 'address1' => '9 Lookup Lane', 'city' => 'Boston']);

        $this->browse(function (Browser $browser) {
            $this->openNew($browser);
            $this->fillBasics($browser, 'Two Venues');

            // The list of saved venues is where it always was.
            $browser->waitFor('#selected_venue', 5)->select('#selected_venue')->pause(300);
            $this->assertStringContainsString('Blue Note, 131 W 3rd St, New York', $browser->script('return document.querySelector("#event-location .event-picked").innerText;')[0]);

            // Change, then find a different venue by its email.
            $browser->script('
                Array.prototype.find.call(document.querySelectorAll("#event-location .event-picked button"), function (b) { return b.textContent.trim() === "Change"; }).click();
            ');
            $browser->waitFor('#selected_venue', 5);
            $browser->script('
                Array.prototype.find.call(document.querySelectorAll("#event-location button.event-link"), function (b) { return b.textContent.trim() === "New venue"; }).click();
            ');
            $browser->waitFor('#venue_name', 5);
            $browser->script('
                Array.prototype.find.call(document.querySelectorAll("#event-location button.event-link"), function (b) { return b.textContent.indexOf("email or phone") !== -1; }).click();
            ');
            $browser->waitFor('#venue_email', 5)
                ->type('#venue_email', 'findme@gmail.com');
            $browser->script('document.getElementById("venue_email").dispatchEvent(new Event("blur"));');
            $browser->waitUntil('window.vueApp.venueSearchResults && window.vueApp.venueSearchResults.length === 1', 10);

            $browser->script('
                Array.prototype.find.call(document.querySelectorAll("#event-location button"), function (b) { return b.textContent.trim() === "Select"; }).click();
            ');
            $browser->waitUntil('window.vueApp.selectedVenue && window.vueApp.selectedVenue.name === "Find Me Hall"', 5)->pause(200);
            $this->assertStringContainsString('Find Me Hall, 9 Lookup Lane, Boston', $browser->script('return document.querySelector("#event-location .event-picked").innerText;')[0]);

            $this->save($browser);
        });

        $event = Event::where('name', 'Two Venues')->firstOrFail();
        $this->assertSame(['findmehall'], $event->roles()->where('roles.type', 'venue')->pluck('subdomain')->all());
    }

    /**
     * A person who picks from a dropdown makes the browser fire `input` and then `change`, and
     * between the two the page has room to redraw. The form wrote its unsaved-changes note on
     * that `input`, Vue redrew, and the redraw put the dropdown back on the value its model still
     * held, so `change` read "Please select". From 1.0.135 nothing could be picked from a list on
     * this form: not a venue (on a new event, a duplicate or one being edited), nor a frequency,
     * a payment method or a performer.
     *
     * select() cannot see it. It sets the option from a script and fires `change` alone, which is
     * why the journey above passed the whole time. Here the choice is typed into the dropdown,
     * which the browser answers with its own two events.
     */
    public function test_a_dropdown_keeps_what_is_picked_from_it_by_hand(): void
    {
        $this->browse(function (Browser $browser) {
            $this->openNew($browser);

            // The first thing done on the page, and the events the browser itself fired for it.
            $browser->waitFor('#selected_venue', 5);
            $browser->script('
                window._picked = [];
                var list = document.getElementById("selected_venue");
                ["input", "change"].forEach(function (type) {
                    list.addEventListener(type, function () { window._picked.push(type + ":" + list.selectedIndex); });
                });
            ');
            $browser->keys('#selected_venue', 'B')->pause(400);

            $this->assertSame(['input:1', 'change:1'], $browser->script('return window._picked;')[0], 'the browser fires both, and the choice is still there for the second');
            $this->assertStringContainsString('Blue Note, 131 W 3rd St, New York', $browser->script('return document.querySelector("#event-location .event-picked").innerText;')[0]);
            $this->assertSame(UrlUtils::encodeId($this->venue->id), $browser->script('return document.querySelector("#edit-form input[name=venue_id]").value;')[0]);
            // The choice still counts as a change to the page, now that only `change` says so.
            $this->assertTrue($browser->script('return window.vueApp.isDirty && window.vueApp.sectionDirty["section-details"] === true;')[0]);

            $this->fillBasics($browser, 'Picked By Hand');
            $this->save($browser);
        });

        $event = Event::where('name', 'Picked By Hand')->firstOrFail();
        $this->assertSame(['journeyvenue'], $event->roles()->where('roles.type', 'venue')->pluck('subdomain')->all());

        // A dropdown that already holds a value: it used to go back to that one.
        $this->browse(function (Browser $browser) {
            $this->openNew($browser);
            $browser->script('document.getElementById("recurring").click();');
            $browser->waitFor('select[name="recurring_frequency"]', 5);
            $this->assertSame('weekly', $browser->script('return window.vueApp.event.recurring_frequency;')[0]);

            $browser->keys('select[name="recurring_frequency"]', 'Y')->pause(400);

            $this->assertSame('yearly', $browser->script('return window.vueApp.event.recurring_frequency;')[0]);
            $this->assertSame('yearly', $browser->script('return document.querySelector("select[name=recurring_frequency]").value;')[0]);
        });
    }

    public function test_an_event_that_exists_opens_on_its_fields_and_says_what_a_change_will_do(): void
    {
        $event = $this->makeEvent();
        $event->roles()->attach($this->venue->id, ['is_accepted' => true]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);
            // Long enough for the form to finish setting itself up: it arms its change tracking
            // after that, and anything still writing to its lists then would read as an edit.
            $browser->waitFor('#event_name', 10)->pause(1500);

            $page = $browser->script('return {
                title: document.querySelector("h2[v-pre], .event-eyebrow + div h2").innerText.trim(),
                eyebrow: document.querySelector(".event-eyebrow").innerText.trim(),
                badge: document.getElementById("event-saved-state").innerText.trim(),
                name: document.getElementById("event_name").value,
                place: document.querySelector("#event-location .event-picked").innerText,
                sections: [document.getElementById("event-basics").offsetParent !== null, document.getElementById("event-location").offsetParent !== null],
                idle: document.querySelector(".event-bar-save").classList.contains("is-idle"),
                link: document.querySelector(".event-url-strip").innerText,
            };')[0];

            $this->assertSame('Jazz Night', $page['title'], 'the page is titled with the event');
            $this->assertSame('EDIT EVENT', strtoupper($page['eyebrow']));
            $this->assertSame('Public', $page['badge']);
            $this->assertSame('Jazz Night', $page['name'], 'and its fields are on screen, with no card to click through');
            $this->assertStringContainsString('Blue Note, 131 W 3rd St, New York', $page['place']);
            $this->assertSame([true, true], $page['sections']);
            $this->assertTrue($page['idle'], 'with nothing changed, Save does not ask to be pressed');
            $this->assertSame('No unsaved changes', $this->barText($browser));
            $this->assertFalse($browser->script('return window.vueApp.isDirty;')[0], 'opening an event is not an edit');
            $this->assertStringContainsString('journeytalent', $page['link']);

            // The badge is the way to where visibility is changed.
            $browser->click('#event-saved-state');
            $browser->waitUntil('document.getElementById("section-listing").style.display === "block"', 10);

            // Choosing Draft: the tab says so, the bar says what Save will do, and the badge keeps
            // saying what is saved.
            $browser->script('document.querySelector("#section-listing input[type=radio][value=draft]").click();');
            $browser->pause(300);

            $state = $browser->script('return {
                summary: document.querySelector("a[data-section=section-listing] .section-nav-summary").innerText.trim(),
                dot: getComputedStyle(document.querySelector("a[data-section=section-listing] .section-nav-dot")).display !== "none",
                save: document.querySelector(".event-bar-save").innerText.trim(),
                idle: document.querySelector(".event-bar-save").classList.contains("is-idle"),
                badge: document.getElementById("event-saved-state").innerText.trim(),
            };')[0];

            $this->assertStringStartsWith('Draft', $state['summary']);
            $this->assertTrue($state['dot']);
            $this->assertSame('Save draft', $state['save']);
            $this->assertFalse($state['idle']);
            $this->assertSame('Public', $state['badge']);
            $this->assertSame('Saving hides this event from the public.', $this->barText($browser));

            // Back to Public: nothing about visibility is left to warn about, the edit is still unsaved.
            $browser->script('document.querySelector("#section-listing input[type=radio][value=public]").click();');
            $browser->pause(300);
            $this->assertSame('Unsaved: Listing', $this->barText($browser));
        });

        $this->assertFalse((bool) Event::findOrFail($event->id)->is_draft, 'nothing was saved');
    }

    public function test_an_event_saved_without_a_place_opens_with_the_venue_fields_showing(): void
    {
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);
            $browser->waitFor('#event_name', 10)->pause(1500);

            $state = $browser->script('return {
                inPerson: window.vueApp.isInPerson,
                picker: document.getElementById("selected_venue") !== null && document.getElementById("selected_venue").offsetParent !== null,
                dirty: window.vueApp.isDirty,
            };')[0];

            $this->assertTrue($state['inPerson'], 'two unpressed pills said nothing about a missing place');
            $this->assertTrue($state['picker'], 'the saved venues are offered');
            $this->assertFalse($state['dirty'], 'and showing them is not an edit');
        });
    }

    public function test_an_empty_name_brings_the_event_tab_back(): void
    {
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event, '#section-listing');
            $browser->waitUntil('document.getElementById("section-listing").style.display === "block"', 10);

            $this->assertFalse($browser->script('return document.getElementById("event_name").offsetParent !== null;')[0], 'sanity check: the name field is on another tab');

            $browser->script('
                var name = document.getElementById("event_name");
                name.value = "";
                name.dispatchEvent(new Event("input", { bubbles: true }));
                window._skipUnsavedWarning = true;
                document.getElementById("edit-form").requestSubmit();
            ');
            $browser->pause(600);

            $state = $browser->script('return {
                onForm: window.location.pathname.includes("edit-event"),
                tab: document.getElementById("section-details").style.display,
                nameShown: document.getElementById("event_name").offsetParent !== null,
            };')[0];

            $this->assertTrue($state['onForm'], 'the save was refused');
            $this->assertSame('block', $state['tab']);
            $this->assertTrue($state['nameShown'], 'the field that is wrong is on screen');
        });

        $this->assertSame('Jazz Night', Event::findOrFail($event->id)->name);
    }

    public function test_cancel_asks_before_it_discards_and_leaves_at_once_when_there_is_nothing_to_lose(): void
    {
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);

            $browser->script('
                var name = document.getElementById("event_name");
                name.value = "Half a thought";
                name.dispatchEvent(new Event("input", { bubbles: true }));
            ');
            $browser->pause(200);
            $browser->script('document.querySelector(".event-save-actions .event-bar-text").click();');
            $browser->pause(300);

            $this->assertSame('Discard unsaved changes?', $this->barText($browser));
            $this->assertTrue($browser->script('return window.location.pathname.includes("edit-event");')[0], 'Cancel did not leave');

            // Keep editing: the bar goes back to saying what is unsaved.
            $browser->script('
                Array.prototype.find.call(document.querySelectorAll(".event-save-actions button"), function (b) { return b.offsetParent !== null && b.textContent.trim() === "Keep editing"; }).click();
            ');
            $browser->pause(300);
            $this->assertSame('Unsaved: Event', $this->barText($browser));

            // With nothing changed, Cancel leaves without asking. It goes back to where the form
            // was opened from, so this arrives the way a person does: by following a link from
            // the schedule (a visit() carries no referrer, and Cancel would have nowhere to go).
            $this->leave($browser);
            $browser->visit('/journeytalent/schedule')->waitForLocation('/journeytalent/schedule', 15);
            $browser->script('window.location.href = '.json_encode('/journeytalent/edit-event/'.UrlUtils::encodeId($event->id)).';');
            $browser->waitFor('#edit-form', 15)->waitUntil('window.vueApp !== undefined', 15);
            $browser->script('document.querySelector(".event-save-actions .event-bar-text").click();');
            $browser->waitForLocation('/journeytalent/schedule', 15);
        });

        $this->assertSame('Jazz Night', Event::findOrFail($event->id)->name);
    }

    public function test_a_pasted_image_becomes_the_flyer(): void
    {
        $this->browse(function (Browser $browser) {
            $this->openNew($browser);

            $browser->script('
                var bytes = Uint8Array.from(atob("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=="), function (c) { return c.charCodeAt(0); });
                var transfer = new DataTransfer();
                transfer.items.add(new File([bytes], "pasted.png", { type: "image/png" }));
                document.dispatchEvent(new ClipboardEvent("paste", { clipboardData: transfer, bubbles: true, cancelable: true }));
            ');
            $browser->waitUntil('document.getElementById("image_preview").style.display !== "none"', 10);

            $state = $browser->script('return {
                files: document.getElementById("flyer_image").files.length,
                name: document.getElementById("flyer_image").files[0].name,
                tile: document.getElementById("flyer-choose-btn").offsetParent !== null,
                dirty: window.vueApp.sectionDirty["section-details"] === true,
            };')[0];

            $this->assertSame(1, $state['files']);
            $this->assertSame('pasted.png', $state['name']);
            $this->assertFalse($state['tile'], 'the picked image stands where the tile was');
            $this->assertTrue($state['dirty']);

            // A pasted image is not a flyer while another tab is the one on screen.
            $browser->script('document.getElementById("clear-flyer-preview-btn").click(); window.showEventSection("section-tickets");');
            $browser->pause(200);
            $browser->script('
                var transfer = new DataTransfer();
                transfer.items.add(new File([new Uint8Array([1, 2, 3])], "elsewhere.png", { type: "image/png" }));
                document.dispatchEvent(new ClipboardEvent("paste", { clipboardData: transfer, bubbles: true, cancelable: true }));
            ');
            $browser->pause(300);
            $this->assertSame(0, $browser->script('return document.getElementById("flyer_image").files.length;')[0]);
        });
    }

    public function test_enter_in_the_name_of_a_new_event_goes_on_to_the_date(): void
    {
        $this->browse(function (Browser $browser) {
            $this->openNew($browser);

            $browser->click('#event_name')->keys('#event_name', '{enter}')->pause(400);

            $state = $browser->script('return {
                onForm: window.location.pathname.includes("add-event"),
                calendarOpen: document.getElementById("event_date")._flatpickr.isOpen,
                dateError: window.vueApp.dateTimeError,
            };')[0];

            $this->assertTrue($state['onForm']);
            $this->assertTrue($state['calendarOpen'], 'the date picker is open, ready for the next answer');
            $this->assertSame('', $state['dateError'], 'and nobody was told off for not having picked a date yet');
        });
    }

    /**
     * A participant typed into the add form but not added used to be left out of the save
     * without a word, and changing tab could throw away what was typed.
     */
    /**
     * An organiser made each week's show from last week's and credited one band on five events.
     * A renamed Duplicate that still lists the source's performer says so under its name; the
     * word goes when the lineup changes, comes back when it is put back, and stays away for a
     * residency, whose new name names the act.
     */
    public function test_a_renamed_duplicate_says_it_still_lists_the_copied_performer(): void
    {
        $act = $this->makeRole($this->owner, 'talent', 'journeyfortune', ['name' => 'Fortune']);
        $event = $this->makeEvent(['name' => 'Fortune live', 'slug' => 'fortune-live']);
        $event->roles()->attach($act->id, ['is_accepted' => true]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->leave($browser);
            $browser->loginAs($this->owner)
                ->visit('/journeytalent/clone-event/'.UrlUtils::encodeId($event->id))
                ->waitFor('#event_name', 15)
                ->waitUntil('window.vueApp !== undefined', 15);

            $notice = 'document.getElementById("copied-lineup-notice")';
            // clear() leaves a Vue-bound field's model as it was, so empty it as a person does.
            $rename = function (string $name) use ($browser) {
                $browser->script('var f = document.getElementById("event_name"); f.value = ""; f.dispatchEvent(new Event("input", { bubbles: true }));');
                $browser->keys('#event_name', $name)->pause(300);
            };

            // Untouched: the copy is the same show, nothing to say.
            $this->assertFalse($browser->script('return !! '.$notice.';')[0]);

            // Renamed for another band: said, with the performer's name, and on the tab.
            $rename('Relative Claws live');
            $this->assertTrue($browser->script('return !! '.$notice.';')[0]);
            $this->assertStringContainsString('Fortune', $browser->script('return '.$notice.'.textContent;')[0]);
            $this->assertTrue($browser->script('return window.vueApp.tabSummaries["section-participants"].warn;')[0]);

            // A residency: the new name names the act.
            $rename('Fortune, week 2');
            $this->assertFalse($browser->script('return !! '.$notice.';')[0]);

            // The lineup changed: nothing to say. Put back: said again.
            $rename('Relative Claws live');
            $browser->script('window.__keptLineup = window.vueApp.selectedMembers.slice(); window.vueApp.selectedMembers = window.__keptLineup.filter(function (m) { return m.name !== "Fortune"; });');
            $browser->pause(300);
            $this->assertFalse($browser->script('return !! '.$notice.';')[0]);
            $browser->script('window.vueApp.selectedMembers = window.__keptLineup;');
            $browser->pause(300);
            $this->assertTrue($browser->script('return !! '.$notice.';')[0]);

            // Keep them: gone, and nothing about the form changed.
            $browser->script($notice.'.querySelectorAll("button")[1].click();');
            $browser->pause(300);
            $this->assertFalse($browser->script('return !! '.$notice.';')[0]);
        });
    }

    public function test_a_participant_typed_but_not_added_is_saved_and_survives_a_tab_change(): void
    {
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event, '#section-participants');
            $browser->waitUntil('document.getElementById("section-participants").style.display === "block"', 10);

            $browser->script('window.vueApp.$refs.lineupEditor.showAddMemberForm();');
            $browser->waitFor('#member_name', 5)
                ->type('#member_name', 'Bleeding Gums Murphy')
                ->type('#member_email', 'murphy@gmail.com')
                ->pause(300);

            // Another tab and back: nothing blocked the move, and nothing was thrown away.
            $browser->script('window.showEventSection("section-agenda");');
            $browser->pause(300);
            $state = $browser->script('return {
                moved: document.getElementById("section-agenda").style.display,
                name: window.vueApp.$refs.lineupEditor.memberName,
                phoneWired: !! window.vueApp.$refs.lineupEditor.phoneInputInstances["member_phone_input"],
            };')[0];
            $this->assertSame('block', $state['moved']);
            $this->assertSame('Bleeding Gums Murphy', $state['name']);
            $this->assertTrue($state['phoneWired'], 'the phone field is wired, whichever way the form came to be open');

            // Saved with Ctrl+S, never having pressed Add.
            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitUntil('! window.location.pathname.includes("edit-event")', 20);
        });

        $names = Event::findOrFail($event->id)->roles()->where('roles.type', 'talent')->pluck('roles.name')->all();
        $this->assertContains('Bleeding Gums Murphy', $names);
    }

    public function test_a_participant_with_no_name_is_shown_and_not_dropped(): void
    {
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event, '#section-participants');
            $browser->script('window.vueApp.$refs.lineupEditor.showAddMemberForm();');
            $browser->waitFor('#member_email', 5)->type('#member_email', 'noname@gmail.com')->pause(200);

            $browser->script('window.showEventSection("section-details"); window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->pause(700);

            $state = $browser->script('return {
                onForm: window.location.pathname.includes("edit-event"),
                tab: document.getElementById("section-participants").style.display,
                focused: document.activeElement && document.activeElement.id,
                email: window.vueApp.$refs.lineupEditor.memberEmail,
            };')[0];
            $this->assertTrue($state['onForm'], 'the save waited');
            $this->assertSame('block', $state['tab']);
            $this->assertSame('member_name', $state['focused']);
            $this->assertSame('noname@gmail.com', $state['email']);
        });
    }

    public function test_agenda_parts_are_a_line_each_and_show_times_says_what_it_removes(): void
    {
        $event = $this->makeEvent();
        foreach ([['Doors', '19:00', '20:00', ''], ['First set', '20:00', '21:00', 'Standards.']] as $i => [$name, $start, $end, $description]) {
            EventPart::create(['event_id' => $event->id, 'name' => $name, 'start_time' => $start, 'end_time' => $end, 'description' => $description, 'sort_order' => $i]);
        }

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event, '#section-agenda');
            $browser->waitFor('.event-agenda-row', 10)->pause(1200);

            $state = $browser->script('
                var rows = document.querySelectorAll(".event-agenda-row");
                var top = function (el) { return Math.round(el.getBoundingClientRect().top); };
                var first = rows[0];
                return {
                    rows: rows.length,
                    oneLine: top(first.querySelector(".event-agenda-name")) === top(first.querySelector(".event-agenda-times input")),
                    emptyDescriptionFolded: first.querySelector("textarea").offsetParent === null && first.querySelector(".event-agenda-sub .event-link") !== null,
                    writtenDescriptionShown: rows[1].querySelector(".event-agenda-sub > div").offsetParent !== null,
                    dirty: window.vueApp.isDirty,
                };
            ')[0];
            $this->assertSame(2, $state['rows']);
            $this->assertTrue($state['oneLine'], 'start, end and name share a line');
            $this->assertTrue($state['emptyDescriptionFolded']);
            $this->assertTrue($state['writtenDescriptionShown']);
            $this->assertFalse($state['dirty'], 'opening the agenda is not an edit');

            // Enter in a part's name is not Save.
            $browser->click('.event-agenda-row .event-agenda-name')->keys('.event-agenda-row .event-agenda-name', '{enter}')->pause(400);
            $this->assertTrue($browser->script('return window.location.pathname.includes("edit-event");')[0]);

            // Show times off: the fields go, the times are kept until Save, and the bar says what Save will do.
            $browser->script('document.querySelector("#section-agenda .event-tab-title button[role=switch]").click();');
            $browser->pause(300);
            $state = $browser->script('return {
                fields: document.querySelectorAll(".event-agenda-times").length,
                kept: window.vueApp.eventParts[0].start_time,
                posted: document.querySelector("input[name=\'event_parts[0][start_time]\']").value,
                dot: getComputedStyle(document.querySelector("a[data-section=section-agenda] .section-nav-dot")).display !== "none",
            };')[0];
            $this->assertSame(0, $state['fields']);
            $this->assertSame('19:00', $state['kept'], 'still there if the switch goes back on');
            $this->assertSame('', $state['posted'], 'and sent as empty, said, not left out');
            $this->assertTrue($state['dot'], 'a switch marks its tab unsaved');
            $this->assertSame('Saving removes the times from this agenda.', $this->barText($browser));

            $browser->script('document.querySelector("#section-agenda .event-tab-title button[role=switch]").click();');
            $browser->pause(300);
            $this->assertStringNotContainsString('removes', $this->barText($browser));
            $this->assertSame('19:00', $browser->script('return document.querySelector("input[name=\'event_parts[0][start_time]\']").value;')[0]);
        });

        $this->assertSame('19:00', EventPart::where('event_id', $event->id)->orderBy('sort_order')->first()->start_time, 'nothing was saved');
    }

    public function test_engagement_is_rows_that_say_their_setting_and_an_unfinished_poll_is_shown(): void
    {
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event, '#section-engagement');
            $browser->waitUntil('document.getElementById("section-engagement").style.display === "block"', 10)->pause(800);

            $state = $browser->script('return {
                strip: document.querySelectorAll("#section-engagement nav .engagement-tab").length,
                rows: Array.prototype.map.call(document.querySelectorAll("#section-engagement .event-subrow.engagement-tab"), function (r) { return r.getAttribute("data-tab"); }),
                open: window.vueApp.activeEngagementTab,
                fan: document.querySelector(".event-subrow[data-tab=fan_content] .event-row-summary").innerText.trim(),
            };')[0];
            $this->assertSame(0, $state['strip'], 'no second row of tabs');
            $this->assertSame(['polls', 'fan_content', 'feedback'], $state['rows']);
            $this->assertSame('', $state['open'], 'every row closed until one is asked for');
            // What is in force, then that it is the schedule's doing: a new schedule takes all three.
            $this->assertSame("Comments, Photos, Videos \u{00B7} Same as schedule", $state['fan']);

            // The row says the setting as it is chosen.
            $this->press($browser, '.event-subrow[data-tab=fan_content]');
            $browser->script('document.querySelector("input[name=fan_comments_enabled][value=\'0\']").click();');
            $browser->pause(300);
            $this->assertSame('Photos, Videos', $browser->script('return document.querySelector(".event-subrow[data-tab=fan_content] .event-row-summary").innerText.trim();')[0]);

            // Pressing the tab again leaves the open row open.
            $browser->script('document.querySelector(\'a[data-section="section-engagement"]\').click();');
            $browser->pause(300);
            $this->assertSame('fan_content', $browser->script('return window.vueApp.activeEngagementTab;')[0]);

            // A poll with a question and one option: Save would drop it. It is shown instead.
            $browser->script('
                var v = window.vueApp;
                v.polls.push({hash: null, question: "Which song first?", options: ["Only one", ""], is_active: true, allow_user_options: false, require_option_approval: false, pending_options: [], votes_count: 0, results: []});
                v.markTabDirty("section-engagement");
                window.showEventSection("section-details");
                window._skipUnsavedWarning = true;
            ');
            $browser->pause(300);
            $browser->script('document.getElementById("edit-form").requestSubmit();');
            $browser->pause(700);
            $state = $browser->script('return {
                onForm: window.location.pathname.includes("edit-event"),
                tab: document.getElementById("section-engagement").style.display,
                row: window.vueApp.activeEngagementTab,
                message: window.vueApp.pollError,
            };')[0];
            $this->assertTrue($state['onForm']);
            $this->assertSame('block', $state['tab']);
            $this->assertSame('polls', $state['row']);
            $this->assertSame('A poll needs a question and at least two options.', $state['message']);
        });

        $this->assertSame(0, EventPoll::where('event_id', $event->id)->count());
        $this->assertNull(Event::findOrFail($event->id)->fan_comments_enabled, 'nothing was saved');
    }

    public function test_leaving_an_events_own_sponsors_is_announced_and_a_photo_change_is_unsaved(): void
    {
        $event = $this->makeEvent(['sponsor_mode' => 'custom', 'sponsor_logos' => json_encode([['name' => 'Duff', 'logo' => 'demo_flyer_jazz.jpg', 'url' => null, 'tier' => 'gold']])]);

        $this->browse(function (Browser $browser) use ($event) {
            // The tab's old address opens Page content on its Sponsors row.
            $this->openExisting($browser, $event, '#section-event-settings');
            $browser->waitUntil('document.getElementById("section-page").style.display === "block"', 10)->pause(800);

            $state = $browser->script('return {
                open: document.getElementById("page-tab-sponsors").offsetParent !== null,
                gallery: document.getElementById("page-tab-gallery").offsetParent !== null,
                tiles: document.querySelectorAll("#page-tab-sponsors .event-tile").length,
                on: document.querySelector("#page-tab-sponsors .event-tile.is-on .event-tile-title").innerText.trim(),
                rows: document.querySelectorAll("#page-tab-sponsors .sponsor-item").length,
            };')[0];
            $this->assertTrue($state['open'], 'the Sponsors row is open');
            $this->assertFalse($state['gallery'], 'one row at a time');
            $this->assertSame(3, $state['tiles']);
            $this->assertStringContainsString("This event's own", $state['on']);
            $this->assertSame(1, $state['rows']);

            // "Same as schedule": saving would delete this event's list and its logo. Said first.
            $browser->script('document.querySelectorAll("#page-tab-sponsors .event-tile")[0].click();');
            $browser->pause(300);
            $this->assertSame("Saving removes this event's sponsors.", $this->barText($browser));
            $this->assertTrue($browser->script('return getComputedStyle(document.querySelector("a[data-section=section-page] .section-nav-dot")).display !== "none";')[0]);

            $browser->script('document.querySelectorAll("#page-tab-sponsors .event-tile")[2].click();');
            $browser->pause(300);
            $this->assertStringNotContainsString('removes', $this->barText($browser));
        });

        $this->assertSame('custom', Event::findOrFail($event->id)->sponsor_mode, 'nothing was saved');

        // A photo added, removed or moved goes through no field of the form: the gallery's own
        // change hook marks the tab, where the bar used to go on saying "No unsaved changes".
        $plain = $this->makeEvent();
        $this->browse(function (Browser $browser) use ($plain) {
            $this->openExisting($browser, $plain);
            $browser->waitFor('#event_name', 10)->pause(1500);
            $this->assertSame('No unsaved changes', $this->barText($browser));

            // A real photo, handed to the gallery the way a drop hands it over.
            $browser->script('
                var bytes = atob("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==");
                var data = new Uint8Array(bytes.length);
                for (var i = 0; i < bytes.length; i++) { data[i] = bytes.charCodeAt(i); }
                window.vueApp.galleryStore.addFiles([new File([data], "one.png", { type: "image/png" })]);
            ');
            $browser->waitUntil('window.vueApp.sectionDirty["section-page"] === true', 10);
            $this->assertSame('Unsaved: Page content', $this->barText($browser));
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    public function test_also_list_on_holds_only_ticks_that_decide_something(): void
    {
        $curator = $this->makeRole($this->owner, 'curator', 'journeycurator', ['name' => 'Springfield Live']);
        $event = $this->makeEvent();
        $event->roles()->attach($this->venue->id, ['is_accepted' => true]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event, '#section-listing');
            $browser->waitUntil('document.getElementById("section-listing").style.display === "block"', 10)->pause(500);

            $state = $browser->script('return {
                boxes: Array.prototype.map.call(document.querySelectorAll("#section-listing input[name=\'curators[]\']"), function (box) { return document.querySelector("label[for=" + box.id + "]").innerText.trim(); }),
                hint: document.querySelector("#section-listing .event-hint").innerText,
                links: document.querySelectorAll("#section-listing #copy-event-url-btn").length,
            };')[0];
            $this->assertContains('Springfield Live', $state['boxes']);
            $this->assertNotContains('Blue Note', $state['boxes'], 'the venue is decided on the Event tab');
            $this->assertStringContainsString('Blue Note', $state['hint'], 'and named, so it is not a mystery where it went');
            $this->assertSame(0, $state['links'], 'the link is under the title, once');

            // Tick the curator and save: the venue, which has no box, is still the venue.
            $browser->script('document.querySelector("#section-listing input[name=\'curators[]\']").click();');
            $browser->pause(200);
            $this->save($browser);
        });

        $attached = Event::findOrFail($event->id)->roles()->pluck('roles.id')->all();
        $this->assertContains($this->venue->id, $attached);
        $this->assertContains($curator->id, $attached);
    }

    /**
     * The setup guide follows a new organizer across the app. On a first event its card stands
     * beside the form; afterwards it is a ring in the bottom corner, which is where Save lives.
     */
    public function test_the_setup_guide_keeps_its_place_beside_the_form_and_clear_of_save(): void
    {
        $newcomer = User::factory()->create(['email_verified_at' => now()]);
        $first = $this->makeRole($newcomer, 'talent', 'journeyfirst', ['name' => 'First Timers']);
        SetupGuide::start($newcomer, $first);

        $this->browse(function (Browser $browser) use ($newcomer, $first) {
            $this->leave($browser);
            $browser->resize(1440, 900)->loginAs($newcomer)
                ->visit('/journeyfirst/add-event?visit='.uniqid())
                ->waitFor('#event_name', 15)
                ->waitUntil('window.vueApp !== undefined', 15)
                ->waitFor('.sg-dock', 15)
                ->pause(600);

            $dock = $browser->script('
                var dock = document.querySelector(".sg-dock").getBoundingClientRect();
                var form = document.getElementById("event-basics").getBoundingClientRect();
                var bar = document.querySelector(".event-save-bar").getBoundingClientRect();
                return { left: dock.left, right: dock.right, width: dock.width, bottom: dock.bottom, formRight: form.right,
                    viewport: window.innerWidth, barTop: bar.top, band: !! document.querySelector(".import-options") };
            ')[0];
            $this->assertGreaterThan($dock['formRight'], $dock['left'], 'the card stands to the right of the fields, not over them');
            $this->assertLessThanOrEqual($dock['viewport'], $dock['right'], 'and inside the window');
            $this->assertGreaterThan(150, $dock['width']);
            // The import band stands above a first event's form and moves the card down with it;
            // the card still ends above the save bar, which would paint over it.
            $this->assertTrue($dock['band'], 'sanity check: the import band is above this first event');
            $this->assertLessThanOrEqual($dock['barTop'], $dock['bottom'], 'the card ends above the save bar');

            // Once a first event exists the guide is a ring in the corner.
            $event = new Event;
            $event->user_id = $newcomer->id;
            $event->creator_role_id = $first->id;
            $event->name = 'Opening Night';
            $event->slug = 'opening-night';
            $event->starts_at = Carbon::now()->addDays(10)->setTime(18, 0)->format('Y-m-d H:i:s');
            $event->duration = 2;
            $event->save();
            $event->roles()->attach($first->id, ['is_accepted' => true]);

            $this->leave($browser);
            $browser->visit('/journeyfirst/add-event?visit='.uniqid())
                ->waitFor('#event_name', 15)
                ->waitUntil('window.vueApp !== undefined', 15)
                ->waitFor('.sg-corner', 15)
                ->pause(600);

            $overlap = $browser->script('
                var ring = document.querySelector(".sg-corner").getBoundingClientRect();
                var save = document.querySelector(".event-bar-save").getBoundingClientRect();
                var bar = document.querySelector(".event-save-bar").getBoundingClientRect();
                var apart = function (a, b) { return a.right <= b.left || b.right <= a.left || a.bottom <= b.top || b.bottom <= a.top; };
                return { shown: ring.width > 0, clearOfSave: apart(ring, save), clearOfBar: apart(ring, bar) };
            ')[0];
            $this->assertTrue($overlap['shown'], 'sanity check: the ring is on screen');
            $this->assertTrue($overlap['clearOfSave'], 'the ring does not sit on Save');
            $this->assertTrue($overlap['clearOfBar'], 'nor anywhere on the bar');

            // At the foot of the page the bar rides up past the ring, whose box is far wider than
            // what is drawn of it: the mouse has to reach Save through the rest.
            $onTop = $browser->script('
                window.scrollTo(0, document.documentElement.scrollHeight);
                var save = document.querySelector(".event-bar-save").getBoundingClientRect();
                return [.1, .5].map(function (part) {
                    var hit = document.elementFromPoint(save.left + save.width * part, save.top + save.height / 2);
                    return hit && hit.closest(".event-bar-save") ? "save" : (hit ? hit.className : "nothing");
                });
            ')[0];
            $this->assertSame(['save', 'save'], $onTop, 'Save is pressed at the foot of the page');
        });
    }

    /**
     * A save the server refuses gives the Tickets tab back as it was being edited. It used to
     * come back with "Sell tickets" still chosen and the ticket types as they are stored, so the
     * next save put the old ones back. The bar names the tab to check until something on it
     * changes, and Cancel asks, because nothing typed has been saved.
     */
    public function test_a_refused_save_keeps_the_ticket_types_and_the_bar_lets_go_of_the_tab(): void
    {
        $event = $this->ticketEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);
            $this->openTickets($browser);

            // Set the way the page's fields take a value: typed over, not appended to (a real
            // keystroke on a field Vue has filled lands after what is there). The other type is
            // left as it is stored, whichever of the two it is.
            $other = $browser->script('return window.vueApp.tickets[1].type;')[0];
            foreach (['tickets[0][type]' => 'Balcony', 'tickets[0][price]' => '31'] as $name => $value) {
                $browser->script('var el = document.querySelector('.json_encode('#section-tickets [name="'.$name.'"]').'); el.value = '.json_encode($value).'; el.dispatchEvent(new Event("input", { bubbles: true }));');
            }
            $browser->pause(200);

            // Something only the server checks: a coupon code longer than it stores. It rides in
            // a hidden field here, so the browser has nothing to say about it.
            $browser->script('
                window.__beforeRefusal = true;
                window.vueApp.event.coupon_code = "x".repeat(300);
            ');
            $browser->pause(200);
            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitUntil('window.__beforeRefusal === undefined && window.vueApp !== undefined && window.location.pathname.includes("edit-event")', 25);
            $browser->pause(800);

            $state = $browser->script('return {
                choice: window.vueApp.ticketChoice,
                types: window.vueApp.tickets.map(function (ticket) { return ticket.type; }),
                price: parseFloat(window.vueApp.tickets[0].price),
                unsaved: window.vueApp.isDirty,
            };')[0];
            $this->assertSame('tickets', $state['choice']);
            $this->assertSame(['Balcony', $other], $state['types'], 'what was typed, not what is stored');
            $this->assertEquals(31, $state['price']);
            $this->assertTrue($state['unsaved'], 'nothing typed has been saved');
            $this->assertStringStartsWith('Check:', $this->barText($browser));
            $this->assertStringContainsString('Tickets', $this->barText($browser));

            // A change on the tab it named: the bar stops asking for it to be checked.
            $this->openTickets($browser);
            $browser->type('#section-tickets [name="tickets[0][quantity]"]', '90')->pause(300);
            $this->assertStringStartsNotWith('Check:', $this->barText($browser));
            $this->assertStringContainsString('Tickets', $this->barText($browser), 'still unsaved, and says where');

            // Cancel asks first.
            $browser->script('document.querySelector(".event-save-actions .event-bar-text").click();');
            $browser->pause(300);
            $this->assertTrue($browser->script('return window.vueApp.confirmingDiscard;')[0]);
            $this->assertTrue($browser->script('return window.location.pathname.includes("edit-event");')[0]);
        });

        $this->assertSame(['General', 'VIP'], Ticket::where('event_id', $event->id)->orderBy('id')->pluck('type')->all(), 'nothing was saved');
    }

    /**
     * The fields of a choice that is not the one chosen are switched off: a link left half-typed
     * under "Tickets elsewhere" used to refuse the save from a field nobody could see. What is
     * sent in its place is the link the event was saved with, and "Not needed" still clears it.
     */
    public function test_a_field_of_a_choice_that_is_not_chosen_cannot_refuse_the_save(): void
    {
        $event = $this->makeEvent(['registration_url' => 'https://tickets.example.org/jazz']);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);
            $this->openTickets($browser);

            // Typed over what is there, not after it: appended to the saved link it would still
            // be an address a browser accepts.
            $browser->script('var el = document.getElementById("registration_url"); el.value = "not a link"; el.dispatchEvent(new Event("input", { bubbles: true }));');
            $browser->pause(200);
            $this->assertFalse($browser->script('return document.getElementById("edit-form").checkValidity();')[0], 'sanity check: the browser refuses it while it is the choice');

            $this->press($browser, '#ticket_choice_rsvp');
            $browser->pause(300);
            $state = $browser->script('
                var form = document.getElementById("edit-form");
                var standIn = form.querySelector("input[type=hidden][name=registration_url]");
                return {
                    fieldOff: document.getElementById("registration_url").matches(":disabled"),
                    sent: standIn ? standIn.value : null,
                    limitLive: ! document.getElementById("rsvp_limit").matches(":disabled"),
                    limitStandIns: form.querySelectorAll("input[type=hidden][name=rsvp_limit]").length,
                    noneIsCurrent: document.getElementById("ticket_choice_none").classList.contains("is-current"),
                };
            ')[0];
            $this->assertTrue($state['fieldOff']);
            $this->assertSame('https://tickets.example.org/jazz', $state['sent'], 'the saved link, not the half-typed one');
            $this->assertTrue($state['limitLive']);
            $this->assertSame(0, $state['limitStandIns'], 'one of the two is live at a time');
            $this->assertFalse($state['noneIsCurrent']);

            $this->save($browser);
        });

        $saved = Event::findOrFail($event->id);
        $this->assertTrue((bool) $saved->rsvp_enabled, 'the save went through');
        $this->assertSame('https://tickets.example.org/jazz', $saved->registration_url);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);
            $this->openTickets($browser);

            $this->press($browser, '#ticket_choice_none');
            $browser->pause(300);
            $this->assertTrue($browser->script('return document.getElementById("ticket_choice_none").classList.contains("is-current");')[0], '"Not needed" reads as the choice in force');
            $this->save($browser);
        });

        $saved = Event::findOrFail($event->id);
        $this->assertFalse((bool) $saved->rsvp_enabled);
        $this->assertEmpty($saved->registration_url, 'off means off: no link is left for guests to be sent to');
    }

    /** Saving with tickets off deletes the event's add-ons as well as its ticket types. Said first. */
    public function test_switching_tickets_off_says_the_add_ons_go_too(): void
    {
        $event = $this->ticketEvent();
        $addon = new Ticket;
        $addon->event_id = $event->id;
        $addon->type = 'Parking';
        $addon->price = 10;
        $addon->is_addon = true;
        $addon->save();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);
            $this->openTickets($browser);

            $this->assertSame('Parking', $browser->script('return document.querySelector(".event-subrow[data-tab=add_ons] .event-row-summary").innerText.trim();')[0]);

            $this->press($browser, '#ticket_choice_none');
            $browser->pause(300);
            $bar = $this->barText($browser);
            $this->assertStringContainsString("Saving removes this event's ticket types.", $bar);
            $this->assertStringContainsString("Saving removes this event's add-ons.", $bar);

            $this->press($browser, '#ticket_choice_tickets');
            $browser->pause(300);
            $this->assertStringNotContainsString('removes', $this->barText($browser));
        });

        $this->assertSame(3, Ticket::where('event_id', $event->id)->count(), 'nothing was saved');
    }

    /** Ctrl+S held down, or pressed twice, used to send the form twice. */
    public function test_a_second_save_while_the_first_is_on_its_way_is_ignored(): void
    {
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);

            $stopped = $browser->script('
                window.vueApp.isSaving = true;
                var again = new Event("submit", { cancelable: true, bubbles: true });
                document.getElementById("edit-form").dispatchEvent(again);
                return again.defaultPrevented;
            ')[0];
            $this->assertTrue($stopped);
            $this->assertTrue($browser->script('return window.location.pathname.includes("edit-event");')[0]);
        });
    }

    /**
     * The name of a schedule's own new event is empty, with the schedule's name as a hint. It used
     * to be filled in with it, so events went live called after their schedule. The bar names what
     * is missing until nothing is, and pressing the button early saves nothing.
     */
    public function test_a_new_event_asks_for_its_name_and_the_bar_says_what_is_missing(): void
    {
        $this->makeEvent(['name' => 'An earlier night', 'slug' => 'an-earlier-night']);
        $before = Event::count();

        $this->browse(function (Browser $browser) {
            $this->openNew($browser);
            $browser->pause(600);

            $field = 'var f = document.getElementById("event_name"); return [f.value, f.placeholder];';
            $this->assertSame(['', $this->talent->name], $browser->script($field)[0]);
            $this->assertSame('Give it a name, a date and a start time to go live.', $this->barText($browser));

            // A date and a start, no name: refused by the field itself.
            $this->fillBasics($browser, '');
            $this->assertSame('Give it a name to go live.', $this->barText($browser));
            $browser->script('document.getElementById("edit-form").requestSubmit();');
            $browser->pause(500);
            $this->assertTrue($browser->script('return window.location.pathname.includes("add-event") && ! document.getElementById("event_name").checkValidity();')[0]);

            $browser->script('var f = document.getElementById("event_name"); f.value = "Open Mic"; f.dispatchEvent(new Event("input", { bubbles: true }));');
            $browser->pause(300);
            $this->assertSame('Visibility: Public', preg_replace('/\s+/', ' ', $this->barText($browser)));
            $this->leave($browser);
        });

        $this->assertSame($before, Event::count(), 'nothing was saved without a name');
    }

    /**
     * The first save of a public event is what puts it in front of people, and the button says so.
     * The bar keeps its one quiet line.
     */
    public function test_a_new_public_event_is_published_by_a_button_that_says_so(): void
    {
        // Not this account's first event: that one has a form of its own, whose button reads
        // "Create event" whatever the visibility.
        $this->makeEvent(['name' => 'An earlier night', 'slug' => 'an-earlier-night']);

        $this->browse(function (Browser $browser) {
            $this->openNew($browser);
            $browser->pause(600);

            $label = 'return document.querySelector(".event-bar-save").innerText.trim();';
            $this->assertSame('Publish', $browser->script($label)[0]);
            $this->assertSame('Give it a name, a date and a start time to go live.', $this->barText($browser));
            $this->assertTrue($browser->script('return document.getElementById("ticket_choice_none").classList.contains("is-current");')[0], 'with no tickets, "Not needed" is the choice shown');

            $browser->script('window.vueApp.visibility = "draft";');
            $browser->pause(300);
            $this->assertSame('Save draft', $browser->script($label)[0]);
        });

        $event = $this->makeEvent();
        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);
            $browser->pause(400);
            $this->assertSame('Save', $browser->script('return document.querySelector(".event-bar-save").innerText.trim();')[0], 'an event that exists is saved, not published again');
        });
    }

    /** Help opens the guide at whatever is on screen: the tab, then the row opened inside it. */
    public function test_help_follows_the_tab_and_the_row(): void
    {
        $event = $this->ticketEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);
            $browser->pause(400);

            $help = 'var link = document.querySelector(".js-help-link"); return link.getAttribute("href").replace(/^https?:\/\/[^\/]+/, "");';

            $browser->script('document.querySelector("a.section-nav-link[data-section=section-engagement]").click();');
            $browser->pause(300);
            $this->assertSame('/docs/creating-events#engagement', $browser->script($help)[0]);

            $browser->script('document.querySelector(".event-subrow.engagement-tab[data-tab=fan_content]").click();');
            $browser->pause(300);
            $this->assertSame('/docs/creating-events#fan-content', $browser->script($help)[0]);

            $browser->script('document.querySelector("a.section-nav-link[data-section=section-tickets]").click();');
            $browser->pause(300);
            $this->assertSame('/docs/tickets#general', $browser->script($help)[0]);

            $browser->script('document.querySelector(".event-subrow.ticket-tab[data-tab=promo_codes]").click();');
            $browser->pause(300);
            $this->assertSame('/docs/tickets#promo-codes', $browser->script($help)[0]);

            $browser->script('document.getElementById("ticket_choice_external").click();');
            $browser->pause(300);
            $this->assertSame('/docs/tickets#external', $browser->script($help)[0]);

            $browser->script('document.getElementById("ticket_choice_none").click();');
            $browser->pause(300);
            $this->assertSame('/docs/tickets#general', $browser->script($help)[0], '"Not needed" has no page of its own');
        });
    }

    /** A name longer than the server stores: set past the field's own limit, so only the server objects. */
    private function refuseOverTheName(Browser $browser): void
    {
        $browser->script('
            window.__beforeRefusal = true;
            var name = document.getElementById("event_name");
            name.value = "x".repeat(300);
            name.dispatchEvent(new Event("input", { bubbles: true }));
        ');
        $browser->pause(200);
        $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
        $browser->waitUntil('window.__beforeRefusal === undefined && window.vueApp !== undefined && window.location.pathname.includes("edit-event")', 25);
        $browser->pause(800);
    }

    private function nameItAgain(Browser $browser, string $name): void
    {
        $browser->script('var name = document.getElementById("event_name"); name.value = '.json_encode($name).'; name.dispatchEvent(new Event("input", { bubbles: true }));');
        $browser->pause(200);
    }

    /**
     * The choice came back from a refused save and what was typed under it did not: a limit typed,
     * the save refused over another field, and the next save made registration unlimited.
     */
    public function test_a_limit_typed_before_a_refused_save_is_the_limit_that_is_saved(): void
    {
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);
            $this->openTickets($browser);
            $this->press($browser, '#ticket_choice_rsvp');
            $browser->script('var el = document.getElementById("rsvp_limit"); el.value = "50"; el.dispatchEvent(new Event("input", { bubbles: true })); window.vueApp.event.ask_phone = true;');
            $browser->pause(200);

            $this->refuseOverTheName($browser);

            $state = $browser->script('return {
                choice: window.vueApp.ticketChoice,
                limit: window.vueApp.event.rsvp_limit,
                field: document.getElementById("rsvp_limit").value,
                fieldOn: ! document.getElementById("rsvp_limit").disabled,
                phone: window.vueApp.event.ask_phone,
            };')[0];
            $this->assertSame('rsvp', $state['choice']);
            $this->assertEquals(50, $state['limit'], 'the limit came back with the choice');
            $this->assertSame('50', $state['field'], 'and is in its field');
            $this->assertTrue($state['fieldOn']);
            $this->assertTrue($state['phone'], 'a switch on the Options row came back as it was left');

            $this->nameItAgain($browser, 'Jazz Night');
            $this->save($browser);
        });

        $saved = Event::find($event->id);
        $this->assertTrue((bool) $saved->rsvp_enabled);
        $this->assertSame(50, (int) $saved->rsvp_limit, 'the limit that was typed is the limit that is saved');
        $this->assertTrue((bool) $saved->ask_phone);
    }

    /**
     * Promo codes and add-ons are not sent while tickets are off. A refused save made that way
     * brought both back empty, and "Sell tickets" pressed again and saved deleted every one.
     */
    public function test_switching_tickets_back_on_after_a_refused_save_keeps_the_codes_and_add_ons(): void
    {
        $event = $this->ticketEvent();
        $addon = new Ticket;
        $addon->event_id = $event->id;
        $addon->type = 'T-shirt';
        $addon->price = 15;
        $addon->is_addon = true;
        $addon->save();
        $promo = PromoCode::create(['event_id' => $event->id, 'code' => 'EARLY', 'type' => 'percentage', 'value' => 10, 'is_active' => true]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);
            $this->openTickets($browser);
            $this->press($browser, '#ticket_choice_none');
            $this->assertNull($browser->script('return window.vueApp.ticketChoice;')[0]);

            $this->refuseOverTheName($browser);

            $state = $browser->script('return {
                choice: window.vueApp.ticketChoice,
                codes: window.vueApp.promoCodes.map(function (code) { return code.code; }),
                addons: window.vueApp.addons.map(function (addon) { return addon.type; }),
                types: window.vueApp.tickets.map(function (ticket) { return ticket.type; }),
            };')[0];
            $this->assertNull($state['choice'], '"Not needed" is still the choice');
            $this->assertSame(['EARLY'], $state['codes'], 'the codes were not in the post, so they are what is stored');
            $this->assertSame(['T-shirt'], $state['addons']);
            // In no particular order: the two were made in the same second.
            $this->assertEqualsCanonicalizing(['General', 'VIP'], $state['types']);

            $this->openTickets($browser);
            $this->press($browser, '#ticket_choice_tickets');
            $this->nameItAgain($browser, 'Jazz Night');
            $this->save($browser);
        });

        $this->assertNotNull(PromoCode::find($promo->id), 'the promo code is still there');
        $this->assertFalse((bool) Ticket::find($addon->id)->is_deleted, 'and so is the add-on');
        $this->assertSame(['General', 'VIP'], Ticket::where('event_id', $event->id)->where('is_addon', false)->where('is_deleted', false)->orderBy('id')->pluck('type')->all());
    }

    /** A link typed under "Tickets elsewhere" on an event that had none came back as "Not needed". */
    public function test_a_ticket_link_typed_before_a_refused_save_is_still_on_screen(): void
    {
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);
            $this->openTickets($browser);
            $this->press($browser, '#ticket_choice_external');
            $browser->script('var el = document.querySelector("#section-tickets fieldset.event-fieldset [name=\\"registration_url\\"]"); el.value = "https://tickets.example.org/jazz"; el.dispatchEvent(new Event("input", { bubbles: true }));');
            $browser->pause(200);

            $this->refuseOverTheName($browser);
            $this->openTickets($browser);

            $state = $browser->script('var el = document.querySelector("#section-tickets fieldset.event-fieldset [name=\\"registration_url\\"]"); return {
                choice: window.vueApp.ticketChoice,
                field: el.value,
                shown: el.offsetParent !== null && ! el.disabled,
            };')[0];
            $this->assertSame('external', $state['choice']);
            $this->assertSame('https://tickets.example.org/jazz', $state['field']);
            $this->assertTrue($state['shown']);

            $this->nameItAgain($browser, 'Jazz Night');
            $this->save($browser);
        });

        $this->assertSame('https://tickets.example.org/jazz', Event::find($event->id)->registration_url);
    }

    /**
     * The Save button before and after the page's script: one label at a time, and a page the
     * browser brings back from its back-forward cache is not still "saving".
     */
    public function test_the_save_button_reads_one_thing_and_a_restored_page_can_save(): void
    {
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openExisting($browser, $event);

            $labels = $browser->script('return Array.prototype.filter.call(document.querySelectorAll(".event-bar-save span"), function (span) { return span.offsetParent !== null; }).map(function (span) { return span.textContent.trim(); });')[0];
            $this->assertSame([__('messages.save')], $labels, 'one label once the page has mounted');

            $browser->script('window.vueApp.isSaving = true; window._skipUnsavedWarning = true;');
            $browser->pause(100);
            $this->assertTrue((bool) $browser->script('return document.querySelector(".event-bar-save").disabled;')[0], 'sanity check: saving disables Save');

            // An ordinary page show (not a restore) changes nothing.
            $browser->script('window.dispatchEvent(new PageTransitionEvent("pageshow", { persisted: false }));');
            $browser->pause(100);
            $this->assertTrue((bool) $browser->script('return window.vueApp.isSaving;')[0]);

            $browser->script('window.dispatchEvent(new PageTransitionEvent("pageshow", { persisted: true }));');
            $browser->pause(200);
            $this->assertFalse((bool) $browser->script('return window.vueApp.isSaving;')[0], 'a restored page is not still saving');
            $this->assertFalse((bool) $browser->script('return document.querySelector(".event-bar-save").disabled;')[0]);
            $this->assertFalse((bool) $browser->script('return window._skipUnsavedWarning;')[0], 'and warns about unsaved changes again');
        });
    }
}
