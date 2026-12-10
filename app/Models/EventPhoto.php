<?php

namespace App\Models;

use App\Services\Storage\StoredFiles;
use App\Traits\HasFanSubmitter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventPhoto extends Model
{
    use HasFanSubmitter;

    protected $fillable = [
        'event_id',
        'event_part_id',
        'event_date',
        'user_id',
        'guest_name',
        'guest_email',
        'photo_url',
        'is_approved',
    ];

    protected $casts = [
        'is_approved' => 'boolean',
    ];

    protected static function booted()
    {
        static::deleting(function (EventPhoto $photo) {
            StoredFiles::delete($photo->getAttributes()['photo_url']);
        });
    }

    public function getPhotoUrlAttribute($value)
    {
        if (! $value) {
            return '';
        }

        return StoredFiles::url($value);
    }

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
        return 'photo';
    }

    protected function fanContentApiFields(): array
    {
        return [
            'photo_url' => $this->photo_url,
        ];
    }
}
