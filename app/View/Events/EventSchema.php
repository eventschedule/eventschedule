<?php

namespace App\View\Events;

use App\Models\Event;
use App\Models\Role;
use App\Models\Ticket;
use App\Queries\Events\EventStock;
use App\Services\Marketing\SeoUtils;
use App\Services\Schedules\ScheduleUrls;
use App\Services\Ticketing\ElsewhereSaleState;
use App\Services\Ticketing\EventSelling;
use App\View\Schedules\ScheduleSchema;
use Carbon\Carbon;

/**
 * This event as schema.org structured data: the Event node of its guest page and the parts it is
 * built from. Moved verbatim from App\Models\Event (REFACTOR_PLAN.md P-B); its callers build it
 * with the event (`new EventSchema($event)`), and the model keeps no delegate for it.
 */
final class EventSchema
{
    public function __construct(private Event $event) {}

    /*
     * Structured data: the schema.org Event node on the guest pages (layouts/app-guest.blade.php)
     * and the entries a schedule's node lists (ScheduleSchema::schemaNode()).
     *
     * Every value describes what the page itself shows and offers, and nothing it does not. A crawl
     * of 1,322 production event pages found an invented price-0 offer on 90% of them (1,057 beside
     * isAccessibleForFree: false), an address of only a country on 18%, events with no venue
     * located at their ORGANIZER, online events that were never a VirtualLocation, and a quarter
     * described as "{name} - Event". Google reads all of it as fact. An event whose page states no
     * place or price says none here: honestly ineligible for event results beats eligible on
     * invented data.
     *
     * events.event_url is the PRIVATE join link of an online event (messages.event_url_help): the
     * page prints only its domain and federation stopped sending it. It never appears here. An
     * online event's VirtualLocation is its own page, which is where people register for the link.
     */

    private const SCHEMA_IN_STOCK = 'https://schema.org/InStock';

    private const SCHEMA_SOLD_OUT = 'https://schema.org/SoldOut';

    /**
     * This event as a schema.org Event node, for the guest page of $viewingRole shown in $lang.
     *
     * $date is the occurrence the page shows - the dated URL's, the next one on a series page, a
     * one-off event's own day - and it dates the node. The url is the page's canonical, which for a
     * recurring event is the SERIES (canonicalTarget()), so a dated page and the series page
     * describe different occurrences under one URL. That is why the node has no @id: one id would
     * name one entity with two start dates.
     *
     * Other schedules' names are resolved in $lang (Role::nameInLanguage()), never through
     * translatedName(), which asks the viewer's translate flag about a schedule whose language pair
     * may be the reverse of the page's (TranslationLanguageTargetTest).
     *
     * The image is shareImage($viewingRole): the picture the event's page on $viewingRole shows,
     * the one its og:image names too.
     *
     * $compact is an entry in a schedule node's upcoming list: when and where, what it looks like
     * and who organizes it. No description, performers or offers - those cost ticket queries per
     * event and belong on the event's own page - and an organizer that IS the listing schedule is a
     * bare {"@id"} pointing at the node the page already carries.
     *
     * @return array<string, mixed>
     */
    public function schemaNode(?string $date, Role $viewingRole, string $lang, bool $compact = false): array
    {
        $url = $this->schemaUrl($viewingRole, $lang);

        $node = $compact ? [] : ['@context' => 'https://schema.org'];
        $node['@type'] = 'Event';
        $node['name'] = SeoUtils::cleanText($this->event->nameInLanguage($lang, $viewingRole));

        if (! $compact && ($description = $this->getSchemaDescription($lang, $viewingRole)) !== null) {
            $node['description'] = $description;
        }

        if ($url !== '') {
            $node['url'] = $url;
        }

        $node['startDate'] = $this->getSchemaStartDate($date);

        if (($endDate = $this->getSchemaEndDate($date)) !== null) {
            $node['endDate'] = $endDate;
        }

        $node['eventStatus'] = $this->getSchemaEventStatus();

        if ($location = $this->getSchemaLocation($lang, $viewingRole)) {
            $node['eventAttendanceMode'] = self::schemaAttendanceModeOf($location);
            $node['location'] = $location;
        }

        if ($image = SeoUtils::schemaImageObject((new EventImages($this->event))->shareImage($viewingRole, ! $compact))) {
            $node['image'] = $image;
        }

        // The page's own node lists the gallery too, which Google Images reads (with each photo's
        // credit). Never the compact nodes a schedule page emits per upcoming event: one gallery
        // query per event there. A single object stays a single object when there is no gallery.
        if (! $compact && $this->event->showsGallery()) {
            $node['image'] = SeoUtils::galleryImageList($node['image'] ?? null, $this->event->galleryImages);
        }

        if ($organizer = $this->getSchemaOrganizer($lang, $compact ? $viewingRole : null)) {
            $node['organizer'] = $organizer;
        }

        if ($compact) {
            return $node;
        }

        if ($performers = $this->getSchemaPerformers($lang)) {
            $node['performer'] = count($performers) === 1 ? $performers[0] : $performers;
        }

        [$offers, $free] = $this->schemaOffersAndAccess($date, $url);

        if ($offers) {
            $node['offers'] = count($offers) === 1 ? $offers[0] : $offers;
        }

        if ($free !== null) {
            $node['isAccessibleForFree'] = $free;
        }

        $node['inLanguage'] = $lang;

        return $node;
    }

