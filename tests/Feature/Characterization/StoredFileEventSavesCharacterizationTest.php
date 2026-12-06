<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\Event;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Ai\AiImageIssuance;
use App\Services\Events\EventFlyer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Which file an event save writes and which it deletes (the flyer, an AI flyer, a cloned flyer,
 * the event's own sponsor logos, the add-ons' pictures), on the local disk and on another
 * default disk, pinned before the stored-file rule moved into App\Services\Storage\StoredFiles
 * (REFACTOR_PLAN.md lane 11). Driven by direct SaveEvent calls.
 */
class StoredFileEventSavesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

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

    private function save(User $owner, Role $schedule, array $fields, ?Event $event = null, array $files = []): Event
    {
        $this->actingAs($owner);

        $request = new Request(array_merge([
            'name' => 'Stored files',
            'starts_at' => '2026-08-15 20:00:00',
            'duration' => 2,
            'schedule_type' => 'one_time',
        ], $fields), [], [], [], $files);
        $request->setUserResolver(fn () => $owner);
        $this->app->instance('request', $request);

        return app(SaveEvent::class)->handle(SaveEventInput::fromRequest($schedule, $request, $event, true, 'America/New_York'))->event;
    }

    #[DataProvider('disks')]
    public function test_an_uploaded_flyer_is_written_and_the_one_it_replaces_deleted(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['creator_role_id' => $schedule->id, 'flyer_image_url' => 'flyer_old.png']);
        Storage::put($prefix.'flyer_old.png', 'old');

        $event = $this->save($owner, $schedule, [], $event, ['flyer_image' => UploadedFile::fake()->image('new.png', 300, 400)]);

        $file = $event->fresh()->getAttributes()['flyer_image_url'];
        $this->assertMatchesRegularExpression('/^flyer_[a-z0-9]{32}\.png$/', $file);
        Storage::assertExists($prefix.$file);
        Storage::assertMissing($prefix.'flyer_old.png');

        app(EventFlyer::class)->remove($event->fresh());
        Storage::assertMissing($prefix.$file);
        $this->assertNull($event->fresh()->getAttributes()['flyer_image_url']);
    }

    #[DataProvider('disks')]
    public function test_an_ai_flyer_replaces_the_stored_one_and_deletes_its_file(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['creator_role_id' => $schedule->id, 'flyer_image_url' => 'flyer_old.png']);
        Storage::put($prefix.'flyer_old.png', 'old');
        $ai = 'flyer_'.str_repeat('a', 32).'.png';
        Storage::put($prefix.$ai, 'ai');
        AiImageIssuance::record($ai, $schedule->id, $owner->id);

        $this->save($owner, $schedule, ['ai_flyer_image' => $ai], $event);

        $this->assertSame($ai, $event->fresh()->getAttributes()['flyer_image_url']);
        Storage::assertMissing($prefix.'flyer_old.png');
        Storage::assertExists($prefix.$ai);
    }

    #[DataProvider('disks')]
    public function test_a_cloned_flyer_is_copied_to_a_file_of_its_own(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        Storage::put($prefix.'flyer_source123.png', 'source-bytes');

        $event = $this->save($owner, $schedule, ['clone_flyer_image' => 'flyer_source123.png']);

        $file = $event->fresh()->getAttributes()['flyer_image_url'];
        $this->assertNotSame('flyer_source123.png', $file);
        $this->assertMatchesRegularExpression('/^flyer_[a-z0-9]{32}\.png$/', $file);
        $this->assertSame('source-bytes', Storage::get($prefix.$file));
        Storage::assertExists($prefix.'flyer_source123.png');
    }

    #[DataProvider('disks')]
    public function test_own_sponsor_logos_are_written_and_an_orphan_deleted_but_never_a_demo_one(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $stored = [
            ['name' => 'Kept', 'logo' => 'sponsor_kept.png'],
            ['name' => 'Dropped', 'logo' => 'sponsor_dropped.png'],
            ['name' => 'Demo', 'logo' => 'demo_sponsor.png'],
        ];
        $event = $this->createEvent($schedule, ['creator_role_id' => $schedule->id, 'sponsor_mode' => 'custom', 'sponsor_logos' => json_encode($stored)]);
        foreach (['sponsor_kept.png', 'sponsor_dropped.png', 'demo_sponsor.png'] as $name) {
            Storage::put($prefix.$name, 'logo');
        }

        $this->save($owner, $schedule, [
            'sponsor_mode' => 'custom',
            'existing_event_sponsors' => json_encode([$stored[0]]),
            'event_sponsor_names' => ['New'],
        ], $event, ['event_sponsor_logos' => [UploadedFile::fake()->image('new.png', 50, 50)]]);

        $logos = array_column(json_decode($event->fresh()->getAttributes()['sponsor_logos'], true), 'logo');
        $this->assertSame('sponsor_kept.png', $logos[0]);
        $this->assertMatchesRegularExpression('/^sponsor_[a-z0-9]{32}\.png$/', $logos[1]);
        Storage::assertExists($prefix.$logos[1]);
        Storage::assertExists($prefix.'sponsor_kept.png');
        Storage::assertMissing($prefix.'sponsor_dropped.png');
        Storage::assertExists($prefix.'demo_sponsor.png');
    }

    #[DataProvider('disks')]
    public function test_leaving_own_sponsors_deletes_their_logos_but_never_a_demo_one(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['creator_role_id' => $schedule->id, 'sponsor_mode' => 'custom', 'sponsor_logos' => json_encode([
            ['name' => 'A', 'logo' => 'sponsor_a.png'],
            ['name' => 'Demo', 'logo' => 'demo_sponsor.png'],
        ])]);
        Storage::put($prefix.'sponsor_a.png', 'logo');
        Storage::put($prefix.'demo_sponsor.png', 'logo');

        $this->save($owner, $schedule, ['sponsor_mode' => 'default'], $event);

        Storage::assertMissing($prefix.'sponsor_a.png');
        Storage::assertExists($prefix.'demo_sponsor.png');
    }

    #[DataProvider('disks')]
    public function test_add_on_pictures_are_written_replaced_and_deleted_with_their_rows(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['creator_role_id' => $schedule->id, 'tickets_enabled' => true]);
        $removed = $this->createTicket($event, ['type' => 'Removed picture', 'is_addon' => true, 'image_url' => 'addon_removed.png']);
        $replaced = $this->createTicket($event, ['type' => 'Replaced picture', 'is_addon' => true, 'image_url' => 'addon_replaced.png']);
        $this->createTicket($event, ['type' => 'Dropped row', 'is_addon' => true, 'image_url' => 'addon_dropped.png']);
        foreach (['addon_removed.png', 'addon_replaced.png', 'addon_dropped.png'] as $name) {
            Storage::put($prefix.$name, 'old');
        }

        $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [['type' => 'General', 'price' => '10', 'quantity' => '5']],
            'addons' => [
                ['id' => $removed->id, 'type' => 'Removed picture', 'price' => '3', 'remove_image' => '1'],
                ['id' => $replaced->id, 'type' => 'Replaced picture', 'price' => '4'],
            ],
            'addon_image_data' => [1 => 'data:image/png;base64,'.self::PNG],
        ], $event);

        Storage::assertMissing($prefix.'addon_removed.png');
        Storage::assertMissing($prefix.'addon_replaced.png');
        Storage::assertMissing($prefix.'addon_dropped.png');
        $file = $replaced->fresh()->getAttributes()['image_url'];
        $this->assertMatchesRegularExpression('/^addon_[a-z0-9]{32}\.png$/', $file);
        Storage::assertExists($prefix.$file);
    }

    #[DataProvider('disks')]
    public function test_switching_tickets_off_deletes_every_add_on_picture(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['creator_role_id' => $schedule->id, 'tickets_enabled' => true]);
        $this->createTicket($event, ['type' => 'Pictured', 'is_addon' => true, 'image_url' => 'addon_off.png']);
        Storage::put($prefix.'addon_off.png', 'old');

        $this->save($owner, $schedule, ['tickets_enabled' => '0'], $event);

        Storage::assertMissing($prefix.'addon_off.png');
        $this->assertTrue((bool) Ticket::where('event_id', $event->id)->where('is_addon', true)->sole()->is_deleted);
    }
}
