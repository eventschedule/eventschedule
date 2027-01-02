<?php

namespace App\Services\Setups;

use Carbon\Carbon;

/**
 * When an event of a setup is: what was said of it held to what the app can repeat, and its day worked
 * out here on the schedule's own calendar, because a model reads a calendar badly. A day that is over
 * is never set up, and a series starts on its first day still to come.
 */
final class SetupDays
{
    public const REPEATS = ['weekly', 'every_n_weeks', 'daily', 'monthly_date', 'monthly_weekday', 'yearly'];

    /** What an event of a setup says about when it is. */
    public const KEYS = ['date', 'time', 'minutes', 'repeats', 'every', 'days', 'week', 'until'];

    /** Nothing is set up further ahead than this. */
    private const MONTHS_AHEAD = 24;

    private Carbon $now;

    public function __construct(string $timezone)
    {
        $this->now = Carbon::now($timezone);
    }

    /**
     * `date` is null when there is no day to set, and `notes` says why.
     *
     * @param  array<string, mixed>  $sent
     * @return array{date: ?string, time: ?string, minutes: ?int, repeats: ?string, every: ?int, days: list<int>, week: ?int, until: ?string, notes: list<string>}
     */
    public function of(array $sent): array
    {
        $time = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', (string) ($sent['time'] ?? '')) ? $sent['time'] : null;
        $said = self::date($sent['date'] ?? null);
        [$rhythm, $notes] = self::rhythm($sent, $said);
        [$date, $why] = $rhythm['repeats'] === null ? $this->once($said, $time) : $this->first($rhythm, $said, $time);

        return [
            'date' => $date,
            'time' => $time,
            'minutes' => ($sent['minutes'] ?? 0) > 0 && $sent['minutes'] <= 14 * 1440 ? $sent['minutes'] : null,
            ...$rhythm,
            'notes' => $why ? [$why] : [...$notes, ...($time === null ? ['no_time'] : [])],
        ];
    }

    /** @return array{0: array{repeats: ?string, every: ?int, days: list<int>, week: ?int, until: ?string}, 1: list<string>} */
    private static function rhythm(array $sent, ?Carbon $said): array
    {
        $repeats = in_array($sent['repeats'] ?? null, self::REPEATS, true) ? $sent['repeats'] : null;
        $every = $repeats === 'every_n_weeks' ? min(52, max(1, $sent['every'] ?? 2)) : null;
        if ($every === 1) {
            [$repeats, $every] = ['weekly', null];
        }

        $days = [];
        if (in_array($repeats, ['weekly', 'every_n_weeks', 'monthly_weekday'], true)) {
            $days = array_values(array_unique(array_filter($sent['days'] ?? [], fn (int $day) => $day >= 0 && $day <= 6)));
            sort($days);
            // "From 5 March, every week": the day it starts on is its day when none was named.
            $days = $days === [] && $said ? [$said->dayOfWeek] : $days;
        }

        $week = null;
        $notes = [];
        if ($repeats === 'monthly_weekday') {
            $days = array_slice($days, 0, 1);
            $week = $sent['week'] ?? ($said ? self::weekOfMonth($said) : null);
            if ($week === -1 || $week === 5) {
                $week = 4;
                $notes[] = 'last_week';
            }
            $week = $week >= 1 && $week <= 4 ? $week : null;
        }

        $until = $repeats ? self::date($sent['until'] ?? null)?->format('Y-m-d') : null;

        return [['repeats' => $repeats, 'every' => $every, 'days' => $days, 'week' => $week, 'until' => $until], $notes];
    }

    /** @return array{0: ?string, 1: ?string} */
    private function once(?Carbon $said, ?string $time): array
    {
        return match (true) {
            $said === null, $said->gt($this->lastDay()) => [null, 'no_date'],
            ! $this->isAhead($said, $time) => [null, 'past'],
            default => [$said->format('Y-m-d'), null],
        };
    }

    /**
     * @param  array{repeats: ?string, every: ?int, days: list<int>, week: ?int, until: ?string}  $rhythm
     * @return array{0: ?string, 1: ?string}
     */
    private function first(array $rhythm, ?Carbon $said, ?string $time): array
    {
        $fits = self::pattern($rhythm, $said);
        $day = $this->today();
        if ($said && $said->gt($day)) {
            $day = $said->copy();
        }

        while ($fits && $day->lte($this->lastDay())) {
            if ($fits($day) && $this->isAhead($day, $time)) {
                $date = $day->format('Y-m-d');

                return $rhythm['until'] !== null && $date > $rhythm['until'] ? [null, 'past'] : [$date, null];
            }
            $day->addDay();
        }

        return [null, 'no_date'];
    }

    /** Whether a day is one of the series, or null when what was said makes no series. */
    private static function pattern(array $rhythm, ?Carbon $said): ?\Closure
    {
        $onDay = fn (Carbon $day) => in_array($day->dayOfWeek, $rhythm['days'], true);

        return match ($rhythm['repeats']) {
            'daily' => fn (Carbon $day) => true,
            'weekly' => $onDay,
            // A series that has begun counts on from the week it began in.
            'every_n_weeks' => fn (Carbon $day) => $onDay($day) && (! $said || self::weeksBetween($said, $day) % $rhythm['every'] === 0),
            'monthly_weekday' => $rhythm['week'] === null ? null : fn (Carbon $day) => $onDay($day) && self::weekOfMonth($day) === $rhythm['week'],
            'monthly_date' => $said ? fn (Carbon $day) => $day->day === $said->day : null,
            'yearly' => $said ? fn (Carbon $day) => $day->format('m-d') === $said->format('m-d') : null,
            default => null,
        };
    }

    private static function weeksBetween(Carbon $from, Carbon $to): int
    {
        $sunday = fn (Carbon $day) => $day->copy()->startOfWeek(Carbon::SUNDAY);

        return intdiv((int) round($sunday($from)->diffInDays($sunday($to), true)), 7);
    }

    private static function weekOfMonth(Carbon $day): int
    {
        return intdiv($day->day - 1, 7) + 1;
    }

    /** Whether it has still to begin. With no time, the whole of today is ahead. */
    private function isAhead(Carbon $day, ?string $time): bool
    {
        return $day->format('Y-m-d').' '.($time ?? '23:59') > $this->now->format('Y-m-d H:i');
    }

    private function today(): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d', $this->now->format('Y-m-d'), 'UTC');
    }

    private function lastDay(): Carbon
    {
        return $this->today()->addMonths(self::MONTHS_AHEAD);
    }

    private static function date(?string $date): ?Carbon
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', (string) $date, $part) && checkdate((int) $part[2], (int) $part[3], (int) $part[1])
            ? Carbon::createFromFormat('!Y-m-d', (string) $date, 'UTC')
            : null;
    }
}
