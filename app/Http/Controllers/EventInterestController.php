<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventInterest;
use App\Models\Role;
use App\Rules\NoFakeEmail;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Ticketing\EventSelling;
use App\Support\GuestLanguage;
use App\Utils\HoneypotUtils;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

/**
 * "Tell me when tickets go on sale, and if anything changes" on a single event.
 *
 * Modelled on RoleSubscriberController, which is the repo's precedent for taking an address from a
 * signed-out guest, and it inherits that controller's three layers of defence for the same reason:
 * this endpoint is reachable on every public event page, so an IP throttle alone does nothing about
 * a distributed attempt to sign one victim up everywhere.
 *
 * Two deliberate differences from that controller:
 *
 *   1. ONE field. It asks for an address and nothing else. A name is worth requiring on a standing
 *      subscription an owner will mail repeatedly; on "tell me about this one event" it is friction
 *      that buys nothing.
 *   2. SINGLE opt-in, stamped on create. docs/FEATURES.md already draws this line - double from the
 *      panel, single at checkout - and this is the checkout-shaped case: one affirmative act, about
 *      one named event, for a bounded set of messages, every one of which carries its own
 *      unsubscribe token. Requiring a round trip through an inbox to be told when tickets go on
 *      sale would cost most of the capture this feature exists for.
 */
class EventInterestController extends Controller
{
    /**
     * How many events one address may register interest in per hour, platform-wide.
     *
     * The route throttle is keyed on IP, so it cannot see one address being signed up from many
     * places. Every row here is a licence to send mail later, so this is the limit that bounds the
     * damage a third party's address can be put to.
     */
    private const PER_EMAIL_HOURLY_LIMIT = 5;

    /**
     * How many interest rows one EVENT may accumulate per day, from all addresses.
     *
     * The per-email limit keys on the literal address, so subaddressing walks straight past it -
     * victim+1@, victim+2@ each get their own bucket and their own row, while every message lands
     * in one inbox. Canonicalising is not the fix (plus-tags are meaningful at some providers, dots
     * only at Gmail), so a ceiling on the EVENT is the lever that actually bounds it. Sized well
     * above real use: the busiest event on the platform does not take 500 sign-ups in a day.
     */
    private const PER_EVENT_DAILY_LIMIT = 500;

