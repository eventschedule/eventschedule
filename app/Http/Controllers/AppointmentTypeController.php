<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsEventsDaily;
use App\Models\AppointmentType;
use App\Models\Role;
use App\Models\Sale;
use App\Services\Appointments\AppointmentHostService;
use App\Services\Appointments\AppointmentService;
use App\Services\Mail\EmailService;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Schedules\ScheduleLimits;
use App\Traits\ReschedulesAppointments;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Owner-side CRUD for appointment types (the Appointments admin tab).
 *
 * Three plan rules meet here, and they are independent. The free plan allows ONE type, checked on
 * the two creation paths by planLimit(). Advanced scheduling is clamped on save by fill(). A PRICE
 * is not gated here at all: it is refused at BOOKING time by AppointmentType::isBookable(), never
 * on save, so a schedule whose Pro plan lapses keeps its configuration intact and books again on
 * upgrade. Guest-facing booking lives in AppointmentController.
 */
class AppointmentTypeController extends Controller
{
    use ReschedulesAppointments;

    public function store(Request $request, $subdomain)
    {
        $role = $this->gate($request, $subdomain);
        $this->planLimit($role);
        $data = $this->validated($request, $role);

        $type = new AppointmentType;
        $type->role_id = $role->id;
        $this->fill($type, $data, $role);
        $type->slug = AppointmentType::uniqueSlug($role, $data['name']);
        $type->save();

        return $this->back($role, __('messages.appointments_type_saved'));
    }

    public function update(Request $request, $subdomain, $hash)
    {
        $role = $this->gate($request, $subdomain);
        $type = $this->resolveType($role, $hash);
        $data = $this->validated($request, $role, $type);

        $this->fill($type, $data, $role);
        $type->save();

        return $this->back($role, __('messages.appointments_type_saved'));
    }

    public function destroy(Request $request, $subdomain, $hash)
    {
        $role = $this->gate($request, $subdomain);
        $type = $this->resolveType($role, $hash);

        $type->is_deleted = true;
        $type->is_active = false;
        $type->save();

        return $this->back($role, __('messages.appointments_type_deleted'));
    }

    public function toggle(Request $request, $subdomain, $hash)
    {
        $role = $this->gate($request, $subdomain);
        $type = $this->resolveType($role, $hash);

        // The list posts an explicit value from a toggle switch. Honouring it makes the action
        // idempotent, so a double submit or a re-post cannot flip the type back again. Falls back to
        // inverting for callers that post an empty body.
        $active = $request->has('is_active')
            ? $request->boolean('is_active')
            : ! $type->is_active;

        // Activating is the THIRD creation path, and it needs the same allowance check as store()
        // and duplicate(). appointmentTypeCount() counts active types only, so pausing one frees a
        // slot; without this, pause -> create -> re-activate leaves a free schedule holding two
        // live types. Deactivating is always allowed, and a type that is already active is a no-op
        // rather than a refusal, so re-saving the list cannot lock an owner out of their own row.
        if ($active && ! $type->is_active) {
            $this->planLimit($role);

            // A type whose host has left the team stays off until somebody is chosen in their
            // place (or none): turned back on as it is, it would be booked with a person who no
            // longer runs this schedule.
            if (! $type->hostIsCurrent()) {
                return redirect()->route('role.view_admin', [
                    'subdomain' => $role->subdomain, 'tab' => 'appointments', 'edit' => $type->hashedId(),
                ])->with('error', __('messages.appointments_host_choose_first'));
            }

            $type->host_released_at = null;
        }

        $type->is_active = $active;
        $type->save();

        return $this->back($role, __('messages.appointments_type_saved'));
    }

