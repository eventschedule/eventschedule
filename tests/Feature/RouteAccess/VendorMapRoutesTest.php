<?php

namespace Tests\Feature\RouteAccess;

use App\Actions\VendorMaps\CancelMarketDay;
use App\Models\VendorMap;
use App\Models\VendorMapDraft;
use App\Models\VendorMapLayout;
use App\Models\VendorMapOccupant;
use App\Models\VendorMapSpot;
use App\Services\VendorMaps\VendorMapLayouts;
use App\Services\VendorMaps\VendorMapStructure;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\RouteAccess\World;

/** The map of a market's stalls: who stands where, who asked, their photos and their numbers. */
class VendorMapRoutesTest extends RouteAccessTestCase
{
    /** The market day every ask is about: a Friday some weeks on. */
    private static function day(): string
    {
        return Carbon::now()->addWeeks(3)->next(Carbon::FRIDAY)->format('Y-m-d');
    }

    protected function furnish(World $world): void
    {
        $world->market = $this->createEvent($world->role, [
            'name' => ucfirst($world->name).' market', 'creator_role_id' => $world->role->id, 'days_of_week' => '0000010', 'recurring_frequency' => 'weekly', 'duration' => 6,
            'starts_at' => Carbon::now()->addWeek()->next(Carbon::FRIDAY)->setTime(15, 0)->format('Y-m-d H:i:s'),
        ]);
        $world->map = VendorMap::create(['role_id' => $world->role->id, 'kind' => 'market', 'event_id' => $world->market->id]);
        VendorMapStructure::save($world->map, ['revision' => 0, 'areas' => [], 'landmarks' => [], 'spots' => array_map(
            fn (int $n) => ['label' => (string) $n, 'x' => $n * 70, 'y' => 40, 'w' => 60, 'h' => 40], range(1, 4)
        )]);
        $world->spots = VendorMapSpot::where('vendor_map_id', $world->map->id)->orderBy('id')->pluck('id')->all();
        VendorMapLayouts::save($world->map, 'Summer');
        $world->layout = VendorMapLayout::where('vendor_map_id', $world->map->id)->sole();

        // One who asked, with a photo and a number, and one who stands there.
        Storage::disk(config('filesystems.default'))->put($photo = 'vendor-maps/'.str_pad($world->name, 40, '0').'.jpg', $world->secret('photo'));
        $world->claim = VendorMapOccupant::create(['vendor_map_id' => $world->map->id, 'spot_id' => $world->spots[0], 'event_date' => '*', 'kind' => 'present', 'status' => 'pending', 'placeholder_name' => $world->secret('claimant'), 'phone' => '+15550001111', 'photo_path' => $photo]);
        $world->stall = VendorMapOccupant::create(['vendor_map_id' => $world->map->id, 'spot_id' => $world->spots[1], 'event_date' => '*', 'kind' => 'present', 'status' => 'approved', 'placeholder_name' => $world->secret('stall')]);
        $world->draft = VendorMapDraft::create(['vendor_map_id' => $world->map->id, 'user_id' => $world->owner->id, 'status' => 'uploaded', 'images' => [$photo]]);
    }

    public static function asks(): array
    {
        $map = fn (array $with = [], array $more = []) => fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'with' => $with, 'json' => true] + $more;

