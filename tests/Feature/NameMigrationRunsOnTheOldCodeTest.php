<?php

namespace Tests\Feature;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * 2026_11_27_000000_name_schedules_that_have_no_name runs, on a selfhost install, inside the
 * process that copied v1.0.150 in, which still holds v1.0.149's Role: that class has no
 * fillNameFromAddress(), so the migration writes the rule out and asks no model. This holds the
 * copy equal to Role's own rule, and the migration to no model. Found by the v1.0.150 update
 * rehearsal.
 */
class NameMigrationRunsOnTheOldCodeTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_11_27_000000_name_schedules_that_have_no_name.php';

    public function test_the_migration_asks_no_model(): void
    {
        $this->assertStringNotContainsString('App\\Models\\', file_get_contents(database_path(self::MIGRATION)));
    }

    public function test_the_migration_names_each_row_as_role_would(): void
    {
        $owner = $this->createOwner();
        $rows = [
            ['type' => 'venue', 'address1' => '1 Main Street', 'city' => 'Springfield'],
            ['type' => 'venue', 'address1' => null, 'city' => 'North Haverbrook'],
            ['type' => 'venue', 'address1' => 'רחוב הים 5', 'address1_en' => '5 Sea Street', 'city' => 'Haifa'],
            ['type' => 'venue', 'name_en' => 'Kept in English', 'address1' => '2 Side St', 'city' => 'Springfield'],
            ['type' => 'venue', 'address1' => 'https://zoom.us/j/123?pwd=secret', 'city' => 'Springfield'],
            ['type' => 'venue', 'address1' => null, 'city' => null],
            ['type' => 'talent', 'address1' => null, 'city' => null],
        ];

        $ids = [];
        foreach ($rows as $row) {
            $role = $this->createRole($owner, $row['type'], ['name' => 'temp']);
            DB::table('roles')->where('id', $role->id)->update(array_merge(
                ['name' => null, 'name_en' => null, 'address1_en' => null, 'name_normalized' => null],
                array_diff_key($row, ['type' => 1]),
            ));
            $ids[] = $role->id;
        }

        $expected = [];
        foreach ($ids as $id) {
            $role = (new Role)->forceFill((array) DB::table('roles')->where('id', $id)->first(['id', 'type', 'name', 'name_en', 'address1', 'address1_en', 'city']));
            $role->syncOriginal();
            $role->fillNameFromAddress();
            $expected[$id] = [$role->name, $role->name_en];
        }

        (require database_path(self::MIGRATION))->up();

        foreach ($ids as $id) {
            $stored = DB::table('roles')->where('id', $id)->first(['name', 'name_en']);
            $this->assertSame($expected[$id], [$stored->name, $stored->name_en], 'row '.$id);
        }
    }
}