    /**
     * The event's description as plain text in $lang: the long description (block-aware and
     * entity-decoded, SeoUtils::plainText()), else the short one, at most SCHEMA_DESCRIPTION_MAX
     * characters. Null when the owner wrote neither - never a stand-in such as "{name} - Event",
     * which a quarter of production's event pages published as their description.
     */
    public function getSchemaDescription(string $lang, ?Role $viewingRole = null): ?string
    {
        $text = SeoUtils::plainText($this->event->descriptionHtmlInLanguage($lang, $viewingRole))
            ?: SeoUtils::cleanText($this->event->shortDescriptionInLanguage($lang, $viewingRole));

        return $text === '' ? null : SeoUtils::excerpt($text, Event::SCHEMA_DESCRIPTION_MAX);
    }

    /**
     * Where the event happens, as the page shows it: the venue as a Place, the event's own page as a
     * VirtualLocation when it is online, both for a hybrid, and null for neither.
     *
     * Null is the honest answer for an event with no venue and no link. The old fallback made its
     * ORGANIZER the place - a comedy show "located" at the promoter's schedule, with that
     * schedule's country - and filled the rest with an empty PostalAddress. The VirtualLocation's
     * url is the page, never event_url, which is the private join link.
     *
     * @return array<string, mixed>|array<int, array<string, mixed>>|null
     */
    public function getSchemaLocation(string $lang, ?Role $viewingRole = null): ?array
    {
        $place = $this->event->venue ? (new ScheduleSchema($this->event->venue))->schemaPlace($lang) : null;
        $pageUrl = $this->event->event_url ? $this->schemaUrl($viewingRole, $lang) : '';
        $virtual = $pageUrl !== '' ? ['@type' => 'VirtualLocation', 'url' => $pageUrl] : null;

        if ($place && $virtual) {
            return [$place, $virtual];
        }

        return $place ?? $virtual;
    }

    /**
     * In person, online or both, for a caller that needs only the mode (the Meta Pixel's
     * content_category); null for an event with neither. The JSON-LD derives the same mode from
     * the location it actually publishes (schemaAttendanceModeOf()), which also drops a venue that
     * has nothing at all to say about itself (ScheduleSchema::schemaPlace()).
     */
    public function getSchemaAttendanceMode(): ?string
    {
        return match (true) {
            $this->event->venue && $this->event->event_url => 'https://schema.org/MixedEventAttendanceMode',
            (bool) $this->event->event_url => 'https://schema.org/OnlineEventAttendanceMode',
            (bool) $this->event->venue => 'https://schema.org/OfflineEventAttendanceMode',
            default => null,
        };
    }

    /** The attendance mode a getSchemaLocation() result describes. */
    private static function schemaAttendanceModeOf(array $location): string
    {
        if (array_is_list($location)) {
            return 'https://schema.org/MixedEventAttendanceMode';
        }

        return ($location['@type'] ?? null) === 'VirtualLocation'
            ? 'https://schema.org/OnlineEventAttendanceMode'
            : 'https://schema.org/OfflineEventAttendanceMode';
    }

