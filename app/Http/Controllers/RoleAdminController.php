<?php

namespace App\Http\Controllers;

use App\Models\AppointmentType;
use App\Models\AuditLog;
use App\Models\DismissedTimezoneWarning;
use App\Models\Event;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\Sale;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Appointments\AppointmentHostService;
use App\Services\Events\EventCalendarSync;
use App\Services\Events\LinkRights;
use App\Services\Events\Occurrences;
use App\Services\Schedules\ScheduleAdminTabs;
use App\Support\CurrentSetupGuide;
use App\Utils\DateUtils;
use App\Utils\UrlUtils;
use App\View\ScheduleAdmin\AudienceSummary;
use App\View\ScheduleAdmin\CalendarTab;
use App\View\ScheduleAdmin\FederationPrompts;
use App\View\ScheduleAdmin\FeedsTab;
use App\View\ScheduleAdmin\FollowersTab;
use App\View\ScheduleAdmin\ImportOffer;
use App\View\ScheduleAdmin\ParticipantsTab;
use App\View\ScheduleAdmin\PromotersTab;
use App\View\ScheduleAdmin\RequestsTab;
use App\View\ScheduleAdmin\SeatingTab;
use App\View\ScheduleAdmin\TeamTab;
use App\View\ScheduleAdmin\TransferPanel;
use App\View\ScheduleAdmin\VendorMapCount;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A schedule's admin pages (the tabs), its audit log, a member's availability and the curator's
 * timezone notice. Moved verbatim out of RoleController (docs/REFACTOR_PLAN.md, S2.6).
 */
class RoleAdminController extends Controller
{
    use Traits\FindsDuplicateSchedules;

    /**
     * Upcoming, accepted events on this schedule whose effective timezone differs from the
     * schedule's timezone (so they may publish at the wrong time in graphics/emails). Returns an
     * empty collection when the warning has been dismissed for the current off-timezone set
     * (passing $userId), or pass no $userId to get the raw set regardless of dismissal.
     */
    private function offTimezoneEvents(Role $schedule, ?int $userId = null): Collection
    {
        if (! $schedule->timezone) {
            return collect();
        }

        // The schedule's OWN events. Every accepted link used to count, so a curator relabelled
        // the timezone of events it only lists, moving their real start for their own schedules.
        $eventIds = $schedule->ownEvents()->wherePivot('is_accepted', true)->pluck('events.id');

        if ($eventIds->isEmpty()) {
            return collect();
        }

        $events = Event::whereIn('id', $eventIds)
            ->upcomingOrOngoing()
            ->where('is_private', false)
            ->where('is_draft', false)
            ->whereNull('event_password')
            ->with('user:id,timezone')
            ->get(['id', 'name', 'starts_at', 'timezone', 'user_id'])
            ->filter(fn (Event $event) => (new Occurrences($event))->isOffTimezoneFor($schedule))
            ->values();

        if ($userId && $events->isNotEmpty()) {
            $hash = DismissedTimezoneWarning::hashForEventIds($events->pluck('id')->all());
            $dismissed = DismissedTimezoneWarning::where('user_id', $userId)
                ->where('role_id', $schedule->id)
                ->where('events_hash', $hash)
                ->exists();

            if ($dismissed) {
                return collect();
            }
        }

        return $events;
    }

