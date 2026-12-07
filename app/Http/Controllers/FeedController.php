<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Role;
use App\Queries\Schedules\ScheduleListColumns;
use App\Services\Calendars\IcsUtils;
use App\Services\Events\EventUrls;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Schedules\ScheduleUrls;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;

class FeedController extends Controller
{
    private const ICAL_PAGE_SIZE = 100;

    public function icalFeed($subdomain)
    {
        $role = Role::subdomain($subdomain)->first();

        // is_deleted as well as isClaimed(), matching viewGuest and the calendar feeds: these are
        // public, unauthenticated and cached for an hour, so without it a deleted schedule keeps
        // syndicating its events long after its page has gone.
        if (! $role || $role->is_deleted || ! $role->isClaimed()) {
            abort(404);
        }

        $now = Carbon::now('UTC');

        // hasUpcomingOccurrence(), as the RSS feed has it: "any series" loaded every series the
        // schedule ever ran, finished ones included, each with every schedule on it (a whole
        // roles row apiece), and a long-running calendar ran out of memory before writing a line.
        $events = Event::hasUpcomingOccurrence($now)
            ->whereIn('id', function ($query) use ($role) {
                $query->select('event_id')
                    ->from('event_role')
                    ->where('role_id', $role->id)
                    ->where('is_accepted', true);
            })
            ->where('is_private', false)
            ->where('is_draft', false)
            ->where('is_cancelled', false)
            ->whereNull('event_password')
            ->with($this->scheduleRelations())
            ->orderBy('starts_at')
            ->orderBy('id')
            // In pages, so what is held at once is one page of events and the text written so far,
            // however many events the schedule has.
            ->lazy(self::ICAL_PAGE_SIZE);

        $domain = parse_url(config('app.url'), PHP_URL_HOST) ?: 'eventschedule.com';
        $timezone = $role->timezone ?: 'UTC';
        $calName = $role->name ?: $subdomain;

        $ical = "BEGIN:VCALENDAR\r\n";
        $ical .= "VERSION:2.0\r\n";
        $ical .= "PRODID:-//Event Schedule//EN\r\n";
        $ical .= "CALSCALE:GREGORIAN\r\n";
        $ical .= "METHOD:PUBLISH\r\n";
        $ical .= 'X-WR-CALNAME:'.$this->escapeIcalText($calName)."\r\n";
        $ical .= 'X-WR-TIMEZONE:'.$timezone."\r\n";

        $written = 0;

        foreach ($events as $event) {
            // A page's events are freed only when PHP looks for reference cycles (an event and its
            // schedules' pivots point at each other), which it does by its own count, not ours: so
            // several pages were held at once. Look once a page.
            if (++$written % self::ICAL_PAGE_SIZE === 0) {
                gc_collect_cycles();
            }

            if ($event->days_of_week) {
                // Recurring event: generate individual entries for next 90 days
                $checkDate = Carbon::now($timezone)->startOfDay();
                $endDate = $checkDate->copy()->addDays(90);

                while ($checkDate->lte($endDate)) {
                    if ($event->matchesDate($checkDate)) {
                        $ical .= $this->buildVevent($event, $domain, $role, $checkDate->format('Y-m-d'));
                    }
                    $checkDate->addDay();
                }
            } else {
                $ical .= $this->buildVevent($event, $domain, $role);
            }
        }

        $ical .= 'END:VCALENDAR';

        return response($ical, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function rssFeed($subdomain)
    {
        $role = Role::subdomain($subdomain)->first();

        if (! $role || $role->is_deleted || ! $role->isClaimed()) {
            abort(404);
        }

        $now = Carbon::now('UTC');
        $timezone = $role->timezone ?: 'UTC';

        // hasUpcomingOccurrence() rather than "any series": every item is now expanded before the
        // cut below, so a finished series would cost 91 matchesDate() calls to find nothing.
        //
        // Two passes, so memory does not grow with the schedule: the first walks every upcoming
        // event a page at a time with only its own schedule (for the timezone) and keeps when each
        // item starts; the second loads the 50 that make the cut with what the page shows. Loading
        // every event with its schedules at once took a curator's feed past 250 MB.
        $relations = $this->scheduleRelations();
        $events = Event::hasUpcomingOccurrence($now)
            ->whereIn('id', function ($query) use ($role) {
                $query->select('event_id')
                    ->from('event_role')
                    ->where('role_id', $role->id)
                    ->where('is_accepted', true);
            })
            ->where('is_private', false)
            ->where('is_draft', false)
            ->where('is_cancelled', false)
            ->whereNull('event_password')
            ->with(['creatorRole' => $relations['creatorRole']])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->lazy(self::ICAL_PAGE_SIZE);

        // One item per one-off event, and the next occurrence of each series: [id, date, starts].
        $items = [];
        $seen = 0;

        foreach ($events as $event) {
            if (++$seen % self::ICAL_PAGE_SIZE === 0) {
                gc_collect_cycles();
            }

            if ($event->days_of_week) {
                $checkDate = Carbon::now($timezone)->startOfDay();
                $endDate = $checkDate->copy()->addDays(90);

                while ($checkDate->lte($endDate)) {
                    if ($event->matchesDate($checkDate)) {
                        $date = $checkDate->format('Y-m-d');
                        $items[] = [$event->id, $date, $event->occurrenceStartUtc($date)->getTimestamp()];
                        break;
                    }
                    $checkDate->addDay();
                }
            } else {
                $items[] = [$event->id, null, $event->getStartDateTime()->getTimestamp()];
            }
        }

        // Soonest 50 by when each item actually starts - the instant pubDate shows. The query's
        // starts_at order is a series' FIRST date, which put every running series ahead of every
        // one-off and let them crowd the one-offs out of the cut. usort() is stable, so a tie
        // keeps the query's order, as sortBy() did.
        usort($items, fn (array $a, array $b) => $a[2] <=> $b[2]);
        $items = array_slice($items, 0, 50);

        $chosen = Event::whereIn('id', array_column($items, 0))
            ->with($relations)
            ->get()
            ->keyBy('id');

        $items = collect($items)
            ->filter(fn (array $item) => $chosen->has($item[0]))
            ->map(fn (array $item) => ['event' => $chosen[$item[0]], 'date' => $item[1]])
            ->values();

        return response()
            ->view('feed.rss', [
                'role' => $role,
                'items' => $items,
            ])
            ->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }

    public function downloadIcal($subdomain, $slug, $id, $date = null)
    {
        $user = auth()->user();

        // The abort(404) a subdomain that matches nothing reaches below, for a deleted schedule
        // or an unpublished one to anybody outside it. Its events' .ics files used to be served.
        $role = Role::subdomain($subdomain)->first();

        if (! $role || ! (new ScheduleAccess($role))->isVisibleToGuest($user)) {
            abort(404);
        }

        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());

        $event = $this->eventToDownload($role, (bool) $isMemberOrAdmin, $id);

        $to = request()->query('to');
        if (in_array($to, ['google', 'outlook'], true) && ! $event->is_cancelled) {
            return $this->newEntry($to, $event, $role, $date);
        }

        return response($this->icalOf($event, $role, $date), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="event.ics"',
        ]);
    }

