<?php

namespace App\Services\Dashboard;

use App\Models\DismissedNextStep;
use App\Models\Event;
use App\Models\Role;
use App\Queries\Events\EventConstraints;
use App\Services\CalendarArrival;
use App\Services\Schedules\SchedulePlan;
use App\Utils\SetupGuide;
use App\Utils\UrlUtils;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard's suggestions ("Next steps"): what a schedule owner could do next, in the to-do
 * list's row shape. Moved verbatim out of HomeController (docs/REFACTOR_PLAN.md, S1.3); it reads
 * the signed-in user through auth() as it did there. One instance per question, because items()
 * also answers whether the person turned a suggestion down before.
 */
final class NextSteps
{
    /**
     * Whether items() found a suggestion this person turned down before. Set as a
     * side effect of that method, which already loads the dismissals, rather than queried twice.
     */
    public bool $nextStepsDismissedBefore = false;

    /**
     * What a schedule owner could do next, as the same row shape the to-do list uses.
     *
     * Kept apart from PendingActions::items() on purpose. That list is reactive and its own
     * comment says a to-do list is for things that need doing; a suggestion sitting in it
     * would make a real queue impossible to trust. These render under their own heading.
     *
     * This is the in-app half of the activation nudges. The email half is bounded at both
     * ends so a first run cannot mailshot the whole base, which leaves every schedule that
     * stalled BEFORE those windows reachable only here - and that is most of them: 12 of the
     * 401 schedules created up to 2026-02 have had any event in the last 90 days.
     *
     * Ordered by what it is worth if acted on: a page with a date and no way to buy comes
     * before an empty page, because selling is what the 2026-08-30 export shows separates a
     * paying customer from a dormant one.
     *
     * Each row can be turned down, and a dismissal is permanent for that (user, schedule, step).
     * Deliberately not a flag on the user: this is the surface that reaches everyone the email
     * windows exclude, so someone who does not want to sell tickets on one venue must still be
     * told when a schedule they create next month has no dates on it.
     */
    public function items($roleIds)
    {
        $items = collect();
        $this->nextStepsDismissedBefore = false;

        // "Turn off suggestions" (SetupGuide::suggest()): nothing is offered, on any schedule,
        // until the person turns it back on. Before any query.
        if ($roleIds->isEmpty() || ! auth()->user()?->wantsSuggestions()) {
            return $items;
        }

        // $roleIds is already $user->editor(), i.e. owner and admin only, the same input
        // PendingActions::items() trusts. A viewer cannot act on any of these steps and never
        // reaches here.
        // subscriptions: each schedule's plan is asked below (isPro() reads subscription('default')).
        $roles = Role::whereIn('id', $roleIds)->where('is_deleted', false)->with('subscriptions')->get();

        if ($roles->isEmpty()) {
            return $items;
        }

        $ids = $roles->pluck('id');

        // Events a schedule is actually RESPONSIBLE for, mirroring Event::scopeManagedThrough()
        // and SendActivationNudges::ownedEvents(). Without it a schedule is offered steps for
        // events it does not own: a decline leaves the pivot in place at is_accepted = false, and
        // a curator that merely lists an event cannot even open the editor's Tickets panel, which
        // follows canViewEventData(). The accepted branch is deliberately not narrowed to
        // creator_role_id - a venue that accepted a talent's event CAN price it.
        $owned = fn ($query) => $query
            ->join('roles', 'roles.id', '=', 'event_role.role_id')
            ->where(fn ($q) => $q->whereColumn('event_role.role_id', 'events.creator_role_id')
                ->orWhere(fn ($w) => $w->where('event_role.is_accepted', true)
                    ->where('roles.type', '!=', 'curator')));

        // Events on the schedule's PAGE, mirroring SendActivationNudges::listedEvents(). The
        // "is the page empty" questions use this instead of $owned: is_accepted is the gate the
        // guest page reads, so a curator's listed events are its page even though it cannot price
        // them. Same predicate as $owned for every other schedule type.
        $listed = fn ($query) => $query
            ->where(fn ($q) => $q->whereColumn('event_role.role_id', 'events.creator_role_id')
                ->orWhere('event_role.is_accepted', true));

        // One query each rather than per schedule: the dashboard renders on every page load.
        //
        // Recurring-aware: a series' starts_at is its anchor, so a bare starts_at test told a
        // schedule running a weekly show to "add your next date".
        $publicUpcomingBy = fn ($filter) => $filter(DB::table('event_role')
            ->join('events', 'events.id', '=', 'event_role.event_id')
            ->whereIn('event_role.role_id', $ids)
            ->where('events.is_draft', false)
            ->where('events.is_private', false)
            ->where('events.is_internal', false)
            ->where(fn ($q) => EventConstraints::constrainToOccurrencesSince($q, now('UTC'))))
            ->distinct()->pluck('event_role.role_id')->flip();

        // Something upcoming this schedule can sell (branch 1), and something upcoming anyone
        // visiting its page can see (branch 4). Only a curator can have the second without the
        // first, and it was told its page had no upcoming dates while it listed dozens.
        $publicUpcoming = $publicUpcomingBy($owned);
        $listedUpcoming = $publicUpcomingBy($listed);

        $anyEvent = $listed(DB::table('event_role')
            ->join('events', 'events.id', '=', 'event_role.event_id')
            ->whereIn('event_role.role_id', $ids))
            ->distinct()->pluck('event_role.role_id')->flip();

        // Each schedule's soonest upcoming draft, keyed to that event. A page whose only upcoming
        // date is a draft is not empty, it is unpublished, so "add your next date" is the wrong
        // ask - the first event someone saves as a draft got exactly that on day one. Internal
        // events are left out: there is nothing to publish, they are meant to stay off the page.
        $upcomingDraft = $owned(DB::table('event_role')
            ->join('events', 'events.id', '=', 'event_role.event_id')
            ->whereIn('event_role.role_id', $ids)
            ->where('events.is_draft', true)
            ->where('events.is_internal', false)
            // Not a draft a calendar sync is holding back: "Publish your draft event" would open
            // somebody's meeting with its passcode, or an email thread (CalendarArrival).
            ->when(CalendarArrival::tablesReady(), fn ($q) => $q->whereNotExists(fn ($held) => $held
                ->selectRaw('1')->from('calendar_import_holds')->whereColumn('calendar_import_holds.event_id', 'events.id')))
            ->where(fn ($q) => EventConstraints::constrainToOccurrencesSince($q, now('UTC'))))
            ->orderBy('events.starts_at')
            ->get(['event_role.role_id', 'events.id as event_id'])
            ->unique('role_id')
            ->pluck('event_id', 'role_id');

        // is_addon excluded to match Event::tickets(), which the email half goes through: an
        // add-on is not a thing anyone buys on its own, so it is not a ticket type.
        $ticketTypes = fn (bool $paidOnly) => $owned(DB::table('tickets')
            ->join('event_role', 'event_role.event_id', '=', 'tickets.event_id')
            ->join('events', 'events.id', '=', 'tickets.event_id')
            ->whereIn('event_role.role_id', $ids)
            ->where('tickets.is_deleted', false)
            ->where('tickets.is_addon', false)
            ->when($paidOnly, fn ($q) => $q->where('tickets.price', '>', 0)))
            ->distinct()->pluck('event_role.role_id')->flip();

        $withTicketType = $ticketTypes(false);
        $withPaidTicketType = $ticketTypes(true);

        // Schedules with an event that takes registrations. Undated, like the ticket types
        // above: "they know how" is about the schedule, not about its next date. This is the
        // rule SendActivationNudges::dueForNoTicketTypeFree() already has, and branch 1 did not:
        // a free schedule that took sign-ups was still told to add free registration.
        $withRegistration = $owned(DB::table('event_role')
            ->join('events', 'events.id', '=', 'event_role.event_id')
            ->whereIn('event_role.role_id', $ids)
            ->where('events.rsvp_enabled', true))
            ->distinct()->pluck('event_role.role_id')->flip();

        // Schedules with a grandfathered event (events.tickets_grandfathered_at) that is itself
        // still selling: not cancelled, a date to come, and a priced row. Any old stamp was not
        // enough - a free schedule with one grandfathered 2025 event and a NEW priced event that
        // cannot sell got "connect payments" beside the to-do saying those tickets need Pro.
        $grandfatheredSellers = DB::table('events')
            ->whereIn('events.creator_role_id', $ids)
            ->whereNotNull('events.tickets_grandfathered_at')
            ->where('events.is_cancelled', false)
            ->where(fn ($q) => EventConstraints::constrainToOccurrencesSince($q, now('UTC')))
            ->whereExists(fn ($q) => $q->selectRaw('1')
                ->from('tickets')
                ->whereColumn('tickets.event_id', 'events.id')
                ->where('tickets.is_deleted', false)
                ->where('tickets.is_addon', false)
                ->where('tickets.price', '>', 0))
            ->distinct()->pluck('events.creator_role_id')->flip();

        // How many DISTINCT people have asked to be told when each schedule's events go on sale.
        // One query, like the four above: the dashboard renders on every page load.
        //
        // This enriches the copy on branch 1 rather than adding a step type of its own, and that is
        // deliberate. Branch 1 already fires on exactly this population - something upcoming, no way
        // to buy - and then continues, so a new type could never reach them. Saying that real people
        // are waiting is something a generic nudge cannot do; the count is the whole point.
        $interestCounts = $owned(DB::table('event_interests')
            ->join('event_role', 'event_role.event_id', '=', 'event_interests.event_id')
            ->join('events', 'events.id', '=', 'event_interests.event_id')
            ->whereIn('event_role.role_id', $ids)
            ->whereNotNull('event_interests.confirmed_at')
            ->where(fn ($q) => EventConstraints::constrainToOccurrencesSince($q, now('UTC'))))
            ->groupBy('event_role.role_id')
            // selectRaw + an alias, NOT pluck(DB::raw(...)): pluck treats its first argument as a
            // column NAME, so the raw expression is looked up as a property on the result row and
            // throws "Undefined property: stdClass::$email".
            ->selectRaw('event_role.role_id as role_id, COUNT(DISTINCT event_interests.email) as waiting')
            ->pluck('waiting', 'role_id');

        $recentWithoutGallery = $this->recentWithoutGallery($roles);
        // 7) The FAQ row, after the social accounts one: one query for every schedule.
        $faqStep = new FaqStep($roles);

        $user = auth()->user();
        // The canonical check, and what the event form keys the same nudge off. Testing the
        // credential columns by hand missed users.payment_url and read stripe_account_id, which
        // is written when Connect onboarding STARTS rather than when it completes.
        $hasGateway = ! empty(payment_gateways()->connectedFor($user));

        // One query, like the four above: the dashboard renders on every page load. Keyed per
        // (schedule, step) rather than per user, so a schedule created after a dismissal still
        // gets its own suggestion, and a flat set so the branch checks below are plain isset().
        //
        // The or-clause is the exception: a payments dismissal is account-wide (see
        // DismissedNextStep::ACCOUNT_WIDE_STEP_TYPES), so it has to be found even when it was
        // taken on a schedule outside $ids - one since deleted, or simply a different one.
        $dismissedRows = DB::table('dismissed_next_steps')
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->whereIn('role_id', $ids)
                ->orWhereIn('step_type', DismissedNextStep::ACCOUNT_WIDE_STEP_TYPES))
            ->get(['role_id', 'step_type']);

