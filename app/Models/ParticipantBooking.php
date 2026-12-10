<?php

namespace App\Models;

use App\Services\Schedules\NameMatch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Booking details: one schedule's private record about one of the people on its events. See the
 * migration (2026_11_28_000000) and App\Services\Participants\ParticipantBookings.
 *
 * Nothing here is fillable from a request: every write names its columns, because role_id and
 * participant_id decide whose record it is.
 */
class ParticipantBooking extends Model
{
    protected $guarded = ['id', 'role_id', 'participant_id'];

    protected $casts = [
        'hidden_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (ParticipantBooking $booking) {
            $booking->name_normalized = self::normalizeName($booking->name);
        });
    }

    public static function normalizeName(?string $name): ?string
    {
        $normalized = NameMatch::normalizeForMatch((string) $name);

        return $normalized === '' ? null : mb_substr($normalized, 0, 255);
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<Role, $this> */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'participant_id');
    }

    /** @return HasMany<ParticipantBookingContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(ParticipantBookingContact::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<ParticipantBookingItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ParticipantBookingItem::class)->orderBy('position')->orderBy('id');
    }
}