    /** The event of that id, if this visitor may have its file from this schedule's page. */
    private function eventToDownload(Role $role, bool $isMemberOrAdmin, $id): Event
    {
        // Only an event this schedule's own page shows this visitor, and otherwise the 404 an
        // unknown event gets. This used to serve any event merely attached to the schedule, one
        // it had declined or not yet answered included, to answer a locked one with a 403 that
        // said it was there, and to refuse an unlisted one to the very people its page shows it
        // to, so the page's own Apple Calendar link 404'd for them. The page's rules:
        // - accepted on this schedule, as GuestEventLookup::getEvent() asks; its own people also reach
        //   what is pending here, as they do on the page;
        // - not members-only (Event::isMembersOnly()): not a draft, and not an appointment
        //   booking, whose .ics goes out behind the booking's own secret instead
        //   (AppointmentController::ical());
        // - past any password: a member, an admin or a session that entered it, as
        //   RoleGuestController::bypassesEventPassword() has it. Unlisted is no bar of its own, as it
        //   is none on the page: anybody holding the link may open it.
        $event = Event::whereHas('roles', fn ($q) => $q->where('roles.id', $role->id)
            ->when(! $isMemberOrAdmin, fn ($q) => $q->where('event_role.is_accepted', true)))
            ->find(UrlUtils::decodeId($id));

        if (! $event
            || ($event->isMembersOnly() && ! $isMemberOrAdmin)
            || ($event->isPasswordProtected() && ! $isMemberOrAdmin && ! session()->has('event_password_'.$event->id))) {
            abort(404);
        }

        return $event;
    }

