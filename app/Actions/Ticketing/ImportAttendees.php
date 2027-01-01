<?php

namespace App\Actions\Ticketing;

use App\Exceptions\BusinessException;
use App\Models\Event;
use App\Models\Sale;
use App\Models\Ticket;
use App\Models\TicketWaitlist;
use App\Services\Mail\EmailService;
use App\Services\Seating\SeatHoldService;
use App\Services\Ticketing\EventTickets;
use App\Services\Ticketing\SaleIdentity;
use App\Support\LostTransaction;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

/**
 * An owner records a list of attendees as sales of one event and date: each row in one
 * transaction (a repeated address and a row the stock cannot cover are skipped and named), a paid
 * row clears that address from the date's waitlist and every row takes the best seats left; then,
 * when asked and when the schedule may mail, the paid rows get their tickets. Moved from
 * SaleImportController::importAttendeesStore() (docs/REFACTOR_PLAN.md, lane 14j), held by
 * AttendeeImportCharacterizationTest. A query that fails inside the transaction is reported and
 * answered as `failed`, which the door words without its message.
 *
 * One transaction for the whole list, though buyers of the event wait for it (500 rows are about a
 * second, and 5,000 are allowed). In parts, a request that is stopped between two of them would answer
 * nothing and leave some of the list imported, and a second run would record those people twice: no
 * sale says which import it came from, and an address that already has a ticket may be given another.
 * A list in parts needs that stored first. So that only this event's buyers wait, its tickets are locked
 * by their own ids (EventTickets::lockIds()).
 */
final class ImportAttendees
{
    public function __construct(private readonly SeatHoldService $seats) {}

    public function handle(ImportAttendeesInput $input): ImportAttendeesOutcome
    {
        $event = $input->event;

        $subdomain = $event->creatorRole->subdomain
            ?? $event->roles->first()->subdomain
            ?? '';

        $emailSettingsRole = $event->getRoleWithEmailSettings();
        // The same transactional rule importAttendees() shows the form, so the two cannot disagree.
        $hasEmailSettings = EmailService::canSendScheduleMail($emailSettingsRole, true);

        $eventCustomFieldIndices = $this->customFieldIndicesFor($event->custom_fields ?? []);
        $ticketCustomFieldIndices = [];
        foreach ($event->tickets as $t) {
            $ticketCustomFieldIndices[$t->id] = $this->customFieldIndicesFor($t->custom_fields ?? []);
        }

        $imported = 0;
        $skipped = [];
        $sentEmails = [];
        $seenEmails = [];

        try {
            do {
                $ticketIds = EventTickets::idsOf($event->id);
                $unchanged = LostTransaction::again(function () use (
                    $input, $event, $ticketIds, $subdomain, $eventCustomFieldIndices, $ticketCustomFieldIndices,
                    &$imported, &$skipped, &$sentEmails, &$seenEmails
                ) {
                    [$imported, $skipped, $sentEmails, $seenEmails] = [0, [], [], []];

                    // The door checked the date and the ticket type of the event it read; this one is as
                    // it is once nobody else is changing it.
                    if (! EventTickets::lockIds($event->id, $ticketIds)) {
                        return false;
                    }
                    $event = Event::with(['tickets', 'roles', 'creatorRole'])->sharedLock()->find($event->id);
                    $fallbackTicket = $event?->tickets->firstWhere('id', $input->ticket->id)
                        ?? throw new BusinessException(__('messages.ticket_not_found'));
                    if ($input->eventDate && ! $event->matchesDate(Carbon::parse($input->eventDate), $event->scheduleTimezone())) {
                        throw new BusinessException(__('messages.invalid_event_date'));
                    }

                    foreach ($input->entries as $i => $entry) {
                        $rowNum = $i + 1;

                        $email = strtolower(trim($entry['email'] ?? ''));
                        if ($email === '') {
                            continue;
                        }
                        if (isset($seenEmails[$email])) {
                            $skipped[] = __('messages.row_error', [
                                'row' => $rowNum,
                                'error' => __('messages.duplicate_email'),
                            ]);

                            continue;
                        }

                        $ticket = $this->ticketFor($event, $fallbackTicket, $entry);

                        $quantity = (int) ($entry['quantity'] ?? 1);
                        if ($quantity < 1) {
                            $quantity = 1;
                        }

                        if (! $this->inStock($event, $ticket, $input->eventDate, $quantity)) {
                            $skipped[] = __('messages.row_error', [
                                'row' => $rowNum,
                                'error' => __('messages.tickets_not_available'),
                            ]);

                            continue;
                        }

                        $sale = $this->record($input, $event, $subdomain, $entry, $email, $ticket, $quantity, $eventCustomFieldIndices, $ticketCustomFieldIndices[$ticket->id] ?? []);

                        $seenEmails[$email] = true;
                        $imported++;
                        if ($sale->status === 'paid') {
                            $sentEmails[] = $sale->id;
                        }
                    }

                    return true;
                });
            } while (! $unchanged);
        } catch (BusinessException $e) {
            // Intentional and actionable - the seating band ran out of seats part way through the
            // import. The transaction rolled back, so the message names the real problem rather
            // than a generic failure.
            return new ImportAttendeesOutcome(refused: $e->getMessage());
        } catch (QueryException $e) {
            report($e);

            return new ImportAttendeesOutcome(failed: true);
        }

        if ($input->mail && $hasEmailSettings && ! empty($sentEmails)) {
            $emailService = (new EmailService)->inBulk();
            $sales = Sale::with('event')->whereIn('id', $sentEmails)->get();
            foreach ($sales as $sale) {
                $emailService->sendSaleConfirmationEmails($sale);
            }
        }

        return new ImportAttendeesOutcome($imported, $skipped);
    }

