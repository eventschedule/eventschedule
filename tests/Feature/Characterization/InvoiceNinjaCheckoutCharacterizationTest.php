<?php

namespace Tests\Feature\Characterization;

use App\Exceptions\InvoiceNinjaException;
use App\Models\GiftCard;
use App\Models\User;
use App\Services\Payments\InvoiceNinja;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Characterization\Concerns\SeesPaymentDoors;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins the Invoice Ninja checkout: where the buyer is sent (the invoice itself, their ticket page
 * when the invoice went out by email, or the shared payment link), what the sale is given, and that
 * an order counts as placed once its invoice exists, whatever happens after.
 *
 * The client speaks curl and not Laravel's HTTP client, so Http::fake() cannot stand in for it. This
 * class runs its own Invoice Ninja: a PHP server on this machine's loopback, which answers from a
 * file the test writes and notes what it was asked. Nothing leaves the machine.
 */
class InvoiceNinjaCheckoutCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SeesPaymentDoors;

    private const INVOICE_PAGE = 'https://ninja.example.org/client/invoice/key1';

    private const LINK_PAGE = 'https://ninja.example.org/client/subscriptions/sub1/purchase';

    /** @var resource|null */
    private static $server = null;

    private static string $dir = '';

    private static int $port = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::$dir = sys_get_temp_dir().'/es-ninja-'.bin2hex(random_bytes(6));
        mkdir(self::$dir, 0700);
        file_put_contents(self::$dir.'/router.php', <<<'ROUTER'
            <?php
            $what = $_SERVER['REQUEST_METHOD'].' '.substr($_SERVER['REQUEST_URI'], strlen('/api/v1/'));
            file_put_contents(__DIR__.'/asked', json_encode([$what, json_decode(file_get_contents('php://input'), true)])."\n", FILE_APPEND);
            $answer = json_decode(file_get_contents(__DIR__.'/answers'), true)[strtok($what, '?')] ?? null;
            if (isset($answer['fails'])) {
                http_response_code($answer['fails']);
                foreach ($answer['headers'] ?? [] as $header) {
                    header($header);
                }
                echo $answer['says'] ?? '{"message": "No"}';
                exit;
            }
            http_response_code($answer === null ? 500 : 200);
            header('Content-Type: application/json');
            echo json_encode($answer === null ? ['message' => 'Ninja is down'] : ['data' => $answer]);
            ROUTER);

        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $quiet = ['file', self::$dir.'/log', 'a'];
        self::$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.self::$port, self::$dir.'/router.php'], [['file', '/dev/null', 'r'], $quiet, $quiet], $pipes);

        for ($i = 0; $i < 100; $i++) {
            if ($up = @fsockopen('127.0.0.1', self::$port, $code, $message, 1)) {
                fclose($up);

                return;
            }
            usleep(50000);
        }
        self::fail('The stand-in for Invoice Ninja did not start.');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            self::$server = null;
        }
        array_map('unlink', glob(self::$dir.'/*') ?: []);
        @rmdir(self::$dir);

        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->connectEverything();
        $this->ninja('invoice');
        $this->says();
    }

    private function ninja(string $mode): void
    {
        $this->owner->forceFill([
            'invoiceninja_api_key' => 'ninja-key',
            'invoiceninja_api_url' => 'http://127.0.0.1:'.self::$port,
            'invoiceninja_webhook_secret' => 'ninja-webhook-secret',
            'invoiceninja_mode' => $mode,
        ])->save();
    }

    /** What Invoice Ninja answers from here on; null for a call that fails, ['fails' => status] for one that fails so. */
    private function says(array $over = []): void
    {
        file_put_contents(self::$dir.'/answers', json_encode($over + [
            'GET clients' => [],
            'POST clients' => ['id' => 'client1'],
            'POST companies/current' => ['settings' => ['enable_client_portal_password' => false]],
            'POST invoices' => ['id' => 'inv1', 'amount' => 150, 'invitations' => [['link' => self::INVOICE_PAGE]]],
            'POST products' => ['id' => 'prod1'],
            'POST subscriptions' => ['id' => 'sub1', 'purchase_page' => self::LINK_PAGE],
        ]));
        file_put_contents(self::$dir.'/asked', '');
    }

    /** @return list<array{0: string, 1: ?array}> */
    private function heard(): array
    {
        return array_map(fn ($line) => json_decode($line, true), file(self::$dir.'/asked', FILE_IGNORE_NEW_LINES));
    }

    private function client(string $contact = 'door-buyer@gmail.com'): array
    {
        return ['GET clients' => [['id' => 'client7', 'settings' => ['currency_id' => '1'], 'contacts' => [['email' => $contact]]]]];
    }

    private function sent(array $over = []): array
    {
        $expected = $over + [
            'status' => 302, 'type' => 'text/html; charset=utf-8', 'cache' => 'no-cache, private', 'to' => self::INVOICE_PAGE,
            'sale' => ['unpaid', 'inv1', 150.0], 'sold' => 2, 'done' => 1,
        ];
        ksort($expected);

        return array_filter($expected, fn ($value) => $value !== null);
    }

    private function left($response): array
    {
        $seen = $this->seen($response);
        ksort($seen);

        return $seen;
    }

    private const FOUND = 'GET clients?is_deleted=false&email=door-buyer%40gmail.com';

    private const COMPANY = 'POST companies/current?include=webhooks';

    public function test_a_new_client_is_sent_to_the_invoice(): void
    {
        $response = $this->buy('invoiceninja', input: ['embed' => 'true']);

        // Counted from outside an embed only, as every landing is.
        $this->assertSame($this->sent(['done' => null]), $this->left($response));
        $this->assertSame([self::FOUND, 'POST clients', 'POST invoices?mark_sent=true'], array_column($this->heard(), 0));
        [, $client, $invoice] = array_column($this->heard(), 1);
        $this->assertSame(['first_name' => 'Door', 'last_name' => 'Buyer', 'email' => 'door-buyer@gmail.com'], $client['contacts'][0]);
        $this->assertSame('client1', $invoice['client_id']);
        $this->assertSame([['product_key' => 'General', 'notes' => 'General', 'quantity' => 2, 'cost' => '75.000']], $invoice['line_items']);

        // The amount is the invoice's own, which is what its payment is checked against.
        $this->says(['POST invoices' => ['id' => 'inv2', 'amount' => 163.5, 'invitations' => [['link' => self::INVOICE_PAGE]]]]);
        $this->assertSame($this->sent(['sale' => ['unpaid', 'inv2', 163.5]]), $this->left($this->buy('invoiceninja')));
    }

    public function test_a_client_who_exists_is_mailed_the_invoice_and_sees_their_ticket(): void
    {
        $this->says($this->client());
        $response = $this->buy('invoiceninja');

        // No landing is marked and no cart is emptied: this rail leaves by its own redirects.
        $this->assertSame($this->sent(['to' => $this->ticketPage()]), $this->left($response));
        $this->assertSame([self::FOUND, self::COMPANY, 'POST invoices?send_email=true'], array_column($this->heard(), 0));
        $this->assertSame('client7', $this->heard()[2][1]['client_id']);

        $response = $this->buy('invoiceninja', input: ['embed' => 'true']);
        $this->assertSame($this->ticketPage(embed: true), $response->headers->get('Location'));

        // Behind a password of their own the invoice may be shown.
        $this->says($this->client() + ['POST companies/current' => ['settings' => ['enable_client_portal_password' => true]]]);
        $this->assertSame(self::INVOICE_PAGE, $this->buy('invoiceninja')->headers->get('Location'));
        $this->assertSame([self::FOUND, self::COMPANY, 'POST invoices?mark_sent=true'], array_column($this->heard(), 0));
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function visitors(): array
    {
        return ['the client' => ['door-buyer@gmail.com', true], 'somebody else' => ['somebody-else@gmail.com', false]];
    }

    /** Somebody signed in who has not proven their address never gets as far as a checkout (EnsureEmailIsVerified). */
    #[DataProvider('visitors')]
    public function test_only_the_client_signed_in_is_shown_an_invoice_of_a_client_who_exists(string $email, bool $shown): void
    {
        $this->actingAs(User::factory()->create(['email' => $email]));
        $this->says($this->client());
        $response = $this->buy('invoiceninja');

        $this->assertSame($shown ? self::INVOICE_PAGE : $this->ticketPage(), $response->headers->get('Location'));
        $this->assertSame($shown ? [self::FOUND, 'POST invoices?mark_sent=true'] : [self::FOUND, self::COMPANY, 'POST invoices?send_email=true'], array_column($this->heard(), 0));
    }

    /** @return array<string, array{0: array}> what Invoice Ninja says when no invoice was made */
    public static function madeNothing(): array
    {
        return [
            'the client cannot be looked up' => [['GET clients' => null]],
            'the client cannot be made' => [['POST clients' => null]],
            'the invoice is refused' => [['POST invoices' => ['fails' => 422]]],
            'the key is refused' => [['POST invoices' => ['fails' => 403]]],
            'something in front of it says no' => [['POST invoices' => ['fails' => 403, 'says' => '<html>Blocked</html>']]],
            'the address has moved' => [['POST invoices' => ['fails' => 301, 'headers' => ['Location: https://elsewhere.example.org/api/v1/invoices']]]],
        ];
    }

    #[DataProvider('madeNothing')]
    public function test_an_invoice_that_was_not_made_goes_back_with_what_was_typed_and_frees_the_seats(array $says): void
    {
        $this->says($says);
        $response = $this->buy('invoiceninja');

        $this->assertSame($this->sent([
            'to' => $this->formPage(), 'flash' => ['error' => __('messages.error')], 'typed' => 'door-buyer@gmail.com',
            'sale' => ['expired', null, 150.0], 'sold' => null, 'audit' => ['sale.expired unpaid>expired invoiceninja_invoice_failed:E'], 'done' => null,
        ]), $this->left($response));
    }

    /** @return array<string, array{0: array}> what Invoice Ninja says when it may have made one, and mailed it */
    public static function mayHaveMadeOne(): array
    {
        return [
            'it broke' => [['fails' => 500]],
            'something in front of it gave up waiting' => [['fails' => 504, 'says' => '<html>Gateway Time-out</html>']],
            'it gave up waiting itself' => [['fails' => 408]],
            'the answer was cut off' => [['fails' => 200, 'says' => '{"data": {', 'headers' => ['Content-Length: 5000']]],
            'the answer cannot be read' => [['fails' => 200, 'says' => 'made it']],
            'the answer names no invoice' => [['amount' => 150]],
        ];
    }

    /** The buyer may be looking at that invoice in their mail, so its seats are not anybody else's. */
    #[DataProvider('mayHaveMadeOne')]
    public function test_an_invoice_that_may_have_been_made_keeps_its_seats(array $says): void
    {
        $this->says(['POST invoices' => $says] + $this->client());
        $response = $this->buy('invoiceninja');

        $this->assertSame($this->sent([
            'to' => $this->formPage(), 'flash' => ['error' => __('messages.error')], 'typed' => 'door-buyer@gmail.com',
            'sale' => ['unpaid', null, 150.0], 'done' => null,
        ]), $this->left($response));

        // Its payment names an invoice no sale has. The invoice comes with it, and in the notes we wrote
        // on it is the address of the ticket it was made for.
        $asked = collect($this->heard())->last(fn ($call) => str_starts_with($call[0], 'POST invoices'))[1];
        $paid = ['paymentables' => [['invoice_id' => 'inv-lost', 'amount' => 150]]];
        $this->postJson(route('invoiceninja.webhook', ['secret' => 'ninja-webhook-secret']), $paid)->assertStatus(400);
        $this->assertSame(['unpaid', null], [$this->sale->fresh()->status, $this->sale->fresh()->transaction_reference]);

        $paid += ['invoices' => [['id' => 'inv-other', 'public_notes' => ''], ['id' => 'inv-lost', 'public_notes' => $asked['public_notes']]]];
        $this->postJson(route('invoiceninja.webhook', ['secret' => 'ninja-webhook-secret']), $paid)->assertOk();
        $this->assertSame(['paid', 'inv-lost'], [$this->sale->fresh()->status, $this->sale->fresh()->transaction_reference]);
    }

    /** An invoice paid after its sale was let go, however it came to be: the seats given back are not sold again. */
    public function test_an_invoice_paid_after_its_sale_was_let_go_does_not_take_the_seats_back(): void
    {
        $this->buy('invoiceninja');
        $this->sale->fresh()->update(['status' => 'expired']);
        $this->postJson(route('invoiceninja.webhook', ['secret' => 'ninja-webhook-secret']), ['paymentables' => [['invoice_id' => 'inv1', 'amount' => 150]]])->assertOk();

        $this->assertSame(['expired', 0], [$this->sale->fresh()->status, $this->sale->saleTickets()->first()->ticket->soldCountFor((string) $this->sale->event_date)]);
    }

    public function test_a_call_that_never_got_there_made_nothing(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $closed = substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        foreach ([[false, 'http://127.0.0.1:'.$closed], [false, 'ftp://ninja.example.org'], [true, 'http://127.0.0.1:'.self::$port]] as [$hosted, $url]) {
            config(['app.hosted' => $hosted]);
            try {
                (new InvoiceNinja('ninja-key', $url))->createInvoice('client1', [], 'qr');
                $this->fail('Nothing was thrown for '.$url);
            } catch (InvoiceNinjaException $e) {
                $this->assertTrue($e->nothingWasMade(), $url.': '.$e->getMessage());
            }
        }
        $this->assertSame([], $this->heard());

        // Read off curl's own codes, because waiting for a real timeout takes half a minute: one code
        // stands for a connection that never opened and for an answer that never came.
        $neverSent = fn (int $code) => (new \ReflectionMethod(InvoiceNinja::class, 'neverSent'))->invoke(null, $code);
        $this->assertSame(
            [6 => true, 7 => true, 60 => true, 18 => false, 28 => false, 52 => false, 56 => false],
            array_combine($codes = [6, 7, 60, 18, 28, 52, 56], array_map($neverSent, $codes)),
        );
    }

    public function test_an_order_whose_invoice_was_made_is_counted_even_when_the_page_after_it_fails(): void
    {
        $this->says(['POST invoices' => ['id' => 'inv1', 'amount' => 150]]);
        $response = $this->buy('invoiceninja');

        $this->assertSame($this->sent(['to' => $this->formPage(), 'flash' => ['error' => __('messages.error')], 'typed' => 'door-buyer@gmail.com']), $this->left($response));
    }

    public function test_the_payment_link_is_made_once_and_every_buyer_sent_to_it(): void
    {
        $this->ninja('payment_link');
        $response = $this->buy('invoiceninja');

        // Not an order placed: what is bought is chosen on the link's own page, so nothing is owed or held yet.
        $this->assertSame($this->sent(['to' => self::LINK_PAGE.'/v3', 'sale' => ['unpaid', 'sub:sub1', 0.0], 'sold' => null, 'done' => null]), $this->left($response));
        $this->assertSame(['POST products', 'POST subscriptions'], array_column($this->heard(), 0));
        $this->assertSame([
            'post_purchase_url' => route('invoiceninja.event_purchase_webhook', ['event' => UrlUtils::encodeId($this->sale->event_id)]),
            'post_purchase_rest_method' => 'post',
            'post_purchase_headers' => ['X-Webhook-Secret' => 'ninja-webhook-secret'],
        ], $this->heard()[1][1]['webhook_configuration']);
        $this->assertSame(['sub1', self::LINK_PAGE, 'prod1'], [$this->sale->event->invoiceninja_subscription_id, $this->sale->event->invoiceninja_subscription_url, $this->sale->event->tickets()->first()->invoiceninja_product_id]);

        // The next buyer of the same event: the same link, and Invoice Ninja is not asked.
        $this->clean();
        $this->says();
        $event = $this->sale->event;
        $this->from($this->formPage())->post(route('event.checkout', ['subdomain' => $this->role->subdomain]), [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $this->sale->event_date, 'name' => 'Next Buyer', 'email' => 'next-buyer@gmail.com',
            'tickets' => [UrlUtils::encodeId($event->tickets()->first()->id) => 1],
        ])->assertRedirect(self::LINK_PAGE.'/v3');
        $this->assertSame([], $this->heard());
    }

    public function test_a_payment_link_that_cannot_be_made_becomes_an_invoice(): void
    {
        $this->ninja('payment_link');
        $this->says(['POST subscriptions' => null] + $this->client());
        $response = $this->buy('invoiceninja', input: ['embed' => 'true']);

        $this->assertSame($this->sent(['to' => $this->ticketPage(embed: true), 'sold' => null, 'done' => null]), $this->left($response));
        $this->assertSame(['POST products', 'POST subscriptions', self::FOUND, self::COMPANY, 'POST invoices?send_email=true'], array_column($this->heard(), 0));
    }

    private function buyCard(): TestResponse
    {
        $this->role->forceFill([
            'gift_cards_enabled' => true, 'gift_card_amounts' => [50], 'gift_card_currency_code' => 'USD', 'gift_card_payment_method' => 'invoiceninja',
        ])->save();
        $page = route('gift_card.purchase', ['subdomain' => $this->role->subdomain]);

        return $this->from($page)->post($page, [
            'amount' => '50', 'purchaser_name' => 'Door Buyer', 'purchaser_email' => 'door-buyer@gmail.com', 'send_to_self' => '1',
        ]);
    }

    public function test_a_gift_card_is_sent_to_its_invoice(): void
    {
        $this->buyCard()->assertRedirect(self::INVOICE_PAGE);

        $card = GiftCard::sole();
        $this->assertSame(['unpaid', 'inv1', 'invoiceninja'], [$card->status, $card->transaction_reference, $card->payment_method]);
        $this->assertSame([self::FOUND, 'POST clients', 'POST invoices?mark_sent=true'], array_column($this->heard(), 0));
        $sold = __('messages.gift_card').' - '.$this->role->name;
        $invoice = $this->heard()[2][1];
        $this->assertSame(
            ['client1', $sold, 'gift_card_id: '.UrlUtils::encodeId($card->id), [['product_key' => __('messages.gift_card'), 'notes' => $sold, 'quantity' => 1, 'cost' => 50]]],
            [$invoice['client_id'], $invoice['public_notes'], $invoice['private_notes'], $invoice['line_items']],
        );

        // A client they have already is billed as they are, and shown the invoice at once.
        $this->says($this->client());
        $this->buyCard()->assertRedirect(self::INVOICE_PAGE);
        $this->assertSame([self::FOUND, 'POST invoices?mark_sent=true'], array_column($this->heard(), 0));
        $this->assertSame('client7', $this->heard()[1][1]['client_id']);
    }

    /** The buyer goes back to the form with what they typed, and the card is given up when nothing can be paid for it. */
    public function test_a_gift_card_whose_purchase_did_not_start_is_given_up_unless_it_may_be_paid(): void
    {
        $noPage = ['POST invoices' => ['id' => 'inv9', 'amount' => 50, 'invitations' => []]];
        foreach ([
            'their clients cannot be read' => [['GET clients' => null], 'cancelled', null],
            'the client is refused' => [['POST clients' => null], 'cancelled', null],
            'the invoice is refused' => [['POST invoices' => ['fails' => 422]], 'cancelled', null],
            'an error of its own' => [['POST invoices' => ['fails' => 500]], 'unpaid', null],
            'an answer cut off' => [['POST invoices' => ['fails' => 200, 'says' => '{"data": {"id": "in']], 'unpaid', null],
            'an invoice with no page' => [$noPage, 'unpaid', 'inv9'],
        ] as $what => [$says, $status, $reference]) {
            $this->says($says);
            $this->buyCard()->assertRedirect(route('gift_card.purchase', ['subdomain' => $this->role->subdomain]))
                ->assertSessionHas('error', __('messages.error'))->assertSessionHasInput('purchaser_email', 'door-buyer@gmail.com');

            $card = GiftCard::latest('id')->first();
            $this->assertSame([$status, $reference], [$card->status, $card->transaction_reference], $what);
        }
    }

    /** What Invoice Ninja says of a paid invoice, sending the invoice along. */
    private function invoicePaid(string $invoiceId, ?string $notes, float $amount = 50): TestResponse
    {
        return $this->withHeaders(['X-Webhook-Secret' => 'ninja-webhook-secret'])->postJson(route('invoiceninja.webhook'), [
            'paymentables' => [['invoice_id' => $invoiceId, 'amount' => $amount]],
            'invoices' => [['id' => $invoiceId, 'public_notes' => 'Gift card', 'private_notes' => $notes]],
        ]);
    }

    public function test_a_gift_card_is_issued_by_an_invoice_we_never_heard_was_made(): void
    {
        $this->says(['POST invoices' => ['fails' => 500]]);
        $this->buyCard();
        $card = GiftCard::sole();
        $notes = $this->heard()[2][1]['private_notes'];

        // Not somebody else's word, nor a card nobody named, nor one sold another way.
        $this->invoicePaid('inv5', null)->assertStatus(400);
        $this->invoicePaid('inv5', 'gift_card_id: '.UrlUtils::encodeId($card->id + 100))->assertStatus(400);
        $card->update(['payment_method' => 'cash']);
        $this->invoicePaid('inv5', $notes)->assertStatus(400);
        $card->update(['payment_method' => 'invoiceninja']);
        $this->role->forceFill(['user_id' => User::factory()->create()->id])->save();
        $this->invoicePaid('inv5', $notes)->assertStatus(400);
        $this->role->forceFill(['user_id' => $this->owner->id])->save();
        $this->assertSame(['unpaid', null], [$card->fresh()->status, $card->fresh()->transaction_reference]);

        $this->invoicePaid('inv5', $notes)->assertOk();
        $this->assertSame(['active', 'inv5'], [$card->fresh()->status, $card->fresh()->transaction_reference]);

        // A copy of that invoice, made and paid later, is no second payment for the card.
        $this->invoicePaid('inv6', $notes)->assertStatus(400);
        $this->assertSame('inv5', $card->fresh()->transaction_reference);
    }

    public function test_an_unheard_invoice_that_does_not_match_its_gift_card_waits_for_the_owner(): void
    {
        $this->says(['POST invoices' => ['fails' => 500]]);
        $this->buyCard();
        $this->invoicePaid('inv5', $this->heard()[2][1]['private_notes'], 40)->assertOk();

        $this->assertSame(['amount_mismatch', 'inv5'], [GiftCard::sole()->status, GiftCard::sole()->transaction_reference]);
    }
}
