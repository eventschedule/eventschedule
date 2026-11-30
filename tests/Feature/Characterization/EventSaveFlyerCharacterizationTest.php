<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Repos\EventRepo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The flyer section of EventRepo::saveEvent() beyond EventSaveLifecycleCharacterizationTest
 * (REFACTOR_PLAN.md S2.7): a file the caller hands over (the API's fetched picture) stands where an
 * upload would, an upload outranks a cloned flyer, and only a name shaped like a flyer is copied.
 */
class EventSaveFlyerCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function save(User $owner, Role $schedule, array $fields, array $files = [], ?UploadedFile $flyer = null): Event
    {
        $this->actingAs($owner);

        $request = new Request(array_merge([
            'name' => 'Flyer',
            'starts_at' => '2026-08-15 20:00:00',
            'duration' => 2,
            'schedule_type' => 'one_time',
        ], $fields), [], [], [], $files);
        $request->setUserResolver(fn () => $owner);

        return app(SaveEvent::class)->handle(SaveEventInput::fromRequest($schedule, $request, null, true, 'America/New_York', flyer: $flyer))->event;
    }

    public function test_a_handed_file_is_stored_as_the_flyer(): void
    {
        Storage::fake();
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');

        $event = $this->save($owner, $schedule, [], [], UploadedFile::fake()->image('fetched.png', 300, 400));

        $file = $event->fresh()->getAttributes()['flyer_image_url'];
        $this->assertMatchesRegularExpression('/^flyer_[a-z0-9]+\.png$/', $file);
        Storage::assertExists('public/'.$file);
    }

    public function test_an_upload_outranks_a_cloned_flyer(): void
    {
        Storage::fake();
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        Storage::put('public/flyer_source123.png', 'png-bytes');

        $event = $this->save($owner, $schedule, ['clone_flyer_image' => 'flyer_source123.png'], [
            'flyer_image' => UploadedFile::fake()->image('uploaded.png', 300, 400),
        ]);

        $file = $event->fresh()->getAttributes()['flyer_image_url'];
        Storage::assertExists('public/'.$file);
        $this->assertNotSame('png-bytes', Storage::get('public/'.$file));
    }

    public function test_a_clone_name_not_shaped_like_a_flyer_is_not_copied(): void
    {
        Storage::fake();
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        Storage::put('public/profile_abc123.png', 'not-a-flyer');

        $event = $this->save($owner, $schedule, ['clone_flyer_image' => 'profile_abc123.png']);

        $this->assertNull($event->fresh()->getAttributes()['flyer_image_url']);
        $this->assertCount(1, Storage::files('public'));
    }
}
