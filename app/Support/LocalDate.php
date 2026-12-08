<?php

namespace App\Support;

use Carbon\Carbon;
use DateTimeInterface;

/**
 * A date written the way the reader's language writes it: "terça-feira, 17 de novembro de 2026",
 * "Dienstag, 17. November 2026", "Tuesday, November 17, 2026".
 *
 * translatedFormat('l, F j, Y') translates the words but keeps English's order, so every other
 * language got "terça-feira, novembro 17, 2026". The order comes from ICU (ext-intl, which the
 * app requires) for the locale in force, in the date's own timezone. English is still written
 * by translatedFormat(), so its output is exactly what it was.
 *
 * Reached as a Carbon macro: $date->localDate() (AppServiceProvider::registerMacros()).
 */
class LocalDate
{
    /** @var array<string, int>|null the locales this server's ICU holds, as keys */
    private static ?array $icuLocales = null;

    public static function format(DateTimeInterface $date, bool $withYear = true, bool $withWeekday = true, bool $shortMonth = false, ?string $locale = null): string
    {
        $locale = $locale ?: app()->getLocale();

        $english = ($withWeekday ? 'l, ' : '').($shortMonth ? 'M' : 'F').' j'.($withYear ? ', Y' : '');

        $skeleton = ($withYear ? 'y' : '').($shortMonth ? 'MMM' : 'MMMM').($withWeekday ? 'EEEE' : '').'d';

        return ($locale === 'en' ? null : self::icu($date, $skeleton, $locale))
            ?? Carbon::instance($date)->locale($locale)->translatedFormat($english);
    }

    /**
     * The date in the language's own words and order, from an ICU skeleton, or null where ICU cannot
     * say it: no intl, or an ICU built without that language. Alpine's, which our Docker image is
     * built on, carries English alone unless icu-data-full is added, and answers every other language
     * in English without a word, so a German page said "Tue, Dec 8" (issue #145).
     */
    public static function icu(DateTimeInterface $date, string $skeleton, string $locale): ?string
    {
        if (! class_exists(\IntlDatePatternGenerator::class) || ! self::icuSpeaks($locale)) {
            return null;
        }

        $locale = str_replace('-', '_', $locale);

        try {
            $pattern = (new \IntlDatePatternGenerator($locale))->getBestPattern($skeleton);
            $text = $pattern ? (new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $date->getTimezone(), null, $pattern))->format($date) : false;
        } catch (\Throwable $e) {
            // A locale or a zone ICU does not know.
            return null;
        }

        return is_string($text) && $text !== '' ? $text : null;
    }

    /** Whether this server's ICU holds the language: the formatter itself never says. */
    private static function icuSpeaks(string $locale): bool
    {
        self::$icuLocales ??= array_flip(\ResourceBundle::getLocales('') ?: []);

        return isset(self::$icuLocales[strtok($locale, '-_')]);
    }
}
