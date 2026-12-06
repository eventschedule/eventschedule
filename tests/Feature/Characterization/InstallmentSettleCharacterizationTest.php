<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendWebhook;
use App\Models\AuditLog;
use App\Models\Sale;
use App\Models\SaleInstallment;
use App\Models\SaleInstallmentPlan;
use App\Models\Webhook;
use App\Services\Admin\UsageTrackingService;
use App\Services\Ticketing\InstallmentService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Stripe\PaymentIntent;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * App\Services\Ticketing\InstallmentService::settle(), the one place an installment payment is recorded,
 * pinned before the method is shaped into named steps (docs/REFACTOR_PLAN.md, lane 14).
 *
 * Each case calls settle() as the Stripe webhook and app:charge-installments do and compares what
 * it leaves, whole: the outcome, the plan row, every installment row, the sale, the audit rows and
 * the installment webhooks with the detail they carry.
 *
 * 71 breaks were planted in the method: 34 were caught by the installment tests before this file
 * (InstallmentChargeSettlementTest, InstallmentWebhookTest, InstallmentCardCaptureTest,
 * WebhookExtraDataTest, ChargeInstallmentsTest, InstallmentTeardownTest), 33 more by it. Not held,
 * because no request can tell the planted code from the real one:
 * - the plan's row lock, and the sale read once without and once under its lock with the same
 *   `status === 'unpaid'` test twice: one test connection cannot change a row between them;
 * - `already_settled` among the outcomes named installment.paid: that outcome is never sent.
 */
class InstallmentSettleCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private Sale $sale;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-07-15 12:00:00', 'UTC'));
        Bus::fake([SendWebhook::class]);
        Mail::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** A four-part plan of 1000, the first part paid, the second due after a declined try. */
    private function plan(array $planAttrs = [], string $saleStatus = 'paid', float $total = 1000.00): SaleInstallmentPlan
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $event = $this->createEvent($role, [
            'payment_method' => 'stripe', 'installments_enabled' => true, 'installment_count' => 4,
            'starts_at' => '2027-03-15 12:00:00',
        ]);
        $ticket = $this->createTicket($event, ['price' => 1000, 'quantity' => 10]);
        $this->sale = $this->createSale($event, $role, ['status' => $saleStatus, 'payment_amount' => 1000, 'email' => 'buyer@gmail.com'], $ticket);
        Webhook::create([
            'user_id' => $owner->id, 'url' => 'https://example.test/hook', 'secret' => 'shh',
            'event_types' => ['installment.paid', 'installment.failed', 'sale.paid'], 'is_active' => true,
        ]);

        $plan = app(InstallmentService::class)->createPlan($this->sale, $event, $total, 'USD');
        $plan->update(array_merge(['amount_paid' => 250, 'stripe_customer_id' => 'cus_x', 'stripe_payment_method_id' => 'pm_x'], $planAttrs));
        $plan->installments->firstWhere('sequence', 1)->update(['status' => 'paid', 'paid_at' => now()->subMonth(), 'transaction_reference' => 'pi_first']);
        $plan->installments->firstWhere('sequence', 2)->update(['due_at' => now()->subDay(), 'status' => 'scheduled', 'next_attempt_at' => now()->addDay(), 'last_error' => 'card_declined']);

        return $plan->fresh('installments');
    }

    private function part(SaleInstallmentPlan $plan, int $sequence): SaleInstallment
    {
        return $plan->installments->firstWhere('sequence', $sequence);
    }

    private function intent(string $id, string $method = 'pm_x'): PaymentIntent
    {
        return PaymentIntent::constructFrom(['id' => $id, 'status' => 'succeeded', 'customer' => 'cus_x', 'payment_method' => $method]);
    }

    /** Everything settle() leaves behind. */
    private function state(SaleInstallmentPlan $plan, string $outcome): array
    {
        $plan = $plan->fresh('installments');
        $sent = [];
        if (Bus::dispatched(SendWebhook::class)->isNotEmpty() || Bus::dispatchedAfterResponse(SendWebhook::class)->isNotEmpty()) {
            Bus::assertDispatched(SendWebhook::class, function ($job) use (&$sent) {
                $payload = (new \ReflectionProperty($job, 'payload'))->getValue($job);
                $sent[] = [$payload['event'], ((array) $payload['data'])['installment'] ?? null];

                return true;
            });
        }

        return json_decode(json_encode([
            'outcome' => $outcome,
            'plan' => $plan->only(['status', 'amount_paid', 'unmatched_amount', 'delinquent_at', 'stripe_payment_method_id', 'stripe_customer_id', 'card_last4']),
            'parts' => $plan->installments->sortBy('sequence')->map(fn ($p) => [
                'sequence' => $p->sequence, 'status' => $p->status, 'reference' => $p->transaction_reference,
                'paid' => $p->paid_at?->toDateTimeString(), 'error' => $p->last_error, 'next' => $p->next_attempt_at?->toDateTimeString(),
            ])->values()->all(),
            'sale' => $this->sale->fresh()->only(['status', 'transaction_reference']),
            'audit' => AuditLog::orderBy('id')->get()->filter(fn ($a) => str_contains($a->action, 'installment'))
                ->map(fn ($a) => [$a->action, $a->model_type, $a->model_id === $this->sale->id ? 'the sale' : $a->model_id, $a->new_values, str_replace(':'.$this->sale->event_id, ':the event', (string) $a->metadata)])->values()->all(),
            'sales counted' => DB::table('analytics_events_daily')->selectRaw('SUM(sales_count) as n, SUM(revenue) as r')->first(),
            'usage' => (int) DB::table('usage_daily')->where('operation', UsageTrackingService::STRIPE_PAYMENT)->sum('count'),
            'webhooks' => $sent,
            'mail' => $this->mail(),
        ]), true);
    }

    /** The mail sent or queued so far, by class. */
    private function mail(): array
    {
        $fake = Mail::getFacadeRoot();
        $all = array_merge((new \ReflectionProperty($fake, 'mailables'))->getValue($fake), (new \ReflectionProperty($fake, 'queuedMailables'))->getValue($fake));

        return collect($all)->map(fn ($mail) => class_basename($mail))->sort()->values()->all();
    }

    private function settle(SaleInstallmentPlan $plan, ?SaleInstallment $part, bool $payoff, float $amount, ?string $reference, $intent = null, ?array $ids = null): string
    {
        return app(InstallmentService::class)->settle($plan, $part, $payoff, $amount, $reference, $intent, $ids);
    }

    public function test_a_part_paid_in_full(): void
    {
        $plan = $this->plan();
        config(['app.hosted' => true]);

        $outcome = $this->settle($plan, $this->part($plan, 2), false, 250, 'pi_two');

        $this->pin('paid', $this->state($plan, $outcome));
    }

    public function test_the_same_payment_again_is_a_replay(): void
    {
        $plan = $this->plan();
        $this->settle($plan, $this->part($plan, 2), false, 250, 'pi_two');
        Bus::fake([SendWebhook::class]);

        $outcome = $this->settle($plan->fresh(), $this->part($plan, 2)->fresh(), false, 250, 'pi_two');

        $this->pin('replay', $this->state($plan, $outcome));
    }

    public function test_a_second_payment_for_a_paid_part_is_a_duplicate(): void
    {
        $plan = $this->plan();
        $this->settle($plan, $this->part($plan, 2), false, 250, 'pi_two');
        Bus::fake([SendWebhook::class]);

        $outcome = $this->settle($plan->fresh(), $this->part($plan, 2)->fresh(), false, 250, 'pi_other');

        $this->pin('duplicate', $this->state($plan, $outcome));
    }

    public function test_a_short_payment_is_refused_and_flagged(): void
    {
        $plan = $this->plan();
        Log::spy();

        $outcome = $this->settle($plan, $this->part($plan, 2), false, 249.98, 'pi_short');

        Log::shouldHaveReceived('error')->with('Installment payment short of the amount due - NOT credited', \Mockery::any())->once();

        $this->pin('short', $this->state($plan, $outcome));
    }

    public function test_a_cent_short_is_still_paid(): void
    {
        $plan = $this->plan();

        $outcome = $this->settle($plan, $this->part($plan, 2), false, 249.995, 'pi_cent');

        $this->pin('cent', $this->state($plan, $outcome));
    }

    /** Parts with cents: what is owed is the parts' sum to the cent. */
    public function test_a_part_with_cents_is_owed_to_the_cent(): void
    {
        $plan = $this->plan([], 'paid', 1001.30);

        $outcome = $this->settle($plan, $this->part($plan, 2), false, (float) $this->part($plan, 2)->amount, 'pi_cents');

        $this->pin('cents', $this->state($plan, $outcome));
    }

    public function test_an_overpayment_credits_what_was_owed_and_books_the_rest(): void
    {
        $plan = $this->plan(['unmatched_amount' => 10]);
        Log::spy();

        $outcome = $this->settle($plan, $this->part($plan, 2), false, 250.5, 'pi_over');

        Log::shouldHaveReceived('warning')->with('Installment payment exceeded the amount due - surplus recorded', \Mockery::any())->once();

        $this->pin('over', $this->state($plan, $outcome));
    }

    public function test_a_payoff_completes_the_plan_and_brings_back_a_delinquent_one(): void
    {
        $this->plan();
        $plan = $this->plan(['status' => 'delinquent', 'delinquent_at' => now()->subDays(3)]);
        $this->part($plan, 4)->update(['status' => 'cancelled']);

        $outcome = $this->settle($plan, null, true, 500, 'pi_payoff');

        $this->pin('payoff', $this->state($plan, $outcome));
    }

    public function test_a_payoff_of_pinned_parts_leaves_the_rest(): void
    {
        $plan = $this->plan(['status' => 'delinquent', 'delinquent_at' => now()->subDays(3)]);

        $outcome = $this->settle($plan, null, true, 250, 'pi_pinned', null, [$this->part($plan, 3)->id]);

        $this->pin('pinned', $this->state($plan, $outcome));
    }

    public function test_the_last_payment_marks_an_unpaid_sale_paid(): void
    {
        $plan = $this->plan([], 'unpaid');
        $this->part($plan, 3)->update(['status' => 'paid', 'paid_at' => now()->subDays(2)]);
        $this->part($plan, 4)->update(['status' => 'paid', 'paid_at' => now()->subDays(2)]);

        $outcome = $this->settle($plan, $this->part($plan, 2), false, 250, 'pi_last');

        $this->pin('sale paid', $this->state($plan, $outcome));
    }

    public function test_a_payment_on_a_cancelled_or_completed_plan_is_unmatched(): void
    {
        $cancelled = $this->plan(['status' => 'cancelled']);
        $first = $this->settle($cancelled, $this->part($cancelled, 2), false, 250, 'pi_dead');
        $this->pin('cancelled plan', $this->state($cancelled, $first));
    }

    public function test_a_payment_on_a_completed_plan_is_unmatched(): void
    {
        $completed = $this->plan(['status' => 'completed']);

        $outcome = $this->settle($completed, $this->part($completed, 2), false, 250, 'pi_late');

        $this->pin('completed plan', $this->state($completed, $outcome));
    }

    public function test_a_payoff_with_nothing_left_is_nothing_due(): void
    {
        $plan = $this->plan();

        $outcome = $this->settle($plan, null, true, 250, 'pi_none', null, [999999]);

        $this->pin('nothing due', $this->state($plan, $outcome));
    }

    /** The card a payment came from is stored on the plan; a card the plan already describes is not looked up again. */
    public function test_the_card_is_stored_first_and_described_only_when_new(): void
    {
        $plan = $this->plan(['card_last4' => '4242', 'card_brand' => 'visa']);
        $lookups = 0;
        $this->partialMock(InstallmentService::class, function ($mock) use (&$lookups) {
            $mock->shouldReceive('retrievePaymentMethod')->andReturnUsing(function () use (&$lookups) {
                $lookups++;

                return null;
            });
        });

        $same = $this->settle($plan, $this->part($plan, 2), false, 250, 'pi_same', $this->intent('pi_same', 'pm_x'));
        $sameLookups = $lookups;
        $other = $this->settle($plan->fresh(), $this->part($plan, 3), false, 250, 'pi_new', $this->intent('pi_new', 'pm_new'));

        $this->pin('card', ['lookups' => [$sameLookups, $lookups], 'state' => $this->state($plan, $same.'/'.$other)]);
    }

    /** A payment that carried no PaymentIntent does not describe the card. */
    public function test_a_payment_with_no_intent_describes_no_card(): void
    {
        $plan = $this->plan();
        $lookups = 0;
        $this->partialMock(InstallmentService::class, function ($mock) use (&$lookups) {
            $mock->shouldReceive('retrievePaymentMethod')->andReturnUsing(function () use (&$lookups) {
                $lookups++;

                return null;
            });
        });

        $outcome = $this->settle($plan, $this->part($plan, 2), false, 250, 'cs_session');

        $this->pin('no intent', ['lookups' => $lookups, 'state' => $this->state($plan, $outcome)]);
    }

    /** A replayed payment still stores its card, and a dead plan's card is never described. */
    public function test_a_replay_stores_the_card_and_a_dead_plan_describes_none(): void
    {
        $plan = $this->plan(['stripe_payment_method_id' => null]);
        $lookups = 0;
        $this->partialMock(InstallmentService::class, function ($mock) use (&$lookups) {
            $mock->shouldReceive('retrievePaymentMethod')->andReturnUsing(function () use (&$lookups) {
                $lookups++;

                return null;
            });
        });
        $this->part($plan, 2)->update(['status' => 'paid', 'transaction_reference' => 'pi_two', 'paid_at' => now()]);

        $replay = $this->settle($plan, $this->part($plan, 2), false, 250, 'pi_two', $this->intent('pi_two', 'pm_late'));
        $replayLookups = $lookups;
        $plan->fresh()->update(['status' => 'cancelled']);
        $dead = $this->settle($plan->fresh(), $this->part($plan, 3), false, 250, 'pi_dead', $this->intent('pi_dead', 'pm_dead'));

        $this->pin('card replay', ['lookups' => [$replayLookups, $lookups], 'state' => $this->state($plan, $replay.'/'.$dead)]);
    }

    private const PINNED = [
        'paid' => [
            'outcome' => 'settled',
            'plan' => [
                'status' => 'active',
                'amount_paid' => '500.000',
                'unmatched_amount' => null,
                'delinquent_at' => null,
                'stripe_payment_method_id' => 'pm_x',
                'stripe_customer_id' => 'cus_x',
                'card_last4' => null,
            ],
            'parts' => [
                [
                    'sequence' => 1,
                    'status' => 'paid',
                    'reference' => 'pi_first',
                    'paid' => '2026-06-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 2,
                    'status' => 'paid',
                    'reference' => 'pi_two',
                    'paid' => '2026-07-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 3,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 4,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
            ],
            'sale' => [
                'status' => 'paid',
                'transaction_reference' => null,
            ],
            'audit' => [
                [
                    'sale.installment_paid',
                    'Sale',
                    'the sale',
                    [
                        'amount' => 250,
                    ],
                    'installment:event_id:the event',
                ],
            ],
            'sales counted' => [
                'n' => null,
                'r' => null,
            ],
            'usage' => 1,
            'webhooks' => [
                [
                    'installment.paid',
                    [
                        'sequence' => 2,
                        'amount' => 250,
                        'outcome' => 'settled',
                        'reference' => 'pi_two',
                        'plan' => [
                            'status' => 'active',
                            'currency' => 'USD',
                            'total_amount' => 1000,
                            'amount_paid' => 500,
                            'amount_remaining' => 500,
                            'installment_count' => 4,
                            'installments_paid' => 2,
                            'next_due_at' => '2026-09-15',
                            'next_amount' => 250,
                        ],
                    ],
                ],
            ],
            'mail' => [],
        ],
        'replay' => [
            'outcome' => 'already_settled',
            'plan' => [
                'status' => 'active',
                'amount_paid' => '500.000',
                'unmatched_amount' => null,
                'delinquent_at' => null,
                'stripe_payment_method_id' => 'pm_x',
                'stripe_customer_id' => 'cus_x',
                'card_last4' => null,
            ],
            'parts' => [
                [
                    'sequence' => 1,
                    'status' => 'paid',
                    'reference' => 'pi_first',
                    'paid' => '2026-06-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 2,
                    'status' => 'paid',
                    'reference' => 'pi_two',
                    'paid' => '2026-07-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 3,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 4,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
            ],
            'sale' => [
                'status' => 'paid',
                'transaction_reference' => null,
            ],
            'audit' => [
                [
                    'sale.installment_paid',
                    'Sale',
                    'the sale',
                    [
                        'amount' => 250,
                    ],
                    'installment:event_id:the event',
                ],
            ],
            'sales counted' => [
                'n' => null,
                'r' => null,
            ],
            'usage' => 1,
            'webhooks' => [],
            'mail' => [],
        ],
        'duplicate' => [
            'outcome' => 'duplicate',
            'plan' => [
                'status' => 'active',
                'amount_paid' => '500.000',
                'unmatched_amount' => '250.000',
                'delinquent_at' => null,
                'stripe_payment_method_id' => 'pm_x',
                'stripe_customer_id' => 'cus_x',
                'card_last4' => null,
            ],
            'parts' => [
                [
                    'sequence' => 1,
                    'status' => 'paid',
                    'reference' => 'pi_first',
                    'paid' => '2026-06-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 2,
                    'status' => 'paid',
                    'reference' => 'pi_two',
                    'paid' => '2026-07-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 3,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 4,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
            ],
            'sale' => [
                'status' => 'paid',
                'transaction_reference' => null,
            ],
            'audit' => [
                [
                    'sale.installment_paid',
                    'Sale',
                    'the sale',
                    [
                        'amount' => 250,
                    ],
                    'installment:event_id:the event',
                ],
                [
                    'sale.installment_failed',
                    'Sale',
                    'the sale',
                    [
                        'reference' => 'pi_other',
                        'unmatched_amount' => 250,
                    ],
                    'installment:event_id:the event',
                ],
            ],
            'sales counted' => [
                'n' => null,
                'r' => null,
            ],
            'usage' => 1,
            'webhooks' => [
                [
                    'installment.failed',
                    [
                        'sequence' => 2,
                        'amount' => 250,
                        'outcome' => 'duplicate',
                        'reference' => 'pi_other',
                        'plan' => [
                            'status' => 'active',
                            'currency' => 'USD',
                            'total_amount' => 1000,
                            'amount_paid' => 500,
                            'amount_remaining' => 500,
                            'installment_count' => 4,
                            'installments_paid' => 2,
                            'next_due_at' => '2026-09-15',
                            'next_amount' => 250,
                        ],
                    ],
                ],
            ],
            'mail' => [],
        ],
        'short' => [
            'outcome' => 'amount_mismatch',
            'plan' => [
                'status' => 'active',
                'amount_paid' => '250.000',
                'unmatched_amount' => null,
                'delinquent_at' => null,
                'stripe_payment_method_id' => 'pm_x',
                'stripe_customer_id' => 'cus_x',
                'card_last4' => null,
            ],
            'parts' => [
                [
                    'sequence' => 1,
                    'status' => 'paid',
                    'reference' => 'pi_first',
                    'paid' => '2026-06-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 2,
                    'status' => 'failed',
                    'reference' => 'pi_short',
                    'paid' => null,
                    'error' => 'amount_mismatch',
                    'next' => '2026-07-16 12:00:00',
                ],
                [
                    'sequence' => 3,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 4,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
            ],
            'sale' => [
                'status' => 'paid',
                'transaction_reference' => null,
            ],
            'audit' => [],
            'sales counted' => [
                'n' => null,
                'r' => null,
            ],
            'usage' => 0,
            'webhooks' => [
                [
                    'installment.failed',
                    [
                        'sequence' => 2,
                        'amount' => 249.98,
                        'outcome' => 'amount_mismatch',
                        'reference' => 'pi_short',
                        'plan' => [
                            'status' => 'active',
                            'currency' => 'USD',
                            'total_amount' => 1000,
                            'amount_paid' => 250,
                            'amount_remaining' => 750,
                            'installment_count' => 4,
                            'installments_paid' => 1,
                            'next_due_at' => '2026-07-14',
                            'next_amount' => 250,
                        ],
                    ],
                ],
            ],
            'mail' => [],
        ],
        'cent' => [
            'outcome' => 'settled',
            'plan' => [
                'status' => 'active',
                'amount_paid' => '500.000',
                'unmatched_amount' => null,
                'delinquent_at' => null,
                'stripe_payment_method_id' => 'pm_x',
                'stripe_customer_id' => 'cus_x',
                'card_last4' => null,
            ],
            'parts' => [
                [
                    'sequence' => 1,
                    'status' => 'paid',
                    'reference' => 'pi_first',
                    'paid' => '2026-06-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 2,
                    'status' => 'paid',
                    'reference' => 'pi_cent',
                    'paid' => '2026-07-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 3,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 4,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
            ],
            'sale' => [
                'status' => 'paid',
                'transaction_reference' => null,
            ],
            'audit' => [
                [
                    'sale.installment_paid',
                    'Sale',
                    'the sale',
                    [
                        'amount' => 249.995,
                    ],
                    'installment:event_id:the event',
                ],
            ],
            'sales counted' => [
                'n' => null,
                'r' => null,
            ],
            'usage' => 1,
            'webhooks' => [
                [
                    'installment.paid',
                    [
                        'sequence' => 2,
                        'amount' => 249.995,
                        'outcome' => 'settled',
                        'reference' => 'pi_cent',
                        'plan' => [
                            'status' => 'active',
                            'currency' => 'USD',
                            'total_amount' => 1000,
                            'amount_paid' => 500,
                            'amount_remaining' => 500,
                            'installment_count' => 4,
                            'installments_paid' => 2,
                            'next_due_at' => '2026-09-15',
                            'next_amount' => 250,
                        ],
                    ],
                ],
            ],
            'mail' => [],
        ],
        'cents' => [
            'outcome' => 'settled',
            'plan' => [
                'status' => 'active',
                'amount_paid' => '500.320',
                'unmatched_amount' => null,
                'delinquent_at' => null,
                'stripe_payment_method_id' => 'pm_x',
                'stripe_customer_id' => 'cus_x',
                'card_last4' => null,
            ],
            'parts' => [
                [
                    'sequence' => 1,
                    'status' => 'paid',
                    'reference' => 'pi_first',
                    'paid' => '2026-06-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 2,
                    'status' => 'paid',
                    'reference' => 'pi_cents',
                    'paid' => '2026-07-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 3,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 4,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
            ],
            'sale' => [
                'status' => 'paid',
                'transaction_reference' => null,
            ],
            'audit' => [
                [
                    'sale.installment_paid',
                    'Sale',
                    'the sale',
                    [
                        'amount' => 250.32,
                    ],
                    'installment:event_id:the event',
                ],
            ],
            'sales counted' => [
                'n' => null,
                'r' => null,
            ],
            'usage' => 1,
            'webhooks' => [
                [
                    'installment.paid',
                    [
                        'sequence' => 2,
                        'amount' => 250.32,
                        'outcome' => 'settled',
                        'reference' => 'pi_cents',
                        'plan' => [
                            'status' => 'active',
                            'currency' => 'USD',
                            'total_amount' => 1001.3,
                            'amount_paid' => 500.32,
                            'amount_remaining' => 500.98,
                            'installment_count' => 4,
                            'installments_paid' => 2,
                            'next_due_at' => '2026-09-15',
                            'next_amount' => 250.32,
                        ],
                    ],
                ],
            ],
            'mail' => [],
        ],
        'over' => [
            'outcome' => 'settled',
            'plan' => [
                'status' => 'active',
                'amount_paid' => '500.000',
                'unmatched_amount' => '10.500',
                'delinquent_at' => null,
                'stripe_payment_method_id' => 'pm_x',
                'stripe_customer_id' => 'cus_x',
                'card_last4' => null,
            ],
            'parts' => [
                [
                    'sequence' => 1,
                    'status' => 'paid',
                    'reference' => 'pi_first',
                    'paid' => '2026-06-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 2,
                    'status' => 'paid',
                    'reference' => 'pi_over',
                    'paid' => '2026-07-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 3,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 4,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
            ],
            'sale' => [
                'status' => 'paid',
                'transaction_reference' => null,
            ],
            'audit' => [
                [
                    'sale.installment_paid',
                    'Sale',
                    'the sale',
                    [
                        'amount' => 250.5,
                    ],
                    'installment:event_id:the event',
                ],
            ],
            'sales counted' => [
                'n' => null,
                'r' => null,
            ],
            'usage' => 1,
            'webhooks' => [
                [
                    'installment.paid',
                    [
                        'sequence' => 2,
                        'amount' => 250.5,
                        'outcome' => 'settled',
                        'reference' => 'pi_over',
                        'plan' => [
                            'status' => 'active',
                            'currency' => 'USD',
                            'total_amount' => 1000,
                            'amount_paid' => 500,
                            'amount_remaining' => 500,
                            'installment_count' => 4,
                            'installments_paid' => 2,
                            'next_due_at' => '2026-09-15',
                            'next_amount' => 250,
                        ],
                    ],
                ],
            ],
            'mail' => [],
        ],
        'payoff' => [
            'outcome' => 'settled',
            'plan' => [
                'status' => 'completed',
                'amount_paid' => '750.000',
                'unmatched_amount' => null,
                'delinquent_at' => '2026-07-12T12:00:00.000000Z',
                'stripe_payment_method_id' => 'pm_x',
                'stripe_customer_id' => 'cus_x',
                'card_last4' => null,
            ],
            'parts' => [
                [
                    'sequence' => 1,
                    'status' => 'paid',
                    'reference' => 'pi_first',
                    'paid' => '2026-06-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 2,
                    'status' => 'paid',
                    'reference' => 'pi_payoff',
                    'paid' => '2026-07-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 3,
                    'status' => 'paid',
                    'reference' => 'pi_payoff',
                    'paid' => '2026-07-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 4,
                    'status' => 'cancelled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
            ],
            'sale' => [
                'status' => 'paid',
                'transaction_reference' => null,
            ],
            'audit' => [
                [
                    'sale.installment_paid',
                    'Sale',
                    'the sale',
                    [
                        'amount' => 500,
                    ],
                    'installment:event_id:the event',
                ],
            ],
            'sales counted' => [
                'n' => null,
                'r' => null,
            ],
            'usage' => 1,
            'webhooks' => [
                [
                    'installment.paid',
                    [
                        'sequence' => null,
                        'amount' => 500,
                        'outcome' => 'settled',
                        'reference' => 'pi_payoff',
                        'plan' => [
                            'status' => 'completed',
                            'currency' => 'USD',
                            'total_amount' => 1000,
                            'amount_paid' => 750,
                            'amount_remaining' => 250,
                            'installment_count' => 4,
                            'installments_paid' => 3,
                            'next_due_at' => null,
                            'next_amount' => null,
                        ],
                    ],
                ],
            ],
            'mail' => [],
        ],
        'pinned' => [
            'outcome' => 'settled',
            'plan' => [
                'status' => 'active',
                'amount_paid' => '500.000',
                'unmatched_amount' => null,
                'delinquent_at' => null,
                'stripe_payment_method_id' => 'pm_x',
                'stripe_customer_id' => 'cus_x',
                'card_last4' => null,
            ],
            'parts' => [
                [
                    'sequence' => 1,
                    'status' => 'paid',
                    'reference' => 'pi_first',
                    'paid' => '2026-06-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 2,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => 'card_declined',
                    'next' => '2026-07-16 12:00:00',
                ],
                [
                    'sequence' => 3,
                    'status' => 'paid',
                    'reference' => 'pi_pinned',
                    'paid' => '2026-07-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 4,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
            ],
            'sale' => [
                'status' => 'paid',
                'transaction_reference' => null,
            ],
            'audit' => [
                [
                    'sale.installment_paid',
                    'Sale',
                    'the sale',
                    [
                        'amount' => 250,
                    ],
                    'installment:event_id:the event',
                ],
            ],
            'sales counted' => [
                'n' => null,
                'r' => null,
            ],
            'usage' => 1,
            'webhooks' => [
                [
                    'installment.paid',
                    [
                        'sequence' => null,
                        'amount' => 250,
                        'outcome' => 'settled',
                        'reference' => 'pi_pinned',
                        'plan' => [
                            'status' => 'active',
                            'currency' => 'USD',
                            'total_amount' => 1000,
                            'amount_paid' => 500,
                            'amount_remaining' => 500,
                            'installment_count' => 4,
                            'installments_paid' => 2,
                            'next_due_at' => '2026-07-14',
                            'next_amount' => 250,
                        ],
                    ],
                ],
            ],
            'mail' => [],
        ],
        'sale paid' => [
            'outcome' => 'settled',
            'plan' => [
                'status' => 'completed',
                'amount_paid' => '500.000',
                'unmatched_amount' => null,
                'delinquent_at' => null,
                'stripe_payment_method_id' => 'pm_x',
                'stripe_customer_id' => 'cus_x',
                'card_last4' => null,
            ],
            'parts' => [
                [
                    'sequence' => 1,
                    'status' => 'paid',
                    'reference' => 'pi_first',
                    'paid' => '2026-06-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 2,
                    'status' => 'paid',
                    'reference' => 'pi_last',
                    'paid' => '2026-07-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 3,
                    'status' => 'paid',
                    'reference' => null,
                    'paid' => '2026-07-13 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 4,
                    'status' => 'paid',
                    'reference' => null,
                    'paid' => '2026-07-13 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
            ],
            'sale' => [
                'status' => 'paid',
                'transaction_reference' => 'pi_last',
            ],
            'audit' => [
                [
                    'sale.installment_paid',
                    'Sale',
                    'the sale',
                    [
                        'amount' => 250,
                    ],
                    'installment:event_id:the event',
                ],
            ],
            'sales counted' => [
                'n' => '1',
                'r' => '1000.000',
            ],
            'usage' => 1,
            'webhooks' => [
                ['sale.paid', null],
                [
                    'installment.paid',
                    [
                        'sequence' => 2,
                        'amount' => 250,
                        'outcome' => 'settled',
                        'reference' => 'pi_last',
                        'plan' => [
                            'status' => 'completed',
                            'currency' => 'USD',
                            'total_amount' => 1000,
                            'amount_paid' => 500,
                            'amount_remaining' => 500,
                            'installment_count' => 4,
                            'installments_paid' => 4,
                            'next_due_at' => null,
                            'next_amount' => null,
                        ],
                    ],
                ],
            ],
            'mail' => ['TicketPurchase'],
        ],
        'cancelled plan' => [
            'outcome' => 'dead_plan',
            'plan' => [
                'status' => 'cancelled',
                'amount_paid' => '250.000',
                'unmatched_amount' => '250.000',
                'delinquent_at' => null,
                'stripe_payment_method_id' => 'pm_x',
                'stripe_customer_id' => 'cus_x',
                'card_last4' => null,
            ],
            'parts' => [
                [
                    'sequence' => 1,
                    'status' => 'paid',
                    'reference' => 'pi_first',
                    'paid' => '2026-06-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 2,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => 'card_declined',
                    'next' => '2026-07-16 12:00:00',
                ],
                [
                    'sequence' => 3,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 4,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
            ],
            'sale' => [
                'status' => 'paid',
                'transaction_reference' => null,
            ],
            'audit' => [
                [
                    'sale.installment_failed',
                    'Sale',
                    'the sale',
                    [
                        'reference' => 'pi_dead',
                        'unmatched_amount' => 250,
                    ],
                    'installment:event_id:the event',
                ],
            ],
            'sales counted' => [
                'n' => null,
                'r' => null,
            ],
            'usage' => 0,
            'webhooks' => [
                [
                    'installment.failed',
                    [
                        'sequence' => 2,
                        'amount' => 250,
                        'outcome' => 'dead_plan',
                        'reference' => 'pi_dead',
                        'plan' => [
                            'status' => 'cancelled',
                            'currency' => 'USD',
                            'total_amount' => 1000,
                            'amount_paid' => 250,
                            'amount_remaining' => 750,
                            'installment_count' => 4,
                            'installments_paid' => 1,
                            'next_due_at' => '2026-07-14',
                            'next_amount' => 250,
                        ],
                    ],
                ],
            ],
            'mail' => [],
        ],
        'completed plan' => [
            'outcome' => 'dead_plan',
            'plan' => [
                'status' => 'completed',
                'amount_paid' => '250.000',
                'unmatched_amount' => '250.000',
                'delinquent_at' => null,
                'stripe_payment_method_id' => 'pm_x',
                'stripe_customer_id' => 'cus_x',
                'card_last4' => null,
            ],
            'parts' => [
                [
                    'sequence' => 1,
                    'status' => 'paid',
                    'reference' => 'pi_first',
                    'paid' => '2026-06-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 2,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => 'card_declined',
                    'next' => '2026-07-16 12:00:00',
                ],
                [
                    'sequence' => 3,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 4,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
            ],
            'sale' => [
                'status' => 'paid',
                'transaction_reference' => null,
            ],
            'audit' => [
                [
                    'sale.installment_failed',
                    'Sale',
                    'the sale',
                    [
                        'reference' => 'pi_late',
                        'unmatched_amount' => 250,
                    ],
                    'installment:event_id:the event',
                ],
            ],
            'sales counted' => [
                'n' => null,
                'r' => null,
            ],
            'usage' => 0,
            'webhooks' => [
                [
                    'installment.failed',
                    [
                        'sequence' => 2,
                        'amount' => 250,
                        'outcome' => 'dead_plan',
                        'reference' => 'pi_late',
                        'plan' => [
                            'status' => 'completed',
                            'currency' => 'USD',
                            'total_amount' => 1000,
                            'amount_paid' => 250,
                            'amount_remaining' => 750,
                            'installment_count' => 4,
                            'installments_paid' => 1,
                            'next_due_at' => '2026-07-14',
                            'next_amount' => 250,
                        ],
                    ],
                ],
            ],
            'mail' => [],
        ],
        'nothing due' => [
            'outcome' => 'nothing_due',
            'plan' => [
                'status' => 'active',
                'amount_paid' => '250.000',
                'unmatched_amount' => null,
                'delinquent_at' => null,
                'stripe_payment_method_id' => 'pm_x',
                'stripe_customer_id' => 'cus_x',
                'card_last4' => null,
            ],
            'parts' => [
                [
                    'sequence' => 1,
                    'status' => 'paid',
                    'reference' => 'pi_first',
                    'paid' => '2026-06-15 12:00:00',
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 2,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => 'card_declined',
                    'next' => '2026-07-16 12:00:00',
                ],
                [
                    'sequence' => 3,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
                [
                    'sequence' => 4,
                    'status' => 'scheduled',
                    'reference' => null,
                    'paid' => null,
                    'error' => null,
                    'next' => null,
                ],
            ],
            'sale' => [
                'status' => 'paid',
                'transaction_reference' => null,
            ],
            'audit' => [],
            'sales counted' => [
                'n' => null,
                'r' => null,
            ],
            'usage' => 0,
            'webhooks' => [
                [
                    'installment.failed',
                    [
                        'sequence' => null,
                        'amount' => 250,
                        'outcome' => 'nothing_due',
                        'reference' => 'pi_none',
                        'plan' => [
                            'status' => 'active',
                            'currency' => 'USD',
                            'total_amount' => 1000,
                            'amount_paid' => 250,
                            'amount_remaining' => 750,
                            'installment_count' => 4,
                            'installments_paid' => 1,
                            'next_due_at' => '2026-07-14',
                            'next_amount' => 250,
                        ],
                    ],
                ],
            ],
            'mail' => [],
        ],
        'card' => [
            'lookups' => [0, 1],
            'state' => [
                'outcome' => 'settled/settled',
                'plan' => [
                    'status' => 'active',
                    'amount_paid' => '750.000',
                    'unmatched_amount' => null,
                    'delinquent_at' => null,
                    'stripe_payment_method_id' => 'pm_new',
                    'stripe_customer_id' => 'cus_x',
                    'card_last4' => '4242',
                ],
                'parts' => [
                    [
                        'sequence' => 1,
                        'status' => 'paid',
                        'reference' => 'pi_first',
                        'paid' => '2026-06-15 12:00:00',
                        'error' => null,
                        'next' => null,
                    ],
                    [
                        'sequence' => 2,
                        'status' => 'paid',
                        'reference' => 'pi_same',
                        'paid' => '2026-07-15 12:00:00',
                        'error' => null,
                        'next' => null,
                    ],
                    [
                        'sequence' => 3,
                        'status' => 'paid',
                        'reference' => 'pi_new',
                        'paid' => '2026-07-15 12:00:00',
                        'error' => null,
                        'next' => null,
                    ],
                    [
                        'sequence' => 4,
                        'status' => 'scheduled',
                        'reference' => null,
                        'paid' => null,
                        'error' => null,
                        'next' => null,
                    ],
                ],
                'sale' => [
                    'status' => 'paid',
                    'transaction_reference' => null,
                ],
                'audit' => [
                    [
                        'sale.installment_paid',
                        'Sale',
                        'the sale',
                        [
                            'amount' => 250,
                        ],
                        'installment:event_id:the event',
                    ],
                    [
                        'sale.installment_paid',
                        'Sale',
                        'the sale',
                        [
                            'amount' => 250,
                        ],
                        'installment:event_id:the event',
                    ],
                ],
                'sales counted' => [
                    'n' => null,
                    'r' => null,
                ],
                'usage' => 2,
                'webhooks' => [
                    [
                        'installment.paid',
                        [
                            'sequence' => 2,
                            'amount' => 250,
                            'outcome' => 'settled',
                            'reference' => 'pi_same',
                            'plan' => [
                                'status' => 'active',
                                'currency' => 'USD',
                                'total_amount' => 1000,
                                'amount_paid' => 500,
                                'amount_remaining' => 500,
                                'installment_count' => 4,
                                'installments_paid' => 2,
                                'next_due_at' => '2026-09-15',
                                'next_amount' => 250,
                            ],
                        ],
                    ],
                    [
                        'installment.paid',
                        [
                            'sequence' => 3,
                            'amount' => 250,
                            'outcome' => 'settled',
                            'reference' => 'pi_new',
                            'plan' => [
                                'status' => 'active',
                                'currency' => 'USD',
                                'total_amount' => 1000,
                                'amount_paid' => 750,
                                'amount_remaining' => 250,
                                'installment_count' => 4,
                                'installments_paid' => 3,
                                'next_due_at' => '2026-10-15',
                                'next_amount' => 250,
                            ],
                        ],
                    ],
                ],
                'mail' => [],
            ],
        ],
        'no intent' => [
            'lookups' => 0,
            'state' => [
                'outcome' => 'settled',
                'plan' => [
                    'status' => 'active',
                    'amount_paid' => '500.000',
                    'unmatched_amount' => null,
                    'delinquent_at' => null,
                    'stripe_payment_method_id' => 'pm_x',
                    'stripe_customer_id' => 'cus_x',
                    'card_last4' => null,
                ],
                'parts' => [
                    [
                        'sequence' => 1,
                        'status' => 'paid',
                        'reference' => 'pi_first',
                        'paid' => '2026-06-15 12:00:00',
                        'error' => null,
                        'next' => null,
                    ],
                    [
                        'sequence' => 2,
                        'status' => 'paid',
                        'reference' => 'cs_session',
                        'paid' => '2026-07-15 12:00:00',
                        'error' => null,
                        'next' => null,
                    ],
                    [
                        'sequence' => 3,
                        'status' => 'scheduled',
                        'reference' => null,
                        'paid' => null,
                        'error' => null,
                        'next' => null,
                    ],
                    [
                        'sequence' => 4,
                        'status' => 'scheduled',
                        'reference' => null,
                        'paid' => null,
                        'error' => null,
                        'next' => null,
                    ],
                ],
                'sale' => [
                    'status' => 'paid',
                    'transaction_reference' => null,
                ],
                'audit' => [
                    [
                        'sale.installment_paid',
                        'Sale',
                        'the sale',
                        [
                            'amount' => 250,
                        ],
                        'installment:event_id:the event',
                    ],
                ],
                'sales counted' => [
                    'n' => null,
                    'r' => null,
                ],
                'usage' => 1,
                'webhooks' => [
                    [
                        'installment.paid',
                        [
                            'sequence' => 2,
                            'amount' => 250,
                            'outcome' => 'settled',
                            'reference' => 'cs_session',
                            'plan' => [
                                'status' => 'active',
                                'currency' => 'USD',
                                'total_amount' => 1000,
                                'amount_paid' => 500,
                                'amount_remaining' => 500,
                                'installment_count' => 4,
                                'installments_paid' => 2,
                                'next_due_at' => '2026-09-15',
                                'next_amount' => 250,
                            ],
                        ],
                    ],
                ],
                'mail' => [],
            ],
        ],
        'card replay' => [
            'lookups' => [1, 1],
            'state' => [
                'outcome' => 'already_settled/dead_plan',
                'plan' => [
                    'status' => 'cancelled',
                    'amount_paid' => '250.000',
                    'unmatched_amount' => '250.000',
                    'delinquent_at' => null,
                    'stripe_payment_method_id' => 'pm_late',
                    'stripe_customer_id' => 'cus_x',
                    'card_last4' => null,
                ],
                'parts' => [
                    [
                        'sequence' => 1,
                        'status' => 'paid',
                        'reference' => 'pi_first',
                        'paid' => '2026-06-15 12:00:00',
                        'error' => null,
                        'next' => null,
                    ],
                    [
                        'sequence' => 2,
                        'status' => 'paid',
                        'reference' => 'pi_two',
                        'paid' => '2026-07-15 12:00:00',
                        'error' => 'card_declined',
                        'next' => '2026-07-16 12:00:00',
                    ],
                    [
                        'sequence' => 3,
                        'status' => 'scheduled',
                        'reference' => null,
                        'paid' => null,
                        'error' => null,
                        'next' => null,
                    ],
                    [
                        'sequence' => 4,
                        'status' => 'scheduled',
                        'reference' => null,
                        'paid' => null,
                        'error' => null,
                        'next' => null,
                    ],
                ],
                'sale' => [
                    'status' => 'paid',
                    'transaction_reference' => null,
                ],
                'audit' => [
                    [
                        'sale.installment_failed',
                        'Sale',
                        'the sale',
                        [
                            'reference' => 'pi_dead',
                            'unmatched_amount' => 250,
                        ],
                        'installment:event_id:the event',
                    ],
                ],
                'sales counted' => [
                    'n' => null,
                    'r' => null,
                ],
                'usage' => 0,
                'webhooks' => [
                    [
                        'installment.failed',
                        [
                            'sequence' => 3,
                            'amount' => 250,
                            'outcome' => 'dead_plan',
                            'reference' => 'pi_dead',
                            'plan' => [
                                'status' => 'cancelled',
                                'currency' => 'USD',
                                'total_amount' => 1000,
                                'amount_paid' => 250,
                                'amount_remaining' => 750,
                                'installment_count' => 4,
                                'installments_paid' => 2,
                                'next_due_at' => '2026-09-15',
                                'next_amount' => 250,
                            ],
                        ],
                    ],
                ],
                'mail' => [],
            ],
        ],
    ];

    /** Each case as recorded from the code before it was shaped. */
    private function pin(string $case, array $got): void
    {
        $this->assertSame(self::PINNED[$case], json_decode(json_encode($got), true), $case);
    }
}
