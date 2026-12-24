<?php

namespace Tests\Feature;

use App\Models\Role;
use App\View\Schedules\StyleEditor;
use App\View\Schedules\StylePicturesEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the Style tab's own script starts from: `styleSetup` (App\View\Schedules\StyleEditor) and `stylePicturesSetup`
 * (StylePicturesEditor) in the island, each read by its own module under resources/js/pages/role-edit/ and by nothing
 * else. What the page tells the script is held by ScheduleStyleFormTest, and what the script does is held in a
 * browser by ScheduleStyleJourneyTest.
 */
class ScheduleStyleEditorTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function source(string $module): string
    {
        return file_get_contents(resource_path('js/pages/'.$module.'.js'));
    }

    public static function islands(): array
    {
        return [
            'the look' => ['styleSetup', 'style', ['fonts', 'background', 'backgroundColors', 'fontFamily']],
            'the pictures' => ['stylePicturesSetup', 'style-pictures', ['t']],
        ];
    }

    #[DataProvider('islands')]
    public function test_the_island_gives_each_module_what_it_reads(string $key, string $module, array $reads): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['background' => 'gradient', 'background_colors' => '#112233, #445566', 'font_family' => 'Lora']);
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        $island = substr($html, strpos($html, 'window.RoleEditConfig = {'));
        $island = substr($island, 0, strpos($island, '</script>'));

        $this->assertSame(1, preg_match('/^\s*'.$key.': (\{.*\}),$/m', $island, $m), 'one island key '.$key);
        $setup = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($reads, array_keys($setup));
        if ($key === 'styleSetup') {
            $this->assertSame(['gradient', '#112233, #445566', 'Lora'], [$setup['background'], $setup['backgroundColors'], $setup['fontFamily']]);
            $this->assertSame(json_decode(file_get_contents(storage_path('fonts.json')), true), $setup['fonts']);
        } else {
            $this->assertSame((new StylePicturesEditor)->setup(), $setup);
            preg_match_all('/\bsetup\.t\.([a-z_]+)/', $this->source('role-edit/'.$module), $words);
            $this->assertEqualsCanonicalizing(array_keys($setup['t']), array_values(array_unique($words[1])));
            foreach ($setup['t'] as $word => $says) {
                $this->assertSame(__('messages.'.preg_replace('/_u$/', '', $word)), $says);
            }
        }

        // The module reads what the island gives, and all of it; the entry and the island no longer carry it loose.
        preg_match_all('/\bsetup\.([A-Za-z]+)/', $this->source('role-edit/'.$module), $read);
        $this->assertEqualsCanonicalizing($reads, array_values(array_unique($read[1])));
        $loose = '(allFonts|scriptBackground(Colors)?|scriptFontFamily|headerImageKeywords|(t\.)?((image_size_warning|image_not_square|background_too_narrow|background_portrait|are_you_sure)_u|failed_to_delete_image))';
        $this->assertDoesNotMatchRegularExpression('/RoleEditConfig\.'.$loose.'\b/', $this->source('role-edit'));
        $this->assertDoesNotMatchRegularExpression('/^\s*(get )?'.$loose.'\b/m', $island);
    }

    public function test_a_schedule_not_saved_yet_has_the_look_it_starts_with(): void
    {
        $setup = (new StyleEditor(new Role(['type' => 'venue', 'font_family' => 'Roboto']), []))->setup();

        $this->assertSame(['fonts' => [], 'background' => '', 'backgroundColors' => '', 'fontFamily' => 'Roboto'], $setup);
    }

    /** What the owner's picture walls and the two AI dialogs call by name is put on window by the script. */
    public function test_what_others_call_by_name_is_on_window(): void
    {
        $entry = $this->source('role-edit');
        preg_match_all('/window\.(clear\w+)\(/', file_get_contents(resource_path('js/components/StylePictureWall.vue')), $wall);
        $this->assertSame(['clearHeaderFileInput', 'clearRoleFileInput'], $wall[1]);
        foreach ($wall[1] as $name) {
            $this->assertStringContainsString("window.{$name} = {$name};", $entry);
        }

        $this->assertMatchesRegularExpression('/if \(RoleEditConfig\.ai\) \{\s*initAiStyle\(\);\s*initAiDetails\(\);\s*\}/', $entry);
        preg_match_all('/window\.(\w+) = function/', $this->source('role-edit/ai-style').$this->source('role-edit/ai-details'), $given);
        preg_match_all('/(?:successCallback|extraDataCallback|checkValuesCallback)="(\w+)"/', file_get_contents(resource_path('views/role/edit.blade.php')), $asked);
        $this->assertCount(6, $asked[1]);
        $this->assertEqualsCanonicalizing($asked[1], $given[1]);
    }
}
