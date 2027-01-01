<?php

namespace App\Http\Controllers;

use App\Actions\Schedules\Guest\GuestAddressQuery;
use App\Actions\Schedules\Guest\GuestPageOutcome;
use App\Actions\Schedules\Guest\ResolveGuestPage;
use App\Http\Sessions\PromoterTrails;
use App\Models\AnalyticsReferrersDaily;
use App\Models\AnalyticsSocialClicksDaily;
use App\Models\AnalyticsUtmDaily;
use App\Models\Event;
use App\Models\PageView;
use App\Models\Role;
use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use App\Services\Analytics\GuestFunnel;
use App\Services\Analytics\GuestViewBeacon;
use App\Services\Analytics\OneSecondViews;
use App\Services\Events\EventUrls;
use App\Services\GuestPages\PageDesign;
use App\Services\Schedules\BookingForm;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Schedules\ScheduleLimits;
use App\Support\EmbedEventView;
use App\Support\GuestVisits;
use App\Utils\HoneypotUtils;
use App\Utils\UrlUtils;
use App\View\GuestSchedulePage;
use App\View\GuestUnclaimedPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A schedule's guest page: the schedule, an event and its password, the placeholder page, the
 * social short links and the submit-an-event button. Moved verbatim out of RoleController
 * (docs/REFACTOR_PLAN.md, S2.6).
 */
class RoleGuestController extends Controller
{
    use Traits\CalendarDataTrait;
    use Traits\ReadsUnlockedEvents;
    use Traits\RendersGuestNotFound;

    public function __construct(private ResolveGuestPage $resolveGuestPage, private GuestSchedulePage $guestSchedulePage) {}

    /**
     * The page for a schedule the app invented while somebody entered an event.
     *
     * EventRepo::saveEvent() mints one of these for every performer or venue named by hand, and
     * until now they served a redirect - so the invitation we mail the act had nothing to point at
     * and nobody could find out a page existed in their name. This is that page: what we know,
     * where it came from, and the two things the person it describes might want to do about it.
     *
     * Its own view rather than role/show-guest, which opens :ad-slot :banner-bar :cart all true
     * and pulls the subscribe panel, the follow modal and the Vue calendar - every one of them the
     * owner's, and there is no owner. (Making show-guest's slot conditional would also break
     * PromotionSlotRenderTest, which greps the view tree for the literal ad-slot="true".)
     *
     * Root only. The events listed here belong to the schedules that published them and their
     * canonical pages are those schedules'; an event page under this subdomain would drag in
     * tickets, the cart and the fan-content surfaces that have no owner to moderate them.
     */
    private function viewGuestUnclaimed(Request $request, Role $role, $slug = '', $id = null, $date = null)
    {
        if ($slug !== '' || $id !== null || $date !== null
            || $request->has('id') || $request->has('date')
            || $request->embed || $request->graphic) {
            return redirect(app_url());
        }

        ['events' => $events, 'createdBy' => $createdBy] = (new GuestUnclaimedPage)->load($role);

        // Counted like both sibling paths in viewGuest(). Without it this feature emits no signal
        // at all - the page is noindex, every inbound link is rel=nofollow, and the only other
        // trace is a schedule.claim audit row, which fires ONLY on success. That leaves "nobody
        // sees these pages" and "people see them and do not claim" indistinguishable, which are
        // opposite problems. The eventual owner inherits the history.
        $request->attributes->set(GuestViewBeacon::ATTRIBUTE, GuestViewBeacon::context($role, null));

        $fonts = array_values(array_filter([$role->font_family]));

        return response()->view('role.show-guest-unclaimed', [
            'role' => $role,
            'events' => $events,
            'createdBy' => $createdBy,
            'fonts' => $fonts,
            'user' => auth()->user(),
        ]);
    }

    /** What any address of the schedule may carry beside the page it names. */
    private function readAddressExtras(Request $request, Role $role): void
    {
        // ?via=CODE: the promoter whose link brought this visitor (the schedule's Promoters tab).
        PromoterTrails::capture($request, $role);

        // ?design=<key>: the page as it would look, for its owner to see before choosing. An embed and
        // the picture ?graphic=1 renders are the list, whatever the design.
        PageDesign::preview($role, $request->embed || $request->graphic ? PageDesign::CLASSIC : $request->query('design'));
    }