    public function store(Request $request, $subdomain)
    {
        // Honeypot first, before validation, so a bot learns nothing from field-level errors. 200
        // rather than an error status: the caller throws a generic failure on !response.ok and only
        // renders data.message on a 200.
        if (HoneypotUtils::isTripped($request)) {
            return $this->respond($request, __('messages.invalid_request'), false, $subdomain);
        }

        // Validated by hand rather than $request->validate(). A ValidationException redirects back
        // with $errors populated, which event/show-guest.blade.php now says in a toast (it used
        // to force-open the RSVP / ticket form on `$errors->any()`), where this form says its
        // own refusal beside itself, under interest_error. Same
        // reason RoleSubscriberController validates by hand, and the same reason respond() below
        // never flashes session('error').
        //
        // is_string() before any cast: input() hands back `email[]=x` as an array untouched, and
        // `(string) []` raises "Array to string conversion", which HandleExceptions promotes to a
        // 500 on a public endpoint.
        $submitted = $request->input('email');
        $request->merge(['email' => is_string($submitted) ? trim($submitted) : '']);

        $validator = Validator::make($request->all(), [
            'email' => array_merge(
                ['required', 'string', 'email', 'max:255'],
                config('app.hosted') ? [new NoFakeEmail] : []
            ),
            'event_id' => ['required', 'string'],
            // Nullable: an event with no date at all has no occurrence to name, and the column
            // stores '' for that case so the unique index still bites.
            'event_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        if ($validator->fails()) {
            return $this->respond($request, $validator->errors()->first('email')
                ?: __('messages.invalid_request'), false, $subdomain);
        }

        // A deleted schedule, or an unpublished one to anybody outside it, answers as an unknown
        // subdomain does.
        $role = ScheduleAccess::findForGuestOrFail($subdomain);

        if (is_demo_role($role)) {
            abort(404);
        }

        $eventId = UrlUtils::decodeId($request->event_id);
        $event = $eventId ? Event::find($eventId) : null;

        if (! $event) {
            abort(404);
        }

        // The canonical gate, shared with checkout and the seat-map endpoints, less an unlisted
        // event: those doors are open to whoever has its link, and this list is never offered on it.
        if (! (new EventSelling($event))->isListedOn($role)) {
            abort(404);
        }

        // isListedOn() only asks whether the event is ATTACHED to this schedule. The
        // page that carries the form is stricter - GuestEventLookup::getEvent() renders an event on a
        // schedule only once that listing is accepted - so a pending or declined listing must not
        // take sign-ups by direct POST either.
        if (! $event->roles()->wherePivot('role_id', $role->id)->wherePivot('is_accepted', true)->exists()) {
            abort(404);
        }

        // The same rule the page uses to decide whether to offer the card at all: not private,
        // draft, cancelled, hidden from discovery or password protected, and the event CREATOR's
        // switch is on. A cancelled event still has a list - those people are exactly who wants
        // to hear - but it takes no NEW sign-ups.
        //
        // The switch is the commonest refusal: it is off by default, so most event pages never
        // offer the form, and without this a direct POST would still build a list that the
        // creator then emails. Only new sign-ups stop - addresses already on a list keep getting
        // what they asked for, because app:send-event-interest-mail does not read the switch.
        if (! (new EventSelling($event))->offersInterestCapture()) {
            return $this->respond($request, __('messages.event_interest_unavailable'), false, $subdomain);
        }

        $eventDate = $this->resolveDate($event, $request->input('event_date'));

        if ($eventDate === false) {
            return $this->respond($request, __('messages.invalid_request'), false, $subdomain);
        }

        // A past occurrence would sit in the organizer's demand count for ever and can never
        // produce a send, so it is not a thing to collect an address against.
        if ($this->hasPassed($event, $eventDate)) {
            return $this->respond($request, __('messages.invalid_request'), false, $subdomain);
        }

        $email = strtolower(trim($request->email));

        // Deliberately the SAME response as success. A distinct "slow down" would leak that the
        // address is already on the list, and the point of the limit is to bound outbound mail
        // rather than to tell the caller anything.
        $rateKey = 'event-interest:'.sha1($email);
        $eventKey = 'event-interest-event:'.$event->id;

        if (RateLimiter::tooManyAttempts($rateKey, self::PER_EMAIL_HOURLY_LIMIT)
            || RateLimiter::tooManyAttempts($eventKey, self::PER_EVENT_DAILY_LIMIT)) {
            return $this->respond($request, __('messages.event_interest_confirmed'), true, $subdomain);
        }

        if (! $this->record($request, $role, $event, $eventDate, $email)) {
            return $this->respond($request, __('messages.invalid_request'), false, $subdomain);
        }

        // Charged for whether the address was new or already on the list. Skipping the hit for a
        // repeat let a repeat submitter probe indefinitely without ever consuming their per-email
        // budget - which is the limit that bounds a distributed attempt to sign one victim up
        // everywhere.
        RateLimiter::hit($rateKey, 3600);
        RateLimiter::hit($eventKey, 86400);

        return $this->respond($request, __('messages.event_interest_confirmed'), true, $subdomain);
    }

    /**
     * Puts the address on the event's list. False only for a failure that is not the address
     * being there already (reported): a lost race with a concurrent identical submit, or the same
     * person asking twice, is indistinguishable from success, and it genuinely is one.
     */
    private function record(Request $request, Role $role, Event $event, $eventDate, string $email): bool
    {
        $sellingNow = $event->canSellTickets($eventDate ?: null) || (new EventSelling($event))->onSaleElsewhere($eventDate ?: null);

        try {
            EventInterest::create([
                'event_id' => $event->id,
                'event_date' => $eventDate,
                'email' => $email,
                // The language the page was read in (its translation included), which the mails
                // this asks for follow; the request's otherwise, as before.
                'locale' => GuestLanguage::of($request, $role) ?? app()->getLocale(),
                'source' => 'event_page',
                // Single opt-in: see the class docblock.
                'confirmed_at' => now(),
                'token' => EventInterest::newToken(),
                'ip_address' => $request->ip(),
                // Pre-claimed when the event ALREADY sells (here, or elsewhere and said to be On
                // sale). This is the watermark SendEventAnnouncements needs a whole column on roles
                // for, and here it falls out of the row itself: "tickets are now on sale" is only
                // news to somebody who asked BEFORE they were, and telling everyone else about
                // something already on the page they just used is what this guard prevents.
                'tickets_notified_at' => $sellingNow ? now() : null,
            ]);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) != 1062) {
                report($e);

                return false;
            }

            // Asking again while tickets are not on sale puts them back on the list: a row
            // marked as told (the backlog of 2026_12_13_100002, or a sale that came and went)
            // would otherwise keep them from hearing when tickets go on sale this time.
            if (! $sellingNow) {
                EventInterest::where('event_id', $event->id)->where('event_date', $eventDate)->where('email', $email)
                    ->whereNotNull('tickets_notified_at')->update(['tickets_notified_at' => null]);
            }
        }

