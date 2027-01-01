<?php

namespace App\Services\Dashboard;

use App\Models\Event;
use App\Models\EventComment;
use App\Models\EventPhoto;
use App\Models\EventPoll;
use App\Models\EventVideo;
use App\Models\RoleTransfer;
use App\Models\SaleInstallmentPlan;
use App\Models\User;
use App\Queries\Events\EventConstraints;
use App\Queries\Events\PendingRequests;
use App\Services\Calendars\CalendarArrival;
use App\Services\Events\LinkRights;
use App\Services\Schedules\SchedulePlan;
use App\Utils\UrlUtils;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard's "Needs attention" list: what a person has to act on across the schedules they
 * edit (requests, fan content, polls, carpool reports, overdue installments, ownership handovers),
 * as rows of type, count, title, subtitle, url and color. Moved verbatim out of HomeController
 * (docs/REFACTOR_PLAN.md, S1.3); it reads the signed-in user through auth() as it did there.
 */
final class PendingActions
{
    /**
     * Ownership handovers waiting on this user, live rows only.
     *
     * Shared by the onboarding bounce in home() and the "Needs attention" row, so the two
     * can never disagree about whether there is an offer to answer.
     */
    public static function incomingTransfers(User $user)
    {
        return RoleTransfer::open()
            ->where('to_email', strtolower($user->email))
            ->with('role')
            ->get()
            ->filter(fn ($transfer) => $transfer->role && ! $transfer->role->is_deleted);
    }

    /**
     * Aggregate the pending items a user needs to act on across every schedule they
     * can edit (owner/admin), as a flat, sorted collection of to-do rows. Each row is
     * an array: type, count, title, subtitle, url, color. Mirrors the count logic used
     * by the NotifyRequestChanges / NotifyFanContentChanges / NotifyPollOptionChanges
     * commands. Returns an empty collection when there is nothing to handle.
     */
    public static function items($roleIds)
    {
        $items = collect();

        self::pushTransfers($items);

        if ($roleIds->isEmpty()) {
            return $items;
        }

        $rolesById = app('userRoles')->keyBy('id');

        self::pushOverdueInstallments($items);
        self::pushRequests($items, $roleIds, $rolesById);
        self::pushCalendarHolds($items, $roleIds, $rolesById);
        self::pushUnsellableTickets($items, $rolesById);
        self::pushEventRows($items, $roleIds);

        return self::sortPendingActionItems($items);
    }

    /** Schedules somebody is handing over to this person. */
    private static function pushTransfers(Collection $items): void
    {
        // Incoming ownership handovers, ABOVE the early return: a recipient whose only
        // reason to be here is the schedule they were offered has no editable schedules
        // yet. Only the incoming side is listed - a pending OUTGOING offer drains when
        // someone else acts, which AdminAlertService calls a metric, not a queue.
        foreach (self::incomingTransfers(auth()->user()) as $transfer) {
            $items->push([
                'type' => 'schedule_transfer',
                'count' => 1,
                'title' => __('messages.pending_action_schedule_transfer'),
                'subtitle' => $transfer->role->name,
                'url' => route('role.transfer.show', ['token' => $transfer->token]),
                'color' => 'amber',
            ]);
        }
    }

    /** Installment payments that are late, as one row. */
    private static function pushOverdueInstallments(Collection $items): void
    {
        // Overdue installment payments.
        //
        // Scoped to match the Installments tab it links to, so the badge never opens an empty
        // page. That tab now spans schedules the user administers as well as the ones they own,
        // so this follows it - it used to be events.user_id on both sides.
        //
        // Counts only genuinely overdue plans, never the whole live book: the panel's header
        // badge is a plain sum, so a count that never drains reads as a permanent to-do. That is
        // exactly why schedules_unverified was removed from the admin panel.
        $overduePlans = SaleInstallmentPlan::query()
            ->where('status', 'delinquent')
            ->whereHas('sale', function ($q) {
                $q->where('is_deleted', false)
                    ->whereHas('event', fn ($eq) => $eq->managedBy(auth()->user())->where('is_cancelled', false));
            })
            ->count();

        if ($overduePlans > 0) {
            $items->push([
                'type' => 'installments_overdue',
                'count' => $overduePlans,
                'title' => trans_choice('messages.pending_action_installments_overdue', $overduePlans, ['count' => $overduePlans]),
                'subtitle' => __('messages.installments'),
                'url' => route('sales', ['tab' => 'installments']),
                'color' => 'amber',
            ]);
        }
    }

