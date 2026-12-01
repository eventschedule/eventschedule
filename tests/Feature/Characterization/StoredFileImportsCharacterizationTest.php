<?php

namespace Tests\Feature\Characterization;

use App\Models\BackupJob;
use App\Models\Event;
use App\Models\EventPhoto;
use App\Models\GalleryImage;
use App\Models\Role;
use App\Services\Backups\BackupExporter;
use App\Services\Backups\BackupImporter;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Which file an import writes and which it deletes (an agenda photo a scan keeps, the flyer an AI
 * import read, every picture a backup carries out and brings back), on the local disk and on
 * another default disk, pinned before the stored-file rule moved into
 * App\Services\Storage\StoredFiles (REFACTOR_PLAN.md lane 11).
 */
class StoredFileImportsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        foreach (glob(storage_path('app/temp/l11_flyer_*')) ?: [] as $left) {
            @unlink($left);
        }

        parent::tearDown();
    }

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
        // The disk a restore reads its archive from, whatever the default.
        if ($disk !== 'local') {
            Storage::fake('local');
        }
        config(['services.openai.api_key' => null, 'services.google.gemini_key' => null]);
    }

    private function png(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(8, 8));

        return ob_get_clean();
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function agendaDisks(): array
    {
        return [
            'local' => ['local', 'public/', false],
            's3' => ['s3', '', false],
            'hosted spaces' => ['do_spaces', '', true],
        ];
    }

    #[DataProvider('agendaDisks')]
    public function test_an_agenda_photo_a_scan_keeps_replaces_the_events_old_one(string $disk, string $prefix, bool $hosted): void
    {
        $this->onDisk($disk);
        config(['app.hosted' => $hosted]);
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $event = $this->createEvent($role, ['agenda_image_url' => 'agenda_old.png']);
        Storage::put($prefix.'agenda_old.png', 'old');

        $response = $this->actingAs($owner)->post(url('/'.$role->subdomain.'/parse-event-parts'), [
            'parts_image' => UploadedFile::fake()->image('agenda.jpeg', 40, 40),
            'save_agenda_image' => '1',
            'event_id' => UrlUtils::encodeId($event->id),
        ])->assertOk();

        $file = $event->fresh()->getRawOriginal('agenda_image_url');
        $this->assertMatchesRegularExpression('/^agenda_[a-z0-9]{32}\.jpeg$/', $file);
        Storage::assertExists($prefix.$file);
        Storage::assertMissing($prefix.'agenda_old.png');
        $this->assertSame($file, $response->json('agenda_image_url'));
        $expected = match (true) {
            $disk === 'local' => url('/storage/'.$file),
            $hosted => 'https://eventschedule.nyc3.cdn.digitaloceanspaces.com/'.$file,
            default => $file,
        };
        $this->assertSame($expected, $response->json('agenda_image_full_url'));
    }

    #[DataProvider('disks')]
    public function test_the_flyer_an_ai_import_read_is_copied_to_where_stored_files_live(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $dir = storage_path('app/temp');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $temp = 'l11_flyer_'.uniqid().'.png';
        file_put_contents($dir.'/'.$temp, 'png-bytes');

        $this->actingAs($owner)->postJson(route('event.import', ['subdomain' => $role->subdomain]), [
            'name' => 'Imported with a flyer',
            'starts_at' => now()->addDays(10)->setTime(19, 0)->format('Y-m-d H:i:s'),
            'duration' => 2,
            'schedule_type' => 'one_time',
            'social_image' => $temp,
        ])->assertOk();

        $file = Event::where('name', 'Imported with a flyer')->sole()->getRawOriginal('flyer_image_url');
        $this->assertMatchesRegularExpression('/^flyer_[a-z0-9]{32}\.png$/', $file);
        $this->assertSame('png-bytes', Storage::get($prefix.$file));
    }

    #[DataProvider('disks')]
    public function test_the_flyer_an_eventbrite_import_downloads_is_copied_to_where_stored_files_live(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $png = $this->png();
        Http::preventStrayRequests();
        Http::fake([
            'www.eventbriteapi.com/*' => Http::response(['description' => '<p>From Eventbrite</p>']),
            '93.184.216.34/*' => Http::response($png, 200, ['Content-Type' => 'image/png']),
        ]);

        $this->actingAs($owner)->postJson(route('event.eventbrite_import', ['subdomain' => $schedule->subdomain]), [
            'token' => 'eb-token',
            'eventbrite_id' => '12345',
            'name' => 'Imported with a picture',
            'start_local' => '2026-09-10 20:00:00',
            'duration' => 3,
            'currency' => 'USD',
            'image_url' => 'https://93.184.216.34/flyer.png',
        ])->assertOk()->assertJson(['success' => true]);

        $file = Event::where('name', 'Imported with a picture')->sole()->getRawOriginal('flyer_image_url');
        $this->assertMatchesRegularExpression('/^flyer_[a-z0-9]{32}\.png$/', (string) $file);
        $this->assertSame($png, Storage::get($prefix.$file));
    }

    #[DataProvider('disks')]
    public function test_a_backup_carries_every_picture_out_and_brings_each_back_under_a_new_name(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $owner = $this->createOwner();
        $bytes = [];
        foreach (['profile_r.png', 'header_r.png', 'background_r.png', 'sponsor_r.png', 'gallery_r.png', 'flyer_e.png', 'sponsor_e.png', 'photo_e.png'] as $name) {
            $bytes[$name] = $this->png().$name;
            Storage::put($prefix.$name, $bytes[$name]);
        }
        $role = $this->createRole($owner, 'venue', [
            'profile_image_url' => 'profile_r.png',
            'header_image_url' => 'header_r.png',
            'background_image_url' => 'background_r.png',
            'sponsor_logos' => json_encode([['name' => 'S', 'logo' => 'sponsor_r.png', 'url' => null, 'tier' => '']]),
        ]);
        GalleryImage::withoutEvents(fn () => GalleryImage::create(['role_id' => $role->id, 'user_id' => $owner->id, 'filename' => 'gallery_r.png', 'sort_order' => 1]));
        $event = $this->createEvent($role, [
            'creator_role_id' => $role->id,
            'flyer_image_url' => 'flyer_e.png',
            'sponsor_mode' => 'custom',
            'sponsor_logos' => json_encode([['name' => 'E', 'logo' => 'sponsor_e.png', 'url' => null, 'tier' => '']]),
        ]);
        EventPhoto::withoutEvents(fn () => EventPhoto::create(['event_id' => $event->id, 'photo_url' => 'photo_e.png', 'is_approved' => true]));

        $job = BackupJob::create(['user_id' => $owner->id, 'type' => 'export', 'status' => 'processing']);
        $result = app(BackupExporter::class)->exportSchedules([$role->fresh()], true, $job);
        $json = json_decode(json_encode($result['json']), true);

        $this->assertSame(
            array_map(fn ($name) => $prefix.$name, array_combine(array_map(fn ($name) => 'images/'.$name, array_keys($bytes)), array_keys($bytes))),
            array_intersect_key($result['images'], array_flip(array_map(fn ($name) => 'images/'.$name, array_keys($bytes)))),
            'the archive reads every picture from where the default disk keeps it'
        );
        $this->assertCount(8, $result['images']);

        $zipPath = 'backups/'.strtolower(Str::random(12)).'.zip';
        $full = Storage::disk('local')->path($zipPath);
        @mkdir(dirname($full), 0777, true);
        $zip = new \ZipArchive;
        $zip->open($full, \ZipArchive::CREATE);
        $json['meta']['includes_images'] = true;
        $zip->addFromString('backup.json', json_encode($json));
        foreach ($result['images'] as $key => $storagePath) {
            $zip->addFromString($key, Storage::get($storagePath));
        }
        $zip->close();

        $before = Role::max('id');
        $import = BackupJob::create(['user_id' => $owner->id, 'type' => 'import', 'status' => 'processing', 'file_path' => $zipPath]);
        $report = app(BackupImporter::class)->importSchedules($json, [0], $owner->id, $import);
        $this->assertArrayNotHasKey('error', $report[0], json_encode($report));
        $restored = Role::where('id', '>', $before)->where('user_id', $owner->id)->latest('id')->firstOrFail();

        $back = fn (?string $name, string $was) => $this->assertRestored($prefix, $name, $bytes[$was]);
        $back($restored->getRawOriginal('profile_image_url'), 'profile_r.png');
        $back($restored->getRawOriginal('header_image_url'), 'header_r.png');
        $back($restored->getRawOriginal('background_image_url'), 'background_r.png');
        $back(json_decode($restored->getRawOriginal('sponsor_logos'), true)[0]['logo'], 'sponsor_r.png');
        $back(GalleryImage::where('role_id', $restored->id)->sole()->getRawOriginal('filename'), 'gallery_r.png');

        $restoredEvent = Event::where('creator_role_id', $restored->id)->sole();
        $back($restoredEvent->getRawOriginal('flyer_image_url'), 'flyer_e.png');
        $back(json_decode($restoredEvent->getRawOriginal('sponsor_logos'), true)[0]['logo'], 'sponsor_e.png');
        $back(EventPhoto::where('event_id', $restoredEvent->id)->sole()->getRawOriginal('photo_url'), 'photo_e.png');
    }

    private function assertRestored(string $prefix, ?string $name, string $bytes): void
    {
        $this->assertNotNull($name);
        $this->assertStringNotContainsString('_r.png', $name);
        $this->assertStringNotContainsString('_e.png', $name);
        $this->assertSame($bytes, Storage::get($prefix.$name));
    }
}