    /**
     * Copy a type so a near-identical one does not have to be rebuilt by hand. Created inactive and
     * opened in the editor, so the owner renames it before it can be booked - the same flow as
     * cloning a newsletter.
     */
    public function duplicate(Request $request, $subdomain, $hash)
    {
        $role = $this->gate($request, $subdomain);
        // Duplicating is the second creation path, so it takes the same allowance check. It never
        // actually did, despite this comment, until the cap was restored.
        $this->planLimit($role);
        $type = $this->resolveType($role, $hash);

        // Excluding the grandfather stamp is load-bearing, not hygiene: replicate() copies every
        // attribute and does not consult $fillable, so without this a free schedule with one
        // grandfathered paid type could press Clone and mint a second, then a third, forever.
        $copy = $type->replicate(['paid_grandfathered_at', 'host_released_at']);
        $copy->name = $type->name.' ('.__('messages.copy').')';
        // The host travels with the copy only while they still run this schedule (a copy of a type
        // whose host left would name somebody who can no longer host it), and only on a plan that
        // offers hosts: off Enterprise a type may keep its host but never gain one, and a copy is
        // a new type.
        if (! $type->hostIsCurrent() || ! AppointmentHostService::offered($role)) {
            $copy->host_user_id = null;
        }
        $copy->slug = AppointmentType::uniqueSlug($role, $copy->name);
        $copy->is_active = false;

        // The same laundering, one level subtler, for the advanced settings. Price has a stamp to
        // exclude; advanced scheduling does NOT - the stored value IS its grandfather - so
        // replicate() copies the grandfather itself, and duplicate() never calls fill(), so
        // clampAdvanced() never runs on the copy. A free schedule could pause its lapsed-Pro type
        // (freeing the allowance, since the count is active-only), Clone it, activate the copy and
        // delete the original, for an endless supply of fully configured types.
        //
        // Reset rather than exclude from replicate(): a Pro schedule SHOULD keep its settings when
        // cloning. Reset rather than clampAdvanced(): a brand new model has no original to clamp
        // against, so every field would collapse to its default anyway - this just says so directly.
        if (! (is_demo_role($role) || $role->isPro())) {
            foreach (self::ADVANCED_DEFAULTS as $field => $value) {
                $copy->{$field} = $value;
            }
        }

        $copy->save();

        return redirect(route('role.view_admin', [
            'subdomain' => $role->subdomain,
            'tab' => 'appointments',
            'edit' => $copy->hashedId(),
        ]))->with('message', __('messages.appointments_type_saved'));
    }

