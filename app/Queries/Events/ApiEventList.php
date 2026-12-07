<?php

namespace App\Queries\Events;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The events GET /api/events answers with: those the caller may edit, on a Pro schedule, under the
 * filters the request names (validated by the door, and each read only when it was sent).
 */
final class ApiEventList
{
    /** @param  array<string, mixed>  $filters  the request's own fields, by name */
    public static function page(User $user, array $filters, int $perPage): LengthAwarePaginator
    {
        // Each row's URL picks a home schedule and asks its plan (EventUrls::getGuestUrlData(),
        // Role::isPro()), so the schedules' subscriptions and the owning schedule come with the page.
        $events = Event::with(['roles.subscriptions', 'creatorRole.subscriptions', 'tickets', 'addons', 'parts', 'faqs'])
            ->whereNull('appointment_type_id') // appointment bookings are not real events
            // What Show answers (User::canEditEvent()). It used to be every event on any schedule
            // the caller is owner or admin of, which listed events a curator only lists, events
            // a schedule turned down and, on hosted, a team schedule's events after it left
            // Enterprise, all of which Show then refused.
            ->editableBy($user);

        // Filter out non-Pro events
        $events->whereHas('roles', function ($q) {
            $q->wherePro();
        });

        // Filter by schedule subdomain
        if (array_key_exists('subdomain', $filters)) {
            $subdomain = $filters['subdomain'];
            $events->whereHas('roles', function ($q) use ($subdomain) {
                $q->where('subdomain', $subdomain);
            });
        }

        // Filter by start date range
        if (array_key_exists('starts_after', $filters)) {
            $events->where('starts_at', '>=', $filters['starts_after'].' 00:00:00');
        }

        if (array_key_exists('starts_before', $filters)) {
            $events->where('starts_at', '<=', $filters['starts_before'].' 23:59:59');
        }

        // Filter by venue
        if (array_key_exists('venue_id', $filters)) {
            $venueId = UrlUtils::decodeId($filters['venue_id']);
            $events->whereHas('roles', function ($q) use ($venueId) {
                $q->where('roles.id', $venueId)->where('roles.type', 'venue');
            });
        }

        // Filter by category
        if (array_key_exists('category_id', $filters)) {
            $events->where('category_id', $filters['category_id']);
        }

        // Filter by name
        if (array_key_exists('name', $filters)) {
            $name = str_replace(['%', '_'], ['\\%', '\\_'], $filters['name']);
            $events->where('name', 'like', '%'.$name.'%');
        }

        // Filter by schedule type
        if (array_key_exists('schedule_type', $filters)) {
            if ($filters['schedule_type'] === 'recurring') {
                $events->whereNotNull('recurring_frequency');
            } else {
                $events->whereNull('recurring_frequency');
            }
        }

        // Filter by tickets enabled
        if (array_key_exists('tickets_enabled', $filters)) {
            $events->where('tickets_enabled', filter_var($filters['tickets_enabled'], FILTER_VALIDATE_BOOLEAN));
        }

        // Filter by RSVP enabled
        if (array_key_exists('rsvp_enabled', $filters)) {
            $events->where('rsvp_enabled', filter_var($filters['rsvp_enabled'], FILTER_VALIDATE_BOOLEAN));
        }

        // Cancelled events are listed beside the rest unless the caller asks for one or the other
        if (filled($filters['is_cancelled'] ?? null)) {
            $events->where('is_cancelled', filter_var($filters['is_cancelled'], FILTER_VALIDATE_BOOLEAN));
        }

        // The event another system knows by this id. The id is unique per OWNING schedule, and
        // `subdomain` above matches every schedule an event is listed on, so on its own it could
        // answer with an event somebody else owns that carries the same id in their numbering
        // (and a sync would then write onto it). The lookup is of events the named schedule
        // owns; without a schedule, of events owned by schedules the caller runs.
        if (filled($filters['external_id'] ?? null)) {
            $events->where('external_id', (string) $filters['external_id'])
                ->whereIn('creator_role_id', array_key_exists('subdomain', $filters)
                    ? Role::where('subdomain', $filters['subdomain'])->select('id')
                    : $user->manageableRoles()->pluck('id'));
        }

        // Filter by sub-schedule (group)
        if (array_key_exists('group_id', $filters)) {
            $groupId = UrlUtils::decodeId($filters['group_id']);
            $events->whereHas('roles', function ($q) use ($groupId) {
                $q->where('event_role.group_id', $groupId);
            });
        }

        return $events->orderBy('starts_at', 'desc')->paginate($perPage);
    }
}
