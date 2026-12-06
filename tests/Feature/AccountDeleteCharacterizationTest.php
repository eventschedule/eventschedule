<?php

namespace Tests\Feature;

use App\Mail\SupportEmail;
use App\Models\AuditLog;
use App\Models\BoostCampaign;
use App\Models\GalleryImage;
use App\Models\Role;
use App\Models\User;
use App\Notifications\DeletedUserNotification;
use App\Services\Admin\AuditService;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Demo\DemoService;
use App\Services\Media\ImageUtils;
use App\Services\Promotions\PromotionBillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Deleting an account from the settings page (ProfileController::destroy(), the only door that
 * deletes one, over App\Actions\Accounts\DeleteAccount), pinned step by step before the move
 * (docs/REFACTOR_PLAN.md, lane 13c): the refusals, the password, the feedback mail, the audit row, signing out, the
 * pictures, the calendar hooks, the boosts and the farewell mail. What AccountDeletionService
 * erases is AccountErasureTest's, billing DeletingCancelsBillingTest's, the Outlook subscription
 * MicrosoftCalendarReviewFixesTest's, the galleries GalleryImageTest's and the realtime rows
 * AdminRealtimeTest's.
 */
class AccountDeleteCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Notification::fake();
    }

    private function stored(string $name): string
    {
        return config('filesystems.default') == 'local' ? 'public/'.$name : $name;
    }

    private function deleteAccount(User $user, array $data = ['password' => 'password'])
    {
        return $this->actingAs($user)->delete(route('profile.destroy'), $data);
    }

    private function boost(User $user, Role $role, array $attrs = []): BoostCampaign
    {
        $campaign = BoostCampaign::create(array_merge([
            'event_id' => $this->createEvent($role)->id,
            'role_id' => $role->id,
            'user_id' => $user->id,
            'channel' => 'network',
            'name' => 'Promo',
            'status' => 'active',
            'moderation_status' => 'approved',
            'billing_status' => 'charged',
            'user_budget' => 100,
            'total_charged' => 100,
            'pricing_model' => 'cpm',
            'unit_rate_micros' => PromotionBillingService::toMicros(2.00),
            'budget_micros' => PromotionBillingService::toMicros(100),
        ], $attrs));
        $campaign->markup_rate = 0;
        $campaign->save();

        return $campaign;
    }

    public function test_the_demo_account_is_refused_and_nothing_changes(): void
    {
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL]);

        $this->deleteAccount($demo)
            ->assertRedirect(route('profile.edit').'#section-delete')
            ->assertSessionHas('error', __('messages.demo_mode_restriction'));

        $this->assertNotNull(User::find($demo->id));
        $this->assertAuthenticatedAs($demo);
        $this->assertSame(0, AuditLog::where('action', AuditService::PROFILE_DELETE)->count());
    }

    public function test_the_last_selfhost_admin_is_refused_with_its_own_message_before_the_password_is_asked(): void
    {
        config(['app.hosted' => false]);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->deleteAccount($admin, ['password' => 'wrong'])
            ->assertRedirect(route('profile.edit').'#section-delete')
            ->assertSessionHas('error', __('messages.delete_last_admin'))
            ->assertSessionHasNoErrors();

        $this->assertNotNull(User::find($admin->id));
    }

    public function test_the_last_admin_of_a_hosted_install_may_delete(): void
    {
        config(['app.hosted' => true]);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->deleteAccount($admin)->assertRedirect('/');

        $this->assertNull(User::find($admin->id));
    }

    public function test_an_account_with_no_password_is_not_asked_for_one(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['password' => null])->save();

        $this->deleteAccount($user, [])->assertSessionHasNoErrors()->assertRedirect('/');

        $this->assertNull(User::find($user->id));
    }

    public function test_a_wrong_or_missing_password_is_an_error_in_its_own_bag_and_nothing_changes(): void
    {
        $user = $this->createOwner();
        $role = $this->createRole($user);

        $this->from('/settings');
        $this->deleteAccount($user, [])->assertSessionHasErrorsIn('userDeletion', 'password')->assertRedirect('/settings');
        $this->deleteAccount($user, ['password' => 'nope'])->assertSessionHasErrorsIn('userDeletion', 'password');

        $this->assertNotNull(User::find($user->id));
        $this->assertNotNull(Role::find($role->id));
        Mail::assertNothingSent();
    }

    public function test_feedback_longer_than_2000_characters_is_refused(): void
    {
        $user = $this->createOwner();

        $this->from('/settings');
        $this->deleteAccount($user, ['password' => 'password', 'feedback' => str_repeat('a', 2001)])
            ->assertSessionHasErrorsIn('userDeletion', 'feedback');

        $this->assertNotNull(User::find($user->id));
    }

    public function test_feedback_is_mailed_to_event_schedule_on_the_nexus_only(): void
    {
        config(['app.is_nexus' => true]);
        $user = $this->createOwner();
        $user->forceFill(['name' => 'Fay'])->save();

        $this->deleteAccount($user, ['password' => 'password', 'feedback' => 'Too many emails'])->assertRedirect('/');

        Mail::assertSent(SupportEmail::class, function (SupportEmail $mail) use ($user) {
            return $mail->hasTo('contact@eventschedule.com')
                && (fn () => [$this->name, $this->email, $this->message, $this->subjectPrefix])->call($mail)
                    === ['Fay', $user->email, 'Too many emails', 'Account Deletion Feedback'];
        });
    }

    public function test_no_feedback_mail_off_the_nexus_or_without_feedback(): void
    {
        config(['app.is_nexus' => false]);
        $this->deleteAccount($this->createOwner(), ['password' => 'password', 'feedback' => 'Bye'])->assertRedirect('/');

        config(['app.is_nexus' => true]);
        $this->deleteAccount($this->createOwner(), ['password' => 'password', 'feedback' => ''])->assertRedirect('/');

        Mail::assertNotSent(SupportEmail::class);
    }

    public function test_the_audit_row_counts_the_live_schedules_that_go_with_the_account(): void
    {
        $user = $this->createOwner();
        $this->createRole($user);
        $this->createRole($user, 'venue');
        $gone = $this->createRole($user, 'curator');
        DB::table('roles')->where('id', $gone->id)->update(['is_deleted' => true]);
        // A schedule the account only helps run is not counted.
        $this->createRole($this->createOwner())->users()->attach($user->id, ['level' => 'admin']);

        $this->deleteAccount($user)->assertRedirect('/');

        // Its user_id is written and then cleared by the foreign key when the account goes.
        $audit = AuditLog::where('action', AuditService::PROFILE_DELETE)->sole();
        $this->assertSame('User', $audit->model_type);
        $this->assertSame($user->id, (int) $audit->model_id);
        $this->assertSame(['schedules' => 2], $audit->new_values);
        $this->assertNull($audit->old_values);
    }

    public function test_the_person_is_signed_out_and_the_session_is_started_again(): void
    {
        $user = $this->createOwner();

        $this->withSession(['marker' => 'kept?'])
            ->deleteAccount($user)
            ->assertRedirect('/')
            ->assertSessionMissing('marker');

        $this->assertGuest();
    }

    public function test_the_session_is_given_a_new_token(): void
    {
        $user = $this->createOwner();

        $this->withSession(['_token' => 'old-token'])->deleteAccount($user, ['password' => 'password', '_token' => 'old-token'])
            ->assertRedirect('/');

        $this->assertNotNull(session()->token());
        $this->assertNotSame('old-token', session()->token());
    }

    /**
     * The galleries the cascades take: a schedule the person owns, an event still theirs after the
     * hand-over, and an event one of their schedules made (somebody else's on it). Each one alone,
     * each pictured on a third schedule that stays.
     */
    public function test_the_gallery_files_of_what_goes_with_the_account_are_deleted_and_no_other(): void
    {
        Storage::fake(config('filesystems.default'));
        $user = $this->createOwner();
        $mine = $this->createRole($user);
        $teammate = $this->createOwner();
        $mine->users()->attach($teammate->id, ['level' => 'admin']);
        $elsewhere = $this->createRole($this->createOwner(), 'venue');

        // An event nobody else owns, from before creator_role_id: it stays the person's.
        $loose = $this->createEvent($elsewhere, ['user_id' => $user->id]);
        DB::table('events')->where('id', $loose->id)->update(['creator_role_id' => null]);
        DB::table('event_role')->where('event_id', $loose->id)->delete();
        $teammates = $this->createEvent($mine, ['user_id' => $teammate->id, 'creator_role_id' => $mine->id]);
        $kept = $this->createEvent($elsewhere, ['creator_role_id' => $elsewhere->id]);

        $image = function (Role $role, ?int $eventId) use ($user): GalleryImage {
            $filename = 'gallery_'.strtolower(Str::random(32)).'.jpg';
            Storage::put(ImageUtils::storagePathFor($filename), 'bytes');

            return GalleryImage::create([
                'role_id' => $role->id, 'event_id' => $eventId, 'user_id' => $user->id,
                'filename' => $filename, 'width' => 10, 'height' => 10,
            ]);
        };
        $ofSchedule = $image($mine, null);
        $ofLoose = $image($elsewhere, $loose->id);
        $ofTeammates = $image($elsewhere, $teammates->id);
        $ofKept = $image($elsewhere, $kept->id);

        $this->deleteAccount($user)->assertRedirect('/');

        foreach (['schedule' => $ofSchedule, 'loose' => $ofLoose, 'teammates' => $ofTeammates] as $label => $gone) {
            Storage::assertMissing(ImageUtils::storagePathFor($gone->getAttributes()['filename']));
        }
        Storage::assertExists(ImageUtils::storagePathFor($ofKept->getAttributes()['filename']));
    }

    public function test_an_outside_address_for_the_persons_picture_is_never_handed_to_the_disk(): void
    {
        Storage::fake(config('filesystems.default'));
        $user = $this->createOwner();
        $user->forceFill(['profile_image_url' => 'https://x/../../victim.png'])->save();
        Storage::put($this->stored('victim.png'), 'x');

        $this->deleteAccount($user)->assertRedirect('/');

        Storage::assertExists($this->stored('victim.png'));
    }

    /**
     * As for the person's own: since the schedule pictures went through StoredFiles (2026-12), an
     * outside address or a demo seed image is not handed to the disk, which resolves "..".
     */
    public function test_an_outside_address_for_a_schedules_picture_is_never_handed_to_the_disk(): void
    {
        Storage::fake(config('filesystems.default'));
        $user = $this->createOwner();
        $this->createRole($user, 'talent', ['header_image_url' => 'https://x/../../victim.png']);
        Storage::put($this->stored('victim.png'), 'x');

        $this->deleteAccount($user)->assertRedirect('/');

        Storage::assertExists($this->stored('victim.png'));
    }

    /**
     * The schedules that go with the account are the ones the roles.user_id cascade takes, a
     * schedule the operator marked deleted among them: until 2026-12 their pictures, Google channel
     * and Outlook subscription were looked up through User::owner(), which leaves marked-deleted
     * schedules out, so their pictures stayed readable at their public addresses after the
     * account and the rows were gone.
     */
    public function test_a_marked_deleted_schedules_pictures_go_with_the_account(): void
    {
        Storage::fake(config('filesystems.default'));
        $user = $this->createOwner();
        $role = $this->createRole($user, 'talent', [
            'profile_image_url' => 'profile_gone.png',
            'header_image_url' => 'header_gone.png',
        ]);
        DB::table('roles')->where('id', $role->id)->update(['is_deleted' => true]);
        Storage::put($this->stored('profile_gone.png'), 'x');
        Storage::put($this->stored('header_gone.png'), 'x');

        $this->deleteAccount($user)->assertRedirect('/');

        $this->assertNull(Role::find($role->id), 'the cascade took the row');
        Storage::assertMissing($this->stored('profile_gone.png'));
        Storage::assertMissing($this->stored('header_gone.png'));
    }

    public function test_the_farewell_mail_goes_to_the_accounts_address(): void
    {
        $user = $this->createOwner();

        $this->deleteAccount($user);

        Notification::assertSentOnDemand(DeletedUserNotification::class, function ($notification, $channels, AnonymousNotifiable $notifiable) use ($user) {
            return $notifiable->routes['mail'] === $user->email
                && (fn () => $this->user->id)->call($notification) === $user->id;
        });
    }

    public function test_the_pictures_of_the_person_and_their_schedules_go_and_a_helped_schedules_stay(): void
    {
        Storage::fake(config('filesystems.default'));

        $user = $this->createOwner();
        $user->forceFill(['profile_image_url' => 'profile_me.png'])->save();
        $role = $this->createRole($user, 'talent', [
            'profile_image_url' => 'profile_abc.png',
            'header_image_url' => 'header_abc.png',
            'background_image_url' => 'background_abc.png',
        ]);
        $helped = $this->createRole($this->createOwner(), 'venue', ['profile_image_url' => 'profile_theirs.png']);
        $helped->users()->attach($user->id, ['level' => 'admin']);

        foreach (['profile_me.png', 'profile_abc.png', 'header_abc.png', 'background_abc.png', 'profile_theirs.png'] as $file) {
            Storage::put($this->stored($file), 'x');
        }

        $this->deleteAccount($user)->assertRedirect('/');

        foreach (['profile_me.png', 'profile_abc.png', 'header_abc.png', 'background_abc.png'] as $file) {
            Storage::assertMissing($this->stored($file));
        }
        Storage::assertExists($this->stored('profile_theirs.png'));
        $this->assertNull(Role::find($role->id));
    }

    public function test_the_pictures_on_the_local_disk_are_found_under_public(): void
    {
        Storage::fake('local');
        config(['filesystems.default' => 'local']);

        $user = $this->createOwner();
        $user->forceFill(['profile_image_url' => 'profile_me.png'])->save();
        $this->createRole($user, 'talent', ['header_image_url' => 'header_abc.png']);
        Storage::put('public/profile_me.png', 'x');
        Storage::put('public/header_abc.png', 'x');

        $this->deleteAccount($user)->assertRedirect('/');

        Storage::assertMissing('public/profile_me.png');
        Storage::assertMissing('public/header_abc.png');
    }

    /**
     * A Google stand-in that records what it is asked: a failed expectation inside the step's
     * try/catch would be swallowed, so the calls are compared afterwards.
     *
     * @param  array<int, int>  $refreshes  the ids of the accounts whose token refreshes
     */
    private function recordGoogle(array &$calls, array $refreshes): void
    {
        $google = Mockery::mock(GoogleCalendarService::class);
        $google->shouldReceive('ensureValidToken')->andReturnUsing(function ($u) use (&$calls, $refreshes) {
            $calls[] = ['ensure', $u->id];

            return in_array($u->id, $refreshes, true);
        });
        $google->shouldReceive('deleteWebhook')->andReturnUsing(function (...$args) use (&$calls) {
            $calls[] = ['delete', ...$args];

            return true;
        });
        $google->shouldReceive('revoke')->zeroOrMoreTimes();
        $this->app->instance(GoogleCalendarService::class, $google);
    }

    public function test_the_google_channel_of_each_owned_schedule_is_closed_with_the_persons_token(): void
    {
        $user = $this->createOwner();
        $user->forceFill(['google_token' => 'tok'])->save();
        $this->createRole($user, 'talent', ['google_webhook_id' => 'hook-1', 'google_webhook_resource_id' => 'res-1']);
        $this->createRole($user, 'venue', ['google_webhook_id' => 'hook-2', 'google_webhook_resource_id' => null]);
        // Its channel is not the person's to close.
        $helped = $this->createRole($this->createOwner(), 'venue', ['google_webhook_id' => 'hook-3', 'google_webhook_resource_id' => 'res-3']);
        $helped->users()->attach($user->id, ['level' => 'admin']);

        $calls = [];
        $this->recordGoogle($calls, [$user->id]);

        $this->deleteAccount($user)->assertRedirect('/');

        $this->assertSame([['ensure', $user->id], ['delete', 'hook-1', 'res-1']], $calls);
        $this->assertNull(User::find($user->id));
    }

    public function test_no_google_call_without_a_token_or_when_the_token_cannot_be_refreshed(): void
    {
        $calls = [];
        $this->recordGoogle($calls, []);

        $tokenless = $this->createOwner();
        $this->createRole($tokenless, 'talent', ['google_webhook_id' => 'hook-1', 'google_webhook_resource_id' => 'res-1']);
        $this->deleteAccount($tokenless)->assertRedirect('/');
        $this->assertSame([], $calls, 'no token: not even a refresh');

        $stale = $this->createOwner();
        $stale->forceFill(['google_token' => 'tok'])->save();
        $this->createRole($stale, 'talent', ['google_webhook_id' => 'hook-2', 'google_webhook_resource_id' => 'res-2']);
        $this->deleteAccount($stale)->assertRedirect('/');

        $this->assertSame([['ensure', $stale->id]], $calls, 'a token that will not refresh closes nothing');
        $this->assertNull(User::find($stale->id));
    }

    public function test_a_google_failure_does_not_stop_the_deletion(): void
    {
        $user = $this->createOwner();
        $user->forceFill(['google_token' => 'tok'])->save();
        $this->createRole($user, 'talent', ['google_webhook_id' => 'hook-1', 'google_webhook_resource_id' => 'res-1']);

        $google = Mockery::mock(GoogleCalendarService::class);
        $google->shouldReceive('ensureValidToken')->andReturn(true);
        $google->shouldReceive('deleteWebhook')->once()->andThrow(new \Exception('Google is down'));
        $google->shouldReceive('revoke')->zeroOrMoreTimes();
        $this->app->instance(GoogleCalendarService::class, $google);

        $this->deleteAccount($user)->assertRedirect('/');

        $this->assertNull(User::find($user->id));
    }

    public function test_no_outlook_call_without_the_persons_token(): void
    {
        Http::fake();
        $user = $this->createOwner();
        $this->createRole($user, 'venue', ['microsoft_webhook_id' => 'sub-1']);

        $this->deleteAccount($user)->assertRedirect('/');

        Http::assertNothingSent();
        $this->assertNull(User::find($user->id));
    }

    public function test_an_outlook_failure_does_not_stop_the_deletion(): void
    {
        $user = $this->createOwner();
        $user->forceFill(['microsoft_token' => 'tok', 'microsoft_token_expires_at' => now()->addHour()])->save();
        $this->createRole($user, 'venue', ['microsoft_webhook_id' => 'sub-1']);
        Http::fake(['*' => Http::response('', 500)]);

        $this->deleteAccount($user)->assertRedirect('/');

        $this->assertNull(User::find($user->id));
    }

    /** Boosts on a schedule the person helps run (an owned schedule's events, and their boosts, go by cascade). */
    public function test_the_persons_open_boosts_are_cancelled_and_their_credit_given_back(): void
    {
        config(['app.hosted' => false]);
        $user = $this->createOwner();
        $theirs = $this->createRole($this->createOwner(), 'venue');
        $theirs->users()->attach($user->id, ['level' => 'admin']);

        $active = $this->boost($user, $theirs);
        $paused = $this->boost($user, $theirs, ['status' => 'paused']);
        $pending = $this->boost($user, $theirs, ['billing_status' => 'pending', 'status' => 'pending_payment']);
        $settled = $this->boost($user, $theirs, ['status' => 'completed']);
        $somebodyElses = $this->boost($this->createOwner(), $theirs);

        $this->deleteAccount($user)->assertRedirect('/');

        foreach (['active' => $active, 'paused' => $paused] as $label => $campaign) {
            $this->assertSame('cancelled', $campaign->fresh()->status, $label);
            $this->assertSame('refunded', $campaign->fresh()->billing_status, $label.': the unspent credit is given back');
            $this->assertNull($campaign->fresh()->meta_status, $label.': never at Meta');
        }
        $this->assertSame('cancelled', $pending->fresh()->status);
        $this->assertSame('pending', $pending->fresh()->billing_status, 'nothing was charged, nothing to give back');
        // A finished boost is still unsettled (it may owe a refund of what it did not spend), but
        // it cannot be cancelled, and nothing is refunded or deleted for it here.
        $this->assertSame('completed', $settled->fresh()->status);
        $this->assertSame('charged', $settled->fresh()->billing_status);
        $this->assertSame('active', $somebodyElses->fresh()->status);
    }

    public function test_a_boost_running_at_meta_is_deleted_there(): void
    {
        config(['app.hosted' => false, 'services.meta.access_token' => 'meta-token']);
        Http::fake(['graph.facebook.com/*' => Http::response(['success' => true])]);
        $user = $this->createOwner();
        $theirs = $this->createRole($this->createOwner(), 'venue');
        $theirs->users()->attach($user->id, ['level' => 'admin']);
        $campaign = $this->boost($user, $theirs, ['meta_campaign_id' => 'mc-1']);

        $this->deleteAccount($user)->assertRedirect('/');

        $this->assertSame('cancelled', $campaign->fresh()->status);
        $this->assertSame('DELETED', $campaign->fresh()->meta_status);
        Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/mc-1'));
    }
}
