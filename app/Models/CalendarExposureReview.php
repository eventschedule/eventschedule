<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What the operator did about a schedule /admin/private-calendars listed. See the migration
 * (2026_10_18_000003).
 *
 * Larastan's migration reader takes every Schema call in up() in order, so the drop in the catch
 * block that tidies up after a failed create reads as done and the table as gone: its columns
 * are declared here, from the migrated schema.
 *
 * @property int $id
 * @property int $role_id
 * @property Carbon|null $reviewed_at
 * @property int|null $reviewed_by
 * @property Carbon|null $hidden_at
 * @property int|null $hidden_by
 * @property int $hidden_count
 * @property int $kept_count
 * @property int $venue_count
 * @property Carbon|null $paused_at
 * @property int|null $paused_by
 * @property Carbon|null $emailed_at
 * @property int|null $emailed_by
 * @property array|null $emailed_kinds
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CalendarExposureReview extends Model
{
    protected $guarded = [];

    protected $casts = [
        'reviewed_at' => 'datetime',
        'hidden_at' => 'datetime',
        'paused_at' => 'datetime',
        'emailed_at' => 'datetime',
        'emailed_kinds' => 'array',
    ];

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function hider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hidden_by');
    }

    /** @return BelongsTo<User, $this> */
    public function pauser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paused_by');
    }

    /** @return BelongsTo<User, $this> */
    public function emailer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'emailed_by');
    }
}
