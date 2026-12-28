<?php

namespace App\View\Admin;

use App\Models\BoostBillingRecord;
use App\Models\BoostCampaign;
use App\Models\Role;
use App\Models\Sale;
use App\Queries\Admin\PlatformTrends;
use App\Services\Admin\AdminAlertService;
use App\Services\Admin\AdminPlanCounts;
use App\Services\Demo\DemoService;
use App\Services\Growth\RecurringRevenue;
use App\Services\Promotions\BoostBillingService;
use App\Utils\MoneyUtils;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Cashier\Subscription;

/**
 * The platform admin's revenue page (/admin/revenue): ticket money in each currency (the platform's
 * in the tiles, the rest beside them), sales, refunds and what is pending, with the demo's sales left
 * out; the boost markup; on hosted, the subscriptions and trials and what Stripe bills plan by plan;
 * the trend series; and the lists the alerts on /admin link to. A page view-model of
 * AdminRevenueController::revenue(), its body moved unchanged (docs/REFACTOR_PLAN.md, lane 14h); the
 * door reads the range and works out its dates.
 */
final class RevenuePage
{
    /**
     * @param  mixed  $range  the address's range ('last_30_days' when absent)
     * @param  array  $dates  the window it names (AdminDateRange::for())
     */
    public function load($range, array $dates): array
    {
        $startDate = $dates['start'];
        $endDate = $dates['end'];

        [$platformCurrency, $totalRevenue, $revenueInPeriod, $otherRevenue, $totalSales, $salesInPeriod, $refundRate, $pendingSales, $pendingRevenue, $otherPending] = $this->ticketMoney($startDate, $endDate);

        [$boostMarkupTotal, $boostMarkupInPeriod, $boostMarkupCurrency] = $this->boostMarkup($startDate, $endDate);

        [$activeSubscriptions, $trialingSubscriptions, $canceledSubscriptions, $pastDueSubscriptions, $rolesOnTrial, $convertedFromTrial, $expiredTrialsNoSub] = $this->subscriptionHealth();

        // What Stripe is billing, plan by plan, and the paid plans nobody is billed for. Hosted
        // only, where there is billing. Moved here from the admin dashboard, whose corner card
        // keeps the totals alone.
        $recurring = config('app.hosted') ? RecurringRevenue::breakdown() : null;
        $outsideStripe = config('app.hosted') ? ['granted' => AdminPlanCounts::manual(), 'trial' => AdminPlanCounts::trial()] : null;

        // Revenue trends
        $trendData = (new PlatformTrends)->series($startDate, $endDate);

        [$mismatchSales, $mismatchBoosts] = $this->amountMismatches();

        $unconfirmedRefunds = $this->unconfirmedRefunds();

        $unrecognizedSubscriptions = $this->unrecognizedSubscriptions();

        $orphanedSubscriptions = $this->orphanedSubscriptions();

        // Recent sales for detailed table
        $recentSales = Sale::with('event:id,name')
            ->whereNotIn('event_id', DemoService::demoEventIdsQuery())
            ->where('is_deleted', false)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return compact(
            'totalRevenue',
            'revenueInPeriod',
            'totalSales',
            'salesInPeriod',
            'refundRate',
            'pendingSales',
            'pendingRevenue',
            'otherRevenue',
            'otherPending',
            'platformCurrency',
            'boostMarkupTotal',
            'boostMarkupInPeriod',
            'boostMarkupCurrency',
            'activeSubscriptions',
            'trialingSubscriptions',
            'canceledSubscriptions',
            'pastDueSubscriptions',
            'rolesOnTrial',
            'convertedFromTrial',
            'expiredTrialsNoSub',
            'trendData',
            'range',
            'recentSales',
            'mismatchSales',
            'mismatchBoosts',
            'unconfirmedRefunds',
            'unrecognizedSubscriptions',
            'orphanedSubscriptions',
            'recurring',
            'outsideStripe'
        );
    }

    /**
     * Ticket money and sales, all time and in the window, with what was refunded and what is waiting
     * to be paid, the demo's left out.
     */
    /**
     * The non-demo sales of one status, summed per currency: one row per upper-case currency code
     * (`currency`) with its `total`. A sale is in its event's ticket currency, USD where the event
     * sets none or an empty one.
     *
     * The currency is worked out in a derived table and grouped on as a plain column outside it.
     * MariaDB 10.3 to 10.11 cannot match `GROUP BY UPPER(COALESCE(NULLIF(...)))` to the same
     * expression in the select list under ONLY_FULL_GROUP_BY, which Laravel's strict mode sets,
     * and answered 1055 for the whole page; a GROUP BY on the alias would bind to a column of that
     * name first on MySQL. A plain column of a derived table works on every MySQL and MariaDB.
     *
     * @param  array{0: mixed, 1: mixed}|null  $between  the window on sales.created_at, if any
     */
    public function moneyByCurrencyQuery(string $status, ?array $between = null): Builder
    {
        $money = Sale::query()
            ->whereNotIn('sales.event_id', DemoService::demoEventIdsQuery())
            ->leftJoin('events', 'events.id', '=', 'sales.event_id')
            ->where('sales.status', $status)
            ->where('sales.is_deleted', false)
            ->when($between, fn ($query) => $query->whereBetween('sales.created_at', $between))
            ->selectRaw("UPPER(COALESCE(NULLIF(events.ticket_currency_code, ''), 'USD')) as currency, sales.payment_amount");

        return DB::query()->fromSub($money, 'money')
            ->selectRaw('currency, SUM(payment_amount) as total')
            ->groupBy('currency');
    }

