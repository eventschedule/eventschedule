<?php

namespace App\Http\Controllers;

use App\Actions\Events\AcceptEventRequest;
use App\Actions\Events\AcceptEventRequestInput;
use App\Actions\Events\AcceptEventRequestRefused;
use App\Actions\Events\CurateEvent;
use App\Actions\Events\CurateEventInput;
use App\Actions\Events\CurateEventRefused;
use App\Actions\Events\DeclineEventRequest;
use App\Actions\Events\DeclineEventRequestInput;
use App\Actions\Events\GiveEventRights;
use App\Actions\Events\UncurateEvent;
use App\Actions\Events\UncurateEventInput;
use App\Models\Event;
use App\Models\Role;
use App\Queries\Events\PendingRequests;
use App\Services\Events\EventRights;
use App\Services\Schedules\ScheduleAccess;
use App\Utils\UrlUtils;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;

/**
 * Which events a schedule lists: its answers to the events it is asked to take (the Requests tab),
 * the ones a curator puts on its own list, or takes off it, and whether a schedule an event is on has
 * a say over it.
 */
class EventListingController extends Controller
{
    public function accept(Request $request, $subdomain, $hash, AcceptEventRequest $acceptRequest)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $user = $request->user();
        $event_id = UrlUtils::decodeId($hash);
        $role = Role::subdomain($subdomain)->firstOrFail();
        // Scoped to the schedule, not looked up by id alone: isEditor() only answers "do you run
        // THIS schedule", so an unscoped lookup let an editor act on any event whose hash they
        // could produce. Harmless while the only write was updateExistingPivot() (0 rows when the
        // event is not attached), but AcceptEventRequest's appointment block resolves the sale by
        // event_id.
        $event = Event::with(['creatorRole', 'curators'])
            ->whereHas('roles', fn ($q) => $q->where('roles.id', $role->id))
            ->findOrFail($event_id);

        if ($acceptRequest->handle(new AcceptEventRequestInput($event, $role, $user)) instanceof AcceptEventRequestRefused) {
            return $this->redirectAfterRequestDecision($request, $subdomain)
                ->with('error', __('messages.appointments_cannot_approve_past'));
        }

        $role->last_notified_request_count = 0;
        $role->save();

