<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An event a calendar import published that looks like somebody's private calendar. Written only
 * by App\Services\Calendars\CalendarExposureWatch. See the migration (2026_10_18_000002).
 *
 * Larastan's migration reader takes every Schema call in up() in order, so the drop in the catch
 * block that tidies up after a failed create reads as done and the table as gone: its columns
 * are declared here, from the migrated schema.
 *
 * @property int $id
 * @property int $event_id
 * @property int $role_id
 * @property array $kinds
 * @property string $text_hash
 * @property Carbon $matched_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CalendarExposure extends Model
{
    protected $guarded = [];

    protected $casts = [
        'kinds' => 'array',
        'matched_at' => 'datetime',
    ];

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
