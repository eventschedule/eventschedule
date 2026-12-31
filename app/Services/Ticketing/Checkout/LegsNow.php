<?php

namespace App\Services\Ticketing\Checkout;

use App\Models\Event;
use App\Services\Ticketing\CheckOutRefusal;
use App\Services\Ticketing\CheckOutRefused;
use App\Services\Ticketing\EventTickets;

/**
 * An order's legs on their events as they are now. The door's gate (LegGate, RecordedSaleGate) passed
 * them on the events as it read them, and an order may wait after that: another buyer, or the
 * organizer's own save, holds the tickets. Until 2026-12 the order went on with what it had read
 * before the wait, so a night cancelled, moved, taken off sale or priced anew in that moment was sold
 * as it had been. Here the wait comes first, then the events are read, and the gate's own questions
 * are asked again and refused in its words. Who may see the event is the door's question and is not
 * asked again.
 */
final class LegsNow
{
    /**
     * Inside the order's transaction, as its first statements. The legs handed in are left as they
     * are, so an order that is tried again starts from the same ones.
     *
     * @param  list<array>  $legs  through LegGate, sorted by event id
     * @param  bool  $isCart  the buyer came with a cart, whose refusals name the leg
     * @param  bool  $recordOnly  the API's sale, which has a gate of its own
     * @return list<array>
     *
     * @throws CheckOutRefusal
     */
    public static function underLock(array $legs, bool $isCart, bool $recordOnly): array
    {
        EventTickets::lock(...array_map(fn ($leg) => $leg['event']->id, $legs));

        foreach ($legs as $index => $leg) {
            // Shared with the other buyers, and closed to whoever would change the event until the
            // order is stored: the sale's own insert takes the same lock.
            $event = Event::with(['tickets', 'roles', 'addons'])->sharedLock()->find($leg['event']->id);
            $now = match (true) {
                $event === null => self::gone($leg, $isCart),
                $recordOnly => self::recorded($leg, $event),
                default => LegGate::sells($leg, $event, $isCart),
            };

            if ($now instanceof CheckOutRefused) {
                throw new CheckOutRefusal($now);
            }

            $legs[$index] = $now;
        }

        if ($code = LegGate::cartIneligibility($legs)) {
            throw CheckOutRefusal::because($code);
        }

        return $legs;
    }

    /** The event was deleted: what the gate answers when it cannot find it. */
    private static function gone(array $leg, bool $isCart): CheckOutRefused
    {
        return $isCart
            ? new CheckOutRefused(CheckOutRefused::CART_LEG_UNAVAILABLE, leg: $leg, event: $leg['event'])
            : new CheckOutRefused(CheckOutRefused::HIDDEN);
    }

    private static function recorded(array $leg, Event $event): array|CheckOutRefused
    {
        $passed = RecordedSaleGate::check($event, $leg['event_date'], $leg['tickets'], $leg['addons']);

        if ($passed instanceof CheckOutRefused) {
            return $passed;
        }

        if ($leg['donation'] > 0) {
            $donation = LegGate::donation($event, $leg['tickets'], $leg['donation'], false);

            if ($donation instanceof CheckOutRefused) {
                return $donation;
            }

            $leg['donation'] = $donation;
        }

        $leg['event'] = $event;

        return $leg;
    }
}
