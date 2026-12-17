<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form's Categories row is drawn with (App\View\Schedules\CategoriesEditor): the
 * install's twelve in the page's language and in its alphabet when the schedule has emptied its list,
 * the same twelve for Reset, and the English name a renamed one had.
 * tests/Browser/ScheduleCategoriesJourneyTest runs the row.
 */
class ScheduleCategoriesRowTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** @return array{0: array<int, string>, 1: array<int, array<string, mixed>>} */
    private function drawn(User $owner, Role $role): array
    {
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        preg_match_all('/name="event_categories\[\d+\]\[name\]"\s+value="([^"]*)"/', $html, $names);
        preg_match('/data-default-categories="([^"]*)"/', $html, $reset);

        return [array_map(fn ($n) => html_entity_decode($n, ENT_QUOTES), $names[1]), json_decode(html_entity_decode($reset[1], ENT_QUOTES), true)];
    }

    public function test_an_emptied_list_is_drawn_as_the_twelve_in_the_pages_language_and_alphabet(): void
    {
        $owner = $this->createOwner();
        $owner->forceFill(['language_code' => 'es'])->save();
        $role = $this->createRole($owner, 'talent', ['event_categories' => []]);

        [$names, $reset] = $this->drawn($owner->fresh(), $role);

        $want = [];
        foreach (config('app.event_categories') as $english) {
            $key = str_replace(' ', '_', str_replace(' & ', '_&_', strtolower($english)));
            $want[] = trans("messages.{$key}", [], 'es');
        }
        usort($want, fn ($a, $b) => strcasecmp($a, $b));

        $this->assertCount(12, $names);
        $this->assertSame($want, $names, 'the twelve, by their Spanish names, in that alphabet');
        $this->assertSame($want, array_column($reset, 'name'), 'and the same twelve for Reset');
    }

    public function test_a_renamed_category_says_what_it_was_named(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['event_categories' => [['id' => 1, 'name' => 'Painting'], ['id' => 100, 'name' => 'Jazz']]]);

        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();

        $this->assertStringContainsString(e(__('messages.was_named', ['name' => config('app.event_categories')[1]])), $html);
        $this->assertSame(1, substr_count($html, e(__('messages.was_named', ['name' => '']))), 'only the renamed one says it, not the one the schedule made');
    }
}
