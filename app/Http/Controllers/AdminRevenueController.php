<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Traits\AdminReportPeriods;
use App\Models\BoostBillingRecord;
use App\Models\BoostCampaign;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SubscriptionCancellation;
use App\Services\AdminAlertService;
use App\Services\AdminPlanCounts;
use App\Services\AuditService;
use App\Services\BoostBillingService;
use App\Services\DemoService;
use App\Services\RecurringRevenue;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Subscription;
use Stripe\Exception\InvalidRequestException;

/**
 * Moved verbatim out of AdminController, one controller per admin page (docs/REFACTOR_PLAN.md, S2.1).
 */
class AdminRevenueController extends Controller
{
    use AdminReportPeriods;

    /**
     * Display the admin revenue page.
     */
    public function revenue(Request $request)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Get date range
        $range = $request->input('range', 'last_30_days');
        $dates = $this->getDateRange($range);
        $startDate = $dates['start'];
        $endDate = $dates['end'];

        // Revenue & Sales Metrics. The demo's sales are re-seeded every hour as paid Stripe
        // sales, so without this they dominate every figure below. $recentSales uses the same
        // exclusion, so the table and the totals agree about every sale.
        $sales = fn () => Sale::query()->whereNotIn('event_id', DemoService::demoEventIdsQuery());

        // A sale has no currency of its own: it is in its event's ticket currency (USD where the
        // event sets none, as MoneyUtils::format() reads it). Summed across every event, dollars,
        // euros and shekels became one number under the platform's symbol. So money is added per
        // currency: the platform's own is the figure in each tile, the rest are named beside it.
        $platformCurrency = strtoupper(platform_currency());
        $saleCurrency = "UPPER(COALESCE(NULLIF(events.ticket_currency_code, ''), 'USD'))";
        $moneyByCurrency = fn (string $status, ?array $between = null) => $sales()
            ->leftJoin('events', 'events.id', '=', 'sales.event_id')
            ->where('sales.status', $status)
            ->when($between, fn ($query) => $query->whereBetween('sales.created_at', $between))
            ->selectRaw("$saleCurrency as currency, SUM(sales.payment_amount) as total")
            ->groupByRaw($saleCurrency)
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

        // What Stripe is billing, plan by plan, and the paid plans nobody is billed for. Hosted
        // only, where there is billing. Moved here from the admin dashboard, whose corner card
        // keeps the totals alone.
        $recurring = config('app.hosted') ? RecurringRevenue::breakdown() : null;
        $outsideStripe = config('app.hosted') ? ['granted' => AdminPlanCounts::manual(), 'trial' => AdminPlanCounts::trial()] : null;

        // Revenue trends
        $trendData = $this->getTrendData($startDate, $endDate);

        // Amount mismatch sales and boosts
        $mismatchSales = Sale::with('event:id,name')
            ->where('status', 'amount_mismatch')
            ->orderByDesc('created_at')
            ->get();

        $mismatchBoosts = BoostCampaign::with('event:id,name', 'user:id,name,email')
            ->where('billing_status', 'amount_mismatch')
            ->orderByDesc('created_at')
            ->get();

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

        // Recent sales for detailed table
        $recentSales = Sale::with('event:id,name')
            ->whereNotIn('event_id', DemoService::demoEventIdsQuery())
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return view('admin.revenue', compact(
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
        ));
    }

    /**
     * Cancel, in Stripe, a subscription that is still billing for a deleted schedule.
     *
     * The button on the #orphaned-subscriptions panel. There is no schedule left to cancel
     * through, so this goes to Stripe by subscription id - and it acts ONLY on a row that still
     * matches AdminAlertService::orphanedBilling(), so a crafted id cannot end a live customer's
     * plan. Refunds stay a person's decision in the Stripe dashboard.
     */
    public function cancelOrphanedSubscription($subscription): RedirectResponse
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $back = redirect(route('admin.revenue').'#orphaned-subscriptions');

        $row = AdminAlertService::orphanedBilling()
            ->where('subscriptions.id', UrlUtils::decodeId($subscription))
            ->first(['subscriptions.id', 'subscriptions.stripe_id', 'subscriptions.role_id']);

        if (! $row) {
            return $back->with('error', __('messages.orphaned_subscription_not_found'));
        }

        try {
            Cashier::stripe()->subscriptions->cancel($row->stripe_id);
        } catch (\Throwable $e) {
            // Already over on Stripe's side, and only our row is stale: record it, as
            // CancelBillingForDeletion::handle() does. Anything else is a real failure.
            if (! ($e instanceof InvalidRequestException && Role::stripeSubscriptionIsOver($row->stripe_id))) {
                report($e);

                return $back->with('error', __('messages.orphaned_subscription_cancel_failed'));
            }
        }

        // The customer.subscription.deleted webhook does this too, but not before the redirect
        // renders, and the panel should not still list the row the operator just cancelled.
        Subscription::whereKey($row->id)
            ->whereNull('ends_at')
            ->update(['stripe_status' => 'canceled', 'ends_at' => now()]);

        SubscriptionCancellation::record([
            'role_id' => $row->role_id,
            'stripe_subscription_id' => $row->stripe_id,
            'source' => 'admin',
        ]);

        AuditService::log(
            AuditService::SUBSCRIPTION_CANCEL,
            auth()->id(),
            'Subscription',
            $row->id,
            null,
            ['stripe_id' => $row->stripe_id],
            'Cancelled a subscription still billing for a deleted schedule',
        );

        return $back->with('message', __('messages.orphaned_subscription_cancelled', ['id' => $row->stripe_id]));
    }
}
