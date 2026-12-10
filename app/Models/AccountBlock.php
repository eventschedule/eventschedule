<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A blocked account: who blocked it, the operator's note and the schedules the block took down.
 * Written and removed only by App\Services\Accounts\AccountBlockService. See the migration.
 */
class AccountBlock extends Model
{
    protected $guarded = [];

    protected $casts = [
        'role_ids' => 'array',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by');
    }

    /** @return HasMany<BlocklistEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(BlocklistEntry::class);
    }
}
