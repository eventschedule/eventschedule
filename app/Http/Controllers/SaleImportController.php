<?php

namespace App\Http\Controllers;

use App\Exceptions\BusinessException;
use App\Http\Requests\ImportAttendeesRequest;
use App\Models\Event;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Models\TicketWaitlist;
use App\Services\EmailService;
use App\Services\SeatHoldService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Moved verbatim out of TicketController (docs/REFACTOR_PLAN.md, S2.9).
 */
class SaleImportController extends Controller
{
    public function importAttendees(Request $request)
    {
        $user = auth()->user();

        // Same set the POST authorizes against (importAttendeesStore -> canViewEventData). The
        // old level != 'follower' included viewers, who got through a CSV upload and a column
        // mapping step only to hit a bare abort(403).
        $roles = $user->manageableRoles();

        if ($roles->isEmpty()) {
            abort(403);
        }

        $selectedRoleId = $request->role_id ? UrlUtils::decodeId($request->role_id) : null;
        if ($selectedRoleId && ! $roles->pluck('id')->contains($selectedRoleId)) {
            $selectedRoleId = null;
        }
        if (! $selectedRoleId) {
            $selectedRoleId = $roles->first()->id;
        }

        $selectedRole = $selectedRoleId ? $roles->firstWhere('id', $selectedRoleId) : null;

        if ($selectedRole && ! $selectedRole->isPro()) {
            return view('ticket.import_attendees', [
                'roles' => $roles,
                'selectedRoleId' => $selectedRoleId,
                'events' => collect(),
                'event' => null,
                'tickets' => collect(),
                'eventDates' => [],
                'hasEmailSettings' => false,
                'emailSettingsRole' => null,
                'requiresPro' => true,
            ]);
        }

        $events = collect();
        if ($selectedRoleId) {
            $events = Event::with('creatorRole')
                ->whereHas('roles', fn ($q) => $q->where('roles.id', $selectedRoleId))
                ->where('is_draft', false)
                ->orderBy('starts_at', 'desc')
                ->get()
                ->map(fn ($e) => [
                    'id' => UrlUtils::encodeId($e->id),
                    'raw_id' => $e->id,
                    'name' => $e->translatedName(),
                    'starts_at' => $e->getShortDateRangeDisplay('D, M j, Y'),
                    'image_url' => $e->getImageUrl(),
                ]);
        }

        $selectedEventId = $request->event_id ? UrlUtils::decodeId($request->event_id) : null;
        if ($selectedEventId && ! $events->pluck('raw_id')->contains($selectedEventId)) {
            $selectedEventId = null;
        }
        if (! $selectedEventId && $events->isNotEmpty()) {
            $selectedEventId = $events->first()['raw_id'];
        }

        $event = null;
        $tickets = collect();
        $eventDates = [];

        $hasEmailSettings = false;
        $emailSettingsRole = null;

        if ($selectedEventId) {
            $event = Event::with(['tickets', 'creatorRole', 'roles'])->find($selectedEventId);
            if ($event) {
                $emailSettingsRole = $event->getRoleWithEmailSettings();
                // Transactional, like the checkout confirmation it sends: on hosted it falls back to
                // the platform mailer, so only a selfhost install without a real mailer is refused.
                $hasEmailSettings = EmailService::canSendScheduleMail($emailSettingsRole, true);
                $tickets = $event->tickets->where('is_addon', false)->values();

                // Offer venue-local occurrence dates: these land in sales.event_date, and the
                // scanner rebuilds its check-in window from that column in the venue's timezone.
                // A UTC date here puts an imported ticket's window a day out.
                $eventTz = $event->scheduleTimezone();

                if ($event->days_of_week) {
                    $end = now()->addYear();
                    $cursor = now()->setTimezone($eventTz)->startOfDay();
                    while ($cursor->lte($end) && count($eventDates) < 60) {
                        if ($event->matchesDate($cursor, $eventTz)) {
                            $eventDates[] = $cursor->format('Y-m-d');
                        }
                        $cursor->addDay();
                    }
                } elseif ($event->starts_at) {
                    $eventDates[] = $event->saleEventDateFromStartsAt();
                }
            }
        }

        return view('ticket.import_attendees', [
            'roles' => $roles,
            'selectedRoleId' => $selectedRoleId,
            'events' => $events,
            'event' => $event,
            'tickets' => $tickets,
            'eventDates' => $eventDates,
            'hasEmailSettings' => $hasEmailSettings,
            'emailSettingsRole' => $emailSettingsRole,
            'requiresPro' => false,
        ]);
    }

