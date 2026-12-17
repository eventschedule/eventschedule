<?php

namespace Tests\Browser;

use App\Models\Event;
use App\Models\Group;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\TicketPreset;
use App\Models\User;
use App\Services\Ticketing\TicketPresets;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The event form's ticket types, typed and pressed by hand, saved, and read back from the database:
 * a type's name, price and quantity, the lines that open each one, what its chips add (a
 * description, a volume discount, a limit per order, its sales dates, questions of its own), a pass,
 * the limit two types of one size may share, and what comes back after a save the server refused.
 *
 * EventFormJourneyTest has a type's own sales dates, the presets and a team member's tab;
 * EventFormSectionsJourneyTest the seating bands and a promo code for a type not saved yet. Nothing
 * else typed a type and saved it, and the list is drawn and posted by the page's script: a field
 * that goes missing there is a ticket type lost, with no error anywhere.
 */
class EventFormTicketTypesJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private const TYPES = '#section-tickets .event-ticket-card';

    private User $owner;

    private Role $talent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now()]);

        $role = new Role;
        $role->subdomain = 'typestalent';
        $role->user_id = $this->owner->id;
        $role->type = 'talent';
        $role->name = 'Types Quartet';
        $role->email = 'typestalent@gmail.com';
        $role->timezone = 'America/New_York';
        $role->email_verified_at = now();
        $role->plan_type = 'enterprise';
        $role->plan_expires = now()->addYear()->format('Y-m-d');
        $role->save();
        $role->users()->attach($this->owner->id, ['level' => 'owner']);
        $this->talent = $role->fresh();
    }

    private function makeEvent(array $attrs = [], string $slug = 'jazz-night'): Event
    {
        $event = new Event;
        $event->user_id = $this->owner->id;
        $event->creator_role_id = $this->talent->id;
        $event->name = 'Jazz Night';
        $event->slug = $slug;
        $event->starts_at = Carbon::now()->addDays(10)->setTime(18, 0)->format('Y-m-d H:i:s');
        $event->duration = 2;
        foreach ($attrs as $key => $value) {
            $event->{$key} = $value;
        }
        $event->save();
        $event->roles()->attach($this->talent->id, ['is_accepted' => true]);

        return $event->fresh();
    }

    /** An event that sells General ($25, 100) and VIP ($60, 20), VIP listed first (dearest first). */
    private function sellingEvent(array $attrs = [], array $types = [['General', 25, 100], ['VIP', 60, 20]]): Event
    {
        $event = $this->makeEvent(array_merge(['tickets_enabled' => true, 'ticket_currency_code' => 'USD', 'payment_method' => 'cash'], $attrs));
        foreach ($types as $row) {
            $ticket = new Ticket;
            $ticket->event_id = $event->id;
            $ticket->type = $row[0];
            $ticket->price = $row[1];
            $ticket->quantity = $row[2];
            foreach ($row[3] ?? [] as $key => $value) {
                $ticket->{$key} = $value;
            }
            $ticket->save();
        }

        return $event->fresh();
    }

    private function open(Browser $browser, Event $event): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/typestalent/edit-event/'.UrlUtils::encodeId($event->id).'?visit='.uniqid().'#section-tickets')
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.vueApp !== undefined && window.vueApp.dirtyArmed', 15)
            ->pause(500);
    }

    private function save(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
        $browser->waitUntil('! window.location.pathname.includes("edit-event")', 25);
    }

    /** Pressed, and expected to stay on the form; what the page said in an alert is kept. */
    private function saveHeld(Browser $browser): array
    {
        $browser->script('window.__alerts = []; window.alert = function (m) { window.__alerts.push(m); };');
        $browser->script('document.getElementById("edit-form").requestSubmit();');
        $browser->pause(900);
        $this->assertStringContainsString('edit-event', $browser->driver->getCurrentURL(), 'the save was held');

        return $browser->script('return window.__alerts;')[0];
    }

    /** A name longer than the server stores, set past the field's own limit: only the server objects. */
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
        $browser->script('var name = document.getElementById("event_name"); name.value = "Jazz Night"; name.dispatchEvent(new Event("input", { bubbles: true }));');
    }

    /** To the middle of the window: the save bar sits over the bottom of the page. */
    private function center(Browser $browser, string $selector): void
    {
        $browser->waitFor($selector, 5);
        $browser->script('document.querySelector('.json_encode($selector).').scrollIntoView({ block: "center" });');
        $browser->pause(150);
    }

    private function press(Browser $browser, string $selector): void
    {
        $this->center($browser, $selector);
        $browser->click($selector)->pause(250);
    }

    /** Emptied with an input event, as the delete key does, then typed key by key. */
    private function retype(Browser $browser, string $selector, string $text): void
    {
        $this->center($browser, $selector);
        $browser->click($selector);
        $browser->script('var el = document.querySelector('.json_encode($selector).'); el.value = ""; el.dispatchEvent(new Event("input", { bubbles: true }));');
        if ($text !== '') {
            $browser->driver->getKeyboard()->sendKeys($text);
        }
        $browser->pause(150);
    }

    /** Picked from a list with the keyboard: Dusk's select() fires `change` with no `input`. */
    private function typeInList(Browser $browser, string $selector, string $typed): void
    {
        $this->center($browser, $selector);
        $browser->keys($selector, $typed);
        $browser->pause(1200);
    }

    /** The words as written (the head line is set in capitals by its style). */
    private function text(Browser $browser, string $selector): string
    {
        return trim(preg_replace('/\s+/', ' ', (string) $browser->script('var el = document.querySelector('.json_encode($selector).'); return el ? el.textContent : "";')[0]));
    }

    /** The line over the types: how many, and what the house holds. */
    private function headLine(Browser $browser): string
    {
        return (string) $browser->script('
            var p = document.querySelector(".event-ticket-types-head");
            return Array.prototype.map.call(p.children, function (c) { return c.textContent.replace(/\\s+/g, " ").trim(); }).filter(Boolean).join(" ");
        ')[0];
    }

    private function displayed(Browser $browser, string $selector): bool
    {
        return (bool) $browser->script('var el = document.querySelector('.json_encode($selector).'); return !! el && el.offsetParent !== null;')[0];
    }

    private function barText(Browser $browser): string
    {
        return trim(preg_replace('/\s+/', ' ', $browser->script('return document.querySelector(".event-save-status").innerText;')[0]));
    }

    /** What the form would send for the ticket types, in order, with a new type's key made the same each run. */
    private function typesPosted(Browser $browser, string $prefix = 'tickets['): array
    {
        return $browser->script('
            return Array.from(new FormData(document.getElementById("edit-form"))).filter(function (pair) {
                return pair[0].indexOf('.json_encode($prefix).') === 0;
            }).map(function (pair) { return pair[0] + "=" + (/\]\[key\]$/.test(pair[0]) ? (/^new-[a-z0-9]+-\d+$/.test(pair[1]) ? "KEY" : "BAD " + pair[1]) : pair[1]); });
        ')[0];
    }

    private function postedOf(Browser $browser, array $names): array
    {
        return $browser->script('
            var names = '.json_encode($names).';
            return Array.from(new FormData(document.getElementById("edit-form"))).filter(function (pair) {
                return names.indexOf(pair[0]) !== -1;
            }).map(function (pair) { return pair[0] + "=" + pair[1]; });
        ')[0];
    }

    /**
     * Marks something inside the $n-th type's card and answers a selector for it: the element
     * $selector matches, or the button that says $words, or the field under the label that says
     * $label (the first $selector inside the label's own box).
     */
    private function in(Browser $browser, int $n, string $selector, ?string $words = null, ?string $label = null): string
    {
        $found = $browser->script('
            document.querySelectorAll("[data-b8]").forEach(function (el) { el.removeAttribute("data-b8"); });
            var card = document.querySelectorAll('.json_encode(self::TYPES).')['.($n - 1).'];
            if (! card) return "no card";
            var words = '.json_encode($words).', label = '.json_encode($label).', hit = null;
            if (label !== null) {
                var l = Array.prototype.find.call(card.querySelectorAll("label, span.block"), function (el) { return el.textContent.replace(/\s+/g, " ").trim() === label; });
                hit = l ? l.parentNode.querySelector('.json_encode($selector).') : null;
            } else if (words !== null) {
                hit = Array.prototype.find.call(card.querySelectorAll('.json_encode($selector).'), function (el) { return el.innerText.replace(/\s+/g, " ").trim() === words && el.offsetParent !== null; });
            } else {
                hit = card.querySelector('.json_encode($selector).');
            }
            if (! hit) return "nothing";
            hit.setAttribute("data-b8", "1");
            return "ok";
        ')[0];
        $this->assertSame('ok', $found, 'card '.$n.': '.$selector.' '.($words ?? '').($label ?? ''));

        return '[data-b8]';
    }

    /** Each card as it is drawn: [the name on its line, what the line says beside it, its button, open]. */
    private function cards(Browser $browser): array
    {
        return $browser->script('
            return Array.prototype.map.call(document.querySelectorAll('.json_encode(self::TYPES).'), function (card) {
                var head = card.querySelector(".event-ticket-head");
                var body = card.querySelector(".event-ticket-body");
                var t = function (sel) { var el = card.querySelector(sel); return el ? el.textContent.replace(/\s+/g, " ").trim() : null; };
                return [t(".event-ticket-head-name") || t(".event-ticket-card-title"), t(".event-ticket-head-meta"), t(".event-ticket-head-act"),
                    body.offsetParent !== null, head ? head.getAttribute("aria-expanded") : null];
            });
        ')[0];
    }

    /** How each card is drawn: folded to its line, opened from it, or neither (one type). */
    private function folds(Browser $browser): array
    {
        return $browser->script('
            return Array.prototype.map.call(document.querySelectorAll('.json_encode(self::TYPES).'), function (card) {
                return ["is-open", "is-folded"].filter(function (c) { return card.classList.contains(c); }).join(" ");
            });
        ')[0];
    }

    /** The chips a card offers, as they read. */
    private function chips(Browser $browser, int $n): array
    {
        return $browser->script('
            var card = document.querySelectorAll('.json_encode(self::TYPES).')['.($n - 1).'];
            return Array.prototype.filter.call(card.querySelectorAll(".event-ticket-chips button"), function (b) { return b.offsetParent !== null; })
                .map(function (b) { return b.innerText.replace(/\s+/g, " ").trim(); });
        ')[0];
    }

    /** A rule's keys in order: the save writes them in its own. */
    private function sorted(array $rule): array
    {
        ksort($rule);

        return $rule;
    }

    private function stored(Event $event): array
    {
        return Ticket::where('event_id', $event->id)->where('is_deleted', false)->orderBy('id')->get()->map(fn (Ticket $t) => [
            'type' => $t->type,
            'price' => $t->price === null ? null : (float) $t->price,
            'quantity' => $t->quantity === null ? null : (int) $t->quantity,
            'description' => $t->description,
            'max_per_order' => $t->max_per_order === null ? null : (int) $t->max_per_order,
            'volume_discount' => $t->volume_discount ? $this->sorted($t->volume_discount) : null,
            'sales' => [$t->sales_start_at?->format('Y-m-d H:i'), $t->sales_end_at?->format('Y-m-d H:i')],
            'questions' => array_values(array_map(fn ($f) => [$f['name'] ?? null, $f['type'] ?? null, (bool) ($f['required'] ?? false)], $t->custom_fields ?? [])),
            'is_pass' => (bool) $t->is_pass,
        ])->all();
    }

    /**
     * The list as the owner meets it: one line per type that opens in place, the count and what
     * the house holds above them; a type edited, one added with everything its chips add, one
     * removed; saved, drawn again, and each addition taken off again.
     */
    public function test_ticket_types_typed_added_and_removed_are_the_types_that_are_saved(): void
    {
        $date = Carbon::now()->addDays(10)->format('Y-m-d');
        $event = $this->sellingEvent([], [['General', 25, 100], ['VIP', 60, 20, ['sold' => json_encode([$date => 3])]]]);
        $from = Carbon::now()->addDays(2)->format('Y-m-d');
        $until = Carbon::now()->addDays(8)->format('Y-m-d');

        $this->browse(function (Browser $browser) use ($event, $from, $until) {
            $this->open($browser, $event);
            $this->assertSame('Ticket types · 2 120 tickets · $3,700 if all sell', $this->headLine($browser));
            $this->assertSame([['VIP', '$60 · 20', 'Close', true, 'true'], ['General', '$25 · 100', 'Edit', false, 'false']], $this->cards($browser), 'the dearest first, and only the first open');
            $this->assertSame(['is-open', 'is-folded'], $this->folds($browser));
            $this->assertSame('Quantity - 3 Sold/Reserved', $this->text($browser, self::TYPES.' .event-ticket-quantity label'));
            $this->assertSame('Price (USD)', $this->text($browser, self::TYPES.' .event-ticket-price label'));
            $this->assertSame(['+ Description', '+ Discount', '+ Limit', '+ Sales dates', '+ Field'], $this->chips($browser, 1));
            $this->assertSame([['Free', 'Unlimited', __('messages.ticket_type_placeholder')]], $browser->script('
                var card = document.querySelector('.json_encode(self::TYPES).');
                return [["price", "quantity", "type"].map(function (f) { return card.querySelector("[name=\'tickets[0][" + f + "]\']").getAttribute("placeholder"); })];
            ')[0]);

            // General's line opens it, and pressed again closes it.
            $this->press($browser, $this->in($browser, 2, '.event-ticket-head'));
            $this->assertSame(['General', '$25 · 100', 'Close', true, 'true'], $this->cards($browser)[1]);
            $this->assertSame(['is-open', 'is-open'], $this->folds($browser));
            $this->press($browser, $this->in($browser, 2, '.event-ticket-head'));
            $this->assertSame(['General', '$25 · 100', 'Edit', false, 'false'], $this->cards($browser)[1]);
            $this->assertFalse($browser->script('return window.vueApp.isDirty;')[0], 'opening and closing a type changes nothing');

            $this->retype($browser, '[name="tickets[0][type]"]', 'VIP Lounge');
            $this->retype($browser, '[name="tickets[0][price]"]', '65');
            $this->retype($browser, '[name="tickets[0][quantity]"]', '30');
            $this->assertSame(['VIP Lounge', '$65 · 30', 'Close', true, 'true'], $this->cards($browser)[0]);

            // A type added here opens, with nothing in it and its own chips.
            $this->press($browser, '.event-ticket-add');
            $this->assertSame(['Ticket type 3', 'Free', 'Close', true, 'true'], $this->cards($browser)[2]);
            $this->assertSame('Ticket types · 3', $this->headLine($browser), 'no capacity while a type has no quantity');
            $this->retype($browser, '[name="tickets[2][type]"]', 'Student');
            $this->retype($browser, '[name="tickets[2][price]"]', '10');
            $this->retype($browser, '[name="tickets[2][quantity]"]', '50');
            $this->assertSame('Ticket types · 3 180 tickets · $4,950 if all sell', $this->headLine($browser));

            // What its chips add, one at a time: each chip goes once its part is there.
            $this->press($browser, $this->in($browser, 3, '.event-ticket-chips button', '+ Description'));
            $this->assertTrue($this->displayed($browser, '[name="tickets[2][description]"]'));
            $this->assertSame('Description (optional)', $this->text($browser, 'label[for="'.$browser->attribute('[name="tickets[2][description]"]', 'id').'"]'));
            $this->retype($browser, '[name="tickets[2][description]"]', 'Bring your card');
            $this->press($browser, $this->in($browser, 3, '.event-ticket-chips button', '+ Discount'));
            $this->assertSame(['2', 'percentage', '10'], [
                $browser->value($this->in($browser, 3, 'input', null, 'Minimum quantity')),
                $browser->value($this->in($browser, 3, 'select', null, 'Type')),
                $browser->value($this->in($browser, 3, 'input', null, 'Discount value')),
            ], 'a discount starts at 10% from two');
            $this->assertSame('100', $browser->attribute($this->in($browser, 3, 'input', null, 'Discount value'), 'max'), 'a percentage is at most 100');
            $this->retype($browser, $this->in($browser, 3, 'input', null, 'Minimum quantity'), '3');
            $this->typeInList($browser, $this->in($browser, 3, 'select', null, 'Type'), 'fix');
            $this->assertNull($browser->attribute($this->in($browser, 3, 'input', null, 'Discount value'), 'max'), 'a fixed amount has no ceiling');
            $this->retype($browser, $this->in($browser, 3, 'input', null, 'Discount value'), '5');
            $this->press($browser, $this->in($browser, 3, '.event-ticket-chips button', '+ Limit'));
            $this->assertSame('1', $browser->value($this->in($browser, 3, 'input', null, 'Max per order')), 'a limit starts at one');
            $this->retype($browser, $this->in($browser, 3, 'input', null, 'Max per order'), '4');
            $this->press($browser, $this->in($browser, 3, '.event-ticket-chips button', '+ Field'));
            $this->press($browser, $this->in($browser, 3, '.event-ticket-chips button', '+ Field'));
            $this->retype($browser, $this->in($browser, 3, '[data-ticket-field-key] input[type=text]'), 'Student ID');
            $this->press($browser, $this->in($browser, 3, '[data-ticket-field-key] input[type=checkbox]'));
            $this->press($browser, $this->in($browser, 3, '[data-ticket-field-key]:nth-child(2) button', 'Remove'));
            $this->press($browser, $this->in($browser, 3, '.event-ticket-chips button', '+ Sales dates'));
            $this->assertSame(['+ Field'], $this->chips($browser, 3));
            $this->assertNotNull($browser->script('return document.activeElement.getAttribute("data-sales-dates-box");')[0], 'the box has the focus, so no calendar pops up');
            $browser->script('document.querySelector(".datepicker-ticket-sales-start[data-ticket-index=\"2\"]")._flatpickr.setDate("'.$from.'", true);');
            $this->retype($browser, $this->in($browser, 3, '.ticket-sales-start-time-input'), '9:30 am');
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $browser->script('document.querySelector(".datepicker-ticket-sales-end[data-ticket-index=\"2\"]")._flatpickr.setDate("'.$until.'", true);');
            $browser->pause(300);
            $this->assertSame('9:30 AM', $browser->value($this->in($browser, 3, '.ticket-sales-start-time-input')));

            // General goes.
            $this->press($browser, $this->in($browser, 2, '.event-ticket-head'));
            $this->press($browser, $this->in($browser, 2, '.event-ticket-remove'));
            $this->assertSame([['VIP Lounge', '$65 · 30', 'Close', true, 'true'], ['Student', '$10 · 50', 'Close', true, 'true']], $this->cards($browser));
            $this->assertSame('Ticket types · 2 80 tickets · $2,450 if all sell', $this->headLine($browser));
            $this->assertTrue($browser->script('return window.vueApp.isDirty;')[0]);

            $vip = Ticket::where('event_id', $event->id)->where('type', 'VIP')->value('id');
            $posted = $this->typesPosted($browser);
            $question = $browser->script('return JSON.parse(document.querySelector("[name=\'tickets[1][custom_fields]\']").value);')[0];
            $this->assertCount(1, $question);
            // assertEquals: the driver hands an object back with its keys sorted.
            $this->assertEquals(['name' => 'Student ID', 'name_en' => '', 'type' => 'string', 'required' => true, 'index' => 1], array_values($question)[0]);
            $this->assertSame([
                'tickets[0][id]='.$vip, 'tickets[0][price]=65', 'tickets[0][quantity]=30', 'tickets[0][type]=VIP Lounge', 'tickets[0][description]=',
                'tickets[0][sales_start_at]=', 'tickets[0][sales_end_at]=', 'tickets[0][is_pass]=0', 'tickets[0][custom_fields]={}', 'tickets[0][volume_discount]=', 'tickets[0][max_per_order]=',
                'tickets[1][id]=', 'tickets[1][key]=KEY', 'tickets[1][price]=10', 'tickets[1][quantity]=50', 'tickets[1][type]=Student', 'tickets[1][description]=Bring your card',
                'tickets[1][sales_start_at]='.$from.' 09:30:00', 'tickets[1][sales_end_at]='.$until.' 23:59:00', 'tickets[1][is_pass]=0',
                'tickets[1][custom_fields]='.$browser->script('return document.querySelector("[name=\'tickets[1][custom_fields]\']").value;')[0],
                'tickets[1][volume_discount]={"min_quantity":3,"type":"fixed","value":5}', 'tickets[1][max_per_order]=4',
            ], $posted);

            $this->save($browser);
        });

        $this->assertSame([
            ['type' => 'VIP Lounge', 'price' => 65.0, 'quantity' => 30, 'description' => null, 'max_per_order' => null, 'volume_discount' => null, 'sales' => [null, null], 'questions' => [], 'is_pass' => false],
            ['type' => 'Student', 'price' => 10.0, 'quantity' => 50, 'description' => 'Bring your card', 'max_per_order' => 4, 'volume_discount' => ['min_quantity' => 3, 'type' => 'fixed', 'value' => 5],
                'sales' => [$from.' 09:30', $until.' 23:59'], 'questions' => [['Student ID', 'string', true]], 'is_pass' => false],
        ], $this->stored($event));
        $this->assertTrue((bool) Ticket::where('event_id', $event->id)->where('type', 'General')->value('is_deleted'), 'the type removed is gone');

        // Drawn again as it was saved; then each addition taken off.
        $this->browse(function (Browser $browser) use ($event, $from, $until) {
            $this->open($browser, $event);
            $this->assertSame([['VIP Lounge', '$65 · 30', 'Close', true, 'true'], ['Student', '$10 · 50', 'Edit', false, 'false']], $this->cards($browser));
            $this->press($browser, $this->in($browser, 2, '.event-ticket-head'));
            $this->assertSame(['+ Field'], $this->chips($browser, 2));
            $this->assertSame('Bring your card', $browser->value('[name="tickets[1][description]"]'));
            $this->assertSame(['3', 'fixed', '5', '4', 'Student ID', true], [
                $browser->value($this->in($browser, 2, 'input', null, 'Minimum quantity')),
                $browser->value($this->in($browser, 2, 'select', null, 'Type')),
                $browser->value($this->in($browser, 2, 'input', null, 'Discount value')),
                $browser->value($this->in($browser, 2, 'input', null, 'Max per order')),
                $browser->value($this->in($browser, 2, '[data-ticket-field-key] input[type=text]')),
                $browser->script('return document.querySelector('.json_encode($this->in($browser, 2, '[data-ticket-field-key] input[type=checkbox]')).').checked;')[0],
            ]);
            $this->assertSame([Carbon::parse($from)->format('M j, Y'), '9:30 AM', Carbon::parse($until)->format('M j, Y'), '11:59 PM'], $browser->script('
                // The date fields by their type\'s place: the picker draws a field of its own with the same class.
                return [".datepicker-ticket-sales-start[data-ticket-index=\'1\']", ".ticket-sales-start-time-input", ".datepicker-ticket-sales-end[data-ticket-index=\'1\']", ".ticket-sales-end-time-input"].map(function (sel) {
                    var el = sel.indexOf("data-ticket-index") === -1 ? document.querySelectorAll(sel)[1] : document.querySelector(sel);
                    return el._flatpickr ? el._flatpickr.altInput.value : el.value;
                });
            ')[0]);

            $this->retype($browser, '[name="tickets[1][description]"]', '');
            $this->press($browser, $this->in($browser, 2, '.mt-4 button', 'Remove'));
            $this->press($browser, $this->in($browser, 2, '.mt-4 button', 'Remove'));
            $this->press($browser, $this->in($browser, 2, '[data-sales-dates-box] button', 'Remove'));
            $this->press($browser, $this->in($browser, 2, '[data-ticket-field-key] button', 'Remove'));
            $this->assertSame(['+ Description', '+ Discount', '+ Limit', '+ Sales dates', '+ Field'], $this->chips($browser, 2), 'every addition offered again');
            $this->assertSame(['tickets[1][description]=', 'tickets[1][sales_start_at]=', 'tickets[1][sales_end_at]=', 'tickets[1][custom_fields]={}', 'tickets[1][volume_discount]=', 'tickets[1][max_per_order]='],
                $this->postedOf($browser, ['tickets[1][description]', 'tickets[1][sales_start_at]', 'tickets[1][sales_end_at]', 'tickets[1][custom_fields]', 'tickets[1][volume_discount]', 'tickets[1][max_per_order]']));
            $this->press($browser, $this->in($browser, 2, '.event-ticket-chips button', '+ Sales dates'));
            $this->assertSame(['', '', '', ''], $browser->script('
                return [".datepicker-ticket-sales-start[data-ticket-index=\'1\']", ".ticket-sales-start-time-input", ".datepicker-ticket-sales-end[data-ticket-index=\'1\']", ".ticket-sales-end-time-input"].map(function (sel) {
                    var el = sel.indexOf("data-ticket-index") === -1 ? document.querySelectorAll(sel)[1] : document.querySelector(sel);
                    return el._flatpickr ? el._flatpickr.altInput.value : el.value;
                });
            ')[0], 'dates removed are not shown again when the box opens');
            $this->save($browser);
        });

        $this->assertSame([null, null, null, [null, null], []], array_values(array_intersect_key($this->stored($event)[1], array_flip(['description', 'max_per_order', 'volume_discount', 'sales', 'questions']))));
    }

    private function values(Browser $browser, string $selector): array
    {
        return $browser->script('return Array.prototype.map.call(document.querySelectorAll('.json_encode($selector).'), function (el) { return el.value; });')[0];
    }

    /** The names of a type's questions, as drawn and as posted. */
    private function questionNames(Browser $browser, int $index): array
    {
        return [
            $this->values($browser, '#ticket-'.$index.'-custom-fields [data-ticket-field-key] .grid > div:first-child input'),
            // Named in JavaScript: an object handed back by the driver comes with its keys sorted.
            $browser->script('return Object.values(JSON.parse(document.querySelector("[name=\'tickets['.$index.'][custom_fields]\']").value)).map(function (f) { return f.name; });')[0],
        ];
    }

    /**
     * A question dragged by its handle. WebDriver's mouse never starts a browser's own drag, so the
     * drag events are sent by hand; everything from there on is Sortable's and the page's.
     */
    private function dragQuestion(Browser $browser, int $index, int $from, int $to): void
    {
        $this->center($browser, '#ticket-'.$index.'-custom-fields');
        $browser->driver->manage()->timeouts()->setScriptTimeout(20);
        $browser->driver->executeAsyncScript(<<<'JS'
            var list = arguments[0], from = arguments[1] - 1, to = arguments[2] - 1, done = arguments[3];
            var rows = Array.from(document.querySelectorAll('#ticket-' + list + '-custom-fields > div'));
            var item = rows[from], handle = item.querySelector('.custom-field-drag-handle'), data = new DataTransfer();
            var fire = function (el, type, part, Kind) {
                var box = el.getBoundingClientRect();
                el.dispatchEvent(new (Kind || DragEvent)(type, {
                    bubbles: true, cancelable: true, composed: true, button: 0, buttons: 1, pointerType: 'mouse',
                    clientX: box.left + 20, clientY: box.top + box.height * part, dataTransfer: data,
                }));
            };
            fire(handle, 'pointerdown', 0.5, PointerEvent);
            fire(item, 'dragstart', 0.5);
            var step = to > from ? 1 : -1, at = from;
            setTimeout(function next() {
                if (at !== to) {
                    at += step;
                    fire(rows[at], 'dragover', step > 0 ? 0.9 : 0.1);
                    return setTimeout(next, 250);
                }
                fire(item, 'drop', 0.5);
                fire(item, 'dragend', 0.5);
                setTimeout(done, 500);
            }, 250);
        JS, [$index, $from, $to]);
    }

    private function questions(): array
    {
        return [
            'field1' => ['name' => 'First', 'type' => 'string', 'required' => false, 'index' => 1],
            'field2' => ['name' => 'Second', 'type' => 'string', 'required' => false, 'index' => 2],
            'field3' => ['name' => 'Third', 'type' => 'dropdown', 'options' => 'a,b', 'required' => true, 'index' => 3],
        ];
    }

    /** One type is a card of its own with no line to fold it; its questions keep the order they are dragged into. */
    public function test_one_type_and_its_questions_in_the_order_they_are_dragged_into(): void
    {
        $event = $this->sellingEvent([], [['General', 25, 100, ['custom_fields' => $this->questions()]]]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event);
            $this->assertSame([['Ticket type 1', null, null, true, null]], $this->cards($browser), 'one type: a title and no line that folds it');
            $this->assertSame([''], $this->folds($browser), 'one type is neither folded nor opened');
            $this->assertSame('Ticket types · 1 100 tickets · $2,500 if all sell', $this->headLine($browser));
            $this->assertTrue($this->displayed($browser, '.event-ticket-types-head'), 'one type with a quantity: the line says what the house holds');
            $this->retype($browser, '[name="tickets[0][quantity]"]', '');
            $this->assertFalse($this->displayed($browser, '.event-ticket-types-head'), 'one type and no quantity: nothing to say');
            $this->retype($browser, '[name="tickets[0][quantity]"]', '100');
            $this->assertTrue($this->displayed($browser, '.event-ticket-types-head'));
            $this->assertFalse($this->displayed($browser, '.event-ticket-remove'), 'the last type cannot be removed');
            $this->assertNull($browser->attribute('[name="tickets[0][type]"]', 'required'), 'one type needs no name');
            $this->assertSame(['First', 'Second', 'Third'], $this->questionNames($browser, 0)[0]);
            $this->assertTrue($this->displayed($browser, '#ticket-0-custom-fields .custom-field-drag-handle'), 'each question has a handle to drag it by');
            $this->assertSame('a,b', $browser->value('#ticket-0-custom-fields [data-ticket-field-key]:nth-child(3) input[placeholder]'), 'a list keeps its options');
            $this->assertSame(['dropdown', true], [$browser->value('#ticket-0-custom-fields [data-ticket-field-key]:nth-child(3) select'),
                $browser->script('return document.querySelector("#ticket-0-custom-fields [data-ticket-field-key]:nth-child(3) input[type=checkbox]").checked;')[0]]);

            $this->dragQuestion($browser, 0, 3, 1);
            $this->assertSame([['Third', 'First', 'Second'], ['Third', 'First', 'Second']], $this->questionNames($browser, 0), 'on screen and posted');
            $this->press($browser, $this->in($browser, 1, '.event-ticket-chips button', '+ Field'));
            $this->assertSame([1, 2, 3, 4], $browser->script('return Object.values(window.vueApp.tickets[0].custom_fields).map(function (f) { return f.index; }).sort();')[0], 'a question added is numbered after the others');
            $this->press($browser, $this->in($browser, 1, '[data-ticket-field-key]:nth-child(4) button', 'Remove'));
            $this->save($browser);
        });

        $this->assertSame([['Third', 'dropdown', true], ['First', 'string', false], ['Second', 'string', false]], $this->stored($event)[0]['questions']);
    }

    /** A type removed above another moves it up the list; its questions are dragged where they are dropped all the same. */
    public function test_questions_are_dragged_where_they_are_dropped_after_a_type_above_goes(): void
    {
        $event = $this->sellingEvent([], [['General', 25, 100, ['custom_fields' => $this->questions()]], ['VIP', 60, 20]]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event);
            $this->press($browser, $this->in($browser, 2, '.event-ticket-head'));
            $this->press($browser, $this->in($browser, 2, '.event-ticket-head'));
            $this->assertFalse($this->cards($browser)[1][3], 'General opened and closed again by hand');
            $this->press($browser, $this->in($browser, 1, '.event-ticket-remove'));
            $this->assertSame(['General'], $browser->script('return window.vueApp.tickets.map(function (t) { return t.type; });')[0]);
            $this->assertTrue($this->cards($browser)[0][3], 'alone, the type is open, however it was left');
            $this->dragQuestion($browser, 0, 3, 1);
            $this->assertSame([['Third', 'First', 'Second'], ['Third', 'First', 'Second']], $this->questionNames($browser, 0), 'on screen and posted');
            $this->save($browser);
        });

        $this->assertSame(['Third', 'First', 'Second'], array_column($this->stored($event)[0]['questions'], 0));
    }

    private function eventsOffered(Browser $browser): array
    {
        return $browser->script('return Array.prototype.map.call(document.querySelectorAll('.json_encode(self::TYPES).')[0].querySelectorAll(".mt-2 label span"), function (s) { return s.textContent.trim(); });')[0];
    }

    /** Whether the first type shows a field under the label that says $label. */
    private function labelShown(Browser $browser, string $label): bool
    {
        return (bool) $browser->script('
            var card = document.querySelectorAll('.json_encode(self::TYPES).')[0];
            return Array.prototype.some.call(card.querySelectorAll("label"), function (l) { return l.textContent.trim() === '.json_encode($label).' && l.offsetParent !== null; });
        ')[0];
    }

    /** What the form would send of the first type's pass, in order. */
    private function passPosted(Browser $browser, int $index): array
    {
        return array_values(array_filter($this->typesPosted($browser, 'tickets['.$index.']['), fn ($p) => str_contains($p, 'pass')));
    }

    /**
     * A pass set up on a type by hand: what it is, how many it admits, which events it covers (a
     * sub-schedule, or events picked from a search), booking ahead with its deadline, saved and
     * drawn again; a visit pass with no number of visits holds the save; switched off again.
     */
    public function test_a_pass_set_up_on_a_type_is_the_pass_that_is_saved(): void
    {
        foreach (['Main stage', 'Late shows'] as $name) {
            $group = new Group;
            $group->role_id = $this->talent->id;
            $group->name = $name;
            $group->slug = str_replace(' ', '-', strtolower($name));
            $group->save();
        }
        $main = UrlUtils::encodeId(Group::where('name', 'Main stage')->value('id'));
        $late = UrlUtils::encodeId(Group::where('name', 'Late shows')->value('id'));
        $blues = $this->makeEvent(['name' => 'Blues Night'], 'blues-night');
        $this->makeEvent(['name' => 'Folk Night'], 'folk-night');
        $event = $this->sellingEvent();

        $this->browse(function (Browser $browser) use ($event, $blues, $main, $late) {
            $this->open($browser, $event);
            $switch = $this->in($browser, 1, '.event-ticket-pass button[role=switch]');
            $this->assertSame('false', $browser->attribute($switch, 'aria-checked'));
            $this->assertSame('Pass or subscription', $this->text($browser, self::TYPES.' .event-ticket-pass-line .font-medium'), 'a Pro schedule sees no Pro chip');
            $this->assertSame(['tickets[0][is_pass]=0'], $this->passPosted($browser, 0));
            $this->press($browser, $switch);
            $this->assertSame('true', $browser->attribute($this->in($browser, 1, '.event-ticket-pass button[role=switch]'), 'aria-checked'));
            $this->assertNull($browser->attribute($this->in($browser, 1, '.event-ticket-pass button[role=switch]'), 'data-modal-open'));
            $type = $this->in($browser, 1, 'select', null, 'Subscription type');
            $this->assertSame('total', $browser->value($type), 'an event that does not repeat starts on a visit pass');
            $this->assertSame(['total', 'unlimited', 'per_event'], $browser->script('return Array.prototype.map.call(document.querySelector("[data-b8]").options, function (o) { return o.value; });')[0], 'no season pass on an event that does not repeat');
            $this->assertSame(__('messages.pass_type_visit_pass_help'), $this->text($browser, '[data-b8] + p'));
            $this->assertSame('all_events', $browser->value($this->in($browser, 1, 'select', null, 'Covered events')));
            $this->assertSame(__('messages.pass_scope_all_events_help'), $this->text($browser, '[data-b8] + p'));
            $this->assertSame(['+ Description', '+ Discount', '+ Sales dates', '+ Field'], $this->chips($browser, 1), 'a pass is one per order: no limit to add');
            $browser->script('var t = window.vueApp.tickets[0]; window.__b8max = t.max_per_order; t.max_per_order = 3;');
            $browser->pause(200);
            $this->assertFalse($browser->script('
                var card = document.querySelectorAll('.json_encode(self::TYPES).')[0];
                return Array.prototype.some.call(card.querySelectorAll("label, span.block"), function (el) { return el.textContent.replace(/\s+/g, " ").trim() === "Max per order"; });
            ')[0], 'nor a limit the type carried');
            $browser->script('window.vueApp.tickets[0].max_per_order = window.__b8max;');
            $browser->pause(200);
            $this->assertSame('1', $browser->value($this->in($browser, 1, 'input', null, 'Admissions per event')));

            $this->retype($browser, $this->in($browser, 1, 'input', null, 'Admissions per event'), '2');
            $this->assertSame('2 '.__('messages.pass_admits_people_including_holder'), $this->text($browser, $this->in($browser, 1, 'p:nth-of-type(2)', null, 'Admissions per event')));

            // A visit pass needs its number of visits.
            $this->assertSame([__('messages.pass_max_uses_required')], $this->saveHeld($browser));
            $this->retype($browser, $this->in($browser, 1, 'input', null, 'Number of visits'), '10');
            $this->retype($browser, $this->in($browser, 1, 'input', null, 'Valid for (days)'), '30');

            $this->typeInList($browser, $this->in($browser, 1, 'select', null, 'Covered events'), 'all events in a');
            $this->assertSame('sub_schedule', $browser->value($this->in($browser, 1, 'select', null, 'Covered events')));
            $this->assertSame([['', __('messages.select_sub_schedule')], [$main, 'Main stage'], [$late, 'Late shows']], $browser->script('
                return Array.prototype.map.call(document.querySelectorAll('.json_encode(self::TYPES).')[0].querySelectorAll(".mt-2 > select option"), function (o) { return [o.value, o.textContent.trim()]; });
            ')[0], 'the sub-schedules are offered');
            $this->assertSame([__('messages.select_sub_schedule')], $this->saveHeld($browser));
            $this->typeInList($browser, $this->in($browser, 1, '.mt-2 > select'), 'late');
            $this->assertFalse($browser->script('return Array.prototype.some.call(document.querySelectorAll('.json_encode(self::TYPES).'), function (c) { return c.textContent.indexOf('.json_encode(__('messages.pass_no_sub_schedules')).') !== -1; });')[0], 'no word that there are no sub-schedules');
            $this->assertSame(['tickets[0][pass_scope]=sub_schedule', 'tickets[0][pass_scope_group_id]='.$late], $this->postedOf($browser, ['tickets[0][pass_scope]', 'tickets[0][pass_scope_group_id]']));

            $this->typeInList($browser, $this->in($browser, 1, 'select', null, 'Covered events'), 'spec');
            $this->assertSame(['Blues Night', 'Folk Night', 'Jazz Night'], $this->eventsOffered($browser));
            $this->assertSame(__('messages.pass_no_events_warning'), $this->text($browser, self::TYPES.' p.text-amber-600'));
            $this->assertSame([__('messages.pass_no_events_warning')], $this->saveHeld($browser));
            $this->retype($browser, $this->in($browser, 1, '.mt-2 > input[type=text]'), 'BLU');
            $this->assertSame(['Blues Night'], $this->eventsOffered($browser));
            $this->press($browser, $this->in($browser, 1, '.mt-2 label input[type=checkbox]'));
            $this->assertSame('1 '.__('messages.events_covered'), $this->text($browser, $this->in($browser, 1, '.mt-2 > p.mt-1')));
            $this->retype($browser, $this->in($browser, 1, '.mt-2 > input[type=text]'), 'zzz');
            $this->assertSame([], $this->eventsOffered($browser));
            $this->assertSame(__('messages.no_events_found'), $this->text($browser, $this->in($browser, 1, '.max-h-48 p')));

            $booking = $this->in($browser, 1, '.event-ticket-pass .ms-14 button[role=switch]');
            $this->assertSame('false', $browser->attribute($booking, 'aria-checked'));
            $this->assertFalse($this->labelShown($browser, 'Cancellation deadline'));
            $this->press($browser, $booking);
            $this->assertSame('true', $browser->attribute($this->in($browser, 1, '.event-ticket-pass .ms-14 button[role=switch]'), 'aria-checked'));
            $this->assertSame(__('messages.pass_shared_capacity_warning'), $this->text($browser, $this->in($browser, 1, '.bg-amber-50')));
            $this->retype($browser, $this->in($browser, 1, 'input', null, __('messages.pass_seats_per_occurrence')), '5');
            $this->assertSame('', $browser->value($this->in($browser, 1, 'select', null, 'Cancellation deadline')), 'any time, until chosen');
            $this->assertSame(['', '0', '12', '24', '48', '72', '168'], $browser->script('return Array.prototype.map.call(document.querySelector("[data-b8]").options, function (o) { return o.value; });')[0]);
            $this->assertFalse($this->labelShown($browser, 'After the deadline'), 'what happens after the deadline is asked once there is one');
            $this->typeInList($browser, $this->in($browser, 1, 'select', null, 'Cancellation deadline'), '24');
            $this->assertSame('forfeit', $browser->value($this->in($browser, 1, 'select', null, 'After the deadline')));
            $this->typeInList($browser, $this->in($browser, 1, 'select', null, 'After the deadline'), 'do');

            $this->assertSame([
                'tickets[0][is_pass]=1', 'tickets[0][pass_usage_type]=total', 'tickets[0][pass_max_uses]=10', 'tickets[0][pass_valid_days]=30',
                'tickets[0][pass_scope]=specific_events', 'tickets[0][pass_scope_group_id]='.$late, 'tickets[0][pass_event_ids]=["'.UrlUtils::encodeId($blues->id).'"]',
                'tickets[0][pass_allow_booking]=1', 'tickets[0][pass_seats_per_occurrence]=5', 'tickets[0][pass_cancel_cutoff_hours]=24',
                'tickets[0][pass_late_cancel_policy]=block', 'tickets[0][pass_admits_per_event]=2',
            ], $this->passPosted($browser, 0));
            $this->assertSame(['tickets[1][is_pass]=0'], $this->passPosted($browser, 1));
            $this->save($browser);
        });

        $vip = Ticket::where('event_id', $event->id)->where('type', 'VIP')->first();
        $this->assertSame([true, 'total', 10, 30, 'specific_events', null, [$blues->id], true, 5, 24, 'block', 2, 1], [
            $vip->is_pass, $vip->pass_usage_type, $vip->pass_max_uses, $vip->pass_valid_days, $vip->pass_scope, $vip->pass_scope_group_id, $vip->pass_event_ids,
            $vip->pass_allow_booking, $vip->pass_seats_per_occurrence, $vip->pass_cancel_cutoff_hours, $vip->pass_late_cancel_policy, $vip->pass_admits_per_event, (int) $vip->max_per_order,
        ]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event);
            $this->assertSame('true', $browser->attribute($this->in($browser, 1, '.event-ticket-pass button[role=switch]'), 'aria-checked'));
            $this->assertSame(['total', '2', '10', '30', 'specific_events', '5', '24', 'block'], [
                $browser->value($this->in($browser, 1, 'select', null, 'Subscription type')),
                $browser->value($this->in($browser, 1, 'input', null, 'Admissions per event')),
                $browser->value($this->in($browser, 1, 'input', null, 'Number of visits')),
                $browser->value($this->in($browser, 1, 'input', null, 'Valid for (days)')),
                $browser->value($this->in($browser, 1, 'select', null, 'Covered events')),
                $browser->value($this->in($browser, 1, 'input', null, __('messages.pass_seats_per_occurrence'))),
                $browser->value($this->in($browser, 1, 'select', null, 'Cancellation deadline')),
                $browser->value($this->in($browser, 1, 'select', null, 'After the deadline')),
            ]);
            $this->assertSame([true, false, false], $browser->script('return Array.prototype.map.call(document.querySelectorAll('.json_encode(self::TYPES).')[0].querySelectorAll(".mt-2 label input[type=checkbox]"), function (b) { return b.checked; });')[0], 'Blues Night ticked');

            $this->press($browser, $this->in($browser, 1, '.event-ticket-pass button[role=switch]'));
            $this->assertSame(['tickets[0][is_pass]=0'], $this->passPosted($browser, 0));
            $this->save($browser);
        });

        $this->assertFalse((bool) $vip->fresh()->is_pass);
    }

    /** On an event that repeats, a pass starts as a season pass, bound to this event. */
    public function test_a_pass_on_an_event_that_repeats_starts_as_a_season_pass(): void
    {
        $event = $this->sellingEvent(['days_of_week' => '0100000', 'recurring_frequency' => 'weekly']);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event);
            $this->press($browser, $this->in($browser, 1, '.event-ticket-pass button[role=switch]'));
            $type = $this->in($browser, 1, 'select', null, 'Subscription type');
            $this->assertSame('per_occurrence', $browser->value($type));
            $this->assertSame(['total', 'unlimited', 'per_event', 'per_occurrence'], $browser->script('return Array.prototype.map.call(document.querySelector("[data-b8]").options, function (o) { return o.value; });')[0]);
            $this->assertSame(__('messages.pass_type_season_help'), $this->text($browser, '[data-b8] + p'));
            foreach (['pass_valid_days', 'pass_coverage', 'pass_max_uses'] as $asked) {
                $this->assertFalse($this->labelShown($browser, __('messages.'.$asked)), 'a season pass is bound to this event\'s dates: '.$asked);
            }
            $this->assertSame(['tickets[0][pass_usage_type]=per_occurrence', 'tickets[0][pass_scope]=this_event'], $this->postedOf($browser, ['tickets[0][pass_usage_type]', 'tickets[0][pass_scope]']));

            // Another kind and back: the coverage goes to every event, and back to this one.
            $this->typeInList($browser, $type, 'mem');
            $this->assertSame(['tickets[0][pass_usage_type]=unlimited', 'tickets[0][pass_scope]=all_events'], $this->postedOf($browser, ['tickets[0][pass_usage_type]', 'tickets[0][pass_scope]']));
            $this->assertTrue($this->labelShown($browser, __('messages.pass_valid_days')));
            $this->typeInList($browser, $this->in($browser, 1, 'select', null, 'Subscription type'), 'sea');
            $this->assertSame(['tickets[0][pass_usage_type]=per_occurrence', 'tickets[0][pass_scope]=this_event'], $this->postedOf($browser, ['tickets[0][pass_usage_type]', 'tickets[0][pass_scope]']));
            $this->save($browser);
        });

        $vip = Ticket::where('event_id', $event->id)->where('type', 'VIP')->first();
        $this->assertSame([true, 'per_occurrence', 'this_event'], [$vip->is_pass, $vip->pass_usage_type, $vip->pass_scope]);
    }

    /** Two types of one size may share one limit, offered only while they are the same size and no pass decides. */
    public function test_types_of_one_size_may_share_one_limit(): void
    {
        $event = $this->sellingEvent([], [['General', 25, 100], ['VIP', 60, 100]]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event);
            $this->assertTrue($this->displayed($browser, '#total_tickets_individual'));
            $this->assertSame([true, false], $browser->script('return [document.getElementById("total_tickets_individual").checked, document.getElementById("total_tickets_combined").checked];')[0]);
            $this->assertSame([__('messages.individual_quantities').' (200 total) '.__('messages.individual_quantities_help'), __('messages.combined_total').' (100 total) '.__('messages.combined_total_help')],
                [$this->text($browser, 'label[for=total_tickets_individual]'), $this->text($browser, 'label[for=total_tickets_combined]')]);
            $this->assertSame(['total_tickets_mode=individual'], $this->postedOf($browser, ['total_tickets_mode']));
            $this->press($browser, '#total_tickets_combined');
            $this->assertSame(['total_tickets_mode=combined'], $this->postedOf($browser, ['total_tickets_mode']));
            $this->save($browser);
        });

        $this->assertSame('combined', $event->fresh()->total_tickets_mode);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event);
            $this->assertTrue($browser->script('return document.getElementById("total_tickets_combined").checked;')[0]);
            $this->retype($browser, '[name="tickets[0][quantity]"]', '90');
            $this->assertFalse($this->displayed($browser, '#total_tickets_individual'), 'two sizes cannot share one limit');
            $this->assertSame([], $this->postedOf($browser, ['total_tickets_mode']));
            $this->retype($browser, '[name="tickets[0][quantity]"]', '');
            $this->assertFalse($this->displayed($browser, '#total_tickets_individual'), 'a type with no quantity has no limit to share');
            $this->retype($browser, '[name="tickets[0][quantity]"]', '100');
            $this->assertTrue($this->displayed($browser, '#total_tickets_combined'));
            $this->press($browser, $this->in($browser, 1, '.event-ticket-pass button[role=switch]'));
            $this->assertFalse($this->displayed($browser, '#total_tickets_individual'), 'a pass holds no seats: one type is left to size the house');
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /**
     * What the server checks the browser checks first: a second type with no name, a question with
     * no name. Each holds the save, says so, and opens the folded type that holds the field.
     */
    public function test_an_unnamed_type_or_question_holds_the_save_and_opens_its_type(): void
    {
        $event = $this->sellingEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event);
            $this->assertNotNull($browser->attribute('[name="tickets[1][type]"]', 'required'), 'two types each need a name');

            $this->press($browser, $this->in($browser, 2, '.event-ticket-head'));
            $this->retype($browser, '[name="tickets[1][type]"]', '');
            $this->press($browser, $this->in($browser, 2, '.event-ticket-head'));
            $this->assertSame(['Ticket type 2', '$25 · 100', 'Edit', false, 'false'], $this->cards($browser)[1], 'a type with no name is named by its place');
            $this->assertSame([__('messages.please_fill_in_ticket_types')], $this->saveHeld($browser));
            $this->assertTrue($this->cards($browser)[1][3], 'the folded type is opened');
            $this->assertSame('tickets[1][type]', $browser->script('return document.activeElement.getAttribute("name");')[0]);
            $this->assertSame(__('messages.ticket_type_required'), $this->text($browser, $this->in($browser, 2, '.event-ticket-name p.text-red-600')));
            $this->assertSame([false, true], $browser->script('return [0, 1].map(function (i) { return document.querySelector("[name=\'tickets[" + i + "][type]\']").classList.contains("border-red-500"); });')[0]);

            $this->retype($browser, '[name="tickets[1][type]"]', 'General');
            $this->press($browser, $this->in($browser, 1, '.event-ticket-chips button', '+ Field'));
            $this->press($browser, $this->in($browser, 1, '.event-ticket-head'));
            $this->assertSame([__('messages.please_fill_in_custom_field_names')], $this->saveHeld($browser));
            $this->assertTrue($this->cards($browser)[0][3], 'the folded type is opened');
            $this->assertSame(__('messages.field_name_required'), $this->text($browser, $this->in($browser, 1, '[data-ticket-field-key] p.text-red-600')));
            $this->retype($browser, $this->in($browser, 1, '[data-ticket-field-key] input[type=text]'), 'Seat');
            $this->save($browser);
        });

        $stored = $this->stored($event);
        $this->assertSame([['General', 'VIP'], [[], [['Seat', 'string', false]]]], [array_column($stored, 'type'), array_column($stored, 'questions')]);
    }

    /** A type stored with no name beside others starts open, where its name is asked for. */
    public function test_a_type_stored_unnamed_starts_open(): void
    {
        $event = $this->sellingEvent([], [['VIP', 60, 20], ['', 25, 100]]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event);
            $this->assertSame([['VIP', '$60 · 20', 'Close', true, 'true'], ['Ticket type 2', '$25 · 100', 'Close', true, 'true']], $this->cards($browser));
        });
    }

    /** A type whose sales only end on a date shows its dates as it opens, with nothing to add them. */
    public function test_a_type_whose_sales_only_end_shows_its_dates(): void
    {
        $event = $this->sellingEvent([], [['General', 25, 100, ['sales_end_at' => Carbon::now()->addDays(5)->format('Y-m-d').' 18:00:00']]]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event);
            $this->assertTrue($this->displayed($browser, self::TYPES.' [data-sales-dates-box]'));
            $this->assertSame(['+ Description', '+ Discount', '+ Limit', '+ Field'], $this->chips($browser, 1));
            $this->assertFalse($browser->script('return window.vueApp.isDirty;')[0]);

            // Removed, the dates are a change to save (a button fires no input event).
            $this->press($browser, $this->in($browser, 1, '[data-sales-dates-box] button', 'Remove'));
            $this->assertSame([true, true], $browser->script('return [window.vueApp.isDirty, !! window.vueApp.sectionDirty["section-tickets"]];')[0]);
            $this->assertNotNull($browser->script('return document.activeElement.getAttribute("data-sales-dates-link");')[0], 'the focus goes back to the chip that adds them');
            $this->assertSame(['+ Description', '+ Discount', '+ Limit', '+ Sales dates', '+ Field'], $this->chips($browser, 1));

            // Added by hand and removed again, the box closes.
            $this->press($browser, $this->in($browser, 1, '.event-ticket-chips button', '+ Sales dates'));
            $this->assertTrue($this->displayed($browser, self::TYPES.' [data-sales-dates-box]'));
            $this->press($browser, $this->in($browser, 1, '[data-sales-dates-box] button', 'Remove'));
            $this->assertFalse($this->displayed($browser, self::TYPES.' [data-sales-dates-box]'));
            $this->assertSame(['+ Description', '+ Discount', '+ Limit', '+ Sales dates', '+ Field'], $this->chips($browser, 1));
        });
    }

    /** A type's stored sales dates are in its pickers, its times are typed, and its pickers stay its own when a type above goes. */
    public function test_stored_sales_dates_are_shown_typed_and_kept_when_a_type_above_goes(): void
    {
        $start = Carbon::now()->addDays(2)->format('Y-m-d');
        $end = Carbon::now()->addDays(8)->format('Y-m-d');
        $moved = Carbon::now()->addDays(3)->format('Y-m-d');
        $event = $this->sellingEvent([], [['VIP', 60, 20], ['General', 25, 100, ['sales_start_at' => $start.' 09:00:00', 'sales_end_at' => $end.' 18:00:00']]]);

        $this->browse(function (Browser $browser) use ($event, $start, $end, $moved) {
            $this->open($browser, $event);
            $this->press($browser, $this->in($browser, 2, '.event-ticket-head'));
            $shown = '
                return [".datepicker-ticket-sales-start[data-ticket-index=\'%1$d\']", ".ticket-sales-start-time-input", ".datepicker-ticket-sales-end[data-ticket-index=\'%1$d\']", ".ticket-sales-end-time-input"].map(function (sel) {
                    var el = sel.indexOf("data-ticket-index") === -1 ? document.querySelectorAll(sel)[%1$d] : document.querySelector(sel);
                    return el._flatpickr ? el._flatpickr.altInput.value : (el.classList.contains("flatpickr-input") ? "no picker" : el.value);
                });
            ';
            $this->assertSame([Carbon::parse($start)->format('M j, Y'), '9:00 AM', Carbon::parse($end)->format('M j, Y'), '6:00 PM'], $browser->script(sprintf($shown, 1))[0], 'the stored dates, in pickers built as the page loads');

            // A time field offers its list of times once it has the focus.
            $this->center($browser, $this->in($browser, 2, '.ticket-sales-start-time-input'));
            $browser->click('[data-b8]')->pause(300);
            $this->assertGreaterThan(0, $browser->script('return document.querySelector("[data-b8]").parentNode.querySelector(".time-dropdown").children.length;')[0], 'the list of times is built');
            $this->retype($browser, $this->in($browser, 2, '.ticket-sales-start-time-input'), '9:05 am');
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $browser->pause(300);
            $this->assertSame('9:05 AM', $browser->script('return document.querySelectorAll(".ticket-sales-start-time-input")[1].value;')[0], 'a typed time is written back as a time');
            $this->retype($browser, $this->in($browser, 2, '.ticket-sales-end-time-input'), '7:45 pm');
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $browser->pause(300);
            $this->assertSame(['tickets[1][sales_start_at]='.$start.' 09:05:00', 'tickets[1][sales_end_at]='.$end.' 19:45:00'], $this->postedOf($browser, ['tickets[1][sales_start_at]', 'tickets[1][sales_end_at]']));

            // VIP goes: General is the first type, and its pickers write to it.
            $this->press($browser, $this->in($browser, 1, '.event-ticket-remove'));
            $browser->script('document.querySelector(".datepicker-ticket-sales-start[data-ticket-index=\'0\']")._flatpickr.setDate("'.$moved.'", true);');
            $browser->pause(300);
            $this->assertSame(['tickets[0][sales_start_at]='.$moved.' 09:05:00', 'tickets[0][sales_end_at]='.$end.' 19:45:00'], $this->postedOf($browser, ['tickets[0][sales_start_at]', 'tickets[0][sales_end_at]']));
            $this->assertSame([Carbon::parse($moved)->format('M j, Y'), '9:05 AM', Carbon::parse($end)->format('M j, Y'), '7:45 PM'], $browser->script(sprintf($shown, 0))[0]);
        });
    }

    /**
     * The list of times belongs to its type, not to the type's place (v1.0.156 review): the lists
     * were kept by place, so removing the first type took the list of the one that moved up, and
     * its time fields offered no times.
     */
    public function test_a_type_that_moves_up_keeps_its_list_of_times(): void
    {
        $start = Carbon::now()->addDays(2)->format('Y-m-d');
        $end = Carbon::now()->addDays(8)->format('Y-m-d');
        $dates = ['sales_start_at' => $start.' 09:00:00', 'sales_end_at' => $end.' 18:00:00'];
        $event = $this->sellingEvent([], [['VIP', 60, 20, $dates], ['General', 25, 100, $dates]]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event);
            // One type left: it has no head and is always open.
            $this->press($browser, $this->in($browser, 1, '.event-ticket-remove'));

            foreach (['.ticket-sales-start-time-input', '.ticket-sales-end-time-input'] as $field) {
                $this->center($browser, $this->in($browser, 1, $field));
                $browser->click('[data-b8]')->pause(300);
                $this->assertGreaterThan(0, $browser->script('return document.querySelector("[data-b8]").parentNode.querySelector(".time-dropdown").children.length;')[0], $field.' offers its times');
            }
        });
    }

    /** A schedule below Pro cannot make a type a pass: the switch opens what Pro adds instead. */
    public function test_a_type_is_not_made_a_pass_below_pro(): void
    {
        $event = $this->sellingEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event);
            // Every schedule is Pro on a selfhosted install, as this one is: the page is told otherwise.
            $browser->script('window.vueApp.isPro = false;');
            $browser->pause(300);
            $this->assertSame('upgrade-tickets', $browser->attribute($this->in($browser, 1, '.event-ticket-pass button[role=switch]'), 'data-modal-open'));
            $browser->script('document.querySelector("[data-b8]").removeAttribute("data-modal-open"); document.querySelector("[data-b8]").click();');
            $browser->pause(300);
            $this->assertSame([false, 'false'], [$browser->script('return !! window.vueApp.tickets[0].is_pass;')[0], $browser->attribute('[data-b8]', 'aria-checked')]);
        });
    }

    /** Questions given on the page to a type that had none are dragged into order like any others. */
    public function test_questions_added_on_the_page_are_dragged_into_order(): void
    {
        $event = $this->sellingEvent([], [['General', 25, 100]]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event);
            $this->press($browser, $this->in($browser, 1, '.event-ticket-chips button', '+ Field'));
            $this->press($browser, $this->in($browser, 1, '.event-ticket-chips button', '+ Field'));
            $this->retype($browser, '#ticket-0-custom-fields [data-ticket-field-key]:nth-child(1) .grid > div:first-child input', 'Alpha');
            $this->retype($browser, '#ticket-0-custom-fields [data-ticket-field-key]:nth-child(2) .grid > div:first-child input', 'Beta');
            $this->dragQuestion($browser, 0, 2, 1);
            $this->assertSame([['Beta', 'Alpha'], ['Beta', 'Alpha']], $this->questionNames($browser, 0), 'on screen and posted');

            // Two types added: each its own, and named apart where a promo code is limited to one.
            $this->press($browser, '.event-ticket-add');
            $this->press($browser, '.event-ticket-add');
            $this->assertSame([3, 3, 2], $browser->script('
                var uids = window.vueApp.tickets.map(function (t) { return t.uid; });
                var keys = Array.prototype.map.call(document.querySelectorAll("input[name$=\"[key]\"]"), function (el) { return el.value; });
                return [uids.length, new Set(uids).size, new Set(keys).size];
            ')[0]);

            // Made a pass, a type added here covers every event, as a stored one does, and admits its holder.
            $this->press($browser, $this->in($browser, 2, '.event-ticket-pass button[role=switch]'));
            $this->assertSame('all_events', $browser->value($this->in($browser, 2, 'select', null, 'Covered events')));
            $this->assertSame('1', $browser->value($this->in($browser, 2, 'input', null, 'Admissions per event')), 'and admits its holder alone');
        });
    }

    /** A type asks ten questions at most: with ten, none more is offered. */
    public function test_a_type_with_ten_questions_offers_no_more(): void
    {
        $fields = [];
        for ($i = 1; $i <= 10; $i++) {
            $fields['field'.$i] = ['name' => 'Question '.$i, 'type' => 'string', 'required' => false, 'index' => $i];
        }
        $event = $this->sellingEvent([], [['General', 25, 100, ['custom_fields' => $fields]]]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event);
            $this->assertSame(['+ Description', '+ Discount', '+ Limit', '+ Sales dates'], $this->chips($browser, 1));
        });
    }

    /** A pass holds no seats: the totals beside the shared limit count the other types only. */
    public function test_a_pass_is_left_out_of_the_shared_limit_totals(): void
    {
        $event = $this->sellingEvent([], [['General', 25, 100], ['VIP', 60, 100], ['Season', 200, 50, ['is_pass' => true, 'pass_usage_type' => 'unlimited', 'pass_scope' => 'all_events']]]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event);
            $this->assertSame([__('messages.individual_quantities').' (200 total) '.__('messages.individual_quantities_help'), __('messages.combined_total').' (100 total) '.__('messages.combined_total_help')],
                [$this->text($browser, 'label[for=total_tickets_individual]'), $this->text($browser, 'label[for=total_tickets_combined]')]);
        });
    }

    /** What was typed into the types before a save the server refused is what comes back, every type open. */
    public function test_ticket_types_typed_before_a_refused_save_come_back(): void
    {
        $event = $this->sellingEvent();
        $from = Carbon::now()->addDays(2)->format('Y-m-d');

        $this->browse(function (Browser $browser) use ($event, $from) {
            $this->open($browser, $event);
            $this->retype($browser, '[name="tickets[0][type]"]', 'VIP Lounge');
            $this->press($browser, $this->in($browser, 2, '.event-ticket-head'));
            $this->press($browser, $this->in($browser, 2, '.event-ticket-pass button[role=switch]'));
            $this->retype($browser, $this->in($browser, 2, 'input', null, 'Number of visits'), '5');
            $this->press($browser, '.event-ticket-add');
            $this->retype($browser, '[name="tickets[2][type]"]', 'Late');
            $this->retype($browser, '[name="tickets[2][price]"]', '15');
            foreach (['+ Description', '+ Discount', '+ Limit', '+ Field', '+ Sales dates'] as $chip) {
                $this->press($browser, $this->in($browser, 3, '.event-ticket-chips button', $chip));
            }
            $this->retype($browser, '[name="tickets[2][description]"]', 'After ten');
            $this->retype($browser, $this->in($browser, 3, 'input', null, 'Max per order'), '2');
            $this->retype($browser, $this->in($browser, 3, '[data-ticket-field-key] input[type=text]'), 'Seat');
            $browser->script('document.querySelector(".datepicker-ticket-sales-start[data-ticket-index=\"2\"]")._flatpickr.setDate("'.$from.'", true);');
            $this->retype($browser, $this->in($browser, 3, '.ticket-sales-start-time-input'), '6:15 pm');
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $browser->pause(300);

            $before = $this->typesPosted($browser);
            $key = $browser->value('[name="tickets[2][key]"]');
            $this->refuseOverTheName($browser);
            $browser->script('window.showEventSection("section-tickets");');
            $browser->pause(300);

            $this->assertSame($before, $this->typesPosted($browser), 'every type, as it was typed');
            $this->assertSame($key, $browser->value('[name="tickets[2][key]"]'), 'a new type keeps the key a promo code names it by');
            $this->assertSame([true, true, true], array_column($this->cards($browser), 3), 'every type open, so a message is never inside a folded one');
            $this->assertSame([Carbon::parse($from)->format('M j, Y'), '6:15 PM'], $browser->script('return [document.querySelector(".datepicker-ticket-sales-start[data-ticket-index=\"2\"]")._flatpickr.altInput.value, document.querySelectorAll(".ticket-sales-start-time-input")[2].value];')[0]);
            $this->assertSame(['+ Description', '+ Discount', '+ Limit', '+ Sales dates', '+ Field'], $this->chips($browser, 1), 'nothing added to a type that had nothing');
            $this->assertSame(['+ Field'], $this->chips($browser, 3));
            $this->save($browser);
        });

        $stored = $this->stored($event);
        $this->assertSame(['General', 'VIP Lounge', 'Late'], array_column($stored, 'type'));
        $this->assertSame([true, false, false], array_column($stored, 'is_pass'));
        $this->assertSame(['After ten', 2, ['min_quantity' => 2, 'type' => 'percentage', 'value' => 10], [$from.' 18:15', null], [['Seat', 'string', false]]],
            [$stored[2]['description'], $stored[2]['max_per_order'], $stored[2]['volume_discount'], $stored[2]['sales'], $stored[2]['questions']]);
    }

    /** A preset pressed rebuilds the types from what it holds, each with its own date pickers. */
    public function test_a_preset_rebuilds_the_types_from_what_it_holds(): void
    {
        $preset = TicketPreset::create(['role_id' => $this->talent->id, 'name' => 'Club', 'kind' => 'tickets', 'is_default' => false, 'sort_order' => 0, 'settings' => [
            'currency_code' => 'USD', 'payment_method' => 'cash',
            'tickets' => [
                ['type' => 'Entry', 'price' => 5, 'quantity' => 40, 'description' => 'Door entry', 'max_per_order' => 6,
                    'volume_discount' => ['min_quantity' => 4, 'type' => 'percentage', 'value' => 20],
                    'custom_fields' => ['field1' => ['name' => 'Member no', 'type' => 'string', 'required' => true, 'index' => 1]]],
                ['type' => 'Reduced', 'price' => 3],
            ],
        ]]);
        $event = $this->sellingEvent();
        $from = Carbon::now()->addDays(3)->format('Y-m-d');

        $this->browse(function (Browser $browser) use ($event, $preset, $from) {
            $this->open($browser, $event);
            $browser->script('window.confirm = function () { return true; };');
            $this->press($browser, '[data-preset-chip="'.$preset->encodeId().'"]');
            $browser->pause(600);

            $this->assertSame([['Entry', '$5 · 40', 'Close', true, 'true'], ['Reduced', '$3', 'Close', true, 'true']], $this->cards($browser), 'new types, each open');
            $this->assertSame(['+ Sales dates', '+ Field'], $this->chips($browser, 1));
            $this->assertSame(['Door entry', '4', 'percentage', '20', '6', 'Member no'], [
                $browser->value('[name="tickets[0][description]"]'),
                $browser->value($this->in($browser, 1, 'input', null, 'Minimum quantity')),
                $browser->value($this->in($browser, 1, 'select', null, 'Type')),
                $browser->value($this->in($browser, 1, 'input', null, 'Discount value')),
                $browser->value($this->in($browser, 1, 'input', null, 'Max per order')),
                $browser->value($this->in($browser, 1, '[data-ticket-field-key] input[type=text]')),
            ]);
            $this->assertSame([[true, true], [true, true]], $browser->script('
                return Array.prototype.map.call(document.querySelectorAll('.json_encode(self::TYPES).'), function (card) {
                    return [!! card.querySelector(".datepicker-ticket-sales-start")._flatpickr, !! card.querySelector(".datepicker-ticket-sales-end")._flatpickr];
                });
            ')[0], 'every new type has its pickers');
            $this->assertSame(['tickets[0][id]=', 'tickets[0][key]=KEY', 'tickets[1][id]=', 'tickets[1][key]=KEY'],
                array_values(array_filter($this->typesPosted($browser), fn ($p) => preg_match('/\]\[(id|key)\]=/', $p) === 1)));

            $this->press($browser, $this->in($browser, 2, '.event-ticket-chips button', '+ Sales dates'));
            $browser->script('document.querySelector(".datepicker-ticket-sales-start[data-ticket-index=\"1\"]")._flatpickr.setDate("'.$from.'", true);');
            $browser->pause(300);
            $this->save($browser);
        });

        $stored = $this->stored($event);
        $this->assertSame(['Entry', 'Reduced'], array_column($stored, 'type'));
        $this->assertSame([['Door entry', 6, ['min_quantity' => 4, 'type' => 'percentage', 'value' => 20], [['Member no', 'string', true]]], [$from.' 00:00', null]],
            [[$stored[0]['description'], $stored[0]['max_per_order'], $stored[0]['volume_discount'], $stored[0]['questions']], $stored[1]['sales']]);
        $this->assertSame(2, Ticket::where('event_id', $event->id)->where('is_deleted', true)->count(), 'General and VIP gone');
    }

    /** Switching tickets off: the bar says the types go, and the save takes them. */
    public function test_switching_tickets_off_says_the_types_go_and_the_save_takes_them(): void
    {
        $event = $this->sellingEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event);
            $this->assertStringNotContainsString(__('messages.saving_removes_ticket_types'), $this->barText($browser));
            $this->press($browser, '#ticket_choice_none');
            $this->assertFalse($this->displayed($browser, self::TYPES));
            $this->assertStringContainsString(__('messages.saving_removes_ticket_types'), $this->barText($browser));
            $this->press($browser, '#ticket_choice_tickets');
            $this->assertStringNotContainsString(__('messages.saving_removes_ticket_types'), $this->barText($browser));
            $this->assertSame(['VIP', 'General'], array_column($this->cards($browser), 0), 'and they were still there');
            $this->press($browser, '#ticket_choice_none');
            $this->save($browser);
        });

        $this->assertSame([], $this->stored($event));
    }

    /** A team member the preset switch binds is shown no ticket type and sends none; the types stay as they are. */
    public function test_a_bound_team_member_sends_no_ticket_types(): void
    {
        TicketPreset::create(['role_id' => $this->talent->id, 'name' => 'Regular', 'kind' => 'tickets', 'is_default' => true, 'sort_order' => 0, 'settings' => [
            'currency_code' => 'USD', 'payment_method' => 'cash', 'tickets' => [['type' => 'Entry', 'price' => 5]],
        ]]);
        $member = User::factory()->create(['email_verified_at' => now()]);
        $this->talent->users()->attach($member->id, ['level' => 'admin']);
        TicketPresets::setTeamUsesPresets($this->talent, true);
        $event = $this->sellingEvent();
        $before = $this->stored($event);

        $this->browse(function (Browser $browser) use ($member, $event) {
            $browser->script('window._skipUnsavedWarning = true;');
            $browser->loginAs($member)
                ->visit('/typestalent/edit-event/'.UrlUtils::encodeId($event->id).'?visit='.uniqid().'#section-tickets')
                ->waitFor('#edit-form', 15)
                ->waitUntil('window.vueApp !== undefined && window.vueApp.dirtyArmed', 15)
                ->pause(500);
            $this->assertSame(0, $browser->script('return document.querySelectorAll('.json_encode(self::TYPES).').length;')[0]);
            $this->assertSame([], $this->typesPosted($browser));
            $this->assertSame([], $this->postedOf($browser, ['total_tickets_mode']));
            $this->save($browser);
            $browser->logout();
        });

        $this->assertSame($before, $this->stored($event));
    }
}
