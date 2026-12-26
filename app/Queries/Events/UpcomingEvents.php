<?php

namespace App\Queries\Events;

use App\Models\Event;
use App\Models\Group;
use App\Models\Role;
use App\Queries\Schedules\ScheduleListColumns;
use App\Services\Events\Occurrences;
use App\Services\GuestPages\GuestHeader;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * A schedule's coming public events as its guest page lists them, and the few the page leads with
 * (docs/REFACTOR_PLAN.md S3.1). The guest page, the embed, the newsletter, the venue map and the
 * schedule's graphics all read this one list. Moved verbatim from EventRepo, where a delegate keeps
 * upcomingForGuest() for RoleController until that file calls this class.
 */
class UpcomingEvents
{
    /** The most events a schedule page's plain list names, the fifty in full included. */
    public const PLAIN_LIST_LIMIT = 300;

    /** What a one-line row of that list does not read. */
    private const LONG_TEXTS = [
        'description', 'description_html', 'description_en', 'description_html_en',
        'short_description', 'short_description_en',
    ];

    /**
     * How many recurring series upcomingForGuest() considers. Each costs a nextOccurrenceFrom()
     * scan, so this bounds the CPU a schedule page can spend on them.
     */
    public const UPCOMING_SERIES_LIMIT = 30;

    /**
     * The event a schedule page's month leads with (#gp-next-event), from upcomingForGuest()'s
     * rows: the next one that has not begun, inside $category when one is named.
     *
     * The first row is not always that. A series is dated by its next occurrence from TODAY,
     * and today's still counts once it has started (the list shows the day), so the first row
     * can be this morning's class, hours over, ahead of tonight's show. Such a series is asked
     * for the occurrence after it and takes its place by that. A one-off that has begun and is
     * still on (a festival in its second day) leads only when nothing else is to come.
     *
     * The rows are in order of each event's own local date and time, which on a page that lists
     * two time zones is not the order they happen in (20:00 in New York is after 21:00 in Tokyo
     * the same day). So every row of the 40 that has not begun is a candidate, and the soonest by
     * absolute start leads. Until 2026-11-30 the walk ended at the first row that had not begun,
     * and a later row that started sooner never led (the owner's decision).
     *
     * @param  Collection<int, array{event: Event, date: string}>  $upcoming
     * @return array{event: Event, date: string}|null
     */
    public function leadOf(Collection $upcoming, string $category = ''): ?array
    {
        $rows = $upcoming
            ->filter(fn (array $row) => $category === '' || (string) $row['event']->category_id === $category)
            ->take(40)
            ->values();

        $ahead = [];
        foreach ($rows as $row) {
            $event = $row['event'];
            $zone = $event->scheduleTimezone();
            $starts = $event->getStartDateTime($row['date'], true, $zone);
            $begun = $starts->lte(Carbon::now($zone));

            if ($begun && $event->days_of_week) {
                $next = $this->occurrenceAfterToday($event);
                if ($next) {
                    $ahead[] = ['event' => $event, 'date' => $next, 'at' => $event->getStartDateTime($next, true, $zone)->getTimestamp()];
                }

                continue;
            }

            if (! $begun) {
                $ahead[] = ['event' => $event, 'date' => $row['date'], 'at' => $starts->getTimestamp()];
            }
        }

        usort($ahead, fn (array $a, array $b) => $a['at'] <=> $b['at']);
        $lead = $ahead[0] ?? $rows->first();

        return $lead ? ['event' => $lead['event'], 'date' => $lead['date']] : null;
    }

