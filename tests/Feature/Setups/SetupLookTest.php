<?php

namespace Tests\Feature\Setups;

use App\Models\GuestPageSetting;
use App\Models\SetupRequest;
use App\Services\Setups\SetupUploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;

/** What is shown before it goes live is what goes live: the copy on the setup's page wears the public page's own look (SetupLook). */
class SetupLookTest extends SetupTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['app.is_nexus' => true, 'app.is_testing' => true]);
    }

    /** @param  array<int, array{0: int, 1: int}>  $sizes */
    private function ready(array $sizes = [], array $says = []): SetupRequest
    {
        $this->says['setup.read'] = $says + $this->yoga();
        $files = array_map(fn (array $size, int $at) => UploadedFile::fake()->image("p$at.png", ...$size), $sizes, array_keys($sizes));
        $request = $this->build($this->request(with: ['pictures' => $files ? SetupUploads::keep($files) : null]));
        $this->assertSame(SetupRequest::READY, $request->status);

        return $request;
    }

    /** @return array<string, string> the custom properties of a block of CSS, the last of each, as the browser has it */
    private function properties(string $css): array
    {
        preg_match_all('/(--(?:gk-stage|es-accent|es-glow|aurora-(?!u:))[a-z0-9-]*):\s*([^;]+);/', $css, $found);

        return array_combine($found[1], array_map(trim(...), $found[2]));
    }

    /** @return array<string, string> */
    private function copy(SetupRequest $request, string $mode): array
    {
        preg_match('/<div class="inner" data-mode="(\w+)" style="([^"]+)"/', $this->get('/setup/'.$request->secret)->assertOk()->getContent(), $inner);
        $this->assertSame($mode, $inner[1]);

        return $this->properties(html_entity_decode($inner[2]));
    }

    /** @return array<string, string> what the public page's stylesheets give its body in that mode */
    private function page(SetupRequest $request, string $mode): array
    {
        $html = $this->get(route('role.view_guest', ['subdomain' => $request->role->subdomain]))->assertOk()->getContent();
        $has = [];
        preg_match_all('/([^{}<>]*)\{([^{}]*--(?:gk-stage|es-accent|aurora-ground)[^{}]*)\}/', $html, $rules, PREG_SET_ORDER);
        foreach ($rules as [, $selector, $body]) {
            $forDark = str_contains($selector, '.dark)') && ! str_contains($selector, ':not(.dark)');
            if (preg_match('/^\s*(:where\([^)]*(\(\.dark\))?\)\s*)?(html )?(body|\.gp-aurora|\.gp-bg)\s*$/', $selector) && (! $forDark || $mode === 'dark')) {
                $has = $this->properties($body) + $has;
            }
        }

        return $has;
    }

    public function test_the_copy_has_the_public_pages_ground_inks_accent_and_light(): void
    {
        $request = $this->ready();
        $copy = $this->copy($request, 'dark');
        $this->actingAs($request->user)->post('/setup/'.$request->secret.'/live')->assertSessionHasNoErrors();
        auth()->logout();
        $page = $this->page($request, 'dark');

        $this->assertGreaterThan(18, count($copy));
        ksort($copy);
        ksort($page);
        $this->assertSame($page, $copy);

        // A page style they picked since, light: the copy follows it.
        $request->role->forceFill(['background' => 'solid', 'background_color' => '#ffffff'])->save();
        GuestPageSetting::store($request->role, ['page_mode' => 'sand']);
        $copy = $this->copy($request->fresh(), 'light');
        $page = array_intersect_key($this->page($request->fresh(), 'light'), $copy);
        ksort($copy);
        ksort($page);
        $this->assertSame('#f6f4ef', $copy['--gk-stage']);
        $this->assertSame($page, $copy);
    }

    public function test_a_wide_photo_is_the_top_of_the_page(): void
    {
        $request = $this->ready([[300, 300], [1600, 900]], ['logo' => 1, 'header' => 2]);

        $this->assertNotEmpty($request->role->getAttributes()['header_image_url']);
        $this->assertEmpty($this->eventsOf($request->role)->sole()->flyer_image_url);
        $this->get('/setup/'.$request->secret)->assertSee('class="cover"', false)->assertSee(__('messages.describe_made_photo'));
    }

    /** @return array<string, array{0: int, 1: int}> */
    public static function small(): array
    {
        return ['held upright' => [1500, 2000], 'almost square' => [1600, 1300], 'wide and small' => [1100, 500]];
    }

    #[DataProvider('small')]
    public function test_a_photo_that_would_be_cut_or_blurred_up_there_is_the_picture_of_the_events(int $wide, int $high): void
    {
        $events = $this->yoga()['events'];
        $request = $this->ready([[300, 300], [$wide, $high], [400, 600]], ['logo' => 1, 'header' => 2, 'events' => [$events[0], ['name' => 'Open day', 'date' => '2027-02-06', 'time' => '12:00', 'picture' => 3]]]);

        $this->assertEmpty($request->role->getAttributes()['header_image_url']);
        $this->assertSame([null, 2], [$request->setup['header'], $request->setup['photo']]);
        $this->assertCount(2, array_unique($this->eventsOf($request->role)->pluck('flyer_image_url')->filter()->all()));
        $this->assertSame(['logo', 'photo', 'flyer'], array_column($request->pictures, 'used_as'));
        $this->get('/setup/'.$request->secret)->assertDontSee('class="cover"', false)
            ->assertSee('data-ref="photo"  id="made-photo"', false)->assertSee(__('messages.describe_made_photo_events'));
    }

    public function test_a_change_takes_a_picture_off_and_puts_another_on(): void
    {
        $request = $this->ready([[300, 300], [1600, 900], [1500, 2000]], ['logo' => 1, 'header' => 2]);
        $change = function (array $says) use ($request): void {
            $this->says['setup.change'] = $says;
            $request->forceFill(['status' => SetupRequest::CONFIRMED])->save();
            $this->assertSame(SetupRequest::READY, $this->build($request)->status);
        };

        $change(['clear' => [['field' => 'logo']], 'header' => 3]);
        $role = $request->role->fresh();
        $this->assertEmpty($role->getAttributes()['profile_image_url']);
        $this->assertEmpty($role->getAttributes()['header_image_url']);
        $this->assertNotEmpty($this->eventsOf($role)->sole()->flyer_image_url);

        $change(['clear' => [['field' => 'header']], 'logo' => 1]);
        $role = $request->role->fresh();
        $this->assertNotEmpty($role->getAttributes()['profile_image_url']);
        $this->assertEmpty($this->eventsOf($role)->sole()->flyer_image_url);
    }
}
