<?php

namespace App\Actions\Schedules\Guest;

use App\Models\Event;
use App\Models\Role;
use App\Queries\Events\GuestEventLookup;
use App\Services\Events\EventUrls;
use App\Services\Links\ShortLinks;
use App\Services\Links\SocialPlatforms;
use App\Services\Links\WebAddresses;
use App\Services\Schedules\ScheduleAccess;
use App\Utils\DateUtils;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Closure;

/**
 * What a guest address means (RoleGuestController::viewGuest(), the schedule's public page and an
 * event's): which schedule, then which event, sub-schedule and date, and the schedule an event is
 * shown beside. An address that does not resolve to a page comes back as a GuestPageOutcome (a 404,
 * a redirect, a short link, a registration link) for the door to answer; one that does, as a
 * GuestAddress for the page view-model (App\View\GuestSchedulePage).
 *
 * Between schedule() and address() the door does what belongs to the request: the language, the
 * placeholder page, the promoter's link and the signup embed. The event's photo gallery
 * (EventFanContentController::photoGallery()) asks schedule() and shownBeside() too.
 */
final class ResolveGuestPage
{
    public function __construct(private GuestEventLookup $guestEvents) {}

    /**
     * The schedule the address names, or a 404 (missing, deleted, or not published), or the app
     * for one of an unpublished schedule's own people.
     */
    public function schedule($subdomain, $user): Role|GuestPageOutcome
    {
        $role = Role::subdomain($subdomain)->with('groups')->first();

        // is_deleted too, not just isClaimed(). An admin releasing a squatted subdomain renames
        // this row, but the API delete, unfollow and merge paths have all been soft-deleting
        // WITHOUT renaming - so those schedules kept serving this page indefinitely while their
        // owner had already lost access to them (User::roles() filters is_deleted). The web app
        // manifest has always filtered here; this makes the page agree with it.
        //
        // A 404, not the redirect to the app it used to be: that sent a mistyped subdomain - and a
        // crawler following a dead link - to the login page with a 302, which search engines file
        // as a soft 404 on the app host. There is no schedule here to render a tenant 404 for, so
        // this is the platform's, and in an embed an empty one.
        if (! $role || $role->is_deleted) {
            return GuestPageOutcome::notFound();
        }

        // Not published: nobody has verified a contact on it, and it is not a placeholder either.
        // Its own people are sent into the app, where finishing that is one step away. Anybody else
        // gets exactly what an address matching no schedule gets. Not the schedule's own 404,
        // which printed its name for anybody who guessed the address, and not the redirect before
        // that, which answered a crawler with a 302 to the login page: a soft 404, filed against
        // the app host. Not recorded as a missing address - the address is fine, the schedule just
        // is not public yet.
        //
        // Ahead of the language block, which answers ?lang= with a redirect: after it, adding
        // ?lang=zz told an unpublished schedule (a 302) from a missing one (a 404).
        if (! $role->isClaimed() && ! (new ScheduleAccess($role))->isClaimable()) {
            if ($user && ($user->isMember($role->subdomain) || $user->isAdmin())) {
                return GuestPageOutcome::redirect(app_url());
            }

            return GuestPageOutcome::notFound();
        }

        return $role;
    }

    /**
     * The event, sub-schedule and date the rest of the address names, the slug ladder (owned short
     * link, event, sub-schedule, event by slug, suggested short link, 404) with the redirects on the
     * way, and then the schedule the event is shown beside and the month the page opens on.
     *
     * @param  Closure(Event): bool  $bypassesPassword  whether the visitor gets past a password event's prompt
     */
    public function address(GuestAddressQuery $asked, Role $role, $subdomain, $slug, $id, $date, $user, Closure $bypassesPassword): GuestAddress|GuestPageOutcome
    {
        $resolved = $this->event($asked, $role, $subdomain, $slug, $id, $date, $user, $bypassesPassword);
        if ($resolved instanceof GuestPageOutcome) {
            return $resolved;
        }
        ['otherRole' => $otherRole, 'event' => $event, 'selectedGroup' => $selectedGroup, 'requestedOccurrence' => $requestedOccurrence, 'date' => $date, 'month' => $month, 'year' => $year, 'slug' => $slug] = $resolved;

        ['otherRole' => $otherRole, 'date' => $date, 'month' => $month, 'year' => $year] = $this->display($role, $event, $subdomain, $slug, $date, $month, $year, $otherRole);

        return new GuestAddress($role, $event, $otherRole, $selectedGroup, $date, $requestedOccurrence, $month, $year);
    }

