<?php

namespace App\Http\Requests\Api;

use App\Models\Role;
use App\Services\Schedules\ScheduleCategories;
use App\Services\Schedules\SchedulePlan;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A new event, sent to the API: POST /api/events/{schedule}. */
final class NewEventWrite extends EventWrite
{
    /** Turns the request into what the save reads, or answers why it will not. */
    public function read(Request $request, Role $role): ?JsonResponse
    {
        $refusal = $this->refuseInvalidNew($request, $role)
            ?? $this->refuseCancelledInBody($request, false)
            ?? $this->takeEndsAt($request, null)
            ?? $this->takeCustomFieldValues($request, $role, null)
            ?? $this->takeFlyerAddress($request, null);

        if ($refusal) {
            return $refusal;
        }

        $this->narrowToNewEventFields($request);

        $this->newRowsOnly($request);

        $this->seedPaymentMethod($request);

        $this->scheduleTz = $this->newEventStart($request, $role);

        // Convert days_of_week string to individual checkbox params for saveEvent()
        $this->convertDaysOfWeek($request);

        $this->seedVisibility($request, $role);

        // The flyer is fetched before anything is saved and before the door takes its lock: a
        // picture that cannot be had refuses the request with nothing made, and nobody waits on
        // somebody else's server.
        return $this->nameRows($request, $role) ?? $this->fetchFlyer();
    }

    private function refuseInvalidNew(Request $request, Role $role): ?JsonResponse
    {
        $allowedCategoryIds = collect((new ScheduleCategories($role))->getEventCategories())->pluck('id')->all();

        return $this->refuseInvalid($request, true, $allowedCategoryIds ?: array_keys(config('app.event_categories', [])));
    }

    private function narrowToNewEventFields(Request $request): void
    {
        $this->narrow($request);

        // A ticket preset the caller names is applied, as pressing it on the Tickets tab does
        // (SaveEvent). An empty one names nothing: a client that writes back what it
        // read must not unlink the event from its preset.
        if ($request->filled('ticket_preset_id')) {
            $request->merge(['ticket_preset_apply' => 1]);
        } else {
            $request->request->remove('ticket_preset_id');
            $request->json()->remove('ticket_preset_id');
        }
    }

    private function newRowsOnly(Request $request): void
    {
        // On a new event every row is a new row. An id copied from a read of another event names
        // a row that is not this event's, and saveEvent() skips a row whose id it cannot find: the
        // ticket type was left out of the event it was posted to, under a 201. Custom fields are
        // the JSON string the form posts, as in update().
        foreach (['tickets', 'addons', 'event_parts', 'faqs'] as $list) {
            if (! is_array($request->input($list))) {
                continue;
            }

            $request->merge([$list => array_map(function ($row) use ($list) {
                if (! is_array($row)) {
                    return $row;
                }

                unset($row['id']);

                if ($list === 'tickets' && is_array($row['custom_fields'] ?? null)) {
                    $row['custom_fields'] = json_encode($row['custom_fields']);
                }

                return $row;
            }, $request->input($list))]);
        }
    }

    private function seedPaymentMethod(Request $request): void
    {
        // Honour DEFAULT_PAYMENT_METHOD when the caller said nothing, the same as the event form
        // does. Only on create: an update that omits the field must leave the stored value alone.
        // saveEvent() builds the row with fill($request->all()), so an absent key would otherwise
        // take the events.payment_method column default of 'cash'.
        //
        // The currency is whatever the caller sent; omitting it takes the column default of USD, so
        // a rand-only gateway like Payfast correctly does not apply and this resolves back to cash.
        // has(), not filled(): the rule at the top of this method is `nullable` and
        // events.payment_method is a nullable column, so an explicit "payment_method": null is a
        // caller saying "no method", not a caller saying nothing. Only an absent key takes the default.
        if (! $request->has('payment_method')) {
            $default = payment_gateways()->defaultMethodFor(
                auth()->user(),
                $request->input('ticket_currency_code'),
            );

            if ($default !== 'cash') {
                $request->merge(['payment_method' => $default]);
            }
        }
    }

    private function newEventStart(Request $request, Role $role): string
    {
        // Convert the incoming UTC starts_at to the SCHEDULE's local time, because saveEvent()
        // interprets the submitted wall-clock in the schedule's timezone (not the user's account tz).
        // The same zone is handed to saveEvent() below as its $timezoneOverride, so the wall-clock
        // built here is read back in the zone it was written in.
        $scheduleTz = $this->scheduleTimezoneFor($role);
        if ($request->has('starts_at')) {
            $utcTime = Carbon::createFromFormat('Y-m-d H:i:s', $request->starts_at, 'UTC');
            $localTime = $utcTime->setTimezone($scheduleTz)->format('Y-m-d H:i:s');
            $request->merge(['starts_at' => $localTime]);
        }

        return $scheduleTz;
    }

    private function seedVisibility(Request $request, Role $role): void
    {
        // Seed visibility from the schedule's default. If the caller sent NO visibility flag at all,
        // apply the full default state. If they sent some flag but omitted is_draft, still seed
        // is_draft from the default's hide-bit so a drafts-by-default schedule never silently
        // publishes (a present-but-false is_private must not defeat the draft default).
        $defaultVisibility = (new SchedulePlan($role))->defaultEventVisibility();
        if (! $request->has('is_draft') && ! $request->has('is_private') && ! $request->has('is_internal')) {
            $request->merge([
                'is_draft' => in_array($defaultVisibility, ['draft', 'internal']),
                'is_private' => $defaultVisibility === 'unlisted',
                'is_internal' => $defaultVisibility === 'internal',
            ]);
        } elseif (! $request->has('is_draft') && ! $request->boolean('is_private') && ! $request->boolean('is_internal')) {
            // Partial payload with no hidden-state choice (unlisted/internal are absent or false):
            // apply the draft default so a drafts-by-default schedule never silently publishes.
            // An explicit is_private/is_internal choice is left untouched (no incoherent draft+private).
            $request->merge(['is_draft' => in_array($defaultVisibility, ['draft', 'internal'])]);
        }
    }
}
