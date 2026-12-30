<?php

namespace App\Queries\Ticketing;

use App\Models\Event;
use App\Models\Ticket;
use App\Services\Demo\DemoService;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Ticketing\BookedRevenue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;

/**
 * What an event counts beside its sales, compared with the sales themselves: the tickets sold
 * (tickets.sold), the registrations (events.rsvp_sold) and the revenue (analytics_events_daily).
 * Stock is refused by the first two, so one that has drifted sells a place twice or not at all.
 *
 * It reads and changes nothing (App\Actions\Ticketing\CorrectSalesBooks does), a few hundred rows at
 * a time with the adding up done by the database, each lot in one snapshot, so a sale made meanwhile
 * is on both sides or on neither. Some of what follows a sale is written just after it, so whatever
 * differs is read a second time before it is called a difference.
 *
 * What is NOT a difference, each held by SalesBooksTest:
 *  - a pass is counted in one place for the whole series, not by date (Ticket::soldKey());
 *  - the others of a party carry their own share of the price, and the party is one sale;
 *  - a sale that was never booked as revenue: entered paid (BookedRevenue::ENTERED_PAID), or restored
 *    from a backup, which makes it a sale paid before its event was here;
 *  - revenue from before the day the install began to count it, or was told to start again
 *    (app:clear-analytics): the first day with a sale is not compared either, being half counted;
 *  - the demo's figures, which are made up.
 */
final class SalesBooks
{
    public const TICKETS = 'ticket-sold';

    public const REGISTRATIONS = 'rsvp-sold';

    public const REVENUE = 'sales-analytics';

    public const CHECKS = [self::TICKETS, self::REGISTRATIONS, self::REVENUE];

    /** The sales that hold their tickets: a payment that did not match holds them until somebody decides. */
    private const HOLDING = ['paid', 'unpaid', 'amount_mismatch'];

    private const LOT = 500;

    /** How long a sale has to finish what follows it, before a count that differs is read again. */
    public const SECOND_LOOK_SECONDS = 20;

    /** @var array<string, string> the first day with a sale, by column */
    private array $firstDay = [];

    /**
     * @param  string  $check  one of CHECKS
     * @param  string|null  $after  only what comes after this day: the date of the event for the first
     *                              two (a pass is always compared), the day of the sale for the revenue
     * @return list<SalesBooksDifference>
     */
    public function differences(string $check, ?string $after = null): array
    {
        $found = [];
        $this->rows($check)->chunkById(self::LOT, function (Collection $rows) use ($check, $after, &$found) {
            foreach ($this->compare($check, $rows->modelKeys(), $after) as $difference) {
                $found[$difference->id] = true;
            }
        });

        if (! $found) {
            return [];
        }

        Sleep::for(self::SECOND_LOOK_SECONDS)->seconds();

        return collect(array_keys($found))->chunk(self::LOT)
            ->flatMap(fn (Collection $ids) => $this->compare($check, $ids->values()->all(), $after))
            ->values()->all();
    }

    /** What could differ: the ids only, because each lot is read again inside its snapshot. */
    private function rows(string $check): Builder
    {
        return match ($check) {
            self::TICKETS => Ticket::query()->select('id'),
            self::REGISTRATIONS => Event::query()->select('id')->where(fn (Builder $query) => $query
                ->whereNotNull('rsvp_sold')
                ->orWhereExists(fn (Query $sales) => $this->registeredSales($sales->from('sales'))->whereColumn('sales.event_id', 'events.id'))),
            self::REVENUE => $this->notMadeUp(Event::query()->select('id'))->where(fn (Builder $query) => $query
                ->whereExists(fn (Query $sales) => $sales->from('sales')->whereColumn('sales.event_id', 'events.id')->where('status', 'paid'))
                ->orWhereExists(fn (Query $days) => $days->from('analytics_events_daily')->whereColumn('analytics_events_daily.event_id', 'events.id')
                    ->where(fn (Query $day) => $day->where('sales_count', '>', 0)->orWhere('revenue', '>', 0)->orWhere('promo_sales_count', '>', 0)))),
            default => throw new \InvalidArgumentException("No such check: {$check}"),
        };
    }

    /**
     * @param  list<int>  $ids
     * @return list<SalesBooksDifference>
     */
    private function compare(string $check, array $ids, ?string $after): array
    {
        return DB::transaction(fn () => match ($check) {
            self::TICKETS => $this->compareTickets($ids, $after),
            self::REGISTRATIONS => $this->compareRegistrations($ids, $after),
            default => $this->compareRevenue($ids, $after),
        });
    }

