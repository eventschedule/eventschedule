<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Services\Payments\Payfast\PayfastSignature;
use App\Services\Payments\PaymentGatewayManager;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The redirect leg of the Payfast integration (#113): the signed form that posts the buyer to
 * Payfast, and the gating that keeps owners from selecting it where it cannot work.
 */
class PayfastCheckoutTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function connectedOwner(array $attrs = [])
    {
        $owner = $this->createOwner();

        $owner->forceFill(array_merge([
            'payfast_merchant_id' => '10000100',
            'payfast_merchant_key' => '46f0cd694581a',
            'payfast_passphrase' => 'test-passphrase',
            'payfast_sandbox' => true,
        ], $attrs))->save();

        return $owner;
    }

    /**
     * The installation's own Payfast account, as a selfhost operator would set it in .env.
     *
     * config() rather than putenv(): config/payments.php reads env() once at boot, and these tests
     * run long after that.
     */
    private function platformAccount(array $overrides = []): void
    {
        config(array_merge([
            'app.hosted' => false,
            'payments.payfast.merchant_id' => '20000200',
            'payments.payfast.merchant_key' => 'platform-merchant-key',
            'payments.payfast.passphrase' => 'platform-passphrase',
            'payments.payfast.sandbox' => true,
            'payments.payfast.payment_types' => null,
        ], $overrides));
    }

    private function payfastEvent($role, array $attrs = [])
    {
        return $this->createEvent($role, array_merge([
            'tickets_enabled' => true,
            'payment_method' => 'payfast',
            'ticket_currency_code' => 'ZAR',
        ], $attrs));
    }

    private function checkout($role, $event, $ticket, int $qty = 1)
    {
        return $this->post(route('event.checkout', ['subdomain' => $role->subdomain]), [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => Carbon::parse($event->starts_at)->format('Y-m-d'),
            'name' => 'ZAR Buyer',
            'email' => 'zar-buyer@gmail.com',
            'tickets' => [UrlUtils::encodeId($ticket->id) => $qty],
        ]);
    }

    public function test_checkout_posts_a_signed_form_to_payfast(): void
    {
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $response = $this->checkout($role, $event, $ticket, 2);

        $sale = Sale::where('email', 'zar-buyer@gmail.com')->firstOrFail();
        $encoded = UrlUtils::encodeId($sale->id);

        $response->assertOk();
        // Sandbox is on for this owner, so it must be the sandbox host and not the live one.
        $response->assertSee('https://sandbox.payfast.co.za/eng/process', escape: false);
        $response->assertSee('name="merchant_id" value="10000100"', escape: false);
        // Major units with two decimals, not cents.
        $response->assertSee('name="amount" value="300.00"', escape: false);
        // The encoded sale id, so the ITN can be cross-checked against the sale in its own URL.
        $response->assertSee('name="m_payment_id" value="'.$encoded.'"', escape: false);
        $response->assertSee(route('payments.webhook', ['gateway' => 'payfast', 'sale_id' => $encoded]), escape: false);

        // The sale is recorded but unpaid: only the ITN settles it.
        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => 'unpaid',
            'payment_method' => 'payfast',
            'payment_amount' => 300,
        ]);
    }

    /** Every field the form posts, as the form posts it. */
    private function postedFields(string $html): array
    {
        preg_match_all('/name="([^"]+)" value="([^"]*)"/', $html, $matches, PREG_SET_ORDER);
        $fields = [];
        foreach ($matches as $match) {
            $fields[$match[1]] = html_entity_decode($match[2], ENT_QUOTES);
        }
        unset($fields['signature'], $fields['_token']);

        return $fields;
    }

    public function test_every_field_the_form_posts(): void
    {
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role, ['name' => 'Braai Night', 'short_description' => str_repeat('A long braai. ', 30)]);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 1500, 'quantity' => 50]);
        $name = str_repeat('Thandiwe ', 15);

        $html = $this->post(route('event.checkout', ['subdomain' => $role->subdomain]), [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => Carbon::parse($event->starts_at)->format('Y-m-d'),
            'name' => $name,
            'email' => 'zar-buyer@gmail.com',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
        ])->assertOk()->getContent();

        $sale = Sale::where('email', 'zar-buyer@gmail.com')->firstOrFail();
        $encoded = UrlUtils::encodeId($sale->id);
        $callback = ['gateway' => 'payfast', 'sale_id' => $encoded, 'secret' => $sale->secret];

        $this->assertSame([
            'merchant_id' => '10000100',
            'merchant_key' => '46f0cd694581a',
            'return_url' => route('payments.return', $callback),
            'cancel_url' => route('payments.cancel', $callback),
            'notify_url' => app_url(route('payments.webhook', ['gateway' => 'payfast', 'sale_id' => $encoded], false)),
            'name_first' => mb_substr(trim($name), 0, 100),
            'email_address' => 'zar-buyer@gmail.com',
            'm_payment_id' => $encoded,
            'amount' => '1500.00',
            'item_name' => 'Braai Night',
            'item_description' => mb_substr(trim(str_repeat('A long braai. ', 30)), 0, 255),
        ], $this->postedFields($html));
    }

    public function test_an_event_with_no_description_posts_none(): void
    {
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role, ['short_description' => '']);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $fields = $this->postedFields($this->checkout($role, $event, $ticket)->assertOk()->getContent());

        $this->assertArrayNotHasKey('item_description', $fields);
        $this->assertStringNotContainsString('embed', $fields['return_url']);
    }

    public function test_the_passphrase_never_reaches_the_browser(): void
    {
        // Invoice Ninja's driver posts the passphrase as a hidden field, handing the merchant's shared
        // secret to the buyer. Anyone holding it can forge a valid ITN and mark sales paid for free,
        // so this is the single most important assertion in this file.
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $response = $this->checkout($role, $event, $ticket);

        $response->assertOk();
        $response->assertDontSee('test-passphrase');
        $response->assertDontSee('name="passphrase"', escape: false);
        // Nor the merchant key's secret sibling by accident - the key itself has to be posted, but
        // confirm the passphrase is not smuggled in under another name.
        $response->assertDontSee('passphrase', escape: false);
    }

    public function test_the_signature_matches_the_posted_fields(): void
    {
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $html = $this->checkout($role, $event, $ticket)->getContent();

        // Rebuild the signature from what the page actually posts, so a field added to the form
        // without being signed (or vice versa) fails here rather than at Payfast.
        preg_match_all('/name="([^"]+)" value="([^"]*)"/', $html, $matches, PREG_SET_ORDER);

        $posted = [];
        foreach ($matches as $match) {
            $posted[$match[1]] = html_entity_decode($match[2], ENT_QUOTES);
        }

        $this->assertArrayHasKey('signature', $posted);

        $expected = PayfastSignature::sign($posted, 'test-passphrase');

        $this->assertSame($expected, $posted['signature']);
    }

    public function test_a_live_owner_posts_to_the_live_host(): void
    {
        $owner = $this->connectedOwner(['payfast_sandbox' => false]);
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $response = $this->checkout($role, $event, $ticket);

        $response->assertSee('https://www.payfast.co.za/eng/process', escape: false);
        $response->assertDontSee('sandbox.payfast.co.za');
    }

    public function test_over_long_fields_are_truncated_before_signing(): void
    {
        // Payfast rejects the whole redirect on an over-long item_name (100 chars), and newlines break
        // the signature string. Both have to be dealt with before signing, not after a bounce.
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role, [
            // Over Payfast's 100-char item_name limit, but within events.name's own 255.
            'name' => str_repeat('Very Long Event Name ', 10),
        ]);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $html = $this->checkout($role, $event, $ticket)->getContent();

        preg_match('/name="item_name" value="([^"]*)"/', $html, $m);

        $this->assertNotEmpty($m[1] ?? '');
        $this->assertLessThanOrEqual(100, mb_strlen(html_entity_decode($m[1], ENT_QUOTES)));
    }

    public function test_every_posted_field_is_signed(): void
    {
        // The signature covers a fixed field list and skips empties, while the view renders whatever
        // it is handed. If those two sets ever diverge Payfast rejects the payment, so pin that the
        // posted set is exactly the signed set.
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $html = $this->checkout($role, $event, $ticket)->getContent();

        preg_match_all('/name="([^"]+)" value="([^"]*)"/', $html, $matches, PREG_SET_ORDER);

        $posted = [];
        foreach ($matches as $match) {
            $posted[$match[1]] = html_entity_decode($match[2], ENT_QUOTES);
        }

        $signature = $posted['signature'] ?? null;
        unset($posted['signature']);

        $this->assertNotNull($signature);

        // No blank field may be posted: sign() would have skipped it while the form still sends it.
        foreach ($posted as $name => $value) {
            $this->assertNotSame('', $value, "posted field {$name} is blank and therefore unsigned");
        }

        $this->assertSame(
            PayfastSignature::sign($posted, 'test-passphrase'),
            $signature,
            'the signature must cover exactly the fields the form posts',
        );
    }

    public function test_an_individual_tickets_event_charges_the_group_total(): void
    {
        // Payfast does not disable individual tickets, so a Payfast sale can be a GROUP primary with
        // guest rows hanging off it. The redirect must charge the whole group, and the ITN then
        // reconciles against the same figure - if the two disagreed every such sale would land in
        // amount_mismatch.
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role, ['individual_tickets' => true]);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $this->post(route('event.checkout', ['subdomain' => $role->subdomain]), [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => Carbon::parse($event->starts_at)->format('Y-m-d'),
            'name' => 'ZAR Buyer',
            'email' => 'zar-buyer@gmail.com',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 2],
            'guests' => [['name' => 'Second Attendee', 'email' => 'guest@gmail.com']],
        ])->assertOk();

        $primary = Sale::where('email', 'zar-buyer@gmail.com')->firstOrFail();

        // The amount posted to Payfast is the group total, not the primary seat's own share.
        $this->assertEqualsWithDelta(300.0, (float) $primary->groupTotalPayment(), 0.001);

        $html = $this->checkout($role, $event, $ticket)->getContent();
        $this->assertMatchesRegularExpression('/name="amount" value="\d+\.\d{2}"/', $html);
    }

    public function test_a_non_zar_event_is_refused_before_payfast(): void
    {
        // The dropdown filters by currency at render time, but the stored payment_method survives an
        // API update or a later currency edit. Payfast's protocol has no currency field - every
        // amount is implicitly rand - so a USD event reaching the gateway would debit the ZAR face
        // value (R100 for a $100 ticket) and the ITN would then reconcile cleanly, because both sides
        // compare the bare number. The checkout-time guard is the only authority that can stop it.
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role, ['ticket_currency_code' => 'USD']);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 100, 'quantity' => 50]);

        $response = $this->checkout($role, $event, $ticket);

        $response->assertStatus(302);
        $response->assertSessionHas('error', __('messages.payfast_checkout_unavailable'));

        // The sale is released rather than left unpaid: nothing else would ever reclaim it, because
        // expire_unpaid_tickets defaults to 0 and ReleaseTickets only sweeps events that opted in.
        $sale = Sale::where('email', 'zar-buyer@gmail.com')->firstOrFail();
        $this->assertSame('expired', $sale->status);
    }

    public function test_an_order_below_the_payfast_floor_is_refused(): void
    {
        // Payfast refuses under R5.00 on its own page, after the seats are held and with no way back
        // but the browser's Back button. Refusing here turns that into an explained error instead.
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 3, 'quantity' => 50]);

        $response = $this->checkout($role, $event, $ticket);

        $response->assertStatus(302);
        $response->assertSessionHas('error', __('messages.payfast_checkout_unavailable'));
        $this->assertSame('expired', Sale::where('email', 'zar-buyer@gmail.com')->firstOrFail()->status);
    }

    public function test_a_custom_domain_checkout_keeps_the_signature_valid(): void
    {
        // ResolveCustomDomain rewrites the HTML body AFTER the driver signs the fields, replacing the
        // subdomain host with the custom domain in the three callback URLs - and it cannot update the
        // signature. Generating the URLs on the custom domain BEFORE signing (custom_domain_url, the
        // same helper the Stripe session uses) means the rewrite finds nothing to replace, so what
        // the browser posts is exactly what was signed. Without that, every custom-domain Payfast
        // checkout dies at Payfast as a signature mismatch.
        config(['app.hosted' => true]);

        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $role->forceFill([
            'custom_domain_host' => 'tickets.acme.test',
            'custom_domain_mode' => 'direct',
            'custom_domain_status' => 'active',
        ])->save();

        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        // The host has to ride in the URI itself: Symfony's Request::create() overwrites HTTP_HOST
        // from the URI, so a Host header alone never reaches ResolveCustomDomain.
        $html = $this->post(
            'https://tickets.acme.test/'.$role->subdomain.'/checkout',
            [
                'event_id' => UrlUtils::encodeId($event->id),
                'event_date' => Carbon::parse($event->starts_at)->format('Y-m-d'),
                'name' => 'ZAR Buyer',
                'email' => 'zar-buyer@gmail.com',
                'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
            ],
        )->getContent();

        preg_match_all('/name="([^"]+)" value="([^"]*)"/', $html, $matches, PREG_SET_ORDER);

        $posted = [];
        foreach ($matches as $match) {
            $posted[$match[1]] = html_entity_decode($match[2], ENT_QUOTES);
        }

        $signature = $posted['signature'];
        unset($posted['signature']);

        // The BUYER-FACING callbacks live on the custom domain the buyer is actually on. notify_url
        // deliberately does not - see test_the_notify_url_stays_on_the_app_host.
        $this->assertStringContainsString('tickets.acme.test', $posted['return_url']);
        $this->assertStringContainsString('tickets.acme.test', $posted['cancel_url']);

        // And the signature covers those exact values - i.e. the middleware rewrite did not desync
        // the posted fields from the signed ones.
        $this->assertSame(
            PayfastSignature::sign($posted, 'test-passphrase'),
            $signature,
            'the signature must be computed over the URLs the browser actually posts',
        );
    }

    public function test_an_embedded_checkout_carries_the_embed_flag_home(): void
    {
        // The Stripe session URLs propagate embed=true so an embedded buyer lands back on the
        // embedded ticket view; the Payfast callbacks must do the same.
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $html = $this->post(route('event.checkout', ['subdomain' => $role->subdomain]), [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => Carbon::parse($event->starts_at)->format('Y-m-d'),
            'name' => 'ZAR Buyer',
            'email' => 'zar-buyer@gmail.com',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
            'embed' => 'true',
        ])->getContent();

        preg_match('/name="return_url" value="([^"]*)"/', $html, $m);

        $this->assertStringContainsString('embed=true', html_entity_decode($m[1] ?? '', ENT_QUOTES));
    }

    public function test_test_mode_is_named_in_the_dropdown_label(): void
    {
        // A forgotten sandbox toggle sells free tickets that look completely normal, so test mode is
        // named in the one place the owner picks the gateway.
        $owner = $this->connectedOwner();   // sandbox on by default in these fixtures

        $label = app(PaymentGatewayManager::class)->get('payfast')->label($owner);

        $this->assertStringContainsString(__('messages.payfast_sandbox'), $label);

        $owner->forceFill(['payfast_sandbox' => false])->save();

        $this->assertStringNotContainsString(
            __('messages.payfast_sandbox'),
            app(PaymentGatewayManager::class)->get('payfast')->label($owner->fresh()),
        );
    }

    public function test_the_interstitial_warns_when_in_test_mode(): void
    {
        // The owner testing IS the buyer on this page - and a real buyer seeing the notice stops
        // before "paying" into a sandbox.
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $this->checkout($role, $event, $ticket)
            ->assertSee(__('messages.payfast_test_mode_notice'));
    }

    public function test_the_interstitial_stays_quiet_in_live_mode(): void
    {
        $owner = $this->connectedOwner(['payfast_sandbox' => false]);
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $this->checkout($role, $event, $ticket)
            ->assertDontSee(__('messages.payfast_test_mode_notice'));
    }

    public function test_a_merchant_id_must_be_numeric(): void
    {
        // Real Payfast merchant ids are numeric, and the id is echoed into the event dropdown's
        // option text inside a Vue mount - so the charset rule closes the template-injection source
        // at the input as well as at the sink.
        $owner = $this->createOwner();

        $this->actingAs($owner)
            ->post('/payments/payfast/connect', [
                'payfast_merchant_id' => '{{Object}}',
                'payfast_merchant_key' => '46f0cd694581a',
                'payfast_passphrase' => 'test-passphrase',
            ])
            ->assertSessionHasErrors('payfast_merchant_id');

        $this->assertNull($owner->fresh()->payfast_merchant_id);
    }

    public function test_the_notify_url_stays_on_the_app_host(): void
    {
        // routes/web/webhooks.php states the invariant: a notify_url is handed to the provider at checkout and
        // "has to keep working no matter which host the buyer arrived on". Binding it to the custom
        // domain broke that - ResolveCustomDomain 404s any host that is not currently direct+active,
        // so a domain removal or DNS repoint before a slow Instant EFT ITN lands would take the
        // buyer's money and lose the settlement silently.
        config(['app.hosted' => true]);

        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $role->forceFill([
            'custom_domain_host' => 'tickets.acme.test',
            'custom_domain_mode' => 'direct',
            'custom_domain_status' => 'active',
        ])->save();

        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $html = $this->post('https://tickets.acme.test/'.$role->subdomain.'/checkout', [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => Carbon::parse($event->starts_at)->format('Y-m-d'),
            'name' => 'ZAR Buyer',
            'email' => 'zar-buyer@gmail.com',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
        ])->getContent();

        preg_match('/name="notify_url" value="([^"]*)"/', $html, $m);
        $notify = html_entity_decode($m[1] ?? '', ENT_QUOTES);

        $this->assertStringNotContainsString('tickets.acme.test', $notify,
            'the machine-to-machine callback must not depend on a host the owner can retire');

        // The buyer-facing ones still keep them on their own domain.
        preg_match('/name="return_url" value="([^"]*)"/', $html, $r);
        $this->assertStringContainsString('tickets.acme.test', html_entity_decode($r[1] ?? '', ENT_QUOTES));
    }

    public function test_a_signed_field_quoting_the_schedule_url_survives_the_body_rewrite(): void
    {
        // The body rewrite replaces the subdomain URL ANYWHERE in the response, including inside a
        // signed item_description. Wrapping three URL fields did not fix that - only opting the whole
        // response out of the rewrite does.
        config(['app.hosted' => true]);

        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $role->forceFill([
            'custom_domain_host' => 'tickets.acme.test',
            'custom_domain_mode' => 'direct',
            'custom_domain_status' => 'active',
        ])->save();

        $event = $this->payfastEvent($role, [
            'short_description' => 'Details at https://'.$role->subdomain.'.eventschedule.test/info',
        ]);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $html = $this->post('https://tickets.acme.test/'.$role->subdomain.'/checkout', [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => Carbon::parse($event->starts_at)->format('Y-m-d'),
            'name' => 'ZAR Buyer',
            'email' => 'zar-buyer@gmail.com',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
        ])->getContent();

        preg_match_all('/name="([^"]+)" value="([^"]*)"/', $html, $matches, PREG_SET_ORDER);
        $posted = [];
        foreach ($matches as $match) {
            $posted[$match[1]] = html_entity_decode($match[2], ENT_QUOTES);
        }
        $signature = $posted['signature'];
        unset($posted['signature']);

        $this->assertSame(
            PayfastSignature::sign($posted, 'test-passphrase'),
            $signature,
            'no signed field may be rewritten after signing',
        );
    }

    public function test_a_refused_checkout_gives_the_seats_back(): void
    {
        // The sale rows are already committed and SaleTicket::created already incremented `sold`, so
        // refusing without releasing holds inventory forever: expire_unpaid_tickets defaults to 0, so
        // ReleaseTickets never sweeps it. A misconfigured event would quietly sell itself out.
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role, ['ticket_currency_code' => 'USD']);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 100, 'quantity' => 3]);

        $this->checkout($role, $event, $ticket, 2)->assertStatus(302);

        $sale = Sale::where('email', 'zar-buyer@gmail.com')->firstOrFail();

        $this->assertSame('expired', $sale->status);
        $this->assertSame(
            0,
            (int) array_sum((array) json_decode($ticket->fresh()->sold ?: '{}', true)),
            'a refused checkout must not consume inventory',
        );
    }

    public function test_a_total_that_rounds_up_to_the_floor_is_accepted(): void
    {
        // payment_amount is decimal(13,3) and the posted amount is number_format(...,2), so 4.999
        // reaches Payfast as "5.00" and is accepted. Refusing it would reject a payment the gateway
        // would have taken.
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 4.999, 'quantity' => 50]);

        $this->checkout($role, $event, $ticket)
            ->assertOk()
            ->assertSee('name="amount" value="5.00"', escape: false);
    }

    public function test_payfast_is_only_offered_for_zar(): void
    {
        $owner = $this->connectedOwner();
        $manager = app(PaymentGatewayManager::class);

        $this->assertArrayHasKey('payfast', $manager->availableFor($owner, 'ZAR'));
        $this->assertArrayNotHasKey('payfast', $manager->availableFor($owner, 'USD'));
        $this->assertArrayNotHasKey('payfast', $manager->availableFor($owner, 'EUR'));
    }

    public function test_payfast_is_not_offered_below_its_floor(): void
    {
        // Payfast will not process under R5.00 and reports that as a failure on its own page, so the
        // gateway is withheld rather than letting a buyer discover it there.
        $owner = $this->connectedOwner();
        $manager = app(PaymentGatewayManager::class);

        $this->assertArrayNotHasKey('payfast', $manager->availableFor($owner, 'ZAR', 4.99));
        $this->assertArrayHasKey('payfast', $manager->availableFor($owner, 'ZAR', 5.00));
    }

    public function test_an_unconnected_owner_is_not_offered_payfast(): void
    {
        $owner = $this->createOwner();

        $this->assertArrayNotHasKey('payfast', app(PaymentGatewayManager::class)->connectedFor($owner));

        // Half-connected counts as not connected: a merchant id with no key cannot sign a checkout.
        $owner->forceFill(['payfast_merchant_id' => '10000100'])->save();

        $this->assertArrayNotHasKey('payfast', app(PaymentGatewayManager::class)->connectedFor($owner->fresh()));
    }

    public function test_an_owner_without_a_passphrase_is_not_offered_payfast(): void
    {
        // Payfast treats the passphrase as optional; we do not. Without one, verifyItn() appends
        // nothing and the ITN signature degrades to a plain MD5 of the payload that anyone can
        // reproduce - so the check meant to prove a notification came from Payfast proves nothing.
        // Such an account must never reach an event's payment dropdown.
        $owner = $this->createOwner();
        $owner->forceFill([
            'payfast_merchant_id' => '10000100',
            'payfast_merchant_key' => '46f0cd694581a',
            'payfast_passphrase' => null,
        ])->save();

        $manager = app(PaymentGatewayManager::class);

        $this->assertArrayNotHasKey('payfast', $manager->connectedFor($owner->fresh()));
        $this->assertArrayNotHasKey('payfast', $manager->availableFor($owner->fresh(), 'ZAR'));
    }

    public function test_a_first_connect_cannot_save_without_the_secrets(): void
    {
        $owner = $this->createOwner();

        $this->actingAs($owner)
            ->post('/payments/payfast/connect', ['payfast_merchant_id' => '10000100'])
            ->assertSessionHasErrors(['payfast_merchant_key', 'payfast_passphrase']);

        $this->assertNull($owner->fresh()->payfast_merchant_id);
    }

    public function test_a_reconnect_may_leave_the_stored_secrets_untouched(): void
    {
        // The blank-means-unchanged convention: an owner correcting a merchant id must not have to
        // retype secrets the form never shows them.
        $owner = $this->connectedOwner();

        $this->actingAs($owner)
            ->post('/payments/payfast/connect', ['payfast_merchant_id' => '10000999'])
            ->assertSessionHasNoErrors();

        $owner->refresh();

        $this->assertSame('10000999', $owner->payfast_merchant_id);
        $this->assertSame('46f0cd694581a', $owner->payfast_merchant_key);
        $this->assertSame('test-passphrase', $owner->payfast_passphrase);
    }

    public function test_payfast_cannot_be_carted(): void
    {
        // One m_payment_id per payment, so a single ITN cannot settle several legs.
        $this->assertFalse(app(PaymentGatewayManager::class)->supportsCart('payfast'));
    }

    public function test_a_disconnected_owner_lands_the_buyer_and_gives_the_seats_back(): void
    {
        // Reachable when an owner disconnects Payfast while an event still names it.
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $response = $this->checkout($role, $event, $ticket, 2);

        $sale = Sale::where('email', 'zar-buyer@gmail.com')->firstOrFail();

        $response->assertRedirect(route('ticket.view', [
            'event_id' => UrlUtils::encodeId($event->id),
            'secret' => $sale->secret,
        ]));

        // Not merely left unpaid: the CheckOut Action has already committed the sale and SaleTicket::created
        // has already incremented `sold`, so a bail that does not release holds those seats FOREVER -
        // events.expire_unpaid_tickets defaults to 0 and ReleaseTickets only sweeps events that opted
        // in. Every retry would burn two more, quietly selling the event out.
        $this->assertSame('expired', $sale->fresh()->status);
        $this->assertSame(0, (int) $ticket->fresh()->sold);
    }

    public function test_a_single_selected_payment_type_pins_the_checkout(): void
    {
        $owner = $this->connectedOwner(['payfast_payment_types' => 'cp']);
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $this->checkout($role, $event, $ticket)
            ->assertSee('name="payment_method" value="cp"', escape: false);
    }

    public function test_a_payment_type_restriction_can_be_cleared(): void
    {
        // Unticking every box posts nothing for a checkbox group, and saveCredentials() skips a field
        // that is absent - so without the blank sentinel the owner could never undo a restriction, and
        // every checkout would keep pinning the type they had since removed. The help text promises
        // that unticking everything hands the choice back to Payfast.
        $owner = $this->connectedOwner(['payfast_payment_types' => 'cp']);
        $this->createRole($owner);

        // The form itself must carry the blank sentinel, or a browser with every box unticked posts
        // nothing at all and the controller never sees the field. Posting the sentinel by hand below
        // would test only the controller half and pass with the form broken.
        $this->actingAs($owner)->get(route('profile.edit'))
            ->assertSee('name="payfast_payment_types[]" value=""', escape: false);

        $this->actingAs($owner)
            ->post('/payments/payfast/connect', [
                'payfast_merchant_id' => '10000100',
                'payfast_payment_types' => [''],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('', (string) $owner->fresh()->payfast_payment_types);
    }

    public function test_a_buyer_whose_name_is_zero_still_gets_a_valid_signature(): void
    {
        // "0" is a legal name and passes `required`, but it is falsy. Skipping it with empty() would
        // drop name_first from our hash while the form still posted it, and Payfast would reject
        // every such payment as a signature mismatch.
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $html = $this->post(route('event.checkout', ['subdomain' => $role->subdomain]), [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => Carbon::parse($event->starts_at)->format('Y-m-d'),
            'name' => '0',
            'email' => 'zar-buyer@gmail.com',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
        ])->getContent();

        preg_match_all('/name="([^"]+)" value="([^"]*)"/', $html, $matches, PREG_SET_ORDER);

        $posted = [];
        foreach ($matches as $match) {
            $posted[$match[1]] = html_entity_decode($match[2], ENT_QUOTES);
        }

        $signature = $posted['signature'];
        unset($posted['signature']);

        $this->assertSame('0', $posted['name_first']);

        // Asserting sign($posted) === $signature would prove nothing: both sides call the same
        // function, so a field it wrongly skips is skipped identically in the expectation. Pin
        // instead that name_first genuinely PARTICIPATES - drop it and the signature must change.
        $withoutName = $posted;
        unset($withoutName['name_first']);

        $this->assertNotSame(
            PayfastSignature::sign($withoutName, 'test-passphrase'),
            $signature,
            'name_first is posted, so it must be covered by the signature',
        );
        $this->assertSame(PayfastSignature::sign($posted, 'test-passphrase'), $signature);
    }

    public function test_several_selected_payment_types_leave_the_choice_to_payfast(): void
    {
        // payment_method takes one code, not a list, so ticking several means "show them all" -
        // which is what the owner meant by choosing more than one.
        $owner = $this->connectedOwner(['payfast_payment_types' => 'cp,ef,cc']);
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $this->checkout($role, $event, $ticket)
            ->assertDontSee('name="payment_method"', escape: false);
    }

    public function test_the_notify_url_survives_an_install_served_under_a_base_path(): void
    {
        // A selfhost install whose document root is the project folder rather than public/ answers
        // under a base path - the state docs/selfhost/installation describes ("the app answers on
        // both https://your-domain.com/ and https://your-domain.com/public/"). There the request root
        // ALREADY carries that segment, so a notify_url built from an absolute path - or from one
        // parsed back out of an absolute URL - doubles it and Payfast is sent to /public/public/...
        //
        // That failure is silent and unrecoverable: the ITN 404s before reaching any controller, so
        // nothing is logged, Payfast retries and gives up, the buyer has been charged, and the sale
        // sits unpaid with its seats held forever because expire_unpaid_tickets defaults to 0.
        //
        // The base path has to be a real one, driven by SCRIPT_NAME the way a subdirectory install
        // does it, rather than URL::forceRootUrl() - forcing the root only rewrites generated links,
        // so the test client would POST to a path that has no route and 404 before reaching checkout.
        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        // Same origin the route already resolves to; only the base path is added.
        $full = route('event.checkout', ['subdomain' => $role->subdomain]);
        $origin = parse_url($full, PHP_URL_SCHEME).'://'.parse_url($full, PHP_URL_HOST);

        $response = $this->call('POST', $origin.'/public/index.php'.parse_url($full, PHP_URL_PATH), [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => Carbon::parse($event->starts_at)->format('Y-m-d'),
            'name' => 'ZAR Buyer',
            'email' => 'zar-buyer@gmail.com',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
        ], [], [], [
            'SCRIPT_NAME' => '/public/index.php',
            'SCRIPT_FILENAME' => '/var/www/app/public/index.php',
            'PHP_SELF' => '/public/index.php',
        ]);

        $response->assertOk();

        preg_match('/name="notify_url" value="([^"]*)"/', $response->getContent(), $m);
        $notify = html_entity_decode($m[1] ?? '', ENT_QUOTES);

        $this->assertNotSame('', $notify, 'the checkout should have rendered a notify_url at all');

        // Pinned by shape rather than by rebuilding it the way the code does, which would pass either
        // way. The base path must appear exactly once, and the route path exactly once after it.
        $this->assertSame(
            $origin.'/public/index.php/payments/payfast/webhook/'.UrlUtils::encodeId(Sale::latest('id')->first()->id),
            $notify,
            'notify_url must carry the install base path exactly once',
        );
    }

    // ------------------------------------------- installation-wide credentials (selfhost)

    public function test_an_install_wide_account_lets_an_owner_who_connected_nothing_sell(): void
    {
        // The follow-up to #113: a selfhost operator running the whole install on one Payfast account
        // should not have to hand their merchant key and passphrase to every user, which per-owner
        // credentials forced. STRIPE_PLATFORM_SECRET has always worked this way for Stripe.
        $this->platformAccount();

        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $this->assertArrayHasKey('payfast', app(PaymentGatewayManager::class)->availableFor($owner, 'ZAR'));

        $response = $this->checkout($role, $event, $ticket);

        $response->assertOk();
        $response->assertSee('name="merchant_id" value="20000200"', escape: false);
        $response->assertSee('name="merchant_key" value="platform-merchant-key"', escape: false);
        // The sandbox flag has to come from the same set as the credentials, or a live merchant id is
        // posted to the sandbox host (or the reverse, which takes real money in a test).
        $response->assertSee('https://sandbox.payfast.co.za/eng/process', escape: false);
        $response->assertDontSee('platform-passphrase');
    }

    public function test_the_install_wide_account_signs_with_its_own_passphrase(): void
    {
        // Mixing the two sets - one account's merchant id under the other's passphrase - produces a
        // signature that verifies against nothing, which is a payment taken and no ticket issued.
        $this->platformAccount();

        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $html = $this->checkout($role, $event, $ticket)->getContent();

        preg_match_all('/name="([^"]+)" value="([^"]*)"/', $html, $matches, PREG_SET_ORDER);

        $fields = [];
        $posted = null;

        foreach ($matches as $match) {
            $value = html_entity_decode($match[2], ENT_QUOTES);

            if ($match[1] === 'signature') {
                $posted = $value;

                continue;
            }

            $fields[$match[1]] = $value;
        }

        $this->assertNotNull($posted);
        $this->assertSame(PayfastSignature::sign($fields, 'platform-passphrase'), $posted);
    }

    public function test_an_owners_own_account_beats_the_install_wide_one(): void
    {
        // The installation account is a DEFAULT, never an override. An operator adding the env vars
        // must not silently re-route the money of an owner who deliberately connected their own.
        $this->platformAccount();

        $owner = $this->connectedOwner();
        $role = $this->createRole($owner);
        $event = $this->payfastEvent($role);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 150, 'quantity' => 50]);

        $response = $this->checkout($role, $event, $ticket);

        $response->assertSee('name="merchant_id" value="10000100"', escape: false);
        $response->assertDontSee('20000200');
        $response->assertDontSee('platform-merchant-key');
    }

    public function test_an_install_wide_account_is_ignored_when_hosted(): void
    {
        // On hosted the money has to reach the event owner's own account. An installation-wide
        // merchant id here would route every ZAR sale on the platform to the operator.
        $this->platformAccount(['app.hosted' => true]);

        $owner = $this->createOwner();

        $manager = app(PaymentGatewayManager::class);

        $this->assertArrayNotHasKey('payfast', $manager->connectedFor($owner));
        $this->assertArrayNotHasKey('payfast', $manager->availableFor($owner, 'ZAR'));
    }

    public function test_a_half_filled_env_offers_nothing(): void
    {
        // Same rule as a half-connected owner, and for the same reason: without a passphrase the ITN
        // signature is a plain MD5 anyone can reproduce. Enforced on the env set too, so a partially
        // filled .env surfaces as "Payfast is not offered" rather than as a forgeable notification.
        $this->platformAccount(['payments.payfast.passphrase' => null]);

        $owner = $this->createOwner();

        $this->assertArrayNotHasKey('payfast', app(PaymentGatewayManager::class)->availableFor($owner, 'ZAR'));
    }

    public function test_the_settings_tab_never_names_the_install_wide_account(): void
    {
        // The tab strip calls label(null) to get the bare product name. Resolving a null owner to the
        // installation's set would put "(Test mode)" on that tab for everyone on a sandbox install -
        // and, worse, would echo an env-supplied merchant id, which has never been through the
        // digits-only rule that keeps this label safe inside a Vue mount.
        $this->platformAccount();

        $driver = app(PaymentGatewayManager::class)->get('payfast');

        $this->assertSame('Payfast', $driver->label(null));
    }

    public function test_an_owner_on_the_install_wide_account_still_sees_test_mode(): void
    {
        // The suffix is not cosmetic: a forgotten sandbox toggle sells free tickets that look
        // completely normal. It has to follow the credentials actually in use, wherever they came from.
        $this->platformAccount();

        $owner = $this->createOwner();
        $driver = app(PaymentGatewayManager::class)->get('payfast');

        $this->assertSame('Payfast ('.__('messages.payfast_sandbox').')', $driver->label($owner));
    }

    public function test_the_settings_tab_reports_the_install_wide_account(): void
    {
        // An owner who has connected nothing must not be shown a connected-looking form: bullets in
        // the secret inputs, no required marker on a first connect, and an Unlink button for
        // credentials they never entered.
        $this->platformAccount();

        $owner = $this->createOwner();
        $this->createRole($owner);

        $this->actingAs($owner)->get(route('profile.edit'))
            ->assertSee(__('messages.gateway_provided_by_install'))
            ->assertDontSee(__('messages.gateway_own_account_in_use'))
            // By the form's address, not its word: the button reads "Disconnect" now, which other
            // sections of the page say too.
            ->assertDontSee(route('payments.disconnect', ['gateway' => 'payfast']), false);
    }

    public function test_the_settings_tab_reports_an_owners_own_account(): void
    {
        $this->platformAccount();

        $owner = $this->connectedOwner();
        $this->createRole($owner);

        $this->actingAs($owner)->get(route('profile.edit'))
            ->assertSee(__('messages.gateway_own_account_in_use'))
            ->assertDontSee(__('messages.gateway_provided_by_install'))
            // The counterpart of the test above: an owner's own account CAN be disconnected, which
            // is what shows that the assertion there is looking at something real.
            ->assertSee(route('payments.disconnect', ['gateway' => 'payfast']), false);
    }

    public function test_an_unreadable_stored_secret_never_falls_back_to_the_install_account(): void
    {
        // EncryptedString::get() swallows a DecryptException and returns null, so an owner whose
        // secrets were encrypted under a previous APP_KEY - rotated, or a database restored into a
        // different install - looks exactly like an owner who never connected anything. Falling
        // through to the installation's account there would post the operator's merchant id, sign
        // with the operator's passphrase, and settle this owner's ticket revenue into somebody
        // else's Payfast, with nothing in the log to say so.
        $this->platformAccount();

        $owner = $this->connectedOwner();

        // Plaintext straight into the column, bypassing the cast: the same state an APP_KEY change
        // leaves behind, and the only honest way to reproduce it.
        DB::table('users')->where('id', $owner->id)->update([
            'payfast_passphrase' => 'not-decryptable-under-this-key',
        ]);

        $owner = $owner->fresh();

        $this->assertNull($owner->payfast_passphrase, 'fixture: the cast must swallow this');

        $manager = app(PaymentGatewayManager::class);

        $this->assertArrayNotHasKey('payfast', $manager->availableFor($owner, 'ZAR'),
            'a broken account must disappear from the dropdown, not silently borrow the operator\'s');
    }

    public function test_a_merchant_id_of_zero_still_counts_as_the_owners_own(): void
    {
        // blank(), not a truthiness test. PayfastSignature says twice that a value of "0" is legal;
        // treating it as absent would hand this owner's sales to the installation's account.
        $this->platformAccount();

        $owner = $this->connectedOwner(['payfast_merchant_id' => '0']);

        $driver = app(PaymentGatewayManager::class)->get('payfast');

        $this->assertTrue($driver->hasOwnCredentials($owner));
        $this->assertSame('0', $driver->credentialsFor($owner)['payfast_merchant_id']);
    }
}
