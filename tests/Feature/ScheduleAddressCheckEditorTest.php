<?php

namespace Tests\Feature;

use App\Models\Role;
use App\View\Schedules\EventSlugsEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form's address check and the event URL pattern's "Update all events" start from:
 * `addressCheckSetup` (App\View\Schedules\AddressCheckEditor) and `eventSlugsSetup` (EventSlugsEditor) in the
 * island, each read by its own module under resources/js/pages/role-edit/ and by nothing else. What the page draws
 * is held by ScheduleAddressCheckFormTest, and both are pressed in a browser by ScheduleAddressCheckJourneyTest.
 */
class ScheduleAddressCheckEditorTest extends TestCase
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
            'address check' => ['addressCheckSetup', 'address', ['validateAddressUrl', 'csrfToken', 't']],
            'event URLs' => ['eventSlugsSetup', 'event-slugs', ['roleHasSubdomain', 'updateAllSlugsUrl', 'csrfToken']],
        ];
    }

    #[DataProvider('islands')]
    public function test_the_island_gives_each_module_what_it_reads(string $key, string $module, array $reads): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        $island = substr($html, strpos($html, 'window.RoleEditConfig = {'));
        $island = substr($island, 0, strpos($island, '</script>'));

        $this->assertSame(1, preg_match('/^\s*'.$key.': (\{.*\}),$/m', $island, $m), 'one island key '.$key);
        $setup = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($reads, array_keys($setup));
        $this->assertNotEmpty($setup['csrfToken']);
        if ($key === 'eventSlugsSetup') {
            $this->assertTrue($setup['roleHasSubdomain']);
            $this->assertSame(route('role.update_all_slugs', ['subdomain' => $role->subdomain]), $setup['updateAllSlugsUrl']);
        } else {
            $this->assertSame(route('validate_address'), $setup['validateAddressUrl']);
            $this->assertSame(['searching_u' => 'Searching', 'address_not_found_u' => 'Address not found', 'an_error_occurred_u' => 'An error occurred', 'please_enter_address_u' => 'Please enter an address'], $setup['t']);
            preg_match_all('/\bsetup\.t\.([a-z_]+)/', $this->source('role-edit/address'), $words);
            $this->assertEqualsCanonicalizing(array_keys($setup['t']), array_values(array_unique($words[1])));
        }

        // The module reads what the island gives, and all of it; the entry and the island no longer carry it loose.
        preg_match_all('/\bsetup\.([A-Za-z]+)/', $this->source('role-edit/'.$module), $read);
        $this->assertEqualsCanonicalizing($reads, array_values(array_unique($read[1])));
        $loose = '(validateAddressUrl|updateAllSlugsUrl|roleHasSubdomain|(t\.)?(searching|address_not_found|an_error_occurred|please_enter_address)_u)';
        $this->assertDoesNotMatchRegularExpression('/RoleEditConfig\.'.$loose.'\b/', $this->source('role-edit'));
        $this->assertDoesNotMatchRegularExpression('/^\s*(get )?'.$loose.'\b/m', $island);
    }

    public function test_a_schedule_not_saved_yet_has_no_events_to_give_a_pattern(): void
    {
        $setup = (new EventSlugsEditor(new Role(['type' => 'venue'])))->setup();

        $this->assertFalse($setup['roleHasSubdomain']);
        $this->assertNull($setup['updateAllSlugsUrl']);
    }
}