    /** GET .../bookings/{saleHash}/reschedule - the picker, in owner reschedule mode. */
    public function showBookingReschedule(Request $request, $subdomain, $saleHash)
    {
        $role = $this->gate($request, $subdomain);
        $sale = $this->resolveOwnedBooking($role, $saleHash);
        $event = $sale->event;
        $type = $event->appointmentType;

        // ownerMode: the owner may move a booking whose type is off, which is what a type
        // switched off by a departing host leaves behind (AppointmentRescheduleGate).
        if ($blocked = $this->rescheduleBlockedReason($event, $sale, $role, ownerMode: true)) {
            return $this->backToBookings($role, $blocked, true);
        }

        $service = app(AppointmentService::class);
        $today = Carbon::now($type->timezone())->format('Y-m-d');
        // ownerMode: min-notice and the booking window are guest-facing limits. An owner moving
        // tomorrow's appointment on a 48-hour-notice type would otherwise see an empty calendar.
        $initial = $service->availableSlots($type, $today, 31, null, true, $event->id, true);
        if (empty($initial['days']) && ! empty($initial['next_available_date'])) {
            $initial = $service->availableSlots($type, $initial['next_available_date'], 31, null, true, $event->id, true);
        }

        $params = ['subdomain' => $role->subdomain, 'saleHash' => $saleHash];

        return view('appointments.book-type', [
            'role' => $role,
            'type' => $type,
            'initialSlots' => $initial,
            'mode' => 'reschedule',
            'ownerMode' => true,
            'sale' => $sale,
            'event' => $event,
            'rescheduleUrl' => route('appointments.booking_reschedule.store', $params, false),
            'rescheduleSlotsUrl' => route('appointments.booking_reschedule_slots', $params, false),
            'backUrl' => route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'appointments', 'view' => 'bookings'], false),
        ]);
    }

    /** GET .../bookings/{saleHash}/reschedule/slots - owner-mode slot JSON. */
    public function bookingRescheduleSlots(Request $request, $subdomain, $saleHash)
    {
        $role = $this->gate($request, $subdomain, json: true);
        $sale = $this->resolveOwnedBooking($role, $saleHash);
        $event = $sale->event;
        $type = $event->appointmentType;

        if ($blocked = $this->rescheduleBlockedReason($event, $sale, $role, ownerMode: true)) {
            return response()->json(['error' => $blocked], 422);
        }

        // See AppointmentController::rescheduleSlots - an array `from` is a TypeError, not a 422.
        $request->validate(['from' => 'nullable|date_format:Y-m-d', 'days' => 'nullable|integer']);

        $from = $request->input('from') ?: Carbon::now($type->timezone())->format('Y-m-d');
        $days = max(1, min(31, (int) $request->input('days', 31)));

        return response()->json(
            app(AppointmentService::class)
                ->availableSlots($type, $from, $days, null, true, $event->id, true)
        );
    }

    /** POST .../bookings/{saleHash}/reschedule - owner moves the booking. Always JSON. */
    public function bookingReschedule(Request $request, $subdomain, $saleHash)
    {
        $role = $this->gate($request, $subdomain, json: true);
        $sale = $this->resolveOwnedBooking($role, $saleHash);
        $event = $sale->event;

        if ($blocked = $this->rescheduleBlockedReason($event, $sale, $role, checkCooldown: false, ownerMode: true)) {
            return response()->json(['error' => $blocked], 422);
        }

        $validated = $request->validate([
            'slot' => ['required', 'string', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/'],
            'from_slot' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/'],
            // Optional note to the guest, and the ability to move without emailing them at all -
            // the same choice the event editor already offers when a time changes.
            'note' => 'nullable|string|max:280',
            'notify' => 'nullable|boolean',
        ]);

        return $this->applyReschedule(
            $sale,
            $event,
            $role,
            $validated['slot'],
            'owner',
            $validated['from_slot'] ?? null,
            null,
            true,
            $request->boolean('notify', true),
            $validated['note'] ?? null
        );
    }

    /**
     * Resolve a booking the acting schedule actually owns.
     *
     * Scoped on creator_role_id, NOT sales.subdomain: that column is a booking-time snapshot and is
     * never rewritten when a schedule is renamed, so a freed subdomain claimed by another schedule
     * would expose the original owner's bookings here.
     */
    protected function resolveOwnedBooking(Role $role, string $saleHash): Sale
    {
        $sale = Sale::with('event.appointmentType')->findOrFail(UrlUtils::decodeId($saleHash));

        if ($sale->is_deleted
            || ! $sale->event?->appointment_type_id
            || (int) $sale->event->creator_role_id !== (int) $role->id) {
            abort(404);
        }

        return $sale;
    }

    protected function backToBookings(Role $role, string $message, bool $isError = false)
    {
        $url = route('role.view_admin', [
            'subdomain' => $role->subdomain, 'tab' => 'appointments', 'view' => 'bookings',
        ]);

        return redirect($url)->with($isError ? 'error' : 'message', $message);
    }

    /** Owner cancels a booking from the Bookings sub-view. */
    public function bookingCancel(Request $request, $subdomain, $saleHash)
    {
        $role = $this->gate($request, $subdomain);
        // Same ownership scoping as the reschedule path - sales.subdomain drifts on rename.
        $sale = $this->resolveOwnedBooking($role, $saleHash);

        // A finished appointment cannot be cancelled (same guard as the guest manage page) -
        // the guest would otherwise get a cancellation email for something that already happened.
        if ($sale->event->getStartDateTime()->isPast()) {
            return redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'appointments']).'?view=bookings')
                ->with('error', __('messages.appointments_cannot_cancel_past'));
        }

        if (! in_array($sale->status, ['cancelled', 'refunded', 'expired'])) {
            $wasPaid = $sale->status === 'paid';
            $wasPaidMoney = $wasPaid && (float) $sale->payment_amount > 0;
            $sale->status = 'cancelled'; // Sale::booted hook cancels the event + frees the slot
            $sale->save();
            if ($wasPaid) {
                AnalyticsEventsDaily::decrementSale($sale->event_id, (float) $sale->payment_amount, $sale->created_at->toDateString());
            }
            app(EmailService::class)->sendAppointmentGuestCancellation($sale);
            if ($wasPaidMoney) {
                // Refund reminder: only for real money, with the paid state captured pre-cancel.
                app(EmailService::class)->sendAppointmentOwnerCancellation($sale, true);
            }
        }

        return redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'appointments']).'?view=bookings')
            ->with('message', __('messages.appointments_cancelled_message'));
    }

    /**
     * Resolve the schedule and require an editor.
     *
     * Editing an existing type is available on every plan. What the plan decides is how many there
     * may be (planLimit()), whether one may carry a PRICE (AppointmentType::canTakePayment()), and
     * whether the advanced scheduling fields may be raised (clampAdvanced()).
     */
    protected function gate(Request $request, $subdomain, bool $json = false): Role
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $request->user() || ! $request->user()->isEditor($subdomain)) {
            abort(403);
        }

        return $role;
    }

    /**
     * Refuse a new appointment type once the schedule's plan allowance is used up.
     *
     * $json is for endpoints the picker calls with fetch(). A plan refusal that aborts with a
     * REDIRECT is thrown verbatim no matter what the client asked for, so fetch() followed it, got
     * HTML, failed to parse, and reported "session expired" instead of the real reason. Page
     * endpoints keep the redirect, which is correct for a normal navigation.
     */
    protected function planLimit(Role $role, bool $json = false): void
    {
        if ((new ScheduleLimits($role))->canCreateAppointmentType()) {
            return;
        }

        $message = __('messages.appointment_type_limit_reached', ['limit' => (new ScheduleLimits($role))->appointmentTypeLimit()]);

        abort($json
            ? response()->json(['error' => $message], 403)
            : redirect()->route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'appointments'])
                ->with('error', $message));
    }

    protected function resolveType(Role $role, string $hash): AppointmentType
    {
        $type = AppointmentType::where('role_id', $role->id)
            ->where('is_deleted', false)
            ->findOrFail(UrlUtils::decodeId($hash));

        return $type;
    }

    protected function validated(Request $request, ?Role $role = null, ?AppointmentType $type = null): array
    {
        // The host is checked before the rest so its message sits beside its own field.
        $hostId = $role ? $this->validatedHost($request, $role, $type) : false;

        $rules = [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'duration_minutes' => 'required|integer|min:5|max:1440',
            'slot_interval_minutes' => 'nullable|integer|min:5|max:1440',
            'buffer_before_minutes' => 'nullable|integer|min:0|max:1440',
            'buffer_after_minutes' => 'nullable|integer|min:0|max:1440',
            'min_notice_hours' => 'nullable|integer|min:0|max:8760',
            'max_advance_days' => 'nullable|integer|min:1|max:730',
            'location_type' => 'required|in:in_person,online,phone',
            'location_address' => 'nullable|string|max:500',
            'location_url' => 'nullable|url:http,https|max:500',
            'location_phone' => 'nullable|string|max:50',
            'price' => 'nullable|numeric|min:0',
            'currency_code' => 'nullable|string|size:3',
            'payment_method' => ['nullable', Rule::in(app(PaymentGatewayManager::class)->appointmentKeys())],
            'weekly_windows' => 'required',
            'date_overrides' => 'nullable',
        ];

        $validated = $request->validate($rules);

        // A paid type needs a currency (the Stripe webhook derives the unit multiplier from it).
        if ((float) ($validated['price'] ?? 0) > 0 && empty($validated['currency_code'])) {
            throw ValidationException::withMessages(['currency_code' => __('messages.appointments_currency_required')]);
        }

        // ...and a gateway that settles it. Payfast takes rand only and PayPal a list of its own, so
        // a type saved on either in another currency would be held back from guests while the types
        // list said only that payments were not set up, about a gateway that is connected. The
        // radios are not filtered by currency instead: a connected PayPal vanishing from the list
        // whenever the currency is INR reads as a broken connection.
        if ((float) ($validated['price'] ?? 0) > 0 && ! empty($validated['payment_method'])) {
            $gateway = app(PaymentGatewayManager::class)->get($validated['payment_method']);
            $currency = strtoupper($validated['currency_code']);

            if ($gateway && ! $gateway->supportsCurrency($currency)) {
                throw ValidationException::withMessages(['payment_method' => __('messages.payment_method_currency_unsupported', [
                    'method' => $gateway->label(null),
                    'currency' => $currency,
                ])]);
            }

            // The gateway's floor too (Payfast will not take under R5, Stripe under 50 cents), which
            // AppointmentType::paymentMethodAvailable() applies at booking time: saved, such a type
            // was held back with the same "not set up" line.
            [$minimum] = $gateway ? $gateway->amountLimits($currency) : [null];
            if ($minimum !== null && (float) $validated['price'] < $minimum) {
                throw ValidationException::withMessages(['price' => __('messages.payment_method_amount_below_minimum', [
                    'method' => $gateway->label(null),
                    'amount' => MoneyUtils::format($minimum, $currency),
                ])]);
            }
        }

        $validated['weekly_windows'] = $this->parseWindows($request->input('weekly_windows'), 'weekly_windows');
        $validated['date_overrides'] = $request->filled('date_overrides')
            ? $this->parseOverrides($request->input('date_overrides'))
            : null;

        // false: the form did not carry the Host select, so the stored host stays as it is.
        if ($hostId !== false) {
            $validated['host_user_id'] = $hostId;
        }

        return $validated;
    }

    /**
     * The host the form chose: a user id, null for none, or false when the form did not carry the
     * select (host_submitted), in which case the stored host is left alone.
     *
     * A host must be an owner or admin of this schedule (AppointmentHostService). Choosing one is
     * Enterprise; a schedule without it may keep the host a type already has, or clear it, and
     * may not name a new one, the same rule clampAdvanced() applies to advanced scheduling.
     */
    protected function validatedHost(Request $request, Role $role, ?AppointmentType $type): int|null|false
    {
        if (! $request->boolean('host_submitted')) {
            return false;
        }

        $raw = $request->input('host_user_id');
        if ($raw === null || $raw === '') {
            return null;
        }

        $hostId = is_string($raw) ? (int) UrlUtils::decodeId($raw) : 0;
        $stored = $type?->host_user_id ? (int) $type->host_user_id : null;

        $allowed = $hostId > 0
            && AppointmentHostService::isEligible((int) $role->id, $hostId)
            && (AppointmentHostService::offered($role) || $hostId === $stored);

        if (! $allowed) {
            throw ValidationException::withMessages(['host_user_id' => __('messages.appointments_host_invalid')]);
        }

        return $hostId;
    }

    /** Decode + validate a weekly-windows structure: keys "0".."6" -> array of {start,end} ranges. */
    protected function parseWindows($input, string $field): array
    {
        $windows = is_string($input) ? json_decode($input, true) : $input;
        if (! is_array($windows)) {
            throw ValidationException::withMessages([$field => __('messages.error')]);
        }

        $clean = [];
        foreach (['0', '1', '2', '3', '4', '5', '6'] as $day) {
            $ranges = $windows[$day] ?? [];
            $clean[$day] = $this->validateRanges(is_array($ranges) ? $ranges : [], $field);
        }

        return $clean;
    }

    protected function parseOverrides($input): array
    {
        $overrides = is_string($input) ? json_decode($input, true) : $input;
        if (! is_array($overrides)) {
            return [];
        }

        $clean = [];
        foreach ($overrides as $date => $ranges) {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
                continue;
            }
            // An empty array is a valid "closed" override.
            $clean[$date] = $this->validateRanges(is_array($ranges) ? $ranges : [], 'date_overrides');
        }

        return $clean;
    }

    /** At most 4 non-overlapping HH:MM ranges with start < end, sorted. */
    protected function validateRanges(array $ranges, string $field): array
    {
        if (count($ranges) > 4) {
            throw ValidationException::withMessages([$field => __('messages.appointments_too_many_ranges')]);
        }

        $clean = [];
        foreach ($ranges as $range) {
            $start = $range['start'] ?? null;
            $end = $range['end'] ?? null;
            if (! $this->isHm($start) || ! $this->isHm($end)) {
                throw ValidationException::withMessages([$field => __('messages.error')]);
            }
            if ($start >= $end) {
                throw ValidationException::withMessages([$field => __('messages.appointments_invalid_range')]);
            }
            $clean[] = ['start' => $start, 'end' => $end];
        }

        usort($clean, fn ($a, $b) => strcmp($a['start'], $b['start']));

        // Reject overlaps.
        for ($i = 1; $i < count($clean); $i++) {
            if ($clean[$i]['start'] < $clean[$i - 1]['end']) {
                throw ValidationException::withMessages([$field => __('messages.appointments_overlapping_ranges')]);
            }
        }

        return $clean;
    }

    protected function isHm($value): bool
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
    }

    /**
     * The value each gated field has when its owner has never touched the setting.
     *
     * Note that max_advance_days is 60, not 0: "unset" is not "zero" for every field, which is the
     * distinction the old emptiness test got wrong.
     */
    private const ADVANCED_DEFAULTS = [
        'buffer_before_minutes' => 0,
        'buffer_after_minutes' => 0,
        'min_notice_hours' => 0,
        'max_advance_days' => 60,
        'requires_approval' => false,
        'date_overrides' => [],
    ];

    /**
     * Clamp one advanced setting to what a schedule without Pro may reach.
     *
     * The rule in one sentence: it may never move the value FURTHER FROM the field's inert default
     * than it already is. Turning a setting down or off is therefore always allowed, turning one up
     * or on never is, and a type that never had the setting is pinned to its default - which IS the
     * gate.
     *
     * Two earlier versions got this wrong, both silently, and both are worth naming because the
     * failure mode is identical: the form still reports the save as successful.
     *
     * 1. Letting a value through only when it was EMPTY made zero the one reachable value. An owner
     *    carrying a 48-hour minimum notice could clear it but could not reduce it to 24.
     * 2. Clamping into the interval [default, stored] fixed that for every field whose default sits
     *    at an extreme, but not for max_advance_days, whose default is 60 rather than 0 and is
     *    therefore the only field a submission can approach from EITHER side. Stored 180, submitted
     *    30: the interval is [60,180], so 30 became 60. An owner shortening their booking window
     *    before going on leave silently got a longer one than they asked for.
     *
     * Hence the distance test rather than an interval: |submitted - default| <= |stored - default|.
     * It is the docblock sentence as code, which is the point - the two previous versions were both
     * paraphrases of it that happened to agree on the common cases.
     */
    private function clampAdvanced(string $field, $submitted, AppointmentType $type)
    {
        $default = self::ADVANCED_DEFAULTS[$field];
        $stored = $type->getOriginal($field);

        if (is_bool($default)) {
            // Between off and what is stored: may be switched off, may not be switched on.
            return (bool) $submitted && (bool) $stored;
        }

        if (is_array($default)) {
            // Between no overrides and the ones already there: days may be dropped, never added. The
            // hours on a day already overridden stay editable - that is not a new capability, and
            // ignoring the edit would be the same silent trap the numeric rule avoids.
            return array_intersect_key((array) $submitted, (array) ($stored ?? []));
        }

        $stored = (int) ($stored ?? $default);
        $submitted = (int) $submitted;

        return abs($submitted - $default) <= abs($stored - $default) ? $submitted : $stored;
    }

    /**
     * Copy the validated form onto the type, refusing to turn on anything the plan does not carry.
     *
     * Advanced scheduling - buffers, minimum notice, the booking window, date overrides and the
     * approval workflow - is a Pro feature. It is gated on the STORED value, the same way
     * SaveEvent gates individual tickets and passes: a free schedule cannot turn one
     * ON, but one that already has it keeps it, it keeps working, and it may always be turned down
     * or off (clampAdvanced()). So a lapsed Pro plan is clamped rather than wiped, and nothing a
     * guest already relies on - a 48-hour notice period, an approval step - silently changes
     * underneath them.
     *
     * The consequence, stated plainly: a free schedule that configured buffers before this shipped
     * keeps them indefinitely. That is the same trade SaveEvent makes, and it is the reason no
     * migration or grandfather column is needed here. Every one of these fields ships with an inert
     * default (0 buffers, 0 notice, a 60-day window, no overrides, approval off), so only owners
     * who deliberately set one are affected at all.
     *
     * Price is NOT handled here: it is gated at booking time by AppointmentType::isBookable(), so a
     * priced type is always stored and simply stops being offered.
     */
    protected function fill(AppointmentType $type, array $data, ?Role $role = null): void
    {
        // is_demo_role() for the same reason appointmentTypeLimit() and canTakePayment() carry it:
        // the demo schedule sits on the free plan on purpose, and an account whose whole job is to
        // show the product working must not be the one account that cannot set a buffer. isPro()
        // already short-circuits true on selfhost, so no hosted check is needed here.
        $advancedAllowed = $role ? (is_demo_role($role) || $role->isPro()) : false;

        // Clamped to the stored value when the plan may not raise it - see clampAdvanced(). On a NEW
        // type getOriginal() is null, so every field collapses to its own default, which is the
        // refusal we want.
        $advanced = function (string $field, $submitted) use ($type, $advancedAllowed) {
            return $advancedAllowed ? $submitted : $this->clampAdvanced($field, $submitted, $type);
        };

        $type->name = $data['name'];
        $type->description = $data['description'] ?? null;
        $type->duration_minutes = (int) $data['duration_minutes'];
        // Only overwrite when the request actually sends it, so a value set by a backup restore or the API
        // is not wiped by a form that omits the field. (The editor does render both this and
        // date_overrides now - an earlier comment here claimed it did not.)
        if (request()->has('slot_interval_minutes')) {
            $type->slot_interval_minutes = ! empty($data['slot_interval_minutes']) ? (int) $data['slot_interval_minutes'] : null;
        }
        $type->buffer_before_minutes = (int) $advanced('buffer_before_minutes', $data['buffer_before_minutes'] ?? 0);
        $type->buffer_after_minutes = (int) $advanced('buffer_after_minutes', $data['buffer_after_minutes'] ?? 0);
        $type->min_notice_hours = (int) $advanced('min_notice_hours', $data['min_notice_hours'] ?? 0);
        $type->max_advance_days = (int) ($advanced('max_advance_days', $data['max_advance_days'] ?? 60) ?: 60);
        $type->weekly_windows = $data['weekly_windows'];
        // Same has-guard as slot_interval_minutes, for the same reason.
        if (request()->has('date_overrides')) {
            $type->date_overrides = $advanced('date_overrides', $data['date_overrides'] ?? null);
        }
        $type->location_type = $data['location_type'];
        $type->location_address = $data['location_address'] ?? null;
        $type->location_url = $data['location_url'] ?? null;
        $type->location_phone = $data['location_phone'] ?? null;
        $type->price = (float) ($data['price'] ?? 0);
        $type->currency_code = ((float) ($data['price'] ?? 0) > 0) ? strtoupper($data['currency_code']) : null;
        $type->payment_method = ((float) ($data['price'] ?? 0) > 0) ? ($data['payment_method'] ?? 'cash') : null;
        $type->requires_approval = (bool) $advanced('requires_approval', request()->boolean('requires_approval'));
        $type->ask_phone = request()->boolean('ask_phone');
        // Requiring a field that is never asked for is meaningless - the booking validation only
        // reads require_phone inside `if ($type->ask_phone)`. Normalise rather than storing the
        // contradiction.
        $type->require_phone = $type->ask_phone && request()->boolean('require_phone');
        $type->is_active = request()->boolean('is_active');

        // Only when the form carried the Host select (validatedHost()). Bookings already made keep
        // the host stamped on them; a new host applies to new bookings only. Choosing again, a
        // person or nobody, is the answer to "host left the team", so the mark goes with it.
        if (array_key_exists('host_user_id', $data)) {
            $type->host_user_id = $data['host_user_id'];
            $type->host_released_at = null;
        }

        // Switched on with a host who has left (the select could not offer them, so this is a
        // save that did not carry it): it stays off until a host is chosen.
        if ($type->is_active && ! $type->hostIsCurrent()) {
            $type->is_active = false;
        }
    }

    protected function back(Role $role, string $message)
    {
        return redirect()->route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'appointments'])
            ->with('message', $message);
    }
}
