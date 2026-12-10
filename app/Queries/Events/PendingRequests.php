<?php

namespace App\Queries\Events;

use App\Models\Event;
use App\Models\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * A request waiting for a schedule's answer: its row in event_role has no is_accepted yet
 * (docs/REFACTOR_PLAN.md A6). The Requests tab lists the events, Accept all answers them, the
 * request mail counts them, and the dashboard and the request mail count or stamp the rows.
 *
 * Only what the four have in common is here. What each adds (its eager loads and order, the
 * schedules it counts across, the rows the mail has not told yet) stays with its caller.
 */
final class PendingRequests
{
    /**
     * The events with a request waiting on $role.
     *
     * @return Builder<Event>
     */
    public static function events(Role $role): Builder
    {
        return Event::whereHas('roles', function ($query) use ($role) {
            $query->where('event_role.role_id', $role->id)
                ->whereNull('event_role.is_accepted');
        });
    }

    /** The waiting event_role rows themselves, of every schedule: the caller says whose. */
    public static function rows(): QueryBuilder
    {
        return DB::table('event_role')->whereNull('is_accepted');
    }
}
