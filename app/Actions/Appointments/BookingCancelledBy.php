<?php

namespace App\Actions\Appointments;

/** Who ended a booking, which decides who is told (CancelBooking). */
enum BookingCancelledBy
{
    case Guest;
    case Owner;
    /** The owner, turning down a request on the Requests tab. */
    case OwnerDeclining;
}
