<?php

namespace Tests\Feature\Characterization;

use App\Models\GalleryImage;
use App\Models\Role;
use App\View\Schedules\ScheduleLook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins how a schedule's guest pages look, ahead of the move of Role's page-look methods
 * (REFACTOR_PLAN.md P-B group V): how a stored header style, list animation and event layout are
 * normalised and what the address may ask instead, whether the background is configured, how custom
 * CSS is read for a rule that styles the page's own background (the cases GuestBackgroundLayerTest
 * leaves open), when the
 * gallery shows, which venues the logo wall leaves out, how sponsors and their logos are read, the
 * labels an owner may rename and the sponsors panel's background.
 */
class ScheduleLookCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function look(array $attrs): Role
    {
        return (new Role)->forceFill($attrs);
    }

    private function asking(array $query): void
    {
        $this->app->instance('request', Request::create('/', 'GET', $query));
    }

    public function test_the_header_style(): void
    {
        $this->assertSame('banner', (new ScheduleLook($this->look(['header_style' => 'banner'])))->headerStyle());
        $this->assertSame('compact', (new ScheduleLook($this->look(['header_style' => 'compact'])))->headerStyle());
        $this->assertSame('compact', (new ScheduleLook($this->look(['header_style' => 'minimal'])))->headerStyle());
        $this->assertSame('banner', (new ScheduleLook($this->look(['header_style' => 'junk'])))->headerStyle());
        $this->assertSame('banner', (new ScheduleLook($this->look(['header_style' => null])))->headerStyle());
    }

    public function test_the_list_animation_and_the_event_layout(): void
    {
        $this->assertSame('deal', (new ScheduleLook($this->look(['list_animation' => 'deal'])))->listAnimation());
        $this->assertSame('none', (new ScheduleLook($this->look(['list_animation' => 'junk'])))->listAnimation());
        $this->assertSame('none', (new ScheduleLook($this->look(['list_animation' => null])))->listAnimation());

        $this->assertSame('list', (new ScheduleLook($this->look(['event_layout' => 'list'])))->eventLayout());
        $this->assertSame('calendar', (new ScheduleLook($this->look(['event_layout' => 'grid'])))->eventLayout());
        $this->assertSame('calendar', (new ScheduleLook($this->look(['event_layout' => 'junk'])))->eventLayout());
        $this->assertSame('calendar', (new ScheduleLook($this->look(['event_layout' => null])))->eventLayout());

        $this->assertSame('deal', (new ScheduleLook($this->look(['list_animation' => 'deal'])))->activeListAnimation());
        $this->assertSame('list', $this->look(['event_layout' => 'list'])->activeEventLayout());

        $this->asking(['list_animation' => 'shine', 'layout' => 'calendar']);
        $this->assertSame('shine', (new ScheduleLook($this->look(['list_animation' => 'deal'])))->activeListAnimation());
        $this->assertSame('calendar', $this->look(['event_layout' => 'list'])->activeEventLayout());
    }

    public function test_whether_a_background_is_configured(): void
    {
        $this->assertTrue((new ScheduleLook($this->look(['background' => 'gradient', 'background_colors' => '#000000, #ffffff'])))->hasConfiguredBackground());
        $this->assertFalse((new ScheduleLook($this->look(['background' => 'gradient', 'background_colors' => ''])))->hasConfiguredBackground());
        $this->assertTrue((new ScheduleLook($this->look(['background' => 'solid', 'background_color' => '#123456'])))->hasConfiguredBackground());
        $this->assertFalse((new ScheduleLook($this->look(['background' => 'solid', 'background_color' => ''])))->hasConfiguredBackground());
        $this->assertTrue((new ScheduleLook($this->look(['background' => 'image', 'background_image' => 'Calm'])))->hasConfiguredBackground());
        $this->assertTrue((new ScheduleLook($this->look(['background' => 'image', 'background_image_url' => 'mine.png'])))->hasConfiguredBackground());
        $this->assertFalse((new ScheduleLook($this->look(['background' => 'image'])))->hasConfiguredBackground());
        $this->assertTrue((new ScheduleLook($this->look(['background' => 'aurora'])))->hasConfiguredBackground());
        $this->assertFalse((new ScheduleLook($this->look(['background' => 'junk'])))->hasConfiguredBackground());
        $this->assertFalse((new ScheduleLook($this->look(['background' => null])))->hasConfiguredBackground());
    }

    public function test_how_custom_css_is_read(): void
    {
        config(['app.hosted' => false]);

        // A single-quoted string is read past whole, as a double-quoted one is.
        $this->assertTrue((new ScheduleLook($this->look(['custom_css' => ".x::after{content:'}'}html{background:red}"])))->customCssStylesPageBackground());
        $this->assertFalse((new ScheduleLook($this->look(['custom_css' => ".x::after{content:'}body{background:red}'}"])))->customCssStylesPageBackground());

        // A comment left open runs to the end of the text, as in a browser.
        $this->assertFalse((new ScheduleLook($this->look(['custom_css' => '/* left open body{background:red}'])))->customCssStylesPageBackground());

        // A declaration straight inside an at-rule is no rule's, whatever its prelude says.
        $this->assertFalse((new ScheduleLook($this->look(['custom_css' => '@media print, body { background: red; }'])))->customCssStylesPageBackground());

        // An element whose name only starts like the page's is not the page.
        $this->assertFalse((new ScheduleLook($this->look(['custom_css' => 'body-wrap { background: red; }'])))->customCssStylesPageBackground());
        $this->assertFalse((new ScheduleLook($this->look(['custom_css' => 'html2 { background: red; }'])))->customCssStylesPageBackground());

        // Only a background property counts, never a custom property or a value that names one.
        $this->assertFalse((new ScheduleLook($this->look(['custom_css' => 'body { --page-background: red; }'])))->customCssStylesPageBackground());
        $this->assertFalse((new ScheduleLook($this->look(['custom_css' => 'body { transition: background 1s; }'])))->customCssStylesPageBackground());

        // Any selector of a list may name the page, the first as well as the last.
        $this->assertTrue((new ScheduleLook($this->look(['custom_css' => 'body, .card { background: red; }'])))->customCssStylesPageBackground());

        // A closed rule is no parent of the next one.
        $this->assertFalse((new ScheduleLook($this->look(['custom_css' => 'body { color: red; } & { background: red; }'])))->customCssStylesPageBackground());
    }

    public function test_the_address_bar_colour(): void
    {
        $this->assertSame('#112233', (new ScheduleLook($this->look(['accent_color' => '#112233'])))->manifestThemeColor());
        $this->assertNull((new ScheduleLook($this->look(['accent_color' => ''])))->manifestThemeColor());
    }

    public function test_when_the_gallery_shows(): void
    {
        config(['app.hosted' => false]);

        // Unsaved: never, whatever is loaded.
        $unsaved = $this->look(['type' => 'venue']);
        $unsaved->setRelation('galleryImages', collect([new GalleryImage]));
        $this->assertFalse((new ScheduleLook($unsaved))->showsGallery());

        $role = $this->createRole($this->createOwner());
        $this->assertFalse((new ScheduleLook($role))->showsGallery(), 'no photos, asked of the database');

        $role->setRelation('galleryImages', collect());
        $this->assertFalse((new ScheduleLook($role))->showsGallery(), 'no photos, as loaded');
        $role->setRelation('galleryImages', collect([new GalleryImage]));
        $this->assertTrue((new ScheduleLook($role))->showsGallery(), 'photos, as loaded');

        $free = $this->createFreeRole();
        $free->setRelation('galleryImages', collect([new GalleryImage]));
        $this->assertFalse((new ScheduleLook($free))->showsGallery(), 'a free plan keeps its photos hidden');
    }

    public function test_the_logo_wall_leaves_out_a_venue_with_an_empty_picture(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createRole($owner, 'curator', ['header_image' => 'logos']);
        $shown = $this->createRole($owner, 'venue', ['name' => 'Shown', 'profile_image_url' => 'demo_wall_shown.jpg']);
        $blank = $this->createRole($owner, 'venue', ['name' => 'Blank', 'profile_image_url' => '']);
        $event = $this->createEvent($curator);
        $event->roles()->attach($shown->id, ['is_accepted' => true]);
        $event->roles()->attach($blank->id, ['is_accepted' => true]);

        $this->assertSame([$shown->id], (new ScheduleLook($curator->fresh()))->logoWallRoles()->pluck('id')->all());
    }

    public function test_how_sponsors_are_read(): void
    {
        config(['filesystems.default' => 'local', 'app.hosted' => false]);
        $sponsors = json_encode([
            ['name' => 'Demo', 'logo' => 'demo_logo.png'],
            ['name' => 'Ours', 'name_en' => 'Ours EN', 'logo' => 'sponsor.png'],
            ['name' => 'None'],
            ['logo' => ''],
        ]);
        $role = $this->look(['sponsor_logos' => $sponsors, 'show_sponsors' => true]);

        $read = (new ScheduleLook($role))->getSponsorLogos();
        $this->assertSame(url('/images/demo/demo_logo.png'), $read[0]['logo_url']);
        $this->assertSame(url('/storage/sponsor.png'), $read[1]['logo_url']);
        $this->assertSame('', $read[2]['logo_url']);
        $this->assertSame('Ours', $read[1]['display_name']);
        $this->assertSame('None', $read[2]['display_name']);
        $this->assertSame('', $read[3]['display_name']);
        $this->assertSame($read, (new ScheduleLook($role))->shownSponsorLogos());

        session(['translate' => true]);
        $this->assertSame('Ours EN', (new ScheduleLook($role))->getSponsorLogos()[1]['display_name']);
        $this->assertSame('Demo', (new ScheduleLook($role))->getSponsorLogos()[0]['display_name']);

        config(['filesystems.default' => 'do_spaces', 'app.hosted' => true]);
        $this->assertSame('https://eventschedule.nyc3.cdn.digitaloceanspaces.com/sponsor.png', (new ScheduleLook($role))->getSponsorLogos()[1]['logo_url']);
        config(['filesystems.default' => 's3']);
        $this->assertSame('sponsor.png', (new ScheduleLook($role))->getSponsorLogos()[1]['logo_url']);

        $this->assertSame([], (new ScheduleLook($this->look(['sponsor_logos' => null])))->getSponsorLogos());
        $this->assertSame([], (new ScheduleLook($this->look(['sponsor_logos' => '"junk"'])))->getSponsorLogos());
        $this->assertSame([], (new ScheduleLook($this->look(['sponsor_logos' => $sponsors, 'show_sponsors' => false])))->shownSponsorLogos());
        $this->assertSame(count($read), count((new ScheduleLook($this->look(['sponsor_logos' => $sponsors, 'show_sponsors' => null])))->shownSponsorLogos()));
    }

    public function test_the_labels_an_owner_may_rename(): void
    {
        $labels = ScheduleLook::getCustomizableLabels();
        $this->assertCount(42, $labels);
        $this->assertSame('Lineup', $labels['lineup']);
        $this->assertSame('Venue', $labels['venue']);

        $role = $this->look(['custom_labels' => [
            'events' => ['value' => 'Shows', 'value_en' => 'Shows EN'],
            'venue' => ['value' => '', 'value_en' => ''],
            'our_sponsors' => ['value' => 'Friends'],
        ]]);
        $this->assertSame('Shows', $role->customLabel('events'));
        $this->assertSame(__('messages.venue'), $role->customLabel('venue'));
        $this->assertSame(__('messages.follow'), $role->customLabel('follow'));
        $this->assertSame('Friends', (new ScheduleLook($role))->translatedSponsorSectionTitle());

        session(['translate' => true]);
        $this->assertSame('Shows EN', $role->customLabel('events'));
    }

    public function test_the_lineup_label_is_the_operators_word_unless_renamed(): void
    {
        $dir = storage_path('framework/testing/lang-'.Str::random(8));
        File::ensureDirectoryExists($dir.'/en');
        File::put($dir.'/en/messages.php', "<?php\nreturn ['talent' => 'Artist'];\n");
        config(['app.lang_overrides_path' => $dir]);

        try {
            $this->assertSame('Artist', $this->look(['custom_labels' => []])->customLabel('lineup'));
            $this->assertSame('Vendors', $this->look(['custom_labels' => ['lineup' => ['value' => 'Vendors']]])->customLabel('lineup'));
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_the_sponsors_panel_background(): void
    {
        $this->assertSame('transparent', (new ScheduleLook($this->look(['sponsor_background_color' => 'transparent'])))->sponsorBackground());
        $this->assertSame('#A1b2C3', (new ScheduleLook($this->look(['sponsor_background_color' => '#A1b2C3'])))->sponsorBackground());
        $this->assertNull((new ScheduleLook($this->look(['sponsor_background_color' => 'red'])))->sponsorBackground());
        $this->assertNull((new ScheduleLook($this->look(['sponsor_background_color' => '#123'])))->sponsorBackground());
        $this->assertNull((new ScheduleLook($this->look(['sponsor_background_color' => null])))->sponsorBackground());
    }
}
