<?php

namespace App\View\Sales;

use App\Models\Event;
use App\Models\Sale;
use App\Models\User;
use App\Services\Payments\PaymentGatewayDriver;
use Illuminate\Support\Facades\DB;

/**
 * The sales the signed-in person may see on the Sales tab and in its export: their events', primaries
 * and ungrouped sales unless asked otherwise, upcoming unless past ones are asked for, matched against
 * the search box. A page view-model of the Sales tab (SaleAdminController::sales() and exportSales()),
 * moved from the controller's salesQuery() with its body unchanged but for the user, which the door
 * now passes in (docs/REFACTOR_PLAN.md, Stage 4).
 */
final class SalesQuery
{
    public function build(User $user, ?string $filter, bool $primaryOnly = true, bool $includePast = false)
    {
        // event.user, not just event.creatorRole: sales_table.blade.php calls
        // PaymentGatewayDriver::referenceUrl() once per row, and PayPal's is the first that has to
        // read the OWNER (for the sandbox flag, which decides whether the deep link points at
        // paypal.com or sandbox.paypal.com). Without this it lazy-loads the owner per row.
        // event.roles: a row names its event's venue and links its page, and Event::venue and the
        // guest URL each load the event's schedules when they are not there (PageQueryScalingTest).
        $query = Sale::with('event.creatorRole', 'event.user', 'event.roles', 'saleTickets.ticket', 'promoCode', 'feedback', 'refunds', 'installmentPlan')
            ->where('is_deleted', false)
            ->whereHas('event', fn ($query) => $query->managedBy($user));

        if (! $includePast) {
            $query->where(function ($q) {
                $q->where(function ($q2) {
                    $q2->where('event_date', '>=', now()->subDay()->startOfDay())
                        ->whereHas('event', function ($eq) {
                            $eq->where('starts_at', '>=', now()->subDay()->startOfDay());
                        });
                })->orWhereHas('event', function ($eq) {
                    $eq->where('duration', '>=', 24)
                        ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [now()]);
                });
            });
        }

        if ($primaryOnly) {
            $query->where(function ($q) {
                $q->whereNull('group_id')
                    ->orWhereColumn('group_id', 'id');
            });
        }

        if ($filter) {
            $query->where(function ($q) use ($filter, $primaryOnly) {
                $q->where('status', 'LIKE', "%{$filter}%")
                    ->orWhere('transaction_reference', 'LIKE', "%{$filter}%")
                    ->orWhere('email', 'LIKE', "%{$filter}%")
                    ->orWhere('name', 'LIKE', "%{$filter}%")
                    ->orWhere('phone', 'LIKE', "%{$filter}%")
                    ->orWhereHas('event', function ($q) use ($filter) {
                        $q->where('name', 'LIKE', "%{$filter}%");
                    });

                if ($primaryOnly) {
                    $q->orWhereExists(function ($sub) use ($filter) {
                        $sub->select(DB::raw(1))
                            ->from('sales as guest')
                            ->whereColumn('guest.group_id', 'sales.id')
                            ->whereColumn('guest.id', '!=', 'guest.group_id')
                            ->where('guest.is_deleted', false)
                            ->where(function ($gq) use ($filter) {
                                $gq->where('guest.name', 'LIKE', "%{$filter}%")
                                    ->orWhere('guest.email', 'LIKE', "%{$filter}%")
                                    ->orWhere('guest.phone', 'LIKE', "%{$filter}%");
                            });
                    });
                }
            });
        }

        return $query;
    }
}