        return [
            'POST /{subdomain}/vendor-map/setup' => fn (World $at, World $its) => [
                'to' => ['subdomain' => $at->sub()], 'with' => ['kind' => 'expo', 'event_id' => $its->hash('market')], 'json' => true,
                'first' => fn () => VendorMap::whereKey($its->map->id)->update(['kind' => 'market', 'event_id' => null]), 'no' => __('messages.vm_event_not_yours'),
            ],
            'POST /{subdomain}/vendor-map/settings' => fn (World $at, World $its) => [
                'to' => ['subdomain' => $at->sub()], 'with' => ['event_id' => $its->hash('market'), 'enabled' => false], 'json' => true, 'no' => __('messages.vm_event_not_yours'),
            ],
            // Another map's stalls in the drawing are drawn as new ones on one's own.
            'PUT /{subdomain}/vendor-map/structure' => fn (World $at, World $its) => [
                'to' => ['subdomain' => $at->sub()], 'json' => true, 'ignores' => true,
                'with' => ['revision' => $at->map->fresh()->revision, 'areas' => [], 'landmarks' => [], 'spots' => array_map(fn (int $id, int $n) => ['id' => $id, 'label' => "N{$n}", 'x' => $n * 70, 'y' => 90, 'w' => 60, 'h' => 40], $its->spots, range(1, 4))],
            ],
            'POST /{subdomain}/vendor-map/photos' => fn (World $at, World $its) => [
                'to' => ['subdomain' => $at->sub()], 'with' => ['draft' => $its->hash('draft')], 'files' => ['photos' => [UploadedFile::fake()->image('more.jpg', 80, 60)]],
            ],
            'POST /{subdomain}/vendor-map/draft/{draft}/parse' => fn (World $at, World $its) => [
                'to' => ['subdomain' => $at->sub(), 'draft' => $its->hash('draft')], 'json' => true,
                'ai' => ['spots' => [['label' => '1', 'x' => 10, 'y' => 10, 'w' => 60, 'h' => 40, 'name_seen' => 'Honey']], 'areas' => [], 'landmarks' => []],
            ],
            'POST /{subdomain}/vendor-map/occupants/{occupant}/{action}' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'occupant' => $its->hash('claim'), 'action' => 'approve'], 'json' => true],
            'POST /{subdomain}/vendor-map/approve-all' => $map(),
            'POST /{subdomain}/vendor-map/move' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub()], 'with' => ['occupant' => $its->hash('stall'), 'spot' => $its->spots[2]], 'json' => true],
            'POST /{subdomain}/vendor-map/day-vendor' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub()], 'with' => ['spot' => $its->spots[3], 'date' => self::day(), 'name' => 'Pop Up'], 'json' => true],
            'POST /{subdomain}/vendor-map/cancel-day' => $map(['date' => self::day(), 'reason' => 'weather']),
            'POST /{subdomain}/vendor-map/reopen-day' => fn (World $at, World $its) => [
                'to' => ['subdomain' => $at->sub()], 'with' => ['date' => self::day()], 'json' => true,
                'first' => fn () => app(CancelMarketDay::class)->handle($its->map->fresh(), self::day(), 'weather'),
            ],
            'POST /{subdomain}/vendor-map/link' => $map(['action' => 'rotate']),
            'POST /{subdomain}/vendor-map/layouts' => $map(['name' => 'Winter']),
            'POST /{subdomain}/vendor-map/layouts/{layout}/use' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'layout' => $its->hash('layout')], 'with' => ['clear_vendors' => 1], 'json' => true],
            'DELETE /{subdomain}/vendor-map/layouts/{layout}' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'layout' => $its->hash('layout')], 'json' => true],

            'GET /{subdomain}/vendor-map/design' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub()], 'gives' => $its->secret('stall')],
            'GET /{subdomain}/vendor-map/structure' => $map([], ['gives' => '"spots"']),
            'GET /{subdomain}/vendor-map/day' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub()], 'gives' => [$its->secret('claimant'), '5550001111']],
            'GET /{subdomain}/vendor-map/draft' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub()], 'gives' => $its->hash('draft')],
            'GET /{subdomain}/vendor-map/private/{kind}/{id}/{index?}' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'kind' => 'claim', 'id' => $its->hash('claim')], 'gives' => $its->secret('photo')],
            'GET /{subdomain}/vendor-map/sign' => fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'gives' => 'id="vm-sign-print"'],
            'GET /{subdomain}/vendor-map/sign.png' => $map([], ['gives' => 'PNG']),
        ];
    }
}
