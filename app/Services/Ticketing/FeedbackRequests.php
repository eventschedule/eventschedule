<?php

namespace App\Services\Ticketing;

use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Whose buyers are asked for feedback after an event, and when: one rule for the hourly run
 * (app:send-feedback-requests), Send now and Cancel all on the Sales page (App\Actions\Ticketing\
 * SendFeedbackRequests, CancelFeedbackRequests) and the count beside them (App\View\Sales\FeedbackTab).
 *
 * A paid sale nobody has asked about yet, once for a group and never for a pass, which is sold on no
 * single night. The schedule it was sold on must be Pro and able to mail; the event's own switch wins
 * over the schedule's; and the event has ended, no more than thirty days ago.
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
        $schedules = $this->schedulesThatAsk($this->sales($user)->distinct()->pluck('subdomain'));

        if ($schedules->isEmpty()) {
            return collect();
        }

        return $this->sales($user)
            ->whereIn('subdomain', $schedules->keys())
            // The end of the event is worked out in its schedule's timezone.
            ->with(['event.creatorRole'])
            ->get()
            ->map(function (Sale $sale) use ($schedules) {
                try {
                    return $this->due($sale, $schedules->get($sale->subdomain));
                } catch (\Throwable $e) {
                    // A sale whose date cannot be read holds up nobody else's.
                    report($e);

                    return null;
                }
            })
            ->filter()
            ->values();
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
     * @param  Collection<int, string>  $subdomains
     * @return Collection<string, Role>
     */
    private function schedulesThatAsk(Collection $subdomains): Collection
    {
        return Role::where('is_deleted', false)
            ->whereIn('subdomain', $subdomains)
            ->with(['subscriptions', 'user'])
            ->get()
            ->filter(fn (Role $role) => $role->isPro() && ! is_demo_role($role) && $this->canMail($role))
            ->keyBy('subdomain');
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