    /**
     * @param  Closure(Event): bool  $bypassesPassword
     */
    private function event(GuestAddressQuery $asked, Role $role, $subdomain, $slug, $id, $date, $user, Closure $bypassesPassword): array|GuestPageOutcome
    {
        $otherRole = null;
        $event = null;
        $selectedGroup = null;
        // The occurrence the URL asked for, once it is known to be one. See the event branch.
        $requestedOccurrence = null;
        // Support both path params and query params (backwards compatibility).
        // ?date[]=x hands strtotime() an array, which is a TypeError, so only take a string.
        $requestDate = is_string($asked->date) ? $asked->date : null;
        // Kept before the merge below: only the PATH form is a crawlable, self-canonical URL, so
        // only it is redirected away from a date that is not an occurrence. See the guard further
        // down, which also needs it to know a path date was nulled here.
        $routeDate = $date;
        $date = $date ?: ($requestDate ? date('Y-m-d', strtotime($requestDate)) : null);
        // A real calendar date, not merely the shape of one. The route only constrains {date} to
        // \d{4}-\d{2}-\d{2}, which 2026-13-45 satisfies, and Carbon::parse() below (and in
        // EventRepo::getEvent()) throws on it - a 500 - while 2026-02-30 silently rolls over to
        // March 2nd.
        if ($date && ! Event::isOccurrenceDate($date)) {
            $date = null;
        }
        $eventIdParam = $id ? UrlUtils::decodeId($id) : ($asked->id ? UrlUtils::decodeId($asked->id) : null);

        if ($date && $date != '1970-01-01') {
            $dateObj = Carbon::parse($date);
            $month = $dateObj->month;
            $year = $dateObj->year;
        } else {
            $month = DateUtils::normalizeMonth($asked->month);
            $year = DateUtils::normalizeYear($asked->year);
        }

        if ($slug) {
            // Check if slug is a social link's short URL. An event id in the URL means the
            // slug names an event, even one named after a platform, so don't redirect off-site.
            //
            // Scoped to the links this schedule actually HAS, not the global platform list: the
            // old in_array(getUniquePlatforms()) fired even with no such link, so a schedule with
            // an event slugged "discord" and no Discord link bounced /discord to its home page.
            if (! $eventIdParam && ($social = $this->resolveSocialLink($role, $slug))) {
                return GuestPageOutcome::social($social);
            }

            // An event id identifies an event, so resolve it before treating the slug as a group
            // slug. Otherwise an event sharing its sub-schedule's slug is shadowed by the group.
            if ($eventIdParam) {
                $event = $this->eventById($subdomain, $slug, $date, $eventIdParam, $role, $user);
            }

            // No event resolved, so check if slug is a group slug
            if (! $event) {
                $group = $role->groups ? $role->groups->where('slug', $slug)->first() : null;

                if ($group) {
                    $selectedGroup = $group;
                    $slug = ''; // Clear slug since it's a group, not an event
                } elseif (! $eventIdParam) {
                    // Try to find event by slug
                    $event = $this->guestEvents->getEvent($subdomain, $slug, $date, $eventIdParam, $role);
                }
            }

            // The lookups above ask for the schedule's link in one query and load the event's
            // schedules in the next. A link removed in between (the hourly demo reset deletes and
            // rebuilds them) leaves an event with no row for this schedule, and the page reads
            // that row's pivot: it answers as an event that is not there.
            if ($event && ! $event->roles->contains('id', $role->id)) {
                $event = null;
            }

            if ($event) {
                // Block direct URL access to draft events and appointment bookings for non-members:
                // they answer as an event that is not there. See Event::isMembersOnly().
                if ($event->isMembersOnly() && (! $user || (! $user->isMember($subdomain) && ! $user->isAdmin()))) {
                    $event = null;
                }
            }

            // Unlisted (is_private) events are reachable by direct link - "not listed, anyone with the
            // link can view". They are excluded from every listing, feed and search, but the direct URL
            // renders for anyone holding it. Password-protected private events still fall through to the
            // password gate below; Draft/Internal (is_draft) remain members-only via their own guard.

            if ($event) {
                // A date in the URL has to be a real occurrence of this event. The route only
                // constrains the SHAPE of {date} ('\d{4}-\d{2}-\d{2}'), so without this every
                // well-formed date rendered a distinct, self-canonical, index,follow page with
                // identical content and a synthesized startDate - 1999-01-03 and 2099-12-25 both
                // returned 200. That is an unbounded duplicate-content space, and Google had
                // crawled its way to ~164k "Crawled - currently not indexed" URLs against a
                // sitemap advertising ~5k. matchesDate() covers the non-recurring case too (it
                // range-checks multi-day events and isSameDay()s the rest), so it is applied to
                // every event rather than gated on days_of_week.
                //
                // '1970-01-01' from a ?date= is not a user-supplied date: date('Y-m-d',
                // strtotime($bad)) yields it for an unparseable value, so drop it the way the
                // month/year branch above already does. A PATH 1970-01-01 is nulled here too, and
                // then redirects below like any other date that is not an occurrence.
                if ($date === '1970-01-01') {
                    $date = null;
                }

                $isOccurrence = $date && $event->matchesDate($date, $event->scheduleTimezone());

                // $date is null here for a path date isOccurrenceDate() rejected above, so an
                // impossible date (2026-13-45) redirects exactly like a well-formed non-occurrence.
                if ($routeDate && ! $isOccurrence) {
                    return $this->toUndatedAddress($event, $asked, $subdomain);
                }

                if (! $isOccurrence) {
                    // A ?date= that is not an occurrence is dropped rather than redirected: a
                    // malformed query param must not break an otherwise valid event page (pinned
                    // by RoleGuestSurfaceCharacterizationTest, where strtotime() rolls
                    // '2026-02-30' over to a real but non-occurring date), and leaving it set
                    // would hand og:url and the password prompt below a dated URL that redirects
                    // away. (The canonical never carries a date.)
                    $date = null;
                }

                // Taken before the backfills below put a date the visitor did NOT ask for in its
                // place: the password prompt posts this back, so only a requested occurrence
                // returns them to a dated URL. The event page's og:url reads it for the same
                // reason - see AppGuestLayout::$occurrenceDate.
                $requestedOccurrence = $date;

                if ($registration = $this->directRegistration($event, $asked, $bypassesPassword)) {
                    return $registration;
                }

                $date = $this->nextOccurrenceIfUndated($event, $date);
            } elseif (! $selectedGroup) {
                return $this->lastRung($role, $slug, $eventIdParam);
            }
        }

        $selectedGroup = $this->groupFromQuery($asked, $role, $selectedGroup);

        return ['otherRole' => $otherRole, 'event' => $event, 'selectedGroup' => $selectedGroup, 'requestedOccurrence' => $requestedOccurrence, 'date' => $date, 'month' => $month, 'year' => $year, 'slug' => $slug];
    }

