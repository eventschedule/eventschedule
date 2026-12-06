<?php

namespace App\Services\Schedules;

use App\Models\Role;
use App\Services\CustomFields\CustomFieldUtils;
use Illuminate\Validation\Rule;

/**
 * A schedule's event custom fields: their definitions, which are private, which a guest may filter
 * the calendar by or read on the event page, which the request forms ask, their option lists and
 * labels, and how answers are reshaped, cleaned and validated. FILTERABLE_CUSTOM_FIELD_TYPES stays on
 * the model, which the schedule form and SaveCustomFields read. Moved verbatim from App\Models\Role
 * (REFACTOR_PLAN.md P-B); callers build it with the schedule, or call its statics.
 */
final class ScheduleCustomFields
{
    public function __construct(private Role $role) {}

    /**
     * Get event custom fields definition
     */
    public function getEventCustomFields(): array
    {
        return $this->role->event_custom_fields ?? [];
    }

    public function isEventCustomFieldPrivate(string $fieldKey): bool
    {
        $field = $this->getEventCustomFields()[$fieldKey] ?? null;
        if (! $field) {
            return true;
        }

        return ! empty($field['private']);
    }

    /**
     * The types that are a filter unless the owner says otherwise - every public dropdown and
     * multiselect was one before the flag existed, so an absent flag keeps them that way.
     */
    public static function customFieldFilterDefault(string $type): bool
    {
        return in_array($type, ['dropdown', 'multiselect'], true);
    }

    /**
     * Whether a field is offered as a filter on the schedule's calendar ("Show as filter").
     * A private field never is: its values do not reach the guest at all.
     */
    public static function isEventCustomFieldFilter(array $field): bool
    {
        $type = $field['type'] ?? 'string';

        if (! empty($field['private']) || ! in_array($type, Role::FILTERABLE_CUSTOM_FIELD_TYPES, true)) {
            return false;
        }

        if ($type !== 'string' && empty(self::customFieldOptions($field))) {
            return false;
        }

        return (bool) ($field['filter'] ?? self::customFieldFilterDefault($type));
    }

    /**
     * Whether a field's answer is printed on the public event page ("On event page").
     *
     * Off unless the owner ticked it, and an absent flag is off: until 2026-10 no page printed an
     * answer, and a request form's answers are somebody else's words, so nothing a schedule
     * already holds is published by this flag arriving. A private field never is.
     */
    public static function isEventCustomFieldOnEventPage(array $field): bool
    {
        return empty($field['private']) && ! empty($field['show_on_event']);
    }

