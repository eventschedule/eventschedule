<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\Role;
use App\Services\GuestPages\GuestSeo;
use App\Services\Links\ShortLinks;
use App\Services\Schedules\ScheduleUrls;
use App\Utils\UrlUtils;

/**
 * Where an event lives: its guest URL (dated or not, on which schedule's host), its canonical URL
 * and the schedule that serves it, the slug a URL carries (Event::SHADOWED_SLUGS), its short and
 * gallery URLs, its add-to-calendar links, and the title and meta description those carry. Moved
 * verbatim from App\Models\Event (REFACTOR_PLAN.md P-B). The model keeps one-line delegates for
 * getGuestUrl() and getCanonicalUrl(), which pages read everywhere (Role has both too); the other
 * methods' callers build this class with the event (`new EventUrls($event)`), or call its statics.
 */
final class EventUrls
{
    public function __construct(private Event $event) {}

    public function getGuestUrl($subdomain = false, $date = null, $useCustomDomain = false, $includeId = true)
    {
        $data = $this->getGuestUrlData($subdomain, $date, $includeId);

        if (! $data['subdomain']) {
            \Log::error('No subdomain found for event '.$this->event->id);

            return '';
        }

        return $this->buildGuestUrl($data, $useCustomDomain);
    }

    /**
     * This event's guest URL with no date segment, recurring or not.
     *
     * getGuestUrl($subdomain) is NOT that for a recurring event: handed a null date,
     * getGuestUrlData() re-adds the series' first date, so it names one specific occurrence - and
     * that date need not be an occurrence at all (an excluded first date, or a starts_at weekday
     * outside days_of_week). Redirecting a non-occurrence there sent 25 of the 159 dated recurring
     * URLs in the sitemap to themselves forever. Anything that has to land on the series rather
     * than on its first night uses this. For a one-off event the two are the same URL.
     */
    public function getUndatedGuestUrl($subdomain = false, $useCustomDomain = false): string
    {
        return $this->getGuestUrl($subdomain, false, $useCustomDomain);
    }

    /**
     * Build the guest URL from already-resolved getGuestUrlData() output. Split out so callers
     * that hold the data can reuse it instead of resolving it a second time.
     */
    private function buildGuestUrl(array $data, $useCustomDomain)
    {
        // Select the correct route name based on available data
        $routeName = 'event.view_guest';
        if (isset($data['date'])) {
            $routeName = 'event.view_guest_full';
        } elseif (isset($data['id'])) {
            $routeName = 'event.view_guest_with_id';
        }

        // Check if the role has a custom domain
        $role = $this->event->roles->first(function ($role) use ($data) {
            return $role->subdomain == $data['subdomain'];
        });

        if ($role && $useCustomDomain && ($domain = (new ScheduleUrls($role))->handedOutCustomDomain())) {
            return $domain.route($routeName, $data, false);
        }

        return route($routeName, $data);
    }

    public function getPhotoGalleryUrl($subdomain = false, $date = null)
    {
        $url = $this->getGuestUrl($subdomain, $date);

        return $url ? $url.'/photos' : '';
    }

    /**
     * Where a fan's video, comment or photo sends them back to: the occurrence the form posted
     * (event_date), or its gallery, at the answer that stands where the form was.
     *
     * The content is stored under that date, and the page lists the poster's pending items by
     * date, so this has to be that occurrence. getGuestUrl($subdomain), which every one of these
     * redirects used, names the series' FIRST date instead: the item just posted was not listed
     * there, and on a series whose first date is gone the URL bounced once more. A date that is no
     * occurrence of this event - excluded since, or none posted - gives the undated series or
     * gallery (false), never the first date. A one-off event's URL has no date either way.
     */
    public function fanContentReturnUrl($subdomain, $date, bool $gallery = false): string
    {
        $date = $this->event->days_of_week && Event::isOccurrenceDate($date)
            && $this->event->matchesDate($date, $this->event->scheduleTimezone()) ? $date : false;

        return ($gallery ? $this->getPhotoGalleryUrl($subdomain, $date) : $this->getGuestUrl($subdomain, $date)).'#'.FanContentLanding::ANSWER;
    }

    /**
     * The event's canonical guest URL: its undated URL on its home schedule, which for a recurring
     * event is the series URL. See canonicalTarget().
     */
    public function getCanonicalUrl()
    {
        $url = $this->getCanonicalUrlOrNull();

        if ($url === null) {
            \Log::error('No subdomain found for event '.$this->event->id);

            return '';
        }

        return $url;
    }

