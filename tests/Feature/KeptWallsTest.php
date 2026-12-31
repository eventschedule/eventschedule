<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Services\Marketing\DiscoveryWalls;
use App\Services\Marketing\KeptList;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The homepage's and /browse's choices are kept, and nobody waits for a new one: an old list is
 * shown while the next is made after the page has gone out. So an old list must never show what may
 * not be shown any more.
 */
class KeptWallsTest extends TestCase
{
    use CreatesScheduleData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-22 15:00', 'UTC'));
        config(['marketing.wall_cache_seconds' => 600]);
    }

    private function poster(string $name, array $attrs = [], ?Role $role = null): Event
    {
        $role ??= $this->createRole($this->createOwner(), 'venue', ['name' => 'Room for '.$name]);
        $event = $this->createEvent($role, $attrs + ['name' => $name, 'creator_role_id' => $role->id, 'flyer_image_url' => 'flyer.png']);
        $this->settleForTheHomepage();

        return $event->fresh();
    }

    /** @return array{0: list<string>, 1: list<string>} what the homepage and /browse are given */
    private function walls(): array
    {
        return [DiscoveryWalls::home()->pluck('name')->all(), DiscoveryWalls::browse(Carbon::now('UTC'))[0]->pluck('name')->all()];
    }

    /** What Laravel does once a page has gone out. */
    private function afterThePage(): void
    {
        app(DeferredCallbackCollection::class)->invoke();
    }

    public function test_the_visitor_after_a_new_event_does_not_wait_and_the_next_one_sees_it(): void
    {
        $this->poster('First Night');

        $this->assertSame([['First Night'], ['First Night']], $this->walls());

        $this->poster('Second Night');

        $this->assertSame([['First Night'], ['First Night']], $this->walls());
        $this->afterThePage();
        $this->assertSame([['First Night', 'Second Night'], ['First Night', 'Second Night']], $this->walls());
    }

    public function test_a_page_makes_the_new_list_after_it_has_gone_out(): void
    {
        $this->poster('First Night');
        $names = fn () => $this->get('/browse')->assertOk()->viewData('events')->pluck('name')->all();

        $this->assertSame(['First Night'], $names());
        $this->poster('Second Night');
        $this->assertSame(['First Night'], $names());
        $this->assertSame(['First Night', 'Second Night'], $names());
    }

    /** Written around the hooks, so the kept lists are current and hold the event. */
    #[DataProvider('taken')]
    public function test_an_old_list_never_shows_what_may_not_be_shown_any_more(\Closure $takeDown): void
    {
        $this->poster('Stays');
        $gone = $this->poster('Gone');
        $this->assertSame([['Stays', 'Gone'], ['Stays', 'Gone']], $this->walls());

        $takeDown($gone->id, $gone->creator_role_id);

        $this->assertSame([['Stays'], ['Stays']], $this->walls());
        DiscoveryWalls::outdate();
        $this->assertSame([['Stays'], ['Stays']], $this->walls());
    }

    public static function taken(): array
    {
        $event = fn (array $columns) => [fn (int $id) => DB::table('events')->where('id', $id)->update($columns)];
        $schedule = fn (array $columns) => [fn (int $id, int $role) => DB::table('roles')->where('id', $role)->update($columns)];

        return [
            'cancelled' => $event(['is_cancelled' => true]),
            'private' => $event(['is_private' => true]),
            'a draft again' => $event(['is_draft' => true]),
            'behind a password' => $event(['event_password' => 'secret']),
            'hidden by an admin' => $event(['is_hidden_from_discovery' => true]),
            'over' => $event(['starts_at' => '2026-12-22 08:00:00']),
            'deleted' => [fn (int $id) => DB::table('events')->where('id', $id)->delete()],
            'declined' => [fn (int $id) => DB::table('event_role')->where('event_id', $id)->update(['is_accepted' => false])],
            'its schedule deleted' => $schedule(['is_deleted' => true]),
            'its schedule unlisted' => $schedule(['is_unlisted' => true]),
            'its schedule hidden by an admin' => [fn (int $id, int $role) => DB::table('discovery_hidden_schedules')->insert(['role_id' => $role])],
        ];
    }

    public function test_an_event_that_ends_leaves_a_list_that_is_hours_old(): void
    {
        $this->poster('Tonight', ['starts_at' => '2026-12-22 18:00:00']);
        $this->poster('Next Week', ['starts_at' => '2026-12-29 18:00:00']);
        $this->assertSame([['Tonight', 'Next Week'], ['Tonight', 'Next Week']], $this->walls());

        $this->travelTo(Carbon::parse('2026-12-23 05:00', 'UTC'));

        $this->assertSame([['Next Week'], ['Next Week']], $this->walls());
    }

    /** Two servers with the same old list, each with a visitor. */
    #[DataProvider('stores')]
    public function test_one_process_makes_the_new_list(string $store): void
    {
        config(['cache.default' => $store, 'cache.stores.file.path' => $files = storage_path('framework/testing/kept-walls')]);
        Cache::flush();
        $made = 0;
        $read = function () use (&$made) {
            return KeptList::read('kept-walls', function () use (&$made) {
                return ['ids' => [++$made]];
            });
        };

        $this->assertSame(['ids' => [1]], $read());
        $this->assertSame(['ids' => [1]], $read());
        KeptList::outdate('kept-walls');
        $this->assertSame(['ids' => [1]], $read());
        $this->assertSame(['ids' => [1]], $read());
        $this->assertSame(1, $made, 'Made while a visitor waited');
        $this->afterThePage();
        $this->assertSame(2, $made);
        $this->assertSame(['ids' => [2]], $read());

        $this->travel(601)->seconds();
        $this->assertSame(['ids' => [2]], $read(), 'A list past its time is shown while the next is made');
        $this->afterThePage();
        $this->assertSame(['ids' => [3]], $read());

        Cache::flush();
        app('files')->deleteDirectory($files);
    }

    public static function stores(): array
    {
        return ['a selfhosted install' => ['file'], 'several servers' => ['database']];
    }

    public function test_a_save_while_the_list_is_being_made_has_it_made_once_more(): void
    {
        $made = [];
        $read = function (?\Closure $meanwhile = null) use (&$made) {
            return KeptList::read('kept-walls', function () use (&$made, $meanwhile) {
                $made[] = count($made);
                $meanwhile && $meanwhile();

                return ['ids' => $made];
            });
        };

        $read(fn () => KeptList::outdate('kept-walls'));
        $read();
        $this->afterThePage();
        $this->assertSame(['ids' => [0, 1]], $read());
        $this->afterThePage();
        $this->assertCount(2, $made, 'Nothing changed since');
    }

    public function test_a_save_no_wall_can_show_leaves_the_lists_as_they_are(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $this->poster('Stays', [], $role);
        $this->walls();
        $current = fn () => Cache::has(DiscoveryWalls::wallCacheKey()) && Cache::has(DiscoveryWalls::browseCacheKey());

        $booking = $this->createEvent($role, ['name' => 'Booking', 'is_private' => true]);
        $draft = $this->createEvent($role, ['name' => 'Plan', 'is_draft' => true]);
        $booking->fill(['name' => 'Booking moved'])->save();
        $draft->delete();
        $this->assertTrue($current());

        $booking->forceFill(['is_private' => false])->save();
        $this->assertFalse($current(), 'Published');

        $this->walls();
        $this->afterThePage();
        $this->assertTrue($current());
        $booking->forceFill(['is_private' => true])->save();
        $this->assertFalse($current(), 'Taken down, so its place is another\'s');
    }

    public function test_an_admins_hide_and_unhide_are_seen_on_the_next_page(): void
    {
        $this->poster('Stays');
        $event = $this->poster('Comes And Goes');
        $names = fn () => $this->get('/browse')->assertOk()->viewData('events')->pluck('name')->all();
        $this->actingAs($this->createOwner(admin: true))->withSession(['admin_password_confirmed_at' => now()->timestamp]);
        $press = fn (int $hide) => $this->post(route('marketing.discovery.toggle', $event->hashedId()), ['hide' => $hide])->assertRedirect();

        $this->assertSame(['Stays', 'Comes And Goes'], $names());
        $press(1);
        $this->assertSame(['Stays'], $names());
        $press(0);
        $this->assertSame(['Stays', 'Comes And Goes'], $names());
    }
}
