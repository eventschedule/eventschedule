<?php

namespace App\Services\Events;

use App\Models\Event;
use Carbon\Carbon;

/**
 * Which days a series falls on, counted in whole days and not in moments: a day here is its number
 * (days since 1970-01-01), so asking a year of them costs a few hundred comparisons. Each day used to
 * be asked with some eight parsed dates, and /browse asks hundreds of series for a year of them
 * (2026-12-31). How many nights there have been ("ends after N events") is worked out, not walked.
 *
 * The days are the schedule's own calendar; Occurrences knows the clock and the zone, and hands down
 * the series' first day. The values are those SaveEvent writes. A restored backup never went through
 * it, and what cannot be read there (an end that is no date, an interval of 0) throws, as it always
 * has: a list of many series asks each one on its own.
 */
final class Recurrence
{
    private const DAY = 86400;

    /** The days of 400 years, after which the calendar begins again. */
    private const FOUR_CENTURIES = 146097;

    private int $first;

    private string $frequency;

    private string $days;

    /** @var array<int, mixed> the dates taken out and put in by hand, as they are stored */
    private array $excluded;

    /** @var array<int, mixed> */
    private array $included;

    /** @var array{0: list<int>, 1: list<int>}|null the same two lists as days, read when first counted */
    private ?array $counted = null;

    private ?int $lastDay = null;

    /** @param  string  $firstDay  Y-m-d, on the schedule's calendar */
    public function __construct(private Event $event, string $firstDay)
    {
        $this->first = self::number($firstDay);
        $this->frequency = $event->recurring_frequency ?? 'weekly';
        $this->days = (string) $event->days_of_week;
        $this->excluded = $event->recurring_exclude_dates ?: [];
        $this->included = $event->recurring_include_dates ?: [];
    }

    /** Whether the series has a night on this day (Y-m-d). */
    public function fallsOn(string $date): bool
    {
        return $this->has(self::number($date), $date);
    }

    /** The first night on or after $from (Y-m-d) and within $withinDays of it, or null. */
    public function next(string $from, int $withinDays): ?string
    {
        $from = self::number($from);

        for ($day = max($from, $this->first); $day <= $from + $withinDays; $day++) {
            $date = gmdate('Y-m-d', $day * self::DAY);

            if ($this->has($day, $date)) {
                return $date;
            }
        }

        return null;
    }

    private function has(int $day, string $date): bool
    {
        // A date taken out wins over everything; one put in bypasses the pattern and the end, but
        // not the first day.
        if ($day < $this->first || in_array($date, $this->excluded)) {
            return false;
        }

        return in_array($date, $this->included) || ($this->fits($day) && ! $this->isOver($day));
    }

    /** Whether the pattern has this day, whatever the lists and the end say. */
    private function fits(int $day): bool
    {
        switch ($this->frequency) {
            case 'daily':
                return true;

            case 'every_n_weeks':
                return $this->days[self::weekday($day)] === '1'
                    && $this->weeksIn($day) % ($this->event->recurring_interval ?? 2) === 0;

            case 'monthly_date':
                return gmdate('j', $day * self::DAY) === gmdate('j', $this->first * self::DAY);

            case 'monthly_weekday':
                // The nth weekday of its month, as the first night is (the 2nd Tuesday).
                return self::weekday($day) === self::weekday($this->first) && self::nth($day) === self::nth($this->first);

            case 'yearly':
                return gmdate('m-d', $day * self::DAY) === gmdate('m-d', $this->first * self::DAY);

            default:
                return $this->days[self::weekday($day)] === '1';
        }
    }

    private function isOver(int $day): bool
    {
        $end = $this->event->recurring_end_value;

        if (! $end) {
            return false;
        }

        return match ($this->event->recurring_end_type) {
            'on_date' => $day > ($this->lastDay ??= self::parsed($end)),
            'after_events' => $this->countTo($day) > (int) $end,
            default => false,
        };
    }

    /**
     * How many nights the series has had by the end of this day, for "ends after N events": those
     * of the pattern, less the ones taken out, with the ones put in.
     */
    private function countTo(int $day): int
    {
        $count = match ($this->frequency) {
            'daily' => $day - $this->first + 1,
            'every_n_weeks' => $this->countEveryNWeeks($day),
            'monthly_date' => $this->countSteps($day, 1),
            'monthly_weekday' => $this->countMonthlyWeekday($day),
            'yearly' => $this->countSteps($day, 12),
            default => $this->countWeekdays($this->first, $day),
        };

        $this->counted ??= [array_map(self::parsed(...), $this->excluded), array_map(self::parsed(...), $this->included)];
        $past = fn (int $listed) => $listed >= $this->first && $listed <= $day;

        foreach ($this->counted[0] as $out) {
            $count -= $past($out) && $this->fits($out) ? 1 : 0;
        }

        foreach ($this->counted[1] as $in) {
            $count += $past($in) && ! $this->fits($in) ? 1 : 0;
        }

        return max(0, $count);
    }

