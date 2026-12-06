<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Services\Media\ImageUtils;
use App\Services\Storage\StoredFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The one home of the stored-file rule (App\Services\Storage\StoredFiles): where a stored name
 * lives on the default disk, how it is written, deleted and served. The doors that call it are
 * held by the StoredFile*CharacterizationTest files.
 */
class StoredFilesTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function disks(): array
    {
        return [
            'local' => ['local', 'public/'],
            'public' => ['public', ''],
            's3' => ['s3', ''],
        ];
    }

    #[DataProvider('disks')]
    public function test_a_stored_name_lives_under_public_on_the_local_disk_only(string $disk, string $prefix): void
    {
        config(['filesystems.default' => $disk]);

        $this->assertSame($prefix.'flyer_abc.png', StoredFiles::path('flyer_abc.png'));
        $this->assertSame($prefix.'flyer_abc.png', ImageUtils::storagePathFor('flyer_abc.png'), 'the old name delegates');
    }

    #[DataProvider('disks')]
    public function test_an_upload_and_contents_are_written_where_path_says(string $disk, string $prefix): void
    {
        config(['filesystems.default' => $disk]);
        Storage::fake($disk);

        $written = StoredFiles::store(UploadedFile::fake()->image('a.png'), 'profile_abc.png');
        $this->assertSame($prefix.'profile_abc.png', $written);
        Storage::assertExists($prefix.'profile_abc.png');

        $this->assertTrue(StoredFiles::put('addon_abc.png', 'png bytes'));
        $this->assertSame('png bytes', Storage::get($prefix.'addon_abc.png'));
    }

    #[DataProvider('disks')]
    public function test_delete_removes_our_file_and_nothing_that_is_not_ours(string $disk, string $prefix): void
    {
        config(['filesystems.default' => $disk]);
        Storage::fake($disk);
        foreach (['flyer_abc.png', 'demo_flyer_jazz.jpg', 'profile_abc.png', 'keep.png'] as $name) {
            Storage::put($prefix.$name, 'x');
        }

        StoredFiles::delete('flyer_abc.png');
        StoredFiles::delete('demo_flyer_jazz.jpg');
        StoredFiles::delete('https://example.com/../../profile_abc.png');
        StoredFiles::delete('');
        StoredFiles::delete(null);

        Storage::assertMissing($prefix.'flyer_abc.png');
        // A demo seed image is shared by every demo schedule; an outside URL is never resolved
        // to a file of ours.
        Storage::assertExists($prefix.'demo_flyer_jazz.jpg');
        Storage::assertExists($prefix.'profile_abc.png');
        Storage::assertExists($prefix.'keep.png');
    }

    public function test_what_counts_as_ours(): void
    {
        $this->assertTrue(StoredFiles::isOurs('flyer_abc.png'));
        $this->assertTrue(StoredFiles::isOurs('httpabc.png'), 'a name that merely starts with http is a name');
        $this->assertFalse(StoredFiles::isOurs('https://lh3.googleusercontent.com/a/abc'));
        $this->assertFalse(StoredFiles::isOurs('HTTP://example.com/a.png'));
        $this->assertFalse(StoredFiles::isOurs('demo_header_town.jpg'));
        $this->assertFalse(StoredFiles::isOurs(''));
        $this->assertFalse(StoredFiles::isOurs('0'));
        $this->assertFalse(StoredFiles::isOurs(null));
    }

    #[DataProvider('disks')]
    public function test_forget_deletes_the_columns_file_and_clears_it_without_saving(string $disk, string $prefix): void
    {
        config(['filesystems.default' => $disk]);
        Storage::fake($disk);
        Storage::put($prefix.'flyer_abc.png', 'x');

        $event = new Event;
        $event->setRawAttributes(['flyer_image_url' => 'flyer_abc.png']);

        StoredFiles::forget($event, 'flyer_image_url');

        Storage::assertMissing($prefix.'flyer_abc.png');
        $this->assertNull($event->getAttributes()['flyer_image_url']);
        $this->assertFalse($event->exists);
    }

    public function test_url_follows_the_disk(): void
    {
        config(['app.hosted' => true, 'filesystems.default' => 'do_spaces']);
        $this->assertSame(StoredFiles::CDN_URL.'flyer_abc.png', StoredFiles::url('flyer_abc.png'));
        $this->assertSame(url('/images/demo/demo_flyer_jazz.jpg'), StoredFiles::url('demo_flyer_jazz.jpg'));
        $this->assertSame('', StoredFiles::url(null));
        $this->assertSame('', StoredFiles::url(''));

        config(['app.hosted' => false]);
        $this->assertSame('flyer_abc.png', StoredFiles::url('flyer_abc.png'), 'Spaces off the hosted install: as stored');

        foreach (['local', 'public'] as $disk) {
            config(['filesystems.default' => $disk]);
            $this->assertSame(url('/storage/flyer_abc.png'), StoredFiles::url('flyer_abc.png'));
            $this->assertSame(url('/storage/flyer_abc.png'), ImageUtils::storedUrl('flyer_abc.png'), 'the old name delegates');
        }

        config(['filesystems.default' => 's3']);
        $this->assertSame('flyer_abc.png', StoredFiles::url('flyer_abc.png'));
    }

    public function test_disk_url_asks_the_disk_off_the_local_disk(): void
    {
        config(['filesystems.default' => 'local']);
        $this->assertSame(url('/storage/graphic_header_abc.png'), StoredFiles::diskUrl('graphic_header_abc.png'));

        config(['filesystems.default' => 's3']);
        Storage::fake('s3');
        $this->assertSame(Storage::disk('s3')->url('graphic_header_abc.png'), StoredFiles::diskUrl('graphic_header_abc.png'));
    }
}
