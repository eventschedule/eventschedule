<?php

namespace App\Support;

use App\Models\AppointmentType;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Services\Appointments\AppointmentService;

/**
 * The single answer to "may this booking be moved, and if not, what do we tell the person?"
 *
 * Its own class rather than a controller method because FOUR surfaces need the same answer and they are
 * not all controllers: the guest secret-link endpoints, the owner AP endpoints, the guest manage page,
 * and the AP Bookings rows. When the rows re-derived their own predicates instead they drifted in both
 * directions at once - offering Reschedule where the POST refuses it, and hiding it where it is allowed.
 *
 * A Blade view can call this without reaching through a controller, which is what the alternative would
 * have required.
 */
class AppointmentRescheduleGate
{
    /**
     * Null when the move is allowed, otherwise the translated message to show.
     *
     * Deliberately NOT expressed in terms of AppointmentController::bookingState(): that is the guest
     * page's wording, which folds several facts into one word (an unpaid booking whose time has gone
     * reads 'passed', one whose payment is on its way 'in_review'), and a state allow-list built on it
     * would let through whichever fact the word happened to hide.
     *
     * There is no plan check here. It used to carry one, plus a $planIsCurrent parameter so a 50-row
     * page did not fan out to a subscription lookup per row. Appointments are now on every plan, so
     * both are gone.
     */
    public static function blockedReason(
        Event $event,
        Sale $sale,
        ?Role $role = null,
        bool $checkCooldown = true,
        bool $ownerMode = false
    ): ?string {
        $role = $role ?: $event->creatorRole;
        $type = $event->appointmentType;

        // The guest is told whom to ask. The schedule's own people are who that is, so they are not.
        $unavailable = fn () => $ownerMode
            ? __('messages.appointments_cannot_move')
            : __('messages.appointments_reschedule_unavailable', ['schedule' => $role->name ?? '']);

        if ($sale->is_deleted || $event->is_cancelled
            || in_array($sale->status, ['cancelled', 'refunded', 'expired'], true)) {
            return $unavailable();
        }

        // An unpaid card hold expires on its CREATION clock (ReleaseTickets keys off sales.created_at),
        // so moving it would hand the guest a slot that silently dies. They pay first. Note cash
        // bookings are 'unpaid' too but never expire, so they are intentionally not caught here.
        if ($sale->status !== 'paid' && AppointmentType::paysOnline($event->payment_method)) {
            return __('messages.appointments_reschedule_blocked_payment');
        }

        // Load-bearing on its own: bookingState() names one fact per booking (a pending booking never
        // reports 'passed', nor does one whose payment is on its way).
        if ($event->getStartDateTime()->isPast()) {
            return $unavailable();
        }

        // A move commits a NEW slot, so it obeys the same rules as making one: the type has to still
        // exist and be active. Pointedly NOT the full isBookable() check - that also requires
        // paymentMethodAvailable(), which would freeze an already-paid booking the moment the owner
        // disconnected Stripe.
        //
        // Except for the schedule's own people ($ownerMode): a type switched off because its host
        // left the team (AppointmentHostService::releaseHost()) still has bookings somebody has
        // to move, and the owner is sent to the Bookings list to do exactly that.
        if (! $type || $type->is_deleted || (! $type->is_active && ! $ownerMode)) {
            return $unavailable();
        }

        // No plan gate. The paid-booking gate (AppointmentType::canTakePayment(), reached through
        // isBookable()) decides whether a NEW booking may be taken, not what may be done with one
        // already taken. Refusing a move here would strand a guest with a booking they could only
        // cancel.

        // Report the cooldown so the manage page does not offer a Reschedule button, and the picker does
        // not render a whole calendar, for a move the write path will refuse. Null until a real move
        // happens, so this never fires on a freshly-made booking.
        //
        // Skipped on the POST paths ($checkCooldown false): reschedule() enforces it authoritatively
        // inside the row lock AND knows the one legitimate exemption - a duplicate delivery whose target
        // is already the live start, which must report success rather than a spurious conflict.
        if ($checkCooldown && $event->rescheduled_at
            && $event->rescheduled_at->diffInMinutes(now()) < AppointmentService::RESCHEDULE_COOLDOWN_MINUTES) {
            return __('messages.appointments_reschedule_too_soon');
        }

        return null;
    }
}
