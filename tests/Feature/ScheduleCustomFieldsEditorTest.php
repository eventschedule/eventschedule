<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Services\CustomFields\CustomFieldUtils;
use App\View\Schedules\CustomFieldsEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form's Custom fields row starts from: one island key, `customFieldsSetup`, from
 * App\View\Schedules\CustomFieldsEditor, read by resources/js/pages/role-edit/custom-fields.js and by
 * nothing else. The row itself is driven in a browser by tests/Browser/ScheduleCustomFieldsJourneyTest.
 */
class ScheduleCustomFieldsEditorTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function setupOf(string $html): array
    {
        $this->assertSame(1, preg_match('/^\s*customFieldsSetup: (\{.*\}),$/m', $html, $m), 'one island key for the row');

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_the_island_gives_the_row_what_it_reads(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', [
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'),
            'event_custom_fields' => [
                'gear' => ['name' => 'Gear', 'type' => 'string', 'index' => 3],
                'new_7' => ['name' => 'Older', 'type' => 'switch'],
                'new_2' => ['name' => 'Size', 'type' => 'dropdown', 'options' => 'S,M', 'index' => 1],
            ],
        ]);
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        $setup = $this->setupOf($html);

        // A field added on the page is past every new_ key; the numbers in use are the stored ones.
        $this->assertSame(8, $setup['eventCustomFieldCounter']);
        $this->assertSame([3, 1], $setup['usedEventFieldIndices']);
        $this->assertSame(array_map(fn ($i) => __("messages.ai_prompt_example_$i"), range(1, 20)), $setup['aiPromptExamples']);
        $this->assertSame(CustomFieldUtils::regexPresets(), $setup['eventFieldRegexPresets']);
        $this->assertSame(Role::FILTERABLE_CUSTOM_FIELD_TYPES, $setup['eventFieldFilterableTypes']);
        $this->assertFalse($setup['customFieldSecondName']);
        $this->assertSame(__('messages.eg'), $setup['t']['eg']);
        $this->assertSame(__('messages.field_regex_invalid'), $setup['t']['field_regex_invalid']);
        $this->assertSame(__('messages.field_name'), $setup['fieldNameRaw']);
        $this->assertSame(e(__('messages.field_show_as_filter_help')), $setup['fieldShowAsFilterHelpHtml']);
        $this->assertSame(e(__('messages.name').' ('.$role->translationLanguageName().')'), $setup['secondNameLabelHtml']);

        // The module reads what the island gives, and all of it.
        $module = file_get_contents(resource_path('js/pages/role-edit/custom-fields.js'));
        preg_match_all('/\bsetup\.(?:t\.)?([A-Za-z_]+)/', $module, $read);
        $given = array_merge(array_keys(array_diff_key($setup, ['t' => 1])), array_keys($setup['t']));
        $this->assertEqualsCanonicalizing($given, array_values(array_unique(array_diff($read[1], ['t']))));

        // The entry no longer reads them off the island, and the page no longer prints them there.
        $entry = file_get_contents(resource_path('js/pages/role-edit.js'));
        foreach (['eventCustomFieldCounter', 'usedEventFieldIndices', 'aiPromptExamples', 'eventFieldRegexPresets', 'fieldRegexHintPlaceholderRaw', 'fieldFilterPrivateNoteHtml', 'customFieldSecondName', 'field_regex_does_not_match'] as $key) {
            $this->assertStringNotContainsString($key, $entry);
            $this->assertSame(1, substr_count($html, $key), $key.' is printed once, inside customFieldsSetup');
        }
        // Words nothing reads any more are not printed.
        foreach (['get nameHtml()', 'get colorHtml()', 'get secondNameLabelHtml()'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }
    }

    public function test_a_schedule_with_no_fields_numbers_from_the_start(): void
    {
        $setup = (new CustomFieldsEditor(new Role(['language_code' => 'es']), 'Name (English)'))->setup();

        $this->assertSame(0, $setup['eventCustomFieldCounter']);
        $this->assertSame([], $setup['usedEventFieldIndices']);
        $this->assertTrue($setup['customFieldSecondName']);
        $this->assertSame('Name (English)', $setup['secondNameLabelHtml']);
    }

    public function test_a_schedule_with_no_fields_is_given_the_first_key_and_no_numbers(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        $setup = $this->setupOf($html);

        $this->assertSame(0, $setup['eventCustomFieldCounter']);
        $this->assertSame([], $setup['usedEventFieldIndices']);
    }
}
