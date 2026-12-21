<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Services\Media\GalleryUtils;
use App\View\Schedules\GalleryEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form's photo gallery starts from: one island key, `gallerySetup`
 * (App\View\Schedules\GalleryEditor, read by resources/js/pages/role-edit/gallery.js and by nothing else),
 * worked out once a page, so the draft token the editor uploads under is the one the page was drawn with. What
 * the page draws and hands the editor is held by ScheduleGalleryFormTest, and the editor is driven in a browser
 * by ScheduleGalleryJourneyTest.
 */
class ScheduleGalleryEditorTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function setupOn(string $html): array
    {
        $this->assertSame(1, preg_match('/^\s*gallerySetup: (\{.*\}),$/m', $html, $m), 'one island key gallerySetup');

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_the_island_gives_the_module_what_it_reads(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();

        $setup = $this->setupOn($html);
        $this->assertSame(['galleryOn', 'uploadUrl', 'draftToken', 'csrf', 'max', 'maxBytes', 'initialImages', 'knownIds', 't'], array_keys($setup));
        $this->assertTrue($setup['galleryOn']);
        $this->assertSame(['gallery_unsaved_schedule' => __('messages.gallery_unsaved_schedule'), 'gallery_finishing' => __('messages.gallery_finishing')], $setup['t']);

        // The module reads what the island gives, and all of it.
        $source = file_get_contents(resource_path('js/pages/role-edit/gallery.js'));
        preg_match_all('/\bsetup\.(?:t\.)?([A-Za-z_]+)/', $source, $read);
        $given = array_merge(array_keys(array_diff_key($setup, ['t' => 1])), array_keys($setup['t']));
        $this->assertEqualsCanonicalizing($given, array_values(array_unique(array_diff($read[1], ['t']))));

        // The entry no longer reads them off the island, and the island no longer prints them on their own.
        $entry = file_get_contents(resource_path('js/pages/role-edit.js'));
        $this->assertDoesNotMatchRegularExpression('/RoleEditConfig\.(galleryOn|uploadUrl|draftToken|csrf|max|maxBytes|initialImages|knownIds|t\.gallery_unsaved_schedule|t\.gallery_finishing)\b/', $entry);
        $island = substr($html, strpos($html, 'window.RoleEditConfig = {'));
        $island = substr($island, 0, strpos($island, '</script>'));
        $this->assertDoesNotMatchRegularExpression('/^\s*(get )?(galleryOn|uploadUrl|draftToken|csrf|max|maxBytes|initialImages|knownIds|gallery_unsaved_schedule|gallery_finishing)\b/m', $island);
    }

    public function test_it_is_worked_out_once(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $editor = new GalleryEditor($role, $owner);

        $this->assertSame($editor->state()['token'], $editor->setup()['draftToken'], 'one draft token a page');
        $this->assertSame('edit', $editor->mode());
        $this->assertTrue($editor->on());
        $this->assertSame(GalleryUtils::maxImages(), $editor->setup()['max']);

        // A schedule that is not saved starts no editor.
        $this->assertSame(['galleryOn' => false], (new GalleryEditor(new Role, $owner))->setup());
    }

    public function test_a_free_plan_with_no_photos_starts_no_editor(): void
    {
        $owner = $this->createOwner();
        $free = $this->createFreeRole($owner, 'venue');
        $editor = new GalleryEditor($free->fresh(), $owner);

        $this->assertSame('locked', $editor->mode());
        $this->assertSame(['galleryOn' => false], $editor->setup());
    }
}
