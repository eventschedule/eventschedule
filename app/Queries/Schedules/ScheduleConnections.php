<?php

namespace App\Queries\Schedules;

use App\Models\Role;
use Illuminate\Support\Collection;

/**
 * The schedules of a type that share at least one event with a schedule (the venues a curator has
 * listed events at, say), pending and unaccepted links included, as the AI venue matching reads them.
 * Moved verbatim from App\Models\Role (REFACTOR_PLAN.md P-B); the model keeps a one-line delegate.
 */
final class ScheduleConnections
{
    public function __construct(private Role $role) {}

    /**
     * IDs of non-deleted roles of the given type that share at least one event with
     * this schedule (e.g. venues this curator has hosted events at). Includes roles
     * connected via pending/unaccepted events, matching the AI venue-matching tiers.
     */
    public function connectedRoleIds(string $type): Collection
    {
        return \DB::table('event_role as er1')
            ->join('event_role as er2', 'er1.event_id', '=', 'er2.event_id')
            ->join('roles', 'er2.role_id', '=', 'roles.id')
            ->where('er1.role_id', $this->role->id)
            ->where('roles.type', $type)
            ->where('roles.is_deleted', false)
            ->distinct()
            ->pluck('roles.id');
    }
}
