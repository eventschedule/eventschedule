<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\Role;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * When an event happens, on the schedule's clock: which days a series falls on (matchesDate()), the
 * next and the coming occurrences, the occurrence a sale or a door is for, check-in windows, and the
 * event's dates and times as a guest, an email or a feed shows them (getStartDateTime()). An event
 * falls on a given day because of where it happens, never who is looking: every method here resolves
 * the same zone as the dates it compares (Event::scheduleTimezone()). Moved verbatim from
 * App\Models\Event (REFACTOR_PLAN.md P-B). The model keeps one-line delegates for the eleven that
 * pages, mail and the doors read everywhere (getStartDateTime(), matchesDate(), isOccurrenceDate(),
 * nextOccurrenceFrom() and the rest); the other methods' callers build this class with the event
 * (`new Occurrences($event)`), or call its statics.
 */
final class Occurrences
{
    public function __construct(private Event $event) {}

    /**
     * $timezone pins the rendering to a specific zone (pass scheduleTimezone() to show the
     * event in the venue's local time); otherwise it follows the viewer's.
     *
     * $locale and $use24 are for callers with no request to read them from - a queued email has
     * no subdomain and no signed-in user, so without them the date always came out as English
     * 12-hour text, even inside a Hebrew message. When given they win over the schedule's.
     */
    public function localStartsAt($pretty = false, $date = null, $endTime = false, ?string $timezone = null, ?string $locale = null, ?bool $use24 = null)
    {
        if (! $this->event->starts_at) {
            return '';
        }

        $subdomain = request()->subdomain;
        $role = false;
        $enable24 = false;

        if ($subdomain) {
            $role = $this->event->roles->first(function ($role) use ($subdomain) {
                return $role->subdomain == $subdomain;
            });

            if ($role) {
                $enable24 = $role->use_24_hour_time;
            }
        }

        if ($user = auth()->user()) {
            if ($user->use_24_hour_time !== null) {
                $enable24 = $user->use_24_hour_time;
            }
        }

        if ($use24 !== null) {
            $enable24 = $use24;
        }

        $language = $locale ?: ($role ? $role->language_code : null);

        $startAt = $this->getStartDateTime($date, true, $timezone);

        // Multi-day events in pretty mode: show date range instead of single datetime
        if ($pretty && $this->event->is_multi_day) {
            $endAt = $startAt->copy()->addMinutes($this->event->durationInMinutes());

            if ($language) {
                $startAt->setLocale($language);
                $endAt->setLocale($language);
                if ($startAt->year !== $endAt->year) {
                    return $startAt->translatedFormat('F j, Y').' - '.$endAt->translatedFormat('F j, Y');
                } elseif ($startAt->month !== $endAt->month) {
                    return $startAt->translatedFormat('F j').' - '.$endAt->translatedFormat('F j, Y');
                } else {
                    return $startAt->translatedFormat('F j').' - '.$endAt->translatedFormat('j, Y');
                }
            }

            if ($startAt->year !== $endAt->year) {
                return $startAt->format('M j, Y').' - '.$endAt->format('M j, Y');
            } elseif ($startAt->month !== $endAt->month) {
                return $startAt->format('M j').' - '.$endAt->format('M j, Y');
            } else {
                return $startAt->format('M j').' - '.$endAt->format('j, Y');
            }
        }

        $format = $pretty ? ($enable24 ? 'D, M jS • H:i' : 'D, M jS • g:i A') : 'Y-m-d H:i:s';

        // Set locale for date translation if pretty is true and a language is known
        if ($pretty && $language) {
            $startAt->setLocale($language);
            $localizedFormat = $enable24 ? 'l, j F • H:i' : 'l, j F • g:i A';
            $value = $startAt->translatedFormat($localizedFormat);
        } else {
            $value = $startAt->format($format);
        }

        if ($endTime && $this->event->duration > 0) {
            $startDate = $startAt->format('Y-m-d');
            $startAt->addMinutes($this->event->durationInMinutes());
            $endDate = $startAt->format('Y-m-d');

            if ($startDate == $endDate) {
                $value .= ' '.__('messages.to').' '.$startAt->format($enable24 ? 'H:i' : 'g:i A');
            } else {
                if ($pretty && $language) {
                    $localizedFormat = $enable24 ? 'l, j F • H:i' : 'l, j F • g:i A';
                    $value = $value.'<br/>'.__('messages.to').'<br/>'.$startAt->translatedFormat($localizedFormat);
                } else {
                    $value = $value.'<br/>'.__('messages.to').'<br/>'.$startAt->format($format);
                }
            }
        }

        return $value;
    }

