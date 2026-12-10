<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person on a schedule's booking details (booking contact, agent, tour manager...). Private to
 * the schedule's owners and admins: a viewer never sees one. Nothing is ever sent to these
 * addresses.
 */
class ParticipantBookingContact extends Model
{
    protected $guarded = ['id', 'participant_booking_id'];

    public const MAX_PER_BOOKING = 20;

    /** @return BelongsTo<ParticipantBooking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(ParticipantBooking::class, 'participant_booking_id');
    }
}
