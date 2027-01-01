<?php

namespace App\Queries\Events;

use App\Models\Event;
use App\Models\Role;
use App\Services\Events\Occurrences;
use App\Services\Graphics\EventChoice;
use App\Services\Graphics\GraphicSettings;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * The events an Events graphic lists, for the page, its download, its AI rewrite, the scheduled
 * email and the picture at the public link: the poster's (those with a flyer of their own) and the
 * caption's, under a count, a cap per schedule and the choice to leave series out. Each of those
 * doors used to choose them with a copy of its own.
 */
final class GraphicEvents
{
    /**
     * Widest candidate pool scanned when a per-schedule cap needs to backfill.
     *
     * The cap filters in PHP (MySQL cannot easily do "top N per group" through the
     * event_role pivot), so the query has to hand it more rows than the graphic
     * will use. Beyond this bound the cap only diversifies within the nearest
     * upcoming events rather than loading an unbounded set with its relations.
     */
    private const GRAPHIC_CANDIDATE_POOL = 200;

    /** The most events the page offers to choose from: well past what one graphic holds. */
    public const MOST_CHOICES = 100;

    /** How far ahead a series' next date may be and still be listed: the newsletter's year. */
    private const SERIES_HORIZON_DAYS = 366;

    private ?Collection $poster = null;

    public function __construct(
        private readonly Role $role,
        private readonly int $eventLimit,
        private readonly ?int $maxPerSchedule,
        private readonly bool $excludeRecurring,
        /** What was chosen by hand (GraphicSettings::resolveLeftOut()). */
        private readonly EventChoice $choice = new EventChoice,
    ) {}

    /** Under the choices the schedule has saved. */
    public static function saved(Role $role): self
    {
        $settings = $role->graphic_settings;

        return new self(
            $role,
            GraphicSettings::resolveGraphicEventLimit($settings['event_count'] ?? null),
            GraphicSettings::resolveMaxPerSchedule($settings['max_per_schedule'] ?? null),
            (bool) ($settings['exclude_recurring'] ?? false),
            GraphicSettings::resolveLeftOut($settings['events_off'] ?? null),
        );
    }

    /**
     * What the page offers to choose from: every coming event with a flyer, series included, in
     * the graphic's order. What is stored is what was taken OFF, so an event added next week is on
     * the graphic without being asked for, and one that has passed needs no tidying up; or, where
     * new events are not to come by themselves, what is ON (EventChoice).
     *
     * @return EloquentCollection<int, Event>
     */
    public static function choices(Role $role): EloquentCollection
    {
        return self::upcomingGraphicEvents($role, false, true, self::MOST_CHOICES);
    }

    /** How many coming events have no flyer, and so are not among the choices. */
    public static function withoutFlyer(Role $role): int
    {
        return app(UpcomingEvents::class)->upcomingForGuest($role, null, self::GRAPHIC_CANDIDATE_POOL, self::SERIES_HORIZON_DAYS,
            fn ($query) => $query->where(fn ($q) => $q->whereNull('events.flyer_image_url')->orWhere('events.flyer_image_url', '')))->count();
    }

    /**
     * The sent choice as it is stored: encoded ids, because the settings are handed back to the
     * page, of events that are choices on this schedule, behind the word that says which list it
     * is. An event that is not this schedule's, was not accepted or has passed is dropped.
     *
     * @return array<int, string>
     */
    public static function leftOutToStore(Role $role, mixed $sent): array
    {
        $choice = GraphicSettings::resolveLeftOut($sent);
        $ids = $choice->ids ? self::choices($role)->whereIn('id', $choice->ids)->map(fn (Event $event) => UrlUtils::encodeId($event->id))->values()->all() : [];

        return $choice->only ? [GraphicSettings::ONLY, ...$ids] : $ids;
    }

