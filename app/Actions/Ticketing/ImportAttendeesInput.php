<?php

namespace App\Actions\Ticketing;

use App\Models\Event;
use App\Models\Ticket;

/**
 * An owner's list of attendees to record as sales (docs/REFACTOR_PLAN.md 6.2). Built by the Sales
 * tab's import (SaleImportController::importAttendeesStore()) once ImportAttendeesRequest has
 * validated every row and the door has found the fallback ticket type and checked the date.
 *
 * @param  Ticket  $ticket  the ticket type a row gets when it names none, or names one that is not this event's admission
 * @param  string  $defaultStatus  paid or unpaid, for a row that says neither
 * @param  array<int, array<string, mixed>>  $entries  the rows as posted: name, email, phone, ticket_id, quantity, amount, status, custom_values, ticket_custom_values
 * @param  bool  $mail  send the paid rows their tickets, when the schedule may send mail
 */
final readonly class ImportAttendeesInput
{
    public function __construct(
        public Event $event,
        public Ticket $ticket,
        public ?string $eventDate,
        public string $defaultStatus,
        public array $entries,
        public bool $mail,
    ) {}
}
