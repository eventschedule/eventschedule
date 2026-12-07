<?php

namespace App\Http\Requests\Api;

use App\Actions\Events\Save\FaqRows;
use App\Models\Event;
use App\Models\Role;
use App\Services\CustomFields\ApiCustomFieldValues;
use App\Services\CustomFields\CustomFieldDisplay;
use App\Services\Events\Api\EventLength;
use App\Services\Events\Api\EventReferences;
use App\Services\Events\Api\FlyerByAddress;
use App\Services\Events\Api\FlyerRefused;
use App\Services\Events\EventTranslationEdits;
use App\Utils\UrlUtils;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * An event as the API is sent it, on its way to SaveEvent: checked, cut down to the fields the API
 * has, and turned into what the save reads (the form's names for rows, the schedule's own clock). A
 * new event is NewEventWrite, one that exists EventUpdateWrite. Each step that cannot go on answers
 * with the refusal the API promises.
 */
abstract class EventWrite
{
    /** The zone the start has been written in, for the save to read it back in. */
    public string $scheduleTz;

    /** The address the flyer was fetched from, and the file that was fetched. */
    public ?string $flyerUrl = null;

    public ?UploadedFile $flyer = null;

    /** The request takes the event's flyer off. */
    public bool $removeFlyer = false;

    /** 422, in the shape every refusal of a field has. */
    protected function refuse(array $errors): JsonResponse
    {
        return response()->json([
            'error' => 'Validation failed',
            'errors' => $errors,
        ], 422);
    }

    protected function refuseInvalid(Request $request, bool $new, array $categoryIds): ?JsonResponse
    {
        try {
            $request->validate($this->rules($new, $categoryIds));
        } catch (ValidationException $e) {
            return $this->refuse($e->errors());
        }

        return null;
    }

    private function rules(bool $new, array $categoryIds): array
    {
        // From the gateway registry, so a new gateway is accepted here without touching this file.
        // 'manual' is kept as the long-standing alias for cash and normalised below.
        $allowedPaymentMethods = array_merge(payment_gateways()->selectableKeys(), ['manual']);

        return [
            'name' => $new ? 'required|string|max:255' : 'sometimes|required|string|max:255',
            // A correction to the automatic translation, by field (EventTranslationEdits): text
            // marks it a person's, null or '' gives it back to app:translate, absent keeps it.
            ...EventTranslationEdits::rules(),
            'starts_at' => $new ? 'required|date_format:Y-m-d H:i:s' : 'sometimes|required|date_format:Y-m-d H:i:s',
            'duration' => 'nullable|numeric|min:0|max:8760',
            'ends_at' => 'nullable|date_format:Y-m-d H:i:s',
            'description' => 'nullable|string|max:10000',
            'short_description' => 'nullable|string|max:500',
            // 500, matching the column - see Event::CLAMPED_COLUMNS. A 400-character Teams
            // or Zoom join URL is legal on every other write path, so a stricter rule here
            // would 422 an ordinary read-modify-write round-trip of an untouched field.
            'event_url' => 'nullable|url|max:500',
            'event_password' => 'nullable|string|max:255',
            'is_private' => 'nullable|boolean',
            'is_draft' => 'nullable|boolean',
            'is_internal' => 'nullable|boolean',
            'rsvp_enabled' => 'nullable|boolean',
            'rsvp_limit' => 'nullable|integer|min:1',
            'registration_url' => 'nullable|url|max:2048',
            'category_id' => 'nullable|integer|in:'.implode(',', $categoryIds),
            'category' => 'nullable|string|max:255',
            'tickets_enabled' => 'nullable|boolean',
            'ticket_currency_code' => 'nullable|string|size:3',
            'payment_method' => 'nullable|string|in:'.implode(',', $allowedPaymentMethods),
            'payment_instructions' => 'nullable|string|max:5000',
            'ticket_preset_id' => 'nullable|string|max:64',
            'ticket_preset_apply' => 'nullable|boolean',
            'schedule_type' => 'nullable|string|in:single,recurring',
            'recurring_frequency' => 'required_if:schedule_type,recurring|nullable|string|in:daily,weekly,every_n_weeks,monthly_date,monthly_weekday,yearly',
            'recurring_interval' => 'nullable|integer|min:2',
            'recurring_end_type' => 'nullable|string|in:never,on_date,after_events',
            'recurring_end_value' => 'nullable|string',
            'days_of_week' => 'required_if:recurring_frequency,weekly|required_if:recurring_frequency,every_n_weeks|nullable|string|size:7|regex:/^[01]{7}$/',
            'venue_id' => 'nullable',
            'venue_name' => 'nullable|string|max:255',
            'venue_address1' => 'nullable|string|max:255',
            'members' => 'nullable|array',
            'schedule' => 'nullable|string|max:255',
            'tickets' => 'nullable|array',
            // Nullable on an update: an event with one ticket type usually has no name on it
            // (the form only asks once there are two), a read returns "type": null, and that
            // row has to be able to come back.
            'tickets.*.type' => $new ? 'required_with:tickets|string|max:255' : 'nullable|string|max:255',
            'tickets.*.quantity' => 'nullable|integer|min:0',
            'tickets.*.price' => 'nullable|numeric|min:0',
            'tickets.*.description' => 'nullable|string|max:1000',
            'tickets.*.sales_start_at' => 'nullable|date',
            'tickets.*.sales_end_at' => 'nullable|date',
            'event_parts' => 'nullable|array',
            'event_parts.*.name' => 'required_with:event_parts|string|max:255',
            'event_parts.*.description' => 'nullable|string|max:1000',
            'event_parts.*.start_time' => 'nullable|string',
            'event_parts.*.end_time' => 'nullable|string',
            'addons' => 'nullable|array',
            'addons.*.type' => 'required_with:addons|string|max:255',
            'addons.*.quantity' => 'nullable|integer|min:0',
            'addons.*.price' => 'nullable|numeric|min:0',
            'addons.*.description' => 'nullable|string|max:1000',
            'addons.*.url' => 'nullable|url|max:2000',
            ...FaqRows::rules(),
        ];
    }