    public function viewGuest(Request $request, $subdomain, $slug = '', $id = null, $date = null)
    {
        $user = auth()->user();
        $curatorRoles = $user ? $user->curators() : collect();

        // An event opened inside an embedded calendar (EmbedEventView: ?embed=true&view=event).
        // It is drawn for a signed-out visitor whoever is signed in: a cross-site frame has no
        // session anyway, and a page that may now be framed by any site must not carry anybody's
        // member tools or ticket links, or it is a clickjacking surface. So from here the event is
        // looked up as nobody would, which also keeps a draft and a booking out of the frame.
        // $viewer stays the real visitor, for the one thing that asks who it is: whether the
        // visit is counted.
        $viewer = $user;
        $embedEventView = EmbedEventView::requested($request) && ($slug || $id || $request->id);
        if ($embedEventView) {
            $user = null;
            $curatorRoles = collect();
        }

        $role = $this->resolveGuestPage->schedule($subdomain, $user);
        if ($role instanceof GuestPageOutcome) {
            return $this->answerGuestOutcome($role, null, $request);
        }

        if ($languageRedirect = $this->applyGuestLanguage($request, $role)) {
            return $languageRedirect;
        }

        // Split AFTER the language block so a claim page still honours ?lang= and the schedule's
        // own language, and before anything reads $slug/$id/$date.
        //
        // hasRealOwner(), not isClaimed(). The two disagree on a whole population: a schedule
        // somebody really runs but never verified a contact on is NOT claimed, and printing "is
        // this you?" on it would be offering a stranger a page its owner is sitting in. That
        // population was answered above, before the language block. Past this, the schedule is
        // claimed.
        if ((new ScheduleAccess($role))->isClaimable()) {
            return $this->viewGuestUnclaimed($request, $role, $slug, $id, $date);
        }

        $this->readAddressExtras($request, $role);

        // The embeddable signup form (issue #125). Answered here, before any event, calendar or
        // analytics work: it renders nothing but the subscribe panel, and like every embed it is
        // not a page view. Root only, so ?form= on an event URL keeps meaning nothing.
        if ($request->embed && $request->get('form') === 'subscribe' && ! $slug && ! $id && ! $date) {
            if (is_demo_mode() || is_demo_role($role)) {
                return $this->platformNotFound();
            }

            return RoleSubscriberController::renderEmbed($role);
        }

        $asked = new GuestAddressQuery(
            date: $request->date,
            id: $request->id,
            month: $request->month,
            year: $request->year,
            trailingSlash: $request->attributes->get('has_trailing_slash'),
            hasSchedule: $request->has('schedule'),
            schedule: $request->input('schedule'),
            queryString: $request->getQueryString(),
        );
        $address = $this->resolveGuestPage->address($asked, $role, $subdomain, $slug, $id, $date, $user,
            fn (Event $event) => $this->bypassesEventPassword($user, $subdomain, $event));
        if ($address instanceof GuestPageOutcome) {
            return $this->answerGuestOutcome($address, $role, $request);
        }
        $event = $address->event;
        $otherRole = $address->otherRole;
        PageDesign::preview($otherRole ?? $role, $request->query('design')); // whose look the event's page wears
        $selectedGroup = $address->selectedGroup;
        $date = $address->date;
        $requestedOccurrence = $address->requestedOccurrence;
        $month = $address->month;
        $year = $address->year;

        ['startOfMonth' => $startOfMonth, 'isMemberOrAdmin' => $isMemberOrAdmin, 'unlockedEventIds' => $unlockedEventIds, 'upcoming' => $upcoming, 'moreEvents' => $moreEvents, 'hasActivePolls' => $hasActivePolls, 'events' => $events] = $this->guestSchedulePage->events($role, $event, $selectedGroup, $user, $subdomain, $month, $year, $this->getUnlockedEventIds(), request()->graphic);

        ['pastEvents' => $pastEvents, 'hasMorePastEvents' => $hasMorePastEvents, 'events' => $events] = $this->guestSchedulePage->pastEvents($role, $isMemberOrAdmin, $unlockedEventIds, $events, request()->graphic);

        ['carouselEvents' => $carouselEvents] = $this->guestSchedulePage->carousel($role, $event, $isMemberOrAdmin);

        // The page's own script counts the view (GuestViewBeacon): non-member visits only, skip embeds.
        // An event opened inside an embedded calendar IS counted, as a view of that event that came from the organizer's
        // website: it used to be a click from the frame to the event's page in a new tab, which
        // counted, and leaving it out would make their event views fall the day they switch to
        // showing events on their site. The calendar's own loads stay uncounted. Behind the
        // password gate nothing is shown, so nothing is counted.
        if ($embedEventView) {
            if ($event && ! $event->isPasswordProtected() && (! $viewer || (! $viewer->isMember($subdomain) && ! $viewer->isAdmin()))) {
                $request->attributes->set(GuestViewBeacon::ATTRIBUTE, GuestViewBeacon::context($role, $event, 'embed'));
            }
        } elseif (! request()->embed && (! $user || (! $user->isMember($subdomain) && ! $user->isAdmin()))) {
            $request->attributes->set(GuestViewBeacon::ATTRIBUTE, GuestViewBeacon::context($role, $event));
        }

        $page = $this->guestView($request, $role, $event, $user, $subdomain, $embedEventView, $requestedOccurrence, $date, $selectedGroup, $moreEvents);
        if (! is_array($page)) {
            return $page;
        }
        ['view' => $view, 'embed' => $embed, 'moreEvents' => $moreEvents, 'photoLimitReached' => $photoLimitReached, 'myPendingVideos' => $myPendingVideos, 'myPendingComments' => $myPendingComments, 'myPendingPhotos' => $myPendingPhotos, 'userSale' => $userSale, 'userSales' => $userSales, 'publicFeedbacks' => $publicFeedbacks, 'feedbackCount' => $feedbackCount, 'avgRating' => $avgRating] = $page;

        ['fonts' => $fonts] = $this->guestSchedulePage->fonts($role, $event);

        ['upcoming' => $upcoming] = $this->guestSchedulePage->scheduleUpcoming($role, $event, $selectedGroup, $view, $upcoming);

        $embedEvent = $embedEventView && $event && $view === 'event/show-guest';

        // compact() before the closure: an arrow function captures the variables it names, and a
        // name inside compact() is a string, not a variable it can see.
        $viewData = compact(
            'subdomain',
            'events',
            'upcoming',
            'moreEvents',
            'carouselEvents',
            'hasActivePolls',
            'role',
            'otherRole',
            'month',
            'year',
            'startOfMonth',
            'user',
            'event',
            'embed',
            'date',
            'requestedOccurrence',
            'curatorRoles',
            'fonts',
            'selectedGroup',
            'pastEvents',
            'hasMorePastEvents',
            'myPendingVideos',
            'myPendingComments',
            'myPendingPhotos',
            'photoLimitReached',
            'userSale',
            'userSales',
            'publicFeedbacks',
            'feedbackCount',
            'avgRating',
            'embedEvent',
        );

        $render = fn () => response()->view($view, $viewData);

        return $embedEvent ? $this->renderSignedOut($render) : $render();
    }

