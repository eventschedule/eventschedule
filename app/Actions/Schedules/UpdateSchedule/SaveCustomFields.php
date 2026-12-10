<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Services\Ai\Translator;
use App\Services\CustomFields\CustomFieldUtils;
use App\Services\Schedules\ScheduleCustomFields;
use App\Services\Translation\TranslationGlossary;

/** A step of UpdateSchedule: the event custom fields a Pro schedule asks of its events, with their translations. */
final class SaveCustomFields
{
    /** @return list<array{0: string, 1: mixed}> the notices to flash, in order */
    public function handle(UpdateScheduleInput $input, Role $role, array $storedCustomFields): array
    {
        $notices = [];

        // Handle event custom fields (Pro feature)
        if ($input->customFields !== null && $role->isPro()) {
            $existingCustomFields = $role->event_custom_fields ?? [];
            // A field new to this save never takes a key some event still holds an answer under:
            // CustomFieldUtils::withUnusedKeys() says how that happens and what it would print.
            // "New" is against what was SAVED ($storedCustomFields): the fill() above has put the
            // posted list on the model, so $existingCustomFields is the post itself by now.
            $submittedFields = CustomFieldUtils::withUnusedKeys($role, $input->customFields, $storedCustomFields);
            $eventCustomFields = [];
            $fieldsNeedingTranslation = [];

            // Collect indices already used by existing (persisted) fields
            $usedIndices = [];
            foreach ($submittedFields as $fieldKey => $fieldData) {
                if (! empty($fieldData['name'])) {
                    if (isset($existingCustomFields[$fieldKey]['index'])) {
                        $usedIndices[] = $existingCustomFields[$fieldKey]['index'];
                    }
                }
            }

            foreach ($submittedFields as $fieldKey => $fieldData) {
                // Skip fields without a name
                if (empty($fieldData['name'])) {
                    continue;
                }

                // Preserve existing index or assign next available (1-10)
                $fieldIndex = $existingCustomFields[$fieldKey]['index'] ?? null;
                if (! $fieldIndex) {
                    // Try client-submitted index
                    if (! empty($fieldData['index'])) {
                        $submittedIndex = (int) $fieldData['index'];
                        if ($submittedIndex >= 1 && $submittedIndex <= 10 && ! in_array($submittedIndex, $usedIndices)) {
                            $fieldIndex = $submittedIndex;
                            $usedIndices[] = $submittedIndex;
                        }
                    }
                    // Fall back to next available
                    if (! $fieldIndex) {
                        for ($i = 1; $i <= 10; $i++) {
                            if (! in_array($i, $usedIndices)) {
                                $fieldIndex = $i;
                                $usedIndices[] = $i;
                                break;
                            }
                        }
                    }
                }

                $fieldType = $fieldData['type'] ?? 'string';
                // A pattern only makes sense on free text; the other types are already constrained
                // by their own widget, so drop a stale pattern when the type is switched.
                $acceptsRegex = in_array($fieldType, ['string', 'multiline_string'], true);

                $eventCustomFields[$fieldKey] = [
                    'name' => $fieldData['name'],
                    'type' => $fieldType,
                    'required' => ! empty($fieldData['required']),
                    'private' => ! empty($fieldData['private']),
                    // Missing means an older row that predates the checkbox, which has always been
                    // shown on the request form - the editor posts a paired hidden 0 for new rows.
                    'show_on_request' => (bool) ($fieldData['show_on_request'] ?? true),
                    'show_on_event' => ! empty($fieldData['show_on_event']),
                    // "Show as filter". Missing falls back to the type's default (every dropdown and
                    // multiselect was a filter before the flag existed); the editor posts a paired
                    // hidden 0. Stored false for types that cannot filter, whatever was posted.
                    'filter' => in_array($fieldType, Role::FILTERABLE_CUSTOM_FIELD_TYPES, true)
                        && (bool) ($fieldData['filter'] ?? ScheduleCustomFields::customFieldFilterDefault($fieldType)),
                    'regex' => $acceptsRegex ? trim($fieldData['regex'] ?? '') : '',
                    'regex_hint' => $acceptsRegex ? trim($fieldData['regex_hint'] ?? '') : '',
                    'options' => implode(',', array_map('trim', explode(',', $fieldData['options'] ?? ''))),
                    'ai_prompt' => $fieldData['ai_prompt'] ?? '',
                    'index' => $fieldIndex,
                ];

                // Preserve options_en if dropdown options haven't changed. Against the stored
                // field: read from the post, it was never there to preserve, and every save of
                // the schedule dropped the options' translations until the next translation run.
                $existingField = $storedCustomFields[$fieldKey] ?? null;
                if ($existingField && ! empty($existingField['options_en'])
                    && implode(',', array_map('trim', explode(',', $existingField['options'] ?? ''))) === $eventCustomFields[$fieldKey]['options']) {
                    $eventCustomFields[$fieldKey]['options_en'] = $existingField['options_en'];
                }

                // Handle name_en - preserve manually entered value or check if translation needed
                if (! empty($fieldData['name_en'])) {
                    // User provided a manual English name
                    $eventCustomFields[$fieldKey]['name_en'] = $fieldData['name_en'];
                } elseif ($role->offersTranslation()) {
                    // Check if name changed or name_en is missing
                    $existingField = $existingCustomFields[$fieldKey] ?? null;
                    $existingName = $existingField['name'] ?? null;
                    $existingNameEn = $existingField['name_en'] ?? null;

                    if ($existingNameEn && $existingName === $fieldData['name']) {
                        // Name unchanged, keep existing translation
                        $eventCustomFields[$fieldKey]['name_en'] = $existingNameEn;
                    } else {
                        // Name changed or no translation exists - mark for translation
                        $fieldsNeedingTranslation[$fieldKey] = $fieldData['name'];
                    }
                }
            }

            // Batch translate field names that need translation
            if (! empty($fieldsNeedingTranslation)) {
                $translations = [];
                try {
                    $translations = Translator::translateCustomFieldNames(
                        array_values($fieldsNeedingTranslation),
                        $role->language_code,
                        $role->translation_language_code,
                        TranslationGlossary::relevant(TranslationGlossary::forRole($role), array_values($fieldsNeedingTranslation))
                    );

                    foreach ($fieldsNeedingTranslation as $fieldKey => $fieldName) {
                        if (isset($translations[$fieldName])) {
                            $eventCustomFields[$fieldKey]['name_en'] = $translations[$fieldName];
                        }
                    }
                } catch (\Exception $e) {
                    \Log::error('Failed to translate custom field names: '.$e->getMessage());
                    // Continue without translations if API fails
                }

                // Warn user if translation failed
                if (empty($translations)) {
                    $notices[] = ['warning', __('messages.translation_failed_warning')];
                }
            }

            // De-duplicate indices as a safety net
            $eventCustomFields = self::withDistinctIndices($eventCustomFields);

            $role->event_custom_fields = ! empty($eventCustomFields) ? $eventCustomFields : null;
        }

        return $notices;
    }

    /**
     * The fields with no index held twice: a field whose index an earlier one holds takes the first
     * free one from 1 to 10 (handle()'s safety net).
     */
    private static function withDistinctIndices(array $eventCustomFields): array
    {
        $usedIndices = [];
        foreach ($eventCustomFields as $fieldKey => $fieldData) {
            $index = $fieldData['index'] ?? null;
            if ($index && ! in_array($index, $usedIndices)) {
                $usedIndices[] = $index;
            } elseif ($index) {
                for ($i = 1; $i <= 10; $i++) {
                    if (! in_array($i, $usedIndices)) {
                        $eventCustomFields[$fieldKey]['index'] = $i;
                        $usedIndices[] = $i;
                        break;
                    }
                }
            }
        }

        return $eventCustomFields;
    }
}
