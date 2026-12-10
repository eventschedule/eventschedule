<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\UsageDaily;
use App\Services\Admin\UsageTrackingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Stripe\Customer;
use Stripe\Exception\InvalidRequestException;
use Stripe\PaymentMethod;
use Stripe\StripeClient;
use Stripe\Subscription;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins a Pro schedule's checkout for Enterprise (SubscriptionController::store(), the branch that
 * swaps the subscription it has), ahead of that branch becoming a step of its own: the price
 * swapped to by the term asked for, the plan written at once (tier, term, and no grant left
 * behind), the message, and a failure at Stripe counted and answered without touching the plan.
 * Stripe is faked at the container, as Cashier resolves it there.
 */
class SubscriptionUpgradeCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** The price each swap asked for. */
    private array $swapped = [];

    private bool $stripeFails = false;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.hosted' => true,
            'cashier.key' => 'pk_test_fixture',
            'cashier.secret' => 'sk_test_fixture',
            'services.stripe_platform.price_monthly' => 'price_pro_m',
            'services.stripe_platform.price_yearly' => 'price_pro_y',
            'services.stripe_platform.enterprise_price_monthly' => 'price_ent_m',
            'services.stripe_platform.enterprise_price_yearly' => 'price_ent_y',
        ]);

        $test = $this;
        $customers = new class
        {
            public function retrieve($id, $params = null, $opts = null)
            {
                return Customer::constructFrom(['id' => $id, 'invoice_settings' => ['default_payment_method' => 'pm_test']]);
            }
        };
        $paymentMethods = new class
        {
            public function retrieve($id, $params = null, $opts = null)
            {
                return PaymentMethod::constructFrom(['id' => $id, 'type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242', 'fingerprint' => 'fp_upgrade', 'checks' => ['cvc_check' => 'pass']]]);
            }
        };
        $subscriptions = new class($test)
        {
            public function __construct(private $test) {}

            public function update($id, $params = null, $opts = null)
            {
                return $this->test->stripeSwap($id, $params);
            }

            public function retrieve($id, $params = null, $opts = null)
            {
                return Subscription::constructFrom([
                    'id' => $id,
                    'object' => 'subscription',
                    'status' => 'active',
                    'items' => ['object' => 'list', 'data' => [['id' => 'si_0', 'object' => 'subscription_item', 'price' => ['id' => 'price_pro_m', 'product' => 'prod_pro', 'recurring' => ['usage_type' => 'licensed']], 'quantity' => 1]]],
                ]);
            }
        };
        $client = new class($customers, $paymentMethods, $subscriptions)
        {
            public function __construct(public object $customers, public object $paymentMethods, public object $subscriptions) {}
        };
        $this->app->bind(StripeClient::class, fn () => $client);
    }

    /** Stripe's answer to the swap: the subscription on the price asked for. */
    public function stripeSwap(string $id, array $params): Subscription
    {
        if ($this->stripeFails) {
            throw new InvalidRequestException('No such subscription');
        }
        $price = $params['items'][0]['price'] ?? null;
        $this->swapped[] = $price;

        return Subscription::constructFrom([
            'id' => $id,
            'object' => 'subscription',
            'status' => 'active',
            'items' => ['object' => 'list', 'data' => [['id' => 'si_1', 'object' => 'subscription_item', 'price' => ['id' => $price, 'product' => 'prod_ent', 'recurring' => ['usage_type' => 'licensed']], 'quantity' => 1]]],
        ]);
    }

    private function proSchedule(): array
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['plan_type' => 'pro', 'plan_term' => 'month', 'plan_source' => 'admin', 'plan_expires' => null]);
        $role->forceFill(['stripe_id' => 'cus_1'])->save();
        $role->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_1', 'stripe_status' => 'active', 'stripe_price' => 'price_pro_m', 'quantity' => 1]);

        return [$owner, $role->fresh()];
    }

    private function upgrade($owner, Role $role, string $plan)
    {
        return $this->actingAs($owner)->post('/'.$role->subdomain.'/subscribe', ['payment_method' => 'pm_test', 'plan' => $plan, 'tier' => 'enterprise']);
    }

    public function test_the_subscription_is_swapped_and_the_plan_written(): void
    {
        [$owner, $role] = $this->proSchedule();

        $this->upgrade($owner, $role, 'monthly')
            ->assertRedirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'plan']))
            ->assertSessionHas('message', __('messages.subscription_updated'));

        $this->assertSame(['price_ent_m'], $this->swapped);
        $role->refresh();
        $this->assertSame('enterprise', $role->plan_type);
        $this->assertSame('month', $role->plan_term);
        $this->assertNull($role->plan_source);
        $this->assertSame(0, UsageDaily::where('operation', UsageTrackingService::STRIPE_SUBSCRIPTION_FAILED)->count());
    }

    public function test_a_yearly_upgrade_is_a_yearly_term(): void
    {
        [$owner, $role] = $this->proSchedule();

        $this->upgrade($owner, $role, 'yearly')->assertSessionHas('message', __('messages.subscription_updated'));

        $this->assertSame(['price_ent_y'], $this->swapped);
        $this->assertSame('year', $role->fresh()->plan_term);
    }

    public function test_a_failure_at_stripe_is_counted_and_leaves_the_plan(): void
    {
        [$owner, $role] = $this->proSchedule();
        $this->stripeFails = true;

        $this->from('/somewhere')->upgrade($owner, $role, 'monthly')
            ->assertRedirect('/somewhere')
            ->assertSessionHas('error', __('messages.subscription_error'));

        $role->refresh();
        $this->assertSame('pro', $role->plan_type);
        $this->assertSame('admin', $role->plan_source);
        $this->assertSame(1, (int) UsageDaily::where('operation', UsageTrackingService::STRIPE_SUBSCRIPTION_FAILED)->where('role_id', $role->id)->sum('count'));
    }
}
