<?php

namespace Tests\Feature\Characterization;

use App\Models\EventPhoto;
use App\Services\Graphics\Designs\GridDesign;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Where a fan photo and a newsletter's picture are written, where the photo download reads them,
 * and the address the newsletter editor is handed, on the local disk and on another default disk,
 * pinned before the stored-file rule moved into App\Services\Storage\StoredFiles
 * (REFACTOR_PLAN.md lane 11).
 */
class StoredFileRestCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function disks(): array
    {
        return [
            'local' => ['local', 'public/'],
            's3' => ['s3', ''],
        ];
    }

    private function onDisk(string $disk): void
    {
        config(['filesystems.default' => $disk]);
        Storage::fake($disk);
    }

    #[DataProvider('disks')]
    public function test_a_fan_photo_is_written_where_stored_files_live_and_the_download_reads_it_there(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);

        $this->actingAs($owner)->post(route('event.submit_photo', [
            'subdomain' => $role->subdomain,
            'event_hash' => UrlUtils::encodeId($event->id),
        ]), ['photo' => UploadedFile::fake()->image('fan.jpg', 80, 60)]);

        $file = EventPhoto::where('event_id', $event->id)->sole()->getRawOriginal('photo_url');
        $this->assertMatchesRegularExpression('/^photo_[a-zA-Z0-9]{32}\.jpg$/', $file);
        Storage::assertExists($prefix.$file);

        Storage::put($prefix.'photo_known.jpg', 'known-bytes');
        EventPhoto::create(['event_id' => $event->id, 'user_id' => $owner->id, 'photo_url' => 'photo_known.jpg', 'is_approved' => true]);

        $response = $this->actingAs($owner)->get(route('event.download_photos', [
            'subdomain' => $role->subdomain,
            'event_hash' => UrlUtils::encodeId($event->id),
        ]))->assertOk();

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $contents = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $contents[] = $zip->getFromIndex($i);
        }
        $zip->close();
        $this->assertCount(2, $contents);
        $this->assertContains('known-bytes', $contents);
    }

    #[DataProvider('disks')]
    public function test_the_graphic_asks_for_its_header_picture_at_the_disks_own_address(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $role = $this->createRole($this->createOwner(), 'venue', ['background' => 'solid', 'background_color' => '#eeeeee']);
        $events = collect([$this->createEvent($role, ['name' => 'Opening night', 'starts_at' => '2026-11-01 20:00:00'])]);

        StoredFileRecordingGridDesign::$asked = [];
        new StoredFileRecordingGridDesign($role, $events, false, ['header_image_url' => 'graphic_header_abc.png']);
        new StoredFileRecordingGridDesign($role, $events, false, ['header_image_url' => 'https://example.com/header.png']);

        $this->assertSame(
            [$disk === 'local' ? url('/storage/graphic_header_abc.png') : Storage::url('graphic_header_abc.png'), 'https://example.com/header.png'],
            array_values(array_filter(StoredFileRecordingGridDesign::$asked, fn ($url) => str_contains($url, 'header')))
        );
    }

    #[DataProvider('disks')]
    public function test_a_newsletter_picture_is_written_and_its_address_comes_from_the_disk(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $owner = $this->createOwner();
        $role = $this->createRole($owner);

        $url = $this->actingAs($owner)->postJson(route('newsletter.upload_image', ['role_id' => UrlUtils::encodeId($role->id)]), [
            'image' => UploadedFile::fake()->image('banner.png', 600, 200),
        ])->assertOk()->json('url');

        $files = Storage::allFiles($prefix === '' ? '' : 'public');
        $this->assertCount(1, $files);
        $file = basename($files[0]);
        $this->assertMatchesRegularExpression('/^newsletter_image_[a-z0-9]{32}\.png$/', $file);
        $this->assertSame($prefix.$file, $files[0]);
        $this->assertSame($disk === 'local' ? url('/storage/'.$file) : Storage::url($file), $url);
    }
}

/** Records the addresses the graphic asks for its pictures, and fetches none. */
class StoredFileRecordingGridDesign extends GridDesign
{
    /** @var string[] */
    public static array $asked = [];

    protected function fetchImageData(string $url, int $timeout = 30): string|false
    {
        self::$asked[] = $url;

        return false;
    }
}
