<?php

namespace App\Http\Controllers;

use App\Actions\Plans\CancelOrphanedSubscription;
use App\Http\Controllers\Traits\AdminReportPeriods;
use App\Services\Admin\AdminAlertService;
use App\Utils\UrlUtils;
use App\View\Admin\RevenuePage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Cashier\Subscription;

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

        if (! app(CancelOrphanedSubscription::class)->handle($row->id, $row->stripe_id, $row->role_id, auth()->id())) {
            return $back->with('error', __('messages.orphaned_subscription_cancel_failed'));
        }

        return $back->with('message', __('messages.orphaned_subscription_cancelled', ['id' => $row->stripe_id]));
    }
}
