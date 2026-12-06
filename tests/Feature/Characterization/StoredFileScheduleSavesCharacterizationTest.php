<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\User;
use App\Services\Ai\AiImageIssuance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Which file a schedule save writes and which it deletes (its three pictures, uploaded or made by
 * the AI generator, its sponsor logos, the graphic's header picture, and the three pictures of a
 * schedule deleted through the API), on the local disk and on another default disk, pinned before
 * the stored-file rule moved into App\Services\Storage\StoredFiles (REFACTOR_PLAN.md lane 11).
 */
class StoredFileScheduleSavesCharacterizationTest extends TestCase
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

    private function save(User $user, Role $role, array $fields = [], array $files = []): TestResponse
    {
        return $this->actingAs($user)
            ->from(route('role.edit', ['subdomain' => $role->subdomain]))
            ->call('PUT', route('role.update', ['subdomain' => $role->subdomain]), array_merge([
                'name' => $role->name,
                'email' => $role->email,
                'timezone' => $role->timezone,
                'new_subdomain' => $role->subdomain,
            ], $fields), [], $files);
    }

    private function pictured(User $owner, string $prefix): Role
    {
        $role = $this->createRole($owner, 'talent', [
            'profile_image_url' => 'profile_old.png',
            'header_image_url' => 'header_old.png',
            'background_image_url' => 'background_old.png',
            'background' => 'image',
        ]);
        foreach (['profile_old.png', 'header_old.png', 'background_old.png', 'keep.png'] as $name) {
            Storage::put($prefix.$name, 'old');
        }

        return $role;
    }

    #[DataProvider('disks')]
    public function test_three_uploaded_pictures_are_written_and_the_ones_they_replace_deleted(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $owner = $this->createOwner();
        $role = $this->pictured($owner, $prefix);

        $this->save($owner, $role, ['background' => 'image'], [
            'profile_image' => UploadedFile::fake()->image('p.png', 300, 300),
            'header_image_url' => UploadedFile::fake()->image('h.png', 1200, 400),
            'background_image_url' => UploadedFile::fake()->image('b.jpg', 1600, 900),
        ])->assertSessionHasNoErrors();

        $fresh = $role->fresh()->getAttributes();
        foreach (['profile' => 'profile_image_url', 'header' => 'header_image_url', 'background' => 'background_image_url'] as $slot => $column) {
            $this->assertMatchesRegularExpression('/^'.$slot.'_[a-z0-9]{32}\.(png|jpg)$/', $fresh[$column]);
            Storage::assertExists($prefix.$fresh[$column]);
            Storage::assertMissing($prefix.$slot.'_old.png');
        }
        Storage::assertExists($prefix.'keep.png');
    }

    #[DataProvider('disks')]
    public function test_three_ai_pictures_replace_the_stored_ones_and_delete_their_files(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $owner = $this->createOwner();
        $role = $this->pictured($owner, $prefix);
        $names = [];
        foreach (['profile', 'header', 'background'] as $slot) {
            $names[$slot] = $slot.'_'.str_repeat('b', 32).'.png';
            Storage::put($prefix.$names[$slot], 'ai');
            AiImageIssuance::record($names[$slot], $role->id, $owner->id);
        }

        $this->save($owner, $role, [
            'ai_profile_image' => $names['profile'],
            'ai_header_image' => $names['header'],
            'ai_background_image' => $names['background'],
        ])->assertSessionHasNoErrors();

        $fresh = $role->fresh()->getAttributes();
        foreach (['profile' => 'profile_image_url', 'header' => 'header_image_url', 'background' => 'background_image_url'] as $slot => $column) {
            $this->assertSame($names[$slot], $fresh[$column]);
            Storage::assertExists($prefix.$names[$slot]);
            Storage::assertMissing($prefix.$slot.'_old.png');
        }
        Storage::assertExists($prefix.'keep.png');
    }

    #[DataProvider('disks')]
    public function test_sponsor_logos_are_written_and_an_orphan_deleted(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $owner = $this->createOwner();
        $stored = [['name' => 'Kept', 'logo' => 'sponsor_kept.png'], ['name' => 'Dropped', 'logo' => 'sponsor_dropped.png']];
        $role = $this->createRole($owner, 'talent', ['sponsor_logos' => json_encode($stored)]);
        Storage::put($prefix.'sponsor_kept.png', 'logo');
        Storage::put($prefix.'sponsor_dropped.png', 'logo');

        $this->save($owner, $role, [
            'existing_sponsors' => json_encode([$stored[0]]),
            'new_sponsor_names' => ['New'],
        ], ['new_sponsor_logos' => [UploadedFile::fake()->image('logo.png', 200, 100)]])->assertSessionHasNoErrors();

        $logos = array_column(json_decode($role->fresh()->getAttributes()['sponsor_logos'], true), 'logo');
        $this->assertSame('sponsor_kept.png', $logos[0]);
        $this->assertMatchesRegularExpression('/^sponsor_[a-z0-9]{32}\.png$/', $logos[1]);
        Storage::assertExists($prefix.$logos[1]);
        Storage::assertExists($prefix.'sponsor_kept.png');
        Storage::assertMissing($prefix.'sponsor_dropped.png');
    }

    #[DataProvider('disks')]
    public function test_a_schedule_deleted_through_the_api_takes_its_three_pictures_with_it(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $owner = $this->createOwner();
        $role = $this->pictured($owner, $prefix);
        $raw = 'testapikey_'.Str::random(24);
        $owner->api_key = substr(hash('sha256', $raw), 0, 8);
        $owner->api_key_hash = Hash::make($raw);
        $owner->save();

        $this->deleteJson('/api/schedules/'.$role->subdomain, [], ['X-API-Key' => $raw])->assertSuccessful();

        Storage::assertMissing($prefix.'profile_old.png');
        Storage::assertMissing($prefix.'header_old.png');
        Storage::assertMissing($prefix.'background_old.png');
        Storage::assertExists($prefix.'keep.png');
    }

    #[DataProvider('disks')]
    public function test_the_graphic_header_is_written_served_and_deleted(string $disk, string $prefix): void
    {
        $this->onDisk($disk);
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['graphic_settings' => ['header_image_url' => 'graphic_header_old.png']]);
        Storage::put($prefix.'graphic_header_old.png', 'old');

        $response = $this->actingAs($owner)->post(route('event.graphic_upload_header_image', ['subdomain' => $role->subdomain]), [
            'header_image' => UploadedFile::fake()->image('header.png', 1200, 300),
        ])->assertOk();

        $file = $response->json('filename');
        $this->assertMatchesRegularExpression('/^graphic_header_[a-z0-9]{32}\.png$/', $file);
        Storage::assertExists($prefix.$file);
        Storage::assertMissing($prefix.'graphic_header_old.png');
        $expected = $disk === 'local' ? url('/storage/'.$file) : Storage::url($file);
        $this->assertSame($expected, $response->json('url'));

        $page = $this->actingAs($owner)->get(route('event.generate_graphic', ['subdomain' => $role->subdomain]))->assertOk();
        $this->assertSame($expected, $page->viewData('headerImagePreviewUrl'));

        $this->actingAs($owner)->delete(route('event.graphic_delete_header_image', ['subdomain' => $role->subdomain]))->assertOk();
        Storage::assertMissing($prefix.$file);
        $this->assertArrayNotHasKey('header_image_url', $role->fresh()->graphic_settings ?? []);
    }
}