    /**
     * Who organizes the event: the first CLAIMED schedule of its creator, its venue and its
     * performers - a Person for a talent schedule, an Organization otherwise - named in $lang, with
     * its canonical url and "{canonical}#schedule" @id, the @id the schedule's own page gives its
     * node (ScheduleSchema::schemaNode()), so the two describe one entity.
     *
     * Null when none of them is claimed. An unclaimed placeholder has no page of its own to point
     * at, and the old last resort - an Organization named after the EVENT - was invented.
     *
     * $listedOn: the schedule whose page lists this event (a compact entry). When the organizer IS
     * that schedule, a bare {"@id"} points at the node the page already carries.
     *
     * @return array<string, string>|null
     */
    public function getSchemaOrganizer(string $lang, ?Role $listedOn = null): ?array
    {
        $candidates = collect([$this->event->creatorRole, $this->event->venue])->concat($this->event->members());

        foreach ($candidates as $candidate) {
            if (! $candidate || (new ScheduleSchema($candidate))->schemaCanonicalUrl() === null) {
                continue;
            }

            if (! $agent = (new ScheduleSchema($candidate))->schemaAgent($lang)) {
                continue;
            }

            if ($listedOn && $candidate->id === $listedOn->id) {
                return ['@id' => $agent['@id']];
            }

            return $agent;
        }

        return null;
    }

    /**
     * The talent on the bill, each a Person named in $lang, linked (url and @id) only when claimed:
     * an unclaimed act's name is still the page's lineup, it just has no page of its own.
     *
     * @return array<int, array<string, string>>
     */
    public function getSchemaPerformers(string $lang): array
    {
        return $this->event->members()
            ->map(fn (Role $member) => (new ScheduleSchema($member))->schemaAgent($lang, 'Person'))
            ->filter()
            ->values()
            ->all();
    }

    /** Cancelled or scheduled: the app records no postponement to report, and no completion. */
    public function getSchemaEventStatus(): string
    {
        return $this->event->is_cancelled
            ? 'https://schema.org/EventCancelled'
            : 'https://schema.org/EventScheduled';
    }

