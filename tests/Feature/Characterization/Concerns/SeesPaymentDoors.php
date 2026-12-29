<?php

namespace Tests\Feature\Characterization\Concerns;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\MarketingDailyStat;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Appointments\AppointmentService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

/**
 * An owner with every payment gateway connected, the providers stood in for, and what a door left
 * behind (seen()) as one array: the answer, what the session was told, and the rows. The session's
 * keys are written out here and not read from the code, because a buyer is at a provider while a
 * deploy runs, and what the old code left in the session is read by the new.
 */
trait SeesPaymentDoors
{
    private const PAYFAST_PASSPHRASE = 'test-passphrase';

    private const RAZORPAY_KEY_SECRET = 'key-secret-xyz';

    private const RAZORPAY_WEBHOOK_SECRET = 'webhook-secret-xyz';

    private const APPROVE = 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER123';

    private const PAY_LINK = 'https://rzp.io/rzp/abc123';

    private const STRIPE_PAGE = 'https://checkout.stripe.com/c/pay/cs_test_door';

    private const PAYMENT_URL = 'https://pay.example.org/organizer';

    private User $owner;

    private Role $role;

    private ?Sale $sale = null;

    /** What each provider was asked, in order: "POST /v2/checkout/orders". */
    private array $asked = [];

    /** A provider's answer other than the usual one, by "METHOD path" (fnmatch): [body, status] or a closure. */
    private array $answers = [];

    /** The rows locked for update, as [table, depth of the transaction they were locked in]. */
    private array $locks = [];

    private int $browsers = 0;

    /** Stripe's answer: [body, status], or what is thrown when none comes. */
    public array|\Throwable $stripe = [[], 200];

