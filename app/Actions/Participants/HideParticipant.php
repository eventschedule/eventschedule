<?php

namespace App\Actions\Participants;

use App\Models\ParticipantBooking;
use App\Models\Role;
use App\Services\Participants\ParticipantBookings;

/** Takes somebody off the Participants list, or puts them back. Their details and events stay. */
final class HideParticipant
{
    /** Hiding someone with no booking details makes the row that remembers it. */
    public function handle(Role $schedule, ?Role $participant, ?ParticipantBooking $booking, bool $hidden): ParticipantBooking
    {
        $booking ??= ParticipantBookings::forParticipant($schedule, $participant);
        $booking->hidden_at = $hidden ? now() : null;
        $booking->save();

        return $booking;
    }
}