    /**
     * The flyer list, which is the poster. The caption needs it too - either because numbering
     * ties the caption to it, or (when a cap is set) to seed the caption's quota so it cannot
     * describe a different line-up. Resolved once.
     */
    public function poster(): Collection
    {
        return $this->poster ??= self::applyPerScheduleCap(
            self::upcomingGraphicEvents($this->role, $this->excludeRecurring, true, $this->poolLimit(), $this->choice),
            $this->maxPerSchedule,
            $this->role
        )->take($this->eventLimit);
    }

    /**
     * The caption's list. When numbering is on it must match the flyer-only list so the badge
     * number and the {number} variable line up.
     */
    public function caption(bool $numberEvents, bool $textShowAll): Collection
    {
        if ($numberEvents) {
            return $this->poster();
        }

        // Only resolve the poster when a cap is on: with no cap the caption needs no seed, and
        // running the flyer query anyway would cost a pointless round trip on every text request.
        $posterEvents = $this->maxPerSchedule ? $this->poster() : null;

        if ($textShowAll) {
            // No take() here - "show all events" is exactly the option that lifts the count limit.
            // The cap still applies; it is about which events, not how many. So does what was taken
            // off the image by hand: this option is for the events that are not on it.
            return self::applyPerScheduleCap(
                self::upcomingGraphicEvents($this->role, $this->excludeRecurring), $this->maxPerSchedule, $this->role, $posterEvents
            );
        }

        return self::takeWithPosterReserved(
            self::applyPerScheduleCap(
                self::upcomingGraphicEvents($this->role, $this->excludeRecurring, false, $this->poolLimit(), $this->choice),
                $this->maxPerSchedule,
                $this->role,
                $posterEvents
            ),
            $this->eventLimit,
            $posterEvents
        );
    }

    /** Whether anything at all is coming up, with or without a flyer, under the same choice of series. */
    public function hasUpcoming(): bool
    {
        return self::upcomingGraphicEvents($this->role, $this->excludeRecurring, false, 1)->isNotEmpty();
    }

    /** Whether the poster is empty only because every event with a flyer was taken off it. */
    public function nothingChosen(): bool
    {
        return $this->choice->isMade() && self::upcomingGraphicEvents($this->role, $this->excludeRecurring, true, 1)->isNotEmpty();
    }

    private function poolLimit(): int
    {
        return self::resolveGraphicPoolLimit($this->eventLimit, $this->maxPerSchedule);
    }

    /**
     * How many candidate rows to fetch so a per-schedule cap has room to backfill.
     */
    public static function resolveGraphicPoolLimit(int $eventLimit, ?int $maxPerSchedule): int
    {
        return $maxPerSchedule ? max($eventLimit, self::GRAPHIC_CANDIDATE_POOL) : $eventLimit;
    }