    public function importAttendeesStore(ImportAttendeesRequest $request)
    {
        $user = auth()->user();

        $event = Event::with(['tickets', 'roles', 'creatorRole'])
            ->findOrFail(UrlUtils::decodeId($request->event_id));

        // canViewEventData(), not canEditEvent(): the latter has no curator exception, so a
        // curator's admin could act on a sale for an event the curator merely lists and whose
        // money settles into somebody else's account.
        if (! $user->canViewEventData($event)) {
            abort(403);
        }

        if (! $event->isPro()) {
            abort(403);
        }

        $subdomain = $event->creatorRole?->subdomain
            ?? $event->roles->first()?->subdomain
            ?? '';

        $fallbackTicketId = UrlUtils::decodeId($request->ticket_id);
        $fallbackTicket = $event->tickets->firstWhere('id', $fallbackTicketId);
        if (! $fallbackTicket || $fallbackTicket->is_addon) {
            return back()->withInput()->with('error', __('messages.ticket_not_found'));
        }

        $eventDate = $request->event_date;
        $defaultStatus = $request->default_status;
        $sendEmails = $request->boolean('send_emails');

        if ($eventDate && ! $event->matchesDate(Carbon::parse($eventDate), $event->scheduleTimezone())) {
            return back()->withInput()->with('error', __('messages.invalid_event_date'));
        }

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
            DB::transaction(function () use (
                $request, $event, $fallbackTicket, $eventDate, $defaultStatus, $subdomain,
                $eventCustomFieldIndices, $ticketCustomFieldIndices,
                &$imported, &$skipped, &$sentEmails, &$seenEmails
            ) {
                foreach ($request->entries as $i => $entry) {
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

                    $ticket = $fallbackTicket;
                    if (! empty($entry['ticket_id'])) {
                        $ticketId = UrlUtils::decodeId($entry['ticket_id']);
                        $found = $event->tickets->firstWhere('id', $ticketId);
                        if ($found && ! $found->is_addon) {
                            $ticket = $found;
                        }
                    }

                    $quantity = (int) ($entry['quantity'] ?? 1);
                    if ($quantity < 1) {
                        $quantity = 1;
                    }

                    $lockedTicket = $event->tickets()->lockForUpdate()->find($ticket->id);
                    if ($lockedTicket->quantity > 0) {
                        $soldCount = $lockedTicket->soldCountFor($eventDate);
                        $remaining = $lockedTicket->quantity - $soldCount;
                        if ($quantity > $remaining) {
                            $skipped[] = __('messages.row_error', [
                                'row' => $rowNum,
                                'error' => __('messages.tickets_not_available'),
                            ]);

                            continue;
                        }
                    }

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
                    $sale->phone = ! empty($entry['phone']) ? strip_tags(trim($entry['phone'])) : null;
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
                    foreach (($ticketCustomFieldIndices[$ticket->id] ?? []) as $idx) {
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

                    // Sale::booted() clears matching TicketWaitlist rows only on `updated`,
                    // not `created` — so bulk-created paid imports must clear them inline.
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
                    app(SeatHoldService::class)->assignBestAvailableForSale($event, $sale);

                    $seenEmails[$email] = true;
                    $imported++;
                    if ($status === 'paid') {
                        $sentEmails[] = $sale->id;
                    }
                }
            });
        } catch (BusinessException $e) {
            // Intentional and actionable - the seating band ran out of seats part way through the
            // import. The transaction rolled back, so the message names the real problem rather
            // than a generic failure.
            return back()->withInput()->with('error', $e->getMessage());
        } catch (QueryException $e) {
            report($e);

            return back()->withInput()->with('error', __('messages.error'));
        }

        if ($sendEmails && $hasEmailSettings && ! empty($sentEmails)) {
            $emailService = new EmailService;
            $sales = Sale::with('event')->whereIn('id', $sentEmails)->get();
            foreach ($sales as $sale) {
                $emailService->sendSaleConfirmationEmails($sale);
            }
        }

        $statusMessage = __('messages.imported_n_attendees', ['count' => $imported]);
        if (! empty($skipped)) {
            $statusMessage .= ' '.__('messages.skipped_n_rows', ['count' => count($skipped)]);
        }

        return redirect()->route('sales')->with('status', $statusMessage);
    }

    protected function customFieldIndicesFor(array $customFields): array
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