    private function ticketMoney($startDate, $endDate): array
    {
        // Revenue & Sales Metrics. The demo's sales are re-seeded every hour as paid Stripe
        // sales, so without this they dominate every figure below. $recentSales uses the same
        // exclusion, so the table and the totals agree about every sale.
        // Never a deleted sale, as on the Sales page and its export: until v1.0.102 deleting a paid
        // sale left its status at "paid", and an older install still holds such rows.
        $sales = fn () => Sale::query()->whereNotIn('event_id', DemoService::demoEventIdsQuery())->where('is_deleted', false);

        // A sale has no currency of its own: it is in its event's ticket currency (USD where the
        // event sets none, as MoneyUtils::format() reads it). Summed across every event, dollars,
        // euros and shekels became one number under the platform's symbol. So money is added per
        // currency: the platform's own is the figure in each tile, the rest are named beside it.
        $platformCurrency = strtoupper(platform_currency());
        $moneyByCurrency = fn (string $status, ?array $between = null) => $this->moneyByCurrencyQuery($status, $between)
            ->pluck('total', 'currency')
            ->map(fn ($total) => (float) $total);

        $paidByCurrency = $moneyByCurrency('paid');
        $totalRevenue = $paidByCurrency->get($platformCurrency, 0);
        $revenueInPeriod = $moneyByCurrency('paid', [$startDate, $endDate])->get($platformCurrency, 0);
        $otherRevenue = $paidByCurrency->except($platformCurrency)->sortKeys()->all();

        $totalSales = $sales()->where('status', 'paid')->count();
        $salesInPeriod = $sales()->where('status', 'paid')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();

        $refundedSales = $sales()->where('status', 'refunded')->count();
        $refundRate = ($totalSales + $refundedSales) > 0 ? round(($refundedSales / ($totalSales + $refundedSales)) * 100, 1) : 0;

        $pendingSales = $sales()->where('status', 'unpaid')->count();
        $unpaidByCurrency = $moneyByCurrency('unpaid');
        $pendingRevenue = $unpaidByCurrency->get($platformCurrency, 0);
        $otherPending = $unpaidByCurrency->except($platformCurrency)->sortKeys()->all();

        return [$platformCurrency, $totalRevenue, $revenueInPeriod, $otherRevenue, $totalSales, $salesInPeriod, $refundRate, $pendingSales, $pendingRevenue, $otherPending];
    }

    private function boostMarkup($startDate, $endDate): array
    {
        // Boost markup revenue
        $boostMarkupTotal = BoostBillingRecord::where('type', 'charge')
            ->where('status', 'completed')
            ->sum('markup_amount');
        $boostMarkupInPeriod = BoostBillingRecord::where('type', 'charge')
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->sum('markup_amount');
        // One code for both figures, resolved over ALL markup rather than the window's: the
        // in-period number is a slice of the total and the two must not disagree on a label.
        $boostMarkupCurrency = BoostBillingService::markupCurrency();

        return [$boostMarkupTotal, $boostMarkupInPeriod, $boostMarkupCurrency];
    }

    /**
     * Subscriptions by Stripe status and the trials, on a hosted install (zero elsewhere).
     */
    private function subscriptionHealth(): array
    {
        // Subscription Health (for hosted mode)
        $activeSubscriptions = 0;
        $trialingSubscriptions = 0;
        $canceledSubscriptions = 0;
        $pastDueSubscriptions = 0;
        $rolesOnTrial = 0;
        $convertedFromTrial = 0;
        $expiredTrialsNoSub = 0;

        if (config('app.hosted')) {
            $subscriptionStats = Subscription::selectRaw('stripe_status, COUNT(*) as count')
                ->groupBy('stripe_status')
                ->pluck('count', 'stripe_status')
                ->toArray();

            $activeSubscriptions = $subscriptionStats['active'] ?? 0;
            $trialingSubscriptions = $subscriptionStats['trialing'] ?? 0;
            $canceledSubscriptions = $subscriptionStats['canceled'] ?? 0;
            $pastDueSubscriptions = $subscriptionStats['past_due'] ?? 0;

            $rolesOnTrial = Role::whereNotNull('user_id')
                ->whereNotNull('trial_ends_at')
                ->where('trial_ends_at', '>', now())
                ->where('subdomain', '!=', DemoService::DEMO_ROLE_SUBDOMAIN)
                ->where('subdomain', 'not like', 'demo-%')
                ->count();

            $convertedFromTrial = Role::whereNotNull('user_id')
                ->whereNotNull('trial_ends_at')
                ->whereHas('subscriptions', function ($q) {
                    $q->where('stripe_status', 'active');
                })
                ->where('subdomain', '!=', DemoService::DEMO_ROLE_SUBDOMAIN)
                ->where('subdomain', 'not like', 'demo-%')
                ->count();

            $expiredTrialsNoSub = Role::whereNotNull('user_id')
                ->whereNotNull('trial_ends_at')
                ->where('trial_ends_at', '<', now())
                ->whereDoesntHave('subscriptions', function ($q) {
                    $q->where('stripe_status', 'active');
                })
                ->where('subdomain', '!=', DemoService::DEMO_ROLE_SUBDOMAIN)
                ->where('subdomain', 'not like', 'demo-%')
                ->count();
        }

        return [$activeSubscriptions, $trialingSubscriptions, $canceledSubscriptions, $pastDueSubscriptions, $rolesOnTrial, $convertedFromTrial, $expiredTrialsNoSub];
    }