    /**
     * The next few events the month leads with (#gp-next-event): leadOf()'s first, then the ones
     * after it, each event once (a weekly class is not three of the three) and at most one for
     * each venue and performer, soonest first. The
     * same rules as leadOf(): a series whose occurrence today has begun is counted by its next
     * one, and a one-off that has begun only when nothing else is to come.
     *
     * @param  Collection<int, array{event: Event, date: string}>  $upcoming
     * @param  bool  $varied  at most one for each venue and performer; false takes every event
     * @return array<int, array{event: Event, date: string}>
     */
    public function leadRowsOf(Collection $upcoming, string $category = '', int $count = 3, ?int $ownRoleId = null, bool $varied = true): array
    {
        $first = $this->leadOf($upcoming, $category);
        if (! $first) {
            return [];
        }

        // At most one event for each venue and each performer, so three nights at one bar are
        // not the three cards; the schedule's own page is no venue or act of the three (on a
        // venue's page every event is there). From the roles the list already loaded.
        $keysOf = fn (Event $event) => $varied && $event->relationLoaded('roles')
            ? $event->roles->filter(fn ($role) => in_array($role->type, ['venue', 'talent'], true) && $role->id !== $ownRoleId)->pluck('id')->all()
            : [];
        $used = array_fill_keys($keysOf($first['event']), true);

        $picked = [$first];
        $seen = [$first['event']->id => true];
        $rows = $upcoming
            ->filter(fn (array $row) => $category === '' || (string) $row['event']->category_id === $category)
            ->take(40);

        $ahead = [];
        foreach ($rows as $row) {
            $event = $row['event'];
            if (isset($seen[$event->id])) {
                continue;
            }
            $zone = $event->scheduleTimezone();
            $starts = $event->getStartDateTime($row['date'], true, $zone);
            if ($starts->lte(Carbon::now($zone))) {
                if (! $event->days_of_week || ! ($next = $this->occurrenceAfterToday($event))) {
                    continue;
                }
                $row = ['event' => $event, 'date' => $next];
                $starts = $event->getStartDateTime($next, true, $zone);
            }
            $seen[$event->id] = true;
            $ahead[] = ['event' => $event, 'date' => $row['date'], 'at' => $starts->getTimestamp()];
        }

        usort($ahead, fn (array $a, array $b) => $a['at'] <=> $b['at']);
        foreach ($ahead as $row) {
            if (count($picked) >= $count) {
                break;
            }
            $keys = array_fill_keys($keysOf($row['event']), true);
            if (array_intersect_key($keys, $used)) {
                continue;
            }
            $used += $keys;
            $picked[] = ['event' => $row['event'], 'date' => $row['date']];
        }

        return $picked;
    }

    /**
     * A series' first occurrence after today's, once today's has begun: what leadOf() asks.
     *
     * Remembered, for the reason upcomingSeriesDates() below remembers its own answer: an
     * 'after_events' series counts every occurrence since it started to say whether a day is
     * one of its days, and this runs on every view of a schedule page, once for each series
     * that has already begun today (a studio with thirty daily classes, by the evening). The
     * answer cannot change before midnight where the event is, so the day is in the key, with
     * updated_at so an edit is seen at once.
     */
    private function occurrenceAfterToday(Event $event): ?string
    {
        $today = Carbon::now($event->scheduleTimezone())->format('Y-m-d');
        $key = 'guest_lead_next:'.$event->id.':'.$today.':'.$event->updated_at?->getTimestamp();

        // '' and not null for "none": a null is not kept, and would be asked for again.
        return Cache::remember($key, self::UPCOMING_CACHE_SECONDS, fn () => (new Occurrences($event))->occurrencesAfter(null, 1)[0] ?? '') ?: null;
    }

    /**
     * The public events coming up on a schedule's guest page, soonest first, each with the date
     * it next happens on: [['event' => Event, 'date' => 'Y-m-d'], ...].
     *
     * Its head reads this (the "Upcoming Events" title and the "Upcoming: ..." line of the meta
     * description), so it answers the same for every visitor: public events only - no drafts, no
     * cancelled or unlisted events - accepted on this schedule (and on $group's sub-schedule when
     * one is selected), whoever is looking.
     *
     * One-off events come from one bounded query, dated by their schedule-local start
     * (saleEventDateFromStartsAt()). A recurring series is dated by its NEXT occurrence, which SQL
     * cannot compute, so at most UPCOMING_SERIES_LIMIT series are loaded and each is asked
     * nextOccurrenceFrom() within 60 days; one with no occurrence in that window is left out. Series
     * that can no longer be running (EventConstraints::constrainSitemapWindow(): an end date or an
     * after_events count already behind them, or no weekday at all) are dropped in SQL first, so
     * they cannot use up that budget - nextOccurrenceFrom() is the authority either way.
     *
     * The occurrence dates are cached per schedule and sub-schedule for UPCOMING_CACHE_SECONDS,
     * because an 'after_events' series answers matchesDate() by counting every occurrence since it
     * started (countOccurrences()), which a long-running series makes slow. The events themselves
     * are always read fresh, so a series that has since been cancelled, unlisted or deleted is
     * still left out.
     *
     * Dates are in each event's schedule timezone (Event::scheduleTimezone()), like every other
     * occurrence date.
     *
     * $seriesHorizonDays is how far ahead a series' next occurrence may be. The page keeps to 60: a
     * newsletter asks for a year, because it announces a weekly night months before its first date
     * as readily as it does a one-off, which has no horizon here at all.
     *
     * $narrow is applied to both queries, for a caller that wants fewer events or more relations
     * (the Events graphic asks for flyered events only, with their tickets and venue). It may only
     * narrow: the visibility rules above are the list's, whoever asks.
     *
     * @return Collection<int, array{event: Event, date: string}>
     */
    /**
     * @param  ?Carbon  $oneOffFrom  the instant a one-off must still be on at (now when null). A
     *                               newsletter's date range reads its events as of the moment its send
     *                               was claimed, which a batch sent an hour later is not.
     * @param  ?\Closure  $narrowOneOff  narrows the ONE-OFF query only. $narrow reaches the series
     *                                   query too, where a bound on starts_at (a series' FIRST date)
     *                                   would drop every series that began before it.
     */
    public function upcomingForGuest(Role $role, ?Group $group = null, int $limit = 50, int $seriesHorizonDays = 60, ?\Closure $narrow = null, ?Carbon $oneOffFrom = null, ?\Closure $narrowOneOff = null): Collection
    {
        $base = fn () => $this->guestVisible(Event::query(), $role, $group)
            ->with(['roles', 'creatorRole'])
            ->withCount('polls')
            ->when($narrow, fn ($query) => $narrow($query));

        $oneOff = $base()
            ->whereNull('events.days_of_week')
            ->upcomingOrOngoing(($oneOffFrom ?? Carbon::now('UTC'))->copy()->setTimezone('UTC'))
            ->when($narrowOneOff, fn ($query) => $narrowOneOff($query))
            ->orderBy('events.starts_at')
            ->limit($limit)
            ->get()
            ->map(fn (Event $event) => ['event' => $event, 'date' => $event->saleEventDateFromStartsAt()])
            ->filter(fn (array $row) => $row['date'] !== null);

        $series = $this->datedSeries($role, $group, $base(), $seriesHorizonDays);

        // Same day: by the time it starts, in its own schedule's clock.
        return $oneOff->concat($series)
            ->sortBy(fn (array $row) => $row['date'].' '.$row['event']->localTimeOfDay())
            ->take($limit)
            ->values();
    }