    /**
     * getCanonicalUrl() without the log-and-empty-string fallback: returns null when the event
     * has no routable subdomain. Stays silent, so bulk callers that walk every event in the
     * database (the sitemap) cannot flood the log.
     */
    public function getCanonicalUrlOrNull()
    {
        return $this->canonicalTarget()[0];
    }

    /**
     * The photo gallery's canonical: the gallery of $date, a recurring event's occurrence, on the
     * home host - or with no date, the series gallery.
     *
     * Unlike the event page, a dated gallery is its own canonical: it shows that night's photos,
     * which no other gallery of the series does. It used to canonicalize to the undated gallery,
     * whose next-occurrence fill-in shows a different night every week. canonicalTarget() drops
     * the date of a one-off event, whose one gallery is the canonical whatever the URL.
     */
    public function getCanonicalPhotoGalleryUrl(?string $date = null): string
    {
        $url = $date ? $this->canonicalTarget($date)[0] : $this->getCanonicalUrl();

        return $url ? $url.'/photos' : '';
    }

    /**
     * The event's canonical URL, and the schedule it is canonical on.
     *
     * No date. Every occurrence of a recurring series canonicalizes to the series URL
     * /{slug}/{id}: the dated URLs all carry the same page, and a weekly event made 52 of them a
     * year, each self-canonical. The undated URL used to canonicalize to "today's" occurrence
     * instead, a target that moved every day. The dated URLs still render - sales are keyed by
     * event_date, and tickets, email, the Stripe cancel URL and waitlist mail all link to them -
     * they just stop competing with the series. A one-off event's URL never had a date, so it is
     * unchanged. $date names one occurrence on the same home host, for two callers: og:url, the
     * share target of a dated event page (which Google ignores for canonicalization), and a dated
     * photo gallery's canonical (getCanonicalPhotoGalleryUrl()), since each night's gallery shows
     * photos no other one does. Never pass one for an event page's canonical.
     *
     * The home schedule is the one getGuestUrlData() picks - the claimed performer, then the
     * claimed venue, then the creator - but only while that schedule SERVES the event: its pivot
     * accepted, claimed, and not deleted. Every guest lookup requires that (GuestEventLookup::getEvent()
     * requires is_accepted on the host), while saveEvent() leaves a claimed performer on a venue's
     * or curator's event pending until they accept, so a pick that ignored the pivot named a host
     * where the event 404s, in the canonical and in the sitemap built from it. When the pick does
     * not serve it, the first schedule that does takes over: a performer, then a venue, then
     * anything else, lowest id first so the choice cannot drift between requests
     * (servingHome()). getGuestUrlData() now makes that swap itself for a link that names no
     * schedule, so the servingHome() branch below is only a fallback for an event it could pick
     * no schedule for at all. The URL comes from getGuestUrlData(), whose venue/performer slug
     * rule is exactly what that schedule's own calendar links to; the id resolves it either way.
     *
     * The custom domain is used only when it is the home schedule's main address (served directly
     * on it, and the owner has not made the subdomain the main one: ScheduleUrls::mainAddressIsCustomDomain());
     * redirect mode keeps the subdomain canonical. getGuestUrl() is deliberately not
     * this: email, graphics and every in-app link go through it and keep their dates, and one
     * that names its schedule keeps that host. One that names no schedule goes to a schedule
     * that serves the event, the same servingHome() choice as above.
     *
     * When no schedule serves the event yet (a member previewing one that is still pending), the
     * URL is the one getGuestUrlData() picked and there is no home.
     *
     * @return array{0: ?string, 1: ?Role} the URL (null when the event has no routable subdomain)
     *                                     and its home schedule (null when none serves the event)
     */
    public function canonicalTarget($date = null): array
    {
        // `?: false`, never null: handed null, getGuestUrlData() re-adds the series' first date.
        $date = $date ?: false;
        $data = $this->getGuestUrlData(false, $date);

        $picked = $data['subdomain']
            ? $this->event->roles->first(fn ($role) => $role->subdomain == $data['subdomain'])
            : null;

        if ($picked && self::servesGuestPage($picked)) {
            return [$this->buildGuestUrl($data, (new ScheduleUrls($picked))->mainAddressIsCustomDomain()), $picked];
        }

        $home = $this->servingHome();

        if ($home) {
            return [
                $this->buildGuestUrl($this->getGuestUrlData($home->subdomain, $date), (new ScheduleUrls($home))->mainAddressIsCustomDomain()),
                $home,
            ];
        }

        if (! $data['subdomain']) {
            return [null, null];
        }

        return [$this->buildGuestUrl($data, $picked && (new ScheduleUrls($picked))->mainAddressIsCustomDomain()), null];
    }