    /**
     * Which page answers, once the address is resolved: the ticket or RSVP embed, an event framed
     * in an embedded calendar (or the note that it has a password), the calendar embed, the event
     * page (or its password prompt), or the schedule page. Returns the response that answers here
     * (a 404 in a frame, the framed password note, the password prompt), or the view and what the
     * event page adds to it, keyed. Moved verbatim out of viewGuest() (docs/REFACTOR_PLAN.md S2.6,
     * lane 7's shaping note 1).
     */
    private function guestView($request, $role, $event, $user, $subdomain, $embedEventView, $requestedOccurrence, $date, $selectedGroup, $moreEvents)
    {
        $myPendingVideos = collect();
        $myPendingComments = collect();
        $myPendingPhotos = collect();
        $publicFeedbacks = collect();
        $feedbackCount = 0;
        $avgRating = 0;
        $photoLimitReached = false;
        $userSale = null;
        $userSales = collect();

        $embed = request()->embed;
        $view = 'role/show-guest';

        if ($embed && $event && (request()->get('tickets') === 'true' || request()->get('rsvp') === 'true')) {
            // Password check for embed mode. An empty 404: this runs inside an iframe on the
            // organizer's own site, where abort(404) rendered the platform's full 404 page.
            if ($event->isPasswordProtected() && ! $this->bypassesEventPassword($user, $subdomain, $event)) {
                return $this->platformNotFound();
            }

            // The TICKET embed widget follows the same gate as the event's own page, NOT
            // Event::isPro(). Keying it on the plan alone meant a grandfathered event, or one
            // selling a $0 row, sold on its own page while the organizer's embedded widget 404'd.
            // ?rsvp=true stays open on every plan: it has always worked that way and free
            // schedules may already rely on it.
            //
            // Deliberately NOT abort(404): show-guest-ticket-embed already renders a
            // "tickets not available" state with a link out to the event, and a 404 inside an
            // iframe on someone's own website is a worse answer than that. It is also what
            // PaymentGatewayDriver::handleCancel() returns an abandoned buyer to.
            // The view decides what to render: it asks hasProTicketingPlan() as well as
            // canSellTickets(), because the latter short-circuits true on any surviving $0 row and
            // would let a free schedule publish a working ticket iframe on its own website.

            $view = 'event/show-guest-ticket-embed';
            $event->loadMissing(['tickets']);
        } elseif ($embedEventView && $event) {
            // A password event's form posts to us and would come back to a frame with no session,
            // so the frame says the event has a password and links to its page, where it is asked.
            if ($event->isPasswordProtected()) {
                return $this->renderSignedOut(fn () => response()->view('event/embed-unavailable', [
                    'role' => $role,
                    'event' => $event,
                    'reason' => 'password',
                    'pageUrl' => EmbedEventView::pageUrl($event, $subdomain, $requestedOccurrence, null, $request),
                    'backUrl' => EmbedEventView::calendarUrl($role, $request),
                ]));
            }

            $view = 'event/show-guest';

            // The guest funnel's first stage, as the event's own page counts it: a click in the
            // frame used to open that page, so this keeps the funnel measuring the same thing.
            GuestFunnel::count('event_view', GuestVisits::of($request), $role, embeddedEvent: true);

            $event->loadMissing(['approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')]);
            $photoLimitReached = ! (new ScheduleLimits($role))->canUploadPhoto();
        } elseif ($embed) {
            $view = 'role/show-guest-embed';
        } elseif ($event) {
            // Check if event requires a password and user hasn't provided it
            if ($event->isPasswordProtected() && ! $this->bypassesEventPassword($user, $subdomain, $event)) {
                $fonts = [];
                if ($event->venue) {
                    $fonts[] = $event->venue->font_family;
                }
                foreach ($event->roles as $each) {
                    if ($each->isClaimed() && $each->isTalent()) {
                        $fonts[] = $each->font_family;
                    }
                }
                $fonts = array_unique($fonts);

                $passwordGate = true;

                // The occurrence the visitor asked for - a path date or ?date= that survived the
                // guard above, so a real one - for the form to post back, and checkEventPassword()
                // to return them to. Not the computed next occurrence of an undated URL: that
                // visitor goes back to the undated URL.
                $returnDate = $requestedOccurrence;

                return response()->view('event/password-prompt', compact(
                    'role', 'event', 'date', 'fonts', 'passwordGate', 'returnDate'
                ));
            }

            $view = 'event/show-guest';

            // The first stage of the guest funnel, counted across schedules. Here, and not beside
            // the page-view analytics above: this is past the password prompt and the direct
            // registration redirect, so it counts somebody who was shown the event. It leaves out
            // a schedule's own team, embeds and demo schedules (GuestFunnel::counts()).
            GuestFunnel::count('event_view', GuestVisits::of($request), $role);

            ['moreEvents' => $moreEvents, 'photoLimitReached' => $photoLimitReached, 'myPendingVideos' => $myPendingVideos, 'myPendingComments' => $myPendingComments, 'myPendingPhotos' => $myPendingPhotos, 'userSales' => $userSales, 'userSale' => $userSale, 'publicFeedbacks' => $publicFeedbacks, 'feedbackCount' => $feedbackCount, 'avgRating' => $avgRating] = $this->guestSchedulePage->eventPage($role, $event, $selectedGroup, $date, $myPendingVideos, $myPendingComments, $myPendingPhotos, $userSale, $userSales, $publicFeedbacks, $feedbackCount, $avgRating, self::creatorPlanRelations(), request('category'), auth()->user(), is_demo_mode());
        }

