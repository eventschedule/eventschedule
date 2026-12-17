<?php

namespace Tests\Feature;

use App\Models\Role;
use App\View\Schedules\ImportListsEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form's lists of other schedules and of places to import from start from: one
 * island key, `importSetup`, from App\View\Schedules\ImportListsEditor, read by
 * resources/js/pages/role-edit/import-lists.js and by nothing else. The lists themselves are driven
 * in a browser by tests/Browser/ScheduleImportListsJourneyTest.
 */
class ScheduleImportListsEditorTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_the_island_gives_the_lists_what_they_read(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'curator');
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();

        $this->assertSame(1, preg_match('/^\s*importSetup: (\{.*\}),$/m', $html, $m), 'one island key for the lists');
        $setup = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($setup['roleExists']);
        $this->assertSame(route('role.test_import', ['subdomain' => $role->subdomain]), $setup['testImportUrl']);
        $this->assertSame(route('role.search-subdomains'), $setup['searchSubdomainsUrl']);
        $this->assertSame($role->subdomain, $setup['currentSubdomain']);
        $this->assertSame(csrf_token(), $setup['csrfToken']);
        $this->assertSame(e(__('messages.search_schedules_autocomplete')), $setup['searchSchedulesAutocompleteHtml']);
        $this->assertSame(__('messages.please_enter_urls_or_cities'), $setup['t']['please_enter_urls_or_cities_u']);

        // The module reads what the island gives, and all of it.
        $module = file_get_contents(resource_path('js/pages/role-edit/import-lists.js'));
        preg_match_all('/\bsetup\.(?:t\.)?([A-Za-z_]+)/', $module, $read);
        $given = array_merge(array_keys(array_diff_key($setup, ['t' => 1])), array_keys($setup['t']));
        $this->assertEqualsCanonicalizing($given, array_values(array_unique(array_diff($read[1], ['t']))));

        // The entry no longer reads them off the island, and the page no longer prints them there.
        $entry = file_get_contents(resource_path('js/pages/role-edit.js'));
        foreach (['testImportUrl', 'searchSubdomainsUrl', 'currentSubdomain', 'importTestResultsHtml', 'placeholderCityHtml', 'please_enter_urls_or_cities_u'] as $key) {
            $this->assertStringNotContainsString($key, $entry);
            $this->assertSame(1, substr_count($html, $key), $key.' is printed once, inside importSetup');
        }
    }

    public function test_a_schedule_not_saved_yet_has_no_test_address(): void
    {
        $setup = (new ImportListsEditor(new Role))->setup();

        $this->assertFalse($setup['roleExists']);
        $this->assertNull($setup['testImportUrl']);
        $this->assertSame('', $setup['currentSubdomain']);
    }
}