    /** The days from $from to $to, both in, that are on one of the series' weekdays. */
    private function countWeekdays(int $from, int $to): int
    {
        if ($to < $from) {
            return 0;
        }

        $count = intdiv($to - $from + 1, 7) * substr_count($this->days, '1');

        // What is left of a week, at the end.
        for ($day = $to - ($to - $from + 1) % 7 + 1; $day <= $to; $day++) {
            $count += ($this->days[self::weekday($day)] ?? '0') === '1' ? 1 : 0;
        }

        return $count;
    }

    private function countEveryNWeeks(int $day): int
    {
        $interval = abs($this->event->recurring_interval ?? 2);
        $sunday = $this->first - self::weekday($this->first);
        // The last week of the series that has begun, counted in intervals from the first one.
        $rounds = intdiv($this->weeksIn($day), $interval);
        $last = $sunday + $rounds * $interval * 7;

        if ($rounds === 0) {
            return $this->countWeekdays($this->first, min($day, $sunday + 6));
        }

        return $this->countWeekdays($this->first, $sunday + 6)
            + ($rounds - 1) * substr_count($this->days, '1')
            + $this->countWeekdays($last, min($day, $last + 6));
    }

    /**
     * Steps of so many months from the first day, that day included. A step from the 31st runs over
     * into the month after a short one, and goes on from the day it landed on: "after N events" on the
     * 31st has always counted those steps, and the sitemap's window reads the same count
     * (EventConstraints::afterEventsEndSql()).
     */
    private function countSteps(int $day, int $months): int
    {
        [$year, $month, $date] = self::parts($this->first);
        $count = 0;

        // Within the first few steps the 29th to 31st has landed on a day every month has.
        while ($date > 28) {
            if (self::day($year, $month, $date) > $day) {
                return $count;
            }

            $count++;
            [$year, $month, $date] = self::parts(self::day($year, $month + $months, $date));
        }

        [$toYear, $toMonth, $toDate] = self::parts($day);
        $between = ($toYear - $year) * 12 + $toMonth - $month - ($toDate < $date ? 1 : 0);

        return $between < 0 ? $count : $count + intdiv($between, $months) + 1;
    }

    private function countMonthlyWeekday(int $day): int
    {
        [$year, $month] = self::parts($this->first);
        [$toYear, $toMonth] = self::parts($day);
        $months = ($toYear - $year) * 12 + $toMonth - $month;
        $nth = self::nth($this->first);
        // The one of the last month, when it is not yet to come.
        $inTheLast = fn (int $at) => $this->nthOf($year, $month + $at, $nth) <= $day ? 1 : 0;

        if ($nth < 5) {
            return $months + $inTheLast($months);
        }

        // Only some months have a fifth.
        $count = 0;

        for ($at = 0; $at <= $months; $at++) {
            $count += $this->hasFifth($year, $month + $at) ? ($at < $months ? 1 : $inTheLast($at)) : 0;
        }

        return $count;
    }

    /** The $nth of the first night's weekday in that month, or the day it would be. */
    private function nthOf(int $year, int $month, int $nth): int
    {
        $first = self::day($year, $month, 1);

        return $first + (self::weekday($this->first) - self::weekday($first) + 7) % 7 + ($nth - 1) * 7;
    }

    private function hasFifth(int $year, int $month): bool
    {
        return $this->nthOf($year, $month, 5) < self::day($year, $month + 1, 1);
    }

    /** Whole weeks, from Sunday, between the week of the first night and this day's. */
    private function weeksIn(int $day): int
    {
        return intdiv(($day - self::weekday($day)) - ($this->first - self::weekday($this->first)), 7);
    }

    /** 0 is Sunday, as days_of_week is written. 1970-01-01 was a Thursday. */
    private static function weekday(int $day): int
    {
        return (($day + 4) % 7 + 7) % 7;
    }

    private static function nth(int $day): int
    {
        return (int) ceil((int) gmdate('j', $day * self::DAY) / 7);
    }

    private static function number(string $date): int
    {
        [$year, $month, $day] = array_map(intval(...), explode('-', $date));

        return self::day($year, $month, $day);
    }

    /** A date somebody stored, which may be none: then this throws. */
    private static function parsed(mixed $date): int
    {
        return self::number(Carbon::createFromFormat('Y-m-d', $date)->format('Y-m-d'));
    }

    /**
     * Runs over as the calendar does: month 13 is January, 31 February is in March. Asked 400 years on,
     * because gmmktime() takes the years 0 to 100 for 1970 to 2069.
     */
    private static function day(int $year, int $month, int $date): int
    {
        return intdiv((int) gmmktime(0, 0, 0, $month, $date, $year + 400), self::DAY) - self::FOUR_CENTURIES;
    }

    /** @return array{0: int, 1: int, 2: int} year, month, day of the month */
    private static function parts(int $day): array
    {
        return array_map(intval(...), explode('-', gmdate('Y-n-j', $day * self::DAY)));
    }
}
