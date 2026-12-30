<?php

namespace App\Services\Translation;

use App\Models\Role;
use App\Services\Ai\Translator;
use Illuminate\Support\Facades\Cache;

/**
 * The questions an event asks its buyers (its own, and each ticket type's) as they are stored: the
 * options tidied, a name in the schedule's second language beside each name, and no index used
 * twice. A name that was translated before and has not changed keeps its translation; the rest are
 * asked of the translator together, once a list.
 */
final class CustomFieldNames
{
    private const AHEAD_MINUTES = 5;

    /**
     * @param  mixed  $questions  key => question, as posted
     * @param  array<int|string, mixed>  $stored  the same list as it is stored
     */
    public static function complete(mixed $questions, array $stored, ?Role $schedule): mixed
    {
        if (empty($questions)) {
            return $questions;
        }

        foreach ($questions as $key => $question) {
            if (isset($question['options'])) {
                $questions[$key]['options'] = implode(',', array_map('trim', explode(',', $question['options'])));
            }
        }

        if ($schedule && $schedule->offersTranslation()) {
            [$known, $unknown] = self::names($questions, $stored);
            $translated = $unknown ? self::translate($unknown, $schedule, keep: false) : [];

            foreach ($unknown as $key => $name) {
                if (isset($translated[$name])) {
                    $known[$key] = $translated[$name];
                }
            }
            foreach ($known as $key => $name) {
                $questions[$key]['name_en'] = $name;
            }
        }

        return self::withIndicesOfTheirOwn($questions);
    }

    /**
     * Ask the translator now for what complete() will need of it, for a save that must not wait for
     * an answer once it has begun to write: the answer, none included, is what complete() is given
     * for the same list in this process for the next minutes.
     *
     * @param  array<int|string, mixed>  $stored
     */
    public static function askAhead(mixed $questions, array $stored, ?Role $schedule): void
    {
        if (empty($questions) || ! $schedule || ! $schedule->offersTranslation()) {
            return;
        }

        [, $unknown] = self::names($questions, $stored);
        if ($unknown) {
            self::translate($unknown, $schedule, keep: true);
        }
    }

    /**
     * The names translated before, and those to translate. One typed by hand is in neither.
     *
     * @param  array<int|string, mixed>  $stored
     * @return array{0: array<int|string, string>, 1: array<int|string, string>}
     */
    private static function names(iterable $questions, array $stored): array
    {
        $known = $unknown = [];

        foreach ($questions as $key => $question) {
            if (empty($question['name']) || ! empty($question['name_en'])) {
                continue;
            }

            $before = $stored[$key] ?? null;
            if (! empty($before['name_en']) && ($before['name'] ?? null) === $question['name']) {
                $known[$key] = $before['name_en'];
            } else {
                $unknown[$key] = $question['name'];
            }
        }

        return [$known, $unknown];
    }

    /**
     * @param  array<int|string, string>  $names
     * @return array<string, string>
     */
    private static function translate(array $names, Role $schedule, bool $keep): array
    {
        try {
            $names = array_values($names);
            $asked = [$names, $schedule->language_code, $schedule->translation_language_code, TranslationGlossary::relevant(TranslationGlossary::forRole($schedule), $names)];
            $key = 'custom_field_names_'.hash('sha256', (string) json_encode($asked));
            $ahead = Cache::store('array');

            if (! $keep && is_array($answer = $ahead->get($key))) {
                return $answer;
            }

            $answer = Translator::translateCustomFieldNames(...$asked);
            if ($keep) {
                $ahead->put($key, $answer, now()->addMinutes(self::AHEAD_MINUTES));
            }

            return $answer;
        } catch (\Exception $e) {
            \Log::error('Failed to translate custom field names: '.$e->getMessage());

            return [];
        }
    }

    private static function withIndicesOfTheirOwn(mixed $questions): mixed
    {
        $used = [];

        foreach ($questions as $key => $question) {
            $index = $question['index'] ?? null;
            if (! $index) {
                continue;
            }
            if (in_array($index, $used)) {
                $free = array_values(array_diff(range(1, 10), $used))[0] ?? null;
                if ($free === null) {
                    continue;
                }
                $questions[$key]['index'] = $index = $free;
            }
            $used[] = $index;
        }

        return $questions;
    }
}
