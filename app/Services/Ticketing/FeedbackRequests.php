<?php

namespace App\Services\Ticketing;

use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Events\LinkRights;
use App\Services\Events\ScheduleForEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Whose buyers are asked for feedback after an event, and when: one rule for the hourly run
 * (app:send-feedback-requests), Send now and Cancel all on the Sales page (App\Actions\Ticketing\
 * SendFeedbackRequests, CancelFeedbackRequests) and the count beside them (App\View\Sales\FeedbackTab).
 *
 * A paid sale nobody has asked about yet, once for a group and never for a pass, which is sold on no
 * single night. The schedule it was sold on asks, or the event's own where that one does not answer
 * for the event (a curator that lists it is not told who came). It must be Pro and able to mail; the
 * event's own switch wins over the schedule's; and the event has ended, no more than thirty days ago.
 */
final class FeedbackRequests
{
    /**
     * The requests waiting to go out, those still inside the wait the schedule chose included.
     *
     * @param  User|null  $user  only for the events this person runs
     * @return Collection<int, FeedbackRequestDue>
     */
    public function waiting(?User $user = null): Collection
    {
        // Which pages the tickets were sold on, and whose events they are for.
        $sold = $this->sales($user)->select('subdomain')
            ->selectSub(Event::select('creator_role_id')->whereColumn('events.id', 'sales.event_id'), 'owner_id')
            ->distinct()->toBase()->get();
        $there = $this->schedulesOf($sold->pluck('subdomain')->unique(), $sold->pluck('owner_id')->filter()->unique());
        $schedules = $there->filter(fn (Role $role) => $role->isPro() && ! is_demo_role($role) && $this->canMail($role));

        if ($schedules->isEmpty()) {
            return collect();
        }

        $sales = $this->sales($user)
            // A page that is no longer there asks nobody.
            ->whereIn('subdomain', $there->pluck('subdomain'))
            ->where(fn ($q) => $q->whereIn('subdomain', $schedules->pluck('subdomain'))
                ->orWhereHas('event', fn ($event) => $event->whereIn('creator_role_id', $schedules->keys())))
            // The end of the event is worked out in its schedule's timezone.
            ->with(['event.creatorRole'])
            ->get();

        $asks = $this->whoAsks($sales);

        return $sales
            ->map(function (Sale $sale) use ($schedules, $asks) {
                try {
                    $role = $schedules->get($asks[$sale->event_id.':'.$sale->subdomain] ?? 0);

                    return $role ? $this->due($sale, $role) : null;
                } catch (\Throwable $e) {
                    // A sale whose date cannot be read holds up nobody else's.
                    report($e);

                    return null;
                }
            })
            ->filter()
            ->values();
    }

    /**
     * The schedule that asks the buyers of each event, for each page its tickets were sold on
     * (ScheduleForEvent::thatSold()). Most were sold on the event's own page, and need no look at
     * the other schedules it is on.
     *
     * @param  Collection<int, Sale>  $sales
     * @return array<string, int|null>
     */
    private function whoAsks(Collection $sales): array
    {
        $pages = $sales->filter(fn (Sale $sale) => $sale->event !== null)->unique(fn (Sale $sale) => $sale->event_id.':'.$sale->subdomain);
        [$own, $elsewhere] = $pages->partition(fn (Sale $sale) => $sale->event->creatorRole && ! $sale->event->creatorRole->is_deleted
            && $sale->event->creatorRole->subdomain === $sale->subdomain);

        /** @var EloquentCollection<int, Event> $events */
        $events = (new EloquentCollection($elsewhere->pluck('event')->all()))->unique()->load('roles');
        LinkRights::load($events);

        $asks = [];
        foreach ($own as $sale) {
            $asks[$sale->event_id.':'.$sale->subdomain] = (int) $sale->event->creator_role_id;
        }
        foreach ($elsewhere as $sale) {
            $asks[$sale->event_id.':'.$sale->subdomain] = (new ScheduleForEvent($sale->event))->thatSold($sale->subdomain)?->id;
        }

        return $asks;
    }

    /** @return Builder<Sale> */
    private function sales(?User $user): Builder
    {
        return Sale::where('status', 'paid')
            ->where('is_deleted', false)
            ->whereNull('feedback_sent_at')
            ->whereDoesntHave('feedback')
            ->whereDoesntHave('saleTickets.ticket', fn ($q) => $q->where('is_pass', true))
            ->where(fn ($q) => $q->whereNull('group_id')->orWhereColumn('group_id', 'id'))
            ->excludeTestEmails()
            ->when($user, fn ($q) => $q->whereHas('event', fn ($event) => $event->managedBy($user)));
    }

    /**
     * @param  Collection<int, string>  $subdomains  the pages the tickets were sold on
     * @param  Collection<int, int>  $owners  the schedules the events are of
     * @return Collection<int, Role>
     */
    private function schedulesOf(Collection $subdomains, Collection $owners): Collection
    {
        return Role::where('is_deleted', false)
            ->where(fn ($q) => $q->whereIn('subdomain', $subdomains)->orWhereIn('id', $owners))
            ->with(['subscriptions', 'user'])
            ->get()
            ->keyBy('id');
    }

    private function canMail(Role $role): bool
    {
        return config('app.hosted')
            ? $role->hasEmailSettings()
            : ! in_array(config('mail.default'), ['log', 'array']);
    }

    private function due(Sale $sale, Role $role): ?FeedbackRequestDue
    {
        $event = $sale->event;

        if (! $event || ! ($event->feedback_enabled ?? $role->feedback_enabled)) {
            return null;
        }

        // The sale's date is the venue's own calendar day, so the end is found in its timezone:
        // otherwise an evening west of UTC ends a day early and is asked about before the show.
        $ended = $event->getEndDateTime($sale->event_date, true, $event->scheduleTimezone());

        if ($ended->isFuture() || $ended->copy()->addDays(30)->isPast()) {
            return null;
        }

        return new FeedbackRequestDue($sale, $event, $role, $ended->copy()->addHours((int) ($role->feedback_delay_hours ?? 24)));
    }
}
