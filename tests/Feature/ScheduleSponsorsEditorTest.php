<?php

namespace Tests\Feature;

use App\View\Schedules\SponsorsEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form's Sponsors row starts from: one island key, `sponsorsSetup`, from
 * App\View\Schedules\SponsorsEditor, read by resources/js/pages/role-edit/sponsors.js and by nothing else;
 * and the row's server values (the stored sponsors, their logo addresses, the background), which the
 * same class answers. The row itself is driven in a browser by tests/Browser/ScheduleSponsorsJourneyTest.
 */
class ScheduleSponsorsEditorTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function setupOn(string $html): array
    {
        $this->assertSame(1, preg_match('/^\s*sponsorsSetup: (\{.*\}),$/m', $html, $m), 'one island key for the Sponsors row');

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_the_island_gives_the_row_what_it_reads(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $role->forceFill(['plan_type' => 'pro', 'plan_expires' => now()->addYear()->format('Y-m-d')])->save();
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        $setup = $this->setupOn($html);

        $this->assertSame(config('app.max_sponsors'), $setup['maxSponsors']);
        $this->assertSame(__('messages.max_sponsors_reached', ['count' => config('app.max_sponsors')]), $setup['maxSponsorsReached']);
        $this->assertSame(['gold' => __('messages.gold'), 'silver' => __('messages.silver'), 'bronze' => __('messages.bronze'), 'save' => __('messages.save'), 'add_sponsor' => __('messages.add_sponsor'), 'sponsor_needs_logo_u' => __('messages.sponsor_needs_logo')], $setup['t']);

        // The module reads what the island gives, and all of it.
        $module = file_get_contents(resource_path('js/pages/role-edit/sponsors.js'));
        preg_match_all('/\bsetup\.(?:t\.)?([A-Za-z_]+)/', $module, $read);
        $given = array_merge(array_keys(array_diff_key($setup, ['t' => 1])), array_keys($setup['t']));
        $this->assertEqualsCanonicalizing($given, array_values(array_unique(array_diff($read[1], ['t']))));

        // The entry no longer reads them off the island, and the page no longer prints them there.
        $entry = file_get_contents(resource_path('js/pages/role-edit.js'));
        foreach (['maxSponsors', 'maxSponsorsReached', 'sponsor_needs_logo_u', 'MAX_SPONSORS', 'add_sponsor'] as $key) {
            $this->assertStringNotContainsString($key, $entry);
        }
        foreach (['maxSponsors', 'maxSponsorsReached', 'sponsor_needs_logo_u'] as $key) {
            $this->assertSame(1, substr_count($html, $key.'"') + substr_count($html, $key.':'), $key.' is printed once, inside sponsorsSetup');
        }
    }

    public function test_the_row_draws_the_stored_sponsors_and_their_logos(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $role->forceFill(['plan_type' => 'pro', 'plan_expires' => now()->addYear()->format('Y-m-d'), 'sponsor_background_color' => '#123abc', 'sponsor_logos' => json_encode([
            ['name' => 'Demo', 'logo' => 'demo_a.png', 'url' => null, 'tier' => 'gold'],
            ['name' => 'Stored', 'logo' => 'sponsor_b.png', 'url' => 'https://b.test', 'tier' => ''],
            ['name' => 'No logo', 'logo' => '', 'url' => null, 'tier' => ''],
        ])])->save();
        $editor = new SponsorsEditor($role->fresh());

        $this->assertSame(['Demo', 'Stored', 'No logo'], array_column($editor->sponsors(), 'name'));
        $this->assertSame(3, $editor->storedCount());
        $this->assertSame(url('/images/demo/demo_a.png'), $editor->logoUrl($editor->sponsors()[0]));
        $this->assertSame('', $editor->logoUrl($editor->sponsors()[2]));
        $this->assertSame('custom', $editor->backgroundMode());
        $this->assertSame('#123abc', $editor->background());

        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        $this->assertStringContainsString('data-logo-url="'.url('/images/demo/demo_a.png').'"', $html);
        $this->assertStringContainsString('<option value="custom" selected>', $html);
        $this->assertMatchesRegularExpression('/id="sponsor_background_color" value="#123abc"/', $html);
        $this->assertStringContainsString('name="show_sponsors"', $html);
    }

    public function test_the_background_modes_and_a_schedule_with_none(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');

        $this->assertSame([], (new SponsorsEditor($role))->sponsors());
        $this->assertSame(0, (new SponsorsEditor($role))->storedCount());
        $this->assertSame('default', (new SponsorsEditor($role))->backgroundMode());
        $role->sponsor_background_color = 'transparent';
        $this->assertSame('transparent', (new SponsorsEditor($role))->backgroundMode());
        $role->sponsor_background_color = 'red';
        $this->assertSame('default', (new SponsorsEditor($role))->backgroundMode());
        $this->assertSame((int) config('app.max_sponsors'), (new SponsorsEditor($role))->max());
    }

    /**
     * After a save refused for another field the row draws the list as it was posted, not as stored: a
     * sponsor removed stays removed, one renamed keeps its new name, the order dragged stays; a logo this
     * schedule does not hold is not drawn; and the switch still counts what is stored.
     */
    public function test_a_refused_save_draws_the_list_as_posted(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $role->forceFill(['sponsor_logos' => json_encode([
            ['name' => 'One', 'logo' => 'sponsor_one.png', 'url' => null, 'tier' => 'gold'],
            ['name' => 'Two', 'logo' => 'sponsor_two.png', 'url' => null, 'tier' => ''],
        ])])->save();
        // old() reads the request's session, which a request the test does not send has not got.
        request()->setLaravelSession(session()->driver());
        session()->flashInput(['existing_sponsors' => json_encode([
            ['name' => 'Two', 'logo' => 'sponsor_two.png', 'url' => 'https://two.test', 'tier' => 'silver'],
            ['name' => 'Elsewhere', 'logo' => 'sponsor_not_ours.png', 'url' => null, 'tier' => ''],
        ])]);
        $editor = new SponsorsEditor($role->fresh());

        $this->assertSame([
            ['name' => 'Two', 'logo' => 'sponsor_two.png', 'url' => 'https://two.test', 'tier' => 'silver'],
            ['name' => 'Elsewhere', 'url' => null, 'tier' => ''],
        ], $editor->sponsors());
        $this->assertSame('[{"name":"Two","logo":"sponsor_two.png","url":"https://two.test","tier":"silver"},{"name":"Elsewhere","url":null,"tier":""}]', $editor->listJson());
        $this->assertSame(2, $editor->storedCount());

        session()->flashInput([]);
        $this->assertSame(json_decode($role->fresh()->sponsor_logos, true), (new SponsorsEditor($role->fresh()))->sponsors());
        $this->assertSame($role->fresh()->sponsor_logos, (new SponsorsEditor($role->fresh()))->listJson());
    }
}