    private function amountMismatches(): array
    {
        // Amount mismatch sales and boosts
        $mismatchSales = Sale::with('event:id,name')
            ->where('status', 'amount_mismatch')
            ->orderByDesc('created_at')
            ->get();

        $mismatchBoosts = BoostCampaign::with('event:id,name', 'user:id,name,email')
            ->where('billing_status', 'amount_mismatch')
            ->orderByDesc('created_at')
            ->get();

        return [$mismatchSales, $mismatchBoosts];
    }

    private function unconfirmedRefunds()
    {
        // Refund claims the gateway never confirmed. Same predicate as AdminAlertService's
        // refunds_unconfirmed row, which links here - the alert says how many, this says which,
        // because the operator cannot query production themselves.
        //
        // Nothing in the app will ever resolve these: a retry after the idempotency key expires is
        // how one refund becomes two, so they are settled by a person against the gateway's own
        // dashboard. Until then the claim holds its amount against the sale's refundable balance,
        // so the owner's Refund control is gone and, if the sale reached `refunded` anyway, money
        // that may never have moved is being counted as returned.
        $unconfirmedRefunds = AdminAlertService::unconfirmedRefunds()
            ->with('sale.event:id,name')
            ->orderBy('created_at')
            ->get();

        return $unconfirmedRefunds;
    }

    private function unrecognizedSubscriptions()
    {
        // Live subscriptions on a Stripe price ID config no longer names. Same predicate as
        // AdminAlertService's subscriptions_unrecognized row, which links here - the alert says
        // how many, this says which, because the operator cannot query production themselves.
        //
        // PlanPriceUtils::amountFor() returns null for an unrecognized price, so the billing ones
        // among these contribute nothing to the dashboard's ARR or the growth page's MRR while
        // Stripe keeps charging them. This list is wider than what RecurringRevenue counts - it
        // also carries trials and deleted schedules - because it is about the withdrawn tier, not
        // the revenue figure.
        $configuredPriceIds = AdminAlertService::configuredPriceIds();

        // leftJoin, not join. subscriptions.role_id carries no foreign key, and until every delete
        // path learned to cancel first (CancelBillingForDeletion::handle()) a deleted schedule left
        // an actively-billing row behind - some still exist. An inner join hides exactly those,
        // and the alert - which counts without joining - would then report a number this panel
        // cannot show, linking a red row to an empty page. An ownerless subscription still being
        // charged is the worst case, not one to drop.
        $unrecognizedSubscriptions = $configuredPriceIds === [] ? collect() : DB::table('subscriptions')
            ->leftJoin('roles', 'roles.id', '=', 'subscriptions.role_id')
            ->where('subscriptions.type', 'default')
            ->whereIn('subscriptions.stripe_status', ['active', 'trialing', 'past_due'])
            ->where(fn ($q) => AdminAlertService::unrecognizedPrice($q, $configuredPriceIds))
            ->orderBy('subscriptions.created_at')
            ->get([
                'subscriptions.stripe_price',
                'subscriptions.stripe_status',
                'subscriptions.created_at',
                'roles.name as role_name',
                'roles.subdomain as role_subdomain',
            ]);

        return $unrecognizedSubscriptions;
    }

    private function orphanedSubscriptions()
    {
        // Subscriptions still billing for a deleted schedule. Same query as AdminAlertService's
        // subscriptions_orphaned row, which links here. stripe_id is the column that matters: the
        // schedule is gone, so the subscription ID is the only handle left to cancel it by in
        // the Stripe dashboard.
        $orphanedSubscriptions = AdminAlertService::orphanedBilling()
            ->orderBy('subscriptions.created_at')
            ->get([
                'subscriptions.id',
                'subscriptions.stripe_id',
                'subscriptions.stripe_status',
                'subscriptions.created_at',
                'roles.name as role_name',
                // The original name when markDeleted() released it; older soft-deletes were
                // never renamed, so they still hold it in subdomain.
                DB::raw('COALESCE(roles.subdomain_before_delete, roles.subdomain) as role_subdomain'),
            ]);

        return $orphanedSubscriptions;
    }
}