        $dismissed = $dismissedRows->map(fn ($row) => $row->role_id.':'.$row->step_type)->flip();
        $paymentsDismissed = $dismissedRows->contains(fn ($row) => $row->step_type === 'next_step_payments');

        // Read by the dashboard's card (SetupGuide::suggestions()): somebody who has turned a
        // suggestion down before and is being suggested to again is offered the off switch
        // outright. Only this panel's own step types: the network prompt's dismissals share the
        // table and are a different question.
        $this->nextStepsDismissedBefore = $dismissedRows
            ->contains(fn ($row) => in_array($row->step_type, DismissedNextStep::STEP_TYPES, true));

        // The social accounts row (6), for a schedule with something upcoming. A function because
        // it is offered in two places: last of all, and in the slot of a tickets row the owner
        // has already answered.
        $declinedTickets = SetupGuide::declinedTicketsFor($user);
        $skippedSocial = SetupGuide::skippedSocialFor($user);
        $wantsSocial = fn (Role $role) => ! $role->hasSocialAccount()
            && ! isset($dismissed[$role->id.':next_step_social'])
            && $skippedSocial !== (int) $role->id;
        $pushSocial = function (Role $role) use ($items, $wantsSocial) {
            if (! $wantsSocial($role)) {
                return false;
            }

            $items->push([
                'type' => 'next_step_social',
                'count' => 1,
                // The promise to tag is eventschedule.com's own, never another install's.
                'title' => config('app.is_nexus')
                    ? __('messages.next_step_add_social_tag')
                    : __('messages.next_step_add_social'),
                'subtitle' => $role->name,
                'url' => route('role.edit', ['subdomain' => $role->subdomain, 'focus' => 'links-tab-social_links']).'#links-tab-social_links',
                'color' => 'blue',
                'dismiss_schedule' => UrlUtils::encodeId($role->id),
            ]);

            return true;
        };