    /** The fields the API has and no others. $also are the ones only one of the two doors has. */
    protected function narrow(Request $request, array $also = []): void
    {
        // 'manual' is a documented alias the API has always accepted, but events.payment_method is a
        // MySQL enum that has never contained it, so it could only ever fail on write. Normalise it
        // to the value it plainly means rather than leaving a rule that accepts an unstorable input.
        if ($request->input('payment_method') === 'manual') {
            $request->merge(['payment_method' => 'cash']);
        }

        // Strip request to only allowed fields to prevent mass assignment
        $request->replace($request->only([
            'name', 'starts_at', 'duration', 'description', 'short_description',
            'event_url', 'event_password', 'is_private', 'is_draft', 'is_internal', 'rsvp_enabled', 'rsvp_limit',
            'registration_url',
            'category_id', 'category', 'tickets_enabled', 'ticket_currency_code',
            'payment_method', 'payment_instructions',
            'schedule_type', 'recurring_frequency', 'recurring_interval',
            'recurring_end_type', 'recurring_end_value', 'days_of_week',
            'venue_id', 'venue_name', 'venue_address1',
            'members', 'schedule', 'tickets', 'event_parts', 'addons', 'ticket_preset_id', 'faqs',
            'translations', 'translations_keep',
            // By field name, already checked and laid over what is stored (takeCustomFieldValues()).
            'custom_field_values',
            ...$also,
        ]));
    }

