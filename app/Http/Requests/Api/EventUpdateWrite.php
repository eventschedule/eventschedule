<?php

namespace App\Http\Requests\Api;

use App\Actions\Events\Save\StoredRows;
use App\Models\Event;
use App\Models\Role;
use App\Models\Ticket;
use App\Queries\Events\EventStock;
use App\Services\Events\Api\ExternalIds;
use App\Services\Events\Api\KeptPassEvents;
use App\Services\Events\EventRights;
use App\Services\Schedules\ScheduleCategories;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * An event that exists, sent to the API again: PUT /api/events/{id}, and a POST that asks to upsert.
 * What the request does not mention stays as stored.
 */
final class EventUpdateWrite extends EventWrite
{
    /** The schedule the save runs through. */
    public Role $role;

    /** @var list<string> the sections the request did not send (Save\KeepUnsent::SECTIONS) */
    public array $keep = [];

    /** @var array<int, list<int>> by pass, the events it covers, where the request did not send them */
    public array $passEventsKept = [];

    /** @var list<int> the passes whose covered events the request did send */
    private array $passEventsSent = [];

    /** Turns the request into what the save reads, or answers why it will not. */
    public function read(Request $request, Event $event, ?Role $through): ?JsonResponse
    {
        $refusal = $this->refuseInvalidUpdate($request, $event)
            ?? $this->refuseCurrencyChange($request, $event)
            ?? $this->refuseCancelledInBody($request, (bool) $event->is_cancelled)
            ?? $this->takeExternalId($request, $event)
            ?? $this->takeEndsAt($request, $event)
            ?? $this->takeFlyerAddress($request, $event);

        if ($refusal) {
            return $refusal;
        }

        $this->narrowToUpdateFields($request, $event);

        // What the caller named, read before the blocks below start carrying over what it did
        // not. SaveEvent was written for the event form, which posts every section
        // on every save, so a section that is absent there means "emptied". Everything this
        // method does not carry over is therefore REMOVED by a request that never mentioned it.
        // ApiEventUpdateProtectionTest.
        //
        // filled(), not has(): a client that reads an event and writes the object back sends
        // "venue_id": null for an event that has no venue, and that names nothing.
        $sentVenue = $request->filled('venue_id') || $request->filled('venue_name') || $request->filled('venue_address1');

        $currentRole = (new EventRights(auth()->user()))->scheduleToSaveThrough($event, $through);

        if (! $currentRole) {
            return response()->json(['error' => 'No schedule found for this event that you have access to'], 422);
        }

        $this->role = $currentRole;

        // The answers are keyed by the fields of the schedule the save runs through, as on the form.
        if ($refusal = $this->takeCustomFieldValues($request, $currentRole, $event)) {
            return $refusal;
        }

        // On a talent schedule the schedule itself is the performer and nameRows()
        // sets the sent list aside, so it is not the caller replacing the performers.
        $sentMembers = $request->has('members') && ! $currentRole->isTalent();

        $this->keepRecurrence($request, $event);

        $this->scheduleTz = $this->updatedStart($request, $event, $currentRole);

        // Preserve tickets_enabled if not being changed
        if (! $request->has('tickets_enabled')) {
            $request->merge(['tickets_enabled' => $event->tickets_enabled]);
        }

        if ($refusal = $this->takeSentRows($request, $event)) {
            return $refusal;
        }

        // What this request did not send is kept as stored, by the save (Save\KeepUnsent): the
        // lists it left out, the promo codes (the API has no field for them), and the venue,
        // performers and curator schedules it did not name.
        $this->keep = array_values(array_filter([
            $request->has('tickets') ? null : 'tickets',
            $request->has('addons') ? null : 'addons',
            $request->has('event_parts') ? null : 'event_parts',
            'promo_codes',
            'listing',
        ]));

        if ($refusal = $this->refusePerDatePass($request, $event)) {
            return $refusal;
        }

        $this->passEventsKept = KeptPassEvents::toKeep($event, $this->passEventsSent);

        // Convert days_of_week string to individual checkbox params for saveEvent()
        $this->convertDaysOfWeek($request);

        $currentRole->loadMissing('groups');
        if ($refusal = $this->nameRows($request, $currentRole)) {
            return $refusal;
        }

        $this->keep = array_merge($this->keep, $sentVenue ? [] : ['venue'], $sentMembers ? [] : ['members']);

        // Last, when nothing above can still refuse the request, and before anything is saved.
        return $this->fetchFlyer();
    }

    /** The caller's own id for the event, when the request names one. */
    private function takeExternalId(Request $request, Event $event): ?JsonResponse
    {
        $refused = $request->has('external_id')
            ? ExternalIds::takeExternalId($request->input('external_id'), $event, auth()->user())
            : null;

        return $refused ? ExternalIdAnswers::refused($refused) : null;
    }

