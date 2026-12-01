<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Services\Schedules\ScheduleCategories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins a schedule's event categories, ahead of the move of Role's category methods
 * (REFACTOR_PLAN.md P-B group C): the system list when none is stored (translated, sorted), a
 * stored list (legacy and malformed entries skipped, the translation-target name preferred, a
 * blank name falling back to the system one, sorted ignoring case), a category's colour and name,
 * and the next custom id (never reusing one an event of this schedule still holds).
 */
class ScheduleCategoriesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function key(string $english): string
    {
        return str_replace(' ', '_', str_replace(' & ', '_&_', strtolower($english)));
    }

    public function test_the_system_list_when_none_is_stored(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['event_categories' => null]);
        $defaults = config('app.event_categories');

        foreach ([null, 'es'] as $locale) {
            $expected = [];
            foreach ($defaults as $id => $english) {
                $name = $locale ? __('messages.'.$this->key($english), [], $locale) : __('messages.'.$this->key($english));
                $expected[] = ['id' => $id, 'name' => $name, 'is_custom' => false, 'color' => null, 'name_en' => null];
            }
            usort($expected, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
            $this->assertSame($expected, (new ScheduleCategories($role))->getEventCategories($locale), (string) $locale);
        }
        $this->assertNotSame((new ScheduleCategories($role))->getEventCategories(), (new ScheduleCategories($role))->getEventCategories('es'));
    }

    public function test_a_stored_list(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['event_categories' => [
            'not an entry',
            ['name' => 'No id'],
            ['id' => 3, 'name' => 'Old', 'disabled' => true],
            ['id' => '101', 'name' => 'banana', 'name_en' => 'Banana EN', 'color' => '#ff0000'],
            ['id' => 100, 'name' => 'Apple'],
            ['id' => 99, 'name' => 'cherry'],
            ['id' => 4, 'name' => ''],
            ['id' => 120, 'name' => ''],
            ['id' => 5, 'name' => 'Lessons', 'name_en' => ''],
        ]]);

        $this->assertSame([
            ['id' => 100, 'name' => 'Apple', 'is_custom' => true, 'color' => null, 'name_en' => null],
            ['id' => 101, 'name' => 'banana', 'is_custom' => true, 'color' => '#ff0000', 'name_en' => 'Banana EN'],
            ['id' => 99, 'name' => 'cherry', 'is_custom' => false, 'color' => null, 'name_en' => null],
            ['id' => 4, 'name' => 'Concerts', 'is_custom' => false, 'color' => null, 'name_en' => null],
            ['id' => 5, 'name' => 'Lessons', 'is_custom' => false, 'color' => null, 'name_en' => ''],
        ], (new ScheduleCategories($role))->getEventCategories());

        // The translation target's own name, for that locale only ('en' when none is set).
        $this->assertSame('Banana EN', collect((new ScheduleCategories($role))->getEventCategories('en'))->firstWhere('id', 101)['name']);
        $this->assertSame('banana', collect((new ScheduleCategories($role))->getEventCategories('de'))->firstWhere('id', 101)['name']);
        $this->assertSame('Lessons', collect((new ScheduleCategories($role))->getEventCategories('en'))->firstWhere('id', 5)['name']);
        // A schedule with no target language stored is read as targeting English.
        $role->translation_language_code = null;
        $this->assertSame('Banana EN', collect((new ScheduleCategories($role))->getEventCategories('en'))->firstWhere('id', 101)['name']);
        $role->translation_language_code = '';
        $this->assertSame('Banana EN', collect((new ScheduleCategories($role))->getEventCategories('en'))->firstWhere('id', 101)['name']);
        $role->translation_language_code = 'de';
        $this->assertSame('Banana EN', collect((new ScheduleCategories($role))->getEventCategories('de'))->firstWhere('id', 101)['name']);
        $this->assertSame('banana', collect((new ScheduleCategories($role))->getEventCategories('en'))->firstWhere('id', 101)['name']);
    }

    public function test_a_categorys_colour_and_name(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['event_categories' => [
            ['id' => 100, 'name' => 'Apple', 'color' => '#00ff00'],
            'junk',
            ['id' => 101, 'name' => 'Banana', 'name_en' => 'Banana EN', 'color' => '#ff0000'],
            ['id' => 102, 'name' => 'Cherry'],
        ]]);

        $this->assertSame('#ff0000', (new ScheduleCategories($role))->getCategoryColor(101));
        $this->assertSame('#00ff00', (new ScheduleCategories($role))->getCategoryColor(100));
        $this->assertNull((new ScheduleCategories($role))->getCategoryColor(102));
        $this->assertNull((new ScheduleCategories($role))->getCategoryColor(7));

        $this->assertSame('Banana', (new ScheduleCategories($role))->getCategoryName(101));
        $this->assertSame('Banana EN', (new ScheduleCategories($role))->getCategoryName(101, 'en'));
        // Removed from the list, still named from the system list, in the asked language.
        $this->assertSame(__('messages.art_&_culture'), (new ScheduleCategories($role))->getCategoryName(1));
        $this->assertSame(__('messages.art_&_culture', [], 'es'), (new ScheduleCategories($role))->getCategoryName(1, 'es'));
        $this->assertSame(__('messages.food_&_drink', [], 'es'), (new ScheduleCategories($role))->getCategoryName(6, 'es'));
        $this->assertNull((new ScheduleCategories($role))->getCategoryName(150));
    }

    public function test_the_next_custom_id(): void
    {
        $owner = $this->createOwner();
        $this->assertSame(100, (new ScheduleCategories($this->createRole($owner, 'venue', ['event_categories' => null])))->nextCustomCategoryId());
        $this->assertSame(100, (new ScheduleCategories($this->createRole($owner, 'venue', ['event_categories' => [['id' => 5, 'name' => 'x'], 'junk']])))->nextCustomCategoryId());

        $role = $this->createRole($owner, 'venue', ['event_categories' => [['id' => 105, 'name' => 'x'], ['id' => 101, 'name' => 'y']]]);
        $this->assertSame(106, (new ScheduleCategories($role))->nextCustomCategoryId());

        $other = $this->createRole($owner, 'venue');
        $this->createEvent($other, ['creator_role_id' => $other->id, 'category_id' => 300]);
        $this->assertSame(106, (new ScheduleCategories($role))->nextCustomCategoryId());

        $this->createEvent($role, ['creator_role_id' => $role->id, 'category_id' => 107]);
        $this->assertSame(108, (new ScheduleCategories($role))->nextCustomCategoryId());
    }
}
