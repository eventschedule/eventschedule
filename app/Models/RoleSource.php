<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A talent/venue schedule whose events a curator pulls in automatically.
 *
 * The rows this produces on event_role are marked is_auto_sourced so they can be
 * removed again without touching anything the curator added by hand. See
 * App\Services\Schedules\CuratorSourceService.
 */
class RoleSource extends Model
{
    protected $fillable = [
        'role_id',
        'source_role_id',
        'group_id',
    ];

    /**
     * The curator.
     *
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * The talent/venue being followed.
     *
     * @return BelongsTo<Role, $this>
     */
    public function sourceRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'source_role_id');
    }

    /**
     * Optional sub-schedule on the curator to file this source's events under.
     *
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