        return $this->redirectAfterRequestDecision($request, $subdomain)
            ->with('message', __('messages.request_accepted'));
    }

    /**
     * Where to land after accepting or declining a request.
     *
     * accept() used to hardcode the schedule tab and ignore `redirect_to` entirely, so an inline
     * Approve on the Appointments > Bookings list would bounce the owner out to the calendar.
     */
    protected function redirectAfterRequestDecision(Request $request, string $subdomain, string $default = 'schedule')
    {
        $target = $request->redirect_to ?: $default;
        // Unrecognised values fall back to the caller's default, which is what decline()'s original
        // if/else did - it treated anything that was not 'schedule' as the requests tab.
        if (! in_array($target, ['appointments', 'requests', 'schedule'], true)) {
            $target = $default;
        }

        return match ($target) {
            'appointments' => redirect()->route('role.view_admin', [
                'subdomain' => $subdomain,
                'tab' => 'appointments',
                'view' => 'bookings',
                'filter' => 'pending',
            ]),
            'requests' => redirect('/'.$subdomain.'/requests'),
            default => redirect('/'.$subdomain.'/schedule'),
        };
    }

    public function decline(Request $request, $subdomain, $hash, DeclineEventRequest $declineRequest)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $user = $request->user();
        $event_id = UrlUtils::decodeId($hash);
        $role = Role::subdomain($subdomain)->firstOrFail();
        // Scoped to the schedule - see accept(). Declining reaches further than accepting: it
        // cancels the sale, frees the slot, drops the event from the owner's synced calendar and
        // mails their guest, so an unscoped lookup let any editor do that to another schedule.
        $event = Event::with(['creatorRole', 'curators'])
            ->whereHas('roles', fn ($q) => $q->where('roles.id', $role->id))
            ->findOrFail($event_id);

        $declineRequest->handle(new DeclineEventRequestInput($event, $role, $user));

        $role->last_notified_request_count = 0;
        $role->save();

        return $this->redirectAfterRequestDecision($request, $subdomain, 'requests')
            ->with('message', __('messages.request_declined'));
    }

    public function acceptAll(Request $request, $subdomain, AcceptEventRequest $acceptRequest)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $user = $request->user();
        $role = Role::subdomain($subdomain)->firstOrFail();

        // Get all pending events for this role, with their makers: RequestDecisionNotice asks
        // for each one's, which was one query per event.
        $pendingEvents = PendingRequests::events($role)
            ->with(['creatorRole', 'user'])
            ->get();

        $acceptedCount = 0;
        $skippedPastCount = 0;

        foreach ($pendingEvents as $event) {
            // A booking whose time has passed is skipped rather than aborting the batch: one that
            // returned to pending (a guest move on an approval-required type does that) can go
            // stale in this list.
            if ($acceptRequest->handle(new AcceptEventRequestInput($event, $role, $user)) instanceof AcceptEventRequestRefused) {
                $skippedPastCount++;

                continue;
            }

            $acceptedCount++;
        }

        $role->last_notified_request_count = 0;
        $role->save();

        $redirect = redirect('/'.$subdomain.'/requests')
            ->with('message', __('messages.all_requests_accepted', ['count' => $acceptedCount]));

        // Say so rather than silently doing less than the button's count promised. trans_choice, not
        // __(): the string is pluralised, and __() would render the raw "{1} …|[2,*] …" syntax.
        if ($skippedPastCount > 0) {
            $redirect->with('error', trans_choice(
                'messages.appointments_skipped_past',
                $skippedPastCount,
                ['count' => $skippedPastCount]
            ));
        }

        return $redirect;
    }

    /**
     * Let the people who run a schedule the event is on have a say over it too, where the event was
     * put on that schedule before anybody ran it. Only the event's own people decide that.
     */
    public function giveAccess(Request $request, $subdomain, $hash, $schedule_hash, GiveEventRights $giveRights)
    {
        $event = Event::with('roles')->findOrFail(UrlUtils::decodeId($hash));

        if (! (new EventRights($request->user()))->runsEvent($event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $schedule = $giveRights->handle($event, (int) UrlUtils::decodeId($schedule_hash), $request->user());

        return redirect()->route('event.edit', ['subdomain' => $subdomain, 'hash' => $hash])
            ->with('message', $schedule ? __('messages.event_access_given', ['name' => $schedule->name]) : __('messages.event_access_nothing_to_give'));
    }

    public function curate(Request $request, $subdomain, $hash, CurateEvent $curateEvent)
    {
        $event_id = UrlUtils::decodeId($hash);
        $event = Event::findOrFail($event_id);

        // A deleted schedule, or an unpublished one to anybody outside it, answers as an unknown
        // subdomain does.
        $role = ScheduleAccess::findForGuestOrFail($subdomain);

        if ($event->isMembersOnly() || $event->is_private) {
            // Who may reach a hidden event here: a member of a schedule the event is ON, or an
            // admin. Membership of $subdomain says nothing about the event, since that is the
            // schedule it would be added TO. Asked that way, anybody who runs a curator could add
            // another schedule's draft, or a booking the API had listed, to it, and then see it
            // there as one of its members.
            $user = auth()->user();
            $isEventMemberOrAdmin = $user
                && ($user->isAdmin() || $event->roles->contains(fn ($r) => $user->isMember($r->subdomain)));

            // A draft or a booking answers as an unknown event does: this is the exception
            // findOrFail() above throws for an id that matches nothing, so the JSON the import page
            // reads is that one's too, where abort(404) sent a different body.
            if ($event->isMembersOnly() && ! $isEventMemberOrAdmin) {
                throw (new ModelNotFoundException)->setModel(Event::class, [$event->id]);
            }

            // An unlisted event only by its own people, and never onto another schedule.
            if ($event->is_private && (! $isEventMemberOrAdmin || ! $event->roles->contains('id', $role->id))) {
                abort(404);
            }
        }

        // Check if the user is authorized to curate events for this role
        if ((! auth()->user() || ! auth()->user()->isEditor($subdomain)) && ! (new ScheduleAccess($role))->acceptEventRequests()) {
            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.not_authorized'),
                ], 403);
            }

            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $refused = $curateEvent->handle(new CurateEventInput(
            event: $event,
            role: $role,
            byEditor: auth()->user() && auth()->user()->isEditor($subdomain),
        ));

        // A venue or an event schedule is answered as a caller who may not add to it is, above.
        if ($refused?->code === CurateEventRefused::NOT_A_CURATOR) {
            if ($request->ajax()) {
                return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
            }

            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if ($refused?->code === CurateEventRefused::ALREADY_LISTED) {
            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.event_already_curated'),
                ], 400);
            }

            return redirect()->back()->with('error', __('messages.event_already_curated'));
        }

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => __('messages.event_added_to_schedule'),
                'event_url' => $event->getGuestUrl($subdomain),
            ]);
        }

        return back()->with('message', __('messages.event_added_to_schedule'));
    }

    public function uncurate(Request $request, $subdomain, $hash, UncurateEvent $uncurateEvent)
    {
        $event_id = UrlUtils::decodeId($hash);
        $event = Event::findOrFail($event_id);

        if (! auth()->user()->isEditor($subdomain)) {
            return back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        $uncurateEvent->handle(new UncurateEventInput($event, $role));

        return back()->with('message', __('messages.uncurate_event'));
    }
}