    private function refuseInvalidUpdate(Request $request, Event $event): ?JsonResponse
    {
        $currentRoleForUpdate = $event->creatorRole ?? $event->roles->first();
        $allowedCategoryIdsForUpdate = $currentRoleForUpdate
            ? collect((new ScheduleCategories($currentRoleForUpdate))->getEventCategories())->pluck('id')->all()
            : array_keys(config('app.event_categories', []));

        return $this->refuseInvalid($request, false, $allowedCategoryIdsForUpdate);
    }

    private function refuseCurrencyChange(Request $request, Event $event): ?JsonResponse
    {
        // An event that has taken money is DENOMINATED, and its currency stops being editable.
        //
        // events.ticket_currency_code is the only record of what a sale was taken in - `sales` has
        // no currency column of its own, unlike sale_installment_plans - so every reader downstream
        // resolves it through the event, live. Editing it re-denominates history: past sales are
        // reported in a currency nobody was ever charged, and a later refund is SCALED by it.
        // Stripe amounts are minor units, so a $10.00 refund on a USD sale whose event now says JPY
        // computes round(10 * 1) = 10 minor units - $0.10 goes back, the ledger records $10.00, and
        // the buyer is short $9.90 with nothing on the row to show it.
        //
        // Refused rather than fixed downstream because there is nowhere correct to fix it: with no
        // per-sale snapshot, the old currency is genuinely gone the moment this write lands. The
        // web editor holds the same line: EventController::update() refuses the change, and
        // edit() renders both Currency selects disabled once the event has taken money.
        if ($request->filled('ticket_currency_code')) {
            $requested = strtoupper((string) $request->input('ticket_currency_code'));
            $current = strtoupper((string) $event->ticket_currency_code);

            if ($current !== '' && $requested !== $current && (new EventStock($event))->hasSettledMoney()) {
                return $this->refuse(['ticket_currency_code' => [
                    'This event has already taken money in '.$current.', so its currency can no longer be changed.',
                ]]);
            }
        }

        return null;
    }

    private function narrowToUpdateFields(Request $request, Event $event): void
    {
        $this->narrow($request, ['ticket_preset_apply']);

        // A ticket preset the caller names is applied, as pressing it on the Tickets tab does
        // (SaveEvent), when it is not the one the event already has, or when the caller
        // asks for it again with ticket_preset_apply (after the preset's prices changed). The one
        // the event has, sent back as it was read, applies nothing: a read-modify-write would
        // otherwise replace the tickets it sent with the preset's, or be refused on a sold event.
        // An empty one names nothing and leaves the link alone.
        $sameAsStored = $request->filled('ticket_preset_id') && $event->ticket_preset_id
            && UrlUtils::decodeId((string) $request->input('ticket_preset_id')) === (int) $event->ticket_preset_id;
        if ($request->filled('ticket_preset_id') && (! $sameAsStored || $request->boolean('ticket_preset_apply'))) {
            $request->merge(['ticket_preset_apply' => 1]);
        } else {
            foreach (['ticket_preset_id', 'ticket_preset_apply'] as $field) {
                $request->request->remove($field);
                $request->json()->remove($field);
            }
        }
    }

    private function keepRecurrence(Request $request, Event $event): void
    {
        // Preserve recurring config if not explicitly being changed
        if (! $request->has('schedule_type') && $event->recurring_frequency) {
            $request->merge([
                'schedule_type' => 'recurring',
                'recurring_frequency' => $event->recurring_frequency,
                'recurring_interval' => $event->recurring_interval,
                'recurring_end_type' => $event->recurring_end_type,
                'recurring_end_value' => $event->recurring_end_value,
            ]);
            // Preserve days_of_week if not explicitly provided
            if (! $request->has('days_of_week') && $event->days_of_week) {
                $request->merge(['days_of_week' => $event->days_of_week]);
            }
        }

        // The dates added to a series and the ones skipped from it. The API has no field for
        // either, and saveEvent() reads a recurring save that lacks them as "there are none", so
        // every update of a recurring event cleared both. An event that stops repeating loses
        // them in saveEvent(), as it does on the form.
        if ($request->input('schedule_type') === 'recurring') {
            $request->merge([
                'recurring_include_dates' => $event->recurring_include_dates ?? [],
                'recurring_exclude_dates' => $event->recurring_exclude_dates ?? [],
            ]);
        }
    }

