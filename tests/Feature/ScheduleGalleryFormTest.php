<?php

namespace Tests\Feature;

use App\Models\GalleryImage;
use App\Models\Role;
use App\Models\User;
use App\Services\Media\GalleryUtils;
use App\Services\Media\ImageUtils;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form draws for its photo gallery (Page content > Gallery) and hands the gallery editor's
 * island: the editor and its mode (edit on a paid plan; the photos kept but hidden after a downgrade; nothing
 * but the upsell on a free plan with no photos, where no editor is started), and what the editor starts from
 * (the address photos are uploaded to, the draft token they are uploaded under, the limits, the photos and the
 * ids the page knew); each as stored, and as the page posted them after a save the server refused for another
 * field. The island is read whichever way it is printed: as keys of its own, or inside one setup object. The
 * editor itself is driven in a browser by tests/Browser/ScheduleGalleryJourneyTest.
 */
class ScheduleGalleryFormTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const TOKEN = 'abcdefabcdefabcdefabcdefabcdef12';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));
    }

    private function image(Role $role, array $attrs = []): GalleryImage
    {
        $filename = 'gallery_'.strtolower(Str::random(32)).'.jpg';
        Storage::put(ImageUtils::storagePathFor($filename), 'bytes');

        return GalleryImage::create($attrs + ['role_id' => $role->id, 'user_id' => $this->owner->id, 'filename' => $filename, 'width' => 1200, 'height' => 800]);
    }

    private function page(Role $role, array $old = []): string
    {
        return $this->actingAs($this->owner)->withSession($old ? ['_old_input' => $old] : [])
            ->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
    }

    /** The island's gallery values, printed as keys of their own or inside `gallerySetup`. */
    private function island(string $html): array
    {
        $island = substr($html, strpos($html, 'window.RoleEditConfig = {'));
        $island = substr($island, 0, strpos($island, '</script>'));
        if (preg_match('/^\s*gallerySetup: (\{.*\}),$/m', $island, $m)) {
            $setup = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
            $t = $setup['t'] ?? [];
            unset($setup['t']);

            return $setup + ['t' => $t];
        }
        $values = [];
        foreach (['galleryOn', 'uploadUrl', 'draftToken', 'csrf', 'max', 'maxBytes', 'initialImages', 'knownIds'] as $key) {
            if (preg_match('/^\s*(?:get )?'.$key.'(?:\(\) \{ return |: )(.*?)(?:; \})?,$/m', $island, $m)) {
                $values[$key] = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
            }
        }
        $t = [];
        foreach (['gallery_unsaved_schedule', 'gallery_finishing'] as $key) {
            if (preg_match('/^\s*'.$key.': (.*),$/m', $island, $m)) {
                $t[$key] = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
            }
        }

        return $values + ['t' => $t];
    }

    /** The number of photos the row's line says before the editor is started (the island's summary words). */
    private function counted(string $html): int
    {
        $this->assertSame(1, preg_match('/get summaryWords\(\) \{ return (\{.*\}); \},$/m', $html, $m));

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR)['gallery_count'];
    }

    /** The editor's mount and its mode, as drawn. */
    private function editor(string $html): ?string
    {
        if (! preg_match('/<div id="gallery-editor-app">\s*<gallery-editor :store="galleryStore" mode="([a-z]+)" :unsaved-label="galleryUnsavedLabel"><\/gallery-editor>/', $html, $m)) {
            return null;
        }

        return $m[1];
    }

    public function test_a_paid_schedule_starts_the_editor_with_its_photos(): void
    {
        $this->owner = $this->createOwner();
        $role = $this->createRole($this->owner, 'venue');
        $one = $this->image($role, ['caption' => 'Stage & <lights>', 'sort_order' => 1]);
        $two = $this->image($role, ['credit' => 'Sam', 'sort_order' => 2]);
        $html = $this->page($role);

        $this->assertSame('edit', $this->editor($html));
        $island = $this->island($html);
        $this->assertTrue($island['galleryOn']);
        $this->assertSame(route('gallery.upload', ['subdomain' => $role->subdomain]), $island['uploadUrl']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $island['draftToken']);
        $this->assertSame(csrf_token(), $island['csrf']);
        $this->assertSame(GalleryUtils::maxImages(), $island['max']);
        $this->assertSame(GalleryUtils::maxUploadBytes(), $island['maxBytes']);
        $this->assertSame([$one->fresh()->toEditorArray(), $two->fresh()->toEditorArray()], $island['initialImages']);
        $this->assertSame([UrlUtils::encodeId($one->id), UrlUtils::encodeId($two->id)], $island['knownIds']);
        $this->assertSame(['gallery_unsaved_schedule' => __('messages.gallery_unsaved_schedule'), 'gallery_finishing' => __('messages.gallery_finishing')], $island['t']);
        $this->assertSame(1, substr_count($html, 'id="gallery-editor-app"'));
        $this->assertSame(2, $this->counted($html), 'the row\'s line counts the stored photos');
        $this->assertStringContainsString('window.EsGallery', $html, 'the editor\'s component is on the page');

        // A second visit is a new draft token.
        $this->assertNotSame($island['draftToken'], $this->island($this->page($role))['draftToken']);
    }

    public function test_a_refused_save_starts_it_with_the_photos_as_posted(): void
    {
        $this->owner = $this->createOwner();
        $role = $this->createRole($this->owner, 'venue');
        $one = $this->image($role);
        $two = $this->image($role);
        $draft = $this->image($role, ['draft_token' => self::TOKEN]);

        // The draft first, the second photo with a caption, the first taken off; the page knew only the first.
        $island = $this->island($this->page($role, [
            'gallery_images' => json_encode([['id' => UrlUtils::encodeId($draft->id)], ['id' => UrlUtils::encodeId($two->id), 'caption' => 'Late show']]),
            'gallery_draft_token' => self::TOKEN,
            'gallery_known_ids' => json_encode([UrlUtils::encodeId($one->id)]),
        ]));
        $this->assertSame(self::TOKEN, $island['draftToken']);
        $this->assertSame([UrlUtils::encodeId($draft->id), UrlUtils::encodeId($two->id)], array_column($island['initialImages'], 'id'));
        $this->assertSame(['', 'Late show'], array_column($island['initialImages'], 'caption'));
        $this->assertSame([UrlUtils::encodeId($one->id)], $island['knownIds']);
    }

    public function test_a_free_schedule_has_the_upsell_or_its_hidden_photos(): void
    {
        $this->owner = $this->createOwner();
        $free = $this->createFreeRole($this->owner, 'venue');
        $this->assertFalse($free->fresh()->isPro());

        // No photos: the upsell, and no editor is started.
        $html = $this->page($free);
        $this->assertNull($this->editor($html));
        $island = $this->island($html);
        $this->assertFalse($island['galleryOn']);
        $this->assertArrayNotHasKey('uploadUrl', $island);
        $this->assertArrayNotHasKey('initialImages', $island);
        $this->assertStringNotContainsString('window.EsGallery', $html);

        // Photos kept from a paid plan: the editor, in its downgraded mode.
        $kept = $this->image($free);
        $html = $this->page($free);
        $this->assertSame('downgraded', $this->editor($html));
        $island = $this->island($html);
        $this->assertTrue($island['galleryOn']);
        $this->assertSame([UrlUtils::encodeId($kept->id)], array_column($island['initialImages'], 'id'));
        $this->assertSame(1, $this->counted($html));
        $this->assertStringContainsString(e(trans_choice('messages.gallery_hidden_body', 1, ['count' => 1])), $html, 'the banner counts the hidden photos');
    }
}