    /** The row's own ticket type when it names one of this event's admissions, else the fallback. */
    private function ticketFor(Event $event, Ticket $fallbackTicket, array $entry): Ticket
    {
        $ticket = $fallbackTicket;
        if (! empty($entry['ticket_id'])) {
            $ticketId = UrlUtils::decodeId($entry['ticket_id']);
            $found = $event->tickets->firstWhere('id', $ticketId);
            if ($found && ! $found->is_addon) {
                $ticket = $found;
            }
        }

        return $ticket;
    }

    /** Whether the ticket type, read under its lock, still has this many left on the date. */
    private function inStock(Event $event, Ticket $ticket, ?string $eventDate, int $quantity): bool
    {
        $lockedTicket = $event->tickets()->lockForUpdate()->find($ticket->id);
        if ($lockedTicket->quantity > 0) {
            $soldCount = $lockedTicket->soldCountFor($eventDate);
            $remaining = $lockedTicket->quantity - $soldCount;
            if ($quantity > $remaining) {
                return false;
            }
        }

        return true;
    }

    /**
     * One row as a sale and its line, the waitlist cleared and the seats taken.
     *
     * @param  array<int, int>  $eventCustomFieldIndices
     * @param  array<int, int>  $ticketCustomFieldIndices
     */
    private function record(ImportAttendeesInput $input, Event $event, string $subdomain, array $entry, string $email, Ticket $ticket, int $quantity, array $eventCustomFieldIndices, array $ticketCustomFieldIndices): Sale
    {
        $eventDate = $input->eventDate;
        $defaultStatus = $input->defaultStatus;

        $status = ! empty($entry['status']) ? strtolower($entry['status']) : $defaultStatus;
        if (! in_array($status, ['paid', 'unpaid'], true)) {
            $status = $defaultStatus;
        }

        $amount = isset($entry['amount']) && $entry['amount'] !== ''
            ? (float) $entry['amount']
            : (float) $ticket->price * $quantity;

        $sale = new Sale;
        $sale->name = trim($entry['name'] ?? '') ?: Str::before($email, '@');
        $sale->email = $email;
        $sale->phone = SaleIdentity::phone($event, $entry['phone'] ?? null);
        $sale->event_id = $event->id;
        $sale->event_date = $eventDate;
        $sale->subdomain = $subdomain;
        $sale->secret = strtolower(Str::random(32));
        $sale->payment_method = 'import';
        // Entered by the owner, not made by the buyer: not an opt-in (AudienceMailGuard).
        $sale->origin = 'import';
        $sale->payment_amount = $amount;
        $sale->status = $status;

        $entryCustomValues = $entry['custom_values'] ?? [];
        foreach ($eventCustomFieldIndices as $idx) {
            $value = $entryCustomValues[$idx] ?? null;
            if ($value !== null) {
                $value = trim(strip_tags((string) $value));
                $sale->{"custom_value{$idx}"} = $value !== '' ? $value : null;
            }
        }

        $sale->save();

        $saleTicketData = [
            'sale_id' => $sale->id,
            'ticket_id' => $ticket->id,
            'quantity' => $quantity,
            'seats' => json_encode(array_fill(1, $quantity, null)),
        ];

        $entryTicketCustomValues = $entry['ticket_custom_values'] ?? [];
        foreach ($ticketCustomFieldIndices as $idx) {
            $value = $entryTicketCustomValues[$idx] ?? null;
            if ($value !== null) {
                $value = trim(strip_tags((string) $value));
                $saleTicketData["custom_value{$idx}"] = $value !== '' ? $value : null;
            }
        }

        // SaleTicket::created increments the sold count (passes are forced
        // to quantity 1); do not call updateSold() again here or imports
        // double-count inventory.
        $sale->saleTickets()->create($saleTicketData);

        // SaleObserver clears matching TicketWaitlist rows only on `updated`,
        // not `created` - so bulk-created paid imports must clear them inline.
        if ($status === 'paid') {
            TicketWaitlist::where('event_id', $event->id)
                ->where('event_date', $eventDate)
                ->where('email', $email)
                ->whereIn('status', ['waiting', 'notified'])
                ->update(['status' => 'purchased']);
        }

        // Allocated seating: a comp list has no picker, so take the best seats
        // available. Skipping this took quantity stock without taking seats, and an
        // allocated ticket's availability reads the map - so the picker went on
        // offering the very seats the import had just sold.
        $this->seats->assignBestAvailableForSale($event, $sale);

        return $sale;
    }

    /** @return array<int, int> the custom_value columns a list of custom fields writes */
    private function customFieldIndicesFor(array $customFields): array
    {
        $indices = [];
        $fallback = 1;
        foreach ($customFields as $fieldConfig) {
            $idx = $fieldConfig['index'] ?? $fallback;
            $fallback++;
            if ($idx >= 1 && $idx <= 10) {
                $indices[] = (int) $idx;
            }
        }

        return array_values(array_unique($indices));
    }
}