    /**
     * The event an id in the address names: a published one through the guest lookup, or for one
     * of the schedule's own people, one still waiting for the schedule's answer or a draft.
     */
    private function eventById($subdomain, $slug, $date, $eventIdParam, Role $role, $user): ?Event
    {
        $event = $this->guestEvents->getEvent($subdomain, $slug, $date, $eventIdParam, $role);

        // Fallback: allow schedule members to view pending (not yet accepted) or draft events
        if (! $event && $user && $user->isMember($subdomain)) {
            $event = Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
                ->where('id', $eventIdParam)
                ->where(function ($q) use ($role) {
                    $q->whereHas('roles', fn ($q) => $q->where('role_id', $role->id)->whereNull('is_accepted'))
                        ->orWhere(function ($q) use ($role) {
                            $q->where('is_draft', true)
                                ->whereHas('roles', fn ($q) => $q->where('role_id', $role->id));
                        });
                })
                ->first();
        }

        return $event;
    }

    /**
     * A path date that is not an occurrence of the event goes to the event's undated address.
     */
    private function toUndatedAddress(Event $event, GuestAddressQuery $asked, $subdomain): GuestPageOutcome
    {
        // Redirect rather than 404. Stored dates build user-facing URLs all over
        // the app - Sale::getEventUrl() on the buyer's tickets page and the
        // owner's sales table, the Stripe cancel URL, waitlist mail, the
        // ticket-confirmation push - and every one of them stops matching the
        // moment an owner edits the recurrence. Excluding a single date IS the
        // "cancel this occurrence" feature, which is precisely when a ticket
        // holder is most likely to click their link, so 404ing here would break a
        // paying customer's own confirmation.
        //
        // 302 rather than 301: the state is revocable (an owner can re-include an
        // excluded date) and a cached 301 would strand that visitor on the undated
        // page for good. Either way the duplicate 200 is gone, which is all the
        // crawl problem needed - Googlebot only follows dates it finds linked.
        //
        // To the UNDATED URL, never getGuestUrl($subdomain). Handed no date, that one
        // re-adds the series' first date, and when the first date is not an occurrence
        // either (excluded, or a starts_at weekday outside days_of_week) the target was
        // this very request: 25 of the 159 dated recurring URLs in the sitemap 302'd
        // to themselves forever. The undated URL has no date to reject, so this is
        // always the last hop.
        //
        // Same host as the request, not getCanonicalUrl(), which can name another one
        // (the custom domain, or whichever schedule accepted the event) - a subdomain
        // visitor must not be thrown onto it mid-checkout. The canonical tag does the
        // consolidating: it names this same undated series URL, on the home host.
        //
        // reflash(): this can be the second hop of a redirect that already carries a
        // flash - a stored link followed after its date was excluded, say - and without
        // it the flash would expire here, one request before the page that shows it.
        // The fan-content confirmations used to come this way, landing on the
        // first-date URL; EventUrls::fanContentReturnUrl() now names a real occurrence or
        // none.
        $target = (new EventUrls($event))->getUndatedGuestUrl($subdomain);

        if ($query = $asked->queryString) {
            $target .= (str_contains($target, '?') ? '&' : '?').$query;
        }

        return GuestPageOutcome::redirect($target, 302, reflash: true);
    }

