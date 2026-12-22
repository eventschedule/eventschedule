<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\GuestPageSetting;
use App\Models\Role;
use App\Services\GuestPages\PageDesign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A page design is a folder (docs/PAGE_DESIGNS.md): what every one of them must keep, and that one
 * can be added and taken away without touching anything else.
 */
class PageDesignTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private ?string $folder = null;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        if ($this->folder) {
            File::deleteDirectory($this->folder);
        }
        parent::tearDown();
    }

    /** @return array{Role, Event} */
    private function schedule(): array
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['name' => 'Harbour Hall']);
        $event = $this->createEvent($role, ['name' => 'Winter <b>Song</b> & Supper', 'creator_role_id' => $role->id, 'short_description' => 'Bring a friend.']);

        return [$role, $event];
    }

    /** A folder of views outside the app's own, so tests running beside this one never see it. */
    private function addDesign(string $key, array $files): void
    {
        $this->folder = sys_get_temp_dir().'/page-design-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->folder.'/designs/'.$key);
        foreach ($files as $name => $contents) {
            File::put($this->folder.'/designs/'.$key.'/'.$name, $contents);
        }
        config(['view.paths' => [...config('view.paths'), $this->folder]]);
        view()->addLocation($this->folder);
    }

    public function test_every_design_keeps_what_both_pages_promise(): void
    {
        [$role, $event] = $this->schedule();

        foreach (array_keys(PageDesign::choices()) as $key) {
            GuestPageSetting::store($role, ['page_design' => $key]);

            $page = $this->get($role->getGuestUrl())->assertOk()->getContent();
            $this->assertSame(1, substr_count($page, '<h1'), $key);
            $this->assertMatchesRegularExpression('~<h1[^>]*>.*?Harbour.*?Hall.*?</h1>~s', $page, $key);

            $page = $this->get($event->getGuestUrl($role->subdomain))->assertOk()->getContent();
            $this->assertSame(1, substr_count($page, '<h1'), $key);
            $this->assertSame(1, substr_count($page, 'id="gp-event-title"'), $key);
            $this->assertSame(1, substr_count($page, 'id="gp-event-short-description"'), $key);
            $this->assertSame(1, substr_count($page, 'data-event-dateline'), $key);
            $this->assertStringNotContainsString('<b>Song</b>', $page, $key);
            $this->assertSame($key !== PageDesign::CLASSIC, str_contains($page, 'gk-event-page gk-'.$key), $key);
        }
    }

    public function test_every_folder_is_a_design_and_every_view_a_slot_or_a_part_of_one(): void
    {
        foreach (File::directories(resource_path('views/designs')) as $folder) {
            $key = basename($folder);
            $this->assertTrue(PageDesign::exists($key), "{$key} has no design.php, or a name the column cannot hold");

            $views = implode('', array_map(File::get(...), glob($folder.'/*.blade.php')));
            foreach (glob($folder.'/*.blade.php') as $file) {
                $view = basename($file, '.blade.php');
                $this->assertTrue(
                    in_array($view, PageDesign::SLOTS, true) || str_contains($views, "designs.{$key}.{$view}'"),
                    "designs/{$key}/{$view} is no slot of PageDesign::SLOTS and nothing includes it"
                );
            }
            if ($palette = PageDesign::paletteOf($key)) {
                $this->assertContains($palette[0], ['light', 'dark']);
                $this->assertCount(6, preg_grep('/^#[0-9a-f]{6}$/i', array_slice($palette, 1)));
            }
        }
    }

    /** What an agent does on an install of its own: a folder, and nothing else. */
    public function test_a_folder_is_all_it_takes(): void
    {
        $this->addDesign('print', [
            'design.php' => "<?php return ['name' => 'Season programme', 'palette' => ['light', '#fffdf8', '#ffffff', '#f1ece0', '#14110c', '#3a352c', '#5c5648']];",
            'schedule-styles.blade.php' => '<style {!! nonce_attr() !!}>.gk-print { --season: 1; }</style>',
            'event-head.blade.php' => '<div data-print><h1 id="gp-event-title">{{ $eventName }}</h1></div>',
        ]);
        [$role, $event] = $this->schedule();
        $owner = $role->user;

        $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->assertSee('Season programme');
        $this->put(route('role.update', ['subdomain' => $role->subdomain]), [
            'name' => $role->name, 'email' => $role->email, 'timezone' => 'UTC', 'language_code' => 'en', 'address1' => '1 Test St',
            'new_subdomain' => $role->subdomain, 'page_design' => 'print',
        ])->assertSessionHasNoErrors();
        auth()->logout();

        $page = $this->get($role->getGuestUrl())->assertOk()->getContent();
        $this->assertStringContainsString('gk-sched relative z-10 gk-print"', $page);
        $this->assertStringContainsString('--season', $page);
        $this->assertStringContainsString('--gk-stage: #fffdf8;', $page);
        // The slots it left out are the page's own.
        $this->assertStringContainsString('class="gk-head-name', $page);

        $page = $this->get($event->getGuestUrl($role->subdomain))->assertOk()->getContent();
        $this->assertStringContainsString('data-print', $page);
        $this->assertStringNotContainsString('class="gk-ev-head"', $page);

        // Taken off the install, its schedules are the classic page again.
        config(['view.paths' => [resource_path('views')]]);
        $page = $this->get($role->getGuestUrl())->assertOk()->getContent();
        $this->assertStringNotContainsString('gk-print', $page);
        $this->assertSame(PageDesign::CLASSIC, PageDesign::of($role->fresh())->key);
    }

    /** ?design= and a backup are strangers' words: a path in one must not reach a file. */
    public function test_a_name_is_never_a_path(): void
    {
        foreach (['../lights', 'lights/../lights', 'LIGHTS', 'lights.sign', '', 'nosuch', 'paper', ['lights'], null, 7] as $key) {
            $this->assertFalse(PageDesign::exists($key), json_encode($key));
        }
    }

    /** An event is drawn as its schedule is, by its address too, and never in somebody else's frame. */
    public function test_an_event_is_drawn_in_its_schedules_design(): void
    {
        [$role, $event] = $this->schedule();
        $url = $event->getGuestUrl($role->subdomain);
        $lit = fn (string $address) => str_contains($this->get($address)->assertOk()->getContent(), 'data-lights=');

        $this->assertFalse($lit($url));
        $this->assertTrue($lit($url.(str_contains($url, '?') ? '&' : '?').'design=lights'));
        $this->assertFalse($lit($url), 'the preview was saved');

        GuestPageSetting::store($role, ['page_design' => 'lights']);
        $this->assertTrue($lit($url));
        $this->assertFalse($lit($url.(str_contains($url, '?') ? '&' : '?').'embed=true'));
    }
}
