<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\RoleSource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A list on the schedule form whose last row was removed stays empty after a save the server refused for another
 * field. An empty list posts no rows, only the marker that says it was on the page, so a form that looked for
 * the rows alone drew the stored ones back, and the next save kept them: a schedule that had just lost its
 * approval had it again, with nothing said.
 */
class ScheduleEmptiedListsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private function curator(): Role
    {
        $this->owner = $this->createOwner();
        $friend = $this->createRole($this->owner, 'venue', ['name' => 'Friend Hall', 'subdomain' => 'friendhall']);
        $role = $this->createRole($this->owner, 'curator', [
            'accept_requests' => true, 'require_approval' => true, 'approved_subdomains' => ['friendhall'],
            'import_config' => ['urls' => ['https://example.com/friend-events'], 'cities' => ['Friendtown']],
            'gift_cards_enabled' => true, 'gift_card_amounts' => [4321],
        ]);
        RoleSource::create(['role_id' => $role->id, 'source_role_id' => $friend->id]);

        return $role;
    }

    /** The rows drawn for a list: the values of the fields it posts. */
    private function rows(string $html, string $field): array
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $values = [];
        foreach ((new \DOMXPath($dom))->query('//form[@id="edit-form"]//input[@name="'.$field.'[]"]') as $input) {
            $values[] = $input->getAttribute('value');
        }

        return $values;
    }

    private function page(Role $role, array $old): string
    {
        $this->flushSession();

        return $this->actingAs($this->owner)
            ->withSession(['_old_input' => $old, 'errors' => (new ViewErrorBag)->put('default', new MessageBag(['subdomain' => ['taken']]))])
            ->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
    }

    public static function lists(): array
    {
        return [
            'approved schedules' => ['approved_subdomains', 'approved_subdomains_submitted', 'friendhall', 'otherhall'],
            'event sources' => ['source_schedules', 'source_schedules_submitted', 'friendhall', 'otherhall'],
            'import addresses' => ['import_urls', 'import_lists_submitted', 'https://example.com/friend-events', 'https://example.com/other'],
            'import cities' => ['import_cities', 'import_lists_submitted', 'Friendtown', 'Othertown'],
            'gift card amounts' => ['gift_card_amounts', 'gift_card_amounts_submitted', '4321', '1234'],
        ];
    }

    #[DataProvider('lists')]
    public function test_a_list_emptied_before_a_refused_save_stays_empty(string $field, string $marker, string $stored, string $typed): void
    {
        // The Auto import row is drawn on a selfhosted install only.
        config(['app.hosted' => $marker !== 'import_lists_submitted' && config('app.hosted')]);
        $role = $this->curator();
        $this->assertSame([$stored], $this->rows($this->page($role, ['name' => 'X']), $field), 'a refused save without the marker says nothing about the list');

        $this->assertSame([], $this->rows($this->page($role, ['name' => 'X', $marker => '1']), $field), 'emptied');
        $this->assertSame([$typed], $this->rows($this->page($role, ['name' => 'X', $marker => '1', $field => [$typed]]), $field), 'as posted');
    }
}
