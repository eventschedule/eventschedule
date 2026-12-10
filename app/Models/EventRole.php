<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

class EventRole extends Pivot
{
    protected $table = 'event_role';

    public $timestamps = false;

    protected $fillable = [
        'event_id',
        'role_id',
        'is_accepted',
        'is_auto_sourced',
        'group_id',
        'google_event_id',
        'caldav_event_uid',
        'caldav_event_etag',
        'translation_attempts',
        'last_translated_at',
        // When RequestNotifier told the schedule of this request. Fillable so that
        // updateExistingPivot() can clear it: a pivot update goes through fill(), which
        // drops what is not listed here without a word.
        'request_notified_at',
    ];

    protected $casts = [
        'last_translated_at' => 'datetime',
        'is_auto_sourced' => 'boolean',
    ];

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
