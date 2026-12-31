<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendQueuedEmail;
use App\Models\AuditLog;
use App\Models\GiftCard;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\UsageTrackingService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The doors a gift card's payment comes in by (Stripe's two notices, Invoice Ninja's, the payment link's
 * return and the owner's Mark paid) and those it is cancelled by (the buyer backing out of Stripe or of
 * the payment link, the owner, the sweep of purchases nobody paid for). Each is held to what it answers,
 * the row it leaves, its audit line, its lock and the mail it sends: a card is issued and mailed once,
 * however many of them report it.
 *
 * No provider is asked anything: a notice is a signed body, and nothing on this path calls one.
 */
class GiftCardDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const STRIPE_SECRET = 'whsec_test_gift_card_doors';

    private const NINJA_SECRET = 'ninja-webhook-secret';

    private const PAYING = ['stripe payment', 'stripe session', 'invoice ninja', 'payment link', 'mark paid'];

    private const CANCELLING = ['stripe cancel', 'payment link cancel', 'owner cancel', 'sweep'];

    private User $owner;

    private Role $role;

    /** The locks taken on gift_cards, as the depth of the transaction each was taken in. */
    private array $locks = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            // Past the transport gate, so the card is queued (Queue::fake() keeps it there).
            // Hosted, where the usage of Stripe is counted; this owner has no account of their own there.
            'mail.default' => 'smtp', 'app.hosted' => true,
            'services.stripe.webhook_secret' => null, 'services.stripe_platform.webhook_secret' => self::STRIPE_SECRET,
        ]);
        Http::preventStrayRequests();
        Queue::fake();
        $this->travelTo(Carbon::parse('2026-12-29 10:00:00', 'UTC'));

        $this->owner = $this->createOwner();
        $this->owner->forceFill([
            'invoiceninja_api_key' => 'k', 'invoiceninja_webhook_secret' => self::NINJA_SECRET,
            'payment_url' => 'https://pay.example.org/organizer', 'payment_secret' => 'test-payment-secret',
        ])->save();
        $this->role = $this->createRole($this->owner);
        // A hosted schedule sells cards only with a mail server of its own (ScheduleSelling).
        $this->role->email_settings = ['host' => 'smtp.example.com', 'port' => 587, 'username' => 'user', 'password' => 'pass', 'from_address' => 'shows@example.com'];
        $this->role->save();
        $this->role->users()->updateExistingPivot($this->owner->id, ['notification_settings' => json_encode(['new_sale' => true])]);

        DB::listen(function (QueryExecuted $query) {
            if (preg_match('/ from `gift_cards`.* for update$/', $query->sql)) {
                // RefreshDatabase holds one transaction round the whole test.
                $this->locks[] = DB::transactionLevel() - 1;
            }
        });
    }

    private function card(array $attrs = []): GiftCard
    {
        $card = new GiftCard;
        $card->forceFill($attrs + [
            'role_id' => $this->role->id, 'code' => GiftCard::generateCode(), 'secret' => strtolower(Str::random(32)),
            'amount' => 50, 'remaining_amount' => 50, 'currency_code' => 'USD', 'status' => 'unpaid',
            // Invoice Ninja looks a card up by how it is paid and by its invoice's id; no other door asks either.
            'payment_method' => 'invoiceninja',
            'transaction_reference' => 'inv-1', 'valid_days' => 30,
            'purchaser_name' => 'Alice Buyer', 'purchaser_email' => 'alice@cards.test', 'recipient_name' => 'Bob Recipient', 'recipient_email' => 'bob@cards.test',
        ])->save();

        return $card->fresh();
    }

    /** One door's word that this card is paid for, or is given up. A paying door that carries an amount says $amount. */
    private function door(string $door, GiftCard $card, float $amount = 50, string $currency = 'usd'): TestResponse|int
    {
        $id = UrlUtils::encodeId($card->id);
        $on = ['subdomain' => $this->role->subdomain, 'gift_card_id' => $id];

        return match ($door) {
            'stripe payment' => $this->stripe('payment_intent.succeeded', ['id' => 'pi_1', 'object' => 'payment_intent', 'amount' => (int) round($amount * 100), 'currency' => $currency, 'metadata' => ['gift_card_id' => $id]]),
            'stripe session' => $this->stripe('checkout.session.completed', ['id' => 'cs_1', 'object' => 'checkout.session', 'payment_status' => 'paid', 'payment_intent' => 'pi_1', 'amount_total' => (int) round($amount * 100), 'currency' => $currency, 'metadata' => ['gift_card_id' => $id]]),
            'invoice ninja' => $this->call('POST', route('invoiceninja.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_WEBHOOK_SECRET' => self::NINJA_SECRET], json_encode(['paymentables' => [['invoice_id' => 'inv-1', 'amount' => $amount]]])),
            'payment link' => $this->get(route('gift_card.payment_url.success', $on).'?secret=test-payment-secret'),
            'mark paid' => $this->owners('mark_paid', $card),
            'stripe cancel' => $this->get(route('gift_card.cancel', $on).'?secret='.$card->secret),
            'payment link cancel' => $this->get(route('gift_card.payment_url.cancel', $on).'?secret=test-payment-secret'),
            'owner cancel' => $this->owners('cancel', $card),
            'sweep' => $this->sweep($card),
        };
    }

    private function stripe(string $type, array $object): TestResponse
    {
        $payload = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
        $time = time();

        return $this->call('POST', route('stripe.webhook'), [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$payload, self::STRIPE_SECRET),
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    private function owners(string $action, GiftCard $card): TestResponse
    {
        $response = $this->actingAs($this->owner)->postJson(route('gift_card.action', ['gift_card_id' => UrlUtils::encodeId($card->id)]), ['action' => $action]);
        auth()->logout();

        return $response;
    }

    private function sweep(GiftCard $card): int
    {
        DB::table('gift_cards')->where('id', $card->id)->update(['created_at' => DB::raw('NOW() - INTERVAL 50 HOUR')]);

        return $this->artisan('app:release-tickets')->run();
    }

    /** What a door answers when it did what it was asked ($done), or found it done already or not to be done. */
    private function assertAnswers(string $door, TestResponse|int $response, GiftCard $card, bool $done, string $status = 'active'): void
    {
        match ($door) {
            'stripe payment', 'stripe session', 'invoice ninja' => $response->assertOk()->assertExactJson(['status' => 'success']),
            'payment link' => $response->assertRedirect($card->getViewUrl()),
            'mark paid', 'owner cancel' => $done
                ? $response->assertOk()->assertExactJson(['success' => true, 'status' => $status])
                : $response->assertStatus(400)->assertExactJson(['error' => __('messages.error')]),
            'stripe cancel' => $response->assertRedirect(route('gift_card.purchase', ['subdomain' => $this->role->subdomain]))->assertSessionHas('error', __('messages.gift_card_payment_cancelled')),
            'payment link cancel' => $response->assertRedirect(route('gift_card.purchase', ['subdomain' => $this->role->subdomain]))->assertSessionMissing('error'),
            'sweep' => $this->assertSame(0, $response),
        };
    }

    /** @return list<string> each mail queued since the last look, as which it is and to whom */
    private function mails(): array
    {
        $sent = [];
        Queue::pushed(SendQueuedEmail::class, function (SendQueuedEmail $job) use (&$sent) {
            [$mail, $to] = (fn () => [$this->mailable, $this->recipient])->call($job);
            $sent[] = class_basename($mail).':'.($to === $this->owner->email ? 'owner' : $to);

            return true;
        });
        Queue::fake();
        sort($sent);

        return $sent;
    }

    private const ISSUED = ['GiftCardReceipt:alice@cards.test', 'GiftCardRecipient:bob@cards.test', 'GiftCardSaleNotification:owner'];

    /** @return list<string> the card's audit lines since the last look: action, by whom, from, to, how */
    private function audit(GiftCard $card): array
    {
        $lines = AuditLog::where('model_type', 'GiftCard')->where('model_id', $card->id)->orderBy('id')->get()
            ->map(fn (AuditLog $log) => implode(' ', [
                $log->action, $log->user_id === null ? 'nobody' : ($log->user_id === $this->owner->id ? 'owner' : 'user'),
                $log->old_values['status'].'>'.$log->new_values['status'], str_replace('role_id:'.$this->role->id, 'R', (string) $log->metadata),
            ]))->all();
        AuditLog::query()->delete();

        return $lines;
    }

    private function usage(): int
    {
        return (int) DB::table('usage_daily')->where('operation', UsageTrackingService::STRIPE_PAYMENT)->sum('count');
    }

    /** Changes the card the way another request would, right after this one has first read it. */
    private function meanwhile(GiftCard $card, array $change): \Closure
    {
        $done = false;
        DB::listen(function ($query) use (&$done, $card, $change) {
            if (! $done && str_contains($query->sql, 'from `gift_cards`') && ! str_contains($query->sql, 'for update')) {
                $done = true;
                DB::table('gift_cards')->where('id', $card->id)->update($change);
            }
        });

        return function () use (&$done) {
            $this->assertTrue($done, 'The card was never read, so nothing raced.');
        };
    }

    /** @return array<string, array{0: string}> */
    public static function payingDoors(): array
    {
        return array_combine(self::PAYING, array_map(fn ($door) => [$door], self::PAYING));
    }

    /** @return array<string, array{0: string}> */
    public static function cancellingDoors(): array
    {
        return array_combine(self::CANCELLING, array_map(fn ($door) => [$door], self::CANCELLING));
    }

    /** @return array{0: string, 1: ?string} how the audit line says it was paid, and the reference the card is left with */
    private function paidHow(string $door): array
    {
        return match ($door) {
            'stripe payment', 'stripe session' => ['stripe:R', 'pi_1'],
            'invoice ninja' => ['invoiceninja:R', 'inv-1'],
            'payment link' => ['payment_url:R', __('messages.manual_payment')],
            'mark paid' => ['sales_tab:R', 'inv-1'],
        };
    }

    private function assertIssued(string $door, GiftCard $card, string $from = 'unpaid'): void
    {
        [$how, $reference] = $this->paidHow($door);
        $now = $card->fresh();
        $this->assertSame(
            ['active', $reference, '2026-12-29 10:00:00', '2027-01-28 10:00:00', 50.0],
            [$now->status, $now->transaction_reference, (string) $now->activated_at, (string) $now->expires_at, (float) $now->remaining_amount],
        );
        $this->assertSame(['gift_card.paid '.($door === 'mark paid' ? 'owner' : 'nobody')." $from>active $how"], $this->audit($card));
        $this->assertSame(self::ISSUED, $this->mails());
        $this->assertSame(str_starts_with($door, 'stripe') ? 1 : 0, $this->usage());
        $this->assertSame([1], $this->locks, 'read under its lock, inside a transaction');
    }

    /** Nothing more happened to the card: the row is as it was, nothing is said of it and nobody is mailed. */
    private function assertUntouched(GiftCard $card, array $row, int $usage = 0): void
    {
        $now = $card->fresh()->getAttributes();
        ksort($now);
        ksort($row);
        $this->assertSame($row, $now);
        $this->assertSame([], $this->audit($card));
        $this->assertSame([], $this->mails());
        $this->assertSame($usage, $this->usage());
    }

    #[DataProvider('payingDoors')]
    public function test_a_card_is_issued_once(string $door): void
    {
        $card = $this->card();
        $this->assertAnswers($door, $this->door($door, $card), $card, done: true);
        $this->assertIssued($door, $card);

        // Every door says it is paid, the same one again included, a day later.
        $this->travel(1)->days();
        $row = $card->fresh()->getAttributes();
        $usage = $this->usage();
        foreach (self::PAYING as $again) {
            // Invoice Ninja finds a card by its invoice, and a Stripe payment has written over it.
            $found = $again !== 'invoice ninja' || $row['transaction_reference'] === 'inv-1';
            $response = $this->door($again, $card);
            $found ? $this->assertAnswers($again, $response, $card, done: false) : $response->assertStatus(400);
            $this->assertUntouched($card, $row, $usage);
        }
    }

    /**
     * Two owners' Invoice Ninjas can number an invoice alike: only the card of the owner whose Invoice Ninja
     * is speaking is paid for by it.
     */
    public function test_another_owners_invoice_ninja_pays_for_no_card_of_this_owner(): void
    {
        $card = $this->card();
        $row = $card->fresh()->getAttributes();

        $other = $this->createOwner();
        $other->forceFill(['invoiceninja_api_key' => 'k', 'invoiceninja_webhook_secret' => 'their-secret'])->save();
        $theirs = $this->card(['role_id' => $this->createRole($other)->id]);
        $says = fn (string $secret) => $this->call('POST', route('invoiceninja.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_WEBHOOK_SECRET' => $secret], json_encode(['paymentables' => [['invoice_id' => 'inv-1', 'amount' => 50]]]));

        $says('their-secret')->assertOk();
        $this->assertSame('active', $theirs->fresh()->status);
        $this->mails();
        $this->assertUntouched($card, $row);

        // With no card of their own by that number, theirs is nobody's here.
        $theirs->delete();
        $says('their-secret')->assertStatus(400)->assertExactJson(['status' => 'error', 'message' => 'Sale not found']);
        $this->assertUntouched($card, $row);
    }

    public function test_a_card_with_no_end_and_no_reference(): void
    {
        $card = $this->card(['valid_days' => null, 'transaction_reference' => null, 'payment_method' => 'cash']);
        $this->door('mark paid', $card)->assertOk();

        $this->assertSame([null, __('messages.manual_payment')], [$card->fresh()->expires_at, $card->fresh()->transaction_reference]);
    }

    /** Two doors at once: the second waits for the lock, and finds the card issued, or gone. */
    #[DataProvider('payingDoors')]
    public function test_a_card_settled_meanwhile_is_left_alone(string $door): void
    {
        foreach (['active', 'cancelled', 'refunded'] as $status) {
            $card = $this->card();
            $raced = $this->meanwhile($card, ['status' => $status, 'activated_at' => '2026-12-29 09:59:59']);
            $response = $this->door($door, $card);
            $raced();

            $this->assertAnswers($door, $response, $card, done: false);
            $this->assertUntouched($card, ['status' => $status, 'activated_at' => '2026-12-29 09:59:59'] + $card->fresh()->getAttributes());
        }
    }

    /**
     * Backed out of and then paid after all, or paid after the sweep: the money is with the provider, so the
     * owner is shown the card to look at, whoever says it is paid. Nothing is issued by itself.
     */
    #[DataProvider('payingDoors')]
    public function test_a_payment_for_a_card_given_up_unpaid_is_put_up_for_review(string $door): void
    {
        $card = $this->card();
        $this->door('stripe cancel', $card);
        $this->audit($card);
        $this->locks = [];
        $row = $card->fresh()->getAttributes();

        $this->assertAnswers($door, $this->door($door, $card), $card, done: false);
        if ($door === 'mark paid') {
            // The owner has no such button on a cancelled card, and this is not a payment's own word.
            $this->assertUntouched($card, $row);

            return;
        }

        [$how, $reference] = $this->paidHow($door);
        $now = $card->fresh();
        $this->assertSame(['amount_mismatch', $reference, null], [$now->status, $now->transaction_reference, $now->activated_at]);
        $this->assertSame(['gift_card.paid nobody cancelled>amount_mismatch '.str_replace(':R', '_after_cancel:R', $how)], $this->audit($card));
        $this->assertSame([], $this->mails());
        $this->assertSame(0, $this->usage());
        $this->assertSame([1], $this->locks);

        $this->door('mark paid', $card)->assertOk();
        $this->assertSame(['active', self::ISSUED], [$card->fresh()->status, $this->mails()]);
    }

    /** @return array<string, array{0: string, 1: float, 2: string, 3: string}> */
    public static function wrongPayments(): array
    {
        return [
            'stripe payment, short' => ['stripe payment', 49.98, 'usd', 'stripe_amount_mismatch:R'],
            'stripe payment, over' => ['stripe payment', 50.02, 'usd', 'stripe_amount_mismatch:R'],
            'stripe payment, another currency' => ['stripe payment', 50, 'eur', 'stripe_amount_mismatch:R'],
            'stripe session, short' => ['stripe session', 49.98, 'usd', 'stripe_amount_mismatch:R'],
            'stripe session, another currency' => ['stripe session', 50, 'eur', 'stripe_amount_mismatch:R'],
            'invoice ninja, short' => ['invoice ninja', 49.98, 'usd', 'invoiceninja_amount_mismatch:R'],
            'invoice ninja, over' => ['invoice ninja', 50.02, 'usd', 'invoiceninja_amount_mismatch:R'],
        ];
    }

    #[DataProvider('wrongPayments')]
    public function test_a_payment_that_does_not_match_is_put_up_for_review(string $door, float $amount, string $currency, string $how): void
    {
        $card = $this->card();
        $this->assertAnswers($door, $this->door($door, $card, $amount, $currency), $card, done: true);

        $now = $card->fresh();
        $this->assertSame(['amount_mismatch', null, null], [$now->status, $now->activated_at, $now->expires_at]);
        $this->assertSame($door === 'invoice ninja' ? 'inv-1' : 'pi_1', $now->transaction_reference);
        $this->assertSame(['gift_card.paid nobody unpaid>amount_mismatch '.$how], $this->audit($card));
        $this->assertSame([], $this->mails());
        $this->assertSame(0, $this->usage());
        $this->assertSame([1], $this->locks);

        // Said again, rightly this time, or by another door: it waits for the owner.
        DB::table('gift_cards')->where('id', $card->id)->update(['transaction_reference' => 'inv-1']);
        $row = $card->fresh()->getAttributes();
        foreach (array_diff(self::PAYING, ['mark paid']) as $again) {
            $this->assertAnswers($again, $this->door($again, $card), $card, done: false);
            $this->assertUntouched($card, $row);
        }

        $this->locks = [];
        $this->assertAnswers('mark paid', $this->door('mark paid', $card), $card, done: true);
        $this->assertIssued('mark paid', $card, from: 'amount_mismatch');
    }

    public function test_a_cent_of_rounding_is_no_mismatch(): void
    {
        foreach (['stripe payment' => [49.99, 50.01], 'invoice ninja' => [49.995, 50.005]] as $door => $amounts) {
            foreach ($amounts as $amount) {
                $card = $this->card();
                $this->door($door, $card, $amount);
                $this->assertSame('active', $card->fresh()->status, $door.' '.$amount);
                $card->fresh()->update(['transaction_reference' => null]);
            }
        }
    }

    /** How each cancelling door's audit line says it. */
    private function cancelledHow(string $door): string
    {
        return match ($door) {
            'stripe cancel' => 'nobody unpaid>cancelled guest_abandon:R',
            'payment link cancel' => 'nobody unpaid>cancelled payment_url_abandon:R',
            'owner cancel' => 'owner unpaid>cancelled sales_tab:R',
            'sweep' => 'nobody unpaid>cancelled auto_expire:R',
        };
    }

    #[DataProvider('cancellingDoors')]
    public function test_a_card_nobody_paid_for_is_cancelled(string $door): void
    {
        $card = $this->card();
        $this->assertAnswers($door, $this->door($door, $card), $card, done: true, status: 'cancelled');

        $now = $card->fresh();
        $this->assertSame(['cancelled', null, 'inv-1'], [$now->status, $now->activated_at, $now->transaction_reference]);
        $this->assertSame(['gift_card.cancelled '.$this->cancelledHow($door)], $this->audit($card));
        $this->assertSame([], $this->mails());
        $this->assertSame([1], $this->locks);

        // Again, and by every other door.
        $row = DB::table('gift_cards')->find($card->id);
        foreach (array_diff(self::CANCELLING, ['sweep']) as $again) {
            $this->assertAnswers($again, $this->door($again, $card), $card, done: false);
            $this->assertEquals($row, DB::table('gift_cards')->find($card->id));
            $this->assertSame([], $this->audit($card));
        }
    }

    /** Only the owner may cancel a card that is issued, or one under review. */
    #[DataProvider('cancellingDoors')]
    public function test_who_may_cancel_a_card_that_is_paid_for(string $door): void
    {
        foreach (['active', 'amount_mismatch', 'refunded'] as $status) {
            $card = $this->card(['status' => $status]);
            $may = $door === 'owner cancel' && $status !== 'refunded';
            $this->assertAnswers($door, $this->door($door, $card), $card, done: $may, status: 'cancelled');

            $this->assertSame($may ? 'cancelled' : $status, $card->fresh()->status);
            $this->assertSame($may ? ["gift_card.cancelled owner $status>cancelled sales_tab:R"] : [], $this->audit($card));
            $this->assertSame([], $this->mails());
        }
    }

    /** Paid while the page that cancels it was open. */
    #[DataProvider('cancellingDoors')]
    public function test_a_card_paid_meanwhile_is_not_cancelled_by_a_stale_page(string $door): void
    {
        $card = $this->card();
        $raced = $this->meanwhile($card, ['status' => 'active']);
        $response = $this->door($door, $card);
        $raced();

        // The owner's Cancel takes an issued card as well, so for them it is still what they asked for.
        $this->assertAnswers($door, $response, $card, done: $door === 'owner cancel', status: 'cancelled');
        $this->assertSame($door === 'owner cancel' ? 'cancelled' : 'active', $card->fresh()->status);
    }

    /** A payment that lands while the owner presses: the line says what the card was, not what the page showed. */
    public function test_the_owners_line_says_what_the_card_really_was(): void
    {
        foreach (['mark paid' => ['amount_mismatch', 'gift_card.paid owner amount_mismatch>active sales_tab:R'], 'owner cancel' => ['active', 'gift_card.cancelled owner active>cancelled sales_tab:R']] as $door => [$status, $line]) {
            $card = $this->card();
            $raced = $this->meanwhile($card, ['status' => $status]);
            $this->door($door, $card)->assertOk();
            $raced();

            $this->assertSame([$line], $this->audit($card));
        }
    }

    public function test_a_cash_card_is_never_swept(): void
    {
        $card = $this->card(['payment_method' => 'cash']);
        $this->door('sweep', $card);
        $this->assertSame('unpaid', $card->fresh()->status);

        // The sweep asks the database what time it is, which is not the time this test has stopped at.
        $young = $this->card(['created_at' => DB::selectOne('select now() as now')->now]);
        $this->artisan('app:release-tickets')->run();
        $this->assertSame('unpaid', $young->fresh()->status);
    }

    public function test_only_an_issued_card_is_refunded(): void
    {
        foreach (['active' => true, 'unpaid' => false, 'amount_mismatch' => false, 'cancelled' => false, 'refunded' => false] as $status => $may) {
            $this->locks = [];
            $card = $this->card(['status' => $status]);
            $response = $this->owners('refund', $card);

            $may
                ? $response->assertOk()->assertExactJson(['success' => true, 'status' => 'refunded'])
                : $response->assertStatus(400)->assertExactJson(['error' => __('messages.error')]);
            $this->assertSame($may ? 'refunded' : $status, $card->fresh()->status);
            $this->assertSame($may ? ['gift_card.refunded owner active>refunded sales_tab:R'] : [], $this->audit($card));
            $this->assertSame([1], $this->locks);
            $this->assertSame([], $this->mails());
        }

        $this->owners('eat', $this->card())->assertStatus(400)->assertExactJson(['error' => __('messages.error')]);
    }

    /** The doors that ask for the owner's or the buyer's secret, and what each refuses before it reads the card's status. */
    public function test_a_door_without_its_secret_is_shut(): void
    {
        $card = $this->card();
        $on = ['subdomain' => $this->role->subdomain, 'gift_card_id' => UrlUtils::encodeId($card->id)];

        foreach (['gift_card.payment_url.success', 'gift_card.payment_url.cancel', 'gift_card.cancel'] as $door) {
            $this->get(route($door, $on))->assertForbidden();
            $this->get(route($door, $on).'?secret=wrong')->assertForbidden();
        }
        // The card's own secret opens the buyer's cancel and nothing else.
        $this->get(route('gift_card.payment_url.success', $on).'?secret='.$card->secret)->assertForbidden();

        $row = $card->getAttributes();
        $this->owner->forceFill(['payment_secret' => null])->save();
        $this->get(route('gift_card.payment_url.success', $on).'?secret=test-payment-secret')->assertForbidden();
        $this->actingAs($this->createOwner())->postJson(route('gift_card.action', ['gift_card_id' => $on['gift_card_id']]), ['action' => 'mark_paid'])
            ->assertForbidden()->assertExactJson(['error' => __('messages.unauthorized')]);
        $this->assertUntouched($card, $row);
    }

    /** The address a payment link sends its buyer back to may carry the card's own token instead of the account's secret. */
    public function test_the_payment_link_takes_the_cards_own_token(): void
    {
        [$card, $other] = [$this->card(), $this->card(['transaction_reference' => 'inv-2'])];
        $token = hash_hmac('sha256', 'gift-card:'.$card->id, 'test-payment-secret');
        $address = fn (GiftCard $to) => route('gift_card.payment_url.success', ['subdomain' => $this->role->subdomain, 'gift_card_id' => UrlUtils::encodeId($to->id)]).'?secret='.$token;

        $this->get($address($other))->assertForbidden();
        $this->get($address($card))->assertRedirect($card->getViewUrl());
        $this->assertSame(['active', 'unpaid'], [$card->fresh()->status, $other->fresh()->status]);
    }

    /** A buyer who sent the card to themselves gets one mail of it. */
    public function test_a_card_bought_for_oneself_is_mailed_once(): void
    {
        $card = $this->card(['recipient_email' => 'ALICE@cards.test']);
        $this->door('payment link', $card);

        $this->assertSame(['GiftCardRecipient:ALICE@cards.test', 'GiftCardSaleNotification:owner'], $this->mails());
    }
}
