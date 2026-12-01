<?php

namespace App\View;

use App\Models\Event;
use App\Models\EventComment;
use App\Models\EventPhoto;
use App\Models\EventPoll;
use App\Models\EventVideo;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Queries\Events\UpcomingEvents;
use App\Services\Schedules\ScheduleLimits;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

/**
 * The guest page's view-model (RoleGuestController::viewGuest(), role/show-guest, event/show-guest and
 * their embeds): what the page lists, once ResolveGuestPage has said which schedule, event and
 * date the address means. Each method returns its names keyed, as the door hands them to the view.
 * The door reads the request, the session and the signed-in account, and hands in what is asked.
 */
final class GuestSchedulePage
{
    public function __construct(private UpcomingEvents $upcomingEvents) {}

    /**
     * The month's window, and the events the page draws: the month's for ?graphic=, and none
     * anywhere else (the calendar fetches its months by Ajax, and a schedule page's next public
     * events are $upcoming).
     *
     * @param  list<int>  $sessionUnlockedEventIds  the password events this session has unlocked
     * @param  mixed  $graphic  the address's ?graphic, which draws the month as a picture with its events
     */
    public function events(Role $role, $event, $selectedGroup, $user, $subdomain, $month, $year, array $sessionUnlockedEventIds, $graphic): array
    {
        // The schedule's, not the viewer's: buildEventsMap() places every event by its own
        // schedule's calendar date, so a window built around the viewer's day can clip an edge
        // event out of the query before it is ever bucketed.
        $timezone = $role->timezone ?: config('app.timezone');

        // Calculate calendar grid start (including overflow days from previous month)
        $firstDayOfWeek = $role->first_day_of_week ?? 0;
        $startOfMonth = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth();
        $startOfGrid = $startOfMonth->copy()->startOfWeek($firstDayOfWeek);
        $startOfGridUtc = $startOfGrid->copy()->setTimezone('UTC');

        // Calendar grid end (including overflow days from the next month), used to upper-bound the
        // event query so it only loads the visible window rather than every future event. The
        // 2-day buffer absorbs timezone skew: matchesDate() places events by the EVENT's own
        // timezone, so an event on the last grid day in a zone behind the schedule's could sit
        // just past a tight bound. Extra loaded rows never render (buildEventsMap does exact
        // per-day placement), so the query stays a safe superset of the visible window.
        $lastDayOfWeek = ($firstDayOfWeek + 6) % 7;
        $endOfGridUtc = $startOfMonth->copy()->endOfMonth()->endOfWeek($lastDayOfWeek)->addDays(2)->setTimezone('UTC');

        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());
        $unlockedEventIds = ! $isMemberOrAdmin ? $sessionUnlockedEventIds : [];

        // The schedule page's next public events (EventRepo::upcomingForGuest()): its <noscript>
        // list, and on its own page the title and description (AppGuestLayout::$upcoming).
        $upcoming = null;

        // The event page's other upcoming events, down its left column (event/partials/more-events).
        $moreEvents = collect();

        // Whether the schedule page loads the poll celebration script. Null leaves the calendar
        // partial to its own check of $events, which ?graphic=1 still uses.
        $hasActivePolls = null;

