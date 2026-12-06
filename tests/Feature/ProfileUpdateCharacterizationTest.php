<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Demo\DemoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Saving the profile on the settings page (ProfileController::update(), the only door that does):
 * what each field the form may or may not post does to the account, which default schedule is
 * kept, the picture's two checks, the audit row and the answer. ProfileTest, ProfileImage-
 * CharacterizationTest, SettingsPageTest, SetupGuideTest and UserUnsubscribeTest hold the rest.
 */
class ProfileUpdateCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function save(User $user, array $extra = [])
    {
        return $this->actingAs($user)->patch(route('profile.update'), array_merge([
            'name' => $user->name,
            'email' => $user->email,
            'timezone' => 'America/New_York',
            'language_code' => 'en',
        ], $extra));
    }

    public function test_a_save_answers_on_the_profile_section_and_writes_the_audit_row(): void
    {
        $user = $this->createOwner();

        $this->save($user, ['name' => 'Renamed'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit').'#section-profile')
            ->assertSessionHas('status', 'profile-updated');

        $this->assertSame('Renamed', $user->fresh()->name);
        $audit = AuditLog::where('action', AuditService::PROFILE_UPDATE)->sole();
        $this->assertSame($user->id, (int) $audit->user_id);
        $this->assertSame('User', $audit->model_type);
        $this->assertSame($user->id, (int) $audit->model_id);
    }

    public function test_the_demo_account_changes_nothing(): void
    {
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL, 'name' => 'Demo']);

        $this->save($demo, ['name' => 'Changed'])
            ->assertRedirect(route('profile.edit').'#section-profile')
            ->assertSessionHas('error', __('messages.demo_mode_restriction'));

        $this->assertSame('Demo', $demo->fresh()->name);
        $this->assertSame(0, AuditLog::where('action', AuditService::PROFILE_UPDATE)->count());
    }

    public function test_the_clock_switch_is_true_when_ticked_and_null_when_not(): void
    {
        $user = $this->createOwner();

        $this->save($user, ['use_24_hour_time' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue((bool) $user->fresh()->use_24_hour_time);

        $this->save($user->fresh())->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->getAttributes()['use_24_hour_time']);
    }

    public function test_a_switch_the_form_did_not_post_is_left_alone(): void
    {
        $user = $this->createOwner();
        $user->forceFill(['follow_consent_dismissed' => false, 'is_subscribed' => true])->save();

        $this->save($user)->assertSessionHasNoErrors();

        $this->assertFalse((bool) $user->fresh()->follow_consent_dismissed);
        $this->assertTrue((bool) $user->fresh()->is_subscribed);

        $this->save($user->fresh(), ['is_subscribed' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse((bool) $user->fresh()->is_subscribed);
    }

    public function test_the_default_schedule_is_kept_only_when_the_person_edits_it(): void
    {
        $user = $this->createOwner();
        $mine = $this->createRole($user);
        $theirs = $this->createRole($this->createOwner());
        $deleted = $this->createRole($user);
        $deleted->forceFill(['is_deleted' => true])->save();

        $this->save($user, ['default_role_id' => $mine->id])->assertSessionHasNoErrors();
        $this->assertSame($mine->id, (int) $user->fresh()->default_role_id);

        $this->save($user->fresh(), ['default_role_id' => $theirs->id])->assertSessionHasNoErrors();
        $this->assertSame($mine->id, (int) $user->fresh()->default_role_id, 'somebody else\'s schedule is not stored');

        $this->save($user->fresh(), ['default_role_id' => $deleted->id])->assertSessionHasNoErrors();
        $this->assertSame($mine->id, (int) $user->fresh()->default_role_id, 'a deleted schedule is not stored');
    }

    public function test_a_new_email_needs_verifying_again_and_an_unchanged_one_does_not(): void
    {
        $user = $this->createOwner();
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->save($user)->assertSessionHasNoErrors();
        $this->assertNotNull($user->fresh()->email_verified_at);

        $this->save($user->fresh(), ['email' => 'new-address@gmail.com'])->assertSessionHasNoErrors();
        $this->assertSame('new-address@gmail.com', $user->fresh()->email);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    /** Off hosted the User hook does not clear it (it also mails a link), so the save is what does. */
    public function test_off_hosted_a_new_email_needs_verifying_again_too(): void
    {
        config(['app.hosted' => false]);
        $user = $this->createOwner();
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->save($user, ['email' => 'selfhost-address@gmail.com'])->assertSessionHasNoErrors();

        $this->assertSame('selfhost-address@gmail.com', $user->fresh()->email);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    /** The suggestions switch is set only when the form posted it: a save without it keeps it on. */
    public function test_the_suggestions_switch_is_left_alone_when_not_posted(): void
    {
        $user = $this->createOwner();
        $this->assertTrue($user->wantsSuggestions());

        $this->save($user)->assertSessionHasNoErrors();

        $this->assertTrue($user->fresh()->wantsSuggestions());
    }

    /** The two checks are each enough: a PNG named .bmp, and a BMP named .png. */
    public function test_a_picture_is_refused_for_its_name_or_its_content_and_the_rest_is_still_saved(): void
    {
        Storage::fake(config('filesystems.default'));
        $user = $this->createOwner();
        // Real files, so the type is read from the content (a fake one answers from its name).
        $named = function (string $content, string $name): UploadedFile {
            $path = tempnam(sys_get_temp_dir(), 'pic');
            file_put_contents($path, $content);

            return new UploadedFile($path, $name, null, null, true);
        };
        $png = UploadedFile::fake()->image('a.png', 20, 20)->get();
        $bmp = UploadedFile::fake()->image('a.bmp', 20, 20)->get();

        foreach (['named bmp' => $named($png, 'me.bmp'), 'a bmp' => $named($bmp, 'me.png')] as $label => $file) {
            $this->save($user->fresh(), ['name' => 'Saved '.$label, 'profile_image' => $file])
                ->assertRedirect(route('profile.edit').'#section-profile')
                ->assertSessionHasErrors(['profile_image' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp']);

            $this->assertSame('Saved '.$label, $user->fresh()->name, $label.': the fields were saved before the picture was looked at');
            $this->assertNull($user->fresh()->getAttributes()['profile_image_url'], $label);
        }

        $this->assertSame(0, AuditLog::where('action', AuditService::PROFILE_UPDATE)->count(), 'a refused picture writes no audit row');
    }
}