    private function directRegistration(Event $event, GuestAddressQuery $asked, Closure $bypassesPassword): ?GuestPageOutcome
    {
        // Direct registration: the event's address with a trailing slash goes straight to
        // its registration link. Only to a link a browser should open, and only for a
        // visitor the password gate below would let through - this runs before that gate,
        // and used to hand a password event's link to anybody who added the slash.
        // Otherwise the request falls through to the page, which asks for the password.
        $registrationHref = $asked->trailingSlash ? $event->registrationHref() : null;

        if ($registrationHref && (! $event->isPasswordProtected() || $bypassesPassword($event))) {
            return GuestPageOutcome::registration($registrationHref, $event);
        }

        return null;
    }

    /**
     * The date an undated series page opens on.
     */
    private function nextOccurrenceIfUndated(Event $event, $date)
    {
        if (! $date && $event->days_of_week) {
            // The next REAL occurrence, not merely the next matching weekday.
            //
            // This used to scan days_of_week alone, and EventRepo::saveEvent() writes
            // '1111111' for daily, monthly_date, monthly_weekday and yearly "for query
            // compatibility" (:1066) - so for a monthly or yearly event it answered TODAY,
            // a day the event does not occur on. Nothing then re-checked it: the
            // matchesDate() guard above runs on the URL-SUPPLIED date and this backfill
            // runs after it.
            //
            // That date is not cosmetic. It is what event/tickets.blade.php:1180 and
            // event/rsvp.blade.php:341 post as event_date, and guest checkout does not
            // validate it - so a monthly event booked sales against a non-occurrence, and
            // the buyer's ticket URL, the door scanner's QR and the calendar entry all
            // inherited it.
            //
            // Null when there is no occurrence within a year (a recurrence that has already
            // ended), which is the honest answer and what the rest of this method already
            // handles. The old loop had no bound at all and spun forever on '0000000'.
            $date = $event->nextOccurrenceFrom();
        }

        return $date;
    }

