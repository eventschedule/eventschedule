<?php

namespace App\View\Schedules;

use App\Models\Role;
use App\Services\CustomFields\CustomFieldUtils;

/**
 * What the schedule form's Custom fields row starts from (Customize > Custom fields, drawn on a plan with
 * custom fields; resources/js/pages/role-edit/custom-fields.js): the fields it is drawn with, the
 * patterns its preset lists offer, and for a field added on the page the key and the number it takes,
 * the examples its note for the AI import is given and the words it is drawn with.
 */
final class CustomFieldsEditor
{
    public function __construct(private Role $role, private string $secondNameLabel) {}

    /**
     * The fields, in the owner's order.
     *
     * @return array<string, array<string, mixed>>
     */
    public function fields(): array
    {
        return $this->role->event_custom_fields ?? [];
    }

    /**
     * The patterns a field's preset list offers, by their name.
     *
     * @return array<string, string>
     */
    public function regexPresets(): array
    {
        return CustomFieldUtils::regexPresets();
    }

    /**
     * The island's `customFieldsSetup`. The *Raw words were printed into a new row's markup as they
     * are and the *Html ones escaped, as the page did; the four under `t` are said as text.
     *
     * @return array<string, mixed>
     */
    public function setup(): array
    {
        return [
            // A field added on the page is new_<n>, past every new_ key the schedule holds.
            'eventCustomFieldCounter' => max(array_map(function ($key) {
                return str_starts_with($key, 'new_') ? (int) substr($key, 4) + 1 : 0;
            }, array_keys($this->role->event_custom_fields ?? ['_' => 0]))),
            // The numbers ({custom_1} to {custom_10}) the stored fields hold, as numbers: a save
            // from the form stores them as the text it posted, and the page compares numbers.
            'usedEventFieldIndices' => array_values(array_filter(array_map(fn ($f) => (int) ($f['index'] ?? 0), $this->role->event_custom_fields ?? []))),
            'aiPromptExamples' => array_map(fn ($i) => __("messages.ai_prompt_example_$i"), range(1, 20)),
            'eventFieldRegexPresets' => $this->regexPresets(),
            'eventFieldFilterableTypes' => Role::FILTERABLE_CUSTOM_FIELD_TYPES,
            'customFieldSecondName' => $this->role->language_code !== 'en',
            't' => [
                'eg' => __('messages.eg'),
                'field_regex_matches' => __('messages.field_regex_matches'),
                'field_regex_does_not_match' => __('messages.field_regex_does_not_match'),
                'field_regex_invalid' => __('messages.field_regex_invalid'),
            ],
            'fieldNameRaw' => __('messages.field_name'),
            'fieldTypeRaw' => __('messages.field_type'),
            'typeStringRaw' => __('messages.type_string'),
            'typeMultilineStringRaw' => __('messages.type_multiline_string'),
            'typeSwitchRaw' => __('messages.type_switch'),
            'typeDateRaw' => __('messages.type_date'),
            'typeDropdownRaw' => __('messages.type_dropdown'),
            'typeMultiselectRaw' => __('messages.type_multiselect'),
            'secondNameLabelHtml' => e($this->secondNameLabel),
            'autoTranslatedPlaceholderRaw' => __('messages.auto_translated_placeholder'),
            'fieldOptionsRaw' => __('messages.field_options'),
            'optionsPlaceholderRaw' => __('messages.options_placeholder'),
            'fieldRegexRaw' => __('messages.field_regex'),
            'fieldRegexPresetRaw' => __('messages.field_regex_preset'),
            'fieldRegexPlaceholderRaw' => __('messages.field_regex_placeholder'),
            'fieldRegexHelpRaw' => __('messages.field_regex_help'),
            'fieldRegexTestRaw' => __('messages.field_regex_test'),
            'fieldRegexHintRaw' => __('messages.field_regex_hint'),
            'fieldRegexHintPlaceholderRaw' => __('messages.field_regex_hint_placeholder'),
            'aiPromptCustomFieldRaw' => __('messages.ai_prompt_custom_field'),
            'aiPromptCustomFieldHelpRaw' => __('messages.ai_prompt_custom_field_help'),
            'fieldRequiredRaw' => __('messages.field_required'),
            'fieldPrivateHelpRaw' => __('messages.field_private_help'),
            'fieldPrivateRaw' => __('messages.field_private'),
            'fieldShowOnRequestHelpRaw' => __('messages.field_show_on_request_help'),
            'fieldShowOnRequestRaw' => __('messages.field_show_on_request'),
            'fieldShowOnEventHelpHtml' => e(__('messages.field_show_on_event_help')),
            'fieldShowOnEventHtml' => e(__('messages.field_show_on_event')),
            'fieldShowAsFilterHtml' => e(__('messages.field_show_as_filter')),
            'moreOptionsRaw' => __('messages.more_options'),
            'removeRaw' => __('messages.remove'),
            'fieldShowAsFilterHelpHtml' => e(__('messages.field_show_as_filter_help')),
            'fieldShowOnEventSwitchNoteHtml' => e(__('messages.field_show_on_event_switch_note')),
            'fieldRequestAnswerPublicNoteHtml' => e(__('messages.field_request_answer_public_note')),
            'fieldFilterPrivateNoteHtml' => e(__('messages.field_filter_private_note')),
        ];
    }
}
