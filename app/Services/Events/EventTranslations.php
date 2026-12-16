<?php

namespace App\Services\Events;

use App\Models\Event;

/**
 * An event's languages: the one its text is written in, the one it is translated into (the `_en`
 * columns), and the translations a person corrected by hand, which nothing but that person writes
 * (the saving hook asks holdHandTranslations() and keepsHandTranslation()). The readers that touch the
 * model's raw attributes stay on it (translationOverrides(), stampHandTranslations(), textInLanguage(),
 * readIn(), languageCreator()). Moved verbatim from App\Models\Event (REFACTOR_PLAN.md P-B). The
 * model keeps one-line delegates for getLanguageCode() and getTranslationLanguageCode(), an event's
 * two languages, which some thirty files read; the other methods' callers build this class with the
 * event (`new EventTranslations($event)`).
 */
final class EventTranslations
{
    public function __construct(private Event $event) {}

    public function getLanguageCode()
    {
        if ($this->event->languageCodeCache !== null) {
            return $this->event->languageCodeCache;
        }

        if ($this->event->venue && $this->event->venue->language_code) {
            return $this->event->languageCodeCache = $this->event->venue->language_code;
        }

        foreach ($this->event->roles as $role) {
            if ($role->isTalent() && $role->language_code) {
                return $this->event->languageCodeCache = $role->language_code;
            }
        }

        return $this->event->languageCodeCache = $this->event->languageCreator()?->language_code ?: 'en';
    }

    /**
     * The TARGET language this event's content is translated INTO (stored in the `_en` columns),
     * mirroring getLanguageCode()'s source resolution: the venue drives it when set, otherwise the
     * first talent role, otherwise the schedule that created it (languageCreator()). Defaults to
     * 'en', which reproduces the original English-only behavior.
     *
     * A venue or talent has a say only when it translates (translatesItself()): one whose target is
     * its own language has no translation to offer, and deciding the target for it parked every
     * event a translating schedule put there as already in the target language. An import makes a
     * placeholder venue and talent for each new place and act, English to English, so a curator
     * set to translate into Turkish had none of its events translated (2026-12-16).
     */
    public function getTranslationLanguageCode()
    {
        if ($this->event->translationLanguageCodeCache !== null) {
            return $this->event->translationLanguageCodeCache;
        }

        if ($this->event->venue && self::translatesItself($this->event->venue)) {
            return $this->event->translationLanguageCodeCache = $this->event->venue->translation_language_code;
        }

        foreach ($this->event->roles as $role) {
            if ($role->isTalent() && self::translatesItself($role)) {
                return $this->event->translationLanguageCodeCache = $role->translation_language_code;
            }
        }

        // The schedule that wrote it, as getLanguageCode() falls back to it.
        return $this->event->translationLanguageCodeCache = $this->event->languageCreator()?->translation_language_code ?: 'en';
    }

    /**
     * Whether a schedule translates its content: it names a target that is not its own language.
     * One with no language of its own (null) and a target counts, as before.
     */
    private static function translatesItself($role): bool
    {
        $target = $role->translation_language_code;

        return $target && $target !== $role->language_code;
    }

    /**
     * Whether a save's untranslated text is translated a minute or so later (TranslateEventSoon)
     * rather than on the next fifteen-minute run: a provider key is set and the queue is a real one.
     */
    public static function translatesSoon(): bool
    {
        return (config('services.google.gemini_key') || config('services.openai.api_key'))
            && config('queue.default') !== 'sync';
    }

    /**
     * Whether a person corrected this field's translation by hand. app:translate never writes such
     * a field, a change of the original keeps it (marked by translationIsStale()), and anything
     * that refreshes translations in bulk must skip it too.
     */
    public function translationIsManual(string $field): bool
    {
        return isset($this->event->translationOverrides()[$field]);
    }

    /**
     * A correction made against an original that has changed since: kept and still shown, and the
     * event form says the original changed so its owner can look again.
     */
    public function translationIsStale(string $field): bool
    {
        $entry = $this->event->translationOverrides()[$field] ?? null;

        // Not stamped yet: made in this save, and stamped from the original as it is written.
        if (! $entry || ($entry['source'] ?? null) === null) {
            return false;
        }

        return ! hash_equals($entry['source'], self::translationSourceHash($this->event->{$field}));
    }

