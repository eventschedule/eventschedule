<?php

namespace App\View\Sales;

use App\Models\Event;
use App\Models\User;

/**
 * The list on the Sales tab: one page of the sales SalesQuery finds, in the order asked for, their
 * count and each group's size. A page view-model of the Sales tab, moved from the top of
 * SaleAdminController::sales() with its lines unchanged; the door reads the filter, the past-events
 * switch and the sort and passes them in, and the sort is still checked against its own list here.
 * The paginator reads the page number and the query string from the request itself, as Laravel's do.
 */
final class SalesTable
{
    /** Orders a page of the Sales tab shows. */
    public const SALES_PER_PAGE = 20;

    public function load(User $user, string $filter, bool $includePast, $sortBy, string $sortDir): array
    {
        $query = (new SalesQuery)->build($user, $filter, includePast: $includePast);

        $allowedSortColumns = ['name', 'status', 'created_at', 'payment_amount', 'transaction_reference', 'event_name'];
        if (! in_array($sortBy, $allowedSortColumns)) {
            $sortBy = '';
        }

        $count = $query->count();

        if ($sortBy) {
            if ($sortBy === 'event_name') {
                $query->orderBy(
                    Event::select('name')->whereColumn('events.id', 'sales.event_id'),
                    $sortDir
                );
            } else {
                $query->orderBy($sortBy, $sortDir);
            }
        } else {
            // Newest first by the day the row prints (created_at), id breaking a tie, so the
            // dates read down in order even where a sale was imported or backfilled later.
            $query->orderBy('created_at', 'desc')->orderBy('id', 'desc');
        }

        // Twenty a page, as the design draws it: fifty made the page almost four screens long.
        $sales = $query->paginate(self::SALES_PER_PAGE, ['*'], 'page')->withQueryString();

        // Eager-load guest sales for grouped primaries
        $sales->load(['guestSales' => function ($q) {
            $q->where('is_deleted', false)->with('saleTickets.ticket', 'feedback');
        }]);

        // Derive group counts from eager-loaded guests
        $groupCounts = $sales->filter(fn ($s) => $s->isPrimarySale())
            ->mapWithKeys(fn ($s) => [$s->id => $s->guestSales->count()])
            ->filter(fn ($count) => $count > 0);

        return compact('sales', 'count', 'groupCounts', 'sortBy', 'sortDir');
    }
}
