<?php

namespace Tests\Unit;

use App\Models\Role;
use App\Services\Schedules\ScheduleCustomFields;
use Illuminate\Validation\Rule;
use Tests\TestCase;

/**
 * Pins a schedule's event custom fields, ahead of the move of Role's custom-field methods
 * (REFACTOR_PLAN.md P-B group F): the validation rules each type gets and the names its messages
 * use, which fields a filter or the public page may show, how option lists are read, and how
 * answers are reshaped and cleaned when the caller hands its own subset of fields.
 */
class ScheduleCustomFieldsCharacterizationTest extends TestCase
{
    private function role(array $fields = []): Role
    {
        return new Role(['event_custom_fields' => $fields]);
    }

    public function test_the_rules_each_type_gets(): void
    {
        $role = $this->role([
            'plain' => ['name' => 'Plain'],
            'text' => ['name' => 'Text', 'type' => 'string', 'required' => true],
            'long' => ['name' => 'Long', 'type' => 'multiline_string'],
            'pick' => ['name' => 'Pick', 'type' => 'multiselect', 'options' => 'a, b'],
            'open' => ['name' => 'Open', 'type' => 'multiselect'],
        ]);

        $this->assertEquals([
            'custom_field_values.plain' => ['nullable', 'string', 'max:5000'],
            'custom_field_values.text' => ['required', 'string', 'max:5000'],
            'custom_field_values.long' => ['nullable', 'string', 'max:5000'],
            'custom_field_values.pick.*' => ['string', Rule::in(['a', 'b'])],
            'custom_field_values.pick' => ['nullable', 'array'],
            'custom_field_values.open' => ['nullable', 'array'],
        ], (new ScheduleCustomFields($role))->getEventCustomFieldValidationRules());
    }

    public function test_a_subset_of_fields_is_all_the_rules_and_names_cover(): void
    {
        $role = $this->role(['stored' => ['name' => 'Stored', 'type' => 'date']]);
        $subset = ['asked' => ['name' => 'Asked', 'type' => 'switch']];

        $this->assertSame(['custom_field_values.asked' => ['nullable', 'in:0,1']], (new ScheduleCustomFields($role))->getEventCustomFieldValidationRules($subset));
        $this->assertSame(['custom_field_values.asked' => 'Asked'], (new ScheduleCustomFields($role))->getEventCustomFieldValidationAttributes($subset));
    }

    public function test_the_names_validation_messages_use(): void
    {
        app()->setLocale('en');
        $role = $this->role([
            'named' => ['name' => 'Ort', 'name_en' => 'Place'],
            'unnamed' => ['type' => 'string'],
        ]);

        // In the admin portal the English name follows the UI locale; on a guest form it follows
        // the translate toggle, which is off here.
        $this->assertSame(['custom_field_values.named' => 'Place', 'custom_field_values.unnamed' => 'unnamed'], (new ScheduleCustomFields($role))->getEventCustomFieldValidationAttributes());
        $this->assertSame(['custom_field_values.named' => 'Ort', 'custom_field_values.unnamed' => 'unnamed'], (new ScheduleCustomFields($role))->getEventCustomFieldValidationAttributes(null, true));

        $this->assertSame('fallback', (new ScheduleCustomFields($role))->customFieldLabel(['type' => 'string'], 'fallback'));
        $this->assertSame('', (new ScheduleCustomFields($role))->customFieldLabel(['type' => 'string']));
    }

    public function test_only_the_filterable_types_are_filters(): void
    {
        // Given options and the flag, so only the type can say no.
        $this->assertFalse(ScheduleCustomFields::isEventCustomFieldFilter(['type' => 'date', 'options' => 'a', 'filter' => true]));
        $this->assertFalse(ScheduleCustomFields::isEventCustomFieldFilter(['type' => 'switch', 'options' => 'a', 'filter' => true]));
        $this->assertFalse(ScheduleCustomFields::isEventCustomFieldFilter(['type' => 'multiline_string', 'options' => 'a', 'filter' => true]));
        $this->assertTrue(ScheduleCustomFields::isEventCustomFieldFilter(['type' => 'string', 'filter' => true]));
    }

    public function test_option_lists_and_public_answers(): void
    {
        $this->assertSame(['a', 'b'], ScheduleCustomFields::customFieldOptions(['options' => 'a, , b,']));
        $this->assertSame([], ScheduleCustomFields::customFieldOptions([]));

        $this->assertSame([], (new ScheduleCustomFields($this->role()))->filterPublicCustomFieldValues(null));
        $this->assertSame([], (new ScheduleCustomFields($this->role()))->filterPublicCustomFieldValues([]));
    }

    public function test_answers_are_reshaped_for_the_fields_the_caller_names(): void
    {
        $role = $this->role(['stored' => ['name' => 'Stored', 'type' => 'string']]);
        $subset = [
            'size' => ['type' => 'dropdown', 'options' => 'S, M'],
            'gear' => ['type' => 'multiselect', 'options' => 'x, y'],
        ];

        $this->assertSame(
            ['size' => '', 'gear' => ['y'], 'stored' => 'kept'],
            (new ScheduleCustomFields($role))->normalizeCustomFieldValues(['size' => ['S'], 'gear' => 'bogus, y', 'stored' => 'kept'], $subset)
        );
        $this->assertSame(['size' => 'S'], (new ScheduleCustomFields($role))->normalizeCustomFieldValues(['size' => 'S'], $subset));
    }

    public function test_answers_are_cleaned_for_the_fields_the_caller_names(): void
    {
        $role = $this->role(['stored' => ['name' => 'Stored', 'type' => 'string']]);
        $subset = [
            'size' => ['type' => 'dropdown', 'options' => 'S, M'],
            'gear' => ['type' => 'multiselect', 'options' => 'x, y'],
        ];

        $this->assertSame(['gear' => 'x, y'], (new ScheduleCustomFields($role))->sanitizeCustomFieldValues(['size' => 'L', 'gear' => [' x ', 'y '], 'stored' => 'dropped'], $subset));
        $this->assertSame(['gear' => null], (new ScheduleCustomFields($role))->sanitizeCustomFieldValues(['gear' => ['z']], $subset));
    }
}
