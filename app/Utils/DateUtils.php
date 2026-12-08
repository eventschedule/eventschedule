<?php

namespace App\Utils;

use App\Support\LocalDate;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class DateUtils
{
    /**
     * Returns a valid month (1-12), defaulting to the current month when the
     * input is missing, non-numeric, or out of range.
     */
    public static function normalizeMonth($value): int
    {
        $month = is_numeric($value) ? (int) $value : 0;

        return ($month >= 1 && $month <= 12) ? $month : now()->month;
    }

    /**
     * Returns a sane year (1970-9999), defaulting to the current year when the
     * input is missing, non-numeric, or out of range.
     */
    public static function normalizeYear($value): int
    {
        $year = is_numeric($value) ? (int) $value : 0;

        return ($year >= 1970 && $year <= 9999) ? $year : now()->year;
    }

    /**
     * A short date in the language's own order, from an ICU skeleton: 'MMMEd' is "Sun, Nov 29" in
     * English and "יום א׳, 29 בנוב׳" in Hebrew (a fixed 'D, M j' put the month first in every
     * language), 'MMMd' the same without the day of the week, 'd' the day alone. $fallback is
     * the PHP format used where ICU cannot say it (LocalDate::icu()).
     */
    public static function short(CarbonInterface $day, string $skeleton, string $fallback, ?string $locale = null): string
    {
        $locale = $locale ?: app()->getLocale();

        return LocalDate::icu($day, $skeleton, $locale) ?? $day->copy()->locale($locale)->translatedFormat($fallback);
    }

    /**
     * A day in words, in the order the language itself puts them: "Friday, October 9" in
     * English, "vendredi 9 octobre" in French, "Freitag, 9. Oktober" in German. The year is
     * added when it is not this one.
     *
     * Carbon's translatedFormat('l, F j') translates the names and keeps ENGLISH order, which
     * reads wrong beside a list whose headings the browser writes (toLocaleDateString with
     * the same three parts). ICU knows the order; where it cannot say it
     * (LocalDate::icu()), this falls back to the translated English order.
     */
    public static function dayLabel(CarbonInterface $day, ?string $locale = null): string
    {
        $withYear = ! $day->isSameYear(Carbon::now($day->getTimezone()));

        return self::short($day, $withYear ? 'yMMMMEEEEd' : 'MMMMEEEEd', $withYear ? 'l, F j, Y' : 'l, F j', $locale);
    }
}
