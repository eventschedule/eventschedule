<?php

namespace Tests\Feature\Characterization;

use App\Models\AnalyticsEventsDaily;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Demo\DemoService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Characterization\Concerns\AdminReportGolden;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The platform admin's revenue page (/admin/revenue), held before its reads move to a page
 * view-model (lane 14h): money per currency over all time and the window, sales, refunds and
 * pending, the boost markup, the subscription and trial counts (hosted only), what Stripe bills,
 * the trend series, and the lists the alerts link to (amount mismatches, unconfirmed refunds,
 * subscriptions on a price no longer sold, subscriptions still billing for a deleted schedule),
 * with the demo's sales left out. A golden master: see AdminReportGolden.
 *
 * One change it cannot see, because it changes nothing: upper-casing platform_currency() again
 * (PlatformCurrency::code() already does).
 */
class AdminRevenuePageCharacterizationTest extends TestCase
{
    use AdminReportGolden;
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['app.hosted' => true, 'app.is_nexus' => true]);
        config([
            'services.stripe_platform.price_monthly' => 'price_pro_m',
            'services.stripe_platform.price_monthly_amount' => '7',
            'services.stripe_platform.price_yearly' => 'price_pro_y',
            'services.stripe_platform.price_yearly_amount' => '70',
            'services.stripe_platform.enterprise_price_monthly' => 'price_ent_m',
            'services.stripe_platform.enterprise_price_monthly_amount' => '21',
            'services.stripe_platform.enterprise_price_yearly' => null,
        ]);
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));
        $this->goldenVolatile[] = 'referral_code';
        $this->goldenKeyTables['subscription_id'] = 'subscriptions';
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_revenue_page_shows_what_it_did(): void
    {
        $admin = $this->goldenAdmin();
        $owner = $this->createOwner();
        DB::table('users')->where('id', $owner->id)->update(['name' => 'Olive Owner', 'email' => 'olive.owner@gmail.com']);
        $owner = $owner->fresh();

        $role = function (string $subdomain, array $attrs = []) use ($owner): Role {
            return $this->createRole($owner, $attrs['type'] ?? 'venue', ['subdomain' => $subdomain, 'name' => ucfirst($subdomain)] + $attrs);
        };
        $shop = $role('shop');
        $demo = $role(DemoService::DEMO_ROLE_SUBDOMAIN, ['email' => DemoService::DEMO_EMAIL]);
        $legacy = $role('demo-night');

        $event = fn (Role $on, string $slug, array $attrs = []) => $this->createEvent($on, ['name' => $slug, 'slug' => $slug] + $attrs);
        $usd = $event($shop, 'usd-show', ['ticket_currency_code' => 'USD']);
        $unset = $event($shop, 'unset-show');
        $eur = $event($shop, 'eur-show', ['ticket_currency_code' => 'EUR']);
        $ils = $event($shop, 'ils-show', ['ticket_currency_code' => 'ils']);
        $demoShow = $event($demo, 'demo-show');
        $legacyShow = $event($legacy, 'legacy-show');

        $sale = function ($on, Role $by, string $status, $amount, string $at, string $name) {
            $sale = $this->createSale($on, $by, ['status' => $status, 'payment_amount' => $amount, 'name' => $name, 'email' => $name.'@gmail.com', 'secret' => 'secret-'.$name]);
            DB::table('sales')->where('id', $sale->id)->update(['created_at' => $at, 'updated_at' => $at]);

            return $sale->fresh();
        };
        $sale($usd, $shop, 'paid', 30, '2026-11-30 10:00:00', 'p-usd');
        $sale($unset, $shop, 'paid', 5, '2026-11-26 10:00:00', 'p-unset');
        $sale($usd, $shop, 'paid', 11, '2026-09-01 10:00:00', 'p-old');
        $sale($eur, $shop, 'paid', 40, '2026-11-20 10:00:00', 'p-eur');
        $sale($eur, $shop, 'paid', 4, '2026-08-20 10:00:00', 'p-eur-old');
        $sale($ils, $shop, 'paid', 100, '2026-11-28 10:00:00', 'p-ils');
        $sale($eur, $shop, 'unpaid', 15, '2026-11-29 10:00:00', 'u-eur');
        $sale($usd, $shop, 'unpaid', 7, '2026-10-01 10:00:00', 'u-usd');
        $refunded = $sale($usd, $shop, 'refunded', 9, '2026-11-27 10:00:00', 'r-usd');
        $sale($usd, $shop, 'amount_mismatch', 3, '2026-11-25 10:00:00', 'm-usd');
        $sale($usd, $shop, 'expired', 8, '2026-11-24 10:00:00', 'x-usd');
        $sale($demoShow, $demo, 'paid', 5000, '2026-11-30 11:00:00', 'demo-paid');
        $sale($demoShow, $demo, 'unpaid', 700, '2026-11-30 12:00:00', 'demo-unpaid');
        $sale($demoShow, $demo, 'refunded', 70, '2026-11-30 12:30:00', 'demo-refunded');
        $sale($legacyShow, $legacy, 'paid', 20, '2026-11-29 13:00:00', 'legacy-paid');
        // A currency left blank is the event's USD.
        $blank = $event($shop, 'blank-show');
        DB::table('events')->where('id', $blank->id)->update(['ticket_currency_code' => '']);
        $sale($blank->fresh(), $shop, 'paid', 13, '2026-11-28 11:00:00', 'p-blank');
        // The trend series reads analytics, from the window's first day on.
        foreach ([['2026-11-02', 4.5], ['2026-11-01', 9], ['2026-12-02', 1.25]] as [$day, $revenue]) {
            AnalyticsEventsDaily::create(['event_id' => $usd->id, 'date' => $day, 'revenue' => $revenue, 'sales_count' => 1]);
        }
        // Accounts for the trend's sign-up series: one signs in with Google only, and so does the demo account.
        $google = User::factory()->create(['name' => 'Gia Google', 'email' => 'gia.google@gmail.com', 'password' => null, 'google_oauth_id' => 'g-gia']);
        $demoUser = User::factory()->create(['name' => 'Demo', 'email' => DemoService::DEMO_EMAIL, 'password' => null, 'google_oauth_id' => 'g-demo']);
        DB::table('users')->whereIn('id', [$google->id, $demoUser->id])->update(['created_at' => '2026-11-27 09:00:00']);
        // One on the window's first day: the series' days are the days something was made, so without
        // her the first day's revenue above would have no day to show on.
        $early = User::factory()->create(['name' => 'Eve Early', 'email' => 'eve.early@gmail.com', 'email_verified_at' => '2026-11-02 08:00:00']);
        DB::table('users')->where('id', $early->id)->update(['created_at' => '2026-11-02 08:00:00']);

        $refund = function (Sale $of, string $status, string $at, string $key) use ($admin): void {
            DB::table('sale_refunds')->insert(['sale_id' => $of->id, 'amount' => 9, 'currency_code' => 'USD', 'gateway' => 'stripe', 'status' => $status,
                'idempotency_key' => $key, 'user_id' => $admin->id, 'created_at' => $at, 'updated_at' => $at]);
        };
        $refund($refunded, 'pending', '2026-12-02 14:00:00', 'k1');
        $refund($refunded, 'awaiting_reconciliation', '2026-12-02 13:00:00', 'k2');
        $refund($refunded, 'pending', '2026-12-02 14:50:00', 'k3');
        $refund($refunded, 'succeeded', '2026-12-02 12:00:00', 'k4');

        $campaign = function (string $name, array $attrs) use ($usd, $shop, $owner): int {
            return DB::table('boost_campaigns')->insertGetId($attrs + ['name' => $name, 'event_id' => $usd->id, 'role_id' => $shop->id, 'user_id' => $owner->id,
                'user_budget' => 50, 'currency_code' => 'USD', 'created_at' => '2026-11-20 10:00:00', 'updated_at' => '2026-11-20 10:00:00']);
        };
        $paid = $campaign('paid-boost', ['status' => 'completed', 'billing_status' => 'charged']);
        $campaign('mismatch-boost', ['status' => 'pending_payment', 'billing_status' => 'amount_mismatch', 'created_at' => '2026-11-22 10:00:00']);
        $campaign('mismatch-boost-2', ['status' => 'pending_payment', 'billing_status' => 'amount_mismatch', 'created_at' => '2026-11-23 10:00:00']);
        $bill = fn (string $type, string $status, $markup, string $at) => DB::table('boost_billing_records')->insert(['boost_campaign_id' => $paid, 'type' => $type, 'amount' => 60, 'meta_spend' => 50,
            'markup_amount' => $markup, 'status' => $status, 'created_at' => $at, 'updated_at' => $at]);
        $bill('charge', 'completed', 2.5, '2026-11-21 10:00:00');
        $bill('charge', 'completed', 4, '2026-09-01 10:00:00');
        $bill('charge', 'pending', 10, '2026-11-21 11:00:00');
        $bill('refund', 'completed', 1, '2026-11-22 10:00:00');
        // Most of all the markup ever taken was in euros, long ago: the label is over all of it.
        $euros = $campaign('euro-boost', ['status' => 'completed', 'billing_status' => 'charged', 'currency_code' => 'EUR', 'created_at' => '2026-03-01 10:00:00']);
        DB::table('boost_billing_records')->insert(['boost_campaign_id' => $euros, 'type' => 'charge', 'amount' => 900, 'meta_spend' => 800,
            'markup_amount' => 100, 'status' => 'completed', 'created_at' => '2026-03-01 10:00:00', 'updated_at' => '2026-03-01 10:00:00']);

        // Subscriptions and trials (hosted only).
        $billed = function (string $subdomain, ?string $price, string $status, array $roleAttrs = [], array $subAttrs = []) use ($role): Role {
            $r = $role($subdomain, ['plan_type' => 'free', 'plan_expires' => null, 'pm_type' => 'card'] + $roleAttrs);
            $r->subscriptions()->create($subAttrs + ['type' => 'default', 'stripe_id' => 'sub_'.$subdomain, 'stripe_status' => $status, 'stripe_price' => $price, 'quantity' => 1]);

            return $r;
        };
        $billed('pro-active', 'price_pro_m', 'active', ['trial_ends_at' => '2026-10-01 00:00:00']);
        $billed('pro-yearly', 'price_pro_y', 'active');
        $billed('ent-trial', 'price_ent_m', 'trialing', [], ['trial_ends_at' => '2026-12-09 00:00:00']);
        $billed('pro-pastdue', 'price_pro_m', 'past_due');
        $billed('pro-canceled', 'price_pro_m', 'canceled', [], ['ends_at' => '2026-11-01 00:00:00']);
        $billed('old-price', 'price_retired', 'active', ['name' => 'Old Price Co']);
        $billed('no-price', null, 'active');
        $billed('past-due-trial', 'price_pro_m', 'past_due', ['trial_ends_at' => '2026-10-15 00:00:00']);
        $other = $role('other-type');
        $other->subscriptions()->create(['type' => 'addon', 'stripe_id' => 'sub_other_type', 'stripe_status' => 'active', 'stripe_price' => 'price_retired_addon', 'quantity' => 1]);
        $gone = $billed('gone', 'price_pro_m', 'active', ['name' => 'Gone Co']);
        DB::table('roles')->where('id', $gone->id)->update(['is_deleted' => true, 'subdomain_before_delete' => 'gone', 'subdomain' => 'gone-deleted-1']);
        $goneOld = $billed('gone-old', 'price_pro_m', 'past_due');
        DB::table('roles')->where('id', $goneOld->id)->update(['is_deleted' => true]);
        DB::table('subscriptions')->insert(['role_id' => 999999, 'type' => 'default', 'stripe_id' => 'sub_ownerless', 'stripe_status' => 'active', 'stripe_price' => 'price_pro_m', 'quantity' => 1, 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00']);
        $role('on-trial', ['plan_type' => 'free', 'plan_expires' => null, 'trial_ends_at' => '2026-12-20 00:00:00']);
        $role('trial-over', ['plan_type' => 'free', 'plan_expires' => null, 'trial_ends_at' => '2026-11-20 00:00:00']);
        $role('demo-trial', ['plan_type' => 'free', 'plan_expires' => null, 'trial_ends_at' => '2026-12-20 00:00:00']);
        $role('granted', ['plan_type' => 'pro', 'plan_expires' => '2027-03-01']);

        $this->goldenLabel(['users', 'roles', 'events', 'sales', 'sale_refunds', 'boost_campaigns', 'subscriptions']);

        foreach ([null, 'last_7_days', 'all'] as $range) {
            $url = '/admin/revenue'.($range ? '?range='.$range : '');
            $this->goldenRecordResponse($url, $this->goldenGet($admin, $url), ['unrecognizedSubscriptions' => 'subscriptions', 'orphanedSubscriptions' => 'subscriptions']);
        }
        // An install that sells no plans has no subscription on a withdrawn price.
        config(['services.stripe_platform.price_monthly' => null, 'services.stripe_platform.price_yearly' => null, 'services.stripe_platform.enterprise_price_monthly' => null]);
        $this->goldenRecordResponse('/admin/revenue no plans sold', $this->goldenGet($admin, '/admin/revenue'), ['unrecognizedSubscriptions' => 'subscriptions', 'orphanedSubscriptions' => 'subscriptions']);
        config(['app.hosted' => false]);
        $this->goldenRecordResponse('/admin/revenue selfhost', $this->goldenGet($admin, '/admin/revenue'), ['unrecognizedSubscriptions' => 'subscriptions', 'orphanedSubscriptions' => 'subscriptions']);
        $this->goldenRecordResponse('/admin/revenue as a member', $this->goldenGet($owner, '/admin/revenue'));

        $this->goldenAssert('admin_revenue_page.json');
    }
}
