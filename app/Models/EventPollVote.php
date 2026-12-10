<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventPollVote extends Model
{
    protected $fillable = [
        'event_poll_id',
        'user_id',
        'option_index',
        'event_date',
    ];

    public function poll(): BelongsTo
    {
        return $this->belongsTo(EventPoll::class, 'event_poll_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
