<?php

namespace App\View\Events;

use App\Models\CarpoolOffer;
use App\Models\CarpoolRequest;
use App\Models\CarpoolReview;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * An event's ride board (carpool.index): the rides on it for one night, what this visitor has
 * offered, asked for and said of the others, and how the people on it are rated.
 */
final class CarpoolPage
{
    public function build(Role $role, Event $event, ?string $date, ?User $user): array
    {
        $isRecurring = (bool) $event->days_of_week;

        $query = CarpoolOffer::where('event_id', $event->id)
            ->where('status', 'active')
            ->with(['user', 'approvedRequests.user', 'pendingRequests.user']);

        if ($isRecurring) {
            $query->where('event_date', $date);
        }

        $offers = $query->orderBy('created_at', 'desc')->get();

        $myOffers = collect();
        $myRequests = collect();
        if ($user) {
            $myOffers = $offers->where('user_id', $user->id);

            $offerIds = $offers->pluck('id');
            $myRequests = CarpoolRequest::where('user_id', $user->id)
                ->whereIn('carpool_offer_id', $offerIds)
                ->whereNot('status', 'cancelled')
                ->get()
                ->keyBy('carpool_offer_id');
        }

        $eventEnded = false;
        $endDateTime = $event->getEndDateTime($date, true, $event->scheduleTimezone());
        if ($endDateTime && $endDateTime->isPast()) {
            $eventEnded = true;
        }

        $myReviews = collect();
        if ($user && $eventEnded) {
            $myReviews = CarpoolReview::where('reviewer_user_id', $user->id)
                ->whereIn('carpool_offer_id', $offers->pluck('id'))
                ->get();
        }

        $carpoolRatings = $this->ratingsOf($offers);

        $fonts = array_unique(array_filter($event->roles->pluck('font_family')->toArray()));

        return compact(
            'role', 'event', 'date', 'offers', 'user', 'fonts',
            'myOffers', 'myRequests', 'isRecurring', 'eventEnded', 'myReviews', 'carpoolRatings'
        );
    }

    /** Each person's average and how many rated them, by user id: drivers and riders, waiting or approved. */
    private function ratingsOf(Collection $offers): array
    {
        // Batch-load carpool ratings to avoid N+1 queries
        $allUserIds = $offers->pluck('user_id');
        foreach ($offers as $offer) {
            $allUserIds = $allUserIds->merge($offer->pendingRequests->pluck('user_id'));
            $allUserIds = $allUserIds->merge($offer->approvedRequests->pluck('user_id'));
        }
        $allUserIds = $allUserIds->unique()->values();

        $carpoolRatings = [];
        if ($allUserIds->isNotEmpty()) {
            $ratingsData = CarpoolReview::selectRaw('reviewed_user_id, AVG(rating) as avg_rating, COUNT(*) as review_count')
                ->whereIn('reviewed_user_id', $allUserIds)
                ->groupBy('reviewed_user_id')
                ->get()
                ->keyBy('reviewed_user_id');

            foreach ($ratingsData as $userId => $data) {
                $carpoolRatings[$userId] = [
                    'rating' => $data->avg_rating, // @phpstan-ignore property.notFound (an alias the query selects)
                    'count' => $data->review_count, // @phpstan-ignore property.notFound (an alias the query selects)
                ];
            }
        }

        return $carpoolRatings;
    }
}
