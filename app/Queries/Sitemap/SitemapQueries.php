<?php

namespace App\Queries\Sitemap;

use App\Models\BlogPost;
use App\Models\Event;
use App\Models\Role;
use App\Queries\Events\EventConstraints;
use App\Services\Schedules\ScheduleAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The schedules, events and posts a sitemap lists.
 */
final class SitemapQueries
{
    /** Rows hydrated at once while streaming. Bounds peak memory. */
    public const HYDRATE_CHUNK = 250;

    /**
     * Every roles column the event loops read, for the narrowed eager load: getGuestUrlData() and
     * canonicalTarget() (subdomain, type, the verification dates, is_deleted and the pivot),
     * servesOnCustomDomain() (custom_domain_*), ScheduleAccess::isIndexableHost() (user_id, email, phone)
     * and is_unlisted. A column that is read but not selected reads as null instead of raising,
     * so an omission fails silently.
     */
    private const EVENT_ROLE_COLUMNS = 'id,subdomain,type,user_id,email,email_verified_at,phone,phone_verified_at,'
        .'is_deleted,is_unlisted,custom_domain,custom_domain_mode,custom_domain_status';

    /** One instant per request, so the queries of one sitemap agree on what "past" means. */
    public readonly Carbon $now;

    public function __construct()
    {
        $this->now = Carbon::now('UTC');
    }

    /**
     * Every schedule whose pages may be indexed, whether or not it is discoverable.
     *
     * ScheduleAccess::isIndexableHost() in SQL - the rule the page's own robots meta applies - so neither
     * sitemap submits a schedule whose page answers noindex: an unverified one, a deleted one, or
     * demo content (the /examples showcase included, which is caught only by its contact address).
     * In SQL rather than per row: these queries chunk over every schedule, and the demo owner check
     * reads $role->user, which per row would be an N+1.
     *
     * This is the lookup the per-tenant sitemap uses, so it deliberately does NOT apply the
     * discovery rules below: a schedule serving its own host is entitled to a sitemap of that host
     * even when it has opted out of being listed anywhere else.
     */
    public function scheduleQuery()
    {
        return Role::query()
            ->indexableHost()
            ->whereNotNull('roles.subdomain');
    }

    /**
     * The schedules the GLOBAL sitemap advertises.
     *
     * is_unlisted is the owner saying "do not put this in a directory". The page itself stays
     * indexable - unlisted means shared by link, not hidden - but submitting to Google a URL the
     * product keeps out of its own listings is a mixed signal, so discovery is left to the link.
     *
     * And only a schedule with something to show: at least one event it accepted that the events
     * sitemap would consider. 293 of 664 schedules had no listed event at all. Sitemap hygiene
     * only - an empty schedule's page stays indexable, it is just not submitted.
     */
    public function discoverableScheduleQuery()
    {
        return $this->scheduleQuery()
            ->where('roles.is_unlisted', false)
            // Nor a schedule a platform admin hid from discovery, which is also why its events
            // below must pass constrainNotOnHiddenSchedule(): see discoverableEventQuery().
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('discovery_hidden_schedules')
                ->whereColumn('discovery_hidden_schedules.role_id', 'roles.id'))
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('event_role')
                    ->join('events', 'events.id', '=', 'event_role.event_id')
                    ->whereColumn('event_role.role_id', 'roles.id')
                    ->where('event_role.is_accepted', true)
                    ->where('events.is_hidden_from_discovery', false);

