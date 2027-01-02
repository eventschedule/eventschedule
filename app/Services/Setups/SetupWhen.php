<?php

namespace App\Services\Setups;

use Carbon\CarbonImmutable;

/**
 * Whether words say when something is: a time, a date, or the name of a day in one of the app's
 * languages. Only to tell that an answer with no event in it cannot be right, so that the model is
 * asked once more; nothing is ever read out of the words here. A word too many costs one question.
 */
final class SetupWhen
{
    public static function isSaid(string $words): bool
    {
        $words = SetupText::fold(SetupText::plain($words));

        return preg_match('/(?<!\d)(?:[01]?\d|2[0-3])\s?(?:[:.h]\s?[0-5]\d(?!\d)|h\b|uhr\b|[ap]\.?\s?m\b|o\'?\s?clock)/u', $words) === 1
            || preg_match('/(?<!\d)[0-3]?\d\s?[.\/\-]\s?[01]?\d(?!\d)/u', $words) === 1
            || self::names($words);
    }

    private static function names(string $words): bool
    {
        [$days, $months] = [[], []];
        foreach (array_keys(config('app.supported_languages')) as $language) {
            $day = CarbonImmutable::create(2027, 1, 3)->locale(str_replace('-', '_', $language));
            foreach (range(0, 6) as $at) {
                $days[] = self::stem($day->addDays($at)->dayName);
            }
            foreach (range(0, 11) as $at) {
                $months[] = self::stem($day->addMonths($at)->monthName);
            }
        }
        // In Hebrew and Arabic "on" and "the" are written onto the day.
        $start = '(?<![\p{L}\p{N}])(?:[בוהל]{1,2}|و?ال)?';
        $month = '(?:'.implode('|', array_unique($months)).')\p{L}*';

        return preg_match("/$start(?:".implode('|', array_unique($days)).')/u', $words) === 1
            || preg_match("/(?<!\\d)[0-3]?\\d(?:\\.|st|nd|rd|th)?\\s(?:de\\s|of\\s)?$start$month|$start$month\\s[0-3]?\\d(?!\\d)/u", $words) === 1;
    }

    /** As much of a name as its endings leave alone: "on Wednesdays", "в среду", "teisipäeviti". */
    private static function stem(string $name): string
    {
        $name = SetupText::fold((string) preg_replace(['/^יום\s/u', '/^ال/u', '/-.*$/u'], '', $name));

        return preg_quote(mb_substr($name, 0, mb_strlen($name) > 4 ? min(5, mb_strlen($name) - 1) : 4), '/');
    }
}