    /**
     * Whether $role, one of this event's roles, renders the event on its own host: the three
     * things RoleGuestController::viewGuest() and GuestEventLookup::getEvent() check before answering 200.
     * Needs the pivot, so only for a role that came through the roles relation.
     */
    private static function servesGuestPage(Role $role): bool
    {
        return $role->pivot
            && $role->pivot->is_accepted
            && $role->isClaimed()
            && ! $role->is_deleted;
    }

    /**
     * The first of this event's schedules that serves it (servesGuestPage()): a performer, then a
     * venue, then anything else, lowest id first so the choice cannot drift between requests.
     * Null when none does yet.
     */
    private function servingHome(): ?Role
    {
        $serving = $this->event->roles->filter(fn ($role) => self::servesGuestPage($role))->sortBy('id');

        return $serving->first(fn ($role) => $role->isTalent())
            ?? $serving->first(fn ($role) => $role->isVenue())
            ?? $serving->first();
    }

    /**
     * The route parameters of this event's guest URL.
     *
     * Only a recurring event's URL carries a date segment, and $date decides it:
     *  - null: the anchor date, the schedule-local date of starts_at - the series' FIRST date,
     *    which is not necessarily an occurrence. This is what every getGuestUrl($subdomain) call
     *    gets, including the links in email, sales and graphics.
     *  - false or '': no date, the undated series URL. See getUndatedGuestUrl().
     *  - a Y-m-d string: that occurrence.
     *
     * With the id included, a slug a route owns is written "{slug}-event". See SHADOWED_SLUGS.
     */
    public function getGuestUrlData($subdomain = false, $date = null, $includeId = true)
    {
        $venueSubdomain = $this->event->venue && $this->event->venue->isClaimed() ? $this->event->venue->subdomain : null;
        $roleSubdomain = $this->event->role() && $this->event->role()->isClaimed() ? $this->event->role()->subdomain : null;
        $namedBySchedule = (bool) $subdomain;

        if (! $subdomain) {
            $subdomain = $roleSubdomain ? $roleSubdomain : $venueSubdomain;
        }

        if (! $subdomain) {
            $subdomain = $this->event->creatorRole ? $this->event->creatorRole->subdomain : null;

            // Temp fix - remove once curator_id is corrected
            // Check if the given subdomain matches any of the roles
            if ($subdomain) {
                $matchingRole = $this->event->roles->first(function ($role) use ($subdomain) {
                    return $role->subdomain == $subdomain;
                });

                // If no matching role, try to find the first claimed role
                if (! $matchingRole) {
                    $claimedRole = $this->event->roles->first(function ($role) {
                        return $role->isClaimed();
                    });

                    if ($claimedRole) {
                        $subdomain = $claimedRole->subdomain;
                    }
                }
            }
        }

        // A link that names no schedule - every mail, notification and card that asks for "the"
        // event URL - goes where the event is shown. The pick above never looked at the pivot,
        // while every guest lookup does, so a performer who had not yet accepted a venue's or a
        // curator's event (or a deleted one) got the link, and it 404'd. The same serving schedule
        // canonicalTarget() falls back to; a schedule the caller names is the caller's choice, and
        // with none serving yet the pick stands.
        if (! $namedBySchedule && $subdomain) {
            $picked = $this->event->roles->first(fn ($role) => $role->subdomain == $subdomain);

            if (! $picked || ! self::servesGuestPage($picked)) {
                $subdomain = $this->servingHome()->subdomain ?? $subdomain;
            }
        }

        $slug = $this->event->slug;

        $isCurator = $this->event->creatorRole && $this->event->creatorRole->isCurator();
        if ($venueSubdomain && $roleSubdomain && ! $isCurator) {
            $slug = $venueSubdomain == $subdomain ? $roleSubdomain : $venueSubdomain;
        }

        if ($date === null && $this->event->starts_at) {
            // The venue's calendar date, not the UTC one: this becomes the date segment of a
            // recurring event's guest URL, and the UTC date of an evening show west of UTC is
            // the following day - a weekday the recurrence does not fall on. (It also handles a
            // date-only starts_at, which the raw createFromFormat('Y-m-d H:i:s', ...) would throw on.)
            $date = $this->event->saleEventDateFromStartsAt();
        }

        $data = [
            'subdomain' => $subdomain,
            // Beside the id only: a bare /{slug} is looked up by the slug, so it has to stay as is.
            'slug' => $includeId ? self::guestUrlSlug($slug) : $slug,
        ];

        if ($includeId) {
            $data['id'] = UrlUtils::encodeId($this->event->id);
        }

        // Only include the date for recurring events, and only when the id is
        // also included. The dated guest route (event.view_guest_full) requires
        // the id segment, so a date without an id would be unroutable.
        if ($includeId && $date && $this->event->days_of_week) {
            $data['date'] = $date;
        }

        return $data;
    }

