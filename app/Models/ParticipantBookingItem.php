<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file, a link or a photo on a schedule's booking details. Files and photos live on the private
 * disk (App\Services\Participants\ParticipantFiles) and are served only through
 * ParticipantBookingController::item(), to the people who may see this one.
 */
class ParticipantBookingItem extends Model
{
    public const KIND_FILE = 'file';

    public const KIND_LINK = 'link';

    public const KIND_PHOTO = 'photo';

    /** Files and links together, a booking at most. Merges may go past it; uploads may not. */
    public const MAX_FILES_AND_LINKS = 20;

    public const MAX_PHOTOS = 12;

    protected $guarded = ['id', 'participant_booking_id'];

    protected $casts = [
        'viewers_can_see' => 'boolean',
        'size' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
    ];

    /** @return BelongsTo<ParticipantBooking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(ParticipantBooking::class, 'participant_booking_id');
    }

    public function isFile(): bool
    {
        return $this->kind === self::KIND_FILE;
    }

    public function isLink(): bool
    {
        return $this->kind === self::KIND_LINK;
    }

    public function isPhoto(): bool
    {
        return $this->kind === self::KIND_PHOTO;
    }

    /** Whether a viewer (not an owner or admin) may see this item. Photos always. */
    public function visibleToViewers(): bool
    {
        return $this->isPhoto() || $this->viewers_can_see;
    }
}
