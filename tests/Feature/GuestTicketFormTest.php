<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The ticket form, as a buyer meets it.
 *
 * It used to open on a name field with the tickets and their prices below it, said what was
 * missing in a browser alert box, shouted its buttons in capitals, and left the phone's "Buy
 * tickets" bar on screen under its own Checkout: that bar is printed at the foot of the document,
 * after the script that was meant to hide it, so the script's one lookup always found nothing.
 */
class GuestTicketFormTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function form(): array
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->createEvent($role, [
            'starts_at' => now()->addDays(7)->setTime(12, 0)->format('Y-m-d H:i:s'),
            'tickets_enabled' => true,
            'creator_role_id' => $role->id,
        ]);
        $this->createTicket($event, ['price' => 10, 'quantity' => 5]);
        $html = $this->get($event->fresh()->getGuestUrl($role->subdomain).'?tickets=true')->assertOk()->getContent();

        $start = strpos($html, 'id="ticket-selector"');
        $this->assertNotFalse($start, 'the form is on the page');
        $end = strpos($html, '</form>', $start);

        return [$html, substr($html, $start, $end - $start)];
    }

    public function test_what_is_being_bought_comes_before_who_is_buying(): void
    {
        [, $form] = $this->form();

        $tickets = strpos($form, 'v-for="(ticket, index) in tickets"');
        $details = strpos($form, __('messages.your_details'));
        $name = strpos($form, 'id="name"');

        $this->assertNotFalse($tickets);
        $this->assertNotFalse($details, 'the details have a heading of their own');
        $this->assertNotFalse($name);
        $this->assertLessThan($details, $tickets, 'the ticket rows are above "Your details"');
        $this->assertLessThan($name, $details, 'and the name field is under that heading');
    }

    public function test_the_form_asks_for_a_ticket_before_it_asks_for_a_name(): void
    {
        [$html, $form] = $this->form();

        // The browser's own check runs before the submit event and stops at the first empty
        // required field, which is the name: so with it on, Checkout with nothing chosen asked
        // for a name. The form checks in its own order and hands the rest back to the browser.
        $this->assertMatchesRegularExpression('/\bnovalidate\b/', $this->formTag($html));
        $ticket = strpos($html, 'this.say('.json_encode(__('messages.please_select_ticket')));
        $browser = strpos($html, 'e.target.reportValidity()');
        $consent = strpos($html, 'this.say('.json_encode(__('messages.installments_consent_required')));
        $check = strpos($html, 'this.say('.json_encode(__('messages.turnstile_verification_failed')));
        $this->assertNotFalse($ticket, 'a missing ticket is said in the page');
        $this->assertNotFalse($browser, 'required fields are still checked');
        $this->assertNotFalse($consent, 'and so is the pay-monthly authorisation, by a button that can be pressed');
        $this->assertNotFalse($check);
        // In the order of the page: a ticket, the details, then the two things at its foot.
        $this->assertSame([$ticket, $browser, $consent, $check], collect([$ticket, $browser, $consent, $check])->sort()->values()->all());
        // Every one of them stops the form before it says anything.
        $start = strpos($html, 'validateForm(e) {');
        $this->assertSame(6, substr_count(substr($html, $start, $check - $start + 200), 'e.preventDefault();'), 'seats, a ticket, a donation out of range, the fields, the authorisation, the check');
        // The button is not disabled for the authorisation any more: greyed out at the foot of
        // the screen, with its reason scrolled away, it could not say why.
        $this->assertStringContainsString('v-bind:disabled="isSubmitting"', $html);
        $this->assertStringContainsString('v-bind:aria-disabled="(seatsBlocked || needsConsent) ? \'true\' : null"', $html);
        $this->assertStringContainsString('id="checkout-problem"', $form);
        $this->assertStringContainsString('role="alert"', $form);
    }

    private function formTag(string $html): string
    {
        $this->assertSame(1, preg_match('/<form[^>]*v-on:submit="validateForm"[^>]*>/', $html, $m), 'the checkout form tag');

        return $m[0];
    }

    public function test_nothing_is_said_in_a_browser_alert_box(): void
    {
        [$html] = $this->form();

        foreach (['event/show-guest', 'event/tickets', 'event/rsvp', 'partials/guest-cart'] as $view) {
            $source = file_get_contents(resource_path('views/'.$view.'.blade.php'));
            $this->assertSame(0, preg_match('/(?<![.\w])(?:window\.)?alert\(/', $source), $view.' has no alert()');
            $this->assertStringNotContainsString('strtoupper(__(', $source, $view.' says its buttons as the language file has them');
            $this->assertStringNotContainsString('.toUpperCase()', $source, $view.' does not shout a label in script either');
        }
        // The sign-up form's script is a Vite module since lane I.
        $module = file_get_contents(resource_path('js/pages/event-rsvp.js'));
        $this->assertSame(0, preg_match('/(?<![.\w])(?:window\.)?alert\(/', $module), 'the sign-up form\'s script has no alert()');
        $this->assertStringNotContainsString('.toUpperCase()', $module);
    }

    public function test_the_actions_are_one_bar_and_a_ticket_has_no_stripe_down_its_side(): void
    {
        [$html, $form] = $this->form();

        $this->assertSame(1, substr_count($form, 'class="gk-buybar '), 'one bar');
        $bar = substr($form, strpos($form, 'class="gk-buybar '));
        $this->assertStringContainsString('id="checkout-problem"', $bar, 'what is missing is said in the bar, which is what stays on screen');
        $this->assertStringContainsString('dusk="add-to-cart"', $bar);
        $this->assertStringContainsString('<template v-if="totalAmount > 0 && !isPaymentLinkMode">', $bar, 'the amount is on the button that takes it, and not where a payment link decides it');
        $this->assertStringNotContainsString('border-s-4', $form);
        $this->assertStringNotContainsString('border-inline-start-color', $form);
        $this->assertStringContainsString('.gk-buybar { position: sticky; bottom: 0;', $html);
    }

    public function test_the_page_looks_for_its_phone_bar_when_it_needs_it(): void
    {
        [$html] = $this->form();

        $script = strpos($html, 'function hidePanelsBelow');
        $bar = strpos($html, 'id="gp-mobile-cta"');
        $this->assertNotFalse($script);
        $this->assertNotFalse($bar);
        $this->assertLessThan($bar, $script, 'the bar is printed after the script, which is why a lookup made once found nothing');
        $this->assertStringContainsString("function mobileCta() { return document.getElementById('gp-mobile-cta'); }", $html);
        $this->assertStringNotContainsString("var mobileCta = document.getElementById('gp-mobile-cta');", $html);
        // A form that opens with the page hides what is below it once the page has been read.
        $this->assertMatchesRegularExpression("/document\.addEventListener\('DOMContentLoaded', function \(\) \{\s*if \(form\.style\.display !== 'none'\) \{ hideCta\(\); hidePanelsBelow\(\); \}/", $html);
        // The ticket form opens on its tickets: only the sign-up form takes the keyboard.
        $this->assertSame(2, substr_count($html, "paramKey === 'rsvp' ? document.getElementById('name') : null"));
    }

    public function test_the_form_opens_with_the_page_for_its_own_refusal_and_nobody_elses(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->createEvent($role, ['tickets_enabled' => true, 'creator_role_id' => $role->id]);
        $this->createTicket($event, ['price' => 10, 'quantity' => 5]);
        $url = $event->fresh()->getGuestUrl($role->subdomain);
        $opens = fn ($response) => str_contains($response->assertOk()->getContent(), 'data-show-initial="true"');

        $this->assertFalse($opens($this->get($url)));
        $this->assertTrue($opens($this->get($url.'?tickets=true')));

        // A fan's video link was refused, or a cart checkout from this page: an error, and not
        // this form's. It used to open the form, which now hides everything below itself, so
        // the box they had been typing in was gone.
        $this->assertFalse($opens($this->withSession(['error' => 'That link is not a video.'])->get($url)));

        // A fan's photo over the size limit comes back as validation errors, which nothing on
        // the page printed: the form stays shut and the first of them is said in a toast.
        $tooBig = (new ViewErrorBag)->put('default', new MessageBag(['photo' => ['The photo is too large.']]));
        $page = $this->flushSession()->withSession(['errors' => $tooBig])->get($url)->assertOk()->getContent();
        $this->assertStringNotContainsString('data-show-initial="true"', $page);
        $this->assertStringContainsString('window.esSayOnPage("The photo is too large.");', $page);
        $this->assertStringNotContainsString('window.esSayOnPage("', $this->flushSession()->get($url)->getContent(), 'and only then');
        $this->flushSession();

        // The form's own refusal comes back with what was posted, the event's id in it.
        $this->assertTrue($opens($this->withSession(['error' => 'Sold out a moment ago.', '_old_input' => ['event_id' => 'abc', 'name' => 'Sam']])->get($url)));
    }

    public function test_a_refusal_printed_in_the_form_is_not_compiled_and_is_said_in_the_bar(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->createEvent($role, ['tickets_enabled' => true, 'creator_role_id' => $role->id]);
        $this->createTicket($event, ['price' => 10, 'quantity' => 5]);
        $url = $event->fresh()->getGuestUrl($role->subdomain).'?tickets=true';

        // A refusal can carry an event's name, and this is inside the form's Vue mount.
        $html = $this->withSession(['error' => 'No room at {{ 7 * 7 }}'])->get($url)->assertOk()->getContent();
        $form = substr($html, strpos($html, 'id="ticket-selector"'));
        $this->assertSame(1, preg_match('/<div v-pre role="alert" class="[^"]*">\s*No room at \{\{ 7 \* 7 \}\}\s*<\/div>/', $form));

        // What the server refused about a field is below the tickets now, so the first of it is
        // handed to the bar, with the field to bring into view.
        $errors = (new ViewErrorBag)->put('default', new MessageBag(['password' => ['The password is too short.']]));
        $html = $this->withSession(['errors' => $errors, '_old_input' => ['event_id' => 'abc']])->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('this.say("The password is too short.", "password" || null, \'server\');', $html);
        // Only what answers a message takes it away: the security check finishing a second
        // after the page opens used to wipe the server's refusal from the bar.
        $this->assertStringContainsString("this.settle('check');", $html);
        $this->assertStringContainsString("if (this.problemAbout === about) { this.problem = ''; this.problemAbout = ''; }", $html);
        $this->assertSame(0, preg_match('/callback: \(token\) => \{\s*this\.turnstileToken = token;\s*this\.problem = \'\';/', $html));
        // Said whether or not the page's "the form is open" has already been and gone.
        $this->assertStringContainsString('if (mount && mount.offsetParent !== null) {', $html);

        // A cart refused from this page, or a fan's photo: errors, but not this form's to say.
        $html = $this->flushSession()->withSession(['errors' => $errors])->get($url)->assertOk()->getContent();
        $this->assertStringNotContainsString('this.say("The password', $html);
        $html = $this->flushSession()->withSession(['errors' => $errors, '_old_input' => ['event_id' => 'abc'], 'cart_submitted' => true])->get($url)->assertOk()->getContent();
        $this->assertStringNotContainsString('this.say("The password', $html);
        $this->assertStringNotContainsString('this.say("The password', $this->flushSession()->get($url)->getContent(), 'and only then');
    }

    /** A phone showed it three times on a sign-up: a toast, and a line under the last field. */
    public function test_a_refusal_is_said_once_at_the_top_of_the_form_it_belongs_to(): void
    {
        $role = $this->createRole($this->createOwner());
        $tickets = $this->createEvent($role, ['tickets_enabled' => true, 'creator_role_id' => $role->id]);
        $this->createTicket($tickets, ['price' => 10, 'quantity' => 5]);
        $signUp = $this->createEvent($role, ['rsvp_enabled' => true, 'creator_role_id' => $role->id]);
        $toast = 'text: "Already on the list."';

        foreach ([[$tickets, 'tickets', 'id="ticket-selector"'], [$signUp, 'rsvp', 'id="rsvp-form"']] as [$event, $form, $mount]) {
            $url = $event->fresh()->getGuestUrl($role->subdomain).'?'.$form.'=true';
            $own = ['error' => 'Already on the list.', '_old_input' => ['event_id' => 'abc', 'name' => 'Sam']];

            $html = $this->flushSession()->withSession($own)->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString($toast, $html, $form);
            $this->assertSame(1, substr_count($html, 'role="alert" class="gk-note gk-note-bad mb-6">Already on the list.'), $form);
            $note = strpos($html, 'gk-note-bad mb-6">Already');
            $this->assertGreaterThan(strpos($html, $mount), $note, $form);
            $this->assertLessThan(strpos($html, 'name="name"'), $note, $form.': above the first field');

            // Somebody else's refusal (a cart's, a fan's video) leaves the form closed, so it is toasted.
            $html = $this->flushSession()->withSession(['error' => 'Already on the list.'])->get(strtok($url, '?'))->assertOk()->getContent();
            $this->assertStringContainsString($toast, $html, $form);
        }
    }

    public function test_the_bar_fits_the_embed_and_the_sign_up_form_hides_its_message_until_it_has_one(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->createEvent($role, ['tickets_enabled' => true, 'creator_role_id' => $role->id]);
        $this->createTicket($event, ['price' => 10, 'quantity' => 5]);

        // The embed's card lists the tickets and sends the buyer to the event's page for the form
        // (App\Support\EmbedEventView), so it has no bar of its own to fit any more.
        $embed = $this->get($event->fresh()->getGuestUrl($role->subdomain).'?embed=true&tickets=true')->assertOk()->getContent();
        $this->assertStringContainsString('class="ticket-embed-card ', $embed, 'fixture: this is the embed');
        $this->assertStringNotContainsString('id="ticket-selector"', $embed);
        $this->assertStringContainsString('data-embed-checkout="tickets"', $embed);

        // No other cloak rule reaches the sign-up form, and its message was on screen reading
        // its own template until Vue started.
        $signUp = $this->createEvent($role, ['rsvp_enabled' => true, 'creator_role_id' => $role->id]);
        $page = $this->get($signUp->fresh()->getGuestUrl($role->subdomain).'?rsvp=true')->assertOk()->getContent();
        $this->assertStringContainsString('id="rsvp-problem"', $page, 'fixture: the sign-up form is on the page');
        $this->assertStringContainsString('#rsvp-form [v-cloak] { display: none; }', $page);
        // Its script is a Vite module the page names on the request, its values one island (lane I).
        $this->assertContains('resources/js/pages/event-rsvp.js', app('request')->attributes->get('page_vite_entries', []));
        $this->assertStringContainsString('"waitlistUrl":'.json_encode(route('waitlist.join', ['subdomain' => $role->subdomain])), $page);
    }

    public function test_checkout_can_be_pressed_again_after_coming_back_with_the_back_button(): void
    {
        [$html] = $this->form();

        $this->assertMatchesRegularExpression("/addEventListener\('pageshow', \(event\) => \{\s*if \(event\.persisted\) \{ this\.isSubmitting = false; \}/", $html);
    }

    /**
     * A code typed and not applied was dropped by Checkout without a word, and the full price taken.
     */
    public function test_checkout_tries_a_code_that_was_typed_and_never_applied(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->createEvent($role, [
            'starts_at' => now()->addDays(7)->setTime(12, 0)->format('Y-m-d H:i:s'),
            'tickets_enabled' => true,
            'creator_role_id' => $role->id,
        ]);
        $this->createTicket($event, ['price' => 10, 'quantity' => 5]);
        $event->promoCodes()->create(['code' => 'LIGHTS20', 'type' => 'percentage', 'value' => 20, 'is_active' => true]);
        $html = $this->get($event->fresh()->getGuestUrl($role->subdomain).'?tickets=true')->assertOk()->getContent();

        $validate = substr($html, strpos($html, 'validateForm(e) {'));
        $validate = substr($validate, 0, strpos($validate, 'this.isSubmitting = true;'));
        $waits = strpos($validate, 'if (this.codesWait(e)) return;');
        $this->assertNotFalse($waits, 'the order waits for a typed code');
        $this->assertLessThan(strpos($validate, 'this.saveFormState();'), $waits, 'before it is on its way');
        $this->assertStringContainsString('e.target.requestSubmit()', $html, 'and goes on by itself once the code is in');

        // Enter in the box applies the code; it used to press Checkout.
        $this->assertMatchesRegularExpression('/id="promo-code-input"[^>]*@keydown\.enter\.prevent="applyPromoCode"/', $html);
        // Taken off, a code leaves the box too, or Checkout would put it straight back.
        $remove = substr($html, strpos($html, 'removePromoCode() {'), 200);
        $this->assertStringContainsString("this.promoCode = '';", $remove);
    }

    /**
     * A refused order came back without the answers to the event's questions and without its code:
     * the total went up again with nothing said. The answers start as an object, because a list
     * with named keys is saved for the way back as "[]", which then wiped what the server returned.
     */
    public function test_a_refused_order_keeps_its_answers_and_its_code(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->createEvent($role, [
            'starts_at' => now()->addDays(7)->setTime(12, 0)->format('Y-m-d H:i:s'),
            'tickets_enabled' => true,
            'creator_role_id' => $role->id,
            'custom_fields' => [
                'f1' => ['name' => 'Heard of us', 'type' => 'dropdown', 'options' => 'A friend, A poster', 'required' => false],
                'f2' => ['name' => 'Bands', 'type' => 'multiselect', 'options' => 'Tide, Ada, Low', 'required' => false],
            ],
        ]);
        $ticket = $this->createTicket($event, ['price' => 10, 'quantity' => 5]);
        $event->promoCodes()->create(['code' => 'LIGHTS20', 'type' => 'percentage', 'value' => 20, 'is_active' => true]);
        $url = $event->fresh()->getGuestUrl($role->subdomain).'?tickets=true';

        $html = $this->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('eventCustomValues: {},', $html);
        $this->assertStringContainsString("promoCode: '',", str_replace('"', "'", $html));
        // An unanswered dropdown says "Please select" rather than nothing.
        $this->assertStringContainsString("values[key] = values[key] ?? '';", $html);

        $html = $this->from($url)->followingRedirects()->post(route('event.checkout', ['subdomain' => $role->subdomain]), [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => Carbon::parse($event->starts_at)->format('Y-m-d'),
            'name' => str_repeat('M', 300),
            'email' => 'maya@guests.dev',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
            'event_custom_values' => ['f1' => 'A friend', 'f2' => 'Tide, Ada'],
            'promo_code' => 'LIGHTS20',
        ])->assertOk()->getContent();

        $this->assertStringContainsString('eventCustomValues: {"f1":"A friend","f2":"Tide, Ada"},', $html);
        $this->assertStringContainsString('promoCode: "LIGHTS20",', $html);

        // And a payment that was backed out of, which has no old input: the form's own copy.
        $save = substr($html, $at = strpos($html, 'saveFormState() {'), strpos($html, 'restoreFormState() {') - $at);
        foreach (['promoCode', 'giftCardCode', 'donationChoice', 'eventMultiselectValues', 'ticketMultiselectValues'] as $key) {
            $this->assertStringContainsString($key.':', $save, $key.' is kept for the way back');
        }
    }

    /** The sign-up form, the same two ways: its dropdowns stood empty, and a refusal lost the answers. */
    public function test_a_refused_sign_up_keeps_its_answers(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->createEvent($role, [
            'rsvp_enabled' => true,
            'creator_role_id' => $role->id,
            'custom_fields' => [
                'f1' => ['name' => 'Heard of us', 'type' => 'dropdown', 'options' => 'A friend, A poster', 'required' => false],
                'f2' => ['name' => 'Bands', 'type' => 'multiselect', 'options' => 'Tide, Ada, Low', 'required' => false],
            ],
        ]);
        $url = $event->fresh()->getGuestUrl($role->subdomain).'?rsvp=true';

        $this->assertStringContainsString('"eventCustomValues":{}', $this->get($url)->assertOk()->getContent());

        $html = $this->from($url)->followingRedirects()->post(route('event.rsvp', ['subdomain' => $role->subdomain]), [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => Carbon::parse($event->starts_at)->format('Y-m-d'),
            'name' => 'Maya',
            'email' => 'not an address',
            'event_custom_values' => ['f1' => 'A friend', 'f2' => 'Tide, Ada'],
        ])->assertOk()->getContent();
        $this->assertStringContainsString('"eventCustomValues":{"f1":"A friend","f2":"Tide, Ada"}', $html);

        // The form takes them from there, and a form that was saved for the way back adds to them.
        $module = file_get_contents(resource_path('js/pages/event-rsvp.js'));
        $this->assertStringContainsString("const sent = String(this.eventCustomValues[key] ?? '');", $module);
        $this->assertStringContainsString("sent.split(',')", $module);
        $this->assertStringContainsString('Object.assign(this.eventCustomValues, state.eventCustomValues);', $module);
        $this->assertStringContainsString('Object.assign(this.eventMultiselectValues, state.eventMultiselectValues);', $module);
    }
}
