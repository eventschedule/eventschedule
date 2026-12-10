<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * How a schedule's standing calendar syncs treat what they read in. Written only through
 * App\Services\Calendars\CalendarArrival; no row reads as "arrive as drafts". See the migration
 * (2026_10_18_000000) for every column.
 *
 * Larastan's migration reader takes every Schema call in up() in order, so the drop in the catch
 * block that tidies up after a failed create reads as done and the table as gone: its columns
 * are declared here, from the migrated schema.
 *
 * @property int $id
 * @property int $role_id
 * @property bool $google_publishes
 * @property string|null $google_publish_binding
 * @property Carbon|null $google_publish_confirmed_at
 * @property Carbon|null $google_reread_at
 * @property string|null $google_reread_cursor
 * @property array|null $google_last_pull
 * @property array|null $google_first_pull
 * @property string|null $google_stopped_reason
 * @property Carbon|null $google_stopped_at
 * @property string|null $google_stopped_direction
 * @property bool $microsoft_publishes
 * @property string|null $microsoft_publish_binding
 * @property Carbon|null $microsoft_publish_confirmed_at
 * @property Carbon|null $microsoft_reread_at
 * @property string|null $microsoft_reread_cursor
 * @property array|null $microsoft_last_pull
 * @property array|null $microsoft_first_pull
 * @property string|null $microsoft_stopped_reason
 * @property Carbon|null $microsoft_stopped_at
 * @property string|null $microsoft_stopped_direction
 * @property bool $caldav_publishes
 * @property string|null $caldav_publish_binding
 * @property Carbon|null $caldav_publish_confirmed_at
 * @property Carbon|null $caldav_reread_at
 * @property string|null $caldav_reread_cursor
 * @property array|null $caldav_last_pull
 * @property array|null $caldav_first_pull
 * @property string|null $caldav_stopped_reason
 * @property Carbon|null $caldav_stopped_at
 * @property string|null $caldav_stopped_direction
 * @property Carbon|null $taken_off_notified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CalendarSyncSetting extends Model
{
    protected $guarded = [];

    protected $casts = [
        'google_publishes' => 'boolean',
        'microsoft_publishes' => 'boolean',
        'caldav_publishes' => 'boolean',
        'google_publish_confirmed_at' => 'datetime',
        'microsoft_publish_confirmed_at' => 'datetime',
        'caldav_publish_confirmed_at' => 'datetime',
        'google_reread_at' => 'datetime',
        'microsoft_reread_at' => 'datetime',
        'caldav_reread_at' => 'datetime',
        'google_last_pull' => 'array',
        'microsoft_last_pull' => 'array',
        'caldav_last_pull' => 'array',
        'google_first_pull' => 'array',
        'microsoft_first_pull' => 'array',
        'caldav_first_pull' => 'array',
        'google_stopped_at' => 'datetime',
        'microsoft_stopped_at' => 'datetime',
        'caldav_stopped_at' => 'datetime',
        'taken_off_notified_at' => 'datetime',
    ];

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