    protected function connectEverything(): void
    {
        config([
            'app.hosted' => false,
            'services.stripe_platform.secret' => 'sk_test_doors',
            'payments.payfast.itn_hosts' => ['127.0.0.1'],
        ]);
        Exceptions::fake();
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $this->asked[] = $what = $request->method().' '.parse_url($request->url(), PHP_URL_PATH);

            foreach ($this->answers + $this->usualAnswers() as $pattern => $answer) {
                if (fnmatch($pattern, $what)) {
                    return is_callable($answer) ? $answer($request) : Http::response(...$answer);
                }
            }

            return Http::response(['error' => 'not known here'], 404);
        });

        $test = $this;
        ApiRequestor::setHttpClient(new class($test) implements ClientInterface
        {
            public function __construct(private $test) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1')
            {
                if ($this->test->stripe instanceof \Throwable) {
                    throw $this->test->stripe;
                }

                return [json_encode($this->test->stripe[0]), $this->test->stripe[1], []];
            }
        });
        $this->beforeApplicationDestroyed(fn () => ApiRequestor::setHttpClient(null));
        $this->stripe = [['id' => 'cs_test_door', 'object' => 'checkout.session', 'url' => self::STRIPE_PAGE], 200];

        DB::listen(function (QueryExecuted $query) {
            if (preg_match('/ from `(\w+)`.* for update$/', $query->sql, $m)) {
                // RefreshDatabase holds one transaction round the whole test.
                $this->locks[] = [$m[1], DB::transactionLevel() - 1];
            }
        });

        $this->owner = $this->createOwner();
        $this->owner->forceFill([
            'paypal_client_id' => 'AaBbCc-client-id',
            'paypal_client_secret' => 'super-secret',
            'paypal_sandbox' => true,
            'paypal_webhook_id' => 'WH-TEST-1',
            'razorpay_key_id' => 'rzp_test_AbCdEf123456',
            'razorpay_key_secret' => self::RAZORPAY_KEY_SECRET,
            'razorpay_webhook_secret' => self::RAZORPAY_WEBHOOK_SECRET,
            'payfast_merchant_id' => '10000100',
            'payfast_merchant_key' => '46f0cd694581a',
            'payfast_passphrase' => self::PAYFAST_PASSPHRASE,
            'payfast_sandbox' => true,
            'payment_url' => self::PAYMENT_URL,
            'payment_secret' => 'test-payment-secret',
        ])->save();

        $this->role = $this->createRole($this->owner);
        $this->anotherBrowser();
    }

    private static function currencyOf(string $method): string
    {
        return ['payfast' => 'ZAR', 'razorpay' => 'INR'][$method] ?? 'USD';
    }

    /** @return array<string, array{0: mixed, 1?: int}> */
    private function usualAnswers(): array
    {
        return [
            'POST /v1/oauth2/token' => [['access_token' => 'fake-token', 'expires_in' => 32400]],
            'POST /v2/checkout/orders' => [['id' => 'ORDER123', 'links' => [['rel' => 'payer-action', 'href' => self::APPROVE]]]],
            'POST /v2/checkout/orders/ORDER123/capture' => [$this->sale ? $this->paypalOrder() : []],
            'GET /v2/checkout/orders/ORDER123' => [$this->sale ? $this->paypalOrder() : []],
            'GET /v2/payments/captures/CAPTURE000000001A' => [$this->sale ? $this->paypalCapture() : []],
            'POST /v1/notifications/verify-webhook-signature' => [['verification_status' => 'SUCCESS']],
            'POST /v1/payment_links' => [['id' => 'plink_door', 'short_url' => self::PAY_LINK, 'status' => 'created']],
            'GET /v1/payment_links/plink_door' => [$this->sale ? $this->razorpayLink() : []],
            'POST /eng/query/validate' => ['VALID'],
        ];
    }

    /** A real browser's headers, another one each time: the funnel counts a visitor once a day. */
    private function anotherBrowser(): void
    {
        $this->withServerVariables([
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/120.0.'.++$this->browsers.' Safari/537.36',
            'HTTP_ACCEPT' => 'text/html,application/xhtml+xml',
            'HTTP_ACCEPT_LANGUAGE' => 'en-GB,en;q=0.9',
            'REMOTE_ADDR' => '127.0.0.1',
        ]);
    }

    /** Two tickets at 75 through the event's own checkout, so the rows are shaped as production shapes them. */
    private function buy(string $method, array $event = [], array $input = []): TestResponse
    {
        $response = $this->sendOrder($method, $event, $input);
        $this->sale = Sale::where('subdomain', $this->role->subdomain)->latest('id')->firstOrFail();

        return $response;
    }

    /** buy(), for an order that may not have become a sale. */
    private function sendOrder(string $method, array $event = [], array $input = [], float $price = 75): TestResponse
    {
        $made = $this->createEvent($this->role, $event + [
            'name' => 'Door Night',
            'tickets_enabled' => true,
            'payment_method' => $method,
            'ticket_currency_code' => self::currencyOf($method),
        ]);
        $ticket = $this->createTicket($made, ['type' => 'General', 'price' => $price, 'quantity' => 50]);

        return $this
            ->from($made->getGuestUrl($this->role->subdomain).'?tickets=true')
            ->post(route('event.checkout', ['subdomain' => $this->role->subdomain]), $input + [
                'event_id' => UrlUtils::encodeId($made->id),
                'event_date' => Carbon::parse($made->starts_at)->format('Y-m-d'),
                'name' => 'Door Buyer',
                'email' => 'door-buyer@gmail.com',
                'tickets' => [UrlUtils::encodeId($ticket->id) => 2],
            ]);
    }

    /** A sale waiting for its payment, with the session as a buyer's who has been away at the provider. */
    private function bought(string $method, array $event = [], array $input = []): Sale
    {
        $this->buy($method, $event, $input);
        $this->clean();

        return $this->sale;
    }

    /** A priced appointment booked on this gateway and not paid for. */
    private function booked(string $method): Sale
    {
        $type = $this->createAppointmentType($this->role, [
            'weekly_windows' => array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['start' => '09:00', 'end' => '17:00']]),
            'price' => 150, 'currency_code' => self::currencyOf($method), 'payment_method' => $method,
        ]);
        $slots = app(AppointmentService::class)->availableSlots($type, Carbon::now('America/New_York')->addDays(2)->format('Y-m-d'), 1);

        $this->postJson(route('appointments.book.store', ['subdomain' => $this->role->subdomain, 'typeSlug' => $type->slug]), [
            'name' => 'Door Guest', 'email' => 'door-guest@gmail.com', 'guest_timezone' => 'America/New_York',
            'slot' => $slots['days'][array_key_first($slots['days'])][0]['utc'],
        ])->assertOk();
        $this->sale = Sale::where('email', 'door-guest@gmail.com')->latest('id')->firstOrFail();
        $this->clean();

        return $this->sale;
    }

    /** Forget what the way here left: the session, the providers' calls, the locks, the audit and the counts. */
    private function clean(): void
    {
        session()->flush();
        AuditLog::query()->delete();
        MarketingDailyStat::query()->delete();
        $this->asked = $this->locks = [];
        $this->anotherBrowser();
        $this->sale = $this->sale?->fresh();
    }

    /** The address a provider was given for this sale, called back on. */
    private function doorUrl(string $door, ?Sale $sale = null, array $query = [], ?string $gateway = null): string
    {
        $sale ??= $this->sale;

        return '/payments/'.($gateway ?? $sale->payment_method).'/'.$door.'/'.UrlUtils::encodeId($sale->id)
            .'?'.http_build_query($query + ['secret' => $sale->secret]);
    }

    private function ticketPage(?Sale $sale = null, bool $embed = false): string
    {
        $sale ??= $this->sale;

        return route('ticket.view', ['event_id' => UrlUtils::encodeId($sale->event_id), 'secret' => $sale->secret]).($embed ? '?embed=true' : '');
    }

    private function bookingPage(string $query = ''): string
    {
        return route('appointments.manage', ['event_id' => UrlUtils::encodeId($this->sale->event_id), 'secret' => $this->sale->secret]).$query;
    }

    private function formPage(?Event $event = null): string
    {
        $event ??= $this->sale->event;

        return $event->getGuestUrl($this->sale->subdomain, $this->sale->event_date).'?tickets=true';
    }

    /** The cart's note of what was bought, as the session has always held it. */
    private function cartOf(Sale ...$sales): array
    {
        return array_map(fn (Sale $sale) => [
            'subdomain' => $sale->subdomain,
            'event_id' => UrlUtils::encodeId($sale->event_id),
            'event_date' => (string) $sale->event_date,
        ], array_values($sales));
    }

    /**
     * What a door answered and left behind, as one array. The parts that are what an untouched sale
     * and a quiet session have are left out, so a test names what the door did.
     */
    private function seen(TestResponse $response): array
    {
        $sale = $this->sale->fresh();
        $flashed = collect((array) session('_flash.old', []))->sort()->values()
            ->mapWithKeys(fn ($key) => [$key => session($key)]);
        $landed = session('purchase_landed');
        if ($landed !== null) {
            foreach ($landed as $at) {
                $this->assertIsInt($at);
                $this->assertLessThanOrEqual(5, abs(now()->getTimestamp() - $at));
            }
        }
        $page = str_contains((string) $response->headers->get('Content-Type'), 'text/html');
        $audit = AuditLog::where('model_type', 'Sale')->orderBy('id')->get()
            ->map(fn ($log) => $log->action.' '.($log->old_values['status'] ?? '').'>'.($log->new_values['status'] ?? '').' '.str_replace('event_id:'.$sale->event_id, 'E', (string) $log->metadata))
            // The order being taken is the checkout's own line, the same whatever the gateway.
            ->reject(fn ($line) => str_starts_with($line, 'sale.checkout '))->values()->all();

        return array_filter([
            'status' => $response->getStatusCode(),
            'to' => $response->headers->get('Location'),
            'type' => strtolower((string) $response->headers->get('Content-Type')) ?: null,
            'cache' => $response->headers->get('Cache-Control'),
            'body' => $response->isRedirection() || ($page && $response->isOk()) ? null : (string) $response->getContent(),
            'flash' => $flashed->except('_old_input')->all(),
            'typed' => $flashed->has('_old_input') ? (session('_old_input.email') ?? array_keys(session('_old_input'))) : null,
            'landed' => $landed === null ? null : array_keys($landed),
            'sale' => [$sale->status, $sale->transaction_reference, (float) $sale->payment_amount],
            'pending' => $sale->paypal_pending_at !== null,
            'sold' => $sale->event->appointment_type_id ? null : $sale->saleTickets()->first()?->ticket->soldCountFor((string) $sale->event_date),
            'audit' => $audit,
            'done' => (int) MarketingDailyStat::sum('gp_checkouts_done'),
            'reported' => collect(Exceptions::reported())->map(fn ($e) => str_replace('sale '.$sale->id, 'sale S', $e->getMessage()))->all(),
            'asked' => $this->asked,
        ], fn ($value) => ! in_array($value, [null, [], false, 0, ''], true));
    }

    /** @return array<string, mixed> */
    private function paypalCapture(array $over = []): array
    {
        return array_replace_recursive([
            'id' => 'CAPTURE000000001A',
            'status' => 'COMPLETED',
            'custom_id' => UrlUtils::encodeId($this->sale->id),
            'amount' => ['currency_code' => 'USD', 'value' => '150.00'],
        ], $over);
    }

    /** @return array<string, mixed> */
    private function paypalOrder(array $over = []): array
    {
        return ['id' => 'ORDER123', 'status' => 'COMPLETED', 'purchase_units' => [['payments' => ['captures' => [$this->paypalCapture($over)]]]]];
    }

    /** PayPal's account-level delivery, as it sends it. */
    private function paypalCalls(array $over = [], array $headers = [], ?string $body = null, ?string $to = null): TestResponse
    {
        $body ??= json_encode(array_replace_recursive([
            'id' => 'WH-EVT-1',
            'event_version' => '1.0',
            'resource_type' => 'capture',
            'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
            'resource' => $this->paypalCapture(),
        ], $over), JSON_UNESCAPED_SLASHES);

        return $this->call('POST', $to ?? '/payments/paypal/webhook', [], [], [], $headers + [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => '*/*',
            'HTTP_USER_AGENT' => 'PayPal/AUHD-214.0-58682446',
            'HTTP_PAYPAL_CERT_URL' => 'https://api.sandbox.paypal.com/v1/notifications/certs/CERT-1',
            'HTTP_PAYPAL_TRANSMISSION_ID' => 'txn-1',
            'HTTP_PAYPAL_TRANSMISSION_TIME' => '2026-12-29T10:00:00Z',
            'HTTP_PAYPAL_TRANSMISSION_SIG' => 'sig+/=',
            'HTTP_PAYPAL_AUTH_ALGO' => 'SHA256withRSA',
        ], $body);
    }

    /** @return array<string, mixed> a link as Razorpay's API returns it, paid */
    private function razorpayLink(array $over = []): array
    {
        $sale = UrlUtils::encodeId($this->sale->id);

        return $over + [
            'id' => 'plink_door',
            'status' => 'paid',
            'currency' => 'INR',
            'amount' => 15000,
            'amount_paid' => 15000,
            'reference_id' => $sale.'-abcd1234',
            'notes' => ['sale_id' => $sale],
            'payments' => [['payment_id' => 'pay_DoorPayment001', 'status' => 'captured', 'amount' => 15000]],
        ];
    }

    /** Razorpay's account-level delivery, signed over the body exactly as sent. */
    private function razorpayCalls(array $over = [], ?string $signature = null, ?string $body = null): TestResponse
    {
        $body ??= json_encode(array_replace_recursive([
            'entity' => 'event',
            'event' => 'payment_link.paid',
            'payload' => [
                'payment_link' => ['entity' => $this->razorpayLink()],
                'payment' => ['entity' => ['id' => 'pay_DoorPayment001', 'description' => " Door Night \u{0915} ", 'notes' => [], 'error_code' => null]],
            ],
        ], $over), JSON_PRETTY_PRINT);

        return $this->call('POST', '/payments/razorpay/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => '*/*',
            'HTTP_X_RAZORPAY_SIGNATURE' => $signature ?? hash_hmac('sha256', $body, self::RAZORPAY_WEBHOOK_SECRET),
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_1',
        ], $body);
    }

    /** What Razorpay puts on the callback address, signed. */
    private function razorpayReturn(array $over = []): array
    {
        $query = $over + [
            'razorpay_payment_id' => 'pay_DoorPayment001',
            'razorpay_payment_link_id' => 'plink_door',
            'razorpay_payment_link_reference_id' => UrlUtils::encodeId($this->sale->id).'-abcd1234',
            'razorpay_payment_link_status' => 'paid',
        ];

        return $query + ['razorpay_signature' => hash_hmac('sha256', implode('|', [
            $query['razorpay_payment_link_id'], $query['razorpay_payment_link_reference_id'],
            $query['razorpay_payment_link_status'], $query['razorpay_payment_id'],
        ]), self::RAZORPAY_KEY_SECRET)];
    }

    /** An ITN as Payfast builds one: its own order of fields, empty ones sent, the passphrase as a suffix. */
    private function itn(array $over = [], string $passphrase = self::PAYFAST_PASSPHRASE): string
    {
        $body = http_build_query($over + [
            'm_payment_id' => UrlUtils::encodeId($this->sale->id),
            'pf_payment_id' => '2579',
            'payment_status' => 'COMPLETE',
            'item_name' => ' Door Night ',
            'item_description' => '',
            'amount_gross' => '150.00',
            'amount_fee' => '-4.60',
            'amount_net' => '145.40',
            'custom_str1' => '',
            'name_first' => 'Door Buyer',
            'name_last' => '',
            'email_address' => 'door-buyer@gmail.com',
            'merchant_id' => '10000100',
        ]);

        return $body.'&signature='.md5($body.'&passphrase='.urlencode($passphrase));
    }

    private function payfastCalls(string $body, ?string $to = null, array $server = []): TestResponse
    {
        return $this->call('POST', $to ?? '/payments/payfast/webhook/'.UrlUtils::encodeId($this->sale->id), [], [], [],
            $server + ['CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_ACCEPT' => '*/*', 'REMOTE_ADDR' => '127.0.0.1'], $body);
    }
}
