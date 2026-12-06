<?php

namespace Tests\Feature\Characterization;

use App\Actions\Schedules\CancelBillingForDeletion;
use App\Exceptions\BillingCancellationException;
use App\Models\Role;
use App\Services\Admin\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient;
use Stripe\Subscription;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins what cancelling a schedule's billing before it is deleted writes, ahead of the move of
 * RoleBillable::cancelBillingForDeletion() to an Action (REFACTOR_PLAN.md P-B): how many it counts,
 * the churn row and the audit row for each, nothing for a schedule that is not a Stripe customer,
 * and which refusal from Stripe is taken as "already over" (only an invalid-request refusal that
 * Stripe confirms) and is then neither counted nor recorded. Stripe is faked at the container, as
 * in DeletingCancelsBillingTest.
 */
class CancelBillingForDeletionCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private object $stripe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->stripe = new class
        {
            public array $cancelled = [];

            public ?\Throwable $failWith = null;

            public string $remoteStatus = 'active';

            public function cancel($id, $params = null, $opts = null)
            {
                if ($this->failWith) {
                    throw $this->failWith;
                }
                $this->cancelled[] = $id;

                return Subscription::constructFrom(['id' => $id, 'status' => 'canceled']);
            }

            public function retrieve($id, $params = null, $opts = null)
            {
                return Subscription::constructFrom(['id' => $id, 'status' => $this->remoteStatus]);
            }
        };

        $client = new class($this->stripe)
        {
            public function __construct(public object $subscriptions) {}
        };

        $this->app->bind(StripeClient::class, fn () => $client);
    }

    private function subscription(Role $role, string $status = 'active'): string
    {
        $id = 'sub_'.Str::random(14);
        DB::table('subscriptions')->insert([
            'role_id' => $role->id, 'type' => 'default', 'stripe_id' => $id, 'stripe_status' => $status,
            'stripe_price' => 'price_pro_monthly', 'quantity' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function customer(array $attrs = []): Role
    {
        $role = $this->createRole($this->createOwner(), 'venue', $attrs);
        DB::table('roles')->where('id', $role->id)->update(['stripe_id' => 'cus_'.Str::random(14)]);

        return $role->fresh();
    }

    public function test_a_live_subscription_is_cancelled_counted_and_recorded(): void
    {
        // One subscription: Cashier loads each one's owner on its own, which QueryGuard would
        // report for two (a schedule has one live subscription in practice).
        $actor = $this->createOwner();
        $role = $this->customer(['plan_type' => 'pro', 'plan_term' => 'year']);
        $stripeId = $this->subscription($role, 'past_due');
        $this->subscription($role, 'canceled');

        $this->assertSame(1, app(CancelBillingForDeletion::class)->handle($role, $actor->id));
        $this->assertSame([$stripeId], $this->stripe->cancelled);

        $churn = DB::table('subscription_cancellations')->get();
        $this->assertCount(1, $churn);
        $this->assertSame($stripeId, $churn[0]->stripe_subscription_id);
        $this->assertSame($role->id, (int) $churn[0]->role_id);
        $this->assertSame($actor->id, (int) $churn[0]->user_id);
        $this->assertSame('schedule_deleted', $churn[0]->source);
        $this->assertSame('pro', $churn[0]->plan_type);
        $this->assertSame('year', $churn[0]->plan_term);

        $audit = DB::table('audit_logs')->where('action', AuditService::SUBSCRIPTION_CANCEL)->get();
        $this->assertCount(1, $audit);
        $this->assertSame($actor->id, (int) $audit[0]->user_id);
        $this->assertSame('Role', $audit[0]->model_type);
        $this->assertSame($role->id, (int) $audit[0]->model_id);
        $this->assertSame(['stripe_id' => $stripeId], json_decode($audit[0]->new_values, true));
        $this->assertSame('Cancelled because the schedule is being deleted', $audit[0]->metadata);
    }

    public function test_a_schedule_that_is_no_stripe_customer_is_left_alone(): void
    {
        $role = $this->createRole($this->createOwner());
        $this->subscription($role);

        $this->assertSame(0, app(CancelBillingForDeletion::class)->handle($role));
        $this->assertSame([], $this->stripe->cancelled);
        $this->assertSame(0, DB::table('subscription_cancellations')->count());
    }

    public function test_a_subscription_stripe_says_is_over_is_marked_not_counted(): void
    {
        $role = $this->customer();
        $stripeId = $this->subscription($role);
        $this->stripe->failWith = InvalidRequestException::factory('already canceled');
        $this->stripe->remoteStatus = 'canceled';

        $this->assertSame(0, app(CancelBillingForDeletion::class)->handle($role));
        $this->assertSame('canceled', DB::table('subscriptions')->where('stripe_id', $stripeId)->value('stripe_status'));
        $this->assertSame(0, DB::table('subscription_cancellations')->count());
    }

    public function test_any_other_refusal_aborts_even_when_stripe_says_it_is_over(): void
    {
        $role = $this->customer();
        $this->subscription($role);
        $this->stripe->failWith = new ApiConnectionException('network down');
        $this->stripe->remoteStatus = 'canceled';

        $this->expectException(BillingCancellationException::class);
        app(CancelBillingForDeletion::class)->handle($role);
    }
}