    /**
     * A slug that is no sub-schedule and no event: a short link to a platform the schedule has a
     * link on, or the address is missing.
     */
    private function lastRung(Role $role, $slug, $eventIdParam): GuestPageOutcome
    {
        // Last rung: a link whose domain we do not recognise answers to its brand name.
        // Deliberately BELOW the sub-schedule and event lookups above - a slug nobody
        // asked for must never cost the schedule a page of its own - and still behind the
        // $eventIdParam guard, because an id in the URL means the slug names an event.
        if (! $eventIdParam && ($social = $this->resolveSocialLink($role, $slug, true))) {
            return GuestPageOutcome::social($social);
        }

        // Bottom of the ladder: not a short link, not a sub-schedule, not an event. This
        // used to 302 to the schedule home, which made a dead event address look alive -
        // the visitor got a working calendar, and recordView() below booked the hit
        // against the schedule and against NO event, so the event the address was
        // supposed to name sat at zero views forever. That is indistinguishable from
        // "analytics is broken", and is how it was reported.
        //
        // Safe to 404 here precisely because of the rungs above: owned and platform short
        // links returned at the top of this method, a sub-schedule slug set
        // $selectedGroup (which this arm's elseif excludes), and suggested short links
        // returned immediately above. SocialShortLinkTest pins all of them.
        return GuestPageOutcome::missing($slug);
    }

    /**
     * The sub-schedule a ?schedule= names, when the path named none.
     */
    private function groupFromQuery(GuestAddressQuery $asked, Role $role, $selectedGroup)
    {
        // Also check for schedule parameter in query string
        if (! $selectedGroup && $asked->hasSchedule) {
            $scheduleSlug = $asked->schedule;
            if ($role->groups) {
                $group = $role->groups->where('slug', $scheduleSlug)->first();
                if ($group) {
                    $selectedGroup = $group;
                }
            }
        }

        return $selectedGroup;
    }

    private function display(Role $role, $event, $subdomain, $slug, $date, $month, $year, $otherRole): array
    {
        if ($event) {
            $otherRole = $this->shownBeside($role, $event, $subdomain, $slug);

            if ($event->starts_at && ! $date) {
                // The schedule-local calendar date, not the UTC one: getStartDateTime() applies
                // $date after converting to the schedule timezone, so the UTC date of an evening
                // event west of UTC would render the whole page a day late.
                $startAtDate = Carbon::parse($event->saleEventDateFromStartsAt());
                $month = $startAtDate->month;
                $year = $startAtDate->year;
                if (! $event->days_of_week) {
                    $date = $startAtDate->format('Y-m-d');
                }
            }
        }

        if (! $month) {
            $month = now()->month;
        }

        if (! $year) {
            $year = now()->year;
        }

        return ['otherRole' => $otherRole, 'date' => $date, 'month' => $month, 'year' => $year];
    }

