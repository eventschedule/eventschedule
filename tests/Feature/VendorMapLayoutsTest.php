<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Models\VendorMap;
use App\Models\VendorMapArea;
use App\Models\VendorMapLayout;
use App\Models\VendorMapOccupant;
use App\Models\VendorMapSpot;
use App\Services\VendorMaps\VendorMapImages;
use App\Services\VendorMaps\VendorMapLayouts;
use App\Services\VendorMaps\VendorMapStructure;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Saved layouts (VendorMapLayouts): a venue with flexible spaces keeps each way it sets the room
 * up, and switches the map to one for the next event; and moving the map to another event can
 * start it with no vendors. All names are made up.
 */
class VendorMapLayoutsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $venue;

    private Event $fair;

    private VendorMap $map;

    private string $disk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = config('filesystems.default');
        Storage::fake($this->disk);
        Carbon::setTestNow(Carbon::parse('2026-11-23 09:00:00', 'UTC'));

        $this->owner = $this->createOwner();
        $this->venue = $this->createRole($this->owner, 'venue', ['name' => 'Old Mill Hall', 'timezone' => 'UTC']);
        $this->fair = $this->createEvent($this->venue, [
            'name' => 'Winter craft fair',
            'creator_role_id' => $this->venue->id,
            'starts_at' => '2026-11-28 09:00:00',
            'duration' => 8,
        ]);
        $this->map = VendorMap::create(['role_id' => $this->venue->id, 'kind' => 'craft_fair', 'event_id' => $this->fair->id, 'enabled' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_layout_keeps_the_drawing_and_its_own_picture_and_never_a_vendor(): void
    {
        $this->draw(['1', '2'], area: 'Main hall');
        $this->map->forceFill(['background_path' => VendorMapImages::storePrivate('hall-photo', 'jpg'), 'background_public' => true, 'here_x' => 300, 'here_y' => 500])->save();
        $this->named($this->spot('1'), 'Corner Pottery');

        $this->actingAs($this->owner)->postJson($this->url('vendor_map.layouts.store'), ['name' => 'Hall only'])
            ->assertOk()->assertJsonPath('props.layouts.0.name', 'Hall only');

        $layout = VendorMapLayout::sole();
        $this->assertSame(['1', '2'], array_column($layout->structure['spots'], 'label'));
        $this->assertSame(['x' => 300, 'y' => 500], $layout->structure['here']);
        $this->assertSame('Main hall', $layout->structure['areas'][0]['name']);
        $this->assertSame($layout->structure['areas'][0]['key'], $layout->structure['spots'][0]['area_key']);
        $this->assertStringNotContainsString('Corner Pottery', json_encode($layout->structure), 'a name on a stall belongs to the event');
        $this->assertNotSame($this->map->background_path, $layout->background_path, 'the layout has its own copy');
        $this->assertSame('hall-photo', Storage::disk($this->disk)->get($layout->background_path));
        $this->assertTrue($layout->background_public);

        // Saved again under the same name, whatever its case: replaced, and its old picture goes.
        $oldPicture = $layout->background_path;
        $this->draw(['1', '2', '3'], area: 'Main hall');
        $this->actingAs($this->owner)->postJson($this->url('vendor_map.layouts.store'), ['name' => 'hall ONLY'])->assertOk();

        $this->assertSame(1, VendorMapLayout::count());
        $this->assertCount(3, VendorMapLayout::sole()->structure['spots']);
        Storage::disk($this->disk)->assertMissing($oldPicture);
    }

    public function test_using_a_layout_redraws_the_map_and_takes_the_vendors_off_only_when_told(): void
    {
        $this->draw(['1', '2'], area: 'Main hall');
        $this->map->forceFill(['background_path' => VendorMapImages::storePrivate('hall-photo', 'jpg')])->save();
        $layout = VendorMapLayouts::save($this->map->fresh(), 'Hall only');

        // The room set up another way, with vendors on it.
        $this->draw(['A1', 'A2', 'A3'], area: 'Courtyard');
        $pottery = $this->createRole($this->createOwner(), 'talent', ['name' => 'Corner Pottery']);
        $this->season($this->spot('A1'), ['vendor_role_id' => $pottery->id]);
        $this->season($this->spot('A2'), ['placeholder_name' => 'Wool and Wax'], status: 'pending');
        $use = route('vendor_map.layouts.apply', ['subdomain' => $this->venue->subdomain, 'layout' => UrlUtils::encodeId($layout->id)]);

        $this->actingAs($this->owner)->postJson($use)->assertStatus(422)->assertJsonValidationErrors('clear_vendors');
        $this->assertSame(['A1', 'A2', 'A3'], $this->labels(), 'nothing changes until the owner is told');
        $this->assertSame(2, VendorMapOccupant::where('vendor_map_id', $this->map->id)->count());

        $revision = $this->map->fresh()->revision;
        $this->actingAs($this->owner)->postJson($use, ['clear_vendors' => true])->assertOk();

        $this->assertSame(['1', '2'], $this->labels());
        $this->assertSame(0, VendorMapSpot::where('vendor_map_id', $this->map->id)->whereNotNull('retired_at')->count(), 'the old drawing goes whole');
        $this->assertSame(['Main hall'], VendorMapArea::where('vendor_map_id', $this->map->id)->pluck('name')->all());
        $this->assertSame(0, VendorMapOccupant::where('vendor_map_id', $this->map->id)->count());
        $this->assertNotNull($pottery->fresh(), 'a vendor\'s own page is theirs: only their place on this map goes');
        $this->assertGreaterThan($revision, $this->map->fresh()->revision, 'a designer open in another tab is told the map changed');

        $map = $this->map->fresh();
        $this->assertNotSame($layout->background_path, $map->background_path);
        $this->assertSame('hall-photo', Storage::disk($this->disk)->get($map->background_path));
        Storage::disk($this->disk)->assertExists($layout->background_path);

        // With nobody on the map there is nothing to be told.
        $this->actingAs($this->owner)->postJson($use)->assertOk();
    }

    public function test_moving_the_map_to_another_event_starts_it_with_no_vendors_only_when_chosen(): void
    {
        $this->draw(['1', '2']);
        $this->season($this->spot('1'), ['placeholder_name' => 'Corner Pottery']);
        $spring = $this->createEvent($this->venue, ['name' => 'Spring craft fair', 'creator_role_id' => $this->venue->id, 'starts_at' => '2027-02-13 09:00:00', 'duration' => 8]);
        $summer = $this->createEvent($this->venue, ['name' => 'Summer craft fair', 'creator_role_id' => $this->venue->id, 'starts_at' => '2027-06-12 09:00:00', 'duration' => 8]);
        $settings = $this->url('vendor_map.settings');

        // The same event again is not a move.
        $this->actingAs($this->owner)->postJson($settings, ['event_id' => UrlUtils::encodeId($this->fair->id), 'clear_vendors' => true])->assertOk();
        $this->assertSame(1, VendorMapOccupant::count());

        $this->actingAs($this->owner)->postJson($settings, ['event_id' => UrlUtils::encodeId($spring->id), 'clear_vendors' => false])
            ->assertOk()->assertJsonPath('props.hasVendors', true);
        $this->assertSame(1, VendorMapOccupant::count(), 'kept: they are all coming again');

        $this->actingAs($this->owner)->postJson($settings, ['event_id' => UrlUtils::encodeId($summer->id), 'clear_vendors' => true])
            ->assertOk()->assertJsonPath('props.hasVendors', false);
        $this->assertSame(0, VendorMapOccupant::count());
        $this->assertSame($summer->id, $this->map->fresh()->event_id);
        $this->assertSame(['1', '2'], $this->labels(), 'the drawing stays');
    }

    public function test_layouts_are_for_the_schedules_editors_and_its_own_map_and_have_a_cap(): void
    {
        $this->draw(['1']);

        $this->actingAs($this->createOwner())->postJson($this->url('vendor_map.layouts.store'), ['name' => 'Mine now'])->assertForbidden();
        $this->assertSame(0, VendorMapLayout::count());

        $other = $this->createRole($otherOwner = $this->createOwner(), 'venue', ['name' => 'Elsewhere Barn']);
        $otherMap = VendorMap::create(['role_id' => $other->id, 'kind' => 'craft_fair']);
        $theirs = VendorMapLayout::create(['vendor_map_id' => $otherMap->id, 'name' => 'Barn', 'structure' => ['spots' => []]]);
        $this->actingAs($this->owner)->postJson(route('vendor_map.layouts.apply', ['subdomain' => $this->venue->subdomain, 'layout' => UrlUtils::encodeId($theirs->id)]), ['clear_vendors' => true])->assertNotFound();
        $this->actingAs($this->owner)->deleteJson(route('vendor_map.layouts.destroy', ['subdomain' => $this->venue->subdomain, 'layout' => UrlUtils::encodeId($theirs->id)]))->assertNotFound();
        $this->assertNotNull($theirs->fresh());

        for ($i = 1; $i <= VendorMapLayouts::MAX; $i++) {
            VendorMapLayouts::save($this->map->fresh(), 'Layout '.$i);
        }
        $this->actingAs($this->owner)->postJson($this->url('vendor_map.layouts.store'), ['name' => 'One more'])->assertStatus(422)->assertJsonValidationErrors('name');
        // Replacing one by name is not one more.
        $this->actingAs($this->owner)->postJson($this->url('vendor_map.layouts.store'), ['name' => 'Layout 3'])->assertOk();
    }

    public function test_a_layouts_picture_outlives_the_prune_and_goes_with_the_layout(): void
    {
        $this->draw(['1']);
        $this->map->forceFill(['background_path' => VendorMapImages::storePrivate('hall-photo', 'jpg')])->save();
        $layout = VendorMapLayouts::save($this->map->fresh(), 'Hall only');
        touch(Storage::disk($this->disk)->path($layout->background_path), now()->subDays(3)->getTimestamp());

        $this->artisan('app:prune-vendor-map-drafts')->assertSuccessful();
        Storage::disk($this->disk)->assertExists($layout->background_path);

        $this->actingAs($this->owner)->deleteJson(route('vendor_map.layouts.destroy', ['subdomain' => $this->venue->subdomain, 'layout' => UrlUtils::encodeId($layout->id)]))
            ->assertOk()->assertJsonPath('props.layouts', []);
        Storage::disk($this->disk)->assertMissing($layout->background_path);
        Storage::disk($this->disk)->assertExists($this->map->fresh()->background_path);
    }

    public function test_the_tab_offers_the_layouts(): void
    {
        $this->draw(['1']);
        VendorMapLayouts::save($this->map->fresh(), 'Hall with courtyard');

        $this->actingAs($this->owner)->get(route('role.view_admin', ['subdomain' => $this->venue->subdomain, 'tab' => 'vendor-map']))
            ->assertOk()
            ->assertSee('Hall with courtyard');
    }

    // ---- helpers ----

    private function url(string $name): string
    {
        return route($name, ['subdomain' => $this->venue->subdomain]);
    }

    private function draw(array $labels, ?string $area = null): void
    {
        $map = $this->map->fresh();
        $spots = [];
        foreach ($labels as $i => $label) {
            $spots[] = ['label' => $label, 'x' => 20 + $i * 70, 'y' => 40, 'w' => 60, 'h' => 40] + ($area ? ['area_key' => 'new'] : []);
        }

        // A redraw that keeps nothing: drop what is there first, as a new layout of the room.
        if ($map->spots()->exists()) {
            VendorMapSpot::where('vendor_map_id', $map->id)->delete();
            VendorMapArea::where('vendor_map_id', $map->id)->delete();
        }

        VendorMapStructure::save($map, [
            'revision' => $map->revision,
            'areas' => $area ? [['key' => 'new', 'name' => $area, 'color' => '#16a34a']] : [],
            'spots' => $spots,
            'landmarks' => [['kind' => 'entrance', 'x' => 300, 'y' => 600, 'w' => 60, 'h' => 40]],
        ]);
    }

    private function spot(string $label): VendorMapSpot
    {
        return VendorMapSpot::where('vendor_map_id', $this->map->id)->whereNull('retired_at')->where('label', $label)->sole();
    }

    private function labels(): array
    {
        return VendorMapSpot::where('vendor_map_id', $this->map->id)->whereNull('retired_at')->orderBy('id')->pluck('label')->all();
    }

    private function named(VendorMapSpot $spot, string $name): VendorMapOccupant
    {
        return $this->season($spot, ['placeholder_name' => $name]);
    }

    private function season(VendorMapSpot $spot, array $attrs, string $status = 'approved'): VendorMapOccupant
    {
        $row = new VendorMapOccupant(['vendor_map_id' => $this->map->id, 'spot_id' => $spot->id, 'event_date' => '*', 'kind' => 'present'] + $attrs);
        $row->status = $status;
        $row->decided_at = now();
        $row->save();

        return $row;
    }
}