    /**
     * `is_cancelled` is part of the event object, so a client that reads an event and writes it
     * back sends it. The stored value passes. A different one is refused: dropped in silence, a
     * script that set it would be told 200 and leave the event on, and applied here it would be a
     * cancellation with none of what a cancellation does.
     */
    protected function refuseCancelledInBody(Request $request, bool $stored): ?JsonResponse
    {
        $sent = $request->input('is_cancelled');

        if ($sent === null || filter_var($sent, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === $stored) {
            return null;
        }

        return $this->refuse(['is_cancelled' => [
            'An event is cancelled with POST /api/events/{id}/cancel and brought back with POST /api/events/{id}/restore. It cannot be changed in the body of a create or an update.',
        ]]);
    }

    /** `ends_at`, as the length the save stores (EventLength). */
    protected function takeEndsAt(Request $request, ?Event $event): ?JsonResponse
    {
        if (! $request->filled('ends_at')) {
            return null;
        }

        $hours = EventLength::fromEnd(
            $request->input('ends_at'),
            $request->filled('starts_at') ? $request->input('starts_at') : $event?->starts_at,
            $request->filled('duration') ? $request->input('duration') : null,
            $event,
        );

        if (is_string($hours)) {
            return $this->refuse(['ends_at' => [$hours]]);
        }

        if ($hours !== null) {
            $request->merge(['duration' => $hours]);
        }

        return null;
    }

    /**
     * What the request says about the flyer through `flyer_image_url`: the address to fetch a new
     * one from, or that the flyer is to be removed, or nothing. Null removes the flyer, which is
     * also what an event without one reads as.
     */
    protected function takeFlyerAddress(Request $request, ?Event $event): ?JsonResponse
    {
        if (! $request->has('flyer_image_url')) {
            return null;
        }

        $value = $request->input('flyer_image_url');

        if ($value === null || $value === '') {
            $this->removeFlyer = $event !== null;

            return null;
        }

        $address = FlyerByAddress::read($value, $event);

        if ($address instanceof FlyerRefused) {
            return $this->refuse(['flyer_image_url' => [$address->message]]);
        }

        $this->flyerUrl = $address;

        return null;
    }

    /** The flyer itself: the last step, when nothing else can still refuse the request. */
    protected function fetchFlyer(): ?JsonResponse
    {
        if ($this->flyerUrl === null) {
            return null;
        }

        $flyer = FlyerByAddress::fetch($this->flyerUrl);

        if ($flyer instanceof FlyerRefused) {
            return $flyer->ours
                ? response()->json(['error' => $flyer->message], 500)
                : $this->refuse(['flyer_image_url' => [$flyer->message]]);
        }

        $this->flyer = $flyer;

        return null;
    }

    /**
     * What the request calls by a name, as the ids the save looks rows up by: the schedule itself
     * as the event's venue, performer or curator, then the sub-schedule, the category, the venue
     * and the performers.
     */
    protected function nameRows(Request $request, Role $role): ?JsonResponse
    {
        $encodedRoleId = UrlUtils::encodeId($role->id);

        // Set venue for venue schedules
        if ($role->isVenue()) {
            $request->merge(['venue_id' => $encodedRoleId]);
        }

        // Set member for talent schedules
        if ($role->isTalent()) {
            $request->merge(['members' => [$encodedRoleId => ['name' => $role->name]]]);
        }

        // Set curator
        if ($role->isCurator()) {
            $request->merge(['curators' => [$encodedRoleId]]);
        }

        // Handle group name to group_id conversion
        if ($request->has('schedule')) {
            $groupSlug = $request->schedule;
            $group = $role->groups()->where('slug', $groupSlug)->first();
            if ($group) {
                $request->merge(['current_role_group_id' => UrlUtils::encodeId($group->id)]);
            } else {
                return response()->json(['error' => 'Sub-schedule not found'], 422);
            }
        }

        // Handle category name to category_id conversion against this schedule's effective list.
        if ($request->has('category') && ! $request->has('category_id')) {
            $categoryId = EventReferences::categoryId($role, $request->category);

            if ($categoryId !== null) {
                $request->merge(['category_id' => $categoryId]);
            }

            if (! $request->has('category_id')) {
                return response()->json(['error' => 'Category not found'], 422);
            }
        }

        $references = new EventReferences(auth()->user());

        // Resolve venue by name/address for non-venue schedules
        // filled(), not has(): a read-and-write-back sends both as null for an event with no venue,
        // and looking those up answered 422 "Venue not found: ".
        if (! $role->isVenue() && $request->filled('venue_address1') && $request->filled('venue_name')) {
            $venue = $references->venue($request->venue_name, $request->venue_address1);

            if ($venue) {
                $request->merge(['venue_id' => UrlUtils::encodeId($venue->id)]);
            } else {
                return response()->json([
                    'error' => 'Venue not found: '.$request->venue_name,
                ], 422);
            }
        }

        // Resolve members by name/email for non-talent schedules
        if (! $role->isTalent() && $request->has('members')) {
            $processedMembers = [];
            foreach ($request->members as $memberId => $memberData) {
                $talent = $references->performer($memberData);

                if ($talent) {
                    $processedMembers[UrlUtils::encodeId($talent->id)] = $memberData;
                } else {
                    return response()->json([
                        'error' => 'Participant not found: '.($memberData['name'] ?? $memberData['email'] ?? 'unknown'),
                    ], 422);
                }
            }

            $request->merge(['members' => $processedMembers]);
        }

        return null;
    }

    /**
     * `custom_field_values`, by field name, laid over what the event already holds for $role's
     * fields (ApiCustomFieldValues). Absent, nothing is touched; saveEvent() reads only a sent key.
     */
    protected function takeCustomFieldValues(Request $request, Role $role, ?Event $event): ?JsonResponse
    {
        if (! $request->has('custom_field_values')) {
            return null;
        }

        $stored = $event && CustomFieldDisplay::customFieldValuesBelongTo($event, $role, unknownCounts: true) ? (array) $event->custom_field_values : [];
        [$values, $errors] = ApiCustomFieldValues::resolve($role, $request->input('custom_field_values'), $stored);

        if ($errors) {
            return $this->refuse($errors);
        }

        $request->merge(['custom_field_values' => $values]);

        return null;
    }

    /**
     * The zone a starts_at wall-clock is expressed in for this schedule.
     *
     * ?: rather than ??: roles.timezone and users.timezone are nullable strings, and an empty one
     * is a DateTimeZone error rather than a fallback (same reasoning as Event::scheduleTimezone()).
     */
    protected function scheduleTimezoneFor(Role $role): string
    {
        return $role->timezone ?: auth()->user()->timezone ?: config('app.timezone');
    }

    /**
     * Convert days_of_week string (e.g. "0101010") to individual checkbox params
     * that saveEvent() expects (days_of_week_0 through days_of_week_6).
     */
    protected function convertDaysOfWeek(Request $request): void
    {
        if ($request->has('days_of_week') && $request->days_of_week) {
            $days = str_split($request->days_of_week);
            foreach ($days as $index => $day) {
                if ($day === '1') {
                    $request->merge(['days_of_week_'.$index => 'on']);
                }
            }
        }
    }
}