    /**
     * The schedule an event is shown beside, on its page and its photo gallery: from a curator, the
     * first claimed performer or else the claimed venue; from the venue, the performer the address
     * names or else the first; from elsewhere, the venue; and the schedule itself where there is
     * nobody to show.
     */
    public function shownBeside(Role $role, Event $event, $subdomain, $slug): Role
    {
        if ($role->isCurator()) {
            // When viewing from curator, prioritize first claimed talent, fallback to claimed venue
            $talentRoles = $event->roles->filter(fn ($r) => $r->type === 'talent');
            $claimedTalent = $talentRoles->first(fn ($r) => $r->isClaimed());
            if ($claimedTalent) {
                $otherRole = $claimedTalent;
            } elseif ($event->venue && $event->venue->isClaimed()) {
                $otherRole = $event->venue;
            } else {
                $otherRole = $role;
            }
        } elseif ($event->venue) {
            if ($event->venue->subdomain == $subdomain) {
                // When viewing from venue, find a talent role (exclude venue from roles)
                $talentRoles = $event->roles->filter(fn ($r) => $r->type === 'talent');
                if ($talentRoles->count() > 0) {
                    // Prioritize the role matching the URL slug, otherwise use first talent
                    $otherRole = $talentRoles->firstWhere('subdomain', $slug) ?? $talentRoles->first();
                } else {
                    $otherRole = $role;
                }
            } else {
                $otherRole = $event->venue;
            }
        } else {
            $otherRole = $role;
        }

        return $otherRole;
    }

    /**
     * The social link a short-URL slug points at, or null when the schedule owns no such slug.
     *
     * A link answers to its domain-derived platform slug, to the owner's custom one when set, and
     * - for a domain we do not recognise - to its brand name, so promee.co.il gets /promee the
     * same way facebook.com gets /facebook. Role::shortLinkSlugs() decides which, once, for the
     * whole set; this only picks the row out of that map.
     *
     * $suggested selects the TIER, because the two sit at different points in viewGuest's ladder.
     * An OWNED slug (typed, or platform-derived) resolves ahead of events and sub-schedules, so a
     * /facebook already printed on a flyer cannot be taken away by somebody naming an event
     * "Facebook". A SUGGESTED one resolves last, after both: the schedule never asked for it, so
     * it must never cost the schedule a page of its own.
     *
     * 'key' is what the click is counted under, and is deliberately NOT the slug: a visit to
     * /facebook and a visit to a custom /fb are the same link and must land in one bucket rather
     * than splitting a platform's existing history in two.
     *
     * @return array{url: string, key: string}|null
     */
    private function resolveSocialLink(Role $role, string $slug, bool $suggested = false): ?array
    {
        $slug = strtolower(trim($slug));

        if ($slug === '') {
            return null;
        }

        $links = $role->decodeLinks('social_links');

        // The platform pass runs FIRST: a custom slug equal to a platform name is rejected at save
        // time, so this only tie-breaks rows written before that validation existed, but it is what
        // makes "a printed slug cannot be stolen" structural rather than a thing to remember. It is
        // also the alias pass - shortLinkSlugs() reports one slug per link, so a facebook.com link
        // carrying a custom /fb is only listed there under "fb".
        //
        // A link with no safe href (WebAddresses::safeHref() - a javascript: value, free text) is
        // skipped by both passes, so its slug answers as an unknown one does. A scheme-less link
        // redirects to its https:// form rather than to a path on this host.
        //
        // The click is counted under the link's own key (ShortLinks::clickKeys()), which the
        // links tab reads its total from: the platform's name for the first link on a platform,
        // the short link for any other.
        $keys = $role->socialClickKeys();

        if (! $suggested) {
            foreach ($links as $i => $link) {
                if (is_string($link->url) && SocialPlatforms::detectPlatform($link->url) === $slug
                    && ($href = WebAddresses::safeHref($link->url)) !== null) {
                    return ['url' => $href, 'key' => ($keys[$i] ?? '') !== '' ? $keys[$i] : $slug];
                }
            }
        }

        $slugs = $role->shortLinkSlugs();

        foreach ($links as $i => $link) {
            if (($slugs[$i] ?? '') !== $slug) {
                continue;
            }

            // linkSlug() is non-empty exactly for the slugs the schedule owns, so this is the
            // tier test. Skipping rather than returning null keeps a suggested slug resolvable
            // even when an owned slug elsewhere in the map happens to read the same.
            if ((ShortLinks::linkSlug($link) !== '') === $suggested) {
                continue;
            }

            if (! is_string($link->url) || ($href = WebAddresses::safeHref($link->url)) === null) {
                continue;
            }

            return ['url' => $href, 'key' => ($keys[$i] ?? '') !== '' ? $keys[$i] : $slug];
        }

        return null;
    }
}