    /**
     * The upcoming events the graphic, its caption, its AI rewrite and its scheduled email list,
     * earliest first (by start, then id), at most $limit of them (null for all).
     *
     * From the schedule page's own list (UpcomingEvents::upcomingForGuest()), so the rules are the
     * page's: accepted on this schedule, public, not a draft, not cancelled, no password. These
     * used to be one query on `starts_at >= now`, and a series' starts_at is its FIRST date, so a
     * weekly night begun last month was on no graphic at all. A series is listed once, under the
     * next occurrence still to come (today's, until it starts), as the newsletter lists it: every
     * occurrence of a daily class would fill a twenty-flyer poster with one picture.
     *
     * A series moved to a later date is a COPY whose starts_at is that occurrence's start, in the
     * schedule's timezone, so the image, the caption's date tokens, {first_event_date} and the
     * link (whose date segment comes from starts_at) all name the day it really happens, and the
     * id-based cap and poster reservation below still see one event. Nothing saves these copies.
     * Twice the number wanted is asked for, because a series moved past today can fall behind
     * events that were below the cut.
     *
     * @param  EventChoice|null  $choice  the events picked by hand, or null for all
     * @return EloquentCollection<int, Event>
     */
    public static function upcomingGraphicEvents(Role $role, bool $excludeRecurring = false, bool $flyersOnly = false, ?int $limit = null, ?EventChoice $choice = null): EloquentCollection
    {
        $narrow = fn ($query) => $query->with(['tickets', 'venue'])
            ->when($flyersOnly, fn ($q) => $q->whereNotNull('events.flyer_image_url')->where('events.flyer_image_url', '!=', ''))
            ->when($excludeRecurring, fn ($q) => $q->whereNull('events.days_of_week'))
            ->when($choice, fn ($q) => $choice->narrow($q));

        // A series whose date today has begun moves to its next one, so it can fall below an
        // event past the rows fetched. Nothing unfetched is dated before the last fetched row
        // (moving only ever goes later), so the cut is safe once the last event kept is dated
        // before that row; until then, fetch twice as many.
        $fetch = $limit === null ? PHP_INT_MAX : max(1, $limit * 2);

        while (true) {
            $rows = app(UpcomingEvents::class)
                ->upcomingForGuest($role, null, $fetch, self::SERIES_HORIZON_DAYS, $narrow);

            $events = $rows
                ->map(fn (array $row) => self::onItsNextOccurrence($row['event'], $row['date']))
                ->filter()
                ->sortBy([['starts_at', 'asc'], ['id', 'asc']])
                ->take($limit ?? PHP_INT_MAX)
                ->values();

            if ($limit === null || $rows->count() < $fetch) {
                break;
            }

            $lastFetched = $rows->last();
            $lastFetchedZone = $lastFetched['event']->scheduleTimezone();
            $unfetchedFrom = Carbon::parse($lastFetched['date'] ?? $lastFetched['event']->getStartDateTime(null, true, $lastFetchedZone)->format('Y-m-d'), $lastFetchedZone)->startOfDay();

            if ($events->count() >= $limit && Carbon::parse($events->last()->starts_at, 'UTC')->lt($unfetchedFrom)) {
                break;
            }

            $fetch *= 2;
        }

        return EloquentCollection::make($events->all());
    }

    /**
     * $event as it happens on $date, or on the next occurrence after today's once that has begun
     * (Occurrences::occurrencesAfter(), as NewsletterService::aheadOfNow() does); null when a series has
     * none left. A one-off, and a series still before its first date, is returned as it is.
     */
    private static function onItsNextOccurrence(Event $event, ?string $date): ?Event
    {
        if (! $event->days_of_week) {
            return $event;
        }

        if (! $date) {
            return null;
        }

        $zone = $event->scheduleTimezone();

        if (! $event->getStartDateTime($date, true, $zone)->gt(Carbon::now($zone))) {
            $date = (new Occurrences($event))->occurrencesAfter(null, 1)[0] ?? null;

            if (! $date) {
                return null;
            }
        }

        if ($date === $event->saleEventDateFromStartsAt()) {
            return $event;
        }

        $copy = clone $event;
        $copy->starts_at = $event->hasDateOnlyStart()
            ? $date
            : $event->getStartDateTime($date, true, $zone)->setTimezone('UTC')->format('Y-m-d H:i:s');

        return $copy;
    }