    public function dismissTimezoneWarning(Request $request, $subdomain)
    {
        if (is_demo_mode()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
                ->with('error', __('messages.demo_mode_restriction'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain) || ! $role->isCurator()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
                ->with('error', __('messages.not_authorized'));
        }

        // Recompute the current off-timezone set server-side and dismiss exactly that set, so the
        // banner re-appears if a new off-timezone event later changes the set (and hash).
        $events = $this->offTimezoneEvents($role);

        if ($events->isNotEmpty()) {
            DismissedTimezoneWarning::firstOrCreate([
                'user_id' => auth()->user()->id,
                'role_id' => $role->id,
                'events_hash' => DismissedTimezoneWarning::hashForEventIds($events->pluck('id')->all()),
            ]);
        }

        return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']);
    }

    public function fixEventsTimezone(Request $request, $subdomain)
    {
        if (is_demo_mode()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
                ->with('error', __('messages.demo_mode_restriction'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain) || ! $role->isCurator()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
                ->with('error', __('messages.not_authorized'));
        }

        $events = $this->offTimezoneEvents($role);

        // Nothing left to fix (a double submit, or another editor got here first). The banner is
        // already gone, so say nothing rather than report a failure.
        if ($events->isEmpty()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']);
        }

        // The button always fixes the events onto the schedule's own timezone. Require the posted
        // value to still match it, so a schedule-timezone change since the banner rendered can't
        // relabel every event to a zone the curator never saw in the confirmation dialog.
        if (! $role->timezone || $request->input('timezone') !== $role->timezone) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']);
        }

        // Re-fetch full rows: offTimezoneEvents() selects only a few columns, and saving a partially
        // loaded event would let the saving hook re-derive the *_html columns from unloaded (null)
        // source columns and wipe them.
        $events = Event::whereIn('id', $events->pluck('id'))->get();

        foreach ($events as $event) {
            // Relabel only: keep the wall-clock starts_at and change the timezone it was captured in,
            // so 20:00 America/New_York becomes 20:00 Asia/Jerusalem (the event was really in the
            // schedule's timezone; only its label was wrong).
            $event->timezone = $role->timezone;
            $event->save();

            // The relabel moves the event's absolute instant, so push it to any external calendars the
            // event's roles sync to (both no-op when nothing is synced).
            (new EventCalendarSync($event))->syncToGoogleCalendar('update');
            (new EventCalendarSync($event))->syncToMicrosoftCalendar('update');
            (new EventCalendarSync($event))->syncToCalDAV('update');

            AuditService::log(AuditService::EVENT_UPDATE, auth()->id(), 'Event', $event->id, null, null, $event->name);
        }

        return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
            ->with('message', __('messages.timezone_updated'));
    }

    public function auditLog(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'category' => 'nullable|string',
            'search' => 'nullable|string|max:200',
        ]);

        $sortBy = $request->input('sort_by', 'created_at');
        $sortDir = strtolower($request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        if (! in_array($sortBy, ['created_at', 'action', 'metadata', 'user_id'])) {
            $sortBy = 'created_at';
        }

        // The events whose history (and buyers) this schedule may read, the Sales page's rule
        // (Event::scopeManagedThrough()): its own events, and somebody else's only once a venue
        // or talent schedule ACCEPTED it, by a link that gives rights. Never every link: a curator that merely lists an event,
        // or a schedule that declined one, is not handed its buyers.
        $eventIds = $role->ownEvents()->pluck('events.id');
        if (! $role->isCurator()) {
            $eventIds = $eventIds
                ->merge($role->events()->wherePivot('is_accepted', true)->tap(fn ($links) => LinkRights::constrain($links))->pluck('events.id'))
                ->unique()
                ->values();
        }

        $query = AuditLog::with('user')
            ->where(function ($q) use ($eventIds, $role) {
                // Schedule and subscription entries for this role
                $q->where(function ($sq) use ($role) {
                    $sq->where(function ($pq) {
                        $pq->where('action', 'like', 'schedule.%')
                            ->orWhere('action', 'like', 'subscription.%');
                    })
                        ->where('model_type', 'Role')
                        ->where('model_id', $role->id);
                });

                // Boost entries for this role's campaigns
                $q->orWhere(function ($sq) use ($role) {
                    $sq->where('action', 'like', 'boost.%')
                        ->where('metadata', 'like', '%role_id:'.$role->id);
                });

                if ($eventIds->isNotEmpty()) {
                    // Event entries for this schedule's events
                    $q->orWhere(function ($sq) use ($eventIds) {
                        $sq->where('action', 'like', 'event.%')
                            ->where('model_type', 'Event')
                            ->whereIn('model_id', $eventIds);
                    });

                    // Sale entries scoped by event_id in metadata
                    $q->orWhere(function ($sq) use ($eventIds) {
                        $sq->where('action', 'like', 'sale.%')
                            ->where(function ($ssq) use ($eventIds) {
                                foreach ($eventIds as $eventId) {
                                    $ssq->orWhere('metadata', 'like', '%event_id:'.$eventId);
                                }
                            });
                    });
                }
            })
            ->orderBy($sortBy, $sortDir);

        if ($request->filled('category')) {
            $category = str_replace(['%', '_'], ['\\%', '\\_'], $request->input('category'));
            $query->where('action', 'like', $category.'.%');
        }

        if ($request->filled('from')) {
            $query->where('created_at', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $query->where('created_at', '<=', Carbon::parse($request->input('to'))->endOfDay());
        }

        if ($request->filled('search')) {
            $search = str_replace(['%', '_'], ['\\%', '\\_'], $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('action', 'like', "%{$search}%")
                    ->orWhere('metadata', 'like', "%{$search}%");
            });
        }

        $logs = $query->paginate(50)->withQueryString();

        return view('role.audit-log', compact('role', 'logs', 'sortBy', 'sortDir'));
    }

