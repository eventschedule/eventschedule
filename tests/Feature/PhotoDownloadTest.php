<?php

namespace Tests\Feature;

use App\Models\EventPhoto;
use App\Services\Storage\StoredFiles;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * An event's photos are packed in a file of the download's own. The file was once named for the event
 * and the day alone, so two downloads for events of one name, whoever they belong to, shared it.
 */
class PhotoDownloadTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_two_downloads_for_events_of_one_name_do_not_share_a_file(): void
    {
        Storage::fake(config('filesystems.default'));
        $downloads = [];

        foreach (['first', 'second'] as $photo) {
            $owner = $this->createOwner();
            $role = $this->createRole($owner);
            $event = $this->createEvent($role, ['name' => 'Open Mic', 'creator_role_id' => $role->id]);
            Storage::put(StoredFiles::path("photo_{$photo}.jpg"), $photo);
            EventPhoto::create(['event_id' => $event->id, 'user_id' => $owner->id, 'photo_url' => "photo_{$photo}.jpg", 'is_approved' => true]);

            // Not sent yet, so the file is still there, as it is while a browser fetches it.
            $downloads[$photo] = $this->actingAs($owner)->get(route('event.download_photos', ['subdomain' => $role->subdomain, 'event_hash' => UrlUtils::encodeId($event->id)]))
                ->assertOk()->assertDownload('photos-open-mic-'.now()->format('Y-m-d').'.zip')->baseResponse->getFile()->getPathname();
        }

        foreach ($downloads as $photo => $path) {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($path) === true);
            $this->assertSame([1, $photo], [$zip->numFiles, $zip->getFromIndex(0)]);
            $zip->close();
            unlink($path);
        }
    }
}