    /**
     * The slug segment of an event URL that also carries the event's id: $slug, or "{slug}-event"
     * when a route owns that word. See SHADOWED_SLUGS. For the few places that build such a URL
     * without getGuestUrlData().
     */
    public static function guestUrlSlug(?string $slug): ?string
    {
        return $slug !== null && in_array($slug, Event::SHADOWED_SLUGS, true) ? $slug.'-event' : $slug;
    }

    /**
     * $slug as an event may store it: "{slug}-event" when a route under a schedule's address owns
     * the word (ShortLinks::reservedPathSlugs()). The event's short link, /{slug} with no id, is
     * looked up by its slug, so an event slugged "book", "request" or "follow" was never reached
     * by it: the appointment booking page, the event submission flow or a follow answered instead.
     *
     * Applied wherever a slug is made or typed (SlugPatternUtils::generateSlug(), and a slug typed
     * into the editor). An event that already holds such a slug keeps it, and its editor shows the
     * link with the id instead (getShortGuestUrl()).
     */
    public static function storableSlug(string $slug): string
    {
        return in_array($slug, ShortLinks::reservedPathSlugs(), true) ? $slug.'-event' : $slug;
    }

    /**
     * The event's shortest guest URL, the one its editor shows and copies: /{slug} with no id, or
     * the URL with the id when a route owns that slug (see storableSlug()) or another event answers
     * the same short link (sharesItsShortAddress()). The slug here can be
     * another schedule's subdomain - on a venue, its event with a claimed act takes the act's - so
     * any event can meet this, whatever it is slugged itself.
     */
    public function getShortGuestUrl($subdomain = false, $useCustomDomain = false): string
    {
        $data = $this->getGuestUrlData($subdomain, false, false);
        $slug = $data['slug'];

        return $this->getGuestUrl($subdomain, false, $useCustomDomain, ! is_string($slug) || self::storableSlug($slug) !== $slug || $this->sharesItsShortAddress($data));
    }

    /**
     * Whether another event answers the same short link. The slug of a venue's event with a claimed
     * act is the act's subdomain, and /{venue}/{act} is looked up as the next event of the two
     * together (GuestEventLookup::getEvent()): with a second night of the act there, the editor's
     * link of one night opened the other. An event's own slug is its own on a schedule (a taken one
     * is refused), so only that pair of schedules can be shared.
     *
     * @param  array{subdomain: ?string, slug: ?string}  $data  getGuestUrlData() without the id
     */
    private function sharesItsShortAddress(array $data): bool
    {
        if ($data['slug'] === $this->event->slug) {
            return false;
        }

        $pair = $this->event->roles
            ->filter(fn ($role) => $role->subdomain === $data['subdomain'] || $role->subdomain === $data['slug'])
            ->pluck('id')
            ->values();

        if ($pair->count() !== 2) {
            return false;
        }

        return Event::query()
            ->whereKeyNot($this->event->id)
            ->where('is_draft', false)
            ->whereHas('roles', fn ($query) => $query->where('role_id', $pair[0])->where('is_accepted', true))
            ->whereHas('roles', fn ($query) => $query->where('role_id', $pair[1])->where('is_accepted', true))
            ->exists();
    }

    /**
     * "{name} at {where}" for calendar entries and feeds: the venue's name, else the domain of the
     * online link. Just the name when there is neither - never a dangling "{name} at", and never
     * "at Online", which reads as a place.
     */
    public function getTitle()
    {
        $where = ($this->event->venue ? $this->event->venue->getDisplayName() : '') ?: $this->event->getEventUrlDomain();

        if ($where === '') {
            return $this->event->name;
        }

        return str_replace([':role', ':venue'], [$this->event->name, $where], __('messages.event_title'));
    }

