<?php

namespace App\Services\Ticketing;

use App\Models\Sale;
use App\Models\SaleTicket;
use Illuminate\Database\Eloquent\Collection;

/**
 * A sale's lines, taken and read for whoever changes what the sale holds: a release, the door, the
 * box office. Their quantities are what they are after the wait, because the box office takes one
 * seat out of an order while the rest of it is being cancelled. They come after the event's tickets
 * and before any seat (EventTickets has the whole order).
 */
final class SaleLines
{
    /**
     * Found first and then locked by their ids. Locked by the sale they belong to, the last sale's
     * lines are locked with the place after them in the index, where every other buyer's next line
     * is written.
     *
     * @return Collection<int, SaleTicket>
     */
    public static function lock(Sale $sale): Collection
    {
        return self::lockIds(SaleTicket::where('sale_id', $sale->id)->pluck('id')->all());
    }

    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, SaleTicket>
     */
    public static function lockIds(array $ids): Collection
    {
        return $ids === [] ? new Collection : SaleTicket::with('ticket')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * What a sale took goes back on sale: every line's tickets, off the date the sale is for. The
     * event's tickets are taken in one statement first; one by one, a cancelled order held the
     * General rows and waited for the VIP ones that a buyer held, who was waiting for the General
     * ones.
     */
    public static function putBack(Sale $sale): void
    {
        EventTickets::lock((int) $sale->event_id);

        foreach (self::lock($sale) as $line) {
            $line->ticket?->updateSold($sale->event_date, -$line->quantity);
        }
    }
}
