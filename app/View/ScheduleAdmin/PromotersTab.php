<?php

namespace App\View\ScheduleAdmin;

use App\Models\PromoterLink;
use App\Models\Role;
use App\Services\Ticketing\PromoterLinks;

/**
 * The Promoters tab: the links, what each brought in, and the events a link may point at. A page
 * view-model of the schedule admin page (RoleAdminController::viewAdmin(), role/show-admin).
 */
final class PromotersTab
{
    public function load(Role $role, $tab): array
    {
        // The Promoters tab: the schedule's links, what each brought in, and the events a link may
        // point at (its own coming events with tickets or registration: a link to an event it only lists would earn
        // nothing, EventSelling::ticketingRole()). Built on that tab alone.
        $promoters = null;
        if ($tab === 'promoters') {
            $promoterLinks = PromoterLink::where('role_id', $role->id)
                ->orderByRaw('archived_at IS NOT NULL')->orderBy('name')->get();
            $promoters = [
                'links' => $promoterLinks,
                'stats' => PromoterLinks::stats($role, $promoterLinks),
                'events' => $role->ownEvents()
                    ->with(['roles', 'creatorRole'])
                    ->where(fn ($query) => $query->where('events.tickets_enabled', true)->orWhere('events.rsvp_enabled', true))
                    // A link a visitor can open: never a draft, nor a cancelled event.
                    ->where('events.is_draft', false)
                    ->where('events.is_cancelled', false)
                    ->where(fn ($query) => $query->where('events.starts_at', '>=', now()->subDay())->orWhereNotNull('events.days_of_week'))
                    ->orderBy('events.starts_at')
                    ->limit(50)
                    ->get(),
            ];
        }

        return ['promoters' => $promoters];
    }
}