    /**
     * The distinct venue-local "today" of each event in $events (Y-m-d).
     *
     * Use this to bound a query over `event_date` when the rows belong to schedules in
     * different timezones, then match per event with scheduleToday(). Exact by construction -
     * do not approximate it with a +/- 1 day window around the app timezone, which breaks once
     * APP_TIMEZONE is set to an extreme offset.
     *
     * @param  Collection<int, Event>  $events
     * @return string[]
     */
    public static function scheduleTodayDates($events, ?Carbon $now = null): array
    {
        return $events->map(fn (Event $event) => $event->scheduleToday($now))->unique()->values()->all();
    }

    /**
     * A UTC instant rendered the way localStartsAt() renders occurrence dates: the schedule's
     * timezone, the viewer's 12/24-hour preference when set, language from the schedule. Used for
     * instants that are not occurrence starts (e.g. a booking's cancellation deadline).
     *
     * The timezone deliberately does NOT follow the viewer, for the reason this method always
     * gave for following it - it must never disagree with the date_label printed beside it, and
     * that label is the schedule's clock.
     */
    public function localizedInstantLabel(Carbon $utcInstant): string
    {
        $tz = $this->event->scheduleTimezone();
        $role = $this->event->creatorRole;
        $enable24 = (bool) ($role?->use_24_hour_time);

        if (($user = auth()->user()) && $user->use_24_hour_time !== null) {
            $enable24 = $user->use_24_hour_time;
        }

        $local = $utcInstant->copy()->setTimezone($tz);

        if ($role && $role->language_code) {
            return $local->locale($role->language_code)
                ->translatedFormat($enable24 ? 'j F Y • H:i' : 'j F Y • g:i A');
        }

        return $local->format($enable24 ? 'M j, Y H:i' : 'M j, Y g:i A');
    }