    /**
     * Drop events whose talent/venue schedules have already hit the per-schedule cap.
     *
     * The schedule the graphic is being generated for is skipped: every event on a
     * venue's graphic is at that venue, so counting it would collapse the list to
     * $cap events overall. Curators are skipped too - the cap is about the acts and
     * rooms on the poster, not about who listed them.
     *
     * Events are walked in the order given (starts_at ascending) and one is kept only
     * when every talent/venue it is linked to is still under the cap, which makes the
     * cap a guarantee rather than a preference. A linked schedule counts whether or
     * not its own pivot is accepted, because the graphic prints it either way.
     *
     * $preAdmitted is the list already chosen for the image. Those events are kept
     * regardless of the cap and their quota is counted up front, so the cap alone can
     * never evict a poster event from the caption: without it, a schedule's flyerless
     * early dates would fill its quota in the caption pass and push out the very
     * flyered dates the poster is showing. Pair it with takeWithPosterReserved() so the
     * later truncation to event_count cannot undo that.
     *
     * Only poster events present in $events are seeded. The flyer pool and the base
     * pool are both GRAPHIC_CANDIDATE_POOL rows, but the flyer one filters harder, so
     * its window can reach past this one - charging quota for an event that cannot
     * appear here would thin the caption for nothing, and with a single venue and a low
     * cap it would empty it outright. The flip side is the honest bound: past
     * GRAPHIC_CANDIDATE_POOL upcoming events the caption may omit a poster event.
     *
     * Because the caller caps $preAdmitted before passing it, seeding from it can
     * never take a schedule past $cap.
     */
    public static function applyPerScheduleCap(Collection $events, ?int $cap, Role $role, ?Collection $preAdmitted = null): Collection
    {
        if (! $cap) {
            return $events;
        }

        // Every graphic query eager-loads roles, so these are normally no-ops; they stop
        // the walk below from silently going N+1 if a caller ever forgets. Only the
        // Eloquent collection has it - a plain Support collection lazy-loads instead.
        if ($events instanceof EloquentCollection) {
            $events->loadMissing('roles');
        }

        if ($preAdmitted instanceof EloquentCollection) {
            $preAdmitted->loadMissing('roles');
        }

        $counts = [];
        $admitted = [];
        $candidateIds = $preAdmitted ? $events->pluck('id')->flip() : null;

        foreach ($preAdmitted ?? [] as $event) {
            if (! $candidateIds->has($event->id)) {
                continue;
            }

            $admitted[$event->id] = true;

            foreach (self::cappedScheduleIds($event, $role) as $id) {
                $counts[$id] = ($counts[$id] ?? 0) + 1;
            }
        }

        return $events->filter(function ($event) use ($cap, $role, &$counts, $admitted) {
            if (isset($admitted[$event->id])) {
                return true;
            }

            $scheduleIds = self::cappedScheduleIds($event, $role);

            foreach ($scheduleIds as $id) {
                if (($counts[$id] ?? 0) >= $cap) {
                    return false;
                }
            }

            foreach ($scheduleIds as $id) {
                $counts[$id] = ($counts[$id] ?? 0) + 1;
            }

            return true;
        })->values();
    }

    /**
     * Truncate to $limit while keeping every poster event that survived the cap.
     *
     * A plain take() would still cut them: a flyerless event that passed on some other
     * schedule's untouched quota sorts earlier and eats the slot, leaving the caption
     * describing events that are not on the picture. Poster events are reserved first,
     * the rest fill what is left, then date order is restored.
     *
     * $preAdmitted is already limited to $limit by its own caller, so reserving it can
     * never overflow the budget. With no cap it is null and this is a plain take().
     */
    public static function takeWithPosterReserved(Collection $events, int $limit, ?Collection $preAdmitted = null): Collection
    {
        if (! $preAdmitted || $events->count() <= $limit) {
            return $events->take($limit);
        }

        $posterIds = $preAdmitted->pluck('id')->flip();

        $poster = $events->filter(fn ($event) => $posterIds->has($event->id));
        $rest = $events->reject(fn ($event) => $posterIds->has($event->id));

        return $poster->concat($rest->take(max(0, $limit - $poster->count())))
            ->sortBy([['starts_at', 'asc'], ['id', 'asc']])
            ->values();
    }

    /**
     * The schedules an event spends quota against: its linked talents and venues, minus
     * the schedule the graphic is for. Deduplicated because event_role is written with
     * attach() in places, so a stray duplicate row would otherwise burn two slots.
     */
    private static function cappedScheduleIds(Event $event, Role $role): array
    {
        return $event->roles
            ->filter(fn ($linked) => $linked->id != $role->id && ($linked->isTalent() || $linked->isVenue()))
            ->pluck('id')
            ->unique()
            ->all();
    }
}