    /** Event requests waiting on a schedule. */
    private static function pushRequests(Collection $items, Collection $roleIds, Collection $rolesById): void
    {
        // 1) Pending event requests (per schedule) - event_role.is_accepted IS NULL.
        // count(distinct event_id) mirrors the Requests tab's whereHas (distinct-event)
        // semantics exactly, regardless of how many pivot rows an event has per role.
        $requestCounts = PendingRequests::rows()
            ->whereIn('role_id', $roleIds)
            ->select('role_id', DB::raw('count(distinct event_id) as cnt'))
            ->groupBy('role_id')
            ->pluck('cnt', 'role_id');

        foreach ($requestCounts as $roleId => $cnt) {
            $role = $rolesById->get($roleId);
            if (! $role) {
                continue;
            }
            $items->push([
                'type' => 'requests',
                'count' => (int) $cnt,
                'title' => trans_choice('messages.pending_action_requests', $cnt, ['count' => $cnt]),
                'subtitle' => $role->name,
                'url' => route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'requests']),
                'color' => 'blue',
            ]);
        }
    }

    /** Calendar entries a sync has kept off a schedule's page. */
    private static function pushCalendarHolds(Collection $items, Collection $roleIds, Collection $rolesById): void
    {
        // 1a) Events a calendar sync is keeping off a schedule's public page, waiting for a look
        // (CalendarArrival). Drains as the owner publishes them or keeps them hidden.
        if (CalendarArrival::tablesReady()) {
            $heldCounts = DB::table('calendar_import_holds')
                ->join('events', 'events.id', '=', 'calendar_import_holds.event_id')
                ->whereIn('calendar_import_holds.role_id', $roleIds)
                ->whereNull('calendar_import_holds.decided_at')
                ->whereColumn('events.creator_role_id', 'calendar_import_holds.role_id')
                ->where('events.is_draft', true)
                ->where('events.is_cancelled', false)
                ->select('calendar_import_holds.role_id', DB::raw('count(*) as cnt'))
                ->groupBy('calendar_import_holds.role_id')
                ->pluck('cnt', 'role_id');

            foreach ($heldCounts as $roleId => $cnt) {
                $role = $rolesById->get($roleId);
                if (! $role) {
                    continue;
                }
                $items->push([
                    'type' => 'calendar_waiting',
                    'count' => (int) $cnt,
                    'title' => trans_choice('messages.pending_action_calendar_waiting', $cnt, ['count' => number_format($cnt)]),
                    'subtitle' => $role->name,
                    'url' => route('role.calendar_review', ['subdomain' => $role->subdomain]),
                    'color' => 'blue',
                ]);
            }
        }
    }

    /** Priced tickets on a schedule whose plan cannot sell them. */
    private static function pushUnsellableTickets(Collection $items, Collection $rolesById): void
    {
        // 1b) A free schedule has priced tickets that cannot be sold.
        //
        // The guest side is deliberately silent here (a missing buy button reads the same as sales
        // not being open yet, which is the least-shaming outcome), so the organizer has to get the
        // loud signal in this list instead. That reasoning got STRONGER when paid selling went back
        // to Pro: the silence is now permanent rather than lasting until the month rolled over.
        //
        // Guarded on OWNERSHIP, not editor access: SubscriptionController::show redirects a
        // non-owner, so showing an editor a to-do they cannot act on repeats a mistake this
        // dashboard already avoids elsewhere.
        if (config('app.hosted')) {
            // Upcoming, non-draft, non-cancelled events each schedule created that carry a priced
            // row and were not grandfathered by the 2026_09_20 migration: one query for them all.
            $quotaRoles = $rolesById->reject(fn ($role) => $role->user_id !== auth()->id() || (new SchedulePlan($role))->canSellPaidTickets() || is_demo_role($role));
            $blockedCounts = $quotaRoles->isEmpty() ? collect() : Event::whereIn('creator_role_id', $quotaRoles->keys())
                ->where('is_draft', false)
                ->where('is_cancelled', false)
                ->where('tickets_enabled', true)
                ->whereNull('tickets_grandfathered_at')
                ->whereNull('appointment_type_id')
                // The recurring arm must be here: for a recurring event starts_at is the
                // recurrence ANCHOR, which is in the past by design, so a bare starts_at
                // window silently skipped every live weekly show - the loudest case this to-do
                // exists for. EventConstraints::constrainToOccurrencesSince() also drops a series whose
                // end date has passed, which a bare days_of_week test kept forever.
                ->where(fn ($q) => $q->whereNull('starts_at')
                    ->orWhere(fn ($w) => EventConstraints::constrainToOccurrencesSince($w, now('UTC')->subDay())))
                // whereExists on the bare table rather than whereHas('tickets'): that relation
                // carries an orderBy('price'), which Laravel emits inside the EXISTS subquery.
                ->whereExists(fn ($q) => $q->selectRaw('1')
                    ->from('tickets')
                    ->whereColumn('tickets.event_id', 'events.id')
                    ->where('tickets.is_deleted', false)
                    ->where('tickets.is_addon', false)
                    ->where('tickets.price', '>', 0))
                ->groupBy('creator_role_id')->selectRaw('creator_role_id, COUNT(*) as blocked')
                ->pluck('blocked', 'creator_role_id');

            foreach ($quotaRoles as $role) {
                $blocked = (int) ($blockedCounts[$role->id] ?? 0);

                if ($blocked < 1) {
                    continue;
                }

                $items->push([
                    'type' => 'ticket_quota',
                    'count' => $blocked,
                    'title' => trans_choice('messages.pending_action_tickets_need_pro', $blocked, ['count' => $blocked]),
                    'subtitle' => $role->name,
                    'url' => route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'plan']),
                    'color' => 'amber',
                ]);
            }
        }
    }

    /** What an event's guests sent in: fan content, poll suggestions and ride reports. */
    private static function pushEventRows(Collection $items, Collection $roleIds): void
    {
        // Per-event queries below are scoped to events on the user's editable schedules
        // via a subquery (avoids pulling every event id into PHP on each dashboard load).
        $eventScope = fn ($query) => $query->select('event_id')
            ->from('event_role')
            ->whereIn('role_id', $roleIds);

        $fanContentByEvent = self::fanContentByEvent($eventScope);
        $pollByEvent = self::pollByEvent($eventScope);
        $carpoolByEvent = self::carpoolByEvent($eventScope);

        // Resolve names + a deep-link subdomain once for every event referenced above.
        $referencedEventIds = collect()
            ->merge($fanContentByEvent->keys())
            ->merge($pollByEvent->keys())
            ->merge($carpoolByEvent->keys())
            ->unique()
            ->values();

        if ($referencedEventIds->isEmpty()) {
            return;
        }

        $events = self::editable(Event::whereIn('id', $referencedEventIds), $roleIds)
            ->with(['roles' => fn ($query) => $query->whereIn('roles.id', $roleIds)])
            ->get()
            ->keyBy('id');

        foreach ($fanContentByEvent as $eventId => $cnt) {
            if ($row = self::eventRow($events, $eventId, $cnt, 'fan_content', 'pending_action_fan_content', 'purple', 'fan_content')) {
                $items->push($row);
            }
        }
        foreach ($pollByEvent as $eventId => $cnt) {
            if ($row = self::eventRow($events, $eventId, $cnt, 'polls', 'pending_action_poll_options', 'green', 'polls')) {
                $items->push($row);
            }
        }
        // Carpool rows link to a carpool-enabled editable role (the Carpool tab is gated
        // by $role->carpool_enabled); skip events where the user has no such role.
        foreach ($carpoolByEvent as $eventId => $cnt) {
            $event = $events->get($eventId);
            $carpoolRole = $event ? $event->roles->firstWhere('carpool_enabled', true) : null;
            if (! $carpoolRole) {
                continue;
            }
            $items->push([
                'type' => 'carpool',
                'count' => (int) $cnt,
                'title' => trans_choice('messages.pending_action_carpool_reports', $cnt, ['count' => $cnt]),
                'subtitle' => $event->translatedName().' · '.$carpoolRole->name,
                'url' => route('event.edit', [
                    'subdomain' => $carpoolRole->subdomain,
                    'hash' => UrlUtils::encodeId($event->id),
                ]).'?engagement=carpool#section-engagement',
                'color' => 'amber',
            ]);
        }
    }

    /**
     * The events whose form this person can open, EventRights::canEditEvent() as one query: every
     * row of pushEventRows() links to that form. A curator that only lists an event, or a schedule
     * that declined it, has no say over it, and its row answered "You are not authorized".
     *
     * @param  Builder<Event>  $events
     * @return Builder<Event>
     */
    private static function editable(Builder $events, Collection $roleIds): Builder
    {
        return $events->where(fn ($query) => $query
            ->whereExists(fn ($link) => $link->selectRaw('1')
                ->from('event_role')
                ->join('roles', 'roles.id', '=', 'event_role.role_id')
                ->whereColumn('event_role.event_id', 'events.id')
                ->whereIn('event_role.role_id', $roleIds)
                ->where(fn ($say) => $say
                    ->whereColumn('event_role.role_id', 'events.creator_role_id')
                    // Not answered yet (null) is not a refusal.
                    ->orWhere(fn ($on) => $on->where('roles.type', '!=', 'curator')
                        ->where(fn ($answer) => $answer->whereNull('event_role.is_accepted')->orWhere('event_role.is_accepted', true))
                        ->tap(fn ($given) => LinkRights::constrain($given)))
                    // From before creator_role_id: the schedule it was first put on owns it.
                    ->orWhere(fn ($old) => $old->whereNull('events.creator_role_id')
                        ->when(LinkRights::ready(), fn ($then) => $then->where('event_role.gives_rights', LinkRights::RUN_THEN))
                        ->whereRaw('event_role.id = (select min(first.id) from event_role as first where first.event_id = events.id)'))))
            // Made by this person on a schedule they run, which it has since been taken off.
            ->orWhere(fn ($made) => $made->where('events.user_id', auth()->id())->whereIn('events.creator_role_id', $roleIds)));
    }

    /** Videos, comments and photos waiting for a yes, by event. */
    private static function fanContentByEvent(\Closure $eventScope): Collection
    {
        // 2) Pending fan submissions (videos + comments + photos) combined per event.
        $fanContentByEvent = collect();
        foreach ([
            EventVideo::class,
            EventComment::class,
            EventPhoto::class,
        ] as $model) {
            $counts = $model::whereIn('event_id', $eventScope)
                ->where('is_approved', false)
                ->select('event_id', DB::raw('count(*) as cnt'))
                ->groupBy('event_id')
                ->pluck('cnt', 'event_id');
            foreach ($counts as $eventId => $cnt) {
                $fanContentByEvent[$eventId] = ($fanContentByEvent[$eventId] ?? 0) + (int) $cnt;
            }
        }

        return $fanContentByEvent;
    }

    /** Answers guests suggested for an event's polls, by event. */
    private static function pollByEvent(\Closure $eventScope): Collection
    {
        // 3) Pending poll suggestions per event - sum of pending_options across polls.
        $pollByEvent = EventPoll::whereIn('event_id', $eventScope)
            ->whereNotNull('pending_options')
            ->get()
            ->groupBy('event_id')
            ->map(fn ($polls) => $polls->sum(fn ($poll) => count($poll->pending_options ?? [])))
            ->filter(fn ($cnt) => $cnt > 0);

        return $pollByEvent;
    }

    /** Reports about rides to an event, by event. */
    private static function carpoolByEvent(\Closure $eventScope): Collection
    {
        // 4) Carpool reports the admin must review per event - all reports on the event's
        // active offers, scoped to editable events (matches the edit page's report list
        // and the event-based dismiss authorization, EventPolicy::update). Carpool
        // *requests* are intentionally excluded: they are approved by the ride's driver
        // (CarpoolController::approveRequest aborts unless the offer creator), not the
        // schedule admin. Dismissing a report deletes it, so every row here is pending.
        $carpoolByEvent = DB::table('carpool_reports')
            ->join('carpool_offers', 'carpool_reports.carpool_offer_id', '=', 'carpool_offers.id')
            ->whereIn('carpool_offers.event_id', $eventScope)
            ->where('carpool_offers.status', 'active')
            ->select('carpool_offers.event_id as event_id', DB::raw('count(*) as cnt'))
            ->groupBy('carpool_offers.event_id')
            ->pluck('cnt', 'event_id');

        return $carpoolByEvent;
    }

    /** One row about an event, or none for an event that is on no schedule of this person's. */
    private static function eventRow(Collection $events, $eventId, $cnt, $type, $transKey, $color, $engagement): ?array
    {
        $event = $events->get($eventId);
        $role = $event ? $event->roles->first() : null;
        if (! $event || ! $role) {
            return null;
        }

        return [
            'type' => $type,
            'count' => (int) $cnt,
            'title' => trans_choice("messages.{$transKey}", $cnt, ['count' => $cnt]),
            'subtitle' => $event->translatedName().' · '.$role->name,
            'url' => route('event.edit', [
                'subdomain' => $role->subdomain,
                'hash' => UrlUtils::encodeId($event->id),
            ]).'?engagement='.$engagement.'#section-engagement',
            'color' => $color,
        ];
    }

    /**
     * Sort pending action items by type priority (requests, fan content, polls,
     * carpool), then by count descending within each type.
     */
    private static function sortPendingActionItems($items)
    {
        $priority = ['installments_overdue' => 0, 'requests' => 1, 'fan_content' => 2, 'polls' => 3, 'carpool' => 4];

        return $items
            ->sortBy(fn ($item) => sprintf('%d-%010d', $priority[$item['type']] ?? 9, 1_000_000_000 - $item['count']))
            ->values();
    }
}
