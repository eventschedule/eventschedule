<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Services\Ticketing\EventTickets;
use App\Support\LostTransaction;
use Illuminate\Support\Facades\DB;

/**
 * Saves a stored event that somebody else than its form has changed: a connected calendar, or the feed
 * it came from. When its start is among the changes, the orders, the tickets' counts and the seating map
 * move with it (EventObserver), and people are buying meanwhile. So the rows are taken first, as the form
 * takes them (WriteEvent), and everything is read after the wait: read before it, an order made in
 * between kept the old date and was missing from the new one's count.
 *
 * Another change is saved as it is. Nothing here may leave the machine: what a calendar or a feed must
 * ask for (a venue's place on the map) is asked before.
 */
final class SaveMovedEvent
{
    public function handle(Event $event): void
    {
        if (! $event->exists || ! $event->isDirty('starts_at')) {
            $event->save();

            return;
        }

        $changed = $event->getDirty();
        $sales = self::salesOf($event);

        LostTransaction::again(function () use ($event, $changed, $sales) {
            if (! self::lockRows($event->id, $sales)) {
                return;
            }

            // The event as it is now, on a second try too, with the changes laid over it.
            $event->refresh();
            $event->setRawAttributes($changed + $event->getAttributes());
            $event->save();
        });
    }

    /**
     * The orders a one-time event takes with it, read ahead of the transaction: a plain read inside it,
     * before its locks, would make every later one see the event as it was before them.
     *
     * @return list<int>
     */
    public static function salesOf(Event $event): array
    {
        return $event->days_of_week ? [] : $event->sales()->orderBy('id')->pluck('id')->all();
    }

    /**
     * The rows a save shares with the people buying from the event, in the order they take them. A
     * payment, a refund and a cancelled order lock the sale and then its ticket; a checkout, a pass
     * booking and the box office lock every ticket of the event and then, for the sale they write,
     * the event itself. In another order the two would each hold what the other waits for, and the
     * database would end one of them: the save, which is tried again, or somebody's order.
     *
     * The sales one by one, each found by its id, though in one statement. A list of ids is read as a
     * walk over the table when it names much of it, and that locks the place after the last sale,
     * where the next one is written: every buyer then waited for the save while it waited for them.
     *
     * @param  list<int>  $sales
     * @return bool whether the event is still there
     */
    public static function lockRows(int $eventId, array $sales): bool
    {
        foreach (array_chunk($sales, 500) as $ids) {
            DB::select('select `sales`.`id` from (select '.implode(' as `id` union all select ', $ids).' as `id`) as `moved` straight_join `sales` on `sales`.`id` = `moved`.`id` for update');
        }

        EventTickets::lock($eventId);

        return Event::whereKey($eventId)->lockForUpdate()->value('id') !== null;
    }
}
