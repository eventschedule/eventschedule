<?php

namespace App\Services\Dashboard;

use App\Models\Role;
use App\Services\Schedules\SchedulePlan;
use App\Utils\UrlUtils;
use Illuminate\Support\Collection;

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

    /** What the schedules of this question have and have not, set before any step is offered. */
    private NextStepFacts $facts;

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

        $this->facts = new NextStepFacts($roles, auth()->user());
        $this->nextStepsDismissedBefore = $this->facts->nextStepsDismissedBefore;

        foreach ($roles as $role) {
            if ($this->offerTickets($items, $role)
                || $this->offerPayments($items, $role)
                || $this->offerPublishing($items, $role)
                || $this->offerAnEvent($items, $role)
                || $this->offerGallery($items, $role)) {
                continue;
            }

            // 6) Nothing more pressing on a schedule with upcoming dates (4 took every schedule
            // without): the accounts Event Schedule can tag it on when it posts about it. A
            // dismissed gallery row keeps its slot while its event is recent, as above.
            if (! isset($this->facts->recentWithoutGallery[$role->id])) {
                $this->pushSocial($items, $role) || $this->facts->faqStep->push($items, $role, isset($this->facts->dismissed[$role->id.':next_step_faq']));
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
     * Something upcoming and no way to buy or sign up. True when the schedule's one slot is taken, as in each step below.
     */
    private function offerTickets(Collection $items, Role $role): bool
    {
        // 1) Something upcoming and no way to buy: the step that matters most. On a schedule
        // that cannot sell a priced ticket the ask is registration, and one that already
        // takes registrations has answered it (see $withRegistration). Free entry on everything
        // that is coming up is an answer on any plan: following the advice would undo a working
        // event. It is asked all the same while people are waiting to buy.
        $open = isset($this->facts->openUpcoming[$role->id]) || ! empty($this->facts->interestCounts[$role->id]);
        if (isset($this->facts->publicUpcoming[$role->id]) && $open && ! isset($this->facts->withTicketType[$role->id])
            && ! (isset($this->facts->withRegistration[$role->id]) && ! (new SchedulePlan($role))->canSellPaidTickets())) {
            // A dismissal suppresses the row and the schedule keeps its slot: the continue
            // below still runs. Falling through would replace a dismissed suggestion with
            // the next-best one on the same schedule, which reads as the button not working.
            // The one exception is the social accounts row: a schedule that does not sell
            // (an X here, or "No tickets needed" in the setup guide) is most of the bands and
            // venues there are, and would otherwise never be asked. It is a different
            // question, so the X still reads as working.
            if (isset($this->facts->dismissed[$role->id.':next_step_tickets']) || $this->facts->declinedTickets === (int) $role->id) {
                $this->pushSocial($items, $role);
            } else {
                $waiting = (int) ($this->facts->interestCounts[$role->id] ?? 0);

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
                    // Read by SetupGuideOnPage::withoutCoveredSteps(): a row saying people are
                    // waiting to buy is never hidden behind the guide's own tickets step.
                    'waiting' => $waiting,
                    // The social accounts row would take this row's slot once it is
                    // dismissed: "Dismiss all" answers that one too (dismissAllNextSteps()).
                    'social_behind' => $this->wantsSocial($role),
                ]);
            }

            return true;
        }

        return false;
    }

    /**
     * Priced tickets and no way to take the money.
     */
    private function offerPayments(Collection $items, Role $role): bool
    {
        // 2) Paid tickets set up with nothing to take the money with. Only where they can
        // actually sell: telling a free schedule to connect a gateway, beside the to-do that
        // says those same tickets cannot be sold, was two contradictory messages at once.
        // A grandfathered event still sells on a free schedule, so it still counts.
        if (isset($this->facts->withPaidTicketType[$role->id]) && ! $this->facts->hasGateway
            && ((new SchedulePlan($role))->canSellPaidTickets() || isset($this->facts->grandfatheredSellers[$role->id]))) {
            // Account-wide, not per schedule: $hasGateway is one gateway for the whole
            // account, so turning this down on any schedule answers it for all of them.
            // Otherwise an owner with five schedules selling tickets says no five times.
            if (! $this->facts->paymentsDismissed) {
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

            return true;
        }

        return false;
    }

    /**
     * Something upcoming that only its team can see.
     */
    private function offerPublishing(Collection $items, Role $role): bool
    {
        // 3) Something upcoming that is still a draft: publish it. Before the empty-page
        // branch, which would otherwise read the draft as nothing at all. Unlisted events are
        // deliberately not included: telling someone to publish an event they chose to keep
        // off their schedule page argues with that choice.
        if (! isset($this->facts->publicUpcoming[$role->id]) && isset($this->facts->upcomingDraft[$role->id])) {
            if (! isset($this->facts->dismissed[$role->id.':next_step_publish_event'])) {
                $items->push([
                    'type' => 'next_step_publish_event',
                    'count' => 1,
                    'title' => __('messages.next_step_publish_event'),
                    'subtitle' => $role->name,
                    'url' => route('event.edit', [
                        'subdomain' => $role->subdomain,
                        'hash' => UrlUtils::encodeId($this->facts->upcomingDraft[$role->id]),
                    ]),
                    'color' => 'blue',
                    'dismiss_schedule' => UrlUtils::encodeId($role->id),
                ]);
            }

            return true;
        }

        return false;
    }

    /**
     * A page with nothing upcoming on it.
     */
    private function offerAnEvent(Collection $items, Role $role): bool
    {
        // 4) An empty page, or one whose dates have all passed. Two step types rather than
        // one, keyed off the same condition that picks the copy: "never published" and "went
        // quiet" are different situations at opposite ends of a schedule's life, and a
        // dismissal is permanent, so folding them together lets a day-one "not ready yet"
        // silence the dormancy nudge on a schedule that later ran and stopped.
        $eventStep = isset($this->facts->anyEvent[$role->id]) ? 'next_step_next_event' : 'next_step_first_event';

        if (! isset($this->facts->listedUpcoming[$role->id])) {
            if (! isset($this->facts->dismissed[$role->id.':'.$eventStep])) {
                $items->push([
                    'type' => $eventStep,
                    'count' => 1,
                    'title' => isset($this->facts->anyEvent[$role->id])
                        ? __('messages.next_step_add_next_event')
                        : __('messages.next_step_add_first_event'),
                    'subtitle' => $role->name,
                    'url' => route('event.create', ['subdomain' => $role->subdomain]),
                    'color' => 'blue',
                    'dismiss_schedule' => UrlUtils::encodeId($role->id),
                ]);
            }

            // Dismissed or not, the schedule keeps its slot, as in the branches above.
            return true;
        }

        return false;
    }

    /**
     * A night just over, without its photos.
     */
    private function offerGallery(Collection $items, Role $role): bool
    {
        // 5) A schedule with nothing more pressing whose event just ended: share its photos.
        // Last, because a page with no upcoming date (4) matters more than photos of the past.
        if (isset($this->facts->recentWithoutGallery[$role->id]) && ! isset($this->facts->dismissed[$role->id.':next_step_gallery'])) {
            $recent = $this->facts->recentWithoutGallery[$role->id];
            $items->push([
                'type' => 'next_step_gallery',
                'count' => 1,
                'title' => __('messages.next_step_add_gallery', ['event' => $recent->name]),
                'subtitle' => $role->name,
                'url' => route('event.edit', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($recent->id)]).'#section-gallery',
                'color' => 'blue',
                'dismiss_schedule' => UrlUtils::encodeId($role->id),
            ]);

            return true;
        }

        return false;
    }

    /**
     * The social accounts row (6), for a schedule with something upcoming. A function because
     * it is offered in two places: last of all, and in the slot of a tickets row the owner
     * has already answered.
     */
    private function pushSocial(Collection $items, Role $role): bool
    {
        if (! $this->wantsSocial($role)) {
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
    }

    private function wantsSocial(Role $role): bool
    {
        return ! $role->hasSocialAccount()
            && ! isset($this->facts->dismissed[$role->id.':next_step_social'])
            && $this->facts->skippedSocial !== (int) $role->id;
    }
}
