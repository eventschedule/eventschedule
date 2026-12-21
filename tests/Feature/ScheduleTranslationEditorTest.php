<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\View\Schedules\MergeVenueEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form's translation switch, its glossary and Merge venue start from: two island keys,
 * `translationSetup` (App\View\Schedules\TranslationEditor, read by resources/js/pages/role-edit/translation.js)
 * and `mergeVenueSetup` (App\View\Schedules\MergeVenueEditor, read by role-edit/merge-venue.js), each read by its
 * module and by nothing else. What the page draws from TranslationEditor is held by ScheduleTranslationFormTest,
 * and the scripts are driven in a browser by ScheduleTranslationJourneyTest and ScheduleMergeVenueJourneyTest.
 */
class ScheduleTranslationEditorTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function setupOn(string $html, string $key): array
    {
        $this->assertSame(1, preg_match('/^\s*'.$key.': (\{.*\}),$/m', $html, $m), 'one island key '.$key);

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    /** The module reads what the island gives, and all of it. */
    private function readsAll(array $setup, string $module): void
    {
        $source = file_get_contents(resource_path('js/pages/role-edit/'.$module));
        preg_match_all('/\bsetup\.(?:t\.)?([A-Za-z_]+)/', $source, $read);
        $given = array_merge(array_keys(array_diff_key($setup, ['t' => 1])), array_keys($setup['t'] ?? []));
        $this->assertEqualsCanonicalizing($given, array_values(array_unique(array_diff($read[1], ['t']))), $module);
    }

    private function unclaimedVenue(User $owner, string $name): Role
    {
        $role = $this->createRole($owner, 'venue', ['name' => $name]);
        $role->forceFill(['email_verified_at' => null])->saveQuietly();

        return $role->fresh();
    }

    public function test_the_island_gives_the_two_modules_what_they_read(): void
    {
        $owner = $this->createOwner();
        $this->createRole($owner, 'venue', ['name' => 'New Hall']);
        $source = $this->unclaimedVenue($owner, 'Old Hall');
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $source->subdomain]))->assertOk()->getContent();

        $translation = $this->setupOn($html, 'translationSetup');
        $this->assertSame(['t' => ['translation_disable_warning_u' => __('messages.translation_disable_warning'), 'glossary_says_retranslate_u' => __('messages.glossary_says_retranslate')]], $translation);
        $this->readsAll($translation, 'translation.js');

        $merge = $this->setupOn($html, 'mergeVenueSetup');
        $this->assertTrue($merge['mergeVenueOn']);
        $this->assertSame(route('role.merge_preview', ['subdomain' => $source->subdomain]).'?target_subdomain=', $merge['mergePreviewUrl']);
        $this->assertSame(['please_select' => __('messages.please_select'), 'an_error_occurred' => __('messages.an_error_occurred'), 'confirm_merge_venue' => __('messages.confirm_merge_venue'), 'merge_overlap_warning' => __('messages.merge_overlap_warning')], $merge['t']);
        $this->readsAll($merge, 'merge-venue.js');

        // The entry no longer reads them off the island, and the page no longer prints them there.
        $entry = file_get_contents(resource_path('js/pages/role-edit.js'));
        foreach (['translation_disable_warning_u', 'glossary_says_retranslate_u', 'please_select', 'confirm_merge_venue', 'merge_overlap_warning', 'mergeVenueOn', 'mergePreviewUrl', 'an_error_occurred'] as $key) {
            $this->assertDoesNotMatchRegularExpression('/\b'.$key.'\b/', $entry, $key);
        }
        foreach (['translation_disable_warning_u', 'glossary_says_retranslate_u', 'confirm_merge_venue', 'merge_overlap_warning', 'mergeVenueOn', 'mergePreviewUrl'] as $key) {
            $this->assertSame(1, substr_count($html, $key.'"') + substr_count($html, $key.':'), $key.' is printed once, inside its setup');
        }
    }

    public function test_merge_venue_is_on_only_for_a_venue_nobody_claimed_with_somewhere_to_go(): void
    {
        $owner = $this->createOwner();
        $claimed = $this->createRole($owner, 'venue', ['name' => 'New Hall']);
        $source = $this->unclaimedVenue($owner, 'Old Hall');
        $somewhere = collect([$claimed]);

        $this->assertTrue((new MergeVenueEditor($source, $somewhere))->on());
        $this->assertFalse((new MergeVenueEditor($source, collect()))->on(), 'nowhere to go');
        $this->assertFalse((new MergeVenueEditor($source, null))->on(), 'a page with no candidates');
        $this->assertFalse((new MergeVenueEditor($claimed, $somewhere))->on(), 'claimed');
        $talent = $this->createRole($owner, 'talent');
        $talent->forceFill(['email_verified_at' => null])->saveQuietly();
        $this->assertFalse((new MergeVenueEditor($talent->fresh(), $somewhere))->on(), 'not a venue');
        $this->assertSame(['mergeVenueOn' => false], (new MergeVenueEditor($claimed, $somewhere))->setup(), 'off: nothing else');

        // On a claimed venue's page the module is told it is off, and the section is not drawn.
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $claimed->subdomain]))->assertOk()->getContent();
        $this->assertSame(['mergeVenueOn' => false], $this->setupOn($html, 'mergeVenueSetup'));
        $this->assertStringNotContainsString('id="merge-venue-button"', $html);
    }
}
