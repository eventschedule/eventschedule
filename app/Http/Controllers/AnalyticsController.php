<?php

namespace App\Http\Controllers;

use App\Http\Sessions\RealtimeSalt;
use App\Models\Event;
use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use App\Services\Realtime\ScheduleActivity;
use App\Services\Realtime\ScheduleRealtime;
use App\Utils\UrlUtils;
use App\View\Analytics\RevenueTab;
use App\View\Analytics\WebTab;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    public function index(Request $request, AnalyticsService $analytics)
    {
        $user = auth()->user();
        ['roles' => $roles, 'roleIds' => $roleIds, 'selectedRoleId' => $selectedRoleId] = $this->scheduleFilter($request, $user);

        // Tab first: the revenue and check-ins tabs read the creator's private data rather than
        // page traffic, so they authorize the selected event more strictly and get a narrower
        // picker list. Whitelisted rather than passed through, so the strictness flag and the
        // dispatch branches below can never be reading different values.
        //
        // Realtime is the second tab, and only for someone who has a live view of their own pages
        // (ScheduleRealtime::available(): Realtime and the owners' switch both on, a schedule they
        // manage, not the shared demo account). For anyone else the value is not a tab at all, so
        // a link to it shows Web, like any other value this page does not know.
        $realtimeAvailable = ScheduleRealtime::available($user);
        $tabs = $realtimeAvailable ? ['web', 'realtime', 'revenue', 'checkins'] : ['web', 'revenue', 'checkins'];
        $tab = in_array($request->tab, $tabs, true) ? $request->tab : 'web';
        $ownedDataOnly = $tab !== 'web';

        // The schedule the Realtime tab is narrowed to, and what the tab strip's link to it
        // carries. Live traffic follows manageableRoles(), the same set this page lists, and it
        // also needs the live view to be on. Such a selection is dropped on the way to that tab,
        // never refused: the tab strip carries the selection forward, and a 403 for pressing a
        // tab would be this page's own fault. (The poll, which is asked for one schedule by id,
        // does refuse it: RealtimeController::data().)
        $realtimeRoleId = $realtimeAvailable && $selectedRoleId && $user->manageableRoles()->contains('id', $selectedRoleId)
            ? $selectedRoleId
            : null;
        // What every return below hands the tab strip, and the schedules the plan closes to this
        // person, which every tab names (partials/team-access-notice) so a schedule missing from
        // the picker is explained, as on Sales and Check-in.
        $realtimeTab = ['realtimeAvailable' => $realtimeAvailable, 'realtimeRoleId' => $realtimeRoleId, 'planBlockedRoles' => $user->planBlockedRoles()];

        ['selectedEventId' => $selectedEventId, 'selectedEvent' => $selectedEvent, 'tabEventId' => $tabEventId] = $this->eventFilter($request, $user, $roles, $selectedRoleId, $ownedDataOnly);

        // The picker's events (none on Realtime, every page for the last half hour), and how many there are past its limit.
        $events = $selectedRoleId && $tab !== 'realtime' ? $analytics->getEventsForSchedule($selectedRoleId, $ownedDataOnly) : collect();
        $realtimeTab['eventsTotal'] = $events->count() < AnalyticsService::PICKER_LIMIT ? $events->count() : $analytics->countEventsForSchedule($selectedRoleId, $ownedDataOnly);

        // Resolve the selected event's display name for the initial (pre-Vue-mount) render of the
        // picker. From the event itself, never from the list: the id below filters every panel
        // whether or not the picker lists it (a deep link outside the 30-day window, or the
        // narrower list the private tabs get), and labelling an applied filter "All events" is
        // exactly what reads as missing data.
        $selectedEventName = $selectedEvent ? $selectedEvent->translatedName() : __('messages.all_events');

        ['range' => $range, 'start' => $start, 'end' => $end, 'eventDateEnd' => $eventDateEnd, 'defaultPeriod' => $defaultPeriod, 'period' => $period] = $this->dateWindow($request);

        if ($tab === 'realtime') {
            // The picker on this tab lists the schedules the live view covers, and nothing it
            // would have to turn away. $range and $tabEventId stay as they came, so the links back
            // to the other tabs still carry them.
            $roles = $user->manageableRoles()->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
            $selectedRoleId = $realtimeRoleId;
            $realtime = [
                'payload' => ScheduleActivity::trafficPayload($user, RealtimeSalt::of($request), $realtimeRoleId),
                'activity' => ScheduleActivity::railPayload($user, RealtimeSalt::of($request), $realtimeRoleId),
                'schedules' => ScheduleRealtime::scheduleOptions($user),
                'selected' => $realtimeRoleId ? UrlUtils::encodeId($realtimeRoleId) : null,
                // manageableRoles() leaves out a schedule whose plan has no team, so a team
                // member would find it missing from this tab with no reason given. Sales and
                // Check-in say why; so does this.
                'planBlockedRoles' => $user->planBlockedRoles(),
            ];

            return view('analytics.index', compact(
                'roles',
                'selectedRoleId',
                'selectedEventId',
                'selectedEventName',
                'tabEventId',
                'events',
                'range',
                'period',
                'defaultPeriod',
                'tab',
                'realtime'
            ))->with($realtimeTab);
        }

        if ($tab === 'checkins') {
            $checkinStats = $analytics->getCheckinStats($user, $start, $end, $selectedRoleId, $selectedEventId, $eventDateEnd);

            return view('analytics.index', compact(
                'roles',
                'selectedRoleId',
                'selectedEventId',
                'selectedEventName',
                'tabEventId',
                'events',
                'range',
                'period',
                'defaultPeriod',
                'tab',
                'checkinStats'
            ))->with($realtimeTab);
        }

        if ($tab === 'revenue') {
            return view('analytics.index', compact(
                'roles',
                'selectedRoleId',
                'selectedEventId',
                'selectedEventName',
                'tabEventId',
                'events',
                'range',
                'tab',
                'period',
                'defaultPeriod'
            ) + (new RevenueTab)->load($analytics, $user, $range, $period, $start, $end, $selectedRoleId, $selectedEventId))->with($realtimeTab);
        }

        return view('analytics.index', compact(
            'roles',
            'selectedRoleId',
            'selectedEventId',
            'selectedEventName',
            'tabEventId',
            'events',
            'period',
            'range',
            'tab',
            'defaultPeriod'
        ) + (new WebTab)->load($analytics, $user, $roles, $roleIds, $selectedRoleId, $selectedEventId, $range, $period, $start, $end))->with($realtimeTab);
    }

    private function scheduleFilter(Request $request, User $user): array
    {
        // The schedules whose figures this person may read: owned or administered, and on hosted
        // somebody else's only while its plan includes a team (User::manageableRoles(), the rule
        // Sales, /scan, /checkin and the schedule's admin pages follow). editor() alone kept a
        // team admin reading revenue and check-ins here after a downgrade closed everything else.
        $roles = $user->manageableRoles();
        $roleIds = $roles->pluck('id');

        // Get selected role for filtering (decode from URL-safe format)
        // Auto-select when user has only one schedule
        $selectedRoleId = $request->role_id ? UrlUtils::decodeId($request->role_id) : null;
        // A schedule the plan now closes to this team member (a link saved before the downgrade)
        // is dropped, not refused: the page says why it is missing (partials/team-access-notice).
        $droppedRoleId = $selectedRoleId && ! $roleIds->contains($selectedRoleId) && $user->planBlockedRoles()->contains('id', $selectedRoleId);
        if ($droppedRoleId) {
            $selectedRoleId = null;
        }
        if (! $selectedRoleId && ! $droppedRoleId && $roles->count() === 1) {
            $selectedRoleId = $roles->first()->id;
        }

        // Security: Validate that the selected role ID belongs to the authenticated user
        // This prevents enumeration attacks where attackers try to view analytics for other users' roles
        if ($selectedRoleId && ! $roleIds->contains($selectedRoleId)) {
            abort(403, 'Unauthorized access to analytics');
        }

        return compact('roles', 'roleIds', 'selectedRoleId');
    }

    private function eventFilter(Request $request, User $user, Collection $roles, $selectedRoleId, bool $ownedDataOnly): array
    {
        // Get selected event for filtering (decode from URL-safe format)
        $selectedEventId = $request->event_id ? UrlUtils::decodeId($request->event_id) : null;
        $selectedEvent = null;
        // What the tab links carry. The private tabs drop an event whose data belongs to its
        // creator, and the tab strip rebuilds every href from the selection, so without this a
        // Web -> Revenue -> Web round trip would lose the filter for good.
        $tabEventId = null;

        if ($selectedEventId) {
            $selectedEvent = Event::with('roles')->find($selectedEventId);

            // Security: page traffic is the floor - owner/admin on any schedule the event is
            // attached to, curators included. A curator that lists an event served the view that
            // incremented the row, and the Top events table on this tab already counts it.
            if (! $selectedEvent || ! $user->canViewEventTraffic($selectedEvent)) {
                abort(403, 'Unauthorized access to analytics');
            }

            // Authorized for traffic, so it is safe to keep offering across the tab strip.
            $tabEventId = $selectedEventId;

            // The money still belongs to whoever created it. Drop the filter rather than aborting:
            // the tab links carry event_id forward, so a curator holding a curated event selected
            // would hit a 403 page just by clicking Revenue.
            if ($ownedDataOnly && ! $user->canViewEventData($selectedEvent)) {
                $selectedEventId = null;
                $selectedEvent = null;
            }
        }

        // If a schedule is selected, ensure the event belongs to it. On the private tabs a curator
        // "belongs to" only what it created; on the web tab an attached event is on the curator's
        // own page, which is whose traffic this is. Deliberately looser than the picker list (no
        // is_accepted, no date window) so no listed row can be rejected and a saved deep link to an
        // older event keeps filtering. The creator_role_id arm matches the picker's: an event whose
        // creator lost its event_role row must not lose its filter either.
        if ($selectedEventId && $selectedRoleId) {
            $selectedRole = $roles->firstWhere('id', $selectedRoleId);

            $attachedToRole = $selectedEvent->creator_role_id == $selectedRoleId
                || DB::table('event_role')
                    ->where('event_id', $selectedEventId)
                    ->where('role_id', $selectedRoleId)
                    ->exists();

            $belongsToRole = $selectedRole && $selectedRole->isCurator() && $ownedDataOnly
                ? $selectedEvent->creator_role_id == $selectedRoleId
                : $attachedToRole;

            // Two different failures. Not attached at all means no tab can show it, so the tab
            // strip must stop offering it. Attached but not owned is the private-data rule again,
            // and the web tab can still show its traffic, so the link keeps the id.
            if (! $attachedToRole) {
                $tabEventId = null;
            }

            if (! $belongsToRole) {
                $selectedEventId = null;
                $selectedEvent = null;
            }
        }

        return compact('selectedEventId', 'selectedEvent', 'tabEventId');
    }

    private function dateWindow(Request $request): array
    {
        // Date range filter
        $range = $request->range ?? 'last_30_days';
        // "Last N days" is today and the N - 1 before it: N dates, the same span as the N it is
        // compared with (AnalyticsService::getPeriodComparison()). subDays(N) made it N + 1 dates
        // against N, a head start of one day in every comparison.
        [$start, $end] = match ($range) {
            'last_7_days' => [now()->subDays(6)->startOfDay(), now()->endOfDay()],
            'last_30_days' => [now()->subDays(29)->startOfDay(), now()->endOfDay()],
            'last_90_days' => [now()->subDays(89)->startOfDay(), now()->endOfDay()],
            'this_month' => [now()->startOfMonth(), now()->endOfDay()],
            // NoOverflow: on Oct 31 subMonth() is Oct 1 and on Mar 30 it is Mar 2, so "last
            // month" was this one.
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            'this_year' => [now()->startOfYear(), now()->endOfDay()],
            'all_time' => [now()->subYears(10)->startOfDay(), now()->endOfDay()],
            default => [now()->subDays(29)->startOfDay(), now()->endOfDay()],
        };

        // Every preset above except 'last_month' ends at now(), because they window things that
        // HAPPENED - views, sales. The check-ins tab is the one panel that windows the event's own
        // date instead, and a "…to now" upper bound there hides an event that has not happened yet:
        // its tickets are sold and its door list exists, but it stays invisible until the morning
        // of the show and then appears, which reads exactly like data going missing. Null means
        // "no upper bound"; a closed historical range keeps both ends.
        $eventDateEnd = $range === 'last_month' ? $end : null;

        // How the charts group: by day, week or month. Whitelisted here because the tab links and
        // the switch in each chart carry it from tab to tab. All Time groups by month unless asked:
        // by day it was a thousand points for a schedule a few years old.
        $defaultPeriod = $range === 'all_time' ? 'monthly' : 'daily';
        $period = in_array($request->period, ['daily', 'weekly', 'monthly'], true) ? $request->period : $defaultPeriod;

        return compact('range', 'start', 'end', 'eventDateEnd', 'defaultPeriod', 'period');
    }
}
