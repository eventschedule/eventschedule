<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An event a calendar sync (or the operator) is keeping off the public page, and why. Written
 * only through App\Services\Calendars\CalendarArrival. See the migration (2026_10_18_000001).
 *
 * Larastan's migration reader takes every Schema call in up() in order, so the drop in the catch
 * block that tidies up after a failed create reads as done and the table as gone: its columns
 * are declared here, from the migrated schema.
 *
 * @property int $id
 * @property int $event_id
 * @property int $role_id
 * @property string $reason
 * @property string|null $was_visibility
 * @property bool $was_public
 * @property bool $first_pull
 * @property int|null $held_by
 * @property string|null $decision
 * @property Carbon|null $decided_at
 * @property int|null $decided_by
 * @property string|null $decided_hash
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CalendarImportHold extends Model
{
    protected $guarded = [];

    protected $casts = [
        'first_pull' => 'boolean',
        'was_public' => 'boolean',
        'decided_at' => 'datetime',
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

    /** Still waiting for the owner. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('decided_at');
    }

    public function isOpen(): bool
    {
        return $this->decided_at === null;
    }
}
