<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CarpoolReport extends Model
{
    protected $fillable = [
        'reporter_user_id',
        'reported_user_id',
        'carpool_offer_id',
        'reason',
    ];

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reported(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }

    /** @return BelongsTo<CarpoolOffer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(CarpoolOffer::class, 'carpool_offer_id');
    }
}
