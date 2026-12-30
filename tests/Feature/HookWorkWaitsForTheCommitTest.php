<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\GalleryImage;
use App\Models\Role;
use App\Notifications\VerifyEmail;
use App\Services\Marketing\DiscoveryWalls;
use App\Services\Media\GalleryUtils;
use App\Services\Media\ImageUtils;
use App\Services\Storage\StoredFiles;
use App\Support\AfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What a schedule's, an event's and a gallery picture's hooks do outside the database: files taken off the disk,
 * the verification mail, the walls' cache, the queued work. Inside a transaction each waits for the
 * commit and is dropped by a rollback, because the row then still holds the old picture and the old
 * address; with no transaction open each happens at once, as it always has.
 */
class HookWorkWaitsForTheCommitTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));
    }

    /** @param  callable(): void  $work */
    private function rolledBack(callable $work): void
    {
        try {
            DB::transaction(function () use ($work) {
                $work();

                throw new \LogicException('the save fails at its end');
            });
        } catch (\LogicException) {
            return;
        }

        $this->fail('the transaction was to roll back');
    }

    private function pictured(): Role
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        DB::table('roles')->where('id', $role->id)->update(['profile_image_url' => 'profile_old.png']);
        Storage::put($this->variant(), 'derivative');

        return $role->fresh();
    }

    private function variant(): string
    {
        return ImageUtils::storagePathFor(ImageUtils::variantFilename('profile_old.png', 480));
    }

    public function test_a_replaced_pictures_derivatives_go_with_the_commit_and_stay_with_a_rollback(): void
    {
        $role = $this->pictured();

        $this->rolledBack(function () use ($role) {
            Role::find($role->id)->forceFill(['profile_image_url' => null])->save();
        });
        Storage::assertExists($this->variant());

        DB::transaction(function () use ($role) {
            Role::find($role->id)->forceFill(['profile_image_url' => null])->save();
            Storage::assertExists($this->variant());
        });
        Storage::assertMissing($this->variant());
    }

    public function test_the_walls_are_forgotten_once_the_new_picture_is_stored(): void
    {
        $role = $this->pictured();
        Cache::put(DiscoveryWalls::wallCacheKey(), 'the wall');

        $this->rolledBack(fn () => Role::find($role->id)->forceFill(['profile_image_url' => null])->save());
        $this->assertSame('the wall', Cache::get(DiscoveryWalls::wallCacheKey()));

        DB::transaction(function () use ($role) {
            Role::find($role->id)->forceFill(['profile_image_url' => null])->save();
            $this->assertSame('the wall', Cache::get(DiscoveryWalls::wallCacheKey()));
        });
        $this->assertNull(Cache::get(DiscoveryWalls::wallCacheKey()));
    }

    public function test_a_changed_address_is_mailed_once_and_only_when_it_is_stored(): void
    {
        config(['app.hosted' => true]);
        $role = $this->createRole($this->createOwner(), 'venue');
        Notification::fake();

        $this->rolledBack(fn () => Role::find($role->id)->fill(['email' => 'never@example.com'])->save());
        Notification::assertNothingSent();

        DB::transaction(function () use ($role) {
            Role::find($role->id)->fill(['email' => 'new@example.com'])->save();
            Notification::assertNothingSent();
        });
        Notification::assertSentTimes(VerifyEmail::class, 1);
        $this->assertSame('new@example.com', $role->fresh()->email);
    }

    public function test_the_maps_pictures_of_an_address_go_with_the_commit(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        DB::table('roles')->where('id', $role->id)->update(['address1' => '1 Main Street', 'geo_address' => '1 Main Street', 'geo_lat' => 1, 'geo_lon' => 1]);
        $file = storage_path("app/map_cache/{$role->id}_dark.png");
        @mkdir(dirname($file), 0755, true);
        file_put_contents($file, 'map');
        $clear = fn () => Role::find($role->id)->fill(array_fill_keys([...Role::ADDRESS_PARTS, 'country_code'], null))->save();

        try {
            $this->rolledBack($clear);
            $this->assertFileExists($file);

            DB::transaction(function () use ($clear, $file) {
                $clear();
                $this->assertFileExists($file);
            });
            $this->assertFileDoesNotExist($file);
        } finally {
            @unlink($file);
        }
    }

    public function test_a_gallery_picture_keeps_its_file_when_its_delete_is_rolled_back(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        Storage::put(StoredFiles::path('gallery_a.png'), 'picture');
        $image = GalleryImage::withoutEvents(fn () => GalleryImage::forceCreate(['role_id' => $role->id, 'user_id' => $role->user_id, 'filename' => 'gallery_a.png']));

        $this->rolledBack(fn () => GalleryImage::find($image->id)->delete());
        Storage::assertExists(StoredFiles::path('gallery_a.png'));
        $this->assertNotNull(GalleryImage::find($image->id));

        DB::transaction(function () use ($image) {
            GalleryImage::find($image->id)->delete();
            Storage::assertExists(StoredFiles::path('gallery_a.png'));
        });
        Storage::assertMissing(StoredFiles::path('gallery_a.png'));
    }

    private function flyered(): Event
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        DB::table('events')->where('id', $event->id)->update(['flyer_image_url' => 'flyer_old.png', 'sponsor_logos' => json_encode([['name' => 'A', 'logo' => 'sponsor_a.png'], ['name' => 'B']])]);
        Storage::put($this->flyerVariant(), 'derivative');
        Storage::put(StoredFiles::path('sponsor_a.png'), 'logo');
        Cache::put(DiscoveryWalls::wallCacheKey(), 'the wall');

        return $event->fresh();
    }

    private function flyerVariant(): string
    {
        return ImageUtils::storagePathFor(ImageUtils::variantFilename('flyer_old.png', 480));
    }

    public function test_a_replaced_flyers_sizes_and_the_walls_go_with_the_commit_and_stay_with_a_rollback(): void
    {
        $event = $this->flyered();
        $replace = fn () => Event::find($event->id)->forceFill(['flyer_image_url' => null])->save();

        $this->rolledBack($replace);
        Storage::assertExists($this->flyerVariant());
        $this->assertSame('the wall', Cache::get(DiscoveryWalls::wallCacheKey()));

        DB::transaction(function () use ($replace) {
            $replace();
            Storage::assertExists($this->flyerVariant());
            $this->assertSame('the wall', Cache::get(DiscoveryWalls::wallCacheKey()));
        });
        Storage::assertMissing($this->flyerVariant());
        $this->assertNull(Cache::get(DiscoveryWalls::wallCacheKey()));
    }

    public function test_an_events_files_go_with_the_commit_of_its_delete(): void
    {
        $event = $this->flyered();
        $files = [$this->flyerVariant(), StoredFiles::path('sponsor_a.png')];

        $this->rolledBack(fn () => Event::find($event->id)->delete());
        Storage::assertExists($files);
        $this->assertSame('the wall', Cache::get(DiscoveryWalls::wallCacheKey()));

        DB::transaction(function () use ($event, $files) {
            Event::find($event->id)->delete();
            Storage::assertExists($files);
            $this->assertSame('the wall', Cache::get(DiscoveryWalls::wallCacheKey()));
        });
        Storage::assertMissing($files);
        $this->assertNull(Cache::get(DiscoveryWalls::wallCacheKey()));
    }

    /** A long gallery's files are taken off by a job, a short one's by each picture's own hook. */
    public function test_a_long_gallerys_files_are_deleted_after_the_commit(): void
    {
        $event = $this->flyered();
        GalleryImage::withoutEvents(function () use ($event) {
            foreach (range(0, GalleryUtils::INLINE_PURGE_LIMIT) as $n) {
                GalleryImage::forceCreate(['role_id' => $event->creator_role_id, 'event_id' => $event->id, 'user_id' => $event->user_id, 'filename' => "gallery_{$n}.png"]);
            }
        });
        Storage::put(StoredFiles::path('gallery_0.png'), 'picture');

        $this->rolledBack(fn () => GalleryUtils::purge(GalleryImage::where('event_id', $event->id)));
        Storage::assertExists(StoredFiles::path('gallery_0.png'));

        DB::transaction(function () use ($event) {
            GalleryUtils::purge(GalleryImage::where('event_id', $event->id));
            Storage::assertExists(StoredFiles::path('gallery_0.png'));
        });
        Storage::assertMissing(StoredFiles::path('gallery_0.png'));
    }

    /** On the sync queue a job runs where it is dispatched, which was inside the transaction. */
    public function test_the_hooks_jobs_run_after_the_commit(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['language_code' => 'en', 'translation_language_code' => 'fr']);
        $level = DB::transactionLevel();
        $ran = [];
        Queue::before(function ($event) use (&$ran) {
            $ran[class_basename($event->job->resolveName())] = DB::transactionLevel();
        });

        DB::transaction(function () use ($role, &$ran) {
            Role::find($role->id)->forceFill(['translation_language_code' => 'de'])->save();
            GalleryImage::forceCreate(['role_id' => $role->id, 'user_id' => $role->user_id, 'filename' => 'gallery_b.png']);
            $this->assertSame([], $ran);
        });

        ksort($ran);
        $this->assertSame(['GenerateGalleryImageVariants' => $level, 'RegenerateRoleTranslations' => $level], $ran);
    }

    /** The rows are stored by then: one mail server that is away must not stop what waits behind it, or read as a failed save. */
    public function test_a_failure_after_the_commit_is_reported_and_stops_nothing(): void
    {
        Exceptions::fake();
        $done = [];

        DB::transaction(function () use (&$done) {
            AfterCommit::run(fn () => throw new \RuntimeException('the mail server is away'));
            AfterCommit::run(function () use (&$done) {
                $done[] = 'the next one';
            });
        });

        $this->assertSame(['the next one'], $done);
        Exceptions::assertReported(\RuntimeException::class);

        // With no transaction open it is the caller's, as it always was.
        $this->expectExceptionMessage('the mail server is away');
        AfterCommit::run(fn () => throw new \RuntimeException('the mail server is away'));
    }

    public function test_it_waits_for_the_outermost_commit(): void
    {
        $done = false;

        DB::transaction(function () use (&$done) {
            DB::transaction(function () use (&$done) {
                AfterCommit::run(function () use (&$done) {
                    $done = true;
                });
            });
            $this->assertFalse($done);
        });

        $this->assertTrue($done);
    }
}
