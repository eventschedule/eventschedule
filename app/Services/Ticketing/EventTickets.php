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
}
