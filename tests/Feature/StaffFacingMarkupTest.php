<?php

namespace Tests\Feature;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Text one person wrote, shown to the people who run a schedule.
 *
 * The schedule's settings page (role/edit) is opened by every editor and the owner, and three
 * things on it took a value a team member had saved and treated it as script:
 *
 *   - `custom_domain` was printed inside an Alpine x-data expression. Alpine evaluates that
 *     attribute, the `url` rule accepts an address with a quote in its path, and the model's
 *     trimming is skipped when the address does not parse. The value rides in a data attribute
 *     now, and an address that does not parse to a plain host is refused;
 *   - `background`, `background_colors`, `font_family` and `language_code` were echoed into
 *     single-quoted strings in the page's script. Blade's escaping leaves a backslash alone, so a
 *     value could end the string. They are written with @json from a bare variable;
 *   - the Test Import dialog inserted the import's console text, scraped names and addresses
 *     included, as HTML.
 *
 * And the seating box-office report wrote a buyer's name, email and note to CSV without the
 * guard the other exports use.
 */
class StaffFacingMarkupTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_a_custom_domain_that_is_not_a_plain_host_is_refused(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');

        $this->actingAs($owner)->from(route('role.edit', ['subdomain' => $role->subdomain]))->put(route('role.update', ['subdomain' => $role->subdomain]), [
            'name' => $role->name, 'email' => $role->email, 'timezone' => $role->timezone, 'new_subdomain' => $role->subdomain,
            'custom_domain' => "https://tickets.example.org:99999/it's", 'custom_domain_mode' => 'redirect',
        ])->assertSessionHasErrors('custom_domain');

        $this->assertNull($role->fresh()->custom_domain);
    }

    public function test_the_settings_page_does_not_write_saved_values_into_script(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        Role::where('id', $role->id)->update(['font_family' => 'x\\', 'custom_domain' => "https://a.example.org/it's"]);

        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();

        // Written as JSON from a bare variable (double quotes, every backslash doubled), never
        // inside a single-quoted string that Blade's escaping cannot close safely. The form's
        // script is a module since F2a (docs/REFACTOR_PLAN.md): the page's data island prints the
        // values, and the script reads them from there.
        $module = file_get_contents(resource_path('js/pages/role-edit.js')).file_get_contents(resource_path('js/pages/role-edit/style.js'));
        $keys = ['background' => 'background', 'background_colors' => 'backgroundColors', 'font_family' => 'fontFamily'];
        foreach ($keys as $id => $key) {
            $this->assertStringContainsString("esSetVal(document.getElementById('".$id."'), setup.".$key.');', $module, $id);
            $this->assertMatchesRegularExpression('/^\s*styleSetup: \{.*"'.$key.'":"/m', $html, $id);
        }
        $this->assertStringContainsString("esSetVal(document.getElementById('language_code'), RoleEditConfig.scriptLanguageCode);", $module);
        $this->assertStringContainsString('get scriptLanguageCode() { return "', $html);
        foreach ([...array_keys($keys), 'language_code'] as $id) {
            $this->assertStringNotContainsString("esSetVal(document.getElementById('".$id."'), '", $html.$module, $id);
        }
        $this->assertStringContainsString('var storedBgColors = setup.backgroundColors;', $module);
        $this->assertStringNotContainsString("var storedBgColors = '", $html.$module);
        // The custom domain editor is plain script now: its tag carries no expression at all, and
        // the saved address reaches the page as escaped text and attribute values only.
        $this->assertSame(1, preg_match('/<div[^>]*id="subdomain-edit"[^>]*>/', $html, $tag));
        $this->assertStringNotContainsString('x-data', $tag[0]);
        $this->assertStringNotContainsString("a.example.org/it's", $html, 'the saved address is escaped wherever it is printed');
        $this->assertStringContainsString('a.example.org/it&#039;s', $html, 'fixture: the address is on the page');
    }

    public function test_the_import_dialog_and_the_seating_report_escape_what_they_are_given(): void
    {
        // The import dialog is drawn by the form's import lists module (F2b step 8, docs/REFACTOR_PLAN.md).
        $page = file_get_contents(resource_path('views/role/edit.blade.php')).file_get_contents(resource_path('js/pages/role-edit/import-lists.js'));
        $this->assertStringNotContainsString('whitespace-pre-wrap">${output}</pre>', $page);
        $this->assertStringContainsString('${escapeHtml(output)}', $page);

        $report = file_get_contents(app_path('Http/Controllers/BoxOfficeController.php'));
        $this->assertStringContainsString("CsvUtils::sanitizeCell(\$row['name'])", $report);
        $this->assertStringContainsString("CsvUtils::sanitizeCell(\$row['note'])", $report);
    }
}
