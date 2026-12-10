<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CarpoolOffer extends Model
{
    protected $fillable = [
        'event_id',
        'user_id',
        'role_id',
        'event_date',
        'direction',
        'city',
        'departure_time',
        'meeting_point',
        'total_spots',
        'note',
        'status',
    ];

    protected $casts = [
        'event_date' => 'date',
        'total_spots' => 'integer',
    ];

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return HasMany<CarpoolRequest, $this> */
    public function requests(): HasMany
    {
        return $this->hasMany(CarpoolRequest::class);
    }

    /** @return HasMany<CarpoolRequest, $this> */
    public function approvedRequests(): HasMany
    {
        return $this->hasMany(CarpoolRequest::class)->where('status', 'approved');
    }

    /** @return HasMany<CarpoolRequest, $this> */
    public function pendingRequests(): HasMany
    {
        return $this->hasMany(CarpoolRequest::class)->where('status', 'pending');
    }

    /** @return HasMany<CarpoolReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(CarpoolReview::class);
    }

    /** @return HasMany<CarpoolReport, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(CarpoolReport::class);
    }

    public function availableSpots()
    {
        return max(0, $this->total_spots - $this->approvedRequests->count());
    }

    public function isFull()
    {
        return $this->availableSpots() <= 0;
    }

    public function directionLabel()
    {
        return match ($this->direction) {
            'to_event' => __('messages.carpool_to_event'),
            'from_event' => __('messages.carpool_from_event'),
            'round_trip' => __('messages.carpool_round_trip'),
            default => $this->direction,
        };
    }
}