    public function filterPublicCustomFieldValues(?array $values): array
    {
        if (empty($values)) {
            return [];
        }

        return array_filter(
            $values,
            fn ($key) => ! $this->isEventCustomFieldPrivate((string) $key),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * The subset of custom fields shown on the public event request forms.
     *
     * The flag is missing on every field defined before it existed, and the AI import request page
     * has always shown all of them, so an absent value means "shown" - the checkbox is an opt-out.
     */
    public function getRequestFormCustomFields(): array
    {
        return array_filter(
            $this->getEventCustomFields(),
            fn ($field) => $field['show_on_request'] ?? true
        );
    }

    /**
     * The allowed values of a dropdown/multiselect field, trimmed and without blanks.
     */
    public static function customFieldOptions(array $field): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $field['options'] ?? ''))));
    }

    /**
     * The label to show for a custom field. The two contexts pick English by different signals and
     * the caller has to say which it is - do not merge them.
     *
     * Guest surfaces follow the translate toggle, like Group::translatedName(). The AP keys off the
     * admin's UI locale, deliberately NOT the toggle: `session('translate')` is set on guest pages
     * and survives for the rest of the session, so an owner who viewed their own translated guest
     * page would otherwise see English labels back in the admin portal.
     */
    public function customFieldLabel(array $field, ?string $fallback = null, bool $forGuest = false): string
    {
        $nameEn = $field['name_en'] ?? '';
        $wantsEnglish = $forGuest ? showing_translation($this->role) : app()->getLocale() === 'en';

        if ($nameEn !== '' && $wantsEnglish) {
            return $nameEn;
        }

        return $field['name'] ?? ($fallback ?? '');
    }

    /**
     * Reshape submitted answers into what the validation rules expect. Run this BEFORE validating.
     *
     * Two request forms disagree with the rules on their own:
     * - the AI import page posts a multiselect as one comma-joined string, while the Blade forms
     *   post an array, and the rule below is `array`;
     * - AI parsing can prefill a dropdown with a value that is not on the list. Vue renders such a
     *   select blank while keeping the value, so Rule::in would reject a field the guest sees as
     *   empty. Clearing it here lets the guest fix (or ignore) a field they can actually see.
     */
    public function normalizeCustomFieldValues($values, ?array $fields = null): array
    {
        $values = (array) $values;

        foreach ($fields ?? $this->getEventCustomFields() as $fieldKey => $field) {
            if (! array_key_exists($fieldKey, $values)) {
                continue;
            }

            $type = $field['type'] ?? '';
            if (! in_array($type, ['dropdown', 'multiselect'], true)) {
                continue;
            }

            $options = self::customFieldOptions($field);
            $value = $values[$fieldKey];

            if ($type === 'dropdown') {
                if (is_array($value) || (! in_array((string) $value, $options, true) && (string) $value !== '')) {
                    $values[$fieldKey] = '';
                }

                continue;
            }

            $selected = is_array($value) ? $value : explode(',', (string) $value);
            $selected = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $selected);

            $values[$fieldKey] = array_values(array_filter(
                $selected,
                fn ($v) => is_string($v) && $v !== '' && in_array($v, $options, true)
            ));
        }

        return $values;
    }

    /**
     * Drop empty answers and any dropdown/multiselect value that is not an allowed option, and
     * collapse a multiselect to the comma-joined string the column stores.
     *
     * Every write path shares this: SaveEvent, the booking-request form and the
     * structured guest submission, which each reach the events table by a different route.
     */
    public function sanitizeCustomFieldValues($values, ?array $fields = null): array
    {
        $values = array_filter(
            (array) $values,
            fn ($value) => $value !== null && $value !== ''
        );

        // Passing an explicit subset means "only these fields", so keys outside it are dropped -
        // otherwise a crafted post could set a field the form deliberately does not show. Callers
        // that pass null (the admin save path) keep the historic pass-through behaviour.
        if ($fields !== null) {
            $values = array_intersect_key($values, $fields);
        }

        foreach ($fields ?? $this->getEventCustomFields() as $fieldKey => $field) {
            $type = $field['type'] ?? '';

            if ($type === 'dropdown' && isset($values[$fieldKey])) {
                if (! in_array($values[$fieldKey], self::customFieldOptions($field), true)) {
                    unset($values[$fieldKey]);
                }
            } elseif ($type === 'multiselect' && isset($values[$fieldKey])) {
                $options = self::customFieldOptions($field);
                $selected = is_array($values[$fieldKey])
                    ? array_map('trim', $values[$fieldKey])
                    : array_map('trim', explode(',', $values[$fieldKey]));
                $valid = array_filter($selected, fn ($v) => in_array($v, $options, true));
                $values[$fieldKey] = ! empty($valid) ? implode(', ', $valid) : null;
            }
        }

        return $values;
    }

    /**
     * @param  array|null  $fields  Restrict the rules to a subset (e.g. the request-form fields).
     */
    public function getEventCustomFieldValidationRules(?array $fields = null): array
    {
        $rules = [];
        foreach ($fields ?? $this->getEventCustomFields() as $fieldKey => $field) {
            $type = $field['type'] ?? 'string';
            $required = ! empty($field['required']);
            $key = "custom_field_values.{$fieldKey}";
            $fieldRules = [$required ? 'required' : 'nullable'];

            if (in_array($type, ['string', 'multiline_string'], true)) {
                $fieldRules[] = 'string';
                $fieldRules[] = 'max:5000';

                // Optional schedule-authored format check. An uncompilable pattern yields null and
                // is skipped here; RoleUpdateRequest rejects one before it can be saved.
                $pattern = CustomFieldUtils::compilePattern($field['regex'] ?? null);
                if ($pattern) {
                    $fieldRules[] = 'regex:'.$pattern;
                }
            } elseif ($type === 'switch') {
                $fieldRules[] = 'in:0,1';
            } elseif ($type === 'date') {
                $fieldRules[] = 'date';
            } elseif ($type === 'dropdown') {
                $options = self::customFieldOptions($field);
                if (! empty($options)) {
                    $fieldRules[] = Rule::in($options);
                }
            } elseif ($type === 'multiselect') {
                $fieldRules[] = 'array';
                $options = self::customFieldOptions($field);
                if (! empty($options)) {
                    $rules["{$key}.*"] = ['string', Rule::in($options)];
                }
            }

            $rules[$key] = $fieldRules;
        }

        return $rules;
    }

    /**
     * Names used in validation messages. Called from both the AP form requests (via
     * ValidatesEventCustomFields) and the public request forms, so the label rule follows the
     * caller - see customFieldLabel().
     *
     * @param  array|null  $fields  Restrict the attributes to the same subset as the rules.
     */
    public function getEventCustomFieldValidationAttributes(?array $fields = null, bool $forGuest = false): array
    {
        $attrs = [];
        foreach ($fields ?? $this->getEventCustomFields() as $fieldKey => $field) {
            $attrs["custom_field_values.{$fieldKey}"] = $this->customFieldLabel($field, $fieldKey, $forGuest);
        }

        return $attrs;
    }
}