    /**
     * @param  list<int>  $ids
     * @return list<SalesBooksDifference>
     */
    private function compareTickets(array $ids, ?string $after): array
    {
        $tickets = Ticket::whereKey($ids)->orderBy('id')->get(['id', 'is_pass', 'sold']);
        $held = $this->ticketsHeld($tickets);

        return $tickets->flatMap(fn (Ticket $ticket) => $this->byDate(
            self::TICKETS, $ticket->id, "Ticket sold mismatch for ticket {$ticket->id}", self::counts($ticket->sold), $held[$ticket->id] ?? [], $after,
        ))->values()->all();
    }

    /**
     * @param  list<int>  $ids
     * @return list<SalesBooksDifference>
     */
    private function compareRegistrations(array $ids, ?string $after): array
    {
        $registered = $this->registered($ids);

        return Event::whereKey($ids)->orderBy('id')->get(['id', 'rsvp_sold'])->flatMap(fn (Event $event) => $this->byDate(
            self::REGISTRATIONS, $event->id, "RSVP sold mismatch for event {$event->id}", self::counts($event->rsvp_sold), $registered[$event->id] ?? [], $after,
        ))->values()->all();
    }

    /**
     * @param  array<string, int>  $counted
     * @param  array<string, int>  $sold
     * @return list<SalesBooksDifference>
     */
    private function byDate(string $check, int $id, string $what, array $counted, array $sold, ?string $after): array
    {
        $found = [];

        foreach (array_unique(array_map('strval', [...array_keys($counted), ...array_keys($sold)])) as $date) {
            // 'pass' stands after any date, which is what is meant: a pass is for all of them.
            if (($after === null || $date > $after) && ($counted[$date] ?? 0) !== ($sold[$date] ?? 0)) {
                $found[] = new SalesBooksDifference($check, $id, "{$what} on {$date}: actual=".($sold[$date] ?? 0).', cached='.($counted[$date] ?? 0));
            }
        }

        return $found;
    }

    /**
     * @param  list<int>  $ids
     * @return list<SalesBooksDifference>
     */
    private function compareRevenue(array $ids, ?string $after): array
    {
        $found = [];

        foreach ([['sales_count', 'revenue', 'Sales', 'sales'], ['promo_sales_count', 'promo_discount_total', 'Promo', 'promo sales']] as [$count, $amount, $name, $unit]) {
            $from = $this->comparedAfter($count, $after);

            if ($from === null) {
                continue;
            }

            $sold = $this->salesByDay($ids, $from)->groupBy('event_id');
            $booked = DB::table('analytics_events_daily')->whereIn('event_id', $ids)->where('date', '>', $from)->groupBy('event_id')
                ->get(['event_id', DB::raw("SUM({$count}) as sales"), DB::raw("SUM({$amount}) as amount")])->keyBy('event_id');

            foreach ($ids as $id) {
                $actual = [(int) $sold->get($id)?->sum($count), round((float) $sold->get($id)?->sum($amount), 2)];
                $cached = [(int) $booked->get($id)?->sales, round((float) $booked->get($id)?->amount, 2)];

                if ($actual[0] !== $cached[0] || abs($actual[1] - $cached[1]) > 0.01) {
                    $found[] = new SalesBooksDifference(self::REVENUE, $id, "{$name} analytics mismatch for event {$id}: actual={$actual[0]} {$unit} / {$actual[1]}, cached={$cached[0]} {$unit} / {$cached[1]}");
                }
            }
        }

        return $found;
    }

    /**
     * The tickets the sales hold, by ticket and by what the ticket counts them under.
     *
     * @param  Collection<int, Ticket>  $tickets
     * @return array<int, array<string, int>>
     */
    public function ticketsHeld(Collection $tickets): array
    {
        $held = [];
        $rows = DB::table('sale_tickets')->join('sales', 'sale_tickets.sale_id', '=', 'sales.id')
            ->whereIn('sale_tickets.ticket_id', $tickets->pluck('id'))
            ->whereIn('sales.status', self::HOLDING)->where('sales.is_deleted', false)
            ->groupBy('sale_tickets.ticket_id', 'sales.event_date')
            ->get(['sale_tickets.ticket_id', 'sales.event_date', DB::raw('SUM(sale_tickets.quantity) as quantity')]);
        $tickets = $tickets->keyBy('id');

        foreach ($rows as $row) {
            $key = $tickets[$row->ticket_id]->soldKey($row->event_date);
            $held[$row->ticket_id][$key] = ($held[$row->ticket_id][$key] ?? 0) + (int) $row->quantity;
        }

        return $held;
    }