    /**
     * The offers the page actually makes, and whether getting in costs nothing.
     *
     * In the order the page decides its call to action (event/show-guest.blade.php):
     *  - Cancelled, or a series with no occurrence left to date them: no offers.
     *  - RSVP: one free Offer at the registration form (?rsvp=true) while it takes registrations,
     *    SoldOut once this date's RSVP limit is reached (the form then offers the waitlist).
     *  - Tickets: none while the PLAN stops the event selling (canOfferTickets()) - deliberately
     *    not SoldOut, which would claim a sell-out that never happened. While it sells, or before
     *    every type has gone on sale, one Offer per type the ticket form offers: a pass only when
     *    passes are all a buyer can get now (or, before anything is on sale, all there will be),
     *    never a paid type the plan cannot sell (Ticket::isSellable()), never one whose sales have
     *    ended. SoldOut only where the form prints "Sold out": that type's available quantity for
     *    this date (Ticket::availableQuantity()), or the whole house. No inventoryLevel, which used
     *    to publish the TOTAL quantity as if it were what remained.
     *  - An external registration with a price (the page's price badge): one Offer at that price,
     *    at the registration link, until the event is over.
     *  - Anything else: none. The old default, a price-0 in-stock Offer on every event, sat on 90%
     *    of production's event pages.
     *
     * isAccessibleForFree comes from the pricing, not the availability: true for RSVP; for
     * tickets, whether a type the event may sell costs nothing; for an external registration,
     * whether its price is zero; null (omitted) where the page states no price.
     *
     * Prices are in the event's currency, else the installation's - never a hardcoded USD.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: ?bool}
     */
    private function schemaOffersAndAccess(?string $date, string $url): array
    {
        // The key sales and RSVPs are counted under: the occurrence, or a one-off event's own day.
        $occurrence = Event::isOccurrenceDate($date) ? $date : $this->event->saleEventDateFromStartsAt();

        // A series with no occurrence left falls back to its FIRST date for the page's dates, and
        // the sale and RSVP checks skip a missing date - which would offer seats at a past date.
        $closed = $this->event->is_cancelled || ($this->event->days_of_week && ! Event::isOccurrenceDate($date));
        $currency = $this->event->ticket_currency_code ?: platform_currency();

        if ($this->event->rsvp_enabled) {
            if ($closed || ! (new EventSelling($this->event))->canAcceptRsvp($occurrence)) {
                return [[], true];
            }

            return [[self::schemaOffer([
                'price' => 0,
                'priceCurrency' => $currency,
                'url' => self::withSchemaQuery($url, 'rsvp=true'),
                'availability' => (new EventStock($this->event))->isRsvpFull($occurrence) ? self::SCHEMA_SOLD_OUT : self::SCHEMA_IN_STOCK,
                'validFrom' => $this->schemaPublishedAt(),
            ])], true];
        }

        if ($this->event->tickets_enabled && $this->event->tickets->isNotEmpty()) {
            // The rows the ticket form offers (event/tickets.blade.php), whatever the date. Sharing
            // this instance keeps isSellable() and the quantity lookups from reloading the event
            // once per row.
            $tickets = $this->event->tickets->each(fn (Ticket $ticket) => $ticket->setRelation('event', $this->event));

            // Whether passes are all there is is asked of the rows a buyer can get: those on sale
            // now, else - before anything is - those still to come. Asked of every row, a regular
            // ticket whose sales had ended hid the pass still on sale, and one not yet on sale hid
            // the only thing a buyer could get today. show_unavailable_tickets only changes what
            // the form displays, never what is offered.
            $candidates = $tickets->filter(fn (Ticket $ticket) => $ticket->isSellable() && ! $ticket->isSalesEnded());
            $buyableNow = $candidates->reject(fn (Ticket $ticket) => $ticket->isSalesNotStarted());
            $passesOnly = ($buyableNow->isNotEmpty() ? $buyableNow : $candidates)->every(fn (Ticket $ticket) => $ticket->is_pass);
            $offered = $candidates->filter(fn (Ticket $ticket) => $passesOnly || ! $ticket->is_pass);

            $free = $offered->isEmpty() ? null : $offered->contains(fn (Ticket $ticket) => (float) $ticket->price <= 0);

            $onSale = ! $closed
                && (new EventSelling($this->event))->canOfferTickets()
                && ($this->event->canSellTickets($occurrence)
                    || ((new EventSelling($this->event))->allTicketSalesNotStarted() && ! $this->schemaOccurrenceOver($occurrence)));

            if (! $onSale) {
                return [[], $free];
            }

            $houseFull = (new EventStock($this->event))->allTicketsSoldOut($occurrence);

            $offers = $offered->map(function (Ticket $ticket) use ($currency, $url, $houseFull, $occurrence) {
                $offer = [];

                if (($name = SeoUtils::cleanText($ticket->type)) !== '') {
                    $offer['name'] = $name;
                }

                return self::schemaOffer($offer + [
                    'price' => round((float) $ticket->price, 2),
                    'priceCurrency' => $currency,
                    'url' => self::withSchemaQuery($url, 'tickets=true'),
                    'availability' => ($houseFull || (int) $ticket->availableQuantity($occurrence) <= 0)
                        ? self::SCHEMA_SOLD_OUT
                        : self::SCHEMA_IN_STOCK,
                    'validFrom' => $ticket->sales_start_at?->toIso8601String() ?? $this->schemaPublishedAt(),
                    'validThrough' => $ticket->sales_end_at?->toIso8601String(),
                ]);
            })->values()->all();

            return [$offers, $free];
        }

        // registrationHref(), as the badge reads it: a legacy value that is no link shows no price.
        $registrationHref = $this->event->registrationHref();

        if ($registrationHref && $this->event->ticket_price !== null && ! $this->event->tickets_enabled) {
            $elsewhere = (new EventPrices($this->event))->elsewherePrice();
            $price = round($elsewhere['min'], 2);

            if ($closed || $this->schemaOccurrenceOver($occurrence)) {
                return [[], $price <= 0];
            }

            $offer = self::schemaOffer([
                'price' => $price,
                'priceCurrency' => $currency,
                'url' => self::isHttpUrl($registrationHref) ? $registrationHref : $url,
                // What its organizer says of the other site (ElsewhereSaleState): sold out is
                // SoldOut, and Not on sale yet has no honest value, so it says none.
                'availability' => match ((new EventSelling($this->event))->elsewhereSaleState()) {
                    ElsewhereSaleState::SOLD_OUT => self::SCHEMA_SOLD_OUT,
                    ElsewhereSaleState::NOT_STARTED => null,
                    default => self::SCHEMA_IN_STOCK,
                },
                'validFrom' => $this->schemaPublishedAt(),
            ]);

            // A range typed as one ("60 - 80"): one AggregateOffer from the lowest to the highest,
            // since the page does not say what each price is for.
            if ($elsewhere['range']) {
                unset($offer['price']);
                $offer = ['@type' => 'AggregateOffer', 'lowPrice' => $price, 'highPrice' => round($elsewhere['max'], 2)] + $offer;
            } elseif ($elsewhere['open']) {
                // A starting price ("From 60"): the lowest is known and the top is not, so no highPrice.
                unset($offer['price']);
                $offer = ['@type' => 'AggregateOffer', 'lowPrice' => $price] + $offer;
            }

            return [[$offer], $price <= 0];
        }

        return [[], null];
    }

