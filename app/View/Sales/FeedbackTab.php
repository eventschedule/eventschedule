<?php

namespace App\View\Sales;

use App\Models\Event;
use App\Models\EventFeedback;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The Feedback tab of /sales, which the page fetches on its own: the answers, the averages and the
 * queue of requests still to go out. A page view-model of the Sales tab, moved from
 * SaleAdminController::getFeedbackData() with its body unchanged but for the user and the two sort
 * values, which the door now reads and passes in (docs/REFACTOR_PLAN.md, Stage 4). The sort is still
 * checked against its own list here.
 */
final class FeedbackTab
{
    public function load(User $user, $sortBy, string $sortDir)
    {
        // --- Submitted feedback (existing) ---
        $allowedSortColumns = ['rating', 'created_at', 'event_date', 'event_name', 'attendee_name'];
        if (! in_array($sortBy, $allowedSortColumns)) {
            $sortBy = 'created_at';
        }

        $feedbacks = $this->feedbacks($user, $sortBy, $sortDir);
        [$feedbackCount, $averageRating, $responseRate] = $this->averages($user);

        [$pendingGroups, $nextSendAt] = $this->pendingGroups($user);
        $pendingCount = $pendingGroups->sum('count');
        $readyToSendCount = $pendingGroups->filter(fn ($g) => $g->estimated_send_at->isPast())->sum('count');

        [$awaitingSales, $awaitingCount] = $this->awaiting($user);
        $excludedCount = $this->excludedCount($pendingGroups, $awaitingSales);

        return compact(
            'feedbacks', 'feedbackCount', 'averageRating', 'responseRate', 'sortBy', 'sortDir',
            'pendingGroups', 'pendingCount', 'readyToSendCount', 'nextSendAt',
            'awaitingSales', 'awaitingCount',
            'excludedCount'
        );
    }

    /** The answers people have sent, a page of them in the order asked for. */
    private function feedbacks(User $user, string $sortBy, string $sortDir)
    {
        $feedbackQuery = EventFeedback::whereHas('event', fn ($q) => $q->managedBy($user))
            ->whereHas('sale', fn ($q) => $q->where('is_deleted', false))
            ->with(['event', 'sale']);

        if ($sortBy === 'event_name') {
            $feedbackQuery->orderBy(
                Event::select('name')->whereColumn('events.id', 'event_feedbacks.event_id'),
                $sortDir
            );
        } elseif ($sortBy === 'attendee_name') {
            $feedbackQuery->orderBy(
                Sale::select('name')->whereColumn('sales.id', 'event_feedbacks.sale_id'),
                $sortDir
            );
        } else {
            $feedbackQuery->orderBy($sortBy, $sortDir);
        }

        return $feedbackQuery->paginate(50, ['*'], 'feedback_page')->withQueryString();
    }

    /** How many answered, what they rated on average, and what share of the people asked that is. */
    private function averages(User $user): array
    {
        $stats = EventFeedback::whereHas('event', fn ($q) => $q->managedBy($user))
            ->whereHas('sale', fn ($q) => $q->where('is_deleted', false)->where('status', 'paid'))
            ->selectRaw('COUNT(*) as feedback_count, AVG(rating) as avg_rating')
            ->first();

        $feedbackCount = $stats->feedback_count; // @phpstan-ignore property.notFound (an alias the query selects)
        $averageRating = $stats->avg_rating ? round($stats->avg_rating, 1) : null; // @phpstan-ignore property.notFound (an alias the query selects)

        $totalEligibleSales = Sale::where('status', 'paid')
            ->where('is_deleted', false)
            ->where(function ($q) {
                $q->where(fn ($q2) => $q2->whereNotNull('feedback_sent_at')->where('feedback_sent_at', '>', '2000-01-02'))
                    ->orWhereHas('feedback');
            })
            ->whereHas('event', fn ($q) => $q->managedBy($user))
            ->count();

        $responseRate = $totalEligibleSales > 0 ? round(($feedbackCount / $totalEligibleSales) * 100) : 0;

        return [$feedbackCount, $averageRating, $responseRate];
    }

