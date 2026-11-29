<?php

namespace App\Services\Ticketing;

use App\Actions\Ticketing\CheckOutRefusal;
use App\Actions\Ticketing\CheckOutRefused;
use App\Models\Event;

/**
 * Whether a sale may be for a given date of its event. Moved verbatim out of TicketController
 * (docs/REFACTOR_PLAN.md, S1.2), where checkout and RSVP both ask it.
 */
final class SaleDate
{
    /**
     * A sale is for a date the event happens on.
     *
     * Stock, the house limit and the RSVP limit are all kept per date, and the date used to be
     * taken as posted: every unused date had a full allotment, so a sold-out ticket type sold
     * again under another date, outside the real night's counts. This is the test the event page
     * applies to the date in its own address, and the one the attendee import and the box office
     * already made. A request with no date is given the event's own, as before.
     */
    public static function assertIsTheEvents(Event $event, $date): void
    {
        if ($date === null || $date === '') {
            return;
        }

        if (! is_string($date) || ! Event::isOccurrenceDate($date) || ! $event->matchesDate($date, $event->scheduleTimezone())) {
            throw CheckOutRefusal::because(CheckOutRefused::INVALID_DATE);
        }
    }
}
