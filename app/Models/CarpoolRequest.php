<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CarpoolRequest extends Model
{
    protected $fillable = [
        'carpool_offer_id',
        'user_id',
        'message',
        'status',
        'reminder_sent_at',
    ];

    protected $casts = [
        'reminder_sent_at' => 'datetime',
    ];

    /** @return BelongsTo<CarpoolOffer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(CarpoolOffer::class, 'carpool_offer_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