    /**
     * The events after $listed, the full first page of upcomingForGuest(): what the schedule page
     * adds to its plain list for a reader that runs no scripts, a search engine or an AI. It ended
     * at fifty, so a curator with a hundred nights ahead looked empty from the third week on.
     *
     * Asked only where the first page is full. The rows come without their long texts, and so do
     * their schedules: a curator's own row is loaded once for every event it lists
     * (ScheduleListColumns). Read a name, a date, a place and a link from them, and never save one.
     *
     * @param  Collection<int, array{event: Event, date: string}>  $listed
     * @return Collection<int, array{event: Event, date: string}>
     */
    public function laterForGuest(Role $role, ?Group $group, Collection $listed): Collection
    {
        if ($listed->count() < GuestHeader::UPCOMING_CAP) {
            return collect();
        }

        $columns = array_map(fn (string $column) => 'events.'.$column, array_values(array_diff(Schema::getColumnListing('events'), self::LONG_TEXTS)));
        $schedule = ScheduleListColumns::select();
        $shown = $listed->mapWithKeys(fn (array $row) => [$row['event']->id => true]);

        // The first page is asked for again and dropped, not left out in SQL: the series among it
        // then keep the dates upcomingSeriesDates() already remembers for the page.
        return $this->upcomingForGuest($role, $group, self::PLAIN_LIST_LIMIT, narrow: fn ($query) => $query
            ->select($columns)
            ->with(['roles' => fn ($q) => $q->select($schedule), 'creatorRole' => fn ($q) => $q->select($schedule)]))
            ->reject(fn (array $row) => $shown->has($row['event']->id))
            ->values();
    }

    /**
     * How many events upcomingForGuest() would list with no limit: the number in the schedule
     * page's header ("63 upcoming events"), which read "50+" whenever the page's list of fifty
     * came back full. One COUNT for the one-off events, under the list's own rules
     * (guestVisible()), and the series the list would date, each counted once; so a schedule
     * with more running series than UPCOMING_SERIES_LIMIT counts that many, as its list does.
     */
    public function countForGuest(Role $role, ?Group $group = null): int
    {
        $oneOff = $this->guestVisible(Event::query(), $role, $group)
            ->whereNull('events.days_of_week')
            ->upcomingOrOngoing(Carbon::now('UTC'))
            ->count();

        // creatorRole: a series' next date is read in its schedule's timezone, which a miss on
        // upcomingSeriesDates()'s cache would otherwise load once per series.
        return $oneOff + $this->datedSeries($role, $group, $this->guestVisible(Event::query(), $role, $group)->with('creatorRole'))->count();
    }

