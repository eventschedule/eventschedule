<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Demo\DemoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A person's own picture on the settings page: the upload that replaces it
 * (ProfileController::update()) and the Remove beside it (::deleteImage()), pinned before their
 * hand-written copies of the stored-file rule went through App\Services\Storage\StoredFiles
 * (docs/REFACTOR_PLAN.md, lane 13c). Deleting the account takes it too
 * (AccountDeleteCharacterizationTest).
 */
class ProfileImageCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function stored(string $name): string
    {
        return config('filesystems.default') == 'local' ? 'public/'.$name : $name;
    }

    private function upload(User $user, UploadedFile $file)
    {
        return $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'timezone' => 'America/New_York',
            'language_code' => 'en',
            'profile_image' => $file,
        ]);
    }

    public function test_an_upload_replaces_the_stored_picture(): void
    {
        Storage::fake(config('filesystems.default'));
        $user = $this->createOwner();
        $user->forceFill(['profile_image_url' => 'profile_old.png'])->save();
        Storage::put($this->stored('profile_old.png'), 'x');

        $this->upload($user, UploadedFile::fake()->image('Me.PNG', 20, 20))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit').'#section-profile');

        Storage::assertMissing($this->stored('profile_old.png'));
        $stored = $user->fresh()->getAttributes()['profile_image_url'];
        $this->assertMatchesRegularExpression('/^profile_[a-z0-9]{32}\.png$/', $stored);
        Storage::assertExists($this->stored($stored));
    }

    public function test_on_the_local_disk_the_picture_lives_under_public(): void
    {
        Storage::fake('local');
        config(['filesystems.default' => 'local']);
        $user = $this->createOwner();
        $user->forceFill(['profile_image_url' => 'profile_old.png'])->save();
        Storage::put('public/profile_old.png', 'x');

        $this->upload($user, UploadedFile::fake()->image('me.jpg', 20, 20))->assertSessionHasNoErrors();

        Storage::assertMissing('public/profile_old.png');
        Storage::assertExists('public/'.$user->fresh()->getAttributes()['profile_image_url']);
    }

    public function test_an_outside_address_is_replaced_without_being_handed_to_the_disk(): void
    {
        Storage::fake(config('filesystems.default'));
        $user = $this->createOwner();
        $user->forceFill(['profile_image_url' => 'https://x/../../victim.png'])->save();
        Storage::put($this->stored('victim.png'), 'x');

        $this->upload($user, UploadedFile::fake()->image('me.jpg', 20, 20))->assertSessionHasNoErrors();

        Storage::assertExists($this->stored('victim.png'));
        $this->assertStringStartsWith('profile_', $user->fresh()->getAttributes()['profile_image_url']);
    }

    public function test_a_picture_of_another_type_is_refused_and_the_old_one_kept(): void
    {
        Storage::fake(config('filesystems.default'));
        $user = $this->createOwner();
        $user->forceFill(['profile_image_url' => 'profile_old.png'])->save();
        Storage::put($this->stored('profile_old.png'), 'x');

        $this->upload($user, UploadedFile::fake()->image('me.bmp', 20, 20))
            ->assertRedirect(route('profile.edit').'#section-profile')
            ->assertSessionHasErrors('profile_image');

        Storage::assertExists($this->stored('profile_old.png'));
        $this->assertSame('profile_old.png', $user->fresh()->getAttributes()['profile_image_url']);
    }

    public function test_remove_deletes_the_picture_and_clears_it(): void
    {
        Storage::fake(config('filesystems.default'));
        $user = $this->createOwner();
        $user->forceFill(['profile_image_url' => 'profile_old.png'])->save();
        Storage::put($this->stored('profile_old.png'), 'x');

        $this->actingAs($user)->deleteJson(route('profile.delete_image'))
            ->assertOk()
            ->assertExactJson(['message' => __('messages.deleted_image')]);

        Storage::assertMissing($this->stored('profile_old.png'));
        $this->assertNull($user->fresh()->getAttributes()['profile_image_url']);
    }

    public function test_remove_on_the_local_disk_looks_under_public(): void
    {
        Storage::fake('local');
        config(['filesystems.default' => 'local']);
        $user = $this->createOwner();
        $user->forceFill(['profile_image_url' => 'profile_old.png'])->save();
        Storage::put('public/profile_old.png', 'x');

        $this->actingAs($user)->deleteJson(route('profile.delete_image'))->assertOk();

        Storage::assertMissing('public/profile_old.png');
    }

    public function test_remove_clears_an_outside_address_without_handing_it_to_the_disk(): void
    {
        Storage::fake(config('filesystems.default'));
        $user = $this->createOwner();
        $user->forceFill(['profile_image_url' => 'https://x/../../victim.png'])->save();
        Storage::put($this->stored('victim.png'), 'x');

        $this->actingAs($user)->deleteJson(route('profile.delete_image'))->assertOk();

        Storage::assertExists($this->stored('victim.png'));
        $this->assertNull($user->fresh()->getAttributes()['profile_image_url']);
    }

    public function test_remove_with_no_picture_says_the_same(): void
    {
        $user = $this->createOwner();

        $this->actingAs($user)->deleteJson(route('profile.delete_image'))
            ->assertOk()
            ->assertExactJson(['message' => __('messages.deleted_image')]);
    }

    public function test_the_demo_account_cannot_remove_its_picture(): void
    {
        Storage::fake(config('filesystems.default'));
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL]);
        $demo->forceFill(['profile_image_url' => 'profile_old.png'])->save();
        Storage::put($this->stored('profile_old.png'), 'x');

        $this->actingAs($demo)->deleteJson(route('profile.delete_image'))
            ->assertStatus(403)
            ->assertExactJson(['error' => __('messages.demo_mode_restriction')]);

        Storage::assertExists($this->stored('profile_old.png'));
        $this->assertSame('profile_old.png', $demo->fresh()->getAttributes()['profile_image_url']);
    }
}
