<?php

namespace Tests\Feature;

use App\Services\Demo\DemoService;
use App\Utils\MoneyUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * /admin/revenue sums sales platform-wide, and the demo schedule's sales are re-seeded every hour
 * as paid Stripe sales, so without an exclusion they are most of every figure on the page.
 */
class AdminRevenueTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true]);
    }

    public function test_the_headline_figures_exclude_demo_sales(): void
    {
        $admin = $this->createOwner(true);

        // Seeded the way DemoService seeds it: the schedule's contact address is DEMO_EMAIL.
        $demo = $this->createRole($this->createOwner(), 'curator', [
            'subdomain' => DemoService::DEMO_ROLE_SUBDOMAIN, 'email' => DemoService::DEMO_EMAIL,
        ]);
        $demoEvent = $this->createEvent($demo);
        $this->createSale($demoEvent, $demo, ['status' => 'paid', 'payment_amount' => 5000]);
        $this->createSale($demoEvent, $demo, ['status' => 'unpaid', 'payment_amount' => 700]);

        $real = $this->createRole($this->createOwner());
        $realEvent = $this->createEvent($real);
        $this->createSale($realEvent, $real, ['status' => 'paid', 'payment_amount' => 30]);

        // Named before cleanSubdomain() reserved the prefix: real money, and it must count.
        $legacy = $this->createRole($this->createOwner(), 'venue', ['subdomain' => 'demo-night']);
        $legacyEvent = $this->createEvent($legacy);
        $this->createSale($legacyEvent, $legacy, ['status' => 'paid', 'payment_amount' => 20]);

        $response = $this->withSession(['admin_password_confirmed_at' => now()->timestamp])
            ->actingAs($admin)
            ->get('/admin/revenue');

        $response->assertOk();
        $this->assertEquals(50, $response->viewData('totalRevenue'));
        $this->assertEquals(50, $response->viewData('revenueInPeriod'));
        $this->assertSame(2, $response->viewData('totalSales'));
        $this->assertSame(2, $response->viewData('salesInPeriod'));
        $this->assertSame(0, $response->viewData('pendingSales'));
        $this->assertEquals(0, $response->viewData('pendingRevenue'));

        // The table below the totals applies the same exclusion.
        $this->assertEqualsCanonicalizing(
            [$realEvent->id, $legacyEvent->id],
            $response->viewData('recentSales')->pluck('event_id')->all()
        );
    }

    /**
     * Until v1.0.102 deleting a paid sale left its status at "paid", so an older install holds rows
     * that are gone from the Sales page and its export and were still in every figure here.
     */
    public function test_a_deleted_sale_is_in_no_figure_and_not_in_the_list(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->createEvent($role);
        $kept = $this->createSale($event, $role, ['status' => 'paid', 'payment_amount' => 30]);

        foreach (['paid' => 500, 'unpaid' => 70, 'refunded' => 60, 'amount_mismatch' => 50] as $status => $amount) {
            $this->createSale($event, $role, ['status' => $status, 'payment_amount' => $amount, 'is_deleted' => true]);
        }

        $response = $this->withSession(['admin_password_confirmed_at' => now()->timestamp])
            ->actingAs($this->createOwner(true))
            ->get('/admin/revenue')
            ->assertOk();

        $this->assertEquals(30, $response->viewData('totalRevenue'));
        $this->assertEquals(30, $response->viewData('revenueInPeriod'));
        $this->assertSame(1, $response->viewData('totalSales'));
        $this->assertSame(1, $response->viewData('salesInPeriod'));
        $this->assertEquals(0, $response->viewData('refundRate'));
        $this->assertSame(0, $response->viewData('pendingSales'));
        $this->assertEquals(0, $response->viewData('pendingRevenue'));
        $this->assertSame([$kept->id], $response->viewData('recentSales')->pluck('id')->all());
    }

    /**
     * A sale has no currency of its own: it is in its event's ticket currency. The headline
     * figures summed every paid sale's amount and printed the total with the platform's symbol,
     * so 30 dollars, 40 euros and 100 shekels were "$170". Each figure is one currency now: the
     * platform's own in the tile, the others named beside it.
     */
    public function test_money_in_different_currencies_is_never_added_together(): void
    {
        $admin = $this->createOwner(true);
        $role = $this->createRole($this->createOwner());

        $usd = $this->createEvent($role, ['ticket_currency_code' => 'USD']);
        $unset = $this->createEvent($role);   // no currency set: shown as USD everywhere else
        $eur = $this->createEvent($role, ['ticket_currency_code' => 'EUR']);
        $ils = $this->createEvent($role, ['ticket_currency_code' => 'ils']);

        $this->createSale($usd, $role, ['status' => 'paid', 'payment_amount' => 30]);
        $this->createSale($unset, $role, ['status' => 'paid', 'payment_amount' => 5]);
        $this->createSale($eur, $role, ['status' => 'paid', 'payment_amount' => 40]);
        $this->createSale($ils, $role, ['status' => 'paid', 'payment_amount' => 100]);
        $this->createSale($eur, $role, ['status' => 'unpaid', 'payment_amount' => 15]);
        $this->createSale($usd, $role, ['status' => 'unpaid', 'payment_amount' => 7]);

        $response = $this->withSession(['admin_password_confirmed_at' => now()->timestamp])
            ->actingAs($admin)
            ->get('/admin/revenue')
            ->assertOk();

        $this->assertSame('USD', platform_currency());
        $this->assertEquals(35, $response->viewData('totalRevenue'));
        $this->assertEquals(35, $response->viewData('revenueInPeriod'));
        $this->assertEquals(7, $response->viewData('pendingRevenue'));
        $this->assertEquals(['EUR' => 40.0, 'ILS' => 100.0], $response->viewData('otherRevenue'));
        $this->assertEquals(['EUR' => 15.0], $response->viewData('otherPending'));
        // Every sale is still counted as a sale.
        $this->assertSame(4, $response->viewData('totalSales'));

        $html = $response->getContent();
        $this->assertStringContainsString(e(plan_price(35)), $html);
        $this->assertStringNotContainsString(e(plan_price(175)), $html);
        $this->assertSame(1, substr_count($html, e(MoneyUtils::format(40, 'EUR'))), 'euros named once, beside the total');
        $this->assertSame(1, substr_count($html, e(MoneyUtils::format(100, 'ILS'))));
        $this->assertSame(1, substr_count($html, e(MoneyUtils::format(15, 'EUR'))), 'and the unpaid euros beside what is pending');
    }

    /**
     * What Stripe bills, plan by plan, with the trials beside it and the at-risk part inside it.
     * It was the admin dashboard's until 2026-10, when that card was cut to its totals; it lives
     * here now, on the page about money.
     */
    public function test_mrr_is_broken_down_by_plan_with_the_trials_beside_it(): void
    {
        config([
            'services.stripe_platform.price_monthly' => 'price_pro_m',
            'services.stripe_platform.price_monthly_amount' => '7',
            'services.stripe_platform.enterprise_price_monthly' => 'price_ent_m',
            'services.stripe_platform.enterprise_price_monthly_amount' => '21',
        ]);

        // A card on file, as checkout always leaves: a trial without one is not counted in what the
        // trials would add (RecurringRevenue::breakdown()).
        $subscribe = function (string $price, string $status, array $attrs = []) {
            $role = $this->createRole($this->createOwner(), 'venue', ['plan_type' => 'free', 'plan_expires' => null, 'plan_source' => null, 'pm_type' => 'card']);
            $role->subscriptions()->create(array_merge([
                'type' => 'default', 'stripe_id' => 'sub_'.Str::random(14), 'stripe_status' => $status,
                'stripe_price' => $price, 'quantity' => 1,
            ], $attrs));
        };
        $subscribe('price_pro_m', 'active');
        $subscribe('price_pro_m', 'past_due');
        $subscribe('price_ent_m', 'trialing', ['trial_ends_at' => now()->addDays(5)]);

        $response = $this->withSession(['admin_password_confirmed_at' => now()->timestamp])
            ->actingAs($this->createOwner(true))
            ->get('/admin/revenue')
            ->assertOk()
            ->assertSee(__('messages.admin_mrr_by_plan'))
            ->assertSee(__('messages.admin_dash_outside_stripe'));
        $html = $response->getContent();

        $this->assertEquals(14, $response->viewData('recurring')['totals']['mrr']);
        $this->assertStringContainsString(plan_price(14), $html);
        $this->assertStringContainsString('+'.plan_price(21), $html, 'the trial is what it would add');
        $this->assertStringContainsString(__('messages.admin_dash_of_mrr', ['amount' => plan_price(7)]), $html, 'the past-due renewal is the part at risk');
    }

    public function test_selfhost_has_no_mrr_card(): void
    {
        config(['app.hosted' => false]);

        $this->withSession(['admin_password_confirmed_at' => now()->timestamp])
            ->actingAs($this->createOwner(true))
            ->get('/admin/revenue')
            ->assertOk()
            ->assertDontSee(__('messages.admin_mrr_by_plan'));
    }

    /** A deleted one is listed while the gateway holds its money: it can be refunded, and not approved. */
    public function test_a_deleted_mismatch_offers_its_refund_and_no_approval(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->createEvent($role);
        $attrs = ['status' => 'amount_mismatch', 'payment_method' => 'stripe'];
        $waiting = $this->createSale($event, $role, $attrs + ['transaction_reference' => 'pi_waiting']);
        $deleted = $this->createSale($event, $role, $attrs + ['transaction_reference' => 'pi_deleted', 'is_deleted' => true]);

        $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($this->createOwner(true))
            ->get('/admin/revenue')->assertOk()
            ->assertSee(route('admin.sale.approve', $waiting->id))->assertSee(route('admin.sale.refund', $waiting->id))
            ->assertSee(route('admin.sale.refund', $deleted->id))->assertDontSee(route('admin.sale.approve', $deleted->id));
    }
}