    /**
     * Is $date a real calendar date in the Y-m-d shape occurrence dates use?
     *
     * The shape check alone is not enough: '2026-13-45' matches it, and Carbon::parse() then
     * throws on it while createFromFormat() silently rolls it over to 2027-02-14.
     *
     * Deliberately untyped: guest views pass request input straight in, and ?date[]=x makes that
     * an array, which is a TypeError for both a string type hint and preg_match().
     */
    public static function isOccurrenceDate($date): bool
    {
        if (! is_string($date) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * The occurrence dates an operator can act on in the admin portal (Y-m-d, ascending).
     *
     * The box office, the printed report and the one-date designer are all keyed to a single
     * occurrence, and none of them had any way to reach a second one: with no ?date= they fall back
     * to saleEventDateFromStartsAt(), the series anchor, so a thirty-night run only ever exposed
     * its first night. This is what their date pickers list.
     *
     * The window reaches BACKWARDS as well as forwards on purpose. Recording a walk-up after the
     * doors opened is ordinary desk work - BoxOfficeSeatingService::bookSeats() deliberately allows
     * a past date, refusing only a cancelled event - and a front-of-house sheet is often reprinted
     * for the night that has just finished.
     *
     * Deliberately NOT canSellTickets()-filtered, for the same reason.
     *
     * @return string[]
     */
    public function adminOccurrenceDates(int $daysBack = 30, int $daysForward = 365, int $limit = 60): array
    {
        if (! $this->event->starts_at) {
            return [];
        }

        if (! $this->event->days_of_week) {
            $date = $this->saleEventDateFromStartsAt();

            return $date ? [$date] : [];
        }

        $tz = $this->event->scheduleTimezone();
        $today = Carbon::parse($this->event->scheduleToday())->startOfDay();
        $cursor = $today->copy()->subDays(max(0, $daysBack));

        // Never walk from before the run begins: matchesDate() rejects those anyway, and on a
        // series starting next year it would burn the whole day budget before the first hit.
        $start = $this->localStartCarbon($tz)->startOfDay();
        if ($cursor->lt($start)) {
            $cursor = $start->copy();
        }

        $end = $today->copy()->addDays(max(1, $daysForward));
        $dates = [];

        while ($cursor->lte($end) && count($dates) < $limit) {
            if ($this->matchesDate($cursor->copy(), $tz)) {
                $dates[] = $cursor->format('Y-m-d');
            }
            $cursor->addDay();
        }

        return $dates;
    }

    /**
     * The occurrence an admin screen should open on when no ?date= was given.
     *
     * Tonight or the next night of the run, falling back to the most recent past one so a finished
     * run still opens on something real, and finally to the anchor. Scoped to the two AP screens by
     * their controllers rather than changed inside SeatingMapService::resolveDate(), whose null-date
     * fallback is shared with the guest picker and with the memoized availability read behind
     * "sold out" on every card.
     */
    public function defaultAdminOccurrenceDate(): ?string
    {
        $dates = $this->adminOccurrenceDates();

        if (! $dates) {
            return $this->saleEventDateFromStartsAt();
        }

        $today = $this->event->scheduleToday();

        foreach ($dates as $date) {
            if ($date >= $today) {
                return $date;
            }
        }

        return end($dates);
    }

    /**
     * The UTC instant at which this event's occurrence on $date starts.
     *
     * $date is a venue-local calendar date; the time of day comes from `starts_at`. Setting
     * the date on the raw UTC datetime instead would be off by a day whenever the venue's
     * date differs from the UTC date.
     */
    public function occurrenceStartUtc(string $date, ?string $timezone = null): Carbon
    {
        $tz = $timezone ?: $this->event->scheduleTimezone();

        $startsAt = strlen((string) $this->event->starts_at) === 10
            ? Carbon::createFromFormat('Y-m-d', $this->event->starts_at, 'UTC')->startOfDay()
            : Carbon::createFromFormat('Y-m-d H:i:s', $this->event->starts_at, 'UTC');

        $timeOfDay = $startsAt->copy()->setTimezone($tz)->format('H:i:s');

        // Match getStartDateTime(): a malformed date is ignored, not fatal. Guest URLs are
        // visitor-supplied and every add-to-calendar link on the event page flows through here.
        // Re-deriving the date from $startsAt is an identity, so this means "as if no date".
        if (! self::isOccurrenceDate($date)) {
            $date = $startsAt->copy()->setTimezone($tz)->format('Y-m-d');
        }

        return Carbon::createFromFormat('Y-m-d H:i:s', $date.' '.$timeOfDay, $tz)->setTimezone('UTC');
    }

    /**
     * The check-in window of the occurrence on $date, as UTC instants: the door opens a day before
     * the start and closes when the occurrence ends (its length, or two hours when it has none).
     * The ticket scanner and the pass scanner both read it, so the two never disagree.
     *
     * @return array{opens: Carbon, start: Carbon, end: Carbon}
     */
    public function checkInWindow(string $date, ?string $timezone = null): array
    {
        $start = $this->occurrenceStartUtc($date, $timezone);
        $hours = $this->event->duration > 0 ? $this->event->duration : 2;

        return [
            'opens' => $start->copy()->subHours(24),
            'start' => $start,
            'end' => $start->copy()->addMinutes(Event::durationHoursToMinutes($hours)),
        ];
    }

    /**
     * The date (or dates) of a series the door is on right now, in the schedule's zone.
     *
     * A ticket's own window opens a day early, so on a daily series tonight's door would also take
     * tomorrow's ticket, and tomorrow that ticket would read "already used". This is what says which
     * night it is: an occurrence in progress wins (every one, when a long one runs into the next);
     * otherwise the next one whose door has opened; otherwise none. Nearest start is NOT the rule:
     * at 23:00 a daily 10:00-24:00 market is nearer tomorrow's start than today's and still running.
     *
     * A one-off event answers []: each day of a festival is a valid date of its own, and there is no
     * other occurrence a ticket could be for.
     *
     * @return string[]
     */
    public function doorOccurrenceDates(?Carbon $now = null): array
    {
        if (! $this->event->starts_at || ! $this->event->days_of_week) {
            return [];
        }

        $tz = $this->event->scheduleTimezone();
        $nowUtc = ($now ? $now->copy() : Carbon::now())->setTimezone('UTC');
        $today = $nowUtc->copy()->setTimezone($tz)->startOfDay();
        // An occurrence longer than a day is still running after the date it is keyed by.
        $back = $this->event->duration > 24 ? min(7, (int) ceil($this->event->duration / 24)) : 1;

        $inProgress = [];
        $upcoming = null;

        for ($offset = -$back; $offset <= 1; $offset++) {
            $date = $today->copy()->addDays($offset)->format('Y-m-d');

            if (! $this->matchesDate($date, $tz)) {
                continue;
            }

            $window = $this->checkInWindow($date, $tz);

            if ($nowUtc->gte($window['start']) && $nowUtc->lte($window['end'])) {
                $inProgress[] = $date;
            } elseif ($nowUtc->gte($window['opens']) && $nowUtc->lt($window['start'])
                && (! $upcoming || $window['start']->lt($upcoming['start']))) {
                $upcoming = ['date' => $date, 'start' => $window['start']];
            }
        }

        if ($inProgress) {
            return $inProgress;
        }

        return $upcoming ? [$upcoming['date']] : [];
    }

    /**
     * A moment as the door reads it, on the schedule's clock: the time alone when it is today
     * there, with the date when it is not (a ticket checked in last night). 12 or 24 hours as
     * everywhere else: the viewer's own setting when they made one, else the schedule's.
     */
    public function doorClockLabel(Carbon $instant, ?Carbon $now = null): string
    {
        $tz = $this->event->scheduleTimezone();
        $local = $instant->copy()->setTimezone($tz);
        $today = ($now ? $now->copy() : Carbon::now())->setTimezone($tz)->format('Y-m-d');

        if ($local->format('Y-m-d') === $today) {
            return $local->format($this->getTimeFormat());
        }

        return $this->localizedInstantLabel($instant);
    }

    /**
     * The event's start as a naive Carbon holding local wall-clock time.
     *
     * Equivalent to Carbon::parse($this->localStartsAt()) when no timezone is passed, which
     * resolves to the schedule's own zone - so which day an occurrence falls on is a property of
     * the event. $timezone is for the rare caller that must answer the question somewhere else.
     */
    protected function localStartCarbon(?string $timezone = null): Carbon
    {
        // A date-only starts_at is already the schedule's calendar date (see
        // saleEventDateFromStartsAt()); treating it as midnight UTC and converting would
        // slide it back a day for any negative-offset schedule.
        if (strlen((string) $this->event->starts_at) === 10) {
            return Carbon::parse($this->event->starts_at)->startOfDay();
        }

        return Carbon::parse($this->getStartDateTime(null, true, $timezone)->format('Y-m-d H:i:s'));
    }

    public function matchesDate($date, ?string $timezone = null)
    {
        if (! $this->event->starts_at) {
            return false;
        }

        // Reduce $date to a bare calendar day before anything else. Callers pass a mix of naive
        // and timezone-aware Carbons; localStartCarbon() always yields a naive one. Any instant
        // comparison between the two silently mixes zones - matchesFrequency()'s every_n_weeks
        // branch measures `startOfWeek()->diffInDays()`, so a +09:00 $date turns 14 days into
        // 13.625 and floor(/7) loses a whole week, inverting every bi-weekly occurrence.
        $date = Carbon::parse(Carbon::parse($date)->format('Y-m-d'))->startOfDay();

        if ($this->event->days_of_week) {
            $startDate = $this->localStartCarbon($timezone)->startOfDay();
            $afterStartDate = $startDate->format('Y-m-d') <= $date->format('Y-m-d');

            if (! $afterStartDate) {
                return false;
            }

            $dateStr = Carbon::parse($date)->format('Y-m-d');

            // Exclude dates have highest priority
            if (! empty($this->event->recurring_exclude_dates) && in_array($dateStr, $this->event->recurring_exclude_dates)) {
                return false;
            }

            // Include dates bypass pattern and end checks (but still require on/after start date)
            if (! empty($this->event->recurring_include_dates) && in_array($dateStr, $this->event->recurring_include_dates)) {
                return true;
            }

            // Check if date matches the frequency pattern
            $frequency = $this->event->recurring_frequency ?? 'weekly';

            if (! $this->matchesFrequency($frequency, $date, $startDate)) {
                return false;
            }

            // Check recurring end conditions
            $recurringEndType = $this->event->recurring_end_type ?? 'never';

            if ($recurringEndType === 'on_date' && $this->event->recurring_end_value) {
                $endDate = Carbon::createFromFormat('Y-m-d', $this->event->recurring_end_value)->startOfDay();
                $checkDate = Carbon::parse($date)->startOfDay();
                if ($checkDate->greaterThan($endDate)) {
                    return false;
                }
            } elseif ($recurringEndType === 'after_events' && $this->event->recurring_end_value) {
                $maxOccurrences = (int) $this->event->recurring_end_value;
                $checkDate = Carbon::parse($date)->startOfDay();

                $occurrenceCount = $this->countOccurrences($frequency, $startDate, $checkDate);

                if ($occurrenceCount > $maxOccurrences) {
                    return false;
                }
            }

            return true;
        } else {
            $startDate = $this->localStartCarbon($timezone)->startOfDay();
            if ($this->event->duration && $this->event->duration >= 24) {
                $endDate = $this->localStartCarbon($timezone)->addMinutes($this->event->durationInMinutes())->startOfDay();
                $dateStr = Carbon::parse($date)->format('Y-m-d');

                // Calendar-date comparison, for the same reason as the recurring branch above.
                return $dateStr >= $startDate->format('Y-m-d') && $dateStr <= $endDate->format('Y-m-d');
            }

            return $startDate->isSameDay($date);
        }
    }

    /**
     * The next calendar day this event actually occurs on, at or after $from, or null if none.
     *
     * Scans forward with matchesDate() rather than reading days_of_week directly, and that is the
     * whole point. SaveEvent writes days_of_week = '1111111' for daily, monthly_date,
     * monthly_weekday and yearly "for query compatibility" (:1066), so a weekday-only scan answers
     * TODAY for a monthly event - a day it does not occur on. matchesDate() consults the frequency,
     * the exclude and include lists and the end conditions, so it answers the real question.
     *
     * Bounded, and the bound is load-bearing: a yearly event's next occurrence is up to a year out,
     * and an event whose recurrence has already ended has none at all. The guest backfill this
     * replaces was an unbounded `while (true)` over days_of_week, which spins forever on
     * '0000000' - reachable by unchecking every day on a weekly event.
     */
    public function nextOccurrenceFrom($from = null, int $withinDays = 366): ?string
    {
        if (! $this->event->starts_at) {
            return null;
        }

        $timezone = $this->event->scheduleTimezone();
        $cursor = ($from ? Carbon::parse($from) : Carbon::now($timezone))->startOfDay();

        for ($i = 0; $i <= $withinDays; $i++) {
            if ($this->matchesDate($cursor, $timezone)) {
                return $cursor->format('Y-m-d');
            }

            $cursor->addDay();
        }

        return null;
    }

    /**
     * How the event repeats, for the guest page's When block: a word for the rhythm, the weekdays
     * of a weekly one, and the day it ends on when it has one. Null for an event that does not.
     *
     * A label and a list, never a sentence. "Every Thursday" puts a day's name in a case that
     * half of the twelve languages decline, and a sentence joined from parts is wrong in most of
     * them; "Weekly · Thursday" is right in all.
     *
     * @return array{label: string, days: string[], until: ?string}|null
     */
    public function recurrenceSummary(): ?array
    {
        // A cancelled series is not running, whatever its pattern says.
        if (! $this->event->days_of_week || $this->event->is_cancelled) {
            return null;
        }

        try {
            $frequency = $this->event->recurring_frequency ?? 'weekly';
            $weekly = ! in_array($frequency, ['daily', 'monthly_date', 'monthly_weekday', 'yearly'], true);

            // saveEvent() writes '1111111' for the rhythms that do not read the days, so the
            // days are named only for the two that do.
            $days = [];
            if ($weekly) {
                // In the order the schedule's own week runs, from its first day.
                $sunday = Carbon::now()->startOfWeek(Carbon::SUNDAY);
                $flags = str_split(str_pad((string) $this->event->days_of_week, 7, '0'));
                $first = ((int) ($this->event->creatorRole?->first_day_of_week ?? 0)) % 7;
                for ($step = 0; $step < 7; $step++) {
                    $index = ($first + $step) % 7;
                    if (($flags[$index] ?? '0') === '1') {
                        $days[] = $sunday->copy()->addDays($index)->translatedFormat('l');
                    }
                }

                if ($days === []) {
                    // No day chosen: the series has no pattern left, only dates added by hand.
                    return null;
                }
            }

            $interval = max(2, (int) ($this->event->recurring_interval ?? 2));
            $label = match (true) {
                $frequency === 'daily', $frequency === 'weekly' && count($days) === 7 => __('messages.daily'),
                $frequency === 'every_n_weeks' => trans_choice('messages.every_count_weeks', $interval, ['count' => $interval]),
                $frequency === 'monthly_date', $frequency === 'monthly_weekday' => __('messages.monthly'),
                $frequency === 'yearly' => __('messages.yearly'),
                default => __('messages.weekly'),
            };

            $until = ($this->event->recurring_end_type === 'on_date' && $this->event->recurring_end_value)
                ? Carbon::createFromFormat('Y-m-d', $this->event->recurring_end_value)->format('Y-m-d')
                : null;

            return ['label' => $label, 'days' => count($days) === 7 ? [] : $days, 'until' => $until];
        } catch (\Throwable $e) {
            // A restored backup never went through saveEvent(): see UpcomingEvents::nextOccurrenceOrNull().
            report($e);

            return null;
        }
    }

    /**
     * The next days this event happens on after $after (a Y-m-d day, today when null), nearest
     * first: what the guest page offers beside the date it is showing.
     *
     * Bounded by a horizon measured from TODAY, not from the day shown, and that bound is
     * load-bearing twice over. Every one of these is a real page, so three links on each dated
     * page, each to a later date, is a chain a crawler follows for ever: that space is what once
     * cost the site some 164k "crawled, not indexed" addresses (see RoleGuestController::viewGuest()).
     * With the horizon the page of a far-off date links nothing, and the chain ends where the
     * schedule's own list does. And the scan stops there, so a series that has run its course
     * ("after N events", which counts from the series' start on every pattern day) is not
     * walked a year ahead on each view.
     *
     * @return string[] Y-m-d
     */
    public function occurrencesAfter(?string $after = null, int $limit = 3): array
    {
        if (! $this->event->days_of_week || $this->event->is_cancelled || $limit < 1) {
            return [];
        }

        try {
            $timezone = $this->event->scheduleTimezone();
            $frequency = $this->event->recurring_frequency ?? 'weekly';
            // Far enough to hold the next occurrence of each rhythm, and no further.
            $horizon = match (true) {
                $frequency === 'yearly' => 370,
                $frequency === 'monthly_date', $frequency === 'monthly_weekday' => 100,
                $frequency === 'every_n_weeks' => min(370, max(60, (int) ($this->event->recurring_interval ?? 2) * 7 + 7)),
                default => 60,
            };

            // From the day after the one shown, and never a day that is already over there: the
            // page of a date long past offers what is still to come.
            $now = Carbon::now($timezone);
            $today = Carbon::parse($now->format('Y-m-d'));
            $lastDay = $today->copy()->addDays($horizon);
            $cursor = $after ? Carbon::parse($after)->startOfDay()->addDay() : $today->copy();
            if ($cursor->lt($today)) {
                $cursor = $today->copy();
            }

            // One is enough to say when a yearly event is next.
            $limit = $frequency === 'yearly' ? 1 : $limit;

            $dates = [];
            while (count($dates) < $limit && $cursor->lte($lastDay)) {
                $next = $this->nextOccurrenceFrom($cursor->format('Y-m-d'), (int) $cursor->diffInDays($lastDay));
                if (! $next) {
                    break;
                }
                // Today's, once it has started, is not a day to send anybody to.
                $started = $next === $today->format('Y-m-d') && $this->getStartDateTime($next, true, $timezone)->lte($now);
                if ($next !== $after && ! $started) {
                    $dates[] = $next;
                }
                $cursor = Carbon::parse($next)->addDay();
            }

            return $dates;
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    protected function matchesFrequency(string $frequency, Carbon $date, Carbon $startDate): bool
    {
        switch ($frequency) {
            case 'daily':
                return true;

            case 'weekly':
                return $this->event->days_of_week[$date->dayOfWeek] === '1';

            case 'every_n_weeks':
                if ($this->event->days_of_week[$date->dayOfWeek] !== '1') {
                    return false;
                }
                $interval = $this->event->recurring_interval ?? 2;
                $daysDiff = $startDate->copy()->startOfWeek(Carbon::SUNDAY)->diffInDays($date->copy()->startOfWeek(Carbon::SUNDAY));
                $weeksDiff = (int) floor($daysDiff / 7);

                return $weeksDiff % $interval === 0;

            case 'monthly_date':
                return $date->day === $startDate->day;

            case 'monthly_weekday':
                // Match nth weekday (e.g., 2nd Tuesday)
                $nthWeekday = (int) ceil($startDate->day / 7);
                $targetDayOfWeek = $startDate->dayOfWeek;
                $dateNthWeekday = (int) ceil($date->day / 7);

                return $date->dayOfWeek === $targetDayOfWeek && $dateNthWeekday === $nthWeekday;

            case 'yearly':
                return $date->month === $startDate->month && $date->day === $startDate->day;

            default:
                return $this->event->days_of_week[$date->dayOfWeek] === '1';
        }
    }

    protected function countOccurrences(string $frequency, Carbon $startDate, Carbon $checkDate): int
    {
        switch ($frequency) {
            case 'daily':
                $count = $startDate->diffInDays($checkDate) + 1;
                break;

            case 'monthly_date':
                $count = 0;
                $current = $startDate->copy();
                while ($current->lte($checkDate)) {
                    $count++;
                    $current->addMonth();
                }
                break;

            case 'monthly_weekday':
                $count = 0;
                $nthWeekday = (int) ceil($startDate->day / 7);
                $targetDayOfWeek = $startDate->dayOfWeek;
                $current = $startDate->copy()->startOfMonth();
                while ($current->lte($checkDate)) {
                    // Find the nth target weekday in this month
                    $targetMonth = $current->month;
                    $found = 0;
                    $candidate = $current->copy();
                    while ($candidate->month === $targetMonth) {
                        if ($candidate->dayOfWeek === $targetDayOfWeek) {
                            $found++;
                            if ($found === $nthWeekday) {
                                if ($candidate->gte($startDate) && $candidate->lte($checkDate)) {
                                    $count++;
                                }
                                break;
                            }
                        }
                        $candidate->addDay();
                    }
                    // Move to next month
                    $current->addMonth()->startOfMonth();
                }
                break;

            case 'yearly':
                $count = 0;
                $current = $startDate->copy();
                while ($current->lte($checkDate)) {
                    $count++;
                    $current->addYear();
                }
                break;

            case 'every_n_weeks':
                $interval = $this->event->recurring_interval ?? 2;
                $count = 0;
                $currentDate = $startDate->copy();
                while ($currentDate->lte($checkDate)) {
                    $daysDiff = $startDate->copy()->startOfWeek(Carbon::SUNDAY)->diffInDays($currentDate->copy()->startOfWeek(Carbon::SUNDAY));
                    $weeksDiff = (int) floor($daysDiff / 7);
                    if ($weeksDiff % $interval === 0 && $this->event->days_of_week[$currentDate->dayOfWeek] === '1') {
                        $count++;
                    }
                    $currentDate->addDay();
                }
                break;

            case 'weekly':
            default:
                $count = 0;
                $currentDate = $startDate->copy();
                while ($currentDate->lte($checkDate)) {
                    if ($this->event->days_of_week[$currentDate->dayOfWeek] === '1') {
                        $count++;
                    }
                    $currentDate->addDay();
                }
                break;
        }

        // Adjust count for include/exclude dates
        if (! empty($this->event->recurring_exclude_dates)) {
            foreach ($this->event->recurring_exclude_dates as $excludeDateStr) {
                $excludeDate = Carbon::createFromFormat('Y-m-d', $excludeDateStr)->startOfDay();
                if ($excludeDate->gte($startDate) && $excludeDate->lte($checkDate)
                    && $this->matchesFrequency($frequency, $excludeDate, $startDate)) {
                    $count--;
                }
            }
        }

        if (! empty($this->event->recurring_include_dates)) {
            foreach ($this->event->recurring_include_dates as $includeDateStr) {
                $includeDate = Carbon::createFromFormat('Y-m-d', $includeDateStr)->startOfDay();
                if ($includeDate->gte($startDate) && $includeDate->lte($checkDate)
                    && ! $this->matchesFrequency($frequency, $includeDate, $startDate)) {
                    $count++;
                }
            }
        }

        return max(0, $count);
    }

    /**
     * The occurrence as a Carbon. With $locale it is rendered in the SCHEDULE's timezone - an
     * event falls on a given day, at a given clock time, because of where it happens and not
     * because of who is looking at it. $timezoneOverride is the only way to render it anywhere
     * else - AppointmentTimeUtils uses it to show a guest their own local time, and a few callers
     * pass scheduleTimezone() explicitly where the pinning is the point being documented.
     *
     * This used to prefer the authenticated viewer's account timezone, which quietly made every
     * unpinned read site viewer-dependent: a 7:30pm London show read as the next day at 00:00 for
     * a signed-in viewer at UTC+5:30, on the calendar payload, the day cells, the guest list and
     * the feeds, while the edit form (which always pinned the schedule) disagreed.
     */
    public function getStartDateTime($date = null, $locale = false, $timezoneOverride = null)
    {
        if (strlen($this->event->starts_at) === 10) {
            // Date-only format (Y-m-d), assume midnight
            $startAt = Carbon::createFromFormat('Y-m-d', $this->event->starts_at, 'UTC')->startOfDay();
        } else {
            $startAt = Carbon::createFromFormat('Y-m-d H:i:s', $this->event->starts_at, 'UTC');
        }

        // Convert before applying the occurrence date. $date is a calendar date in the
        // schedule's zone (that is how sales.event_date is stored), so setting it on the UTC
        // datetime and converting afterwards slides an evening event back a day.
        //
        // Resolved here rather than above so a $locale=false caller - ICS export, Google and
        // CalDAV sync, the isPast() gates - never lazy-loads creatorRole for a zone it discards.
        if ($locale) {
            $startAt->setTimezone($timezoneOverride ?: $this->event->scheduleTimezone());
        }

        // isOccurrenceDate() rather than the bare shape regex: guest views hand this raw request
        // input (role/show-guest.blade.php passes request()->date straight through), and
        // '2026-13-45' matches the shape but throws in Carbon::parse() below.
        if (self::isOccurrenceDate($date)) {
            $customDate = Carbon::parse($date);
            $startAt->setDate($customDate->year, $customDate->month, $customDate->day);
        }

        return $startAt;
    }

    /**
     * The timezone this event's wall-clock is anchored to: the recorded capture timezone
     * (events.timezone) when known, otherwise the creator's account timezone for legacy rows —
     * which is exactly the timezone pre-fix capture used, so legacy detection stays accurate.
     */
    public function getEffectiveTimezone(): string
    {
        if ($this->event->timezone) {
            return $this->event->timezone;
        }

        return $this->event->user?->timezone ?? config('app.timezone');
    }

    /**
     * Whether this event is timed and its effective timezone differs from the given schedule's
     * timezone, i.e. it may publish at the wrong time in that schedule's graphics/emails. This is
     * the single source of truth for the "events in different timezones" warnings; every surface
     * must use it rather than re-implementing the comparison.
     */
    public function isOffTimezoneFor(Role $schedule): bool
    {
        // Date-only events (Y-m-d, no wall-clock) can't be made wrong by a timezone.
        if (! $this->event->starts_at || strlen((string) $this->event->starts_at) === 10) {
            return false;
        }

        // Without a schedule timezone there is nothing to compare against.
        if (! $schedule->timezone) {
            return false;
        }

        return $this->getEffectiveTimezone() !== $schedule->timezone;
    }

    public function use24HourTime()
    {
        if ($user = auth()->user()) {
            if ($user->use_24_hour_time !== null) {
                return (bool) $user->use_24_hour_time;
            }
        }

        return $this->event->creatorRole && $this->event->creatorRole->use_24_hour_time;
    }

    public function getTimeFormat()
    {
        return $this->use24HourTime() ? 'H:i' : 'g:i A';
    }

    /**
     * The occurrence's clock time at the venue. An event's time is a property of where it happens,
     * not of who is looking - and these strings go out in emails, which render inside whichever
     * request dispatched them (EmailService sends synchronously from the admin portal).
     */
    public function getStartEndTime($date = null, $use24 = false)
    {
        $date = $this->getStartDateTime($date, true, $this->event->scheduleTimezone());

        if ($this->event->is_multi_day) {
            return $date->format($use24 ? 'H:i' : 'g:i A');
        }

        if ($this->event->duration > 0) {
            $endDate = $date->copy()->addMinutes($this->event->durationInMinutes());

            return $date->format($use24 ? 'H:i' : 'g:i A').' - '.$endDate->format($use24 ? 'H:i' : 'g:i A');
        } else {
            return $date->format($use24 ? 'H:i' : 'g:i A');
        }
    }

    public function getDateRangeDisplay($date = null)
    {
        // Venue-local, for the same reason as getStartEndTime().
        $start = $this->getStartDateTime($date, true, $this->event->scheduleTimezone());
        $end = $start->copy()->addMinutes($this->event->durationInMinutes());

        if ($start->year !== $end->year) {
            return $start->translatedFormat('F j, Y').' - '.$end->translatedFormat('F j, Y');
        } elseif ($start->month !== $end->month) {
            return $start->translatedFormat('F j').' - '.$end->translatedFormat('F j, Y');
        } else {
            return $start->translatedFormat('F j').' - '.$end->translatedFormat('j, Y');
        }
    }

    /**
     * @param  ?string  $date  An occurrence of a series to show instead of its first date.
     */
    public function getShortDateRangeDisplay($fallbackFormat = 'M j, Y', ?string $date = null)
    {
        if (! $this->event->starts_at) {
            return '';
        }

        $s = $this->getStartDateTime($date, true);

        if ($this->event->is_multi_day) {
            $e = $s->copy()->addMinutes($this->event->durationInMinutes());

            if ($s->year !== $e->year) {
                return $s->format('M j, Y').' - '.$e->format('M j, Y');
            } elseif ($s->month !== $e->month) {
                return $s->format('M j').' - '.$e->format('M j, Y');
            } else {
                return $s->format('M j').' - '.$e->format('j, Y');
            }
        }

        return $s->format($fallbackFormat);
    }

    /**
     * When the event ends, in UTC and in the format of starts_at: the start plus its length, to
     * the minute. Null when the event has no start or no length.
     *
     * To the minute because events.duration keeps hours to three decimals: 1h20 is stored as
     * 1.333, and the plain sum reads 19:59:58 for an event that ends at 20:00. No event in this
     * app is timed finer than a minute, and 0.001 hours is 3.6 seconds, so a minute-aligned end
     * always comes back as the minute it was.
     *
     * Elapsed time, not wall-clock: an event that runs across a clock change is an hour shorter
     * or longer in local terms, exactly as its end is displayed everywhere else.
     */
    public function endsAtUtc(): ?string
    {
        $minutes = (int) round(((float) $this->event->duration) * 60);

        if (! $this->event->starts_at || $minutes < 1) {
            return null;
        }

        return Carbon::parse($this->event->starts_at, 'UTC')->addMinutes($minutes)->format('Y-m-d H:i:s');
    }

    /**
     * Get end date/time for the event
     */
    public function getEndDateTime($date = null, $locale = false, $timezoneOverride = null)
    {
        $startAt = $this->getStartDateTime($date, $locale, $timezoneOverride);
        $duration = $this->event->duration > 0 ? $this->event->duration : 2; // Default to 2 hours if no duration

        return $startAt->copy()->addMinutes(Event::durationHoursToMinutes($duration));
    }

    /**
     * Calendar date (Y-m-d) in the creator schedule timezone for starts_at, for sale/RSVP event_date defaults.
     */
    public function saleEventDateFromStartsAt(): ?string
    {
        return $this->saleEventDateFor($this->event->starts_at);
    }

    /**
     * The same derivation for an ARBITRARY starts_at, so a caller can work out the occurrence key
     * an event used to have. Moving a one-time event otherwise strands its seat map on the old
     * date, where nothing will ever look for it again.
     */
    public function saleEventDateFor($startsAt): ?string
    {
        if (! $startsAt) {
            return null;
        }

        // Date-only starts_at already represents the calendar date in the schedule's view.
        if (strlen($startsAt) === 10) {
            return (string) $startsAt;
        }

        $this->event->loadMissing('creatorRole');
        $tz = $this->event->creatorRole?->timezone ?? config('app.timezone');

        return Carbon::createFromFormat('Y-m-d H:i:s', (string) $startsAt, 'UTC')->timezone($tz)->format('Y-m-d');
    }
}
