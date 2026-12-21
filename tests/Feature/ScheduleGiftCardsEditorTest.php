<?php

namespace Tests\Feature;

use App\Models\Role;
use App\View\Schedules\GiftCardsEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form's Gift cards row starts from: one island key, `giftCardsSetup`
 * (App\View\Schedules\GiftCardsEditor, read by resources/js/pages/role-edit/gift-cards.js and by nothing else).
 * What the page draws for the row is held by ScheduleGiftCardsFormTest, and the script is driven in a browser
 * by ScheduleGiftCardsJourneyTest.
 */
class ScheduleGiftCardsEditorTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function setupOn(string $html): array
    {
        $this->assertSame(1, preg_match('/^\s*giftCardsSetup: (\{.*\}),$/m', $html, $m), 'one island key giftCardsSetup');

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    /** The island of the page, from its first key to its end. */
    private function island(string $html): string
    {
        $island = substr($html, strpos($html, 'window.RoleEditConfig = {'));

        return substr($island, 0, strpos($island, '</script>'));
    }

    public function test_the_island_gives_the_module_what_it_reads(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();

        $setup = $this->setupOn($html);
        $this->assertSame(['giftCardsOn' => true, 't' => ['copied' => __('messages.copied')]], $setup);
        $this->assertSame($setup, (new GiftCardsEditor($role))->setup());

        // The module reads what the island gives, and all of it.
        $source = file_get_contents(resource_path('js/pages/role-edit/gift-cards.js'));
        preg_match_all('/\bsetup\.(?:t\.)?([A-Za-z_]+)/', $source, $read);
        $this->assertEqualsCanonicalizing(['giftCardsOn', 'copied'], array_values(array_unique(array_diff($read[1], ['t']))));

        // The entry no longer reads them off the island, and the island no longer prints them on their own.
        $entry = file_get_contents(resource_path('js/pages/role-edit.js'));
        $this->assertDoesNotMatchRegularExpression('/RoleEditConfig\.(roleExists|t\.copied)\b/', $entry);
        $this->assertDoesNotMatchRegularExpression('/^\s*(roleExists|copied):/m', $this->island($html));
    }

    public function test_a_new_schedule_leaves_it_off(): void
    {
        // The form is drawn for a saved schedule only (a new one is role/create), so this is the class alone.
        $this->assertFalse((new GiftCardsEditor(new Role))->setup()['giftCardsOn']);
    }
}
