<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The pictures uploaded with a new schedule (RoleController::store()): each is stored on the default
 * disk under its own prefix, at `public/` on the local disk, and the column holds the stored name.
 * A refused type refuses the form. Pinned before store()'s storage calls go through StoredFiles and
 * store() becomes a door (docs/REFACTOR_PLAN.md, lane 12).
 */
class ScheduleStoreUploadsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function stored(string $name): string
    {
        return config('filesystems.default') == 'local' ? 'public/'.$name : $name;
    }

    public function test_the_three_pictures_are_stored_under_their_prefixes(): void
    {
        Storage::fake(config('filesystems.default'));
        $this->actingAs($this->createOwner());

        $role = $this->submitNewScheduleForm('venue', [
            'profile_image' => UploadedFile::fake()->image('Me.PNG', 10, 10),
            'header_image' => UploadedFile::fake()->image('top.jpg', 10, 10),
            'background' => 'image',
            'background_image' => '',
            'background_image_url' => UploadedFile::fake()->image('back.webp', 10, 10),
        ]);

        foreach (['profile_image_url' => 'profile_', 'header_image_url' => 'header_', 'background_image_url' => 'background_'] as $column => $prefix) {
            $name = $role->getRawOriginal($column);
            $this->assertMatchesRegularExpression('/^'.$prefix.'[a-z0-9]{32}\.(png|jpg|webp)$/', (string) $name, $column);
            Storage::assertExists($this->stored($name));
        }

        $this->assertStringEndsWith('.png', $role->getRawOriginal('profile_image_url'), 'the extension is lower-cased');
        $this->assertSame($role->header_image_url, $role->headerImageUrl(), 'the picture is the header the page shows');
    }

    public function test_the_same_on_a_disk_that_is_not_local(): void
    {
        config(['filesystems.default' => 's3']);
        Storage::fake('s3');
        $this->actingAs($this->createOwner());

        $role = $this->submitNewScheduleForm('venue', [
            'profile_image' => UploadedFile::fake()->image('me.png', 10, 10),
        ]);

        $name = $role->getRawOriginal('profile_image_url');
        Storage::disk('s3')->assertExists($name);
        Storage::disk('s3')->assertMissing('public/'.$name);
    }

    public function test_a_file_that_is_not_a_picture_refuses_the_form(): void
    {
        Storage::fake(config('filesystems.default'));
        $owner = $this->createOwner();
        $this->actingAs($owner);

        $this->post(route('role.store'), [
            'type' => 'venue',
            'name' => 'Refused',
            'address1' => '1 Test St',
            'header_image' => UploadedFile::fake()->create('notes.txt', 1, 'text/plain'),
        ])->assertSessionHasErrors();

        $this->assertSame([], Storage::allFiles());
    }
}
