<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Utils\MoneyUtils;
use App\View\Schedules\GalleryEditor;
use App\View\Schedules\SummariesEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form's one-line summaries are made of: one island key, `summariesSetup`, from
 * App\View\Schedules\SummariesEditor, read by resources/js/pages/role-edit/summaries.js and by nothing
 * else. The lines themselves are read in a browser by tests/Browser/ScheduleSummariesJourneyTest.
 */
class ScheduleSummariesEditorTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function words(Role $role, ?User $viewer): array
    {
        return (new SummariesEditor($role, $viewer, new GalleryEditor($role, $viewer)))->setup()['words'];
    }

    public function test_the_island_gives_the_lines_what_they_read(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $role->forceFill(['sponsor_logos' => json_encode([['name' => 'Oak Bank'], ['name' => 'Pine Radio']])])->save();
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/^\s*summariesSetup: (\{.*\}),$/m', $html, $m), 'one island key for the summaries');
        $setup = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(__('messages.default_categories_summary', ['count' => '__N__']), $setup['defaultCategoriesSummary']);
        $this->assertSame(2, $setup['storedSponsorCount']);
        $this->assertSame(MoneyUtils::displayRules(), $setup['words']['money']);
        $this->assertSame(__('messages.summary_week_starts', ['day' => ':day']), $setup['words']['week_starts']);

        // The module reads what the island gives, and all of it.
        $module = file_get_contents(resource_path('js/pages/role-edit/summaries.js'));
        preg_match_all('/\bconfig\.([A-Za-z_]+)/', $module, $read);
        $this->assertEqualsCanonicalizing(array_keys($setup), array_values(array_unique($read[1])));
        // (radioLabel() has a `words` of its own, an element: `words.textContent` is not one of these.)
        preg_match_all('/\bwords\.([a-z_0-9]+)\b/', $module, $read);
        $this->assertEqualsCanonicalizing(array_keys($setup['words']), array_values(array_unique($read[1])));

        // The entry no longer reads them off the island, and the page no longer prints them there.
        $entry = file_get_contents(resource_path('js/pages/role-edit.js'));
        $this->assertSame(1, substr_count($entry, 'summariesSetup'));
        foreach (['summaryWords', 'defaultCategoriesSummary', 'storedSponsorCount', 'kit.summary('] as $gone) {
            $this->assertStringNotContainsString($gone, $entry);
        }
    }

    /** A calendar is "connected" where the schedule syncs; its direction is told to whoever has no radios to read. */
    public function test_a_saved_direction_is_told_to_whoever_cannot_choose_it(): void
    {
        $owner = $this->createOwner();
        $member = User::factory()->create();
        $role = $this->createRole($owner, 'venue');
        $role->forceFill(['sync_direction' => 'to', 'microsoft_sync_direction' => 'both'])->save();
        $said = fn (?User $viewer) => array_values(array_intersect_key($this->words($role->fresh(), $viewer), array_flip(['google_direction', 'microsoft_direction', 'google_connected', 'microsoft_connected'])));

        $this->assertSame(['to', 'both', true, true], $said($member));
        $this->assertSame(['', '', true, true], $said($owner), 'the owner is offered to connect the account');
        $owner->forceFill(['google_token' => 'x'])->save();
        $this->assertSame(['to', '', true, true], $said($owner->fresh()));
        $role->forceFill(['sync_direction' => null, 'microsoft_sync_direction' => null])->save();
        $this->assertSame(['', '', false, false], $said($member));
    }

    /** Mail that failed within a day is the thing to say, and an older failure is not. */
    public function test_failing_mail_is_said_for_a_day(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $this->assertSame('', $this->words($role, $owner)['email_failing']);
        $role->forceFill(['email_settings_failed_at' => now()->subHours(23)])->save();
        $this->assertSame(__('messages.email_settings_failed_warning_title'), $this->words($role->fresh(), $owner)['email_failing']);
        $role->forceFill(['email_settings_failed_at' => now()->subHours(25)])->save();
        $this->assertSame('', $this->words($role->fresh(), $owner)['email_failing']);
    }
}
