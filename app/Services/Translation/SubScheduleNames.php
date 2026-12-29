<?php

namespace App\Services\Translation;

use App\Models\Role;
use App\Services\Ai\Translator;

/** The names of sub-schedules in the second language their schedule offers. */
final class SubScheduleNames
{
    /**
     * Asked in one call. A name the translator has no answer for is not in the answer, and none is
     * asked about where the schedule offers no second language.
     *
     * @param  list<string>  $names
     * @return array<string, string> by name
     */
    public function translate(Role $role, array $names): array
    {
        if (! $names || ! $role->language_code || $role->language_code === $role->translation_language_code) {
            return [];
        }

        try {
            return Translator::translateGroupNames(
                $names,
                $role->language_code,
                $role->translation_language_code,
                TranslationGlossary::relevant(TranslationGlossary::forRole($role), $names)
            );
        } catch (\Exception $e) {
            // A sub-schedule is saved without its second name rather than not at all.
            \Log::error('Failed to translate group names: '.$e->getMessage());

            return [];
        }
    }
}