        return true;
    }

    /**
     * The occurrence this interest is about, or false if the submitted date is not one.
     *
     * WaitlistController::join() takes event_date on trust, which with a unique key on
     * (event_id, event_date, email) makes one address x 365 dates a table-flood primitive. That
     * endpoint is double-gated behind sold-out-and-Pro; this one is on every public event page, so
     * the date has to be checked against the event that owns it.
     *
     * @return string|false
     */
    private function resolveDate(Event $event, $submitted)
    {
        // A dateless event (a "Subscriptions" container, say) has no occurrence to name.
        if (! $event->starts_at) {
            return '';
        }

        if (! is_string($submitted) || $submitted === '') {
            // Non-recurring: the event's own day is the only answer, so accept an omitted date
            // rather than making every caller compute it. Recurring: the next real occurrence.
            //
            // saleEventDateFromStartsAt(), not getStartDateTime()->format(): the canonical helper
            // special-cases a date-only starts_at and returns it verbatim, precisely because
            // midnight-UTC-then-convert slides the day back for any negative-offset schedule. It is
            // also what event/rsvp.blade.php:341 uses for exactly this default, so the two agree.
            return $event->days_of_week
                ? ($event->nextOccurrenceFrom() ?: false)
                : ($event->saleEventDateFromStartsAt() ?: false);
        }

        return $event->matchesDate($submitted, $event->scheduleTimezone()) ? $submitted : false;
    }

    /**
     * Whether this occurrence is already over, in the SCHEDULE's timezone.
     *
     * Mirrors canAcceptRsvp()'s check rather than inventing one: end of the occurrence's day AT THE
     * VENUE, because Carbon::parse() without the zone uses the app timezone and would call a 9pm
     * New York show over an hour before doors. A dateless event is never past.
     */
    private function hasPassed(Event $event, string $eventDate): bool
    {
        if (Event::isOccurrenceDate($eventDate)) {
            return Carbon::parse($eventDate, $event->scheduleTimezone())->endOfDay()->isPast();
        }

        return $event->starts_at
            ? $event->getEndDateTime(null, true)->endOfDay()->isPast()
            : false;
    }

    /**
     * The unsubscribe page: a GET that renders a button. The POST below is what mutates.
     *
     * Deliberately NOT a GET that acts. Corporate mail gateways (Safe Links, Proofpoint) fetch
     * every URL in an inbound message, so a mutating GET would unsubscribe people who never
     * clicked. Same split as RoleSubscriberController::showUnsubscribe() / unsubscribe().
     */
    public function showUnsubscribe(Request $request, string $token)
    {
        $interest = EventInterest::where('token', $token)->with('event')->firstOrFail();

        $this->applyLocale($interest->locale);

        return view('event.interest-unsubscribe', [
            'event' => $interest->event,
            'token' => $interest->token,
            'done' => false,
        ]);
    }

    /**
     * One-click unsubscribe (RFC 8058), which requires the POST to act with no confirmation step.
     * CSRF-exempt in bootstrap/app.php, because a mail client's one-click POST carries no session
     * and no token.
     *
     * Deletes rather than suppresses. RoleSubscriber keeps its row and adds to a shared suppression
     * list because that relationship is standing and an owner may import the address again. This
     * one is bounded by a single event, so there is nothing left to suppress once somebody opts out
     * - and a deletion is a real erasure rather than a retained address, which is the better answer
     * for a list nobody holds an account on.
     */
    public function unsubscribe(Request $request, string $token)
    {
        $interest = EventInterest::where('token', $token)->with('event')->firstOrFail();
        $event = $interest->event;

        $this->applyLocale($interest->locale);

        $interest->delete();

        return view('event.interest-unsubscribe', [
            'event' => $event,
            'token' => null,
            'done' => true,
        ]);
    }

    /**
     * The message was written in the recipient's locale, so the page it lands on should match.
     */
    private function applyLocale(?string $locale): void
    {
        // is_valid_language_code(), not in_array against config('app.supported_languages'): that
        // config is a code => name MAP, so a bare in_array tests the NAMES and never matches.
        if ($locale && is_valid_language_code($locale)) {
            app()->setLocale($locale);
        }
    }

    /**
     * Never session('error'): event/show-guest.blade.php force-opens the RSVP / ticket-purchase
     * form on `session('error') || $errors->any()`, so flashing one here would pop the buy dialog
     * at somebody who mistyped an address. RoleSubscriberController::respond() carries the same
     * guard and the same reasoning.
     */
    private function respond(Request $request, string $message, bool $success, ?string $subdomain = null)
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => $success, 'message' => $message]);
        }

        // An explicit fallback, matching RoleSubscriberController::store(). back() alone resolves
        // to '/' wherever url()->previous() cannot - no Referer, an expired session, some in-app
        // browsers - and on selfhost '/' is the login screen, so a submission that SUCCEEDED would
        // land the visitor on a sign-in page with the success flash lost along with the fragment.
        $fallback = $subdomain
            ? custom_domain_url(route('role.view_guest', ['subdomain' => $subdomain]))
            : app_url();

        $back = back(302, [], $fallback)->withFragment('gp-event-interest');

        if ($success) {
            return $back->with('interest_message', $message);
        }

        // The address comes back under its own key, never through withInput(): old('email') is
        // shared with the ticket and RSVP forms on this same page, so repopulating that way would
        // cross-fill them.
        return $back
            ->with('interest_error', $message)
            ->with('interest_email', is_string($request->input('email')) ? $request->input('email') : '');
    }
}