        return compact('view', 'embed', 'moreEvents', 'photoLimitReached', 'myPendingVideos', 'myPendingComments', 'myPendingPhotos', 'userSale', 'userSales', 'publicFeedbacks', 'feedbackCount', 'avgRating');
    }

    /**
     * The guest page's language: ?lang= (the translation language, remembered in the session, or
     * the schedule's own, which forgets it and drops ?lang=), else the remembered translation,
     * else the schedule's language. Returns the redirect that drops ?lang=, or null.
     */
    private function applyGuestLanguage(Request $request, Role $role): ?RedirectResponse
    {
        // Query params can arrive as arrays (?lang[]=en); is_valid_language_code() is typed
        // ?string, so only honor a string value (matches the sibling submission methods).
        $lang = is_string($request->lang) ? $request->lang : null;

        if ($lang) {
            // Validate the language code before setting it
            if (is_valid_language_code($lang)) {
                app()->setLocale($lang);

                if ($lang == $role->translation_language_code && $lang != $role->language_code) {
                    session()->put('translate', true);
                } else {
                    session()->forget('translate');

                    // Drop only ?lang=. url() would strip the whole query string, so switching
                    // back to the authored language would silently lose ?layout=, ?month=,
                    // ?category= and the rest of the visitor's context.
                    return redirect(request()->fullUrlWithoutQuery('lang'));
                }
            } else {
                // If invalid language code, redirect to the same URL without the lang parameter
                return redirect(request()->fullUrlWithoutQuery('lang'));
            }
        } elseif (session()->has('translate')) {
            app()->setLocale($role->translation_language_code);
        } else {
            // Validate the language code from database before setting it
            if (is_valid_language_code($role->language_code)) {
                app()->setLocale($role->language_code);
            }
        }

        return null;
    }

    /**
     * The response for a guest address that resolved to no page (ResolveGuestPage's
     * GuestPageOutcome): the 404s, the redirects, a short link and a registration link.
     */
    private function answerGuestOutcome(GuestPageOutcome $outcome, ?Role $role, Request $request)
    {
        if ($outcome->kind === 'notFound') {
            return $this->platformNotFound();
        }

        if ($outcome->kind === 'social') {
            return $this->handleSocialRedirect($role, $outcome->social, $request);
        }

        if ($outcome->kind === 'missing') {
            return $this->guestNotFound($role, $outcome->slug);
        }

        if ($outcome->kind === 'registration') {
            if (! auth()->user()?->isAdmin()) {
                $visit = GuestVisits::of($request);
                app(AnalyticsService::class)->recordView($role, $outcome->event, $visit);
                OneSecondViews::count($role, $visit);
            }

            return redirect()->away($outcome->url);
        }

        // A date that is not an occurrence: this can be the second hop of a redirect that already
        // carries a flash, which must reach the page the visitor lands on (ResolveGuestPage).
        if ($outcome->reflash) {
            session()->reflash();
        }

        return redirect($outcome->url, $outcome->status);
    }

    public function checkEventPassword(Request $request, $subdomain)
    {
        // A public form, and the one a script guessing passwords would post. The refusal is the
        // layout's toast (session('error')), which is what this page can show.
        if (HoneypotUtils::isTripped($request)) {
            return back()->withInput()->with('error', __('messages.invalid_request'));
        }

        $request->validate([
            'event_id' => 'required|string',
            'password' => 'required|string',
        ]);

        // The abort(404) below that a subdomain matching nothing reaches, for a deleted schedule or
        // an unpublished one to anybody outside it. Otherwise this unlocked their events.
        if (! ($guestRole = Role::subdomain($subdomain)->first()) || ! (new ScheduleAccess($guestRole))->isVisibleToGuest(auth()->user())) {
            abort(404);
        }

        $eventId = UrlUtils::decodeId($request->event_id);
        $event = Event::whereHas('roles', fn ($q) => $q->where('subdomain', $subdomain))
            ->where('is_draft', false)
            // A booking has no password to enter, and redirecting back to it confirmed it was there.
            ->whereNull('appointment_type_id')
            ->find($eventId);

        if (! $event) {
            abort(404);
        }

        // Constructed server-side. Back to the occurrence the prompt was showing when the form
        // named one and it still IS an occurrence - the same test viewGuest() applies to a path
        // date, so that URL renders rather than redirects - and otherwise to the undated URL.
        //
        // Never getGuestUrl($subdomain) with no date: that carries the series' first date, which
        // need not be an occurrence, and on such a series the wrong-password error was flashed
        // onto a URL that redirected to itself.
        $date = $request->input('date');
        $redirectUrl = Event::isOccurrenceDate($date) && $event->matchesDate($date, $event->scheduleTimezone())
            ? $event->getGuestUrl($subdomain, $date)
            : (new EventUrls($event))->getUndatedGuestUrl($subdomain);

        if ($event->event_password && hash_equals($event->event_password, $request->password)) {
            session()->put('event_password_'.$event->id, true);

            return redirect($redirectUrl);
        }

        return redirect($redirectUrl)->with('password_error', true);
    }

    /**
     * Whether $user gets past a password event's prompt on this schedule: its members and admins
     * do, and so does a session that already entered the password (checkEventPassword()). One
     * definition for the page, the ticket embed and the direct-registration redirect.
     */
    private function bypassesEventPassword(?User $user, string $subdomain, Event $event): bool
    {
        return ($user && ($user->isAdmin() || $user->isMember($subdomain)))
            || session()->has('event_password_'.$event->id);
    }

    /**
     * @param  array{url: string, key: string}  $social
     */
    private function handleSocialRedirect(Role $role, array $social, Request $request)
    {
        $user = auth()->user();

        if (! $user || (! $user->isMember($role->subdomain) && ! $user->isAdmin())) {
            $this->recordSocialClick($role, $social['key'], $request);
        }

        return redirect($social['url'], 302);
    }

    private function recordSocialClick(Role $role, string $key, Request $request): void
    {
        $userAgent = $request->userAgent();

        if (PageView::isBot($userAgent)) {
            return;
        }

        if (PageView::isSuspiciousRequest($request)) {
            return;
        }

        // ipHash, not visitorHash: this is a flood cap, and visitorHash mixes in the
        // client-chosen User-Agent, so rotating it would mint a fresh bucket per request and
        // the cap would stop existing. See the note on PageView::ipHash().
        $ip = PageView::clientIp($request);
        if ($ip) {
            $ipHash = PageView::ipHash($ip);
            if (PageView::incrementDailyCounter("social_click:{$role->id}:{$ipHash}") > 10) {
                return;
            }
        }

        AnalyticsSocialClicksDaily::incrementClick($role->id, $key);

        // Track referrer source
        $referrer = $request->header('referer');
        $utmSource = $request->query('utm_source');
        $sourceOverride = match ($utmSource) {
            'boost' => 'boost',
            'newsletter' => 'newsletter',
            default => null,
        };
        if (! $sourceOverride && $request->query('promo')) {
            $sourceOverride = 'promo';
        }
        AnalyticsReferrersDaily::incrementView($role->id, $referrer, $role->custom_domain, $sourceOverride);

        // Track UTM parameters
        $utmParams = [
            'source' => $request->query('utm_source'),
            'medium' => $request->query('utm_medium'),
            'campaign' => $request->query('utm_campaign'),
            'content' => $request->query('utm_content'),
            'term' => $request->query('utm_term'),
        ];
        foreach ($utmParams as $paramType => $paramValue) {
            if ($paramValue !== null && $paramValue !== '') {
                $paramValue = mb_substr(trim($paramValue), 0, 255);
                AnalyticsUtmDaily::incrementView($role->id, $paramType, $paramValue);
            }
        }
    }

    public function request(Request $request, $subdomain)
    {
        // As an unknown subdomain for a deleted schedule, or an unpublished one to anybody outside
        // it: every redirect below would confirm it is there.
        $role = ScheduleAccess::findForGuestOrFail($subdomain);

        // Talent schedules always use the booking form (require_account does not apply)
        if ($role->isTalent()) {
            return redirect(route('event.booking_request', ['subdomain' => $role->subdomain]));
        }

        // require_account=true → structured single-page submission (redirected to the canonical
        // subdomain on custom domains) or the bridged 3-step path (booking-form curators).
        if ($role->require_account) {
            $user = auth()->user();

            // Editors of this schedule go straight to AP add-event for this schedule, unless they
            // asked to see what a visitor gets ("Preview the form" on the schedule form). The
            // booking-form path below is a sign-up for a visitor, which a signed-in editor cannot
            // be shown, so it keeps the redirect.
            $previewing = $request->boolean('preview') && ! (new BookingForm($role))->usesBookingForm();
            if ($user && $user->isEditor($subdomain) && ! $previewing) {
                return redirect(app_url(route('event.create', ['subdomain' => $role->subdomain], false)));
            }

            // Structured single page: collect account + schedule + event together. On a custom
            // domain, redirect to the schedule's canonical {subdomain}.eventschedule.com page so the
            // inline login and the post-submit dashboard share the .eventschedule.com cookie (an
            // in-place login on the custom domain can't set a cookie the app subdomain reads).
            // Booking-form curators use a different form and fall through to the bridged path below.
            if (! (new BookingForm($role))->usesBookingForm()) {
                if ($request->attributes->get('custom_domain_host')) {
                    // Skip ResolveCustomDomain's Location rewrite so the redirect actually leaves the
                    // custom domain, and forward the chosen language (the host-only custom-domain
                    // session cookie won't carry to the subdomain).
                    $request->attributes->set('skip_location_rewrite', true);

                    // Honor an explicit valid ?lang= (e.g. a shared localized link) so it is not
                    // dropped on the hop to the subdomain; otherwise fall back to the session
                    // translate flag or the schedule's own language. Matches the plain-subdomain
                    // branch below, which also forwards the requested language.
                    $lang = is_string($request->lang) && is_valid_language_code($request->lang)
                        ? $request->lang
                        : (session()->has('translate') ? $role->translation_language_code : $role->language_code);

                    return redirect(route('event.guest_submit', [
                        'subdomain' => $role->subdomain,
                        'lang' => $lang,
                    ]));
                }

                if (! $user) {
                    session()->put('pending_request', $subdomain);
                }

                // Forward a valid ?lang= (e.g. from a shared localized guest-add link bounced
                // through here) so the submit page renders in the language the link promised.
                $lang = is_string($request->lang) && is_valid_language_code($request->lang)
                    ? $request->lang
                    : null;

                return redirect(route('event.guest_submit', array_filter([
                    'subdomain' => $role->subdomain,
                    'lang' => $lang,
                ])));
            }

            if (! $user) {
                $lang = session()->has('translate') ? $role->translation_language_code : $role->language_code;

                return redirect_with_pending_action(
                    app_url(route('sign_up', ['lang' => $lang], false)),
                    [
                        'pending_request' => $subdomain,
                        'pending_request_allow_guest' => false,
                        'pending_request_form' => 'import',
                    ]
                );
            }

            // No follow here. Asking to add an event is not asking for the schedule's emails, and
            // nothing on the way here says it would be (the curator guest-submit form, which does
            // follow, says so on the form). The pending request carries the schedule on its own.
            $pendingData = [
                'pending_request' => $subdomain,
                'pending_request_allow_guest' => false,
                'pending_request_form' => 'import',
            ];

            // Requesting a venue/curator - need a talent schedule
            if ($user->talents()->count() == 0) {
                return redirect_with_pending_action(
                    app_url(route('new', ['type' => 'talent'], false)),
                    $pendingData
                );
            }
            $redirectRole = $user->talents()->first();

            return redirect_with_pending_action(
                app_url(route('event.create', ['subdomain' => $redirectRole->subdomain], false)),
                $pendingData
            );
        }

        // require_account=false → guest booking form OR guest AI-import form (the booking form when
        // there is no AI key to read with, rather than the operator's setup steps)
        if ((new BookingForm($role))->guestsGetBookingForm()) {
            return redirect(route('event.booking_request', ['subdomain' => $role->subdomain]));
        }

        return redirect(route('event.guest_import', ['subdomain' => $role->subdomain]));
    }
}
