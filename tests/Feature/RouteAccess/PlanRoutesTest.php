<?php

namespace Tests\Feature\RouteAccess;

use App\Models\Referral;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Tests\Support\RouteAccess\World;

/** What a schedule pays for its plan is its owner's alone. Stripe is a stub (StripeStub). */
class PlanRoutesTest extends RouteAccessTestCase
{
    private const ITEMS = ['object' => 'list', 'data' => [['id' => 'si_1', 'object' => 'subscription_item', 'quantity' => 1, 'price' => ['id' => 'price_pm', 'object' => 'price', 'product' => 'prod_1', 'recurring' => ['usage_type' => 'licensed']]]]];

    private static function stripe(): array
    {
        return [
            'subscription' => ['status' => 'active', 'items' => self::ITEMS, 'current_period_end' => now()->addMonth()->getTimestamp()],
            'customer' => ['invoice_settings' => ['default_payment_method' => null]],
            'price' => ['recurring' => ['usage_type' => 'licensed'], 'product' => 'prod_1'],
            'payment_method' => ['customer' => 'cus_alder', 'type' => 'card', 'card' => ['fingerprint' => 'f', 'brand' => 'visa', 'last4' => '4242', 'checks' => ['cvc_check' => 'pass']]],
            'balance_transaction' => ['object' => 'customer_balance_transaction', 'customer' => 'cus_alder'],
        ];
    }

    protected function settings(): void
    {
        config([
            'mail.default' => 'smtp', 'mail.from.address' => 'install@people.dev', 'queue.default' => 'database',
            'cashier.secret' => 'sk_test_walk', 'cashier.key' => 'pk_test_walk', 'services.stripe_platform.key' => 'pk_test_walk', 'services.stripe_platform.secret' => 'sk_test_walk',
            'services.stripe_platform.price_monthly' => 'price_pm', 'services.stripe_platform.price_yearly' => 'price_py',
            'services.stripe_platform.enterprise_price_monthly' => 'price_em', 'services.stripe_platform.enterprise_price_yearly' => 'price_ey',
        ]);
    }

    protected function furnish(World $world): void
    {
        $world->role->forceFill(['stripe_id' => 'cus_'.$world->name])->saveQuietly();
        $world->plan = $world->role->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_'.$world->name, 'stripe_status' => 'active', 'stripe_price' => 'price_pm', 'quantity' => 1]);
        $world->plan->items()->create(['stripe_id' => 'si_'.$world->name, 'stripe_product' => 'prod_1', 'stripe_price' => 'price_pm', 'quantity' => 1]);
        $world->referral = (new Referral)->forceFill([
            'referrer_user_id' => $world->owner->id, 'referred_user_id' => $this->person('friend', $world->name)->id,
            'status' => 'qualified', 'plan_type' => 'pro', 'subscribed_at' => now()->subMonths(2), 'qualified_at' => now()->subMonth(),
        ]);
        $world->referral->save();
    }

    public static function asks(): array
    {
        $plan = fn (array $with = [], array $row = []) => fn (World $at) => [
            'to' => ['subdomain' => $at->role->subdomain], 'with' => $with, 'on' => 'hosted',
            // The plan as it has to be for this one, for whoever asks.
            'first' => fn () => $row ? $at->plan->newQuery()->update($row) : null,
            'stripe' => self::stripe(),
        ];
        // Somebody who has no plan yet, which is who the checkout is for.
        $none = fn (array $ask) => fn (World $at) => $ask + [
            'to' => ['subdomain' => $at->role->subdomain], 'on' => 'hosted',
            'first' => function (): void {
                DB::table('subscription_items')->delete();
                DB::table('subscriptions')->delete();
                Role::query()->update(['plan_type' => 'free', 'plan_expires' => null]);
            },
            'stripe' => self::stripe(),
        ];

        return [
            'GET /{subdomain}/subscribe' => $none(['gives' => 'setup_intent_1_secret']),
            'POST /{subdomain}/subscribe' => $none(['with' => ['plan' => 'monthly', 'tier' => 'pro', 'payment_method' => 'pm_1']]),
            'GET /{subdomain}/subscription/portal' => fn (World $at) => ['gives' => 'https://stripe.test/session'] + $plan()($at),
            'POST /{subdomain}/subscription/cancel' => $plan(['reason' => 'season_over']),
            'POST /{subdomain}/subscription/resume' => $plan([], ['ends_at' => now()->addWeek()]),
            'POST /{subdomain}/subscription/end-trial' => $plan([], ['stripe_status' => 'trialing', 'trial_ends_at' => now()->addWeek()]),
            'POST /{subdomain}/subscription/swap' => $plan(['plan' => 'yearly', 'tier' => 'enterprise']),
            'POST /{subdomain}/paywall-seen' => fn (World $at) => ['json' => true] + $plan()($at),

            'GET /referrals' => fn () => ['on' => 'hosted', 'gives' => '?ref='],
            'POST /referrals/apply-credit' => fn (World $at, World $its) => ['on' => 'hosted', 'stripe' => self::stripe(), 'with' => ['referral_id' => $its->hash('referral'), 'role_id' => $at->hash('role')], 'may' => ['owner'], 'not' => ['guest', 'stranger', 'follower', 'viewer', 'removed', 'admin', 'rival']],
        ];
    }
}