    public function viewAdmin(Request $request, $subdomain, $tab = 'schedule')
    {
        if (! auth()->user()->isMember($subdomain)) {
            return redirect()->route('home')->with('error', __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (config('app.hosted') && auth()->user()->id != $role->user_id && ! $role->isEnterprise()) {
            return redirect()->route('home')->with('error', __('messages.enterprise_required_for_team_access'));
        }

        ['teamSortBy' => $teamSortBy, 'teamSortDir' => $teamSortDir, 'members' => $members] = (new TeamTab)->load($role, $tab, $request->get('sort_by', ''), $request->get('sort_dir', 'asc'));
        ['followers' => $followers, 'followersWithRoles' => $followersWithRoles, 'subscribers' => $subscribers, 'subscriberStats' => $subscriberStats, 'subscriberAccountEmails' => $subscriberAccountEmails, 'subscribersCount' => $subscribersCount, 'confirmedSubscribersCount' => $confirmedSubscribersCount, 'heldSubscribersCount' => $heldSubscribersCount, 'heldSubscribers' => $heldSubscribers, 'reviewSignups' => $reviewSignups] = (new AudienceSummary)->load($role);

        ['openTransfer' => $openTransfer] = (new TransferPanel)->load($role, $tab, auth()->user());

        $events = collect();
        $eventTemplates = collect();
        $unscheduled = [];
        $requests = [];
        $month = DateUtils::normalizeMonth($request->month);
        $year = DateUtils::normalizeYear($request->year);
        $startOfMonth = '';
        $datesUnavailable = [];
        $unavailableMembers = [];

        $appointmentTypes = collect();
        $seatingPlans = collect();
        $appointmentEditing = null;
        $appointmentBookings = collect();
        $appointmentBookingCounts = [];
        $appointmentHosts = null;
        $currencies = [];
        $followerSortBy = $followerSortDir = null;

        ['requests' => $requests, 'pendingBookingCount' => $pendingBookingCount] = (new RequestsTab)->load($role);

        if ($tab == 'requests' && ! count($requests)) {
            return redirect(route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']));
        } elseif ($tab == 'availability' && $role->isCurator()) {
            return redirect(route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']));
        } elseif ($tab == 'videos' && ! $role->isCurator()) {
            return redirect(route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']));
        } elseif ($tab == 'seating' && ! $role->isVenue()) {
            // A seating plan is a drawing of a ROOM, so only a venue owns one. Above the plan
            // load below, so a talent or curator schedule never runs the query either.
            return redirect(route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']));
        } elseif ($tab == 'vendor-map' && ! $role->isVenue()) {
            // A vendor map is a market's, a fair's or an expo's ground, so only a venue has one.
            return redirect(route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']));
        }

        ['vendorMapWaiting' => $vendorMapWaiting] = (new VendorMapCount)->load($role);

        if ($tab == 'schedule' || $tab == 'availability') {
            ['events' => $events, 'unscheduled' => $unscheduled, 'datesUnavailable' => $datesUnavailable, 'unavailableMembers' => $unavailableMembers] = (new CalendarTab)->load($request->user(), $request->graphic, $role, $tab, $month, $year, $members, $events, $unscheduled, $datesUnavailable, $unavailableMembers);
        } elseif ($tab == 'followers') {
            ['followerSortBy' => $followerSortBy, 'followerSortDir' => $followerSortDir, 'followersWithRoles' => $followersWithRoles, 'subscribers' => $subscribers, 'subscriberAccountEmails' => $subscriberAccountEmails, 'subscriberStats' => $subscriberStats, 'heldSubscribers' => $heldSubscribers, 'reviewSignups' => $reviewSignups] = (new FollowersTab)->load($role, $request->get('sort_by', 'pivot_created_at'), $request->get('sort_dir', 'desc'), $heldSubscribersCount);
        } elseif ($tab == 'templates') {
            $eventTemplates = $role->eventTemplates;
        } elseif ($tab == 'seating') {
            ['seatingPlans' => $seatingPlans] = (new SeatingTab)->load($role);
        } elseif ($tab == 'appointments') {
            [
                $appointmentTypes,
                $appointmentEditing,
                $appointmentBookings,
                $appointmentBookingCounts,
                $currencies,
                $appointmentHosts,
            ] = $this->appointmentsTabData($role);
        }

        if (isset($followerSortBy)) {
            $sortBy = $followerSortBy;
            $sortDir = $followerSortDir;
        } elseif ($tab == 'team') {
            $sortBy = $teamSortBy;
            $sortDir = $teamSortDir;
        } else {
            $sortBy = '';
            $sortDir = 'desc';
        }

        ['venueDuplicateGroupCount' => $venueDuplicateGroupCount, 'timezoneMismatchEvents' => $timezoneMismatchEvents] = $this->loadCuratorNotices($role, $tab, $subdomain);

        ['showFederationPrompt' => $showFederationPrompt, 'federationListingSchedules' => $federationListingSchedules] = (new FederationPrompts)->load($role, $tab, auth()->user(), CurrentSetupGuide::of(request()));

        if (! ScheduleAdminTabs::mayOpen(auth()->user(), $subdomain, $tab)) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
                ->with('error', __('messages.not_authorized'));
        }

        ['feeds' => $feeds, 'feedsCount' => $feedsCount, 'feedsWaiting' => $feedsWaiting] = (new FeedsTab)->load($role, $tab);

        ['showImportOptions' => $showImportOptions] = (new ImportOffer)->load($role, $tab, $subdomain, auth()->user(), is_demo_mode(), session('import_undone'));

        ['promoters' => $promoters] = (new PromotersTab)->load($role, $tab);

        ['participantsShown' => $participantsShown, 'participantsTab' => $participantsTab] = (new ParticipantsTab)->load($role, $tab, $subdomain, auth()->user(), $request->input('sort'), $request->input('q'), $request->boolean('hidden'), $request->input('page', 1));

        return view('role/show-admin', compact(
            'participantsShown',
            'participantsTab',
            'promoters',
            'subdomain',
            'role',
            'tab',
            'feeds',
            'feedsCount',
            'feedsWaiting',
            'events',
            'eventTemplates',
            'members',
            'followers',
            'followersWithRoles',
            'subscribers',
            'subscribersCount', 'confirmedSubscribersCount',
            'subscriberStats',
            'subscriberAccountEmails',
            'heldSubscribers',
            'heldSubscribersCount',
            'reviewSignups',
            'requests',
            'month',
            'year',
            'startOfMonth',
            'unscheduled',
            'datesUnavailable',
            'unavailableMembers',
            'sortBy',
            'sortDir',
            'venueDuplicateGroupCount',
            'showFederationPrompt',
            'federationListingSchedules',
            'timezoneMismatchEvents',
            'appointmentTypes',
            'seatingPlans',
            'appointmentEditing',
            'appointmentBookings',
            'appointmentBookingCounts',
            'appointmentHosts',
            'pendingBookingCount',
            'currencies',
            'openTransfer',
            'showImportOptions',
            'vendorMapWaiting',
        ));
    }

    private function loadCuratorNotices(Role $role, $tab, $subdomain): array
    {
        $venueDuplicateGroupCount = 0;
        $timezoneMismatchEvents = collect();
        if ($tab === 'schedule' && $role->isCurator() && auth()->user()->isEditor($subdomain)) {
            $venueDuplicateGroupCount = count($this->venueDuplicateGroups($role, auth()->user()->id));
            $timezoneMismatchEvents = $this->offTimezoneEvents($role, auth()->user()->id);
        }

        return ['venueDuplicateGroupCount' => $venueDuplicateGroupCount, 'timezoneMismatchEvents' => $timezoneMismatchEvents];
    }

    /**
     * Data for the Appointments tab. Lifted out of show-admin-appointments.blade.php, which was
     * building a paginated query inside a @php block.
     *
     * @return array{0: Collection, 1: ?AppointmentType, 2: mixed, 3: array<int,int>, 4: array, 5: array{offered: bool, candidates: Collection, names: array<int,string>, filter: ?int}}
     */
    protected function appointmentsTabData(Role $role): array
    {
        $types = $role->appointmentTypes()->where('is_deleted', false)->orderBy('name')->get();

        // The tab asks canTakePayment() on every type, in the blocked-paid filter and three times
        // inside the list, and that predicate reads $type->role. Handing each one the schedule we
        // already have turns a query per type into none, the same trick
        // Role::bookableAppointmentTypes() uses.
        $types->each(fn ($type) => $type->setRelation('role', $role));

        $editHash = request('edit');
        $editing = $editHash
            ? $types->firstWhere('id', UrlUtils::decodeId($editHash))
            : null;

        // storage/currencies.json, same source the event form uses for its currency select.
        $currencies = json_decode(file_get_contents(base_path('storage/currencies.json'))) ?: [];

        // No plan gate here: appointments are on every plan and the free allowance is a cap on how
        // many types exist, not on seeing the bookings already taken against them. Returning an
        // empty list for a lapsed plan hid bookings the owner still had to honour.

        // starts_at is stored as a UTC 'Y-m-d H:i:s' string, so a lexicographic compare against a
        // UTC-formatted "now" is a correct past/upcoming split.
        $nowUtc = now('UTC')->format('Y-m-d H:i:s');
        $terminal = ['cancelled', 'refunded', 'expired'];

        // No select() here on purpose: pluck() only sets the column list when it is still null, so a
        // pre-set 'sales.*' would survive into the grouped count query and break only_full_group_by.
        //
        // Scoped on events.creator_role_id, NOT sales.subdomain. That column is a booking-time snapshot
        // and RoleController::update() never rewrites it on rename, so scoping on it meant a renamed
        // schedule lost every booking from this list (while the tab badge, which reads the event_role
        // pivot, still counted them) - and worse, whoever next claimed the freed subdomain saw the
        // original schedule's bookings, guest names, emails and phone numbers included. book() sets
        // creator_role_id from the type's own role, so this is the same scope resolveOwnedBooking() uses
        // and it matches every legitimate row.
        $base = fn () => Sale::query()
            ->join('events', 'events.id', '=', 'sales.event_id')
            ->where('events.creator_role_id', $role->id)
            ->where('sales.is_deleted', false)
            ->whereNotNull('events.appointment_type_id');

        // Awaiting approval: the creator schedule's pivot row is still NULL.
        $awaitingApproval = fn ($q) => $q->whereExists(fn ($sub) => $sub
            ->selectRaw('1')
            ->from('event_role')
            ->whereColumn('event_role.event_id', 'sales.event_id')
            ->whereColumn('event_role.role_id', 'events.creator_role_id')
            ->whereNull('event_role.is_accepted'));

        $excludeCancelled = fn ($q) => $q
            ->whereNotIn('sales.status', $terminal)
            ->where('events.is_cancelled', false);

        // Every predicate runs in SQL. Filtering a capped result set in PHP instead would silently
        // hide older bookings once a schedule passes the cap - Past and Cancelled grow forever.
        $filter = request('filter', 'upcoming');
        // The join means an unqualified select would collide `events.id` onto `sales.id`.
        $bookingQuery = $base()->select('sales.*')->with(['event.appointmentType', 'event.roles', 'event.appointmentHost']);

        // One host's bookings (AppointmentHostService): what the owner is sent to when somebody who
        // hosted here leaves the team, to move or cancel what is still booked with them.
        $hostFilter = request('host') ? (int) UrlUtils::decodeId((string) request('host')) : null;
        if ($hostFilter) {
            $bookingQuery->where('events.appointment_host_user_id', $hostFilter);
        }

        // Name/email search, mirroring the Sales page's own filter param.
        if ($search = trim((string) request('search'))) {
            $bookingQuery->where(fn ($q) => $q
                ->where('sales.name', 'like', '%'.$search.'%')
                ->orWhere('sales.email', 'like', '%'.$search.'%'));
        }

        if ($filter === 'cancelled') {
            $bookingQuery->where(fn ($q) => $q
                ->whereIn('sales.status', $terminal)
                ->orWhere('events.is_cancelled', true));
        } elseif ($filter === 'pending') {
            $excludeCancelled($bookingQuery);
            $awaitingApproval($bookingQuery);
        } elseif ($filter === 'past') {
            $excludeCancelled($bookingQuery);
            $bookingQuery->where('events.starts_at', '<', $nowUtc);
        } else {
            $excludeCancelled($bookingQuery);
            $bookingQuery->where('events.starts_at', '>=', $nowUtc);
            // Pending bookings have their own filter and their own count badge; leaving them here as
            // well double-counts them and buries the ones needing a decision among the settled ones.
            $bookingQuery->whereNotExists(fn ($sub) => $sub
                ->selectRaw('1')
                ->from('event_role')
                ->whereColumn('event_role.event_id', 'sales.event_id')
                ->whereColumn('event_role.role_id', 'events.creator_role_id')
                ->whereNull('event_role.is_accepted'));
        }

        // Soonest first for upcoming (what the owner acts on next), newest first otherwise.
        $filter === 'upcoming'
            ? $bookingQuery->orderBy('events.starts_at')
            : $bookingQuery->orderByDesc('sales.id');

        $bookings = $bookingQuery->paginate(50)->withQueryString();

        // One grouped query for the per-type counts, so the type list does not fire one each.
        $counts = $excludeCancelled($base())
            ->where('events.starts_at', '>=', $nowUtc)
            ->groupBy('events.appointment_type_id')
            ->pluck(DB::raw('count(*)'), 'events.appointment_type_id')
            ->all();

        // Who may host a type here, and the name of everybody who does or did (a host who has left
        // is still named on their bookings and on the type they left).
        $types->load('host');
        $hostIds = $types->pluck('host_user_id')->filter()
            ->merge(Event::where('creator_role_id', $role->id)
                ->whereNotNull('appointment_type_id')
                ->whereNotNull('appointment_host_user_id')
                ->distinct()
                ->pluck('appointment_host_user_id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        $hosts = [
            'offered' => AppointmentHostService::offered($role),
            'candidates' => app(AppointmentHostService::class)->candidates($role),
            'names' => $hostIds->isEmpty() ? [] : User::whereIn('id', $hostIds)->pluck('name', 'id')->all(),
            'filter' => $hostFilter,
        ];

        return [$types, $editing, $bookings, $counts, $currencies, $hosts];
    }

    public function availability(Request $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return redirect(route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']));
        }

        $user = $request->user();

        $roleUser = RoleUser::where('user_id', $user->id)
            ->where('role_id', $role->id)
            ->where('level', '!=', 'follower')
            ->first();

        // A team member's own days. Anybody else has no row to keep them on.
        if (! $roleUser) {
            return redirect(route('home'))->with('error', __('messages.not_authorized'));
        }

        $dates = json_decode($roleUser->dates_unavailable);
        $available = json_decode($request->available_days);
        $unavailable = json_decode($request->unavailable_days);

        if ($dates) {
            $dates = array_diff($dates, $available);
        } else {
            $dates = [];
        }

        foreach ($unavailable as $date) {
            $dates[] = $date;
        }

        $dates = array_unique($dates);
        asort($dates);
        $dates = array_values($dates);

        $roleUser->dates_unavailable = json_encode($dates);
        $roleUser->save();

        $data = [
            'subdomain' => $subdomain,
            'tab' => 'availability',
            'month' => $request->month,
            'year' => $request->year,
        ];

        return redirect(route('role.view_admin', $data))
            ->with('message', __('messages.updated_availability'));
    }
}
