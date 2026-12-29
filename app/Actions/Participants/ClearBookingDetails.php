<?php

namespace App\Actions\Participants;

use App\Models\ParticipantBooking;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Participants\ParticipantBookings;

/** Throws a schedule's booking details about somebody away, with their contacts and their files. */
final class ClearBookingDetails
{
    public function handle(Role $schedule, ParticipantBooking $booking, int $byUserId): void
    {
        ParticipantBookings::forget($booking);

        AuditService::log(AuditService::PARTICIPANT_BOOKING_CLEAR, $byUserId, 'Role', $schedule->id, null, null, $booking->name);
    }
}
