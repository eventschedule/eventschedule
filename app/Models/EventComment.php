<?php

namespace App\Models;

use App\Traits\HasFanSubmitter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventComment extends Model
{
    use HasFanSubmitter;

    protected $fillable = [
        'event_id',
        'event_part_id',
        'event_date',
        'user_id',
        'guest_name',
        'guest_email',
        'comment',
        'is_approved',
    ];

    protected $casts = [
        'is_approved' => 'boolean',
    ];

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<EventPart, $this> */
    public function eventPart(): BelongsTo
    {
        return $this->belongsTo(EventPart::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function fanContentType(): string
    {
        return 'comment';
    }

    protected function fanContentApiFields(): array
    {
        return [
            'comment' => $this->comment,
        ];
    }
}