    /**
     * The registrations that stand, by event and date.
     *
     * @param  list<int>  $eventIds
     * @return array<int, array<string, int>>
     */
    public function registered(array $eventIds): array
    {
        $registered = [];

        foreach ($this->registeredSales(DB::table('sales'))->whereIn('event_id', $eventIds)->groupBy('event_id', 'event_date')
            ->get(['event_id', 'event_date', DB::raw('COUNT(*) as registrations')]) as $row) {
            $registered[$row->event_id][$row->event_date] = (int) $row->registrations;
        }

        return $registered;
    }

    private function registeredSales(Query $sales): Query
    {
        return $sales->where('payment_method', 'rsvp')->where('status', 'paid')->where('is_deleted', false);
    }

    /**
     * What the paid sales earned each event, by the day they were booked under, in the columns of
     * analytics_events_daily. A party is one sale, with everybody's share of the price.
     *
     * @param  list<int>  $eventIds
     * @return Collection<int, \stdClass> event_id, day, sales_count, revenue, promo_sales_count, promo_discount_total
     */
    public function salesByDay(array $eventIds, string $after): Collection
    {
        $paid = 'COALESCE(sales.paid_at, sales.created_at)';
        $parties = DB::table('sales')->join('events', 'events.id', '=', 'sales.event_id')
            ->whereIn('sales.event_id', $eventIds)->where('sales.status', 'paid')->where('sales.is_deleted', false)
            ->whereRaw("{$paid} >= ?", [Carbon::parse($after)->addDay()->toDateString()])
            // BookedRevenue::dayOf(), said in SQL.
            ->where(fn (Query $sale) => $sale->whereNull('sales.payment_method')->orWhereNotIn('sales.payment_method', BookedRevenue::ENTERED_PAID)
                ->orWhereRaw("{$paid} > sales.created_at + INTERVAL ? SECOND", [BookedRevenue::ENTERED_WITHIN_SECONDS]))
            // Restored: nothing is paid for an event that is not here yet.
            ->where(fn (Query $sale) => $sale->whereNull('events.created_at')->orWhereRaw("{$paid} >= events.created_at"))
            ->groupBy('sales.event_id', DB::raw('COALESCE(sales.group_id, sales.id)'))
            ->select(['sales.event_id', DB::raw("DATE(MIN({$paid})) as day"), DB::raw('MAX(sales.group_id IS NULL OR sales.group_id = sales.id) as sales'),
                DB::raw('SUM(COALESCE(sales.payment_amount, 0)) as revenue'), DB::raw('SUM(COALESCE(sales.discount_amount, 0)) as discount')]);

        return DB::query()->fromSub($parties, 'parties')->groupBy('event_id', 'day')->get(['event_id', 'day', DB::raw('SUM(sales) as sales_count'),
            DB::raw('SUM(revenue) as revenue'), DB::raw('SUM(discount > 0) as promo_sales_count'), DB::raw('SUM(discount) as promo_discount_total')]);
    }

    /** The day whose end the comparing of this count begins with, or null where nothing was ever counted. */
    public function comparedAfter(string $column, ?string $after = null): ?string
    {
        $first = $this->firstDay[$column] ??= (string) DB::table('analytics_events_daily')->where($column, '>', 0)
            ->whereIn('event_id', $this->notMadeUp(Event::query()->select('id')))->min('date');

        return $first === '' ? null : max($first, (string) $after);
    }

    private function notMadeUp(Builder $events): Builder
    {
        return $events->whereDoesntHave('creatorRole', fn (Builder $schedule) => ScheduleAccess::constrainDemoContent($schedule))
            ->whereDoesntHave('user', fn (Builder $maker) => $maker->where('email', DemoService::DEMO_EMAIL));
    }

    /**
     * A count as it is stored: {"2026-12-30": 4}. A copied event was given a bare 0 once, which is none.
     *
     * @return array<string, int>
     */
    public static function counts(mixed $stored): array
    {
        $counts = json_decode((string) $stored, true);

        return is_array($counts) ? array_map('intval', $counts) : [];
    }
}