        foreach ($roles as $role) {
            // 1) Something upcoming and no way to buy: the step that matters most. On a schedule
            // that cannot sell a priced ticket the ask is registration, and one that already
            // takes registrations has answered it (see $withRegistration); a schedule that can
            // sell is still asked for a ticket type, as its email is.
            if (isset($publicUpcoming[$role->id]) && ! isset($withTicketType[$role->id])
                && ! (isset($withRegistration[$role->id]) && ! (new SchedulePlan($role))->canSellPaidTickets())) {
                // A dismissal suppresses the row and the schedule keeps its slot: the continue
                // below still runs. Falling through would replace a dismissed suggestion with
                // the next-best one on the same schedule, which reads as the button not working.
                // The one exception is the social accounts row: a schedule that does not sell
                // (an X here, or "No tickets needed" in the setup guide) is most of the bands and
                // venues there are, and would otherwise never be asked. It is a different
                // question, so the X still reads as working.
                if (isset($dismissed[$role->id.':next_step_tickets']) || $declinedTickets === (int) $role->id) {
                    $pushSocial($role);
                } else {
                    $waiting = (int) ($interestCounts[$role->id] ?? 0);

                    $items->push([
                        'type' => 'next_step_tickets',
                        'count' => 1,
                        // "So people can buy" is not true of a schedule that cannot sell a priced
                        // ticket: on Free the ask is registration or a $0 row, both unlimited.
                        'title' => $waiting > 0
                            ? trans_choice('messages.next_step_add_ticket_type_waiting', $waiting, ['count' => $waiting])
                            : ((new SchedulePlan($role))->canSellPaidTickets()
                                ? __('messages.next_step_add_ticket_type')
                                : __('messages.next_step_add_registration')),
                        'subtitle' => $role->name,
                        'url' => route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']),
                        'color' => 'blue',
                        // Both the dismiss form's payload and the opt-in signal for the row
                        // partial. PendingActions::items() and AdminAlertService never set it,
                        // so their rows render no control.
                        'dismiss_schedule' => UrlUtils::encodeId($role->id),
                        // Read by SetupGuide::withoutCoveredSteps(): a row saying people are
                        // waiting to buy is never hidden behind the guide's own tickets step.
                        'waiting' => $waiting,
                        // The social accounts row would take this row's slot once it is
                        // dismissed: "Dismiss all" answers that one too (dismissAllNextSteps()).
                        'social_behind' => $wantsSocial($role),
                    ]);
                }

                continue;
            }

            // 2) Paid tickets set up with nothing to take the money with. Only where they can
            // actually sell: telling a free schedule to connect a gateway, beside the to-do that
            // says those same tickets cannot be sold, was two contradictory messages at once.
            // A grandfathered event still sells on a free schedule, so it still counts.
            if (isset($withPaidTicketType[$role->id]) && ! $hasGateway
                && ((new SchedulePlan($role))->canSellPaidTickets() || isset($grandfatheredSellers[$role->id]))) {
                // Account-wide, not per schedule: $hasGateway is one gateway for the whole
                // account, so turning this down on any schedule answers it for all of them.
                // Otherwise an owner with five schedules selling tickets says no five times.
                if (! $paymentsDismissed) {
                    $items->push([
                        'type' => 'next_step_payments',
                        'count' => 1,
                        'title' => __('messages.next_step_connect_payments'),
                        'subtitle' => $role->name,
                        'url' => route('profile.edit').'#section-payment-methods',
                        'color' => 'blue',
                        'dismiss_schedule' => UrlUtils::encodeId($role->id),
                    ]);
                }

                continue;
            }

            // 3) Something upcoming that is still a draft: publish it. Before the empty-page
            // branch, which would otherwise read the draft as nothing at all. Unlisted events are
            // deliberately not included: telling someone to publish an event they chose to keep
            // off their schedule page argues with that choice.
            if (! isset($publicUpcoming[$role->id]) && isset($upcomingDraft[$role->id])) {
                if (! isset($dismissed[$role->id.':next_step_publish_event'])) {
                    $items->push([
                        'type' => 'next_step_publish_event',
                        'count' => 1,
                        'title' => __('messages.next_step_publish_event'),
                        'subtitle' => $role->name,
                        'url' => route('event.edit', [
                            'subdomain' => $role->subdomain,
                            'hash' => UrlUtils::encodeId($upcomingDraft[$role->id]),
                        ]),
                        'color' => 'blue',
                        'dismiss_schedule' => UrlUtils::encodeId($role->id),
                    ]);
                }

                continue;
            }

            // 4) An empty page, or one whose dates have all passed. Two step types rather than
            // one, keyed off the same condition that picks the copy: "never published" and "went
            // quiet" are different situations at opposite ends of a schedule's life, and a
            // dismissal is permanent, so folding them together lets a day-one "not ready yet"
            // silence the dormancy nudge on a schedule that later ran and stopped.
            $eventStep = isset($anyEvent[$role->id]) ? 'next_step_next_event' : 'next_step_first_event';

            if (! isset($listedUpcoming[$role->id])) {
                if (! isset($dismissed[$role->id.':'.$eventStep])) {
                    $items->push([
                        'type' => $eventStep,
                        'count' => 1,
                        'title' => isset($anyEvent[$role->id])
                            ? __('messages.next_step_add_next_event')
                            : __('messages.next_step_add_first_event'),
                        'subtitle' => $role->name,
                        'url' => route('event.create', ['subdomain' => $role->subdomain]),
                        'color' => 'blue',
                        'dismiss_schedule' => UrlUtils::encodeId($role->id),
                    ]);
                }

                // Dismissed or not, the schedule keeps its slot, as in the branches above.
                continue;
            }

            // 5) A schedule with nothing more pressing whose event just ended: share its photos.
            // Last, because a page with no upcoming date (4) matters more than photos of the past.
            if (isset($recentWithoutGallery[$role->id]) && ! isset($dismissed[$role->id.':next_step_gallery'])) {
                $recent = $recentWithoutGallery[$role->id];
                $items->push([
                    'type' => 'next_step_gallery',
                    'count' => 1,
                    'title' => __('messages.next_step_add_gallery', ['event' => $recent->name]),
                    'subtitle' => $role->name,
                    'url' => route('event.edit', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($recent->id)]).'#section-gallery',
                    'color' => 'blue',
                    'dismiss_schedule' => UrlUtils::encodeId($role->id),
                ]);

                continue;
            }

