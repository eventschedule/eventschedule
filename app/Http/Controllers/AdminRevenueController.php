<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Traits\AdminReportPeriods;
use App\Models\Role;
use App\Models\SubscriptionCancellation;
use App\Services\Admin\AdminAlertService;
use App\Services\Admin\AuditService;
use App\Utils\UrlUtils;
use App\View\Admin\RevenuePage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        return view('admin.revenue', (new RevenuePage)->load($range, $dates));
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
