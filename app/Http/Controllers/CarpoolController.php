<?php

namespace App\Http\Controllers;

use App\Actions\Carpools\ApproveRideRequest;
use App\Actions\Carpools\CancelRide;
use App\Actions\Carpools\CancelRideRequest;
use App\Actions\Carpools\ChangeRideSpots;
use App\Actions\Carpools\DeclineRideRequest;
use App\Actions\Carpools\OfferRide;
use App\Actions\Carpools\OfferRideInput;
use App\Actions\Carpools\RequestRide;
use App\Actions\Carpools\RideRefused;
use App\Http\Requests\CarpoolOfferRequest;
use App\Http\Requests\CarpoolReportRequest;
use App\Http\Requests\CarpoolReviewRequest;
use App\Models\CarpoolOffer;
use App\Models\CarpoolReport;
use App\Models\CarpoolRequest;
use App\Models\CarpoolReview;
use App\Models\Event;
use App\Models\User;
use App\Services\Schedules\ScheduleAccess;
use App\Utils\UrlUtils;
use App\View\Events\CarpoolPage;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class CarpoolController extends Controller
{
    protected function resolveEventAndRole($subdomain, $event_hash)
    {
        // A deleted schedule, or an unpublished one to anybody outside it, answers as an unknown
        // subdomain does: its ride board used to render, event and riders included.
        $role = ScheduleAccess::findForGuestOrFail($subdomain);

        if (! $role->isPro() || ! $role->carpool_enabled) {
            abort(404);
        }

        $event_id = UrlUtils::decodeId($event_hash);
        $event = Event::with('roles')->findOrFail($event_id);

        if (! $event->roles()->wherePivot('role_id', $role->id)->wherePivot('is_accepted', true)->exists()) {
            abort(404);
        }

        // Draft and internal events are members-only (internal reuses the is_draft gate); unlisted
        // events need membership or an unlocked password. Without this, the carpool page would expose
        // a hidden event's name, date, and participants to anyone with the (enumerable) event hash.
        $user = auth()->user();
        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());

        if ($event->isMembersOnly() && ! $isMemberOrAdmin) {
            abort(404);
        }
        if ($event->is_private && ! $isMemberOrAdmin
            && ! ($event->isPasswordProtected() && session()->has('event_password_'.$event->id))) {
            abort(404);
        }

        return [$role, $event];
    }

    private function signedIn(): User
    {
        return auth()->user() ?? abort(403);
    }

    /** The ride of that id, on this event's board. */
    private function rideTo(Event $event, $offer_hash): CarpoolOffer
    {
        $offer = CarpoolOffer::findOrFail(UrlUtils::decodeId($offer_hash));

        if ($offer->event_id !== $event->id) {
            abort(404);
        }

        return $offer;
    }

    /** The night the ride is for has ended. */
    private function isOver(Event $event, CarpoolOffer $offer): bool
    {
        $endDateTime = $event->getEndDateTime($offer->event_date?->format('Y-m-d'), true, $event->scheduleTimezone());

        return $endDateTime && $endDateTime->isPast();
    }

    public function index(Request $request, $subdomain, $event_hash, $date = null)
    {
        [$role, $event] = $this->resolveEventAndRole($subdomain, $event_hash);

        $user = auth()->user();

        $isRecurring = (bool) $event->days_of_week;

        // A series needs a real calendar date, not just the shape of one: the route only
        // constrains {date} to \d{4}-\d{2}-\d{2}, which 2026-13-45 satisfies and Carbon::parse()
        // below throws on - a 500. An impossible date is answered like a missing one.
        if ($isRecurring && ! Event::isOccurrenceDate($date)) {
            abort(404);
        }

        if (! $isRecurring && $date) {
            abort(404);
        }

        if ($isRecurring && ! $event->matchesDate(Carbon::parse($date), $event->scheduleTimezone())) {
            abort(404);
        }

        return view('carpool.index', (new CarpoolPage)->build($role, $event, $date, $user));
    }

    public function agreeDisclaimer(Request $request, $subdomain, $event_hash)
    {
        [$role, $event] = $this->resolveEventAndRole($subdomain, $event_hash);

        $user = $this->signedIn();

        $request->validate([
            'agree' => ['required', 'accepted'],
        ]);

        $user->carpool_agreed_at = now();
        $user->save();

        return redirect()->back()->with('success', __('messages.carpool_disclaimer_agreed'));
    }

    public function storeOffer(CarpoolOfferRequest $request, $subdomain, $event_hash, OfferRide $offerRide)
    {
        [$role, $event] = $this->resolveEventAndRole($subdomain, $event_hash);

        $user = $this->signedIn();

        if (! $user->hasAgreedToCarpool()) {
            return redirect()->back()->with('error', __('messages.carpool_must_agree'));
        }

        $isRecurring = (bool) $event->days_of_week;
        $eventDate = $request->input('event_date');

        if ($isRecurring && ! $eventDate) {
            return redirect()->back()->with('error', __('messages.carpool_date_required'));
        }

        if ($isRecurring && $eventDate && ! $event->matchesDate(Carbon::parse($eventDate), $event->scheduleTimezone())) {
            return redirect()->back()->with('error', __('messages.carpool_invalid_date'));
        }

        $direction = $request->input('direction');

        // Check timing
        $startDateTime = $event->getStartDateTime($eventDate, true, $event->scheduleTimezone());
        $endDateTime = $event->getEndDateTime($eventDate, true, $event->scheduleTimezone());

        if (in_array($direction, ['to_event', 'round_trip']) && $startDateTime && $startDateTime->isPast()) {
            return redirect()->back()->with('error', __('messages.carpool_event_started'));
        }

        if ($direction === 'from_event' && $endDateTime && $endDateTime->isPast()) {
            return redirect()->back()->with('error', __('messages.carpool_event_ended'));
        }

        $offered = $offerRide->handle(new OfferRideInput(
            event: $event,
            role: $role,
            driver: $user,
            direction: $direction,
            eventDate: $isRecurring ? $eventDate : null,
            city: $request->input('city'),
            departureTime: $request->input('departure_time'),
            meetingPoint: $request->input('meeting_point'),
            totalSpots: (int) $request->input('total_spots'),
            note: $request->input('note'),
        ));

        if ($offered instanceof RideRefused) {
            return redirect()->back()->with('error', $offered->code === RideRefused::ALREADY_OFFERED
                ? __('messages.carpool_duplicate_offer')
                : __('messages.error'));
        }

        session(['has_carpool_activity' => true]);

        return redirect()->back()->with('success', __('messages.carpool_offer_created'));
    }

    public function cancelOffer(Request $request, $subdomain, $event_hash, $offer_hash, CancelRide $cancelRide)
    {
        [$role, $event] = $this->resolveEventAndRole($subdomain, $event_hash);

        $user = $this->signedIn();

        $offer = $this->rideTo($event, $offer_hash);

        if ($offer->user_id !== $user->id) {
            abort(403);
        }

        if ($this->isOver($event, $offer)) {
            return redirect()->back()->with('error', __('messages.carpool_event_ended'));
        }

        if ($cancelRide->handle($offer, $event, $role)) {
            return redirect()->back()->with('error', __('messages.carpool_offer_not_available'));
        }

        return redirect()->back()->with('success', __('messages.carpool_offer_cancelled'));
    }

    public function updateSpots(Request $request, $subdomain, $event_hash, $offer_hash, ChangeRideSpots $changeSpots)
    {
        [$role, $event] = $this->resolveEventAndRole($subdomain, $event_hash);

        $user = $this->signedIn();

        $offer = $this->rideTo($event, $offer_hash);

        if ($offer->user_id !== $user->id) {
            abort(403);
        }

        if ($this->isOver($event, $offer)) {
            return redirect()->back()->with('error', __('messages.carpool_event_ended'));
        }

        if ($offer->status !== 'active') {
            return redirect()->back()->with('error', __('messages.carpool_offer_not_available'));
        }

        $request->validate([
            'total_spots' => ['required', 'integer', 'min:1', 'max:10'],
        ]);

        $refused = $changeSpots->handle($offer, (int) $request->input('total_spots'));

        if ($refused) {
            return redirect()->back()->with('error', $refused->code === RideRefused::BELOW_APPROVED
                ? __('messages.carpool_spots_below_approved')
                : __('messages.carpool_offer_not_available'));
        }

        return redirect()->back()->with('success', __('messages.carpool_spots_updated'));
    }

    public function requestRide(Request $request, $subdomain, $event_hash, $offer_hash, RequestRide $requestRide)
    {
        [$role, $event] = $this->resolveEventAndRole($subdomain, $event_hash);

        $user = $this->signedIn();

        if (! $user->hasAgreedToCarpool()) {
            return redirect()->back()->with('error', __('messages.carpool_must_agree'));
        }

        $offer = $this->rideTo($event, $offer_hash);

        if ($offer->user_id === $user->id) {
            return redirect()->back()->with('error', __('messages.carpool_cannot_request_own'));
        }

        if ($offer->status !== 'active') {
            return redirect()->back()->with('error', __('messages.carpool_offer_not_available'));
        }

        $direction = $offer->direction;

        if (in_array($direction, ['to_event', 'round_trip'])) {
            $startDateTime = $event->getStartDateTime($offer->event_date?->format('Y-m-d'), true, $event->scheduleTimezone());
            if ($startDateTime && $startDateTime->isPast()) {
                return redirect()->back()->with('error', __('messages.carpool_event_started'));
            }
        } else {
            if ($this->isOver($event, $offer)) {
                return redirect()->back()->with('error', __('messages.carpool_event_ended'));
            }
        }

        $request->validate([
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        $refused = $requestRide->handle($offer, $event, $role, $user, $request->input('message'));

        if ($refused) {
            return redirect()->back()->with('error', match ($refused->code) {
                RideRefused::ALREADY_REQUESTED => __('messages.carpool_already_requested'),
                RideRefused::NOT_ACTIVE => __('messages.carpool_offer_not_available'),
                RideRefused::FULL => __('messages.carpool_offer_full'),
                default => __('messages.error'),
            });
        }

        session(['has_carpool_activity' => true]);

        return redirect()->back()->with('success', __('messages.carpool_request_sent'));
    }

    public function cancelRequest(Request $request, $subdomain, $event_hash, $request_hash, CancelRideRequest $cancelRequest)
    {
        [$role, $event] = $this->resolveEventAndRole($subdomain, $event_hash);

        $user = $this->signedIn();

        $carpoolRequest = CarpoolRequest::with('offer')->findOrFail(UrlUtils::decodeId($request_hash));

        if ($carpoolRequest->offer->event_id !== $event->id) {
            abort(404);
        }

        if ($carpoolRequest->user_id !== $user->id) {
            abort(403);
        }

        if ($this->isOver($event, $carpoolRequest->offer)) {
            return redirect()->back()->with('error', __('messages.carpool_event_ended'));
        }

        if ($cancelRequest->handle($carpoolRequest, $event, $role)) {
            return redirect()->back()->with('error', __('messages.carpool_request_already_cancelled'));
        }

        return redirect()->back()->with('success', __('messages.carpool_request_cancelled'));
    }

    public function approveRequest(Request $request, $subdomain, $event_hash, $offer_hash, $request_hash, ApproveRideRequest $approveRequest)
    {
        [$role, $event] = $this->resolveEventAndRole($subdomain, $event_hash);

        $user = $this->signedIn();

        $offer = $this->rideTo($event, $offer_hash);

        if ($offer->user_id !== $user->id) {
            abort(403);
        }

        if ($this->isOver($event, $offer)) {
            return redirect()->back()->with('error', __('messages.carpool_event_ended'));
        }

        $carpoolRequest = CarpoolRequest::findOrFail(UrlUtils::decodeId($request_hash));

        if ($carpoolRequest->carpool_offer_id !== $offer->id) {
            abort(404);
        }

        $refused = $approveRequest->handle($carpoolRequest, $offer, $event, $role);

        if ($refused) {
            return redirect()->back()->with('error', match ($refused->code) {
                RideRefused::NOT_ACTIVE => __('messages.carpool_offer_cancelled'),
                RideRefused::FULL => __('messages.carpool_offer_full'),
                default => __('messages.carpool_request_not_pending'),
            });
        }

        return redirect()->back()->with('success', __('messages.carpool_request_approved'));
    }

    public function declineRequest(Request $request, $subdomain, $event_hash, $offer_hash, $request_hash, DeclineRideRequest $declineRequest)
    {
        [$role, $event] = $this->resolveEventAndRole($subdomain, $event_hash);

        $user = $this->signedIn();

        $offer = $this->rideTo($event, $offer_hash);

        if ($offer->user_id !== $user->id) {
            abort(403);
        }

        if ($this->isOver($event, $offer)) {
            return redirect()->back()->with('error', __('messages.carpool_event_ended'));
        }

        $carpoolRequest = CarpoolRequest::findOrFail(UrlUtils::decodeId($request_hash));

        if ($carpoolRequest->carpool_offer_id !== $offer->id) {
            abort(404);
        }

        if ($declineRequest->handle($carpoolRequest, $offer, $event, $role)) {
            return redirect()->back()->with('error', __('messages.carpool_request_not_pending'));
        }

        return redirect()->back()->with('success', __('messages.carpool_request_declined'));
    }

    public function storeReview(CarpoolReviewRequest $request, $subdomain, $event_hash, $offer_hash)
    {
        [$role, $event] = $this->resolveEventAndRole($subdomain, $event_hash);

        $user = $this->signedIn();

        $offer = $this->rideTo($event, $offer_hash);

        // Check event has ended
        $endDateTime = $event->getEndDateTime($offer->event_date?->format('Y-m-d'), true, $event->scheduleTimezone());
        if (! $endDateTime || $endDateTime->isFuture()) {
            return redirect()->back()->with('error', __('messages.carpool_review_not_yet'));
        }

        // User must be a participant (driver or approved rider)
        $isDriver = $offer->user_id === $user->id;
        $isApprovedRider = $offer->approvedRequests->contains('user_id', $user->id);

        if (! $isDriver && ! $isApprovedRider) {
            abort(403);
        }

        // Determine who is being reviewed
        $reviewedUserId = UrlUtils::decodeId($request->input('reviewed_user_id'));

        if (! $reviewedUserId) {
            abort(404);
        }

        // Validate reviewed user is a participant
        if ($isDriver) {
            // Driver can review approved riders
            if (! $offer->approvedRequests->contains('user_id', $reviewedUserId)) {
                abort(403);
            }
        } else {
            // Rider can review the driver
            if ($reviewedUserId !== $offer->user_id) {
                abort(403);
            }
        }

        try {
            CarpoolReview::create([
                'carpool_offer_id' => $offer->id,
                'reviewer_user_id' => $user->id,
                'reviewed_user_id' => $reviewedUserId,
                'rating' => $request->input('rating'),
                'comment' => $request->input('comment'),
            ]);
        } catch (QueryException $e) {
            report($e);

            if ($e->errorInfo[1] == 1062) {
                return redirect()->back()->with('error', __('messages.carpool_already_reviewed'));
            }

            return redirect()->back()->with('error', __('messages.error'));
        }

        return redirect()->back()->with('success', __('messages.carpool_review_submitted'));
    }

    public function report(CarpoolReportRequest $request, $subdomain, $event_hash, $offer_hash, $user_hash)
    {
        [$role, $event] = $this->resolveEventAndRole($subdomain, $event_hash);

        $user = $this->signedIn();

        $offer = $this->rideTo($event, $offer_hash);

        $reporterIsDriver = $offer->user_id === $user->id;
        $reporterIsApprovedRider = $offer->approvedRequests->contains('user_id', $user->id);
        if (! $reporterIsDriver && ! $reporterIsApprovedRider) {
            abort(403);
        }

        $reportedUserId = UrlUtils::decodeId($user_hash);

        if (! $reportedUserId) {
            abort(404);
        }

        if ($reportedUserId === $user->id) {
            abort(403);
        }

        $isDriver = $offer->user_id === $reportedUserId;
        $isApprovedRider = $offer->approvedRequests->contains('user_id', $reportedUserId);
        if (! $isDriver && ! $isApprovedRider) {
            abort(403);
        }

        try {
            CarpoolReport::create([
                'reporter_user_id' => $user->id,
                'reported_user_id' => $reportedUserId,
                'carpool_offer_id' => $offer->id,
                'reason' => $request->input('reason'),
            ]);
        } catch (QueryException $e) {
            report($e);

            if ($e->errorInfo[1] == 1062) {
                return redirect()->back()->with('error', __('messages.carpool_already_reported'));
            }

            return redirect()->back()->with('error', __('messages.error'));
        }

        return redirect()->back()->with('success', __('messages.carpool_report_submitted'));
    }

    public function adminRemoveOffer(Request $request, $subdomain, $offer_hash, CancelRide $cancelRide)
    {
        $offer = CarpoolOffer::with(['event', 'role'])->findOrFail(UrlUtils::decodeId($offer_hash));

        if ($request->user()->cannot('update', $offer->event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $cancelRide->handle($offer, $offer->event, $offer->role, byOrganizer: true);

        // The event form's own fragment for this tab: back() alone lands on the form's first section.
        return redirect()->to(url()->previous().'#section-carpool')->with('message', __('messages.carpool_offer_removed'));
    }

    public function adminDismissReport(Request $request, $subdomain, $report_hash)
    {
        $report = CarpoolReport::with('offer.event')->findOrFail(UrlUtils::decodeId($report_hash));

        if ($request->user()->cannot('update', $report->offer->event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $report->delete();

        return redirect()->to(url()->previous().'#section-carpool')->with('message', __('messages.carpool_report_dismissed'));
    }

    public function myCarpools(Request $request)
    {
        $user = $this->signedIn();

        $myOffers = CarpoolOffer::where('user_id', $user->id)
            ->with(['event.roles', 'role', 'approvedRequests', 'pendingRequests'])
            ->orderBy('created_at', 'desc')
            ->get();

        $myRequests = CarpoolRequest::where('user_id', $user->id)
            ->with(['offer.event.roles', 'offer.role', 'offer.user'])
            ->orderBy('created_at', 'desc')
            ->get();

        return view('carpool.my-carpools', compact('user', 'myOffers', 'myRequests'));
    }
}
