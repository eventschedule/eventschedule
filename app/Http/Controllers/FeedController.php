<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Role;
use App\Services\Events\EventUrls;
use App\Utils\IcsUtils;
use Carbon\Carbon;

class FeedController extends Controller
{
    private const ICAL_PAGE_SIZE = 200;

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
            ->with(['roles', 'venue', 'creatorRole'])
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

        foreach ($events as $event) {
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
            ->with(['roles', 'venue', 'creatorRole'])
            ->orderBy('starts_at')
            ->get();

        // One item per one-off event, and the next occurrence of each series
        $items = collect();

        foreach ($events as $event) {
            if ($event->days_of_week) {
                $checkDate = Carbon::now($timezone)->startOfDay();
                $endDate = $checkDate->copy()->addDays(90);

                while ($checkDate->lte($endDate)) {
                    if ($event->matchesDate($checkDate)) {
                        $items->push([
                            'event' => $event,
                            'date' => $checkDate->format('Y-m-d'),
                        ]);
                        break;
                    }
                    $checkDate->addDay();
                }
            } else {
                $items->push([
                    'event' => $event,
                    'date' => null,
                ]);
            }
        }

        // Soonest 50 by when each item actually starts - the instant pubDate shows. The query's
        // starts_at order is a series' FIRST date, which put every running series ahead of every
        // one-off and let them crowd the one-offs out of the cut.
        $items = $items
            ->sortBy(fn (array $item) => ($item['date']
                ? $item['event']->occurrenceStartUtc($item['date'])
                : $item['event']->getStartDateTime())->getTimestamp())
            ->take(50)
            ->values();

        return response()
            ->view('feed.rss', [
                'role' => $role,
                'items' => $items,
            ])
            ->header('Content-Type', 'application/rss+xml; charset=UTF-8');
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