    /** The requests still to go out, a group for each event and date, with the time of the next one. */
    private function pendingGroups(User $user): array
    {
        // --- Pending sales (eligible but not yet sent) ---
        $pendingSales = Sale::where('status', 'paid')
            ->where('is_deleted', false)
            ->whereNull('feedback_sent_at')
            ->whereDoesntHave('feedback')
            ->where(fn ($q) => $q->whereNull('group_id')->orWhereColumn('group_id', 'id'))
            ->excludeTestEmails()
            ->whereHas('event', fn ($q) => $q->managedBy($user))
            ->with(['event.creatorRole'])
            ->get();

        // Pre-load these sales' roles by subdomain for eligibility checks (mirrors SendFeedbackRequests command)
        $rolesBySubdomain = Role::where('is_deleted', false)
            ->whereIn('subdomain', $pendingSales->pluck('subdomain')->unique())
            ->with(['subscriptions', 'user'])->get()
            ->filter(fn ($r) => $r->isPro())->keyBy('subdomain');

        $pendingGroups = collect();
        $nextSendAt = null;

        foreach ($pendingSales as $sale) {
            $estimatedSendAt = $this->estimatedSendAt($sale, $rolesBySubdomain);
            if (! $estimatedSendAt) {
                continue;
            }

            $event = $sale->event;
            $groupKey = $event->id.'-'.($sale->event_date ?? 'default');

            if (! $pendingGroups->has($groupKey)) {
                $pendingGroups[$groupKey] = (object) [
                    'event_name' => $event->name,
                    'event_date' => $sale->event_date,
                    'estimated_send_at' => $estimatedSendAt,
                    'count' => 0,
                    'sales' => collect(),
                ];
            }

            $pendingGroups[$groupKey]->count++;
            if ($pendingGroups[$groupKey]->sales->count() < 100) {
                $pendingGroups[$groupKey]->sales->push($sale);
            }

            if (! $nextSendAt || $estimatedSendAt->lt($nextSendAt)) {
                $nextSendAt = $estimatedSendAt;
            }
        }

        $pendingGroups = $pendingGroups->sortBy('estimated_send_at')->values();

        return [$pendingGroups, $nextSendAt];
    }

    /** When a sale's request will go out, or null when its buyer will not be asked. */
    private function estimatedSendAt(Sale $sale, Collection $rolesBySubdomain): ?Carbon
    {
        $event = $sale->event;
        if (! $event) {
            return null;
        }

        // Resolve role from sale's subdomain (same as command)
        $saleRole = $rolesBySubdomain->get($sale->subdomain);
        if (! $saleRole) {
            return null;
        }

        if (is_demo_role($saleRole)) {
            return null;
        }

        // Check email sending capability (same as command)
        if (config('app.hosted')) {
            if (! $saleRole->hasEmailSettings()) {
                return null;
            }
        } else {
            $mailer = config('mail.default');
            if (in_array($mailer, ['log', 'array'])) {
                return null;
            }
        }

        // Check feedback enabled using event's own setting or role fallback
        if (! is_null($event->feedback_enabled)) {
            if (! $event->feedback_enabled) {
                return null;
            }
        } else {
            if (! $saleRole->feedback_enabled) {
                return null;
            }
        }

        $endDateTime = $event->getEndDateTime($sale->event_date, true, $event->scheduleTimezone());
        if ($endDateTime->isFuture() || $endDateTime->copy()->addDays(30)->isPast()) {
            return null;
        }

        $delayHours = (int) ($saleRole->feedback_delay_hours ?? 24);
        $estimatedSendAt = $endDateTime->copy()->addHours($delayHours);

        // Ceil to next hour boundary (cron runs hourly)
        if ($estimatedSendAt->minute > 0 || $estimatedSendAt->second > 0) {
            $estimatedSendAt->startOfHour()->addHour();
        }

        return $estimatedSendAt;
    }

    /** The latest people asked who have not answered, and how many they are in all. */
    private function awaiting(User $user): array
    {
        // --- Sent awaiting response (exclude cancelled with sentinel date) ---
        $awaitingQuery = Sale::where('status', 'paid')
            ->where('is_deleted', false)
            ->whereNotNull('feedback_sent_at')
            ->where('feedback_sent_at', '>', '2000-01-02')
            ->whereDoesntHave('feedback')
            ->whereHas('event', fn ($q) => $q->managedBy($user));

        $awaitingCount = $awaitingQuery->count();

        $awaitingSales = (clone $awaitingQuery)
            ->with('event')
            ->orderByDesc('feedback_sent_at')
            ->limit(50)
            ->get();

        return [$awaitingSales, $awaitingCount];
    }

    /**
     * Sales of the events above whose buyer will never be asked: no real address, or a later ticket of one order.
     */
    private function excludedCount(Collection $pendingGroups, Collection $awaitingSales): int
    {
        // --- Excluded count (for debugging) ---
        // Only count exclusions for events that have feedback enabled
        $feedbackEnabledEventIds = $pendingGroups->flatMap(fn ($g) => $g->sales->pluck('event_id'))
            ->merge($awaitingSales->pluck('event_id'))
            ->unique();

        $excludedCount = 0;
        if ($feedbackEnabledEventIds->isNotEmpty()) {
            $excludedCount = Sale::where('status', 'paid')
                ->where('is_deleted', false)
                ->whereNull('feedback_sent_at')
                ->whereDoesntHave('feedback')
                ->whereIn('event_id', $feedbackEnabledEventIds)
                ->where(function ($q) {
                    $q->whereNull('email')
                        ->orWhere('email', '')
                        ->orWhere('email', 'like', '%@example.com')
                        ->orWhere('email', 'like', '%@example.org')
                        ->orWhere('email', 'like', '%@example.net')
                        ->orWhere('email', 'like', '%@test.com')
                        ->orWhere('email', 'like', '%@test.org')
                        ->orWhere('email', 'like', '%@test.net')
                        ->orWhere('email', 'like', '%@localhost')
                        ->orWhere(function ($q2) {
                            $q2->whereNotNull('group_id')
                                ->whereColumn('group_id', '!=', 'id');
                        });
                })
                ->count();
        }

        return $excludedCount;
    }
}
