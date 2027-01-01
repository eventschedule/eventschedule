<?php

namespace App\Services\Ticketing;

use App\Models\Ticket;

/**
 * The lock that whatever changes an event's stock takes: every ticket and add-on of the event, in
 * one statement. Taking the chosen one by its id and the rest afterwards left a buyer holding one row
 * and waiting for another that a pass booking held, which was waiting for the first, and the database
 * ends one of the two.
 *
 * The order everything here keeps (TicketLockOrderTest): the sales that are already there, every
 * ticket of the event, the event, a sale's lines, the seats by id, the seating map's version. A promo
 * code and a gift card are taken under the tickets' lock, never before it. And what decides is read
 * AFTER the wait: a plain read before the lock fixes what every later plain read in the transaction
 * sees, so this is the first statement of a transaction that has no sale to lock.
 */
final class EventTickets
{
    /** Several events (a cart) are taken in the order of their ids, whichever order they were chosen in. */
    public static function lock(int ...$eventIds): void
    {
        sort($eventIds);

        foreach (array_unique($eventIds) as $eventId) {
            Ticket::where('event_id', $eventId)->lockForUpdate()->pluck('id');
        }
    }

    /** @return array<int, int> the event's tickets, read ahead of the transaction that hands them to lockIds() */
    public static function idsOf(int $eventId): array
    {
        return Ticket::where('event_id', $eventId)->orderBy('id')->pluck('id')->all();
    }

    /**
     * lock(), for a transaction that holds it for long. Found by their event, the rows are locked
     * with the gaps beside them in the index, and where the event is the newest one with tickets that
     * gap is where the first ticket of every newer event goes: whoever makes one waits. By their own
     * ids the rows are locked and nothing else. False when the event's tickets are no longer these,
     * and the transaction is then to be begun again with the new ones.
     *
     * @param  array<int, int>  $ids
     */
    public static function lockIds(int $eventId, array $ids): bool
    {
        Ticket::whereIntegerInRaw('id', $ids)->forceIndex('PRIMARY')->orderBy('id')->lockForUpdate()->pluck('id');

        return self::idsOf($eventId) === $ids;
    }
}