    private function updatedStart(Request $request, Event $event, Role $currentRole): string
    {
        // Express starts_at in the SCHEDULE's local time, because saveEvent() interprets the
        // submitted wall-clock in the schedule's timezone (not the user's account tz). Using the
        // schedule tz here makes the round-trip identity, so an update that doesn't change the time
        // doesn't shift it.
        //
        // The omitted-starts_at branch is not optional: saveEvent() does fill($request->all()) and
        // then re-reads whatever $event->starts_at holds as a schedule-local wall-clock, so leaving
        // the stored UTC value in place would shift it by the schedule's offset on every PATCH.
        // The zone is also passed to saveEvent() as $timezoneOverride so both halves of the round
        // trip resolve it identically - saveEvent()'s own fallback chain consults the venue, which
        // this controller cannot know before the save.
        $scheduleTz = $this->scheduleTimezoneFor($currentRole);
        if (! $request->has('starts_at')) {
            $request->merge(['starts_at' => $event->starts_at
                ? $event->getStartDateTime(null, true, $scheduleTz)->format('Y-m-d H:i:s')
                : '']);
        } else {
            $utcTime = Carbon::createFromFormat('Y-m-d H:i:s', $request->starts_at, 'UTC');
            $localTime = $utcTime->setTimezone($scheduleTz)->format('Y-m-d H:i:s');
            $request->merge(['starts_at' => $localTime]);
        }

        return $scheduleTz;
    }

    private function takeSentRows(Request $request, Event $event): ?JsonResponse
    {
        // Rows the caller sent back. Each one that carries an id is laid over the stored row that
        // id names by the save (Save\StoredRows), so a row keeps what it did not send; a row with no
        // id is a new one; a stored row the list leaves out is retired by the save, as on the form.
        //
        // The ids are the ones this API returned, which are ENCODED, and saveEvent() looks a row
        // up by its raw id: a row sent back as it was read matched nothing, was neither updated
        // nor created, and every stored row was then retired for not being in the list.
        foreach (['tickets' => $event->tickets, 'addons' => $event->addons, 'event_parts' => $event->parts, 'faqs' => $event->faqs] as $list => $stored) {
            if (! is_array($request->input($list))) {
                continue;
            }

            $rows = [];
            foreach ($request->input($list) as $index => $row) {
                if (! is_array($row) || empty($row['id'])) {
                    if (is_array($row)) {
                        unset($row['id']);
                    }
                    $rows[] = $row;

                    continue;
                }

                $id = is_scalar($row['id']) ? UrlUtils::decodeId((string) $row['id']) : null;
                $match = $id ? $stored->firstWhere('id', $id) : null;

                // Refused, not skipped: a row that is silently dropped takes its stored row with
                // it, and the caller is told the update worked.
                if (! $match) {
                    return $this->refuse([$list.'.'.$index.'.id' => ['No row with this id belongs to this event.']]);
                }

                if ($list === 'tickets' && array_key_exists('pass_event_ids', $row)) {
                    $this->passEventsSent[] = $match->id;
                }

                unset($row['id']);
                $rows[] = array_merge(['id' => $match->id], $row);
            }

            // saveEvent() reads a ticket type's custom fields as the JSON string the form posts.
            if ($list === 'tickets') {
                foreach ($rows as $index => $row) {
                    if (is_array($row) && is_array($row['custom_fields'] ?? null)) {
                        $rows[$index]['custom_fields'] = json_encode($row['custom_fields']);
                    }
                }
            }

            $request->merge([$list => $rows]);
        }

        return null;
    }

    private function refusePerDatePass(Request $request, Event $event): ?JsonResponse
    {
        // A pass counted per date only exists on a recurring event. saveEvent() turns one on any
        // other event into a pass with a number of visits and NO number, which its own
        // validatePassConfiguration() then refuses on every later save: making a series single
        // (or adding such a pass to a single event) locked the event out of this endpoint, for
        // a field the next caller never sent. Refused here, where the caller can still act on it.
        if ($request->input('schedule_type') !== 'recurring') {
            // The rows as the save will read them: each sent one over its stored row, or the stored
            // ones when the request sent none.
            $ticketRows = is_array($request->input('tickets'))
                ? StoredRows::layOver($request->input('tickets'), fn () => $event->tickets, fn (Ticket $ticket) => StoredRows::ticket($ticket))
                : (! $request->has('tickets') && $event->tickets_enabled ? $event->tickets->map(fn (Ticket $ticket) => StoredRows::ticket($ticket))->all() : (array) $request->input('tickets', []));

            foreach ($ticketRows as $index => $row) {
                if (is_array($row) && ! empty($row['is_pass']) && ($row['pass_usage_type'] ?? 'per_occurrence') === 'per_occurrence') {
                    return $this->refuse(['tickets.'.$index.'.pass_usage_type' => [
                        'A pass counted per date (per_occurrence) needs a recurring event. Give the pass another pass_usage_type first, or keep the event recurring.',
                    ]]);
                }
            }
        }

        return null;
    }
}