    /**
     * The event's meta description: GuestSeo::eventDescription(), which is where the rules live.
     *
     * $want/$viewingRole let the guest layout resolve by language instead of by the translate
     * boolean; a caller without them gets the viewing schedule's language, else the event's own.
     * $date is the occurrence the page is about - see GuestSeo::eventDescription().
     */
    public function getMetaDescription($date = null, ?string $want = null, ?Role $viewingRole = null)
    {
        $want ??= $viewingRole
            ? $viewingRole->displayLanguageCode()
            : (showing_translation($this->event) ? $this->event->getTranslationLanguageCode() : $this->event->getLanguageCode());

        return GuestSeo::eventDescription($this->event, is_string($date) ? $date : null, $want, $viewingRole);
    }

    /**
     * $details replaces the event's description in the entry. Emails pass the event's page URL:
     * the description rides in the link URL-encoded, at about 3.4KB per 1,000 characters and with
     * no length cap, so twice over (Google and Outlook) it can push a ticket email past Gmail's
     * 102KB clip, which hides everything below it, unsubscribe link included.
     */
    public function getGoogleCalendarUrl($date = null, ?string $details = null)
    {
        $title = $this->getTitle();
        $description = $details ?? $this->calendarDescription();
        $location = $this->event->venue ? $this->event->venue->bestAddress() : '';
        $duration = $this->event->duration > 0 ? $this->event->duration : 2;
        // Stamped as UTC: a dated occurrence must be rebuilt from the venue's time-of-day, or the
        // link lands a day early for an evening event west of UTC. (Matches FeedController's iCal.)
        $startAt = $date ? $this->event->occurrenceStartUtc($date) : $this->event->getStartDateTime();
        $startDate = $startAt->format('Ymd\THis\Z');
        $endDate = $startAt->addMinutes(Event::durationHoursToMinutes($duration))->format('Ymd\THis\Z');

        $url = 'https://calendar.google.com/calendar/r/eventedit?';
        $url .= 'text='.urlencode($title);
        $url .= '&dates='.$startDate.'/'.$endDate;
        $url .= '&details='.urlencode($description);
        $url .= '&location='.urlencode($location);

        return $url;
    }

    /**
     * The .ics download, on $subdomain when given. The event page passes the schedule it is showing:
     * the canonical schedule (false) can be an act that has not accepted the event yet, and the
     * download answers only where the event is accepted, as that schedule's page does. Emails pass
     * $useCustomDomain, as they do for every guest link.
     */
    public function getAppleCalendarUrl($date = null, $subdomain = false, bool $useCustomDomain = false)
    {
        $guestUrl = $this->getGuestUrl($subdomain, $date, $useCustomDomain);

        if (! $guestUrl) {
            return '';
        }

        return $guestUrl.'/ical';
    }

    /** $details: see getGoogleCalendarUrl(). */
    public function getMicrosoftCalendarUrl($date = null, ?string $details = null)
    {
        $title = $this->getTitle();
        $description = $details ?? $this->calendarDescription();
        $location = $this->event->venue ? $this->event->venue->bestAddress() : '';
        $duration = $this->event->duration > 0 ? $this->event->duration : 2;
        // See getGoogleCalendarUrl(): the stamp is UTC, so a dated occurrence needs the venue's
        // time-of-day rather than the UTC one.
        $startAt = $date ? $this->event->occurrenceStartUtc($date) : $this->event->getStartDateTime();
        $startDate = $startAt->format('Y-m-d\TH:i:s\Z');
        $endDate = $startAt->addMinutes(Event::durationHoursToMinutes($duration))->format('Y-m-d\TH:i:s\Z');

        $url = 'https://outlook.live.com/calendar/0/deeplink/compose?';
        $url .= 'subject='.urlencode($title);
        $url .= '&body='.urlencode($description);
        $url .= '&startdt='.$startDate;
        $url .= '&enddt='.$endDate;
        $url .= '&location='.urlencode($location);
        $url .= '&allday=false';

        return $url;
    }

    /** The text an add-to-calendar link describes the event with: its own description, else its schedule's. */
    private function calendarDescription(): string
    {
        return $this->event->description_html ? strip_tags($this->event->description_html) : ($this->event->role() ? strip_tags($this->event->role()->description_html) : '');
    }
}