    /** An Offer node from $fields, leaving out the ones that have no value. */
    private static function schemaOffer(array $fields): array
    {
        return ['@type' => 'Offer'] + array_filter($fields, fn ($value) => $value !== null && $value !== '');
    }

    /** When the event went public, as an offer's default validFrom. */
    private function schemaPublishedAt(): ?string
    {
        return ($this->event->published_at ?? $this->event->created_at)?->toIso8601String();
    }

    /**
     * Whether the occurrence on $date (a schedule-local Y-m-d) is over: its end - two hours after
     * the start when it has no duration, getEndDateTime()'s assumption - is behind us. A date-only
     * event lasts to the end of its last day at the venue.
     */
    private function schemaOccurrenceOver(?string $date): bool
    {
        if (! $this->event->starts_at) {
            return false;
        }

        $timezone = $this->event->scheduleTimezone();

        if ($this->event->hasDateOnlyStart()) {
            return Carbon::parse($this->schemaDay($date), $timezone)
                ->addMinutes(max($this->event->durationInMinutes(), 24 * 60))
                ->isPast();
        }

        return $this->event->getEndDateTime($date, true, $timezone)->isPast();
    }

    /** $url with $query appended, after any query it already carries (the page's ?lang=). */
    private static function withSchemaQuery(string $url, string $query): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').$query;
    }

    private static function isHttpUrl(string $url): bool
    {
        return (bool) preg_match('~^https?://~i', $url) && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * The URL the node names: exactly the page's <link rel="canonical"> - the event's undated URL
     * on its home schedule (canonicalTarget()), plus ?lang= on a page shown in the viewing
     * schedule's second language (ScheduleUrls::langQuerySuffix()). Empty when the event has no routable
     * schedule.
     */
    private function schemaUrl(?Role $viewingRole, string $lang): string
    {
        $canonical = $this->event->getCanonicalUrl();

        if ($canonical === '') {
            return '';
        }

        return $canonical.($viewingRole ? (new ScheduleUrls($viewingRole))->langQuerySuffix($lang) : '');
    }

    /**
     * The calendar day a date-only event's occurrence on $date falls on. Untyped like
     * isOccurrenceDate(), which is what vets it.
     */
    private function schemaDay($date): string
    {
        return Event::isOccurrenceDate($date) ? $date : substr((string) $this->event->starts_at, 0, 10);
    }

    /**
     * The start of the occurrence on $date as schema.org wants it.
     *
     * An absolute instant pinned to the schedule's timezone, so a crawler and a signed-in owner
     * emit the same value. A date-only starts_at is a bare Y-m-d: it already IS the schedule's
     * calendar day (saleEventDateFromStartsAt()), and reading it as midnight UTC before converting
     * put an all-day event on the previous day everywhere west of Greenwich.
     */
    public function getSchemaStartDate($date = null)
    {
        if ($this->event->hasDateOnlyStart()) {
            return $this->schemaDay($date);
        }

        return $this->event->getStartDateTime($date, true, $this->event->scheduleTimezone())->toIso8601String();
    }

    /**
     * The end of that occurrence, or null when the event has no duration: getEndDateTime() assumes
     * two hours for those, a guess the page never shows. A date-only event ends on the last
     * calendar day it covers.
     *
     * Search Console flags every node without one as 'Missing field "endDate"'. That warning is
     * non-critical (the item stays valid and eligible) and expected here. Neither way of silencing
     * it holds up: Google asks for endDate in the same format as startDate, so a bare day beside a
     * timed start can read as midnight, before the event begins, and is wrong anyway for a night
     * that runs past midnight; start plus two hours is the very guess this method refuses. The
     * owner fixes it by giving the event an end time in the editor, which sets its duration.
     */
    public function getSchemaEndDate($date = null): ?string
    {
        if (! ($this->event->duration > 0)) {
            return null;
        }

        if ($this->event->hasDateOnlyStart()) {
            return Carbon::parse($this->schemaDay($date))
                ->addMinutes(max(0, $this->event->durationInMinutes() - 1))
                ->format('Y-m-d');
        }

        return $this->event->getEndDateTime($date, true, $this->event->scheduleTimezone())->toIso8601String();
    }
}
