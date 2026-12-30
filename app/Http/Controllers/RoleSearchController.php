<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Role;
use App\Utils\PhoneUtils;
use App\Utils\UrlUtils;
use App\View\Events\EventCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Looking schedules and a schedule's events up: by email or phone, by name, and a schedule's
 * events by text. Moved verbatim out of RoleController (docs/REFACTOR_PLAN.md, S2.6).
 */
class RoleSearchController extends Controller
{
    use Traits\ReadsUnlockedEvents;

    public function search(Request $request)
    {
        $type = $request->type;
        $search = $request->input('search');

        if (! is_string($search) || trim($search) === '') {
            return response()->json([]);
        }

        $normalizedPhone = PhoneUtils::normalize($search);

        $roles = Role::whereIn('type', $type == 'venue' ? ['venue'] : ['talent'])
            ->where('is_deleted', false)
            ->where(function ($query) use ($search, $normalizedPhone) {
                $query->where('email', '=', $search)
                    ->orWhere('phone', '=', $normalizedPhone ?: $search);
                // ->orWhere('name', 'like', "%{$search}%");
            })
            ->get([
                'id',
                'subdomain',
                'name',
                'address1',
                'address2',
                'city',
                'state',
                'postal_code',
                'email',
                'phone',
                'user_id',
                'profile_image_url',
                'country_code',
                'youtube_links',
            ]);

        $roles = $roles->map(function ($role) {
            return $role->toData();
        });

        $roles = array_values($roles->toArray());

        return response()->json($roles);
    }

    public function searchSubdomains(Request $request): JsonResponse
    {
        $q = trim($request->get('q', ''));
        $exclude = array_filter((array) $request->get('exclude', []));

        if (strlen($q) < 2) {
            return response()->json([]);
        }

        // A name typed by the user is a LIKE pattern until these are escaped, so "50%" would
        // otherwise match everything. Mirrors App\View\Admin\SchedulesPage::listQuery().
        $q = str_replace(['%', '_'], ['\\%', '\\_'], $q);

        // Callers that pick from a list the page can also render must say which list, or the
        // dropdown offers schedules that filter to nothing (see admin/schedules).
        $types = array_filter(array_map('trim', explode(',', (string) $request->get('types', ''))));

        $roles = Role::where(function ($query) use ($q) {
            $query->where('subdomain', 'like', "{$q}%")
                ->orWhere('name', 'like', "%{$q}%");
        })
            // Deleted schedules are excluded unless an ADMIN asks for them specifically, because
            // most callers here are owner-facing pickers (the approve list, curator sources, the
            // merge targets) that must never be offered one.
            //
            // deleted_only, not include_deleted: the table on /admin/schedules has exactly two
            // states - everything live, or `status=deleted` showing deleted ONLY - so a flag that
            // merely ADDED deleted rows would make the dropdown a superset of the table under the
            // Deleted view, offering live schedules that then filter to nothing. Mirroring the two
            // states keeps "the picker offers exactly what the table can return" true either way.
            //
            // The isAdmin() gate is load-bearing, unlike the ungated admin_listable below: that
            // one only ever NARROWS the result, while this one changes which rows are visible at
            // all, and this endpoint is reachable by any signed-in user with no throttle.
            ->where('is_deleted', $request->boolean('deleted_only') && auth()->user()?->isAdmin())
            ->when(! empty($exclude), fn ($query) => $query->whereNotIn('subdomain', $exclude))
            ->when(! empty($types), fn ($query) => $query->whereIn('type', $types))
            ->when($request->boolean('claimed'), fn ($query) => $query->claimed())
            ->when($request->boolean('admin_listable'), fn ($query) => match ($request->input('owner')) {
                'unclaimed' => $query->adminListableUnclaimed(),
                'any' => $query->adminListableAny(),
                default => $query->adminListable(),
            })
            ->limit(10)
            ->get(['subdomain', 'name', 'city']);

        return response()->json($roles->map(fn ($role) => [
            'subdomain' => $role->subdomain,
            'name' => $role->name,
            'city' => $role->city,
        ]));
    }

    public function searchEvents(Request $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();
        $search = $request->get('q', '');
        $groupSlug = $request->get('group', '');

        if (empty($search)) {
            return response()->json([]);
        }

        $user = auth()->user();
        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());

        // Any signed-in account may search any schedule here, and the query matches on the
        // description. A password-protected event's description is blanked in the response, but a
        // match still names the event, so searching word by word would read the description back.
        // Its own people can open it anyway; everybody else never matches it at all.
        $hidePasswordEvents = fn ($query) => $query->when(! $isMemberOrAdmin, fn ($q) => $q->notPasswordProtected());

        // Get the group ID if a group slug is provided
        $groupId = null;
        if (! empty($groupSlug)) {
            $group = $role->groups()->where('slug', $groupSlug)->first();
            $groupId = $group ? $group->id : null;
        }

        // First, let's try a very basic search to see if we can get any events at all
        if ($role->isCurator()) {
            // For curators, get events they're associated with
            $events = Event::with(['roles', 'creatorRole'])
                ->whereIn('id', function ($query) use ($role) {
                    $query->select('event_id')
                        ->from('event_role')
                        ->where('role_id', $role->id)
                        ->where('is_accepted', true);
                })
                ->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                })
                ->tap($hidePasswordEvents)
                ->when($groupId, function ($query) use ($groupId) {
                    $query->whereIn('id', function ($subQuery) use ($groupId) {
                        $subQuery->select('event_id')
                            ->from('event_role')
                            ->where('group_id', $groupId);
                    });
                })
                ->orderBy('starts_at')
                ->limit(10)
                ->get();
        } else {
            // For venues/talents
            $baseQuery = Event::with(['roles', 'creatorRole']);

            $baseQuery->whereHas('roles', function ($query) use ($role) {
                $query->where('role_id', $role->id)
                    ->where('is_accepted', true);
            });

            $events = $baseQuery
                ->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                })
                ->tap($hidePasswordEvents)
                ->when($groupId, function ($query) use ($groupId) {
                    $query->whereIn('id', function ($subQuery) use ($groupId) {
                        $subQuery->select('event_id')
                            ->from('event_role')
                            ->where('group_id', $groupId);
                    });
                })
                ->orderBy('starts_at')
                ->limit(10)
                ->get();
        }

        // Filter draft and private events for non-members
        if (! $isMemberOrAdmin) {
            $unlockedEventIds = $this->getUnlockedEventIds();
            $events = $events->filter(fn ($e) => ! $e->is_draft && (! $e->is_private || in_array($e->id, $unlockedEventIds)));
        }

        // Format events for frontend
        $eventsData = $events->map(function ($event) use ($subdomain, $role) {
            $groupId = $event->getGroupIdForSubdomain($role->subdomain);

            $data = [
                'id' => $event->id,
                'name' => $event->translatedName(),
                'description' => $event->translatedDescription(),
                'venue_name' => $event->getVenueDisplayName(),
                'local_starts_at' => $event->localStartsAt(),
                'image_url' => $event->getImageUrl(),
                'guest_url' => $event->getGuestUrl($subdomain, ''),
                'group_id' => $groupId ? UrlUtils::encodeId($groupId) : null,
                'category_id' => $event->category_id,
                'category_name' => (new EventCategory($event))->resolveCategoryName(),
                'category_color' => (new EventCategory($event))->resolveCategoryColor(),
            ];

            // Strip sensitive fields from password-protected events
            if ($event->isPasswordProtected()) {
                $data['description'] = null;
                $data['venue_name'] = null;
                $data['image_url'] = null;
            }

            return $data;
        });

        return response()->json($eventsData);
    }
}
