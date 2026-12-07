<?php

namespace App\Services\Events\Api;

use App\Models\Event;
use App\Models\Ticket;

/** The events a pass covers, across an API update that did not send them. */
final class KeptPassEvents
{
    public static function toKeep(Event $event, array $passEventsSent): array
    {
        // saveEvent() keeps only the covered events that belong to the schedule the save runs
        // through, which is right for what a person picks on the form and wrong for a list this
        // request never sent: an update through another of the event's schedules emptied the
        // pass, and the empty list then failed validation on the update after that. Put back
        // below, for every pass whose covered events the caller did not send.
        $passEventsKept = [];
        foreach ($event->tickets as $ticket) {
            if ($ticket->is_pass && $ticket->pass_scope === 'specific_events' && ! in_array($ticket->id, $passEventsSent, true)) {
                $passEventsKept[$ticket->id] = array_values(array_map('intval', $ticket->pass_event_ids ?? []));
            }
        }

        return $passEventsKept;
    }

    public static function putBack(Event $event, array $passEventsKept): void
    {
        foreach ($passEventsKept as $ticketId => $ids) {
            $ticket = Ticket::where('event_id', $event->id)->where('is_deleted', false)->find($ticketId);

            if ($ticket && $ticket->is_pass && $ticket->pass_scope === 'specific_events'
                && array_values(array_map('intval', $ticket->pass_event_ids ?? [])) !== $ids) {
                Ticket::whereKey($ticketId)->update(['pass_event_ids' => json_encode($ids)]);
            }
        }
    }
}
