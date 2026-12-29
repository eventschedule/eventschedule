<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Models\VendorMap;
use App\Models\VendorMapDraft;
use App\Models\VendorMapOccupant;
use App\Services\Media\ImageUtils;
use App\Services\VendorMaps\VendorMapImages;
use App\Services\VendorMaps\VendorMapStructure;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What a schedule's editors do to their vendor map, as rows: setting it up and the market's own event
 * (App\Actions\VendorMaps\SetUpVendorMap), a market day called off or on again (CancelMarketDay,
 * ReopenMarketDay), and the designer's picture (SaveVendorMapDesign). Beside VendorMapTest and
 * VendorMapLayoutsTest, which hold the map itself. All names are made up.
 */
class VendorMapEditorCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $market;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-23 09:00:00', 'America/New_York')); // a Monday
        $this->owner = $this->createOwner();
        $this->market = $this->createRole($this->owner, 'venue', ['name' => 'Riverside Market', 'timezone' => 'America/New_York']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function post_(string $route, array $data = [], ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->owner)->postJson(route($route, ['subdomain' => $this->market->subdomain]), $data);
    }

    private function map(array $event = []): VendorMap
    {
        $event = $this->createEvent($this->market, $event + [
            'name' => 'Friday market', 'creator_role_id' => $this->market->id, 'duration' => 6,
            'starts_at' => '2026-11-27 13:00:00', 'days_of_week' => '0000010', 'recurring_frequency' => 'weekly',
        ]);

        return VendorMap::create(['role_id' => $this->market->id, 'kind' => 'market', 'event_id' => $event->id]);
    }

    /** What is asked at setup, and the event it makes: start in UTC, hours, weekdays, the way it ends. */
    public static function markets(): array
    {
        return [
            'nothing said but the day' => [['days' => [5]], ['Riverside Market', '2026-11-27 13:00:00', 6.0, '0000010', 'weekly', null, null]],
            'two days, from a date on, until a date' => [
                ['name' => ' Night market ', 'days' => [6, '3', 6], 'starts' => '18:00', 'ends' => '01:30', 'first_date' => '2026-12-04', 'last_date' => '2027-02-01'],
                ['Night market', '2026-12-05 23:00:00', 7.5, '0001001', 'weekly', 'on_date', '2027-02-01'],
            ],
            'the day it starts is one of them, as a form posts it' => [['days' => ['1']], ['Riverside Market', '2026-11-23 13:00:00', 6.0, '0100000', 'weekly', null, null]],
            'one day' => [['first_date' => '2026-12-04', 'starts' => '10:00', 'ends' => '12:00'], ['Riverside Market', '2026-12-04 15:00:00', 2.0, null, null, null, null]],
            'an expo of three days' => [['first_date' => '2026-12-04', 'last_date' => '2026-12-06', 'starts' => '10:00', 'ends' => '18:00'], ['Riverside Market', '2026-12-04 15:00:00', 56.0, null, null, null, null]],
        ];
    }

    #[DataProvider('markets')]
    public function test_setting_up_a_map_makes_the_markets_event(array $asked, array $expected): void
    {
        $this->post_('vendor_map.setup', ['kind' => 'market'] + $asked)->assertOk()->assertJsonPath('ok', true);

        $event = Event::sole();
        $this->assertSame($expected, [
            $event->name, $event->getRawOriginal('starts_at'), (float) $event->duration, $event->days_of_week,
            $event->getRawOriginal('recurring_frequency'), $event->getRawOriginal('recurring_end_type') === 'never' ? null : $event->getRawOriginal('recurring_end_type'), $event->getRawOriginal('recurring_end_value'),
        ]);
        $this->assertSame([$this->owner->id, $this->market->id], [$event->user_id, $event->creator_role_id]);
        $this->assertNotEmpty($event->slug);
        $this->assertSame([[$this->market->id, 1]], $event->roles()->get()->map(fn ($role) => [$role->id, (int) $role->pivot->is_accepted])->all());

        $map = VendorMap::sole();
        $this->assertSame([$this->market->id, 'market', true, $event->id], [$map->role_id, $map->kind, $map->enabled, $map->event_id]);
    }

    public function test_setting_up_a_map_for_an_event_there_is_or_for_none(): void
    {
        $this->actingAs($this->owner)->post(route('vendor_map.setup', ['subdomain' => $this->market->subdomain]), ['kind' => 'craft_fair'])
            ->assertRedirect(route('role.view_admin', ['subdomain' => $this->market->subdomain, 'tab' => 'vendor-map']));
        $this->assertSame(['craft_fair', null], [VendorMap::sole()->kind, VendorMap::sole()->event_id]);
        VendorMap::sole()->update(['enabled' => false]);

        $event = $this->createEvent($this->market, ['creator_role_id' => $this->market->id]);
        $this->post_('vendor_map.setup', ['kind' => 'market', 'event_id' => UrlUtils::encodeId($event->id), 'days' => [5]])->assertOk();
        $this->assertSame(['market', $event->id, true], [VendorMap::sole()->kind, VendorMap::sole()->event_id, VendorMap::sole()->enabled]);
        $this->assertSame(1, Event::count(), 'an event chosen, so none made');

        // One of another schedule's: refused before anything is written.
        VendorMap::query()->delete();
        $theirs = $this->createEvent($this->createRole($this->createOwner(), 'venue'));
        $this->post_('vendor_map.setup', ['kind' => 'market', 'event_id' => UrlUtils::encodeId($theirs->id)])->assertStatus(422)->assertJsonValidationErrors(['event_id' => __('messages.vm_event_not_yours')]);
        $this->post_('vendor_map.setup', ['kind' => 'market'], $this->createOwner())->assertForbidden();
        $this->assertSame(0, VendorMap::count());
    }

    public function test_what_the_tab_changes(): void
    {
        $map = $this->map();
        $map->forceFill(['cancelled_days' => ['2026-11-27' => 'weather', '2026-12-04' => 'other']])->save();
        // On Fridays too, but for the fourth of December.
        $other = $this->createEvent($this->market, ['creator_role_id' => $this->market->id, 'starts_at' => '2026-11-27 13:00:00', 'days_of_week' => '0000010', 'recurring_frequency' => 'weekly', 'recurring_exclude_dates' => ['2026-12-04']]);

        $this->post_('vendor_map.settings', ['kind' => 'craft_fair', 'enabled' => false])->assertOk();
        $this->assertSame(['craft_fair', false, $map->event_id], [$map->fresh()->kind, $map->fresh()->enabled, $map->fresh()->event_id]);

        $this->post_('vendor_map.settings', ['event_id' => UrlUtils::encodeId($other->id)])->assertOk();
        $this->assertSame([$other->id, ['2026-11-27' => 'weather']], [$map->fresh()->event_id, $map->fresh()->cancelled_days]);

        $this->post_('vendor_map.settings', ['event_id' => null])->assertOk();
        $this->assertSame([null, ['2026-11-27' => 'weather']], [$map->fresh()->event_id, $map->fresh()->cancelled_days]);
    }

    public function test_a_weekly_day_is_called_off_and_on_again(): void
    {
        $map = $this->map(['recurring_exclude_dates' => ['2026-12-25']]);

        $this->post_('vendor_map.cancel_day', ['date' => '2026-12-04', 'reason' => 'weather'])->assertOk()->assertJsonPath('open', false)->assertJsonPath('cancelled', 'weather');
        $this->post_('vendor_map.cancel_day', ['date' => '2026-11-27'])->assertOk()->assertJsonPath('cancelled', 'other');
        $this->assertSame(['2026-12-25', '2026-12-04', '2026-11-27'], $map->event->fresh()->recurring_exclude_dates);
        $this->assertSame(['2026-11-27' => 'other', '2026-12-04' => 'weather'], $map->fresh()->cancelled_days);

        // Off already, or never a market day.
        foreach (['2026-12-04', '2026-11-28'] as $date) {
            $this->post_('vendor_map.cancel_day', ['date' => $date])->assertStatus(422)->assertJsonValidationErrors(['date' => __('messages.vm_not_open_that_day')]);
        }

        $this->post_('vendor_map.reopen_day', ['date' => '2026-12-04'])->assertOk()->assertJsonPath('open', true);
        $this->assertSame(['2026-12-25', '2026-11-27'], $map->event->fresh()->recurring_exclude_dates);
        $this->assertSame(['2026-11-27' => 'other'], $map->fresh()->cancelled_days);
    }

    public function test_the_last_sixty_reasons_are_kept(): void
    {
        $map = $this->map();
        $old = [];
        foreach (range(1, 60) as $i) {
            $old[Carbon::parse('2025-01-01')->addDays($i)->toDateString()] = 'other';
        }
        $map->forceFill(['cancelled_days' => $old])->save();

        $this->post_('vendor_map.cancel_day', ['date' => '2026-11-27', 'reason' => 'holiday'])->assertOk();

        $this->assertSame(array_slice($old, 1, null, true) + ['2026-11-27' => 'holiday'], $map->fresh()->cancelled_days);
    }

    /** A day of an expo is off on the map alone: the event has other days. Then on again. */
    public function test_a_day_of_an_expo_is_called_off_on_the_map_alone(): void
    {
        $map = $this->map(['days_of_week' => null, 'recurring_frequency' => null, 'duration' => 54]);

        $this->post_('vendor_map.cancel_day', ['date' => '2026-11-28'])->assertOk();
        $this->assertSame([[], ['2026-11-28' => 'other']], [(array) $map->event->fresh()->recurring_exclude_dates, $map->fresh()->cancelled_days]);

        $this->post_('vendor_map.reopen_day', ['date' => '2026-11-28'])->assertOk()->assertJsonPath('open', true);
        $this->assertSame([], (array) $map->fresh()->cancelled_days);
    }

    public function test_only_whoever_runs_the_event_calls_a_day_off(): void
    {
        $map = $this->map();
        // On the schedule's map still, and no longer the schedule's event.
        $elsewhere = $this->createRole($this->createOwner(), 'venue');
        Event::whereKey($map->event_id)->update(['creator_role_id' => $elsewhere->id, 'user_id' => $elsewhere->user_id]);

        foreach (['vendor_map.cancel_day', 'vendor_map.reopen_day'] as $route) {
            $this->post_($route, ['date' => '2026-11-27'])->assertForbidden();
            $map->update(['event_id' => null]);
            $this->post_($route, ['date' => '2026-11-27'])->assertForbidden();
        }
        $this->assertNull($map->fresh()->cancelled_days);
    }

    /** Two days called off at once, in two tabs. Until 2026-12-29 the first of them was forgotten. */
    #[DataProvider('dayRoutes')]
    public function test_two_days_at_once_are_both_kept(string $route, array $first, array $expected): void
    {
        $map = $this->map(['days_of_week' => null, 'recurring_frequency' => null, 'duration' => 78]);
        $map->forceFill(['cancelled_days' => $first])->save();
        $raced = false;
        DB::listen(function ($query) use (&$raced, $map, $first) {
            if (! $raced && str_starts_with($query->sql, 'select * from `vendor_maps`') && ! str_contains($query->sql, 'for update')) {
                $raced = true;
                DB::table('vendor_maps')->where('id', $map->id)->update(['cancelled_days' => json_encode($first + ['2026-11-28' => 'weather'])]);
            }
        });

        $this->post_($route, ['date' => '2026-11-29'])->assertOk();

        $this->assertTrue($raced);
        $this->assertSame($expected, $map->fresh()->cancelled_days);
    }

    public static function dayRoutes(): array
    {
        return [
            'called off' => ['vendor_map.cancel_day', [], ['2026-11-28' => 'weather', '2026-11-29' => 'other']],
            'on again' => ['vendor_map.reopen_day', ['2026-11-29' => 'other'], ['2026-11-28' => 'weather']],
        ];
    }

    private function saveDesign(VendorMap $map, array $data): void
    {
        $this->actingAs($this->owner)->putJson(route('vendor_map.save_structure', ['subdomain' => $this->market->subdomain]), VendorMapStructure::toArray($map->fresh()) + $data)->assertOk()->assertJsonPath('ok', true);
    }

    public function test_the_designers_picture(): void
    {
        Storage::fake(config('filesystems.default'));
        $disk = Storage::disk(config('filesystems.default'));
        $map = $this->map();
        $image = imagecreatetruecolor(400, 300);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        $photo = VendorMapImages::storePrivate($png, 'png');
        $pdf = VendorMapImages::storePrivate('%PDF', 'pdf');
        $draft = VendorMapDraft::create(['vendor_map_id' => $map->id, 'user_id' => $this->owner->id, 'images' => [$pdf, $photo], 'status' => 'done']);
        $hash = UrlUtils::encodeId($draft->id);
        $public = fn (string $path) => ImageUtils::storagePathFor(VendorMapImages::pictureName($path));

        // Nothing to keep: a file that is no picture, one that is not there, a draft that is gone or another map's.
        $elsewhere = VendorMap::create(['role_id' => $this->createRole($this->createOwner(), 'venue')->id, 'kind' => 'market']);
        $theirs = VendorMapDraft::create(['vendor_map_id' => $elsewhere->id, 'user_id' => $this->owner->id, 'images' => [$photo], 'status' => 'done']);
        foreach ([$hash.':0', $hash.':7', UrlUtils::encodeId(999999).':1', UrlUtils::encodeId($theirs->id).':0'] as $value) {
            $this->saveDesign($map, ['background_from_draft' => $value, 'background_public' => true]);
            $this->assertSame([null, false], [$map->fresh()->background_path, $map->fresh()->background_public]);
        }

        // Kept as the map's own copy, and private until its owner says otherwise.
        $this->saveDesign($map, ['background_from_draft' => $hash.':1']);
        $first = $map->fresh()->background_path;
        $this->assertNotSame($photo, $first);
        $this->assertSame([$png, false], [$disk->get($first), $map->fresh()->background_public]);

        $this->saveDesign($map, ['background_public' => true]);
        $this->assertTrue($map->fresh()->background_public);
        $disk->assertExists($public($first));

        // Another picture: the last one goes, its public copy too, and this one is private again.
        $this->saveDesign($map, ['background_from_draft' => $hash.':1']);
        $second = $map->fresh()->background_path;
        $this->assertFalse($map->fresh()->background_public);
        $disk->assertMissing($first);
        $disk->assertMissing($public($first));

        // The link's picture is drawn again with each save of a map that has a stall.
        $map->allSpots()->create(['label' => '1', 'x' => 20, 'y' => 20, 'w' => 60, 'h' => 40]);
        $this->saveDesign($map, []);
        $this->assertNotNull($map->fresh()->share_image_path);

        // A save that says nothing about it leaves it; off again takes the public copy down.
        $this->saveDesign($map, ['background_public' => true]);
        $this->saveDesign($map, []);
        $this->assertSame([$second, true], [$map->fresh()->background_path, $map->fresh()->background_public]);
        $this->saveDesign($map, ['background_public' => false]);
        $this->assertSame([$second, false], [$map->fresh()->background_path, $map->fresh()->background_public]);
        $disk->assertMissing($public($second));

        $this->saveDesign($map, ['background_public' => true]);
        $this->saveDesign($map, ['clear_background' => true]);
        $this->assertSame([null, false], [$map->fresh()->background_path, $map->fresh()->background_public]);
        $disk->assertMissing($second);
        $disk->assertMissing($public($second));
        $disk->assertExists($photo);
    }

    public function test_the_vendor_link_and_a_request_moved(): void
    {
        $map = $this->map();
        $this->post_('vendor_map.link', ['action' => 'make'])->assertOk();
        $token = $map->fresh()->claim_token;
        $this->post_('vendor_map.link', ['action' => 'make'])->assertOk();
        $this->assertSame($token, $map->fresh()->claim_token);
        $this->post_('vendor_map.link', ['action' => 'rotate'])->assertOk();
        $this->assertNotSame($token, $map->fresh()->claim_token);
        foreach (['close' => false, 'open' => true] as $action => $open) {
            $this->post_('vendor_map.link', ['action' => $action])->assertOk();
            $this->assertSame($open, $map->fresh()->claims_open);
        }
        $this->post_('vendor_map.link', ['action' => 'burn'])->assertStatus(422);

        $spots = array_map(fn ($label) => $map->allSpots()->create(['label' => $label, 'x' => 0, 'y' => 0, 'w' => 60, 'h' => 40]), ['1', '2']);
        $row = new VendorMapOccupant;
        $row->forceFill(['vendor_map_id' => $map->id, 'spot_id' => $spots[0]->id, 'event_date' => VendorMapOccupant::SEASON, 'kind' => 'present', 'status' => 'pending', 'placeholder_name' => 'Hilltop Honey'])->save();
        $this->post_('vendor_map.move', ['occupant' => UrlUtils::encodeId($row->id), 'spot' => $spots[1]->id])->assertOk();
        $this->assertSame([$spots[1]->id, 'pending'], [$row->fresh()->spot_id, $row->fresh()->status]);

        Role::whereKey($this->market->id)->update(['plan_type' => 'free', 'plan_expires' => now()->subDay()->format('Y-m-d'), 'trial_ends_at' => null]);
        config(['app.hosted' => true]);
        $this->post_('vendor_map.link', ['action' => 'close'])->assertForbidden();
    }
}
