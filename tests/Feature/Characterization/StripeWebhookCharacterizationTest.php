<?php

namespace Tests\Feature\Characterization;

use App\Models\AuditLog;
use App\Models\BoostPartner;
use App\Models\BoostStatement;
use App\Models\GiftCard;
use App\Models\Sale;
use App\Models\SaleInstallmentPlan;
use App\Services\Admin\UsageTrackingService;
use App\Services\Promotions\BoostStatementService;
use App\Services\Ticketing\InstallmentService;
use App\Services\Ticketing\SaleSettlementService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * StripeController::webhook(), pinned before the method is shaped into named steps
 * (docs/REFACTOR_PLAN.md, lane 14l): which secret an event must be signed with and what that says
 * about it, which of a payment's readings wins (a partner's fee, a part of a plan, a ticket sale, a
 * gift card), and what each is handed. Every event here is signed with a secret of the test's own
 * and nothing reaches Stripe: the two services that would call it are stood in for.
 *
 * StripeSaleWebhookAccountTest, InstallmentWebhookTest and GiftCardTest hold what happens next.
 */
class StripeWebhookCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const CONNECT = 'whsec_test_webhook_connect';

    private const PLATFORM = 'whsec_test_webhook_platform';

    private const MERCHANT = 'acct_webhook_merchant';

    private const PAYMENT = 'payment_intent.succeeded';

    private const SESSION = 'checkout.session.completed';

    /** Every sale handed to the settlement, with the rest of what it was handed. */
    private array $settled = [];

    /** Every installment payment, the same way. */
    private array $parts = [];

    /** Every card swap, as [plan id, setup intent]. */
    private array $cards = [];

    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.stripe.webhook_secret' => self::CONNECT,
            'services.stripe_platform.webhook_secret' => self::PLATFORM,
        ]);
        Http::preventStrayRequests();
        Mail::fake();

        Events::listen(MessageLogged::class, function (MessageLogged $log) {
            if (in_array($log->level, ['warning', 'error'], true)) {
                $this->logged[] = [$log->level, $log->message, $log->context];
            }
        });
    }

    /** Stand in for the settlement, so what the webhook hands it can be read. */
    private function watchSettlement(): void
    {
        $this->mock(SaleSettlementService::class)->shouldReceive('settle')->andReturnUsing(function (Sale $sale, ...$rest) {
            $this->settled[] = [$sale->id, ...$rest];

            return 'paid';
        });
    }

    private function watchInstallments(): void
    {
        $mock = $this->partialMock(InstallmentService::class);
        $mock->shouldReceive('settle')->andReturnUsing(function ($plan, $part, ...$rest) {
            $this->parts[] = [$plan->id, $part?->id, ...$rest];

            return 'paid';
        });
        $mock->shouldReceive('retrievePaymentIntent')->andReturnNull();
        $mock->shouldReceive('applyCardUpdate')->andReturnUsing(function ($plan, $setupIntent) {
            $this->cards[] = [$plan->id, $setupIntent];

            return true;
        });
    }

    private function sale(?string $account = self::MERCHANT, array $attrs = [], string $currency = 'USD'): Sale
    {
        $owner = $this->createOwner();
        $owner->stripe_account_id = $account;
        $owner->save();
        $role = $this->createRole($owner);
        $event = $this->createEvent($role, ['tickets_enabled' => true, 'payment_method' => 'stripe', 'ticket_currency_code' => $currency]);

        return $this->createSale($event, $role, $attrs + [
            'payment_amount' => 25, 'payment_method' => 'stripe', 'status' => 'unpaid', 'email' => 'buyer@gmail.com',
        ], $this->createTicket($event, ['price' => 25, 'quantity' => 50]))->fresh();
    }

    private function plan(?string $account = self::MERCHANT): SaleInstallmentPlan
    {
        $sale = $this->sale($account, ['payment_amount' => 1000]);
        $sale->event->forceFill(['installments_enabled' => true, 'installment_count' => 4, 'starts_at' => now()->addMonths(6)])->save();
        $plan = app(InstallmentService::class)->createPlan($sale, $sale->event->fresh(), 1000.00, 'USD');
        $plan->update(['stripe_account_id' => $account]);

        return $plan->fresh('installments');
    }

    private function giftCard(?string $account = self::MERCHANT): GiftCard
    {
        $owner = $this->createOwner();
        $owner->stripe_account_id = $account;
        $owner->save();

        $card = new GiftCard;
        $card->forceFill([
            'role_id' => $this->createRole($owner)->id, 'code' => GiftCard::generateCode(), 'secret' => strtolower(Str::random(32)),
            'amount' => 50, 'remaining_amount' => 50, 'currency_code' => 'USD', 'status' => 'unpaid', 'payment_method' => 'stripe',
            'purchaser_name' => 'Alice Buyer', 'purchaser_email' => 'alice@test.dev', 'recipient_name' => 'Bob Recipient', 'recipient_email' => 'bob@test.dev',
        ])->save();

        return $card->fresh();
    }

    private function statement(string $status = 'pending'): BoostStatement
    {
        $partner = new BoostPartner;
        $partner->forceFill(['user_id' => $this->createOwner()->id, 'enabled_at' => now(), 'fee_rate' => 0.2, 'ad_account_currency' => 'USD', 'ad_account_timezone' => 'UTC'])->save();
        $statement = new BoostStatement;
        $statement->forceFill(['boost_partner_id' => $partner->id, 'period' => '2026-10', 'currency' => 'USD', 'total_fee' => 9.2, 'status' => $status])->save();

        return $statement->fresh();
    }

    private function deliver(string $payload, ?string $secret): TestResponse
    {
        $time = time();
        $headers = ['CONTENT_TYPE' => 'application/json'];
        if ($secret !== null) {
            $headers['HTTP_STRIPE_SIGNATURE'] = 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$payload, $secret);
        }

        return $this->call('POST', route('stripe.webhook'), [], [], [], $headers, $payload);
    }

    private function send(string $type, array $object, string $secret = self::CONNECT, ?string $account = self::MERCHANT): void
    {
        $event = ['id' => 'evt_1', 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]];
        if ($account !== null) {
            $event['account'] = $account;
        }

        $response = $this->deliver(json_encode($event), $secret);

        $response->assertOk();
        $this->assertSame(['status' => 'success'], $response->json());
    }

    private function payment(array $metadata, array $more = []): array
    {
        return $more + ['id' => 'pi_1', 'object' => 'payment_intent', 'amount' => 2500, 'currency' => 'usd', 'metadata' => $metadata];
    }

    private function checkout(array $metadata, array $more = []): array
    {
        return $more + [
            'id' => 'cs_1', 'object' => 'checkout.session', 'payment_status' => 'paid', 'payment_intent' => 'pi_1',
            'amount_total' => 2500, 'currency' => 'usd', 'metadata' => $metadata,
        ];
    }

    private function id(object $model): string
    {
        return UrlUtils::encodeId($model->id);
    }

    // The signature

    public static function badSignatures(): array
    {
        $good = '{"id":"evt_1","object":"event","type":"unknown"}';

        return [
            'no secrets at all' => [null, null, $good, 'anything', 'Invalid signature'],
            'signed by a stranger' => [self::CONNECT, self::PLATFORM, $good, 'whsec_stranger', 'Invalid signature'],
            'signed by a stranger, Connect only' => [self::CONNECT, null, $good, 'whsec_stranger', 'Invalid signature'],
            'signed by a stranger, platform only' => [null, self::PLATFORM, $good, 'whsec_stranger', 'Invalid signature'],
            'not signed' => [self::CONNECT, self::PLATFORM, $good, null, 'Invalid signature'],
            'not JSON, Connect' => [self::CONNECT, self::PLATFORM, '{not json', self::CONNECT, 'Invalid payload'],
            'not JSON, platform' => [null, self::PLATFORM, '{not json', self::PLATFORM, 'Invalid payload'],
            'not JSON, no Connect match' => [self::CONNECT, self::PLATFORM, '{not json', self::PLATFORM, 'Invalid payload'],
        ];
    }

    #[DataProvider('badSignatures')]
    public function test_an_event_we_cannot_trust_is_refused(?string $connect, ?string $platform, string $payload, ?string $signedWith, string $error): void
    {
        config(['services.stripe.webhook_secret' => $connect, 'services.stripe_platform.webhook_secret' => $platform]);

        $response = $this->deliver($payload, $signedWith);

        $response->assertStatus(400);
        $this->assertSame(['error' => $error], $response->json());
    }

    public static function secrets(): array
    {
        return [
            'both, signed by Connect' => [self::CONNECT, self::PLATFORM, self::CONNECT, true],
            'both, signed by the platform' => [self::CONNECT, self::PLATFORM, self::PLATFORM, false],
            'platform only' => [null, self::PLATFORM, self::PLATFORM, false],
            'Connect only' => [self::CONNECT, null, self::CONNECT, true],
            'one secret for both' => [self::CONNECT, self::CONNECT, self::CONNECT, true],
        ];
    }

    #[DataProvider('secrets')]
    public function test_the_secret_says_which_rail_an_event_came_by(?string $connect, ?string $platform, string $signedWith, bool $viaConnect): void
    {
        config(['services.stripe.webhook_secret' => $connect, 'services.stripe_platform.webhook_secret' => $platform]);
        $this->watchSettlement();

        // A sale on a connected account settles by the Connect rail alone.
        $this->send(self::PAYMENT, $this->payment(['sale_id' => $this->id($this->sale())]), $signedWith);

        $this->assertCount($viaConnect ? 1 : 0, $this->settled);
    }

    public function test_any_other_event_is_answered_and_ignored(): void
    {
        $this->watchSettlement();

        $this->send('payment_intent.payment_failed', $this->payment(['sale_id' => $this->id($this->sale())]));
        $this->send('charge.refunded', $this->payment(['sale_id' => $this->id($this->sale())]));

        $this->assertSame([], $this->settled);
    }

    // payment_intent.succeeded

    public function test_a_payment_is_handed_to_the_settlement(): void
    {
        $this->watchSettlement();
        $sale = $this->sale();

        $this->send(self::PAYMENT, $this->payment(['sale_id' => $this->id($sale)]));

        $this->assertSame([[$sale->id, 'pi_1', 25.0, 'stripe', UsageTrackingService::STRIPE_PAYMENT]], $this->settled);
        $this->assertSame([], $this->logged);
    }

    public static function currencies(): array
    {
        return [['USD', 'usd', 25], ['JPY', 'jpy', 2500]];
    }

    #[DataProvider('currencies')]
    public function test_the_amount_is_read_in_the_events_currency_on_both_events(string $currency, string $paid, int $amount): void
    {
        $this->watchSettlement();
        $sale = $this->sale(null, [], $currency);

        $this->send(self::PAYMENT, $this->payment(['sale_id' => $this->id($sale)], ['currency' => $paid]), self::PLATFORM, null);
        $this->send(self::SESSION, $this->checkout(['sale_id' => $this->id($sale)], ['currency' => $paid]), self::PLATFORM, null);

        $this->assertEquals([$amount, $amount], array_column($this->settled, 2));
    }

    public function test_a_payment_finds_its_sale_by_the_reference_first(): void
    {
        $this->watchSettlement();
        $stamped = $this->sale(attrs: ['transaction_reference' => 'pi_1']);
        $named = $this->sale();

        $this->send(self::PAYMENT, $this->payment(['sale_id' => $this->id($named)]));
        $this->send(self::PAYMENT, $this->payment([]));

        $this->assertSame([$stamped->id, $stamped->id], array_column($this->settled, 0));
    }

    public function test_a_payment_finds_only_a_stripe_sale(): void
    {
        $this->watchSettlement();
        $this->sale(attrs: ['payment_method' => 'paypal', 'transaction_reference' => 'pi_1']);
        $cash = $this->sale(attrs: ['payment_method' => 'cash']);

        $this->send(self::PAYMENT, $this->payment(['sale_id' => $this->id($cash)]));
        $this->send(self::PAYMENT, $this->payment([]));
        $this->send(self::PAYMENT, $this->payment(['sale_id' => UrlUtils::encodeId(999999)]));

        $this->assertSame([], $this->settled);
    }

    public function test_a_platform_payment_for_a_connected_sale_is_refused_and_logged(): void
    {
        $this->watchSettlement();
        $sale = $this->sale();

        $this->send(self::PAYMENT, $this->payment(['sale_id' => $this->id($sale)]), self::PLATFORM, null);

        $this->assertSame([], $this->settled);
        $this->assertSame([['warning', 'Stripe webhook key mismatch: platform key used for Connect sale', ['sale_id' => $sale->id, 'payment_intent_id' => 'pi_1']]], $this->logged);
    }

    public function test_a_platform_payment_for_a_sale_with_no_account_is_settled(): void
    {
        $this->watchSettlement();
        $sale = $this->sale(null);

        $this->send(self::PAYMENT, $this->payment(['sale_id' => $this->id($sale)]), self::PLATFORM, null);

        $this->assertSame([$sale->id], array_column($this->settled, 0));
    }

    public function test_a_payment_from_another_account_is_refused_with_its_reference(): void
    {
        $this->watchSettlement();
        $sale = $this->sale();

        $this->send(self::PAYMENT, $this->payment(['sale_id' => $this->id($sale)]), self::CONNECT, 'acct_other');
        $this->send(self::PAYMENT, $this->payment(['sale_id' => $this->id($sale)]), self::CONNECT, null);

        $this->assertSame([], $this->settled);
        $said = 'Stripe sale webhook: connected account mismatch - sale NOT settled';
        $this->assertSame([
            ['error', $said, ['sale_id' => $sale->id, 'event_account' => 'acct_other', 'reference' => 'pi_1']],
            ['error', $said, ['sale_id' => $sale->id, 'event_account' => null, 'reference' => 'pi_1']],
        ], $this->logged);
    }

    public function test_a_payment_in_another_currency_is_refused_with_its_reference(): void
    {
        $this->watchSettlement();
        $sale = $this->sale();

        $this->send(self::PAYMENT, $this->payment(['sale_id' => $this->id($sale)], ['currency' => 'eur']));

        $this->assertSame([], $this->settled);
        $this->assertSame([['error', 'Stripe sale webhook: currency mismatch - sale NOT settled', [
            'sale_id' => $sale->id, 'expected_currency' => 'USD', 'webhook_currency' => 'eur', 'reference' => 'pi_1',
        ]]], $this->logged);
    }

    public function test_a_payment_that_names_no_currency_is_settled(): void
    {
        $this->watchSettlement();
        $object = $this->payment(['sale_id' => $this->id($this->sale())]);
        unset($object['currency']);

        $this->send(self::PAYMENT, $object);

        $this->assertCount(1, $this->settled);
    }

    public function test_the_same_payment_twice_sells_one_ticket(): void
    {
        $sale = $this->sale();
        $object = $this->payment(['sale_id' => $this->id($sale)]);

        $this->send(self::PAYMENT, $object);
        $mailed = $this->mailCount();
        $updated = $sale->fresh()->toArray();
        $this->send(self::PAYMENT, $object);
        $this->send(self::SESSION, $this->checkout(['sale_id' => $this->id($sale)]), self::PLATFORM, null);

        $this->assertSame('paid', $sale->fresh()->status);
        $this->assertSame('pi_1', $sale->fresh()->transaction_reference);
        $this->assertGreaterThan(0, $mailed);
        $this->assertSame($mailed, $this->mailCount());
        $this->assertSame($updated, $sale->fresh()->toArray());
        $this->assertSame(1, AuditLog::where('action', 'sale.paid')->count());
    }

    private function mailCount(): int
    {
        $fake = Mail::getFacadeRoot();

        return count((new \ReflectionProperty($fake, 'mailables'))->getValue($fake))
            + count((new \ReflectionProperty($fake, 'queuedMailables'))->getValue($fake));
    }

    public function test_a_payment_for_a_gift_card_pays_for_it(): void
    {
        $card = $this->giftCard();

        $this->send(self::PAYMENT, $this->payment(['gift_card_id' => $this->id($card)], ['amount' => 5000]));

        $this->assertSame(['active', 'pi_1'], array_values($card->fresh()->only(['status', 'transaction_reference'])));
    }

    public function test_a_gift_card_payment_is_held_to_its_account_amount_and_currency(): void
    {
        $card = $this->giftCard();

        $this->send(self::PAYMENT, $this->payment(['gift_card_id' => $this->id($card)], ['amount' => 5000]), self::CONNECT, 'acct_other');
        $this->send(self::PAYMENT, $this->payment(['gift_card_id' => $this->id($card)], ['amount' => 5000]), self::PLATFORM);
        $this->assertSame('unpaid', $card->fresh()->status);

        $this->send(self::PAYMENT, $this->payment(['gift_card_id' => $this->id($card)], ['amount' => 5000, 'currency' => 'eur']));
        $this->assertSame('amount_mismatch', $card->fresh()->status);

        $short = $this->giftCard();
        $this->send(self::PAYMENT, $this->payment(['gift_card_id' => $this->id($short)], ['amount' => 4900]));
        $this->assertSame('amount_mismatch', $short->fresh()->status);

        $this->send(self::PAYMENT, $this->payment(['gift_card_id' => UrlUtils::encodeId(999999)], ['amount' => 5000]));
    }

    public function test_a_payment_that_finds_a_sale_is_not_a_gift_cards(): void
    {
        $this->watchSettlement();
        $card = $this->giftCard();
        $sale = $this->sale();

        $this->send(self::PAYMENT, $this->payment(['sale_id' => $this->id($sale), 'gift_card_id' => $this->id($card)], ['amount' => 5000]));

        $this->assertSame([$sale->id], array_column($this->settled, 0));
        $this->assertSame('unpaid', $card->fresh()->status);
    }

    public function test_a_part_of_a_plan_is_handed_to_the_installments_before_any_sale_is_looked_up(): void
    {
        $this->watchSettlement();
        $this->watchInstallments();
        $plan = $this->plan();
        $plan->sale->forceFill(['transaction_reference' => 'pi_1'])->saveQuietly();
        $part = $plan->installments->first();

        $this->send(self::PAYMENT, $this->payment(['installment_id' => $this->id($part), 'sale_id' => $this->id($plan->sale)], ['amount' => 25000, 'customer' => 'cus_1']));

        $this->assertSame([], $this->settled);
        $this->assertCount(1, $this->parts);
        [$planId, $partId, $payoff, $amount, $reference, $intent, $ids] = $this->parts[0];
        $this->assertSame([$plan->id, $part->id, false, 'pi_1', null], [$planId, $partId, $payoff, $reference, $ids]);
        $this->assertEquals(250, $amount);
        $this->assertSame('cus_1', $intent->customer, 'the payment itself, for its card');
    }

    public function test_the_rest_of_a_plan_is_handed_to_the_installments(): void
    {
        $this->watchSettlement();
        $this->watchInstallments();
        $plan = $this->plan();
        $plan->sale->forceFill(['transaction_reference' => 'pi_1'])->saveQuietly();

        $this->send(self::PAYMENT, $this->payment(['installment_plan_payoff' => $this->id($plan)], ['amount' => 100000]));

        $this->assertSame([], $this->settled);
        $this->assertSame([[$plan->id, null, true]], array_map(fn ($part) => array_slice($part, 0, 3), $this->parts));
    }

    public function test_a_part_of_a_plan_is_held_to_its_account_and_currency(): void
    {
        $this->watchInstallments();
        $part = $this->plan()->installments->first();
        $metadata = ['installment_id' => $this->id($part)];

        $this->send(self::PAYMENT, $this->payment($metadata), self::CONNECT, 'acct_other');
        $this->send(self::PAYMENT, $this->payment($metadata), self::CONNECT, null);
        $this->send(self::PAYMENT, $this->payment($metadata), self::PLATFORM);
        $this->send(self::PAYMENT, $this->payment($metadata, ['currency' => 'eur']));
        $this->assertSame([], $this->parts);

        $object = $this->payment($metadata);
        unset($object['currency']);
        $this->send(self::PAYMENT, $object);
        $this->assertCount(1, $this->parts);
    }

    public function test_a_partners_fee_is_recorded_from_the_platform_account_alone(): void
    {
        $this->watchSettlement();
        $sale = $this->sale(null, ['transaction_reference' => 'pi_1']);
        $statement = $this->statement();
        $paid = [];
        $this->mock(BoostStatementService::class)->shouldReceive('markPaid')->andReturnUsing(function ($statement, $intent) use (&$paid) {
            $paid[] = [$statement->id, $intent];
        });

        // Not the platform's own charge: read as any other payment.
        $this->send(self::PAYMENT, $this->payment(['boost_statement_id' => (string) $statement->id]));
        $this->assertSame([], $paid);
        $this->assertNotSame([], $this->logged, 'the sale with that reference is looked up, and refused');
        $this->logged = [];

        $this->send(self::PAYMENT, $this->payment(['boost_statement_id' => (string) $statement->id, 'sale_id' => $this->id($sale)]), self::PLATFORM, null);
        $this->assertSame([[$statement->id, 'pi_1']], $paid);

        $this->send(self::PAYMENT, $this->payment(['boost_statement_id' => (string) $this->statement('paid')->id]), self::PLATFORM, null);
        $this->send(self::PAYMENT, $this->payment(['boost_statement_id' => '999999']), self::PLATFORM, null);
        $this->assertCount(1, $paid, 'a fee already paid, or one that is gone, is answered and left');

        $this->assertSame([], $this->settled);
        $this->assertSame([], $this->logged);
    }

    // checkout.session.completed

    public function test_a_paid_session_is_handed_to_the_settlement(): void
    {
        $this->watchSettlement();
        $sale = $this->sale(null);

        $this->send(self::SESSION, $this->checkout(['sale_id' => $this->id($sale)]), self::PLATFORM, null);

        $this->assertSame([[$sale->id, 'pi_1', 25.0, 'stripe_checkout', UsageTrackingService::STRIPE_PAYMENT]], $this->settled);
        $this->assertSame([], $this->logged);
    }

    public function test_a_platform_session_for_a_connected_owner_is_settled(): void
    {
        $this->watchSettlement();
        $sale = $this->sale();

        $this->send(self::SESSION, $this->checkout(['sale_id' => $this->id($sale)]), self::PLATFORM, null);

        $this->assertSame([$sale->id], array_column($this->settled, 0));
    }

    public function test_a_session_with_no_payment_of_its_own_keeps_the_stored_reference(): void
    {
        $this->watchSettlement();

        $this->send(self::SESSION, $this->checkout(['sale_id' => $this->id($this->sale(null))], ['payment_intent' => null]), self::PLATFORM, null);
        $this->send(self::SESSION, $this->checkout(['sale_id' => $this->id($this->sale(null))], ['payment_intent' => '']), self::PLATFORM, null);

        $this->assertSame([null, null], array_column($this->settled, 1));
    }

    public function test_a_session_finds_its_sale_by_name_alone(): void
    {
        $this->watchSettlement();
        $this->sale(null, ['transaction_reference' => 'pi_1']);
        $named = $this->sale(null, ['payment_method' => 'cash']);

        $this->send(self::SESSION, $this->checkout([]), self::PLATFORM, null);
        $this->assertSame([], $this->settled);

        // Pinned as it is: whatever the sale says it is paid by.
        $this->send(self::SESSION, $this->checkout(['sale_id' => $this->id($named)]), self::PLATFORM, null);
        $this->send(self::SESSION, $this->checkout(['sale_id' => UrlUtils::encodeId(999999)]), self::PLATFORM, null);
        $this->assertSame([$named->id], array_column($this->settled, 0));
    }

    public function test_a_session_that_is_not_paid_pays_for_nothing(): void
    {
        $this->watchSettlement();
        $this->watchInstallments();
        $card = $this->giftCard(null);
        $unpaid = ['payment_status' => 'unpaid', 'amount_total' => 5000];

        $this->send(self::SESSION, $this->checkout(['sale_id' => $this->id($this->sale(null))], $unpaid), self::PLATFORM, null);
        $this->send(self::SESSION, $this->checkout(['gift_card_id' => $this->id($card)], $unpaid), self::PLATFORM, null);
        $plan = $this->plan(null);
        $this->send(self::SESSION, $this->checkout(['installment_id' => $this->id($plan->installments->first())], $unpaid), self::PLATFORM, null);
        $this->send(self::SESSION, $this->checkout(['installment_plan_payoff' => $this->id($plan)], $unpaid), self::PLATFORM, null);

        $this->assertSame([[], [], 'unpaid'], [$this->settled, $this->parts, $card->fresh()->status]);
    }

    public function test_a_connect_session_for_a_connected_sale_is_left_to_its_payment_and_logged(): void
    {
        $this->watchSettlement();
        $sale = $this->sale();

        $this->send(self::SESSION, $this->checkout(['sale_id' => $this->id($sale)]));

        $this->assertSame([], $this->settled);
        $this->assertSame([['warning', 'Stripe webhook: checkout.session.completed received for Connect sale', ['sale_id' => $sale->id, 'session_id' => 'cs_1']]], $this->logged);
    }

    public function test_a_session_is_held_to_its_account_and_currency(): void
    {
        $this->watchSettlement();
        $sale = $this->sale(null);

        $this->send(self::SESSION, $this->checkout(['sale_id' => $this->id($sale)]), self::CONNECT, 'acct_other');
        $this->send(self::SESSION, $this->checkout(['sale_id' => $this->id($sale)], ['currency' => 'eur']), self::PLATFORM, null);

        $this->assertSame([], $this->settled);
        $this->assertSame([
            ['error', 'Stripe sale webhook: connected account mismatch - sale NOT settled', ['sale_id' => $sale->id, 'event_account' => 'acct_other', 'reference' => 'cs_1']],
            ['error', 'Stripe sale webhook: currency mismatch - sale NOT settled', ['sale_id' => $sale->id, 'expected_currency' => 'USD', 'webhook_currency' => 'eur', 'reference' => 'cs_1']],
        ], $this->logged);

        $object = $this->checkout(['sale_id' => $this->id($sale)]);
        unset($object['currency']);
        $this->send(self::SESSION, $object, self::PLATFORM, null);
        $this->assertCount(1, $this->settled);
    }

    public function test_a_session_for_a_gift_card_pays_for_it(): void
    {
        $card = $this->giftCard(null);
        $bought = $this->giftCard();
        $paid = ['amount_total' => 5000];

        $this->send(self::SESSION, $this->checkout(['gift_card_id' => $this->id($card)], $paid), self::PLATFORM, null);
        $this->assertSame(['active', 'pi_1'], array_values($card->fresh()->only(['status', 'transaction_reference'])));

        $this->send(self::SESSION, $this->checkout(['gift_card_id' => $this->id($bought)], $paid), self::PLATFORM);
        $this->send(self::SESSION, $this->checkout(['gift_card_id' => $this->id($bought)], $paid), self::CONNECT, 'acct_other');
        $this->assertSame('unpaid', $bought->fresh()->status);
        $this->send(self::SESSION, $this->checkout(['gift_card_id' => $this->id($bought)], $paid));
        $this->assertSame('active', $bought->fresh()->status);

        $wrong = $this->giftCard(null);
        $this->send(self::SESSION, $this->checkout(['gift_card_id' => $this->id($wrong)], $paid + ['currency' => 'eur']), self::PLATFORM, null);
        $this->assertSame('amount_mismatch', $wrong->fresh()->status);
        $this->send(self::SESSION, $this->checkout(['gift_card_id' => UrlUtils::encodeId(999999)], $paid), self::PLATFORM, null);
    }

    public function test_a_session_that_names_a_sale_is_not_a_gift_cards(): void
    {
        $this->watchSettlement();
        $card = $this->giftCard(null);

        // Even one that is gone.
        $this->send(self::SESSION, $this->checkout(['sale_id' => UrlUtils::encodeId(999999), 'gift_card_id' => $this->id($card)], ['amount_total' => 5000]), self::PLATFORM, null);

        $this->assertSame('unpaid', $card->fresh()->status);
    }

    public function test_a_session_for_a_part_of_a_plan_is_handed_to_the_installments(): void
    {
        $this->watchSettlement();
        $this->watchInstallments();
        $plan = $this->plan(null);
        $part = $plan->installments->first();
        $metadata = ['installment_id' => $this->id($part), 'sale_id' => $this->id($plan->sale)];

        $this->send(self::SESSION, $this->checkout($metadata, ['amount_total' => 25000]), self::PLATFORM, null);
        $this->send(self::SESSION, $this->checkout($metadata, ['amount_total' => 25000, 'payment_intent' => null]), self::PLATFORM, null);

        $this->assertSame([], $this->settled);
        $this->assertEquals([
            [$plan->id, $part->id, false, 250, 'pi_1', null, null],
            [$plan->id, $part->id, false, 250, 'cs_1', null, null],
        ], $this->parts);

        $this->send(self::SESSION, $this->checkout(['installment_plan_payoff' => $this->id($plan), 'sale_id' => $this->id($plan->sale)]), self::PLATFORM, null);
        $this->assertSame([$plan->id, null, true], array_slice($this->parts[2], 0, 3));
        $this->assertSame([], $this->settled);

        // Held to the plan's account and currency.
        $this->send(self::SESSION, $this->checkout($metadata), self::CONNECT, 'acct_other');
        $this->send(self::SESSION, $this->checkout($metadata, ['currency' => 'eur']), self::PLATFORM, null);
        $this->assertCount(3, $this->parts);
        $theirs = $this->plan();
        $this->send(self::SESSION, $this->checkout(['installment_id' => $this->id($theirs->installments->first())]));
        $this->assertCount(4, $this->parts);
    }

    public function test_a_card_swap_is_read_before_anything_a_session_paid_for(): void
    {
        $this->watchSettlement();
        $this->watchInstallments();
        $plan = $this->plan();
        $metadata = ['installment_plan_card_update' => $this->id($plan), 'installment_plan_payoff' => $this->id($plan), 'sale_id' => $this->id($plan->sale)];
        $setup = ['payment_status' => 'no_payment_required', 'setup_intent' => 'seti_1'];

        $this->send(self::SESSION, $this->checkout($metadata, $setup));
        $this->send(self::SESSION, $this->checkout($metadata, ['payment_status' => 'paid'] + $setup));
        $this->assertSame([[$plan->id, 'seti_1'], [$plan->id, 'seti_1']], $this->cards);

        $this->send(self::SESSION, $this->checkout($metadata, $setup), self::CONNECT, 'acct_other');
        $this->send(self::SESSION, $this->checkout($metadata, $setup), self::PLATFORM);
        $this->send(self::SESSION, $this->checkout($metadata, $setup), self::CONNECT, null);

        $this->assertCount(2, $this->cards);
        $this->assertSame([[], []], [$this->settled, $this->parts]);
    }
}