    /**
     * Corrections written in a language the event no longer translates into (it moved to a venue,
     * or onto a schedule, with another target) are forgotten and their fields given back to
     * app:translate. Called by SaveEvent once the event's schedules are settled. A
     * query-builder write, so no saving hook re-derives anything from a half-loaded model.
     */
    public function dropCorrectionsInAnotherLanguage(): void
    {
        $overrides = $this->event->translationOverrides();
        if (! $overrides) {
            return;
        }

        $this->event->unsetRelation('roles');
        $this->event->unsetRelation('venue');
        $this->event->languageCodeCache = null;
        $this->event->translationLanguageCodeCache = null;
        $target = $this->getTranslationLanguageCode();

        $update = [];
        $stamped = false;
        foreach ($overrides as $field => $entry) {
            if ($entry['lang'] === null) {
                // A new event's correction, saved before it had schedules: it is in this language.
                $overrides[$field]['lang'] = $target;
                $stamped = true;
            } elseif ($entry['lang'] !== $target) {
                unset($overrides[$field]);
                $update[$field.'_en'] = null;
                if ($field === 'description') {
                    $update['description_html_en'] = null;
                }
            }
        }

        if (! $update && ! $stamped) {
            return;
        }

        $update['translation_overrides'] = $overrides ? json_encode($overrides) : null;
        if (count($update) > 1) {
            $update['translation_attempts'] = 0;
        }
        Event::query()->whereKey($this->event->getKey())->update($update);
        $this->event->forceFill(array_merge($update, ['translation_overrides' => $overrides ?: null]));
        $this->event->syncOriginal();
    }

    /** What a correction is dated against: the original, with line endings and edges evened out. */
    public static function translationSourceHash(?string $text): string
    {
        return sha1(trim(str_replace(["\r\n", "\r"], "\n", (string) $text)));
    }

    /**
     * Record that $field's translation is a person's. $basis is the hash of the original it was
     * made against when that is not the original being saved (a copy of an event carries its
     * source's); null stamps the original as this save writes it.
     */
    public function markTranslationManual(string $field, ?string $basis = null, ?string $lang = null): void
    {
        $overrides = $this->event->translationOverrides();
        $overrides[$field] = [
            'source' => $basis !== null && preg_match('/^[0-9a-f]{40}$/', $basis) ? $basis : null,
            'at' => now()->toIso8601String(),
            // Stamped once the save has settled the event's schedules, which decide its target
            // (dropCorrectionsInAnotherLanguage()), when not given.
            'lang' => $lang,
        ];
        $this->event->translation_overrides = $overrides;
    }

    /** "Keep mine": the correction still fits the changed original, so it is dated against it now. */
    public function keepTranslationOverride(string $field): void
    {
        $overrides = $this->event->translationOverrides();
        if (! isset($overrides[$field])) {
            return;
        }
        $overrides[$field]['source'] = null;
        $this->event->translation_overrides = $overrides;
    }

    /** Forget that $field was corrected, leaving its translation as it is. */
    public function forgetTranslationOverride(string $field): void
    {
        $overrides = $this->event->translationOverrides();
        unset($overrides[$field]);
        $this->event->translation_overrides = $overrides ?: null;
    }

    /** Back to the automatic translation: the correction goes and app:translate takes the field up again. */
    public function useAutomaticTranslation(string $field): void
    {
        $this->forgetTranslationOverride($field);
        $this->event->{$field.'_en'} = null;
        if ($field === 'description') {
            $this->event->description_html_en = null;
        }
        $this->event->translation_attempts = 0;
    }

    /**
     * Saving hook: a corrected translation that something other than the correction itself wrote
     * to (an import or a feed filling name_en on an event it updates) is put back as it was.
     */
    public function holdHandTranslations(): void
    {
        if (! $this->event->exists || ! $this->event->isDirty(array_map(fn ($field) => $field.'_en', Event::HAND_TRANSLATABLE_FIELDS))) {
            return;
        }

        $overrides = $this->event->translationOverrides();
        $before = $this->event->getOriginal('translation_overrides');
        $before = is_array($before) ? $before : [];

        foreach ($overrides as $field => $entry) {
            // The entry changed in this save: this IS the correction (or Keep), so it stands.
            if (! isset($before[$field]) || ($before[$field]['at'] ?? null) !== $entry['at'] || ($before[$field]['source'] ?? null) !== $entry['source']) {
                continue;
            }
            if ($this->event->isDirty($field.'_en')) {
                $this->event->{$field.'_en'} = $this->event->getOriginal($field.'_en');
            }
        }
    }

    /**
     * Saving hook, when $field's original changed: whether its translation stays. A correction
     * does, and is marked as made against an older original; with the original emptied there is
     * nothing left to translate, and the correction goes with it.
     */
    public function keepsHandTranslation(string $field): bool
    {
        if (! $this->translationIsManual($field)) {
            return false;
        }

        if (trim((string) $this->event->{$field}) === '') {
            $this->forgetTranslationOverride($field);

            return false;
        }

        return true;
    }
}