    /**
     * ?to=google and ?to=outlook: that calendar's own "new entry" address, for the month's
     * preview card, which holds what an entry needs only here, on the server. Behind the
     * gate above, so the link answers exactly where this event's .ics does. The address is
     * built here and nothing in it comes from the request but which of the two is wanted.
     * Its notes are the event's page, as in the mails: the description has no length cap
     * and would otherwise ride in the Location header.
     * The date in the address is used only where it is one of this event's own nights (a
     * one-off event has none, a series only the days it is on), the page it names is the
     * schedule's own domain where it has one, as in the mails, and a cancelled event is
     * left to the file, which says STATUS:CANCELLED: an entry made here could not.
     */
    private function newEntry(string $to, Event $event, Role $role, ?string $date): RedirectResponse
    {
        // isOccurrenceDate() first: the route lets any eight digits through, and
        // matchesDate() parses what it is handed (2026-13-45 was a 500 here, where the
        // file itself ignores such a date).
        $night = ($date && $event->days_of_week && Event::isOccurrenceDate($date) && $event->matchesDate($date, $event->scheduleTimezone())) ? $date : null;
        // No night, no dated page: handed null, getGuestUrl() names the series' first date.
        $page = $event->getGuestUrl($role->subdomain, $night ?: false, true) ?: '';
        // Asked from the page's translation (?lang=), the entry links to that translation.
        $pageLang = request()->query('lang');
        if ($page !== '' && is_string($pageLang) && $pageLang === $role->translation_language_code) {
            $page .= (new ScheduleUrls($role))->langQuerySuffix($pageLang);
        }
        $entryEvent = (is_string($pageLang) && $role->offersTranslation() && $pageLang === $role->translation_language_code) ? $event->readIn($pageLang) : $event;
        $entry = $to === 'google' ? (new EventUrls($entryEvent))->getGoogleCalendarUrl($night, $page) : (new EventUrls($entryEvent))->getMicrosoftCalendarUrl($night, $page);

        return redirect()->away($entry)->withHeaders([
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function icalOf(Event $event, Role $role, ?string $date): string
    {
        // Asked from the page's translation (?lang=, which the guest mails carry too), the entry is
        // named and described in it, as the page is.
        $fileLang = request()->query('lang');
        $read = (is_string($fileLang) && $role->offersTranslation() && $fileLang === $role->translation_language_code)
            ? $event->readIn($fileLang)
            : $event;
        $title = (new EventUrls($read))->getTitle();
        $description = $read->description_html ? strip_tags($read->description_html) : ($event->role() ? strip_tags($event->role()->description_html) : '');
        $location = $event->venue ? $event->venue->bestAddress() : '';
        $duration = $event->duration > 0 ? $event->duration : 2;
        // UTC stamp: rebuild a dated occurrence from the venue's time-of-day so this .ics agrees
        // with the subscription feed it shares a UID with (buildVevent()).
        $startAt = $date ? $event->occurrenceStartUtc($date) : $event->getStartDateTime();
        $startDate = $startAt->format('Ymd\THis\Z');
        $endDate = $startAt->addMinutes(Event::durationHoursToMinutes($duration))->format('Ymd\THis\Z');

        // Stable UID shared with the subscription feed so calendar clients update the
        // existing entry rather than creating a duplicate; SEQUENCE bumps whenever a material detail
        // changes (SaveEvent), and STATUS:CANCELLED marks a cancelled occurrence.
        $domain = parse_url(config('app.url'), PHP_URL_HOST) ?: 'eventschedule.com';
        $uid = $date ? "event-{$event->id}-{$date}@{$domain}" : "event-{$event->id}@{$domain}";

        $ical = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Event Schedule//EN\r\nMETHOD:PUBLISH\r\nBEGIN:VEVENT\r\n";
        $ical .= 'UID:'.$uid."\r\n";
        $ical .= 'SEQUENCE:'.((int) $event->ical_sequence)."\r\n";
        $ical .= 'SUMMARY:'.$this->escapeIcalText($title)."\r\n";
        $ical .= 'DESCRIPTION:'.$this->escapeIcalText($description)."\r\n";
        $ical .= 'DTSTART:'.$startDate."\r\n";
        $ical .= 'DTEND:'.$endDate."\r\n";
        $ical .= 'LOCATION:'.$this->escapeIcalText($location)."\r\n";
        if ($event->is_cancelled) {
            $ical .= "STATUS:CANCELLED\r\n";
        }
        $ical .= "END:VEVENT\r\nEND:VCALENDAR";

        return $ical;
    }

    /**
     * The schedules each event is on, without their long texts (ScheduleListColumns): a feed reads
     * their names, addresses, links and pictures, and a schedule's row comes back once per event it
     * is on, so the descriptions alone ran a big curator's feed out of memory.
     */
    private function scheduleRelations(): array
    {
        $columns = ScheduleListColumns::select();
        $narrow = fn ($query) => $query->select($columns);

        return ['roles' => $narrow, 'venue' => $narrow, 'creatorRole' => $narrow];
    }

    private function buildVevent(Event $event, string $domain, Role $role, ?string $date = null): string
    {
        $uid = $date
            ? "event-{$event->id}-{$date}@{$domain}"
            : "event-{$event->id}@{$domain}";

        $title = (new EventUrls($event))->getTitle();
        $description = $event->description_html ? strip_tags($event->description_html) : '';
        $location = $event->venue ? $event->venue->bestAddress() : '';
        $duration = $event->duration > 0 ? $event->duration : 2;
        // DTSTART/DTEND are stamped as UTC. For a recurring occurrence $date is the venue's
        // calendar date, so the instant must be rebuilt from the venue's time-of-day -
        // getStartDateTime($date) would stamp the UTC time-of-day and export the series a day
        // early. Undated (non-recurring) events already carry the true instant in starts_at.
        $startAt = $date ? $event->occurrenceStartUtc($date) : $event->getStartDateTime();
        $startDate = $startAt->format('Ymd\THis\Z');
        $endDate = $startAt->copy()->addMinutes(Event::durationHoursToMinutes($duration))->format('Ymd\THis\Z');
        $url = custom_domain_url($event->getGuestUrl($role->subdomain, $date));

        $vevent = "BEGIN:VEVENT\r\n";
        $vevent .= 'UID:'.$uid."\r\n";
        $vevent .= 'SEQUENCE:'.((int) $event->ical_sequence)."\r\n";
        $vevent .= 'DTSTART:'.$startDate."\r\n";
        $vevent .= 'DTEND:'.$endDate."\r\n";
        $vevent .= 'SUMMARY:'.$this->escapeIcalText($title)."\r\n";
        if ($description) {
            $vevent .= 'DESCRIPTION:'.$this->escapeIcalText($description)."\r\n";
        }
        if ($location) {
            $vevent .= 'LOCATION:'.$this->escapeIcalText($location)."\r\n";
        }
        if ($url) {
            $vevent .= 'URL:'.$url."\r\n";
        }
        // The event's picture (issue #140): IMAGE is RFC 7986's own property for it, and ATTACH is
        // the older way some clients look for one. Google Calendar reads neither.
        if ($image = $this->icalImage($event, $role)) {
            $type = $this->imageType($image);
            $vevent .= 'IMAGE;VALUE=URI;DISPLAY=BADGE'.($type ? ';FMTTYPE='.$type : '').':'.$image."\r\n";
            $vevent .= 'ATTACH'.($type ? ';FMTTYPE='.$type : '').':'.$image."\r\n";
        }
        $vevent .= "END:VEVENT\r\n";

        // Folded to RFC 5545's 75 octets: a picture's address alone runs past it.
        return IcsUtils::fold($vevent);
    }

    /**
     * The flyer, else a performer's photo, as the newsletter picks one (NewsletterService::eventRow()):
     * never the feed's own schedule's picture, which on a venue's feed would stand in for every
     * event without a flyer. The original file, not a derivative: those are WebP, which few
     * calendar apps draw.
     */
    private function icalImage(Event $event, Role $role): ?string
    {
        if ($event->flyer_image_url) {
            $url = $event->flyer_image_url;
        } elseif (($talent = $event->role()) && $talent->id !== $role->id && $talent->profile_image_url) {
            $url = $talent->profile_image_url;
        } else {
            return null;
        }

        // Only an absolute http(s) address, and nothing that would end the line or the property.
        return preg_match('~^https?://[^\s"]+$~i', $url) === 1 ? $url : null;
    }

    private function imageType(string $url): ?string
    {
        return match (strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => null,
        };
    }

    private function escapeIcalText(string $text): string
    {
        return str_replace(
            ['\\', ';', ',', "\r\n", "\r", "\n"],
            ['\\\\', '\\;', '\\,', '\\n', '\\n', '\\n'],
            $text
        );
    }
}
