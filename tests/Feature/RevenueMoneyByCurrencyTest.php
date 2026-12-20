<?php

namespace Tests\Feature;

use App\View\Admin\RevenuePage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * /admin/revenue sums its money per currency. It grouped on the expression that names the
 * currency, `GROUP BY UPPER(COALESCE(NULLIF(...), 'USD'))`, which MariaDB 10.3 to 10.11 cannot
 * match to the same expression in the select list under ONLY_FULL_GROUP_BY (set by Laravel's
 * strict mode), so the page was a 1055 on those installs. The currency is now worked out in a
 * derived table and grouped on as a plain column outside it. CI runs MySQL, which accepts both
 * shapes, so the shape itself is asserted here as well as the totals.
 */
class RevenueMoneyByCurrencyTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_money_is_summed_per_currency_with_an_empty_code_counted_as_usd(): void
    {
        $role = $this->createRole($this->createOwner());

        $usd = $this->createEvent($role, ['ticket_currency_code' => 'usd']);
        $empty = $this->createEvent($role);
        DB::table('events')->where('id', $empty->id)->update(['ticket_currency_code' => '']);
        $eur = $this->createEvent($role, ['ticket_currency_code' => 'EUR']);

        $this->createSale($usd, $role, ['status' => 'paid', 'payment_amount' => 30]);
        $this->createSale($empty, $role, ['status' => 'paid', 'payment_amount' => 5.5]);
        $this->createSale($eur, $role, ['status' => 'paid', 'payment_amount' => 40]);
        $this->createSale($eur, $role, ['status' => 'paid', 'payment_amount' => 2.25]);
        $this->createSale($eur, $role, ['status' => 'unpaid', 'payment_amount' => 15]);

        $paid = (new RevenuePage)->moneyByCurrencyQuery('paid')
            ->pluck('total', 'currency')
            ->map(fn ($total) => (float) $total)
            ->sortKeys()
            ->all();

        $this->assertSame(['EUR' => 42.25, 'USD' => 35.5], $paid);

        $unpaid = (new RevenuePage)->moneyByCurrencyQuery('unpaid')->pluck('total', 'currency')->map(fn ($total) => (float) $total)->all();
        $this->assertSame(['EUR' => 15.0], $unpaid);

        $none = (new RevenuePage)->moneyByCurrencyQuery('paid', [now()->addDay(), now()->addDays(2)])->get();
        $this->assertCount(0, $none);
    }

    public function test_the_grouping_names_a_plain_column_of_a_derived_table(): void
    {
        $sql = (new RevenuePage)->moneyByCurrencyQuery('paid')->toSql();

        $this->assertMatchesRegularExpression('/ from \(select .+\) as `money` group by `currency`$/s', $sql);
    }
}