        if ($event && ! $graphic) {
            // An event page has no calendar on it any more (its other events are drawn by the
            // server, $moreEvents below), so there is nothing to ask about this month. It used
            // to run an EXISTS here on every view, for a second calendar app that is gone.
            $events = collect();
        } elseif ($graphic) {
            // ?graphic=1 renders the month itself (role/partials/calendar-graphic), so it keeps the
            // full month's events with everything a card shows.
            //
            // Never a password-protected event, for anyone, members included: this page is made to
            // be shared as an image, and its builder serializes the name, flyer, venue,
            // registration link and coupon unblanked. The downloadable graphic has always left
            // those events out (GraphicController), and so do the past events fetched below for
            // this same view.
            if ($role->isCurator()) {
                $events = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                    ->inMonth($startOfGridUtc, $endOfGridUtc)
                    ->whereIn('id', function ($query) use ($role) {
                        $query->select('event_id')
                            ->from('event_role')
                            ->where('role_id', $role->id)
                            ->where('is_accepted', true);
                    })
                    ->when(! $isMemberOrAdmin, fn ($q) => $q->where('is_draft', false)->where('is_cancelled', false))
                    ->notPasswordProtected()
                    ->orderBy('starts_at')
                    ->get();
            } else {
                $events = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                    ->inMonth($startOfGridUtc, $endOfGridUtc)
                    ->where(function ($query) use ($role) {
                        $query->whereHas('roles', function ($query) use ($role) {
                            $query->where('role_id', $role->id)
                                ->where('is_accepted', true);
                        });
                    })
                    ->when(! $isMemberOrAdmin, fn ($q) => $q->where('is_draft', false)->where('is_cancelled', false))
                    ->notPasswordProtected();

                $events = $events->orderBy('starts_at')->get();
            }
        } else {
            // Every other schedule page (the home, a sub-schedule, the embed). The calendar fetches
            // its own months by Ajax, so the page itself needs only the next 50 public events, for
            // its <noscript> list - where $events used to be the month's grid PLUS every recurring
            // series the schedule ever created (inMonth() admits any days_of_week row), each with
            // its parts, videos, photos, commented users and polls. A 3,000-event schedule spent
            // 6.65 s on it.
            $upcoming = $this->upcomingEvents->upcomingForGuest($role, $selectedGroup, 50);

            // Not the list above again: outside ?graphic= the calendar partial reads $events only
            // to decide on the poll script, and only when $hasActivePolls (set below) is null,
            // which it never is here. Handing it the next 50 events only made pastEvents() filter
            // a list nothing drew (lane 7's note after S2.6).
            $events = collect();

            // The list's cards let a visitor vote in any active poll of the events it shows,
            // and it shows past nights, and unlisted events to the schedule's own people, none
            // of which the list above holds - so asking the list left the confetti
            // script out wherever the only poll was on one of those. Any active poll on an event
            // the schedule accepted loads it: the script is small, and a missing one is a vote
            // with no celebration.
            $hasActivePolls = $role->isPro() && EventPoll::where('is_active', true)
                ->whereIn('event_id', fn ($q) => $q->select('event_id')->from('event_role')
                    ->where('role_id', $role->id)->where('is_accepted', true))
                ->exists();
        }