    /**
     * The events a visitor may see listed on $role (and $group's sub-schedule): public, not
     * drafts, not cancelled, accepted there. A password gate hides the event's details on the
     * calendar; this list feeds the schedule's JSON-LD (venue address, flyer), its meta
     * description and the noscript list, so a gated event must not appear here at all.
     * is_private normally travels with a password, but rows that predate that rule do not. The
     * scope, not an `= ''` test: the column pads with spaces, so that also let a password of
     * only spaces through.
     *
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    private function guestVisible(Builder $query, Role $role, ?Group $group): Builder
    {
        return $query
            ->where('events.is_draft', false)
            ->where('events.is_cancelled', false)
            ->where('events.is_private', false)
            ->notPasswordProtected()
            ->whereIn('events.id', fn ($pivot) => $pivot->select('event_id')
                ->from('event_role')
                ->where('role_id', $role->id)
                ->where('is_accepted', true)
                ->when($group, fn ($q) => $q->where('group_id', $group->id)));
    }

    /**
     * The running series of $query, each with its next date: [['event' => ..., 'date' => ...]].
     *
     * Only series that can still be running reach the budget. Filtering just the ended 'on_date'
     * ones let long-finished 'after_events' series and '0000000' rows fill all
     * UPCOMING_SERIES_LIMIT slots by age, so a newer series that IS running never got looked at.
     * The sitemap's window answers "still running" in SQL for every end type, with a grace period
     * that only lets a just-ended series through to nextOccurrenceFrom(), which then drops it.
     *
     * A failure here costs the series, not the page, as it does in the sitemap: this runs on
     * every visit to the schedule page, and the window's SQL has overflowed before (a count of
     * 9223372036854775807 raised ERROR 1690 and 500'd the page for every visitor).
     */
    private function datedSeries(Role $role, ?Group $group, Builder $query, int $horizonDays = 60): Collection
    {
        try {
            $series = $query
                ->whereNotNull('events.days_of_week')
                ->where(fn ($q) => EventConstraints::constrainSitemapWindow($q, Carbon::now('UTC')))
                ->orderBy('events.starts_at')
                ->orderBy('events.id')
                ->limit(self::UPCOMING_SERIES_LIMIT)
                ->get();
        } catch (QueryException $e) {
            report($e);

            $series = collect();
        }

        $seriesDates = $this->upcomingSeriesDates($role, $group, $series, $horizonDays);

        return $series
            ->map(fn (Event $event) => ['event' => $event, 'date' => $seriesDates[$event->id] ?? null])
            ->filter(fn (array $row) => $row['date'] !== null)
            ->values();
    }

    /** How long upcomingForGuest() trusts a series' next-occurrence date. */
    public const UPCOMING_CACHE_SECONDS = 600;

    /**
     * [event id => next occurrence date or null] for $series, cached per schedule and sub-schedule.
     *
     * The key also carries each series' id and updated_at, so adding, removing or editing one
     * (excluding a date, moving the end) is never answered from the old map, and the schedule's
     * date, so yesterday's answer does not outlive midnight.
     *
     * @param  Collection<int, Event>  $series
     * @return array<int, ?string>
     */
    private function upcomingSeriesDates(Role $role, ?Group $group, Collection $series, int $horizonDays = 60): array
    {
        if ($series->isEmpty()) {
            return [];
        }

        $fingerprint = $series->sortBy('id')
            ->map(fn (Event $event) => $event->id.'@'.$event->updated_at?->getTimestamp())
            ->implode(',');
        $today = Carbon::now($role->timezone ?: config('app.timezone'))->format('Y-m-d');
        // The horizon is part of the key: the page's 60 days must never be answered from a
        // newsletter's year, or the other way round.
        $key = 'guest_upcoming_series:'.$role->id.':'.($group->id ?? 0).':'.$today.':'.$horizonDays.':'.md5($fingerprint);

        return Cache::remember($key, self::UPCOMING_CACHE_SECONDS, fn () => $series
            ->mapWithKeys(fn (Event $event) => [$event->id => $this->nextOccurrenceOrNull($event, $horizonDays)])
            ->all());
    }

    /**
     * nextOccurrenceFrom() within $days (60 for the page), or null when the series' recurrence
     * cannot be read.
     *
     * matchesDate() trusts what saveEvent() writes, and a restored backup never went through it:
     * an on_date end or an exclude date that is not a date, an every_n_weeks interval of 0 (a
     * modulo by zero) and a days_of_week shorter than seven characters all throw. One such series
     * is reported and left out, rather than taking the schedule page down with it.
     */
    private function nextOccurrenceOrNull(Event $event, int $days = 60): ?string
    {
        try {
            return $event->nextOccurrenceFrom(null, $days);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
