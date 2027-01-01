<?php

namespace App\Http\Controllers;

use App\Http\Sessions\EventPasswords;
use App\Models\Event;
use App\Models\Role;
use App\Models\TicketWaitlist;
use App\Queries\Events\EventStock;
use App\Services\Mail\InstallMail;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Ticketing\EventSelling;
use App\Support\GuestLanguage;
use App\Utils\HoneypotUtils;
use App\Utils\UrlUtils;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class WaitlistController extends Controller
{
    public function join(Request $request, $subdomain)
    {
        // Honeypot. 200 rather than an error status: the caller throws a generic
        // "Request failed" on !response.ok, and only renders data.message on a 200.
        if (HoneypotUtils::isTripped($request)) {
            return response()->json(['success' => false, 'message' => __('messages.invalid_request')]);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'event_id' => 'required|string',
            'event_date' => 'required|date_format:Y-m-d',
        ]);

        $eventId = UrlUtils::decodeId($request->event_id);
        $event = Event::with('tickets')->findOrFail($eventId);

        // Nobody waits for a draft or a booking, the schedule's own people included.
        if ($event->isMembersOnly()) {
            abort(404);
        }

        // The event is on this schedule, and this visitor may open its page. A deleted schedule, or
        // an unpublished one to anybody outside it, answers as an unknown subdomain does.
        $role = $this->guestSchedule($request, $subdomain);
        $user = auth()->user();
        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());

        if ($visibility = (new EventSelling($event))->guestVisibilityFailure($role, $isMemberOrAdmin, EventPasswords::given($request, $event))) {
            abort($visibility === 'not_on_schedule' ? 403 : 404);
        }

        // Only allow joining waitlist if actually sold out
        if ($event->rsvp_enabled) {
            if (! (new EventStock($event))->isRsvpFull($request->event_date)) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.registration_available'),
                ]);
            }
        } else {
            // The TICKET waitlist is Pro. Deliberately gated here and not above, so the RSVP
            // branch stays free: it has always worked on every plan and free schedules may already
            // depend on it.
            //
            // TWO checks, and both are load-bearing.
            //
            // canOfferWaitlist() is the plan half. It cannot be canSellTickets(): that short
            // circuits true on any surviving $0 row, so a free schedule with a sold-out free tier
            // would get a Pro feature.
            //
            // canSellTickets() is the "is this event selling right now" half. NotifyWaitlist bails
            // on the same predicate, so without it a free creator with an attached Pro schedule
            // could accept joins that are never notified - rows piling up as 'waiting' for ever.
            if (! (new EventSelling($event))->canOfferWaitlist() || ! $event->canSellTickets($request->event_date)) {
                abort(404);
            }

            if (! (new EventStock($event))->allTicketsSoldOut($request->event_date)) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.tickets_available'),
                ]);
            }
        }

        // Check for existing active entry (waiting or notified)
        $existing = TicketWaitlist::where('event_id', $eventId)
            ->where('event_date', $request->event_date)
            ->where('email', $request->email)
            ->whereIn('status', ['waiting', 'notified'])
            ->first();

        if ($existing) {
            return response()->json([
                'success' => true,
                'message' => __('messages.waitlist_already_joined'),
            ]);
        }

        // Delete any expired or purchased entries for this email/event/date so re-joining works
        TicketWaitlist::where('event_id', $eventId)
            ->where('event_date', $request->event_date)
            ->where('email', $request->email)
            ->whereIn('status', ['expired', 'purchased'])
            ->delete();

        try {
            TicketWaitlist::create([
                'event_id' => $eventId,
                'event_date' => $request->event_date,
                'name' => strip_tags($request->name),
                'email' => $request->email,
                'subdomain' => $subdomain,
                'status' => 'waiting',
                // The language the page was read in (its translation included), which the
                // "a place is free" mail follows; the request's otherwise, as before.
                'locale' => GuestLanguage::of($request, $role) ?? app()->getLocale(),
            ]);
        } catch (QueryException $e) {
            if ($e->errorInfo[1] == 1062) {
                return response()->json([
                    'success' => true,
                    'message' => __('messages.waitlist_already_joined'),
                ]);
            }
            throw $e;
        }

        $joined = $event->rsvp_enabled ? 'waitlist_rsvp_joined' : 'waitlist_joined';

        return response()->json([
            'success' => true,
            'message' => __('messages.'.(InstallMail::sends() ? $joined : 'no_mail_waitlist_joined')),
        ]);
    }

    /**
     * The schedule (ScheduleAccess::findForGuestOrFail()), with the answer set in the language the
     * page was read in (the form posts it), or the schedule's: SetUserLanguage gives a POST no guest
     * page's language, so a Hebrew schedule's guest was told in English that they were on the list.
     */
    private function guestSchedule(Request $request, string $subdomain): Role
    {
        $role = ScheduleAccess::findForGuestOrFail($subdomain);
        $lang = GuestLanguage::of($request, $role) ?? $role->displayLanguageCode();

        if (is_valid_language_code($lang)) {
            app()->setLocale($lang);
        }

        return $role;
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $filter = strtolower($request->filter ?? '');
        $includePast = $request->query('include_past') == 1;

        $query = TicketWaitlist::with('event')
            ->whereHas('event', fn ($q) => $q->managedBy($user))
            ->whereIn('status', ['waiting', 'notified']);

        if (! $includePast) {
            $query->where(function ($q) {
                $q->where(function ($q2) {
                    $q2->where('event_date', '>=', now()->subDay()->startOfDay())
                        ->whereHas('event', function ($eq) {
                            $eq->where('starts_at', '>=', now()->subDay()->startOfDay());
                        });
                })->orWhereHas('event', function ($eq) {
                    $eq->where('duration', '>=', 24)
                        ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [now()]);
                });
            });
        }

        if ($filter) {
            $query->where(function ($q) use ($filter) {
                $q->where('name', 'LIKE', "%{$filter}%")
                    ->orWhere('email', 'LIKE', "%{$filter}%")
                    ->orWhereHas('event', function ($q) use ($filter) {
                        $q->where('name', 'LIKE', "%{$filter}%");
                    });
            });
        }

        $sortBy = $request->get('sort_by', 'created_at');
        $sortDir = strtolower($request->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSortColumns = ['name', 'email', 'status', 'created_at', 'event_date', 'event_name'];
        if (! in_array($sortBy, $allowedSortColumns)) {
            $sortBy = 'created_at';
        }

        if ($sortBy === 'event_name') {
            $query->orderBy(
                Event::select('name')->whereColumn('events.id', 'ticket_waitlists.event_id'),
                $sortDir
            );
        } else {
            $query->orderBy($sortBy, $sortDir);
        }

        $entries = $query->paginate(50, ['*'], 'page')->withQueryString();

        if ($request->ajax()) {
            return view('ticket.waitlist_table', compact('entries', 'sortBy', 'sortDir'));
        }

        return view('ticket.waitlist_table', compact('entries', 'sortBy', 'sortDir'));
    }

    public function remove($id)
    {
        $id = UrlUtils::decodeId($id);
        $user = auth()->user();

        // This whereHas IS the authorization for the delete, so it must stay in step with the
        // list above: scoping the two differently would either hide rows or orphan the button.
        $entry = TicketWaitlist::whereHas('event', fn ($q) => $q->managedBy($user))
            ->findOrFail($id);

        $entry->delete();

        return response()->json(['success' => true]);
    }
}
