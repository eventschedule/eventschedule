<?php

namespace App\Models;

use App\Traits\HasFanSubmitter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventVideo extends Model
{
    use HasFanSubmitter;

    protected $fillable = [
        'event_id',
        'event_part_id',
        'event_date',
        'user_id',
        'guest_name',
        'guest_email',
        'youtube_url',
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
        return 'video';
    }

    protected function fanContentApiFields(): array
    {
        return [
            'youtube_url' => $this->youtube_url,
            'embed_url' => \App\Services\Links\YouTubeLinks::getYouTubeEmbed($this->youtube_url),
        ];
    }
}