                EventConstraints::constrainNotOnHiddenSchedule($q);
                self::publicEventRows($q);
                EventConstraints::constrainSitemapWindow($q, $this->now);
            });
    }

    /**
     * Every event with a public URL that is still in the sitemap window, whether or not it is
     * discoverable. See scheduleQuery() for why the per-tenant sitemap asks for this one with
     * $global false, and EventConstraints::constrainSitemapWindow() for the window.
     */
    public function eventQuery(bool $global = true)
    {
        $query = self::publicEventRows(Event::query());

        EventConstraints::constrainSitemapWindow($query, $this->now);

        // A correlated EXISTS rather than whereHas: this subquery is re-planned on every chunk, and
        // event_role.event_id is already indexed.
        //
        // The role-side predicate has to live INSIDE this subquery so it binds to the same pivot
        // row as is_accepted, the way publicUpcomingEventsQuery() and
        // FederationService::federatableQuery() do it. Without it, an event whose only accepted
        // pivot is an ownerless placeholder schedule qualifies - and RoleGuestController::viewGuest()
        // turns away anything that fails isClaimed(), so the URL we would emit is a 404.
        //
        // The demo exclusion (inside isIndexableHost) binds to the same pivot row for the same
        // reason: an event only qualifies if some NON-demo schedule accepted it. Excluding demo
        // events outright would drop a real schedule's event that a demo curator picked up.
        return $query->whereExists(fn ($q) => $q->select(DB::raw(1))
            ->from('event_role')
            ->join('roles', 'roles.id', '=', 'event_role.role_id')
            ->whereColumn('event_role.event_id', 'events.id')
            ->where('event_role.is_accepted', true)
            ->where(fn ($r) => ScheduleAccess::constrainIndexableHost($r))
            ->when($global, fn ($r) => $r->where('roles.is_unlisted', false)));
    }

    /**
     * The events the GLOBAL sitemap advertises.
     *
     * is_hidden_from_discovery is set on an event that its schedule has pulled out of /browse. The
     * event page stays public and indexable; it just stops being surfaced by us. Submitting it to
     * Google anyway would be us surfacing it, which is the thing the flag turns off. The same goes
     * for every event from a schedule a platform admin hid whole (EventConstraints::constrainFromSchedule()).
     */
    public function discoverableEventQuery()
    {
        return EventConstraints::constrainNotOnHiddenSchedule($this->eventQuery()->where('events.is_hidden_from_discovery', false));
    }

    /**
     * The event columns that make a row public at all. Qualified, so the same filter runs inside
     * discoverableScheduleQuery()'s correlated subquery as on the events query itself.
     */
    private static function publicEventRows($query, string $table = 'events')
    {
        return $query->whereNotNull($table.'.starts_at')
            ->whereNotNull($table.'.slug')
            // An empty slug routes nowhere: route() refuses to build /{subdomain}//{id}, and the
            // exception would end the urlset early.
            ->where($table.'.slug', '<>', '')
            ->where($table.'.is_private', false)
            ->where($table.'.is_draft', false)
            ->where($table.'.is_cancelled', false)
            ->whereNull($table.'.event_password');
    }

    public function blogQuery()
    {
        return BlogPost::query()
            ->select(['id', 'slug', 'published_at', 'updated_at', 'is_published'])
            ->published()
            // A post an admin marked noindex renders `noindex, follow`; listing it here would
            // ask Google to crawl a URL the page itself refuses.
            ->where('noindex', false);
    }

    /**
     * The columns and relations SitemapScope::eventLoc() reads, for the listing loops and for CollapsedEvents,
     * which has to see each row exactly as the listing will: a sibling it judged listable on other
     * data could be refused by the listing, and the group would vanish.
     *
     * EVENT_ROLE_COLUMNS lists what is read from the roles. is_private / is_draft / is_cancelled /
     * event_password are query predicates only and are deliberately never selected; the canonical
     * carries no date, so creatorRole.timezone is not needed either.
     */
    public function withListingColumns($query)
    {
        return $query
            ->select(['id', 'slug', 'starts_at', 'days_of_week', 'creator_role_id', 'updated_at'])
            ->with([
                'roles:'.self::EVENT_ROLE_COLUMNS,
                'creatorRole:id,subdomain,type,user_id,email_verified_at,phone_verified_at',
            ]);
    }

    /** Bound a query to one page's id range. A null bound is open (see SitemapSections::pageRanges()). */
    public function applyRange($query, array $range)
    {
        return $query
            ->when($range['min'] !== null, fn ($q) => $q->where('id', '>=', $range['min']))
            ->when($range['max'] !== null, fn ($q) => $q->where('id', '<=', $range['max']));
    }
}