            // 6) Nothing more pressing on a schedule with upcoming dates (4 took every schedule
            // without): the accounts Event Schedule can tag it on when it posts about it. A
            // dismissed gallery row keeps its slot while its event is recent, as above.
            if (! isset($recentWithoutGallery[$role->id])) {
                $pushSocial($role) || $faqStep->push($items, $role, isset($dismissed[$role->id.':next_step_faq']));
            }
        }

        // At most one step per schedule already (each branch continues), and a short list is
        // a suggestion while a long one is a chore.
        $priority = [
            'next_step_tickets' => 0,
            'next_step_payments' => 1,
            'next_step_first_event' => 2,
            'next_step_next_event' => 2,
            'next_step_publish_event' => 2,
            'next_step_gallery' => 3,
            'next_step_social' => 4,
            'next_step_faq' => 5,
        ];

        // Each row carries its schedule's face (photo or initial) for the dashboard's card.
        $faces = $roles->mapWithKeys(fn (Role $role) => [UrlUtils::encodeId($role->id) => SetupGuide::face($role)]);

        return $items
            ->sortBy(fn ($item) => $priority[$item['type']] ?? 9)
            ->map(fn ($item) => $item + ($faces[$item['dismiss_schedule']] ?? []))
            ->values();
    }

    /**
     * Each paid schedule's most recent event that ended in the last two weeks without a photo
     * gallery: the moment an organizer has photos to share. One query. Only events the schedule
     * created, since the owning schedule is the one whose plan the gallery follows, and only
     * public one-off dates - a recurring series' gallery is not about one night.
     */
    private function recentWithoutGallery(Collection $roles): Collection
    {
        $proIds = $roles->filter(fn (Role $role) => $role->isPro())->pluck('id');

        return $proIds->isEmpty() ? collect() : DB::table('events')
            ->whereIn('events.creator_role_id', $proIds)
            ->where('events.is_draft', false)
            ->where('events.is_private', false)
            ->where('events.is_internal', false)
            ->whereNull('events.days_of_week')
            ->whereBetween('events.starts_at', [now()->subDays(14), now()->subHours(6)])
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('gallery_images')
                ->whereColumn('gallery_images.event_id', 'events.id')
                ->whereNull('gallery_images.draft_token'))
            ->orderByDesc('events.starts_at')
            ->get(['events.creator_role_id', 'events.id', 'events.name'])
            ->unique('creator_role_id')
            ->keyBy('creator_role_id');
    }
}
