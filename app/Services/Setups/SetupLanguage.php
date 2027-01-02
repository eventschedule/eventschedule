<?php

namespace App\Services\Setups;

/**
 * The language a request is answered in: the page it leads to, its mails and the schedule. A script
 * that belongs to one of the app's languages decides it, because a person who wrote in Hebrew on an
 * English browser wants Hebrew back. Otherwise it is the browser's, where the app has it, or English.
 */
final class SetupLanguage
{
    private const SCRIPTS = ['he' => '/\p{Hebrew}/u', 'ar' => '/\p{Arabic}/u', 'ru' => '/\p{Cyrillic}/u'];

    public static function of(string $words, ?string $browser): string
    {
        $letters = (int) preg_match_all('/\p{L}/u', $words);

        foreach (self::SCRIPTS as $language => $pattern) {
            // A few Hebrew words in an English text are a name.
            if ($letters > 0 && preg_match_all($pattern, $words) > $letters / 2) {
                return $language;
            }
        }

        $browser = str_replace('_', '-', (string) $browser);
        $short = strtolower(strtok($browser, '-') ?: '');

        return match (true) {
            is_valid_language_code($browser) => $browser,
            is_valid_language_code($short) => $short,
            default => 'en',
        };
    }
}
