<?php

namespace Tests\Feature\Characterization;

use App\Models\AuditLog;
use App\Models\Event as EventModel;
use App\Models\Sale;
use App\Services\Payments\CheckoutContext;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Stripe\Exception\ApiConnectionException;
use Tests\Feature\Characterization\Concerns\SeesPaymentDoors;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What every payment gateway answers at every door (docs/REFACTOR_PLAN.md, A1 group 4), pinned
 * before the drivers stop reading the request and building the answer themselves: the checkout, the
 * buyer's return, a cancelled payment, the provider's own call and the settings form. Each test reads
 * the whole of what a door left behind (SeesPaymentDoors::seen()): status, address, body, what the
 * session was told, the sale's row, the seats, the audit trail, the funnel's count and what the
 * provider was asked. Nothing leaves the process.
 *
 * The rules themselves are held by each gateway's own test file; Invoice Ninja's checkout, which
 * needs a server to talk to, by InvoiceNinjaCheckoutCharacterizationTest.
 */
class PaymentDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SeesPaymentDoors;

    private const GATEWAYS = ['cash', 'stripe', 'invoiceninja', 'payment_url', 'payfast', 'paypal', 'razorpay'];

    private const REDIRECT = ['status' => 302, 'type' => 'text/html; charset=utf-8'];

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->connectEverything();
    }

    /** @return array<string, array{0: string}> */
    public static function gateways(): array
    {
        return array_combine(self::GATEWAYS, array_map(fn ($gateway) => [$gateway], self::GATEWAYS));
    }

    private function landing(array $over = []): array
    {
        return $over + self::REDIRECT + [
            'to' => $this->ticketPage(),
            'flash' => ['cart_purchased' => $this->cartOf($this->sale)],
            'landed' => [$this->sale->id],
            'sale' => ['unpaid', null, 150.0],
            'sold' => 2,
        ];
    }

    private function assertSeen(array $expected, array $seen, string $message = ''): void
    {
        // Nothing here may be kept by a browser or an edge.
        $expected += ['cache' => 'no-cache, private'];
        ksort($expected);
        ksort($seen);
        $this->assertSame(array_filter($expected, fn ($value) => $value !== null && $value !== []), $seen, $message);
    }

    // ---------------------------------------------------------------- checkout

    public function test_cash_lands_the_buyer_on_their_ticket(): void
    {
        $response = $this->buy('cash');
        $this->assertSeen($this->landing(['done' => 1]), $this->seen($response));

        $response = $this->buy('cash', input: ['embed' => 'true']);
        $this->assertSame($this->ticketPage(embed: true), $response->headers->get('Location'));
    }

    /** @return array<string, array{0: string, 1: string, 2: list<string>}> */
    public static function redirecting(): array
    {
        return [
            'stripe' => ['stripe', self::STRIPE_PAGE, []],
            'payment_url' => ['payment_url', self::PAYMENT_URL, []],
            'paypal' => ['paypal', self::APPROVE, ['POST /v1/oauth2/token', 'POST /v2/checkout/orders']],
            'razorpay' => ['razorpay', self::PAY_LINK, ['POST /v1/payment_links']],
        ];
    }

    #[DataProvider('redirecting')]
    public function test_a_gateway_with_a_page_of_its_own_gets_the_buyer(string $gateway, string $to, array $asked): void
    {
        $response = $this->buy($gateway);

        // Nothing is told to the session yet: the buyer has not paid, and may come back empty-handed.
        $this->assertSeen(self::REDIRECT + [
            'to' => $to, 'asked' => $asked, 'sale' => ['unpaid', null, 150.0], 'sold' => 2,
        ], $this->seen($response));
        $this->assertSame($gateway === 'paypal' ? 'ORDER123' : null, $this->sale->fresh()->paypal_order_id);
    }

    public function test_the_ways_back_a_provider_is_given_carry_the_secret_and_the_embed(): void
    {
        $sent = function (string $end) {
            $pair = collect(Http::recorded())->last(fn ($pair) => $pair[0]->method() === 'POST' && str_ends_with($pair[0]->url(), $end));

            return $pair[0]->data();
        };
        $way = fn (string $door, string $embed = '') => url('/payments/'.$this->sale->payment_method.'/'.$door.'/'.UrlUtils::encodeId($this->sale->id)).'?secret='.$this->sale->secret.$embed;

        foreach (['' => [], '&embed=true' => ['embed' => 'true']] as $embed => $input) {
            $this->buy('paypal', input: $input);
            $context = $sent('/v2/checkout/orders')['payment_source']['paypal']['experience_context'];
            $this->assertSame([$way('return', $embed), $way('cancel', $embed)], [$context['return_url'], $context['cancel_url']]);

            $this->buy('razorpay', input: $input);
            $this->assertSame($way('return', $embed), $sent('/v1/payment_links')['callback_url']);

            $form = $this->buy('payfast', input: $input)->getContent();
            $this->assertStringContainsString('name="return_url" value="'.e($way('return', $embed)).'"', $form);
            $this->assertStringContainsString('name="cancel_url" value="'.e($way('cancel', $embed)).'"', $form);
            $this->assertStringContainsString('name="notify_url" value="'.e(url('/payments/payfast/webhook/'.UrlUtils::encodeId($this->sale->id))).'"', $form);
        }
    }

    public function test_payfast_answers_with_a_form_that_posts_itself(): void
    {
        $response = $this->buy('payfast');

        $response->assertViewIs('payments.payfast.redirect');
        $this->assertSeen(['status' => 200, 'type' => 'text/html; charset=utf-8', 'sale' => ['unpaid', null, 150.0], 'sold' => 2], $this->seen($response));
        $this->assertStringContainsString('action="https://sandbox.payfast.co.za/eng/process"', $response->getContent());
        // Every field is signed, so nothing may rewrite the page after this (ResolveCustomDomain).
        $this->assertTrue(request()->attributes->get('skip_body_rewrite'));
    }

    /** @return array<string, array{0: string, 1: \Closure, 2: string, 3: \Closure, 4?: list<string>}> */
    public static function refusals(): array
    {
        $unlink = fn (string $column) => fn (self $t) => $t->owner->forceFill([$column => null])->save();
        $answer = fn (string $call, array $with) => function (self $t) use ($call, $with) {
            $t->answers[$call] = $with;
        };

        return [
            'payfast in dollars' => ['payfast', ['ticket_currency_code' => 'USD'], fn () => null, 'payfast_refused', 'payfast_checkout_unavailable'],
            'paypal in rupees' => ['paypal', ['ticket_currency_code' => 'INR'], fn () => null, 'paypal_refused', 'paypal_checkout_unavailable'],
            'paypal gives no order' => ['paypal', [], $answer('POST /v2/checkout/orders', [['name' => 'INTERNAL'], 500]), 'paypal_order_failed', 'paypal_checkout_unavailable', ['POST /v1/oauth2/token', 'POST /v2/checkout/orders']],
            'razorpay not connected' => ['razorpay', [], $unlink('razorpay_key_id'), 'razorpay_unconfigured', 'razorpay_checkout_unavailable'],
            'razorpay in dollars' => ['razorpay', ['ticket_currency_code' => 'USD'], fn () => null, 'razorpay_refused', 'razorpay_checkout_unavailable'],
            'razorpay gives no link' => ['razorpay', [], $answer('POST /v1/payment_links', [['error' => []], 500]), 'razorpay_link_failed', 'razorpay_link_failed', ['POST /v1/payment_links']],
        ];
    }

    #[DataProvider('refusals')]
    public function test_a_checkout_that_cannot_start_goes_back_with_what_was_typed(string $gateway, array $event, \Closure $spoil, string $reason, string $message, array $asked = []): void
    {
        $spoil($this);
        $response = $this->buy($gateway, $event);

        $this->assertSeen(self::REDIRECT + [
            'to' => $this->formPage(), 'flash' => ['error' => __('messages.'.$message)], 'typed' => 'door-buyer@gmail.com',
            'sale' => ['expired', null, 150.0], 'audit' => ['sale.expired unpaid>expired '.$reason.':E'], 'asked' => $asked ?: null,
        ], $this->seen($response));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function landsUnconnected(): array
    {
        return ['payfast' => ['payfast', 'payfast_passphrase'], 'paypal' => ['paypal', 'paypal_client_secret']];
    }

    #[DataProvider('landsUnconnected')]
    public function test_a_gateway_disconnected_since_lands_the_buyer_and_frees_the_seats(string $gateway, string $column): void
    {
        $this->owner->forceFill([$column => null])->save();
        $response = $this->buy($gateway);

        // Not counted as an order: it has just been expired.
        $this->assertSeen($this->landing([
            'sale' => ['expired', null, 150.0], 'sold' => null, 'audit' => ['sale.expired unpaid>expired '.$gateway.'_unconfigured:E'],
        ]), $this->seen($response));
    }

    public function test_razorpay_names_its_minimum(): void
    {
        $response = $this->buy('razorpay', input: []);
        $this->assertSame(self::PAY_LINK, $response->headers->get('Location'));

        $this->clean();
        $event = $this->sale->event;
        $event->tickets()->update(['price' => 0.4]);
        $response = $this->from($this->formPage())->post(route('event.checkout', ['subdomain' => $this->role->subdomain]), [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->sale->event_date, 'name' => 'Small Buyer', 'email' => 'small-buyer@gmail.com',
            'tickets' => [UrlUtils::encodeId($event->tickets()->first()->id) => 1],
        ]);
        $this->sale = Sale::where('email', 'small-buyer@gmail.com')->firstOrFail();

        $this->assertSame('expired', $this->sale->status);
        $response->assertRedirect($this->formPage())->assertSessionHas('error', fn ($error) => str_contains($error, 'Razorpay') && str_contains($error, '1'));
        $this->assertSame([], $this->asked);
    }

    /** @return array<string, array{0: array|\Throwable, 1: string}> */
    public static function stripeFailures(): array
    {
        return [
            'refused' => [[['error' => ['type' => 'invalid_request_error', 'message' => 'No such account']], 400], 'No such account'],
            'broken' => [[['error' => ['type' => 'api_error', 'message' => 'Stripe is down']], 500], 'Stripe is down'],
            'no answer' => [new ApiConnectionException('Could not connect to Stripe'), 'Could not connect to Stripe'],
        ];
    }

    /**
     * The seats go back whatever went wrong. A session Stripe opened and never told us about cannot be
     * paid: its address is only in the answer that did not come, and Stripe sends it to nobody.
     */
    #[DataProvider('stripeFailures')]
    public function test_stripe_failing_goes_back_with_what_was_typed_and_frees_the_seats(array|\Throwable $answer, string $reported): void
    {
        $this->stripe = $answer;
        $response = $this->buy('stripe');

        $this->assertSeen(self::REDIRECT + [
            'to' => $this->formPage(), 'flash' => ['error' => __('messages.error')], 'typed' => 'door-buyer@gmail.com',
            'sale' => ['expired', null, 150.0], 'reported' => [$reported], 'audit' => ['sale.expired unpaid>expired stripe_session_failed:E'],
        ], $this->seen($response));
    }

    /** Were it paid all the same, by either of Stripe's two notices: the seats given back are not sold again. */
    public function test_a_card_payment_for_a_sale_that_was_let_go_does_not_take_its_seats_back(): void
    {
        config(['services.stripe_platform.webhook_secret' => 'whsec_doors']);
        Mail::fake();
        $this->stripe = new ApiConnectionException('Operation timed out');
        $this->bought('stripe');
        $sale = ['sale_id' => UrlUtils::encodeId($this->sale->id)];

        foreach ([
            'payment_intent.succeeded' => ['id' => 'pi_late', 'object' => 'payment_intent', 'amount' => 15000, 'currency' => 'usd', 'metadata' => $sale],
            'checkout.session.completed' => ['id' => 'cs_late', 'object' => 'checkout.session', 'payment_status' => 'paid', 'payment_intent' => 'pi_late', 'amount_total' => 15000, 'currency' => 'usd', 'metadata' => $sale],
        ] as $type => $object) {
            $body = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
            $this->call('POST', route('stripe.webhook'), [], [], [], [
                'HTTP_STRIPE_SIGNATURE' => 't='.time().',v1='.hash_hmac('sha256', time().'.'.$body, 'whsec_doors'),
                'CONTENT_TYPE' => 'application/json',
            ], $body)->assertOk();

            $this->assertSame(['expired', 0], [$this->sale->fresh()->status, $this->sale->saleTickets()->first()->ticket->soldCountFor((string) $this->sale->event_date)], $type);
        }
        Mail::assertNothingOutgoing();
    }

    /** A booking keeps its hold and goes to its own page, whichever gateway could not start. */
    public function test_a_booking_stripe_cannot_start_keeps_its_hold(): void
    {
        $this->booked('stripe');
        $this->stripe = [['error' => ['type' => 'api_error', 'message' => 'Stripe is down']], 500];
        $sale = $this->sale->fresh();
        $next = payment_gateways()->get('stripe')->startCheckout(new CheckoutContext($sale, $sale->event, $sale->subdomain));

        $this->assertSame([$this->bookingPage(), 'unpaid'], [$next->url, $sale->fresh()->status]);
    }

    /** The owner took their link away and an event still names it: nobody can be sent anywhere, so nothing is written. */
    public function test_a_payment_link_taken_away_since_refuses_the_order_before_it_is_written(): void
    {
        $this->owner->forceFill(['payment_url' => null])->save();
        $response = $this->sendOrder('payment_url');
        $event = EventModel::latest('id')->firstOrFail();

        $response->assertRedirect($event->getGuestUrl($this->role->subdomain).'?tickets=true')
            ->assertSessionHas('error', __('messages.tickets_not_available'))
            ->assertSessionHasInput('email', 'door-buyer@gmail.com');
        $this->assertSame([0, 0, 0], [Sale::count(), AuditLog::where('model_type', 'Sale')->count(), $event->tickets()->first()->soldCountFor((string) Carbon::parse($event->starts_at)->format('Y-m-d'))]);
        $this->assertSame([], Exceptions::reported());

        // Nothing to pay, so nowhere to be sent: a free order needs no link.
        $this->sendOrder('payment_url', price: 0)->assertRedirect();
        $this->assertSame(['paid'], Sale::pluck('status')->all());
    }

    /** Asked again as the payment starts: the link can go between the two, and a booking is never given up for it. */
    public function test_a_payment_link_gone_as_the_payment_starts_frees_the_seats_and_keeps_a_booking(): void
    {
        $start = function () {
            $this->owner->forceFill(['payment_url' => null])->save();
            $sale = $this->sale->fresh();

            return payment_gateways()->get('payment_url')->startCheckout(new CheckoutContext($sale, $sale->event, $sale->subdomain));
        };

        $this->bought('payment_url');
        $next = $start();
        $this->assertSame([null, ['error' => __('messages.tickets_not_available')]], [$next->url, $next->flash]);
        $this->assertSame(['expired', 0], [$this->sale->fresh()->status, $this->sale->saleTickets()->first()->ticket->soldCountFor((string) $this->sale->event_date)]);
        $this->assertSame('payment_url_unconfigured:event_id:'.$this->sale->event_id, AuditLog::where('model_type', 'Sale')->latest('id')->value('metadata'));

        $this->owner->forceFill(['payment_url' => self::PAYMENT_URL])->save();
        $this->booked('payment_url');
        $next = $start();
        $this->assertSame([$this->bookingPage(), 'unpaid'], [$next->url, $this->sale->fresh()->status]);
    }

    // ------------------------------------------------------------------ return

    #[DataProvider('gateways')]
    public function test_a_return_alone_settles_nothing_and_lands_on_the_ticket(string $gateway): void
    {
        $this->bought('cash');
        $this->sale->forceFill(['payment_method' => $gateway])->save();
        $this->answers = ['POST /v2/checkout/orders/ORDER123/capture' => [[], 500]];
        $this->owner->forceFill(['paypal_client_id' => null])->save();
        // What is still to be confirmed by the provider, or paid in person, is an order got to its end.
        $done = in_array($gateway, ['cash', 'stripe', 'payfast', 'razorpay'], true) ? 1 : null;

        $this->assertSeen($this->landing(['done' => $done]), $this->seen($this->get($this->doorUrl('return'))));

        foreach (['get', 'post'] as $method) {
            $this->clean();
            $seen = $this->seen($this->{$method}($this->doorUrl('return', query: ['embed' => 'true'])));
            $this->assertSeen($this->landing(['done' => null, 'to' => $this->ticketPage(embed: true)]), $seen);
        }

        // The embed is read from a posted form as well.
        $this->assertSame($this->ticketPage(embed: true), $this->post($this->doorUrl('return'), ['embed' => '1'])->headers->get('Location'));
        $this->assertSame($this->ticketPage(), $this->get($this->doorUrl('return', query: ['embed' => 'no']))->headers->get('Location'));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function buyerDoors(): array
    {
        $doors = [];
        foreach (self::GATEWAYS as $gateway) {
            foreach (['return', 'cancel'] as $door) {
                $doors["{$gateway} {$door}"] = [$gateway, $door];
            }
        }

        return $doors;
    }

    #[DataProvider('buyerDoors')]
    public function test_a_buyers_door_opens_only_with_the_sales_own_secret(string $gateway, string $door): void
    {
        $this->bought('cash');
        $this->sale->forceFill(['payment_method' => $gateway])->save();
        $url = '/payments/'.$gateway.'/'.$door.'/'.UrlUtils::encodeId($this->sale->id);
        $other = $gateway === 'cash' ? 'paypal' : 'cash';

        foreach ([[$url, 403], [$url.'?secret=', 403], [$url.'?secret='.substr($this->sale->secret, 0, 31), 403], [$url.'?secret='.$this->sale->secret.'x', 403],
            [$this->doorUrl($door, gateway: $other), 404], [$this->doorUrl($door, gateway: 'nobody'), 404],
            ['/payments/'.$gateway.'/'.$door.'/'.UrlUtils::encodeId($this->sale->id + 999).'?secret='.$this->sale->secret, 404]] as [$address, $status]) {
            $response = $this->get($address);
            $this->assertSame($status, $response->getStatusCode(), $address);
            $this->assertNull($response->headers->get('Location'));
        }
        // The secret counts from the address alone, never from a posted field.
        $this->post($url, ['secret' => $this->sale->secret])->assertForbidden();
        // A sale with no secret of its own is opened by nobody, an empty one included.
        Sale::whereKey($this->sale->id)->update(['secret' => '']);
        $this->get($url.'?secret=')->assertForbidden();
        $this->get($url)->assertForbidden();

        $this->assertSame('unpaid', $this->sale->fresh()->status);
        $this->assertNull(session('purchase_landed'));
        $this->assertSame([], $this->asked);
    }

    public function test_paypals_return_takes_the_money_and_settles(): void
    {
        $this->bought('paypal');
        $response = $this->get($this->doorUrl('return', query: ['token' => 'ORDER123', 'PayerID' => 'PAYER1']));

        $paid = $this->landing([
            'sale' => ['paid', 'CAPTURE000000001A', 150.0], 'done' => 1, 'audit' => ['sale.paid unpaid>paid paypal:E'],
            'asked' => ['POST /v2/checkout/orders/ORDER123/capture'],
        ]);
        $this->assertSeen($paid, $this->seen($response));
        $this->assertSame([['sales', 1]], array_values(array_unique(array_filter($this->locks, fn ($lock) => $lock[0] === 'sales'), SORT_REGULAR)));

        // Opened again: the same page, and PayPal is not asked to take it twice.
        $this->clean();
        $this->assertSeen($this->landing(['sale' => $paid['sale'], 'done' => 1]), $this->seen($this->get($this->doorUrl('return', query: ['token' => 'ORDER123']))));
    }

    public function test_paypals_return_reads_the_order_from_the_address_and_else_from_the_sale(): void
    {
        $this->bought('paypal');
        $this->get($this->doorUrl('return'))->assertRedirect($this->ticketPage());
        $this->assertSame(['paid', ['POST /v2/checkout/orders/ORDER123/capture']], [$this->sale->fresh()->status, $this->asked]);

        $this->bought('paypal');
        $this->get($this->doorUrl('return', query: ['token' => 'OTHER/9']))->assertRedirect($this->ticketPage());
        $this->assertSame(['unpaid', ['POST /v2/checkout/orders/OTHER%2F9/capture']], [$this->sale->fresh()->status, $this->asked]);

        // Posted, it is not read: a buyer's form does not name an order.
        $this->sale->forceFill(['paypal_order_id' => null])->save();
        $this->asked = [];
        $this->post($this->doorUrl('return'), ['token' => 'ORDER123'])->assertRedirect($this->ticketPage());
        $this->assertSame(['unpaid', []], [$this->sale->fresh()->status, $this->asked]);
    }

    /** @return array<string, array{0: array, 1: array}> */
    public static function paypalAnswers(): array
    {
        $capture = 'POST /v2/checkout/orders/ORDER123/capture';

        return [
            'under review' => [['status' => 'PENDING'], ['pending' => true, 'message' => true]],
            'declined' => [['status' => 'DECLINED'], []],
            'for another sale' => [['custom_id' => 'someone-else'], []],
            'in another currency' => [['amount' => ['currency_code' => 'EUR']], []],
            'short' => [['amount' => ['value' => '149.00']], ['sale' => ['amount_mismatch', 'CAPTURE000000001A', 150.0], 'audit' => ['sale.paid unpaid>amount_mismatch paypal_amount_mismatch:E']]],
        ];
    }

    #[DataProvider('paypalAnswers')]
    public function test_a_capture_that_is_not_this_payment_does_not_settle_it(array $capture, array $left): void
    {
        $this->bought('paypal');
        $this->answers['POST /v2/checkout/orders/ORDER123/capture'] = fn () => Http::response($this->paypalOrder($capture));
        $seen = $this->seen($this->get($this->doorUrl('return', query: ['token' => 'ORDER123'])));

        $flash = ['cart_purchased' => $this->cartOf($this->sale)] + (isset($left['message']) ? ['message' => __('messages.paypal_payment_pending')] : []);
        unset($left['message']);
        // An order PayPal is reviewing got to its end; one it refused did not.
        $this->assertSeen($this->landing($left + ['flash' => $flash, 'done' => isset($left['pending']) ? 1 : null, 'asked' => ['POST /v2/checkout/orders/ORDER123/capture']]), $seen);
    }

    public function test_paypals_return_for_an_order_already_taken_settles_from_the_order(): void
    {
        $this->bought('paypal');
        $this->answers['POST /v2/checkout/orders/ORDER123/capture'] = [['details' => [['issue' => 'ORDER_ALREADY_CAPTURED']]], 422];
        $this->get($this->doorUrl('return', query: ['token' => 'ORDER123']))->assertRedirect($this->ticketPage());

        $this->assertSame('paid', $this->sale->fresh()->status);
        $this->assertSame(['POST /v2/checkout/orders/ORDER123/capture', 'GET /v2/checkout/orders/ORDER123'], $this->asked);
    }

    public function test_paypals_return_for_a_released_sale_takes_nothing(): void
    {
        $this->bought('paypal');
        $this->sale->forceFill(['status' => 'expired'])->save();
        $seen = $this->seen($this->get($this->doorUrl('return', query: ['token' => 'ORDER123'])));

        $this->assertSeen($this->landing(['sale' => ['expired', null, 150.0], 'sold' => null]), $seen);
    }

    public function test_razorpays_return_settles_from_its_own_copy_of_the_link(): void
    {
        $this->bought('razorpay');
        $response = $this->get($this->doorUrl('return', query: $this->razorpayReturn()));

        $this->assertSeen($this->landing([
            'sale' => ['paid', 'pay_DoorPayment001', 150.0], 'done' => 1, 'audit' => ['sale.paid unpaid>paid razorpay:E'],
            'asked' => ['GET /v1/payment_links/plink_door'],
        ]), $this->seen($response));

        $this->clean();
        $this->assertSeen($this->landing(['sale' => ['paid', 'pay_DoorPayment001', 150.0], 'done' => 1, 'asked' => ['GET /v1/payment_links/plink_door']]),
            $this->seen($this->get($this->doorUrl('return', query: $this->razorpayReturn()))), 'the same address again');
    }

    /** @return array<string, array{0: array, 1?: bool}> */
    public static function razorpayBadReturns(): array
    {
        return [
            'signature of another key' => [['razorpay_signature' => str_repeat('a', 64)]],
            'no signature' => [['razorpay_signature' => '']],
            'another payment than was signed' => [['razorpay_payment_id' => 'pay_Other'], true],
            'another link than was signed' => [['razorpay_payment_link_id' => 'plink_other'], true],
            'another reference than was signed' => [['razorpay_payment_link_reference_id' => 'x-1'], true],
            'not paid' => [['razorpay_payment_link_status' => 'created']],
            'no link' => [['razorpay_payment_link_id' => '']],
        ];
    }

    #[DataProvider('razorpayBadReturns')]
    public function test_a_razorpay_return_that_was_tampered_with_settles_nothing(array $over, bool $afterSigning = false): void
    {
        $this->bought('razorpay');
        $query = $afterSigning ? $over + $this->razorpayReturn() : $this->razorpayReturn($over);

        // Counted as an order all the same: Razorpay's word may be on its way.
        $this->assertSeen($this->landing(['done' => 1]), $this->seen($this->get($this->doorUrl('return', query: $query))));
    }

    public function test_a_razorpay_link_that_cannot_be_read_is_asked_for_twice_and_a_person_told(): void
    {
        $this->owner->forceFill(['razorpay_webhook_secret' => null])->save();
        $this->bought('razorpay');
        $this->answers['GET /v1/payment_links/plink_door'] = [[], 503];

        $this->assertSeen($this->landing([
            'done' => 1, 'asked' => array_fill(0, 2, 'GET /v1/payment_links/plink_door'),
            'reported' => ['Razorpay took a payment for sale S that could not be confirmed, and no webhook is set up to confirm it later'],
        ]), $this->seen($this->get($this->doorUrl('return', query: $this->razorpayReturn()))));
    }

    // ------------------------------------------------------------------ cancel

    #[DataProvider('gateways')]
    public function test_a_cancelled_payment_gives_the_seats_back_once(string $gateway): void
    {
        $this->bought('cash');
        $this->sale->forceFill(['payment_method' => $gateway])->save();

        $released = self::REDIRECT + [
            'to' => $this->formPage(),
            'flash' => ['payment_cancelled' => ['event_id' => UrlUtils::encodeId($this->sale->event_id), 'charge_unknown' => false]],
            'sale' => ['expired', null, 150.0],
            'audit' => ['sale.expired unpaid>expired '.$gateway.'_abandon:E'],
        ];
        $this->assertSeen($released, $this->seen($this->get($this->doorUrl('cancel'))));
        $this->assertSame(['sales', 1], $this->locks[0] ?? null, 'the sale is locked, in a transaction of its own');

        // Again, embedded and posted: the same page, nothing told and nothing written.
        $this->clean();
        $again = ['to' => $this->formPage().'&embed=true', 'flash' => null, 'audit' => null] + $released;
        $this->assertSeen($again, $this->seen($this->get($this->doorUrl('cancel', query: ['embed' => 'true']))));
        $this->assertSeen($again, $this->seen($this->post($this->doorUrl('cancel'), ['embed' => 'true'])));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function settledElsewhere(): array
    {
        $cases = [];
        foreach (['cash', 'payfast', 'paypal', 'razorpay'] as $gateway) {
            foreach (['paid', 'amount_mismatch', 'refunded', 'cancelled'] as $status) {
                $cases["{$gateway}, {$status}"] = [$gateway, $status];
            }
        }

        return $cases;
    }

    #[DataProvider('settledElsewhere')]
    public function test_a_cancel_moves_only_an_unpaid_sale(string $gateway, string $status): void
    {
        $this->bought('cash');
        $this->sale->forceFill(['payment_method' => $gateway, 'status' => $status])->saveQuietly();

        $this->assertSeen(self::REDIRECT + ['to' => $this->formPage(), 'sale' => [$status, null, 150.0], 'sold' => 2],
            $this->seen($this->get($this->doorUrl('cancel'))));
    }

    // ---------------------------------------------------------------- bookings

    /** @return array<string, array{0: string, 1: ?string}> */
    public static function bookable(): array
    {
        return ['paypal' => ['paypal', self::APPROVE], 'razorpay' => ['razorpay', self::PAY_LINK], 'payfast' => ['payfast', null]];
    }

    private function payTheBooking()
    {
        return $this->post(route('appointments.pay', ['event_id' => UrlUtils::encodeId($this->sale->event_id), 'secret' => $this->sale->secret]));
    }

    #[DataProvider('bookable')]
    public function test_a_booking_is_sent_to_pay_and_keeps_its_hold_when_it_comes_back_unpaid(string $gateway, ?string $page): void
    {
        $this->booked($gateway);
        $response = $this->payTheBooking();
        $held = ['sale' => ['unpaid', null, 150.0]];

        $this->assertSeen($held + ($page ? self::REDIRECT + ['to' => $page] : ['status' => 200, 'type' => 'text/html; charset=utf-8']),
            array_diff_key($this->seen($response), ['asked' => 0]));

        // Backed out: its own page, the hold kept, and no landing marked, or it would say "Confirming".
        $this->clean();
        foreach (['', '&embed=true'] as $embed) {
            $this->assertSeen($held + self::REDIRECT + ['to' => $this->bookingPage('?payment=cancelled')], $this->seen($this->get($this->doorUrl('cancel').$embed)));
        }
        $this->assertSame([], $this->locks);

        // Back from the page: its own page too, embedded or not, no cart and no order counted.
        $this->answers['POST /v2/checkout/orders/ORDER123/capture'] = [[], 500];
        $this->clean();
        $this->assertSeen($held + self::REDIRECT + ['to' => $this->bookingPage('?new=1'), 'landed' => [$this->sale->id]],
            array_diff_key($this->seen($this->get($this->doorUrl('return', query: ['embed' => 'true']))), ['asked' => 0]));
    }

    public function test_a_paid_booking_lands_on_its_own_page(): void
    {
        $this->booked('paypal');
        $this->payTheBooking();
        $this->clean();
        $paid = ['landed' => [$this->sale->id], 'to' => $this->bookingPage('?new=1')] + self::REDIRECT;

        $seen = $this->seen($this->get($this->doorUrl('return', query: ['token' => 'ORDER123'])));
        $this->assertSeen($paid + ['sale' => ['paid', 'CAPTURE000000001A', 150.0], 'audit' => ['sale.paid unpaid>paid paypal:E'], 'asked' => ['POST /v2/checkout/orders/ORDER123/capture']], $seen);
    }

    public function test_a_booking_under_review_is_not_promised_a_ticket(): void
    {
        $this->booked('paypal');
        $this->payTheBooking();
        $this->clean();
        $this->answers['POST /v2/checkout/orders/ORDER123/capture'] = fn () => Http::response($this->paypalOrder(['status' => 'PENDING']));

        $this->assertSeen(self::REDIRECT + ['to' => $this->bookingPage('?new=1'), 'landed' => [$this->sale->id], 'pending' => true, 'sale' => ['unpaid', null, 150.0], 'asked' => ['POST /v2/checkout/orders/ORDER123/capture']],
            $this->seen($this->get($this->doorUrl('return', query: ['token' => 'ORDER123']))));
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function bookingRefusals(): array
    {
        return [
            'paypal' => ['paypal', 'POST /v2/checkout/orders', 'paypal_checkout_unavailable'],
            'razorpay' => ['razorpay', 'POST /v1/payment_links', 'razorpay_link_failed'],
        ];
    }

    #[DataProvider('bookingRefusals')]
    public function test_a_booking_that_cannot_start_paying_keeps_its_hold(string $gateway, string $call, string $message): void
    {
        $this->booked($gateway);
        $this->answers[$call] = [[], 500];

        $this->assertSeen(self::REDIRECT + ['to' => $this->bookingPage(), 'flash' => ['error' => __('messages.'.$message)], 'sale' => ['unpaid', null, 150.0]],
            array_diff_key($this->seen($this->payTheBooking()), ['asked' => 0]));
    }

    public function test_a_booking_pressed_to_pay_again_finds_the_link_it_was_given(): void
    {
        $this->booked('razorpay');
        $this->payTheBooking();
        $link = fn (array $over) => function () use ($over) {
            return Http::response($this->razorpayLink($over));
        };

        // Still open: the same page, and no second link.
        $this->clean();
        $this->answers['GET /v1/payment_links/plink_door'] = $link(['status' => 'created', 'amount_paid' => 0, 'payments' => [], 'expire_by' => now()->addMinutes(30)->getTimestamp(), 'short_url' => 'https://rzp.io/rzp/still-open']);
        $this->assertSeen(self::REDIRECT + ['to' => 'https://rzp.io/rzp/still-open', 'sale' => ['unpaid', null, 150.0], 'asked' => ['GET /v1/payment_links/plink_door']], $this->seen($this->payTheBooking()));

        // Not readable just now: refused, held, and no second link.
        $this->clean();
        $this->answers['GET /v1/payment_links/plink_door'] = [[], 503];
        $this->assertSeen(self::REDIRECT + ['to' => $this->bookingPage(), 'flash' => ['error' => __('messages.razorpay_link_failed')], 'sale' => ['unpaid', null, 150.0], 'asked' => ['GET /v1/payment_links/plink_door']], $this->seen($this->payTheBooking()));

        // Paid already: settled from Razorpay's answer, landed, and never charged again.
        $this->clean();
        $this->answers = [];
        $this->assertSeen(self::REDIRECT + ['to' => $this->bookingPage('?new=1'), 'landed' => [$this->sale->id], 'sale' => ['paid', 'pay_DoorPayment001', 150.0], 'audit' => ['sale.paid unpaid>paid razorpay:E'], 'asked' => ['GET /v1/payment_links/plink_door']],
            $this->seen($this->payTheBooking()));
    }

    public function test_a_booking_with_no_time_left_to_pay_is_released_and_told_so(): void
    {
        $this->booked('razorpay');
        $this->sale->forceFill(['created_at' => now()->subMinutes(50)])->saveQuietly();

        $this->assertSeen(self::REDIRECT + [
            'to' => $this->bookingPage(), 'flash' => ['error' => __('messages.razorpay_too_late_to_pay')], 'sale' => ['expired', null, 150.0],
            'audit' => ['sale.expired unpaid>expired razorpay_too_late:E'],
        ], $this->seen($this->payTheBooking()));
        $this->assertContains(['sales', 1], $this->locks);
    }

    public function test_a_booking_paid_while_its_time_ran_out_is_not_released(): void
    {
        $this->booked('razorpay');
        $this->payTheBooking();
        $this->clean();
        $this->sale->forceFill(['created_at' => now()->subMinutes(50)])->saveQuietly();
        $this->answers['GET /v1/payment_links/plink_door'] = function () {
            Sale::whereKey($this->sale->id)->update(['status' => 'paid']);

            return Http::response($this->razorpayLink(['status' => 'cancelled']));
        };

        $this->assertSeen(self::REDIRECT + [
            'to' => $this->bookingPage(), 'flash' => ['error' => __('messages.razorpay_too_late_to_pay')], 'sale' => ['paid', null, 150.0], 'asked' => ['GET /v1/payment_links/plink_door'],
        ], $this->seen($this->payTheBooking()));
    }

    // ---------------------------------------------------------------- webhooks

    private function acknowledged(array $over = []): array
    {
        return $over + ['status' => 204, 'sale' => ['unpaid', null, 150.0], 'sold' => 2];
    }

    private function refusedCall(int $status, string $body, array $over = []): array
    {
        return $over + ['status' => $status, 'body' => $body, 'type' => 'text/html; charset=utf-8', 'sale' => ['unpaid', null, 150.0], 'sold' => 2];
    }

    #[DataProvider('gateways')]
    public function test_a_provider_calling_the_wrong_address_is_told_so(string $gateway): void
    {
        $this->bought('cash');
        $this->sale->forceFill(['payment_method' => $gateway])->save();
        $other = $gateway === 'cash' ? 'paypal' : 'cash';

        foreach (['nobody/webhook', $other.'/webhook/'.UrlUtils::encodeId($this->sale->id), $gateway.'/webhook/'.UrlUtils::encodeId($this->sale->id + 999)] as $address) {
            $this->post('/payments/'.$address, [])->assertNotFound();
        }
        // Opened in a browser, the address is a page nobody has.
        $this->get('/payments/'.$gateway.'/webhook')->assertNotFound();
        $this->assertSame(['unpaid', []], [$this->sale->fresh()->status, $this->asked]);
    }

    #[DataProvider('gateways')]
    public function test_a_call_that_says_nothing_settles_nothing(string $gateway): void
    {
        $this->bought('cash');
        $this->sale->forceFill(['payment_method' => $gateway])->save();
        $to = '/payments/'.$gateway.'/webhook/'.UrlUtils::encodeId($this->sale->id);

        foreach (['', '{}', 'not json', '[]', '5'] as $body) {
            $response = $this->call('POST', $to, [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
            $this->assertSeen($gateway === 'payfast' ? $this->refusedCall(400, 'merchant mismatch') : $this->acknowledged(), $this->seen($response), $body);
            $this->assertFalse($response->headers->has('Location'));
        }

        // The account's own address, with no sale in it.
        $response = $this->call('POST', '/payments/'.$gateway.'/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}');
        $this->assertSeen($gateway === 'payfast' ? $this->refusedCall(400, 'missing sale') : $this->acknowledged(), $this->seen($response));
    }

    public function test_payfasts_itn_settles_and_the_same_one_again_answers_the_same(): void
    {
        $this->bought('payfast');
        $paid = $this->acknowledged(['sale' => ['paid', '2579', 150.0], 'audit' => ['sale.paid unpaid>paid payfast:E'], 'asked' => ['POST /eng/query/validate']]);

        $this->assertSeen($paid, $this->seen($this->payfastCalls($this->itn())));
        $this->assertContains(['sales', 1], $this->locks);
        // Payfast is asked about what it sent, whole and untouched: spaces, empty fields and signature.
        parse_str($this->itn(), $sent);
        $this->assertEquals($sent, collect(Http::recorded())->last()[0]->data());

        $this->asked = [];
        $this->assertSeen($paid, $this->seen($this->payfastCalls($this->itn())));
    }

    public function test_an_itn_from_an_address_payfast_is_not_known_by_settles_all_the_same(): void
    {
        $this->bought('payfast');
        $noted = [];
        Event::listen(MessageLogged::class, function (MessageLogged $log) use (&$noted) {
            $noted[] = $log->context['ip'] ?? null;
        });
        $seen = $this->seen($this->payfastCalls($this->itn(), server: ['REMOTE_ADDR' => '203.0.113.9']));
        $this->assertContains('203.0.113.9', $noted);

        // The address is written down and decides nothing: behind a proxy it is the proxy's.
        $this->assertSeen($this->acknowledged(['sale' => ['paid', '2579', 150.0], 'audit' => ['sale.paid unpaid>paid payfast:E'], 'asked' => ['POST /eng/query/validate']]), $seen);
    }

    public function test_an_itn_from_an_address_the_config_names_is_not_noted(): void
    {
        config(['payments.payfast.itn_hosts' => ['203.0.113.9']]);
        $this->bought('payfast');
        $noted = [];
        Event::listen(MessageLogged::class, function (MessageLogged $log) use (&$noted) {
            $noted[] = $log->context['ip'] ?? null;
        });
        $this->payfastCalls($this->itn(), server: ['REMOTE_ADDR' => '203.0.113.9'])->assertNoContent();
        $this->assertSame([], array_filter($noted));

        $this->payfastCalls($this->itn(), server: ['REMOTE_ADDR' => '203.0.113.10'])->assertNoContent();
        $this->assertSame(['203.0.113.10'], array_values(array_filter($noted)));
    }

    /** @return array<string, array{0: \Closure, 1: ?string, 2?: array}> */
    public static function badItns(): array
    {
        $asked = ['asked' => ['POST /eng/query/validate']];

        return [
            'signed with another passphrase' => [fn (self $t) => $t->itn(passphrase: 'guess'), 'invalid signature'],
            'an amount changed after signing' => [fn (self $t) => str_replace('amount_gross=150.00', 'amount_gross=1.00', $t->itn()), 'invalid signature'],
            'the fields in another order' => [fn (self $t) => preg_replace('/^(m_payment_id=[^&]+)&(pf_payment_id=[^&]+)/', '$2&$1', $t->itn()), 'invalid signature'],
            'an empty field left out' => [fn (self $t) => str_replace('&custom_str1=', '', $t->itn()), 'invalid signature'],
            'no signature' => [fn (self $t) => preg_replace('/&signature=.*$/', '', $t->itn()), 'invalid signature'],
            'another merchant' => [fn (self $t) => $t->itn(['merchant_id' => '10000999']), 'merchant mismatch'],
            'another sale' => [fn (self $t) => $t->itn(['m_payment_id' => 'someone-else']), 'payment id mismatch'],
            'not confirmed by payfast' => [function (self $t) {
                $t->answers['POST /eng/query/validate'] = ['INVALID'];

                return $t->itn();
            }, 'not confirmed', $asked],
            'payfast not reached' => [function (self $t) {
                $t->answers['POST /eng/query/validate'] = fn () => throw new ConnectionException('down');

                return $t->itn();
            }, 'not confirmed', []],
            'not complete' => [fn (self $t) => $t->itn(['payment_status' => 'PENDING']), null, $asked],
            'short' => [fn (self $t) => $t->itn(['amount_gross' => '149.00']), null, $asked + ['sale' => ['amount_mismatch', '2579', 150.0], 'audit' => ['sale.paid unpaid>amount_mismatch payfast_amount_mismatch:E']]],
        ];
    }

    #[DataProvider('badItns')]
    public function test_an_itn_that_is_not_this_payment_does_not_settle_it(\Closure $itn, ?string $refusal, array $left = []): void
    {
        $this->bought('payfast');
        $seen = $this->seen($this->payfastCalls($itn($this)));

        if ($refusal === 'not confirmed') {
            $left['asked'] = ['POST /eng/query/validate'];
        }
        $this->assertSeen($refusal ? $this->refusedCall(400, $refusal, $left) : $this->acknowledged($left), $seen);
    }

    public function test_an_itn_for_a_released_sale_is_acknowledged_and_a_person_told(): void
    {
        $this->bought('payfast');
        $this->sale->forceFill(['status' => 'expired'])->save();

        $this->assertSeen($this->acknowledged([
            'sale' => ['expired', null, 150.0], 'sold' => null, 'asked' => ['POST /eng/query/validate'],
            'reported' => ['Payfast payment received for sale S that can no longer be honoured (outcome: released)'],
        ]), $this->seen($this->payfastCalls($this->itn())));
    }

    public function test_an_itn_for_an_owner_with_no_account_is_refused(): void
    {
        $this->bought('payfast');
        $this->owner->forceFill(['payfast_passphrase' => null])->save();

        $this->assertSeen($this->refusedCall(400, 'not configured'), $this->seen($this->payfastCalls($this->itn())));
    }

    public function test_paypals_call_settles_and_the_same_one_again_answers_the_same(): void
    {
        $this->bought('paypal');
        $calls = ['POST /v1/notifications/verify-webhook-signature', 'GET /v2/payments/captures/CAPTURE000000001A'];
        $paid = $this->acknowledged(['sale' => ['paid', 'CAPTURE000000001A', 150.0], 'audit' => ['sale.paid unpaid>paid paypal:E'], 'asked' => $calls]);

        $body = '{"id":"WH-1", "event_type":"PAYMENT.CAPTURE.COMPLETED","summary":"  spaced  ","empty":"","resource":{"id":"CAPTURE000000001A","custom_id":"'.UrlUtils::encodeId($this->sale->id).'"}}';
        $this->assertSeen($paid, $this->seen($this->paypalCalls(body: $body)));
        $this->assertContains(['sales', 1], $this->locks);

        // PayPal is asked about its own headers and the body as it came, not as Laravel tidied it.
        $this->assertSame([
            'transmission_id' => 'txn-1', 'transmission_time' => '2026-12-29T10:00:00Z',
            'cert_url' => 'https://api.sandbox.paypal.com/v1/notifications/certs/CERT-1', 'auth_algo' => 'SHA256withRSA',
            'transmission_sig' => 'sig+/=', 'webhook_id' => 'WH-TEST-1', 'webhook_event' => json_decode($body, true),
        ], collect(Http::recorded())->first(fn ($pair) => str_contains($pair[0]->url(), 'verify-webhook-signature'))[0]->data());

        $this->asked = [];
        $this->assertSeen($paid, $this->seen($this->paypalCalls(body: $body)));

        // The address with the sale in it is answered too.
        $this->asked = [];
        $this->assertSeen($paid, $this->seen($this->paypalCalls(body: $body, to: '/payments/paypal/webhook/'.UrlUtils::encodeId($this->sale->id))));
    }

    /** @return array<string, array{0: \Closure, 1: array, 2: array, 3: ?array, 4: array}> */
    public static function badPaypalCalls(): array
    {
        $verify = 'POST /v1/notifications/verify-webhook-signature';
        $lookup = 'GET /v2/payments/captures/CAPTURE000000001A';
        $answer = fn (string $call, $with) => function (self $t) use ($call, $with) {
            $t->answers[$call] = $with;
        };
        $capture = fn (array $over) => fn (self $t) => $t->answers[$lookup] = fn () => Http::response($t->paypalCapture($over));
        $none = fn () => null;

        return [
            'signature refused' => [$answer($verify, [['verification_status' => 'FAILURE']]), [], [], [503, 'unconfirmed'], ['asked' => [$verify]]],
            'signature not checkable' => [$answer($verify, [[], 500]), [], [], null, ['asked' => [$verify, $lookup], 'sale' => ['paid', 'CAPTURE000000001A', 150.0], 'audit' => ['sale.paid unpaid>paid paypal:E']]],
            'no certificate' => [$none, [], ['HTTP_PAYPAL_CERT_URL' => ''], [400, 'bad cert url'], []],
            'a certificate from elsewhere' => [$none, [], ['HTTP_PAYPAL_CERT_URL' => 'https://api.paypal.com.example.org/cert'], [400, 'bad cert url'], []],
            'an event we did not ask for' => [$none, ['event_type' => 'CHECKOUT.ORDER.APPROVED'], ['HTTP_PAYPAL_CERT_URL' => ''], null, []],
            'a capture we did not make' => [$none, ['resource' => ['custom_id' => '']], [], null, []],
            'an unknown sale' => [$none, ['resource' => ['custom_id' => 'zzzzzzzz']], [], null, []],
            'no capture id' => [$none, ['resource' => ['id' => '']], [], [400, 'no capture'], []],
            'a capture paypal does not know' => [$answer($lookup, [[], 404]), [], [], [503, 'unconfirmed'], ['asked' => [$verify, $lookup]]],
            'another sales capture' => [$capture(['custom_id' => 'someone-else']), [], [], null, ['asked' => [$verify, $lookup]]],
            'another currency' => [$capture(['amount' => ['currency_code' => 'JPY']]), [], [], null, ['asked' => [$verify, $lookup]]],
            // A review told by a call flashes nothing: nobody is there to read it.
            'under review' => [$capture(['status' => 'PENDING']), [], [], null, ['asked' => [$verify, $lookup], 'pending' => true]],
            'denied' => [$capture(['status' => 'DECLINED']), ['event_type' => 'PAYMENT.CAPTURE.DENIED'], [], null, ['asked' => [$verify, $lookup]]],
            'short' => [$capture(['amount' => ['value' => '1.00']]), [], [], null, ['asked' => [$verify, $lookup], 'sale' => ['amount_mismatch', 'CAPTURE000000001A', 150.0], 'audit' => ['sale.paid unpaid>amount_mismatch paypal_amount_mismatch:E']]],
        ];
    }

    #[DataProvider('badPaypalCalls')]
    public function test_a_paypal_call_that_is_not_this_payment_does_not_settle_it(\Closure $spoil, array $over, array $headers, ?array $refusal, array $left): void
    {
        $this->bought('paypal');
        $spoil($this);
        $seen = $this->seen($this->paypalCalls($over, $headers));

        $this->assertSeen($refusal ? $this->refusedCall($refusal[0], $refusal[1], $left) : $this->acknowledged($left), $seen);
    }

    public function test_a_paypal_call_reaches_no_other_gateways_sale_and_no_account_that_is_gone(): void
    {
        $this->bought('cash');
        $this->assertSeen($this->acknowledged(), $this->seen($this->paypalCalls()));

        $this->bought('paypal');
        $this->owner->forceFill(['paypal_client_secret' => null])->save();
        $this->assertSeen($this->acknowledged(), $this->seen($this->paypalCalls()));
    }

    public function test_razorpays_call_settles_and_the_same_one_again_answers_the_same(): void
    {
        $this->bought('razorpay');
        $paid = $this->acknowledged(['sale' => ['paid', 'pay_DoorPayment001', 150.0], 'audit' => ['sale.paid unpaid>paid razorpay:E'], 'asked' => ['GET /v1/payment_links/plink_door']]);

        $this->assertSeen($paid, $this->seen($this->razorpayCalls()));
        $this->assertContains(['sales', 1], $this->locks);

        $this->asked = [];
        $this->assertSeen($paid, $this->seen($this->razorpayCalls()));
    }

    /** @return array<string, array{0: \Closure, 1: array, 2: ?array, 3: array}> */
    public static function badRazorpayCalls(): array
    {
        $read = ['asked' => ['GET /v1/payment_links/plink_door']];
        $link = fn (array $over) => fn (self $t) => $t->answers['GET /v1/payment_links/plink_door'] = fn () => Http::response($t->razorpayLink($over));
        $none = fn () => null;
        $released = ['sale' => ['expired', null, 150.0], 'sold' => null, 'audit' => ['sale.expired unpaid>expired razorpay_link_expired:E']];

        return [
            'signature of another secret' => [$none, ['signature' => str_repeat('a', 64)], [400, 'invalid signature'], []],
            'no signature' => [$none, ['signature' => ''], [400, 'invalid signature'], []],
            'an event we did not ask for' => [$none, ['over' => ['event' => 'payment.captured'], 'signature' => ''], null, []],
            'a link we did not make' => [$none, ['over' => ['payload' => ['payment_link' => ['entity' => ['notes' => ['sale_id' => '']]]]]], null, []],
            'the link not readable' => [fn (self $t) => $t->answers['GET /v1/payment_links/plink_door'] = [[], 503], [], [503, 'unconfirmed'], $read],
            'no link named' => [$none, ['over' => ['payload' => ['payment_link' => ['entity' => ['id' => '']]]]], [503, 'unconfirmed'], []],
            'another sales link' => [$link(['notes' => ['sale_id' => 'someone-else']]), [], null, $read],
            'another sales reference' => [$link(['reference_id' => 'someone-else-abcd']), [], null, $read],
            'short' => [$link(['amount_paid' => 14900]), [], null, $read + ['sale' => ['amount_mismatch', 'pay_DoorPayment001', 150.0], 'audit' => ['sale.paid unpaid>amount_mismatch razorpay_amount_mismatch:E']]],
            'still open' => [$link(['status' => 'created']), [], null, $read],
            'expired' => [$link(['status' => 'expired']), ['over' => ['event' => 'payment_link.expired']], null, $read + $released],
            'cancelled' => [$link(['status' => 'cancelled']), ['over' => ['event' => 'payment_link.cancelled']], null, $read + $released],
            'no secret to check it with' => [fn (self $t) => $t->owner->forceFill(['razorpay_webhook_secret' => null])->save(), [], null, []],
        ];
    }

    #[DataProvider('badRazorpayCalls')]
    public function test_a_razorpay_call_that_is_not_this_payment_does_not_settle_it(\Closure $spoil, array $call, ?array $refusal, array $left): void
    {
        $this->bought('razorpay');
        $spoil($this);
        $seen = $this->seen($this->razorpayCalls(...$call));

        $this->assertSeen($refusal ? $this->refusedCall($refusal[0], $refusal[1], $left) : $this->acknowledged($left), $seen);
    }

    public function test_a_link_that_ran_out_releases_neither_a_booking_nor_a_sale_that_is_settled(): void
    {
        $this->answers['GET /v1/payment_links/plink_door'] = fn () => Http::response($this->razorpayLink(['status' => 'expired']));

        $this->booked('razorpay');
        $this->assertSeen($this->acknowledged(['sold' => null, 'asked' => ['GET /v1/payment_links/plink_door']]), $this->seen($this->razorpayCalls(['event' => 'payment_link.expired'])));

        $this->bought('razorpay');
        $this->sale->forceFill(['status' => 'paid'])->saveQuietly();
        $this->assertSeen($this->acknowledged(['sale' => ['paid', null, 150.0], 'asked' => ['GET /v1/payment_links/plink_door']]), $this->seen($this->razorpayCalls(['event' => 'payment_link.expired'])));
    }

    public function test_razorpays_signature_is_over_the_body_as_it_was_sent(): void
    {
        $this->bought('razorpay');
        $body = json_encode(['event' => 'payment_link.paid', 'payload' => ['payment_link' => ['entity' => $this->razorpayLink()]]], JSON_PRETTY_PRINT);

        // The same facts written another way are another body.
        $signature = hash_hmac('sha256', $body, self::RAZORPAY_WEBHOOK_SECRET);
        $this->assertSame(400, $this->razorpayCalls(body: json_encode(json_decode($body, true)), signature: $signature)->getStatusCode());
        $this->assertSame('unpaid', $this->sale->fresh()->status);
        $this->assertSame(204, $this->razorpayCalls(body: $body, signature: $signature)->getStatusCode());
        $this->assertSame('paid', $this->sale->fresh()->status);
    }

    public function test_a_razorpay_call_reaches_no_other_gateways_sale(): void
    {
        $this->bought('cash');
        $this->assertSeen($this->acknowledged(), $this->seen($this->razorpayCalls()));
    }

    // ------------------------------------------- the card checkout and the link

    private function stripeUrl(string $door, array $query): string
    {
        return route('checkout.'.$door, ['subdomain' => $this->role->subdomain, 'sale_id' => UrlUtils::encodeId($this->sale->id), 'date' => $this->sale->event_date] + $query);
    }

    public function test_the_card_checkouts_return_notes_the_payment_and_settles_nothing(): void
    {
        $this->bought('stripe');
        $this->stripe = [['id' => 'cs_1', 'object' => 'checkout.session', 'payment_intent' => 'pi_door', 'metadata' => ['sale_id' => UrlUtils::encodeId($this->sale->id)]], 200];
        $landed = ['sale' => ['unpaid', 'pi_door', 150.0]];

        $this->assertSeen($this->landing($landed + ['done' => 1]), $this->seen($this->get($this->stripeUrl('success', ['session_id' => 'cs_1', 'direct' => '1']))));
        $this->clean();
        $this->assertSeen($this->landing($landed + ['to' => $this->ticketPage(embed: true)]), $this->seen($this->get($this->stripeUrl('success', ['session_id' => 'cs_1', 'direct' => '1', 'embed' => 'true']))));

        // A session of another sale's: the event's page, with no secret in the address, and the word
        // that a payment is being confirmed.
        $this->clean();
        $this->stripe[0]['metadata']['sale_id'] = 'someone-else';
        $this->assertSeen(self::REDIRECT + $landed + [
            'to' => $this->sale->getEventUrl(), 'sold' => 2, 'flash' => ['payment_confirming' => [EventModel::class, $this->sale->event_id]],
        ], $this->seen($this->get($this->stripeUrl('success', ['session_id' => 'cs_1', 'direct' => '1']))));
    }

    public function test_backing_out_of_the_card_checkout_releases_the_sale(): void
    {
        $this->bought('stripe');
        $this->get($this->stripeUrl('cancel', ['secret' => 'guess']))->assertForbidden();
        $this->clean();

        $this->assertSeen(self::REDIRECT + [
            'to' => $this->formPage(), 'sale' => ['expired', null, 150.0], 'audit' => ['sale.expired unpaid>expired guest_abandon:E'],
            'flash' => ['payment_cancelled' => ['event_id' => UrlUtils::encodeId($this->sale->event_id), 'charge_unknown' => false]],
        ], $this->seen($this->get($this->stripeUrl('cancel', ['secret' => $this->sale->secret]))));
        $this->assertSame(['sales', 1], $this->locks[0] ?? null);

        $this->clean();
        $this->assertSeen(self::REDIRECT + ['to' => $this->formPage(), 'sale' => ['expired', null, 150.0]], $this->seen($this->get($this->stripeUrl('cancel', ['secret' => $this->sale->secret]))));
    }

    public function test_the_payment_links_two_ways_back(): void
    {
        $this->bought('payment_url');
        $to = fn (string $door, string $query = '') => route('payment_url.'.$door, ['subdomain' => $this->role->subdomain, 'sale_id' => UrlUtils::encodeId($this->sale->id)])
            .'?secret='.hash_hmac('sha256', (string) $this->sale->id, 'test-payment-secret').$query;

        $this->get($to('success').'x')->assertForbidden();
        $this->get($to('cancel').'x')->assertForbidden();
        $this->clean();

        // It lands with no note in the session: this rail never says "Confirming".
        $this->assertSeen(self::REDIRECT + [
            'to' => $this->ticketPage(), 'sale' => ['paid', __('messages.manual_payment'), 150.0], 'sold' => 2,
            'audit' => ['sale.paid unpaid>paid payment_url:E'], 'done' => 1,
        ], $this->seen($this->get($to('success'))));
        $this->assertSame($this->ticketPage(embed: true), $this->get($to('success', '&embed=true'))->headers->get('Location'));

        $this->bought('payment_url');
        $this->assertSeen(self::REDIRECT + [
            'to' => $this->formPage(), 'sale' => ['expired', null, 150.0], 'audit' => ['sale.expired unpaid>expired payment_url_abandon:E'],
            'flash' => ['payment_cancelled' => ['event_id' => UrlUtils::encodeId($this->sale->event_id), 'charge_unknown' => true]],
        ], $this->seen($this->get($to('cancel'))));
    }

    // ------------------------------------------------------- the session's note

    public function test_a_landing_is_added_to_the_ones_of_the_last_day(): void
    {
        $this->freezeSecond();
        $this->bought('cash');
        $now = now()->getTimestamp();
        $this->withSession(['purchase_landed' => [11 => $now - 86399, 12 => $now - 86401, 13 => 'text', 14 => $now + 5]]);
        $this->get($this->doorUrl('return'));

        $this->assertSame([11, 14, $this->sale->id], array_keys(session('purchase_landed')));

        $this->withSession(['purchase_landed' => 'text']);
        $this->get($this->doorUrl('return'));
        $this->assertSame([0, $this->sale->id], array_keys(['text'] + session('purchase_landed')));
    }

    public function test_an_order_over_two_events_lands_on_its_own_page_with_every_leg(): void
    {
        $this->bought('cash');
        $first = $this->sale;
        $this->bought('cash');
        Sale::whereKey([$first->id, $this->sale->id])->update(['order_id' => $first->id]);
        [$second, $this->sale] = [$this->sale, $first->fresh()];

        $this->assertSeen($this->landing([
            'to' => route('ticket.order', ['order_id' => UrlUtils::encodeId($first->id), 'secret' => $first->secret]).'?embed=true',
            'flash' => ['cart_purchased' => $this->cartOf($first, $second)], 'landed' => [$first->id, $second->id],
        ]), $this->seen($this->get($this->doorUrl('return', query: ['embed' => '1']))));
    }

    // ---------------------------------------------------------------- settings

    private function connect(string $gateway, array $input)
    {
        return $this->actingAs($this->owner->fresh())->from('/settings')->post(route('payments.connect', ['gateway' => $gateway]), $input);
    }

    private function told(): array
    {
        return collect((array) session('_flash.old', []))->diff(['_old_input'])->sort()->values()
            ->mapWithKeys(fn ($key) => [$key => $key === 'errors' ? session('errors')->toArray() : session($key)])->all();
    }

    public function test_connecting_says_what_became_of_the_keys(): void
    {
        $settings = route('profile.edit').'#section-payment-methods';
        $saved = ['message' => __('messages.settings_saved')];
        $down = fn () => throw new ConnectionException('down');
        $paypal = ['paypal_client_id' => 'AaBbCc-client-id', 'paypal_sandbox' => '1'];
        $razorpay = ['razorpay_key_id' => 'rzp_test_New123'];
        $this->answers['GET /v1/payments'] = [['items' => []]];

        $this->connect('payfast', ['payfast_merchant_id' => '10000200'])->assertRedirect($settings);
        $this->assertSame($saved, $this->told());
        $this->assertSame(['10000200', self::PAYFAST_PASSPHRASE], [$this->owner->fresh()->payfast_merchant_id, $this->owner->fresh()->payfast_passphrase]);

        $this->connect('paypal', $paypal)->assertRedirect($settings);
        $this->assertSame($saved, $this->told());
        $this->connect('razorpay', $razorpay)->assertRedirect($settings);
        $this->assertSame($saved, $this->told());

        // Stored, and could not be checked: that is what the owner is told, and nothing on top of it.
        $this->answers = ['POST /v1/oauth2/token' => $down, 'GET /v1/payments' => $down];
        $this->connect('paypal', ['paypal_client_id' => 'Unchecked-id'] + $paypal)->assertRedirect($settings);
        $this->assertSame(['warning' => __('messages.paypal_credentials_unverified')], $this->told());
        $this->connect('razorpay', ['razorpay_key_id' => 'rzp_test_Unchecked1'])->assertRedirect($settings);
        $this->assertSame(['warning' => __('messages.razorpay_credentials_unverified')], $this->told());
        $this->assertSame(['Unchecked-id', 'rzp_test_Unchecked1'], [$this->owner->fresh()->paypal_client_id, $this->owner->fresh()->razorpay_key_id]);

        // Refused by the provider: back to the form, and nothing stored.
        $this->answers = ['POST /v1/oauth2/token' => [['error' => 'invalid_client'], 401], 'GET /v1/payments' => [['error' => []], 401]];
        $this->connect('paypal', ['paypal_client_id' => 'Wrong-id'] + $paypal)->assertRedirect('/settings');
        $this->assertSame(['errors' => ['paypal_client_id' => [__('messages.paypal_credentials_rejected')]]], $this->told());
        $this->connect('razorpay', ['razorpay_key_id' => 'rzp_test_Wrong1'])->assertRedirect('/settings');
        $this->assertSame(['errors' => ['razorpay_key_id' => [__('messages.razorpay_credentials_rejected')]]], $this->told());
        $this->assertSame(['Unchecked-id', 'rzp_test_Unchecked1'], [$this->owner->fresh()->paypal_client_id, $this->owner->fresh()->razorpay_key_id]);
    }

    /** @return array<string, array{0: string, 1: array, 2: list<string>, 3: list<string>}> */
    public static function secrets(): array
    {
        return [
            'payfast' => ['payfast', ['payfast_merchant_id' => '10000200'], ['payfast_merchant_key', 'payfast_passphrase'], ['payfast_merchant_key', 'payfast_passphrase']],
            'paypal' => ['paypal', ['paypal_client_id' => 'AaBbCc-client-id'], ['paypal_client_secret'], ['paypal_client_secret']],
            'razorpay' => ['razorpay', ['razorpay_key_id' => 'rzp_test_New123'], ['razorpay_key_secret', 'razorpay_webhook_secret'], ['razorpay_key_secret']],
        ];
    }

    #[DataProvider('secrets')]
    public function test_a_secret_is_asked_for_until_one_is_stored(string $gateway, array $input, array $clear, array $asked): void
    {
        $this->answers['GET /v1/payments'] = [['items' => []]];
        $this->connect($gateway, $input)->assertSessionHasNoErrors();

        // Of the person signed in, and nobody else's: another owner has every one of these.
        $this->createOwner()->forceFill(array_fill_keys($clear, 'another-owners'))->save();
        $this->owner->forceFill(array_fill_keys($clear, null))->save();
        $this->connect($gateway, $input);
        $this->assertSame($asked, array_keys(session('errors')->toArray()));
    }
}
