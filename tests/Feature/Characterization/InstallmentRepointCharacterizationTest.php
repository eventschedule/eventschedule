<?php

namespace Tests\Feature\Characterization;

use App\Models\SaleInstallmentPlan;
use App\Models\User;
use App\Services\Ticketing\InstallmentService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins how the installment pay page re-points a plan at the organizer's live Stripe account
 * (InstallmentController::pay()), ahead of that going down to InstallmentService: every card field
 * of the old account dropped, the change logged, and a plan left alone when the account is the
 * one it holds or it holds none. The Stripe call after it fails offline; the state is written
 * first.
 */
class InstallmentRepointCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const CARD = [
        'stripe_customer_id' => 'cus_old',
        'stripe_payment_method_id' => 'pm_old',
        'card_brand' => 'visa',
        'card_last4' => '4242',
        'card_exp_month' => 4,
        'card_exp_year' => 2031,
    ];

    /** @return array{0: User, 1: SaleInstallmentPlan} */
    private function plan(?string $snapshot = 'acct_merchant'): array
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        $owner->stripe_account_id = 'acct_merchant';
        $owner->save();

        $role = $this->createRole($owner, 'venue');
        $event = $this->createEvent($role, ['payment_method' => 'stripe', 'installments_enabled' => true, 'installment_count' => 4, 'starts_at' => now()->addMonths(3)->format('Y-m-d H:i:s')]);
        $ticket = $this->createTicket($event, ['price' => 1000, 'quantity' => 10]);
        $sale = $this->createSale($event, $role, ['status' => 'paid', 'payment_amount' => 1000, 'email' => 'buyer@gmail.com'], $ticket);

        $plan = app(InstallmentService::class)->createPlan($sale, $event, 1000.00, 'USD');
        $plan->installments->firstWhere('sequence', 1)->update(['status' => 'paid', 'paid_at' => now()]);
        $plan->forceFill(self::CARD + ['amount_paid' => 250, 'stripe_account_id' => $snapshot])->save();

        return [$owner, $plan->fresh()];
    }

    private function pay(SaleInstallmentPlan $plan)
    {
        return $this->post(route('installment.pay', ['plan_id' => UrlUtils::encodeId($plan->id), 'secret' => $plan->secret]), ['mode' => 'next'])->assertRedirect();
    }

    private function card(SaleInstallmentPlan $plan): array
    {
        return array_intersect_key($plan->fresh()->getAttributes(), self::CARD);
    }

    public function test_a_new_account_takes_the_plan_and_every_card_field_of_the_old_one_goes(): void
    {
        [$owner, $plan] = $this->plan();
        $owner->forceFill(['stripe_account_id' => 'acct_reconnected'])->save();
        Log::spy();

        $this->pay($plan);

        $this->assertSame('acct_reconnected', $plan->fresh()->stripe_account_id);
        $this->assertSame(array_fill_keys(array_keys(self::CARD), null), $this->card($plan));
        Log::shouldHaveReceived('warning')->with('Installment plan re-pointed at a new connected account', [
            'plan_id' => $plan->id,
            'old_account' => 'acct_merchant',
            'new_account' => 'acct_reconnected',
        ])->once();
    }

    public function test_the_same_account_leaves_the_plan_alone(): void
    {
        [, $plan] = $this->plan();

        $this->pay($plan);

        $this->assertSame('acct_merchant', $plan->fresh()->stripe_account_id);
        $this->assertEquals(self::CARD, $this->card($plan));
    }

    public function test_a_plan_with_no_account_of_its_own_is_left_alone(): void
    {
        [, $plan] = $this->plan(null);

        $this->pay($plan);

        $this->assertNull($plan->fresh()->stripe_account_id);
        $this->assertEquals(self::CARD, $this->card($plan));
    }
}
