<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A schedule's Aurora background: its palette, arrangement and motion. One row per schedule that
 * has saved one; no row reads as Aurora from the accent (Role::auroraSetting() has a default).
 * See App\Services\GuestPages\Aurora, and the migration (2026_10_22_000001) for why this is not on `roles`.
 *
 * Larastan's migration reader takes every Schema call in up() in order, so the drop in the catch
 * block that tidies up after a failed create reads as done and the table as gone: its columns
 * are declared here, from the migrated schema.
 *
 * @property int $id
 * @property int $role_id
 * @property string $palette
 * @property string|null $colors
 * @property int|null $seed
 * @property bool $motion
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AuroraSetting extends Model
{
    protected $guarded = [];

    protected $casts = [
        'seed' => 'integer',
        'motion' => 'boolean',
    ];

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