        return ['startOfMonth' => $startOfMonth, 'isMemberOrAdmin' => $isMemberOrAdmin, 'unlockedEventIds' => $unlockedEventIds, 'upcoming' => $upcoming, 'moreEvents' => $moreEvents, 'hasActivePolls' => $hasActivePolls, 'events' => $events];
    }

    /**
     * ?graphic='s past events, and the draft and unlisted events a visitor is not shown.
     *
     * @param  mixed  $graphic  the address's ?graphic
     */
    public function pastEvents(Role $role, $isMemberOrAdmin, $unlockedEventIds, $events, $graphic): array
    {
        // Fetch past non-recurring events only for graphic mode (otherwise loaded via Ajax)
        $pastEvents = collect();
        $hasMorePastEvents = false;
        if ($graphic && ! $role->hide_past_events) {
            if ($role->isCurator()) {
                $pastEvents = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                    ->fullyPast(Carbon::now('UTC'))
                    ->whereNull('days_of_week')
                    ->whereIn('id', function ($query) use ($role) {
                        $query->select('event_id')
                            ->from('event_role')
                            ->where('role_id', $role->id)
                            ->where('is_accepted', true);
                    })
                    ->when(! $isMemberOrAdmin, fn ($q) => $q->where('is_draft', false)->where('is_cancelled', false))
                    ->notPasswordProtected()
                    ->orderByDesc('starts_at')
                    ->limit(51)
                    ->get();
            } else {
                $pastEvents = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                    ->fullyPast(Carbon::now('UTC'))
                    ->whereNull('days_of_week')
                    ->whereHas('roles', fn ($q) => $q->where('role_id', $role->id)->where('is_accepted', true))
                    ->when(! $isMemberOrAdmin, fn ($q) => $q->where('is_draft', false)->where('is_cancelled', false))
                    ->notPasswordProtected()
                    ->orderByDesc('starts_at')
                    ->limit(51)
                    ->get();
            }
            $hasMorePastEvents = $pastEvents->count() > 50;
            if ($hasMorePastEvents) {
                $pastEvents = $pastEvents->take(50);
            }
        }

        // Filter draft and private events from calendar listings for non-members. Past events are
        // filtered UNCONDITIONALLY: gating this on the current month having events meant an eventless
        // month skipped the filter entirely, leaking Unlisted (is_private) past events into the public
        // ?graphic=1 view (their full data is serialized into pastEventsForVue).
        if (! $isMemberOrAdmin) {
            $keep = fn ($e) => ! $e->is_draft && (! $e->is_private || in_array($e->id, $unlockedEventIds));
            if ($events->first() instanceof Event) {
                $events = $events->filter($keep);
            }
            $pastEvents = $pastEvents->filter($keep);
        }

        return ['pastEvents' => $pastEvents, 'hasMorePastEvents' => $hasMorePastEvents, 'events' => $events];
    }

    /** The schedule page's upcoming events whose performers have videos. */
    public function carousel(Role $role, $event, $isMemberOrAdmin): array
    {
        // Dedicated bounded query for the homepage "upcoming events with videos" carousel. Kept
        // separate from the calendar's month-windowed $events so it can promote the next videos
        // across months without loading the entire event table (which OOMs large schedules). The
        // blade re-filters this set with getFirstVideoUrl(), so the coarse youtube_links filter
        // here just needs to be a superset.
        $carouselEvents = collect();
        if (! $event && ! $role->isTalent() && ! $role->hide_videos) {
            $carouselEvents = Event::with(['roles', 'creatorRole'])
                ->upcomingOrOngoing(Carbon::now('UTC'))
                ->whereHas('roles', fn ($q) => $q->where('role_id', $role->id)->where('is_accepted', true))
                ->whereHas('roles', fn ($q) => $q->where('type', 'talent')
                    ->whereNotNull('youtube_links')
                    ->where('youtube_links', '!=', '[]'))
                ->when(! $isMemberOrAdmin, fn ($q) => $q->where('is_draft', false)->where('is_cancelled', false)->where('is_private', false))
                // Every card names the event and its venue, so a password-protected event stays
                // out for everyone, as it does from ?graphic=1 above.
                ->notPasswordProtected()
                ->orderBy('starts_at')
                ->limit(20)
                ->get();
        }

        return ['carouselEvents' => $carouselEvents];
    }

    /**
     * The event page's left column, the visitor's own pending content and tickets, and the public
     * reviews. Each value the page has not got yet comes in as the door's default and goes back
     * as it came where nothing here sets it.
     *
     * @param  string[]  $creatorPlanRelations  CalendarDataTrait::creatorPlanRelations()
     * @param  mixed  $category  the address's ?category, the category the visitor is browsing
     * @param  User|null  $viewer  the signed-in account, whose pending content and tickets the page shows
     * @param  bool  $demoMode  whether that account is the shared demo account (is_demo_mode())
     */
    public function eventPage(Role $role, $event, $selectedGroup, $date, $myPendingVideos, $myPendingComments, $myPendingPhotos, $userSale, $userSales, $publicFeedbacks, $feedbackCount, $avgRating, array $creatorPlanRelations, $category, ?User $viewer, bool $demoMode): array
    {
        // The schedule's other upcoming events, for the page's left column: up to twenty, as
        // the list there always held, from the schedule's list of what is next (a handful
        // of queries, not a cached answer). Never this event again on another date: a
        // weekly night's page does not need next week's as "more". Inside the sub-schedule
        // and the category the visitor is browsing: the page's links carry both.
        // is_scalar: ?category[]=x arrives as an array, and casting one is an error page.
        // A category is looked for further down the schedule's list than the plain
        // twenty are, or one whose events come later in line would have none.
        $moreCategory = is_scalar($category) ? (string) $category : '';
        $moreEvents = $this->upcomingEvents->upcomingForGuest($role, $selectedGroup, $moreCategory !== '' ? 80 : 21)
            ->reject(fn (array $row) => $row['event']->id === $event->id)
            ->when($moreCategory !== '', fn ($rows) => $rows->filter(fn (array $row) => (string) $row['event']->category_id === $moreCategory))
            ->take(20)
            ->values();
        // Their tickets, in ONE query: a row says what it costs and whether any are left
        // (partials/guest-ticket-chips), and read lazily that was a query a row. With them,
        // what the plan check behind a paid ticket asks each creator schedule, which on a
        // curator's page is a different schedule a row.
        Collection::make($moreEvents->pluck('event')->all())
            ->loadMissing(['tickets', ...$creatorPlanRelations]);
        $event->loadMissing(['approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')]);
        $photoLimitReached = ! (new ScheduleLimits($role))->canUploadPhoto();

        if ($viewer !== null) {
            $myPendingVideos = EventVideo::where('event_id', $event->id)
                ->where('user_id', $viewer->id)
                ->where('is_approved', false)
                ->get();
            $myPendingComments = EventComment::where('event_id', $event->id)
                ->where('user_id', $viewer->id)
                ->where('is_approved', false)
                ->with('user')
                ->get();
            $myPendingPhotos = EventPhoto::where('event_id', $event->id)
                ->where('user_id', $viewer->id)
                ->where('is_approved', false)
                ->get();

            // Every one of them, newest first: somebody who bought two tickets and then one
            // more has two ticket pages, and the page used to know about one of them.
            $userSales = Sale::with('saleTickets.ticket')
                ->where('event_id', $event->id)
                ->where('status', 'paid')
                ->where('is_deleted', false)
                ->where(function ($q) use ($viewer, $demoMode) {
                    $q->where('user_id', $viewer->id);

                    // Not for the shared demo account. Every visitor signed into it has the
                    // same address and the ticket forms prefill it, so the address would hand
                    // one visitor's ticket (its name, email and QR code) to the next, on
                    // every event they bought for. The demo's own purchases carry its
                    // user_id, and DemoService's reset detaches the rest.
                    //
                    // Nor for an address the account has not proved. The link below carries
                    // the sale's secret, so an email match is an authorisation decision: the
                    // same bar as AccountClaims::claimSalesByEmail(), and not one to leave to
                    // EnsureEmailIsVerified, whose redirect happens to keep unverified
                    // accounts off this page today.
                    if (! $demoMode && $viewer->hasVerifiedEmail()) {
                        $q->orWhere('email', $viewer->email);
                    }
                })
                ->when($date, fn ($q, $d) => $q->where('event_date', $d))
                // A series with no day left has no "this date": nothing is claimed about
                // tickets for days gone by.
                ->when($event->days_of_week && ! $date, fn ($q) => $q->whereRaw('1 = 0'))
                ->orderByDesc('id')
                ->limit(60)
                ->get();

            // The ones the page links: a buyer's own sale, which shows its whole party, and
            // a guest's row only where the party's buyer is somebody else. A buyer who typed
            // their own address on every guest's row matched every row of the party, and a
            // cap of six rows then cut the buyer's own, the oldest, first.
            $userPartyIds = $userSales->filter(fn ($sale) => $sale->group_id && $sale->isPrimarySale())->pluck('group_id');
            $userSales = $userSales->filter(fn ($sale) => ! $sale->group_id || $sale->isPrimarySale() || ! $userPartyIds->contains($sale->group_id))->values();
            $userSale = $userSales->first();
        }

        if ($role->isPro() && $role->feedback_enabled && $role->feedback_public && $event->isFeedbackEnabled($role)) {
            $query = $event->feedbacks()
                ->whereHas('sale', fn ($q) => $q->where('is_deleted', false)->where('status', 'paid'));
            if ($date) {
                $query->where('event_date', $date);
            }
            $stats = (clone $query)->selectRaw('COUNT(*) as count, ROUND(AVG(rating), 1) as avg_rating')->first();
            $feedbackCount = (int) $stats->count;
            $avgRating = (float) ($stats->avg_rating ?? 0);
            $publicFeedbacks = $query->with('sale')->latest()->limit(20)->get();
        }

        return ['moreEvents' => $moreEvents, 'photoLimitReached' => $photoLimitReached, 'myPendingVideos' => $myPendingVideos, 'myPendingComments' => $myPendingComments, 'myPendingPhotos' => $myPendingPhotos, 'userSales' => $userSales, 'userSale' => $userSale, 'publicFeedbacks' => $publicFeedbacks, 'feedbackCount' => $feedbackCount, 'avgRating' => $avgRating];
    }

    /** The fonts the page loads: the event's venue's and claimed performers', or the schedule's. */
    public function fonts(Role $role, $event): array
    {
        $fonts = [];
        if ($event) {
            if ($event->venue) {
                $fonts[] = $event->venue->font_family;
            }
            foreach ($event->roles as $each) {
                if ($each->isClaimed() && $each->isTalent()) {
                    $fonts[] = $each->font_family;
                }
            }
        } else {
            $fonts[] = $role->font_family;
        }

        $fonts = array_unique($fonts);

        return ['fonts' => $fonts];
    }

    /** The schedule page's next public events, for its title and description, where not yet asked. */
    public function scheduleUpcoming(Role $role, $event, $selectedGroup, $view, $upcoming): array
    {
        // The schedule page's next public events, the same for every visitor: its <title> says
        // "Upcoming Events" while there are any, and its meta description names the first few.
        // See AppGuestLayout::$upcoming. Only the schedule page itself (home or sub-schedule) looks,
        // and outside ?graphic=1 the lookup above has already made it.
        if ($upcoming === null && $view === 'role/show-guest' && ! $event) {
            $upcoming = $this->upcomingEvents->upcomingForGuest($role, $selectedGroup, 50);
        }

        return ['upcoming' => $upcoming];
    }
}
