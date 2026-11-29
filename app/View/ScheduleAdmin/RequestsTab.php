<?php

namespace App\View\ScheduleAdmin;

use App\Models\Event;
use App\Models\Role;

/**
 * The requests waiting for this schedule's answer, and the appointment bookings among them (the
 * Appointments tab's count). A page view-model of the schedule admin page
 * (RoleController::viewAdmin(), role/show-admin).
 */
final class RequestsTab
{
    public function load(Role $role): array
    {
        // sales + appointmentType are read by the appointment branch of show-admin-requests;
        // creatorRole by the localStartsAt() on each row.
        $requests = Event::with(['roles', 'sales', 'appointmentType', 'creatorRole'])
            ->where(function ($query) use ($role) {
                $query->whereHas('roles', function ($query) use ($role) {
                    $query->where('role_id', $role->id)
                        ->whereNull('is_accepted');
                });
            })
            ->orderBy('created_at', 'desc')
            ->get();

        // Appointment bookings still awaiting a decision. Derived from $requests - which is already
        // loaded with its sales - so the tab badge costs no extra query and cannot disagree with the
        // count on the Bookings > Pending filter.
        //
        // Appointments are available on every plan (the free plan carries one type), so the badge is
        // never suppressed: whatever it counts, the owner can act on.
        $pendingBookingCount = collect($requests)
            ->filter(fn ($event) => $event->appointment_type_id
                && ! $event->is_cancelled
                && $event->sales->contains(fn ($sale) => ! $sale->is_deleted
                    && ! in_array($sale->status, ['cancelled', 'refunded', 'expired'], true)))
            ->count();

        return ['requests' => $requests, 'pendingBookingCount' => $pendingBookingCount];
    }
}
