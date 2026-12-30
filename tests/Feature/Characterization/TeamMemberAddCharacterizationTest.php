<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendQueuedSms;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AddedMemberNotification;
use App\Services\Admin\AuditService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins adding a member to a schedule's team (RoleTeamController::storeMember()) ahead of its work
 * going down to an Action (the size baseline, docs/REFACTOR_PLAN.md A1 and A9): who the person is
 * found to be (by address, then by number), the account made for somebody new, the address and
 * number put on an account that has none, the level they are given (a follower promoted in place),
 * how they are invited (a text only where SmsService allows one), the audit row, and the message
 * the owner is shown for each outcome.
 */
class TeamMemberAddCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // A selfhost install with no texts unless a test says otherwise: the suite reads the
        // developer's .env, where both may be set.
        config([
            'app.hosted' => false,
            'services.twilio.sid' => null,
            'services.twilio.token' => null,
            'services.twilio.from' => null,
        ]);
        Notification::fake();
        Bus::fake([SendQueuedSms::class]);
    }

    private function team(): array
    {
        $owner = $this->createOwner();
        $owner->timezone = 'Europe/Lisbon';
        $owner->save();
        $owner->refresh();

        return [$owner, $this->createRole($owner, 'venue', ['name' => "Night\nClub"])];
    }

    private function texts(): void
    {
        config([
            'app.hosted' => true,
            'services.twilio.sid' => 'AC_test',
            'services.twilio.token' => 'test-token',
            'services.twilio.from' => '+14065550100',
        ]);
    }

    private function add(User $owner, Role $role, array $input)
    {
        return $this->actingAs($owner)->post(route('role.store_member', ['subdomain' => $role->subdomain]), $input);
    }

    private function level(Role $role, User $user): ?string
    {
        return DB::table('role_user')->where('role_id', $role->id)->where('user_id', $user->id)->value('level');
    }

    private function teamTab(Role $role): string
    {
        return route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'team']);
    }

    public function test_somebody_new_gets_an_account_on_a_selfhost_install(): void
    {
        [$owner, $role] = $this->team();

        $this->add($owner, $role, ['name' => 'New Person', 'email' => 'New.Person@Gmail.com', 'phone' => '+447700900123', 'level' => 'viewer'])
            ->assertRedirect($this->teamTab($role))
            ->assertSessionHas('message', __('messages.member_added'));

        $user = User::where('email', 'new.person@gmail.com')->sole();
        $this->assertSame('new.person@gmail.com', $user->email);
        $this->assertSame('New Person', $user->name);
        $this->assertNull($user->password);
        $this->assertSame('Europe/Lisbon', $user->timezone);
        $this->assertSame($owner->language_code, $user->language_code);
        $this->assertSame('team', $user->signup_intent);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('+447700900123', $user->phone);
        $this->assertSame('viewer', $this->level($role, $user));
        $this->assertNotNull(DB::table('role_user')->where('role_id', $role->id)->where('user_id', $user->id)->value('created_at'));

        Notification::assertSentTo($user, AddedMemberNotification::class);
        Bus::assertNotDispatched(SendQueuedSms::class);

        $audit = AuditLog::where('action', AuditService::SCHEDULE_MEMBER_ADD)->sole();
        $this->assertSame($owner->id, $audit->user_id);
        $this->assertSame('Role', $audit->model_type);
        $this->assertSame($role->id, $audit->model_id);
        $this->assertSame('New Person', $audit->metadata);
    }

    public function test_the_new_account_speaks_the_inviters_language(): void
    {
        [$owner, $role] = $this->team();
        $owner->language_code = 'pt';
        $owner->save();

        $this->add($owner, $role, ['name' => 'Lang', 'email' => 'lang@gmail.com'])->assertRedirect($this->teamTab($role));

        $this->assertSame('pt', User::where('email', 'lang@gmail.com')->sole()->language_code);
    }

    public function test_on_hosted_the_new_account_is_unverified_and_a_strange_level_is_admin(): void
    {
        config(['app.hosted' => true]);
        [$owner, $role] = $this->team();

        $this->add($owner, $role, ['name' => 'Hosted Person', 'email' => 'hosted.person@gmail.com', 'level' => 'owner'])
            ->assertSessionHas('message', __('messages.member_added'));

        $user = User::where('email', 'hosted.person@gmail.com')->sole();
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->phone);
        $this->assertSame('admin', $this->level($role, $user));
        Notification::assertSentTo($user, AddedMemberNotification::class);
    }

    public function test_no_level_is_admin(): void
    {
        [$owner, $role] = $this->team();
        $this->add($owner, $role, ['name' => 'No Level', 'email' => 'no.level@gmail.com']);

        $this->assertSame('admin', $this->level($role, User::where('email', 'no.level@gmail.com')->sole()));
    }

    public function test_somebody_new_outside_plus_one_is_invited_by_text(): void
    {
        $this->texts();
        [$owner, $role] = $this->team();

        $this->add($owner, $role, ['name' => 'Texted', 'email' => 'texted@gmail.com', 'phone' => '+447700900123', 'level' => 'admin'])
            ->assertRedirect($this->teamTab($role))
            ->assertSessionHas('message', __('messages.member_added_sms_sent'));

        $user = User::where('email', 'texted@gmail.com')->sole();
        Notification::assertNothingSent();
        Bus::assertDispatched(SendQueuedSms::class, function (SendQueuedSms $job) {
            $to = $job->to;
            $message = $job->message;
            if ($to !== '+447700900123' || ! str_contains($message, 'Night Club') || str_contains($message, "\n")) {
                return false;
            }
            if (! preg_match('/sms_token=([A-Za-z0-9]{40})/', $message, $m)) {
                return false;
            }

            return Cache::get('sms_signup_'.$m[1]) === '+447700900123'
                && $message === __('messages.sms_member_invite', ['name' => 'Night Club', 'url' => route('sign_up', ['sms_token' => $m[1]])]);
        });
        $this->assertSame('admin', $this->level($role, $user));
    }

    public function test_a_plus_one_number_is_mailed_instead(): void
    {
        $this->texts();
        [$owner, $role] = $this->team();

        $this->add($owner, $role, ['name' => 'Mailed', 'email' => 'mailed@gmail.com', 'phone' => '+14065550123'])
            ->assertSessionHas('message', __('messages.member_added'));

        Bus::assertNotDispatched(SendQueuedSms::class);
        Notification::assertSentTo(User::where('email', 'mailed@gmail.com')->sole(), AddedMemberNotification::class);
    }

    public function test_a_known_account_is_found_by_its_address(): void
    {
        $this->texts();
        [$owner, $role] = $this->team();
        $known = User::factory()->create(['email' => 'known@gmail.com', 'name' => 'Known Name', 'phone' => '+447700900999']);

        $this->add($owner, $role, ['name' => 'Typed Name', 'email' => 'known@gmail.com', 'phone' => '+447700900123'])
            ->assertSessionHas('message', __('messages.member_added'));

        $known->refresh();
        $this->assertSame('Known Name', $known->name);
        $this->assertSame('+447700900999', $known->phone, 'a number it has is kept');
        $this->assertSame('admin', $this->level($role, $known));
        Notification::assertSentTo($known, AddedMemberNotification::class);
        Bus::assertNotDispatched(SendQueuedSms::class);
        $this->assertSame(1, User::count() - 1, 'no account is made');
        $this->assertSame('Known Name', AuditLog::where('action', AuditService::SCHEDULE_MEMBER_ADD)->sole()->metadata);
    }

    public function test_a_member_already_is_refused_and_nothing_changes(): void
    {
        [$owner, $role] = $this->team();
        $member = User::factory()->create(['email' => 'member@gmail.com']);
        $role->users()->attach($member->id, ['level' => 'viewer']);

        $this->from('/somewhere')->add($owner, $role, ['name' => 'X', 'email' => 'member@gmail.com', 'level' => 'admin'])
            ->assertRedirect('/somewhere')
            ->assertSessionHas('error', __('messages.member_already_exists'));

        $this->assertSame('viewer', $this->level($role, $member));
        Notification::assertNothingSent();
        $this->assertSame(0, AuditLog::where('action', AuditService::SCHEDULE_MEMBER_ADD)->count());
    }

    public function test_a_follower_is_promoted_in_place(): void
    {
        [$owner, $role] = $this->team();
        $follower = User::factory()->create(['email' => 'follower@gmail.com']);
        $role->users()->attach($follower->id, ['level' => 'follower']);

        $this->add($owner, $role, ['name' => 'X', 'email' => 'follower@gmail.com', 'level' => 'viewer'])
            ->assertSessionHas('message', __('messages.member_added'));

        $this->assertSame(1, DB::table('role_user')->where('role_id', $role->id)->where('user_id', $follower->id)->count());
        $this->assertSame('viewer', $this->level($role, $follower));
    }

    /** A number is its owner's to enter. */
    public function test_an_account_with_no_number_is_left_without_one(): void
    {
        [$owner, $role] = $this->team();

        foreach (['known' => [], 'waiting' => ['password' => null, 'email_verified_at' => null]] as $name => $attrs) {
            $account = User::factory()->create(['email' => "{$name}@gmail.com", 'phone' => null] + $attrs);

            $this->add($owner, $role, ['name' => 'X', 'email' => "{$name}@gmail.com", 'phone' => '+447700900321'])
                ->assertSessionHas('message', __('messages.member_added'));

            $this->assertNull($account->fresh()->phone, $name);
            $this->assertSame('admin', $this->level($role, $account));
        }
    }

    /** Invited with a typo, taken off, invited again: the account the first invite made takes both. */
    public function test_an_invite_nobody_opened_can_be_put_right(): void
    {
        [$owner, $role] = $this->team();
        $this->add($owner, $role, ['name' => 'X', 'email' => 'tpyo@gmail.com']);
        $invited = User::where('email', 'tpyo@gmail.com')->sole();
        $remove = fn () => $this->actingAs($owner)->delete(route('role.remove_member', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($invited->id)]));

        $remove();
        $this->add($owner, $role, ['name' => 'X', 'email' => 'tpyo@gmail.com', 'phone' => '+447700900321'])->assertSessionHas('message', __('messages.member_added'));
        $this->assertSame('+447700900321', $invited->fresh()->phone);

        $remove();
        $this->add($owner, $role, ['name' => 'X', 'email' => 'Typo@gmail.com', 'phone' => '+447700900321'])->assertSessionHas('message', __('messages.member_added'));
        $this->assertSame('typo@gmail.com', $invited->fresh()->email);
        $this->assertSame('admin', $this->level($role, $invited));

        // Once it is opened, it is its owner's.
        $remove();
        $invited->fresh()->forceFill(['password' => 'hashed'])->save();
        $this->add($owner, $role, ['name' => 'X', 'email' => 'again@gmail.com', 'phone' => '+447700900321']);
        $this->assertSame('typo@gmail.com', $invited->fresh()->email);
    }

    /** Another schedule's invite made it: this one's cannot move it, even when it is on no team now. */
    public function test_an_account_another_schedules_invite_made_keeps_its_address(): void
    {
        [$owner, $role] = $this->team();
        $theirs = $this->createRole($this->createOwner());
        $this->add($theirs->user, $theirs, ['name' => 'X', 'email' => 'invited@gmail.com', 'phone' => '+447700900321']);
        $invited = User::where('email', 'invited@gmail.com')->sole();
        $theirs->users()->detach($invited->id);

        foreach (range(1, 2) as $time) {
            $this->add($owner, $role, ['name' => 'X', 'email' => 'mine@gmail.com', 'phone' => '+447700900321'])
                ->assertSessionHas('warning', __('messages.member_added_email_failed'));
            $this->assertSame('invited@gmail.com', $invited->fresh()->email);
            $role->users()->detach($invited->id);
        }
    }

    public function test_a_number_somebody_else_has_is_not_given_and_the_owner_is_told(): void
    {
        [$owner, $role] = $this->team();
        User::factory()->create(['email' => 'holder@gmail.com', 'phone' => '+447700900321']);
        $this->add($owner, $role, ['name' => 'X', 'email' => 'nonumber@gmail.com']);
        $known = User::where('email', 'nonumber@gmail.com')->sole();
        $role->users()->detach($known->id);

        $this->add($owner, $role, ['name' => 'X', 'email' => 'nonumber@gmail.com', 'phone' => '+447700900321'])
            ->assertRedirect($this->teamTab($role))
            ->assertSessionHas('warning', __('messages.member_added_phone_failed'));

        $this->assertNull($known->fresh()->phone);
        $this->assertSame('admin', $this->level($role, $known));
        Notification::assertSentTo($known, AddedMemberNotification::class);
    }

    public function test_a_waiting_account_found_by_its_number_keeps_its_address(): void
    {
        [$owner, $role] = $this->team();
        $stub = User::factory()->create(['email' => 'old.stub@gmail.com', 'phone' => '+447700900555', 'password' => null, 'email_verified_at' => null]);

        $this->add($owner, $role, ['name' => 'X', 'email' => 'New.Stub@gmail.com', 'phone' => '+447700900555'])
            ->assertSessionHas('warning', __('messages.member_added_email_failed'));

        $this->assertSame('old.stub@gmail.com', $stub->fresh()->email);
        $this->assertSame('admin', $this->level($role, $stub));
        Notification::assertSentTo($stub, AddedMemberNotification::class);
    }

    public function test_a_waiting_account_found_by_its_number_is_texted_when_it_may_be(): void
    {
        $this->texts();
        [$owner, $role] = $this->team();
        $stub = User::factory()->create(['email' => 'old.stub@gmail.com', 'phone' => '+447700900555', 'password' => null, 'email_verified_at' => null]);

        $this->add($owner, $role, ['name' => 'X', 'email' => 'new.stub@gmail.com', 'phone' => '+447700900555'])
            ->assertSessionHas('warning', __('messages.member_added_sms_email_not_updated'));

        $this->assertSame('old.stub@gmail.com', $stub->fresh()->email);
        Bus::assertDispatched(SendQueuedSms::class);
        Notification::assertNothingSent();
    }

    public function test_a_waiting_account_on_another_team_keeps_its_address(): void
    {
        [$owner, $role] = $this->team();
        $other = $this->createRole($this->createOwner());
        $stub = User::factory()->create(['email' => 'old.stub@gmail.com', 'phone' => '+447700900555', 'password' => null, 'email_verified_at' => null]);
        $other->users()->attach($stub->id, ['level' => 'admin']);

        $this->add($owner, $role, ['name' => 'X', 'email' => 'new.stub@gmail.com', 'phone' => '+447700900555'])
            ->assertSessionHas('warning', __('messages.member_added_email_failed'));

        $this->assertSame('old.stub@gmail.com', $stub->fresh()->email);
        $this->assertSame('admin', $this->level($role, $stub));
    }

    public function test_a_waiting_account_on_another_team_is_texted_and_the_owner_told_the_address_stayed(): void
    {
        $this->texts();
        [$owner, $role] = $this->team();
        $other = $this->createRole($this->createOwner());
        $stub = User::factory()->create(['email' => 'old.stub@gmail.com', 'phone' => '+447700900555', 'password' => null, 'email_verified_at' => null]);
        $other->users()->attach($stub->id, ['level' => 'admin']);

        $this->add($owner, $role, ['name' => 'X', 'email' => 'new.stub@gmail.com', 'phone' => '+447700900555'])
            ->assertSessionHas('warning', __('messages.member_added_sms_email_not_updated'));

        $this->assertSame('old.stub@gmail.com', $stub->fresh()->email);
        Bus::assertDispatched(SendQueuedSms::class);
    }

    public function test_a_real_account_found_by_its_number_keeps_its_address_and_the_owner_is_told_which(): void
    {
        $this->texts();
        [$owner, $role] = $this->team();
        $real = User::factory()->create(['email' => 'real@gmail.com', 'phone' => '+447700900777']);

        $this->add($owner, $role, ['name' => 'X', 'email' => 'typed@gmail.com', 'phone' => '+447700900777'])
            ->assertSessionHas('warning', __('messages.member_added_different_email', ['email' => 'real@gmail.com']));

        $this->assertSame('real@gmail.com', $real->fresh()->email);
        Bus::assertNotDispatched(SendQueuedSms::class);
        Notification::assertSentTo($real, AddedMemberNotification::class);
    }

    public function test_an_unverified_account_found_by_its_number_is_texted(): void
    {
        $this->texts();
        [$owner, $role] = $this->team();
        $unverified = User::factory()->create(['email' => 'unverified@gmail.com', 'phone' => '+447700900888', 'email_verified_at' => null, 'phone_verified_at' => null]);

        $this->add($owner, $role, ['name' => 'X', 'email' => 'unverified@gmail.com', 'phone' => '+447700900888'])
            ->assertSessionHas('message', __('messages.member_added'));
        Bus::assertNotDispatched(SendQueuedSms::class, 'found by its address, not its number');

        $other = $this->createRole($owner);
        $this->add($owner, $other, ['name' => 'X', 'email' => 'someone.else@gmail.com', 'phone' => '+447700900888'])
            ->assertSessionHas('message', __('messages.member_added_sms_sent'));
        $this->assertSame('unverified@gmail.com', $unverified->fresh()->email, 'not a waiting account: its address stays');
        Bus::assertDispatched(SendQueuedSms::class);
    }

    public function test_no_text_without_a_text_service(): void
    {
        config(['app.hosted' => true]);
        [$owner, $role] = $this->team();

        $this->add($owner, $role, ['name' => 'No Twilio', 'email' => 'notwilio@gmail.com', 'phone' => '+447700900123'])
            ->assertSessionHas('message', __('messages.member_added'));

        Bus::assertNotDispatched(SendQueuedSms::class);
        Notification::assertSentTo(User::where('email', 'notwilio@gmail.com')->sole(), AddedMemberNotification::class);
    }

    public function test_no_text_on_a_selfhost_install(): void
    {
        $this->texts();
        config(['app.hosted' => false]);
        [$owner, $role] = $this->team();

        $this->add($owner, $role, ['name' => 'Selfhost', 'email' => 'selfhost@gmail.com', 'phone' => '+447700900123'])
            ->assertSessionHas('message', __('messages.member_added'));

        Bus::assertNotDispatched(SendQueuedSms::class);
        Notification::assertSentTo(User::where('email', 'selfhost@gmail.com')->sole(), AddedMemberNotification::class);
    }

    public function test_an_account_found_by_a_verified_number_is_mailed(): void
    {
        $this->texts();
        [$owner, $role] = $this->team();
        $verified = User::factory()->create(['email' => 'phone.verified@gmail.com', 'phone' => '+447700900444', 'email_verified_at' => null, 'phone_verified_at' => now()]);

        $this->add($owner, $role, ['name' => 'X', 'email' => 'other.address@gmail.com', 'phone' => '+447700900444'])
            ->assertSessionHas('warning', __('messages.member_added_different_email', ['email' => 'phone.verified@gmail.com']));

        Bus::assertNotDispatched(SendQueuedSms::class);
        Notification::assertSentTo($verified, AddedMemberNotification::class);
    }

    public function test_the_doors_refuse_before_anything_is_looked_up(): void
    {
        config(['app.hosted' => true]);
        [$owner, $role] = $this->team();
        foreach (range(1, 5) as $i) {
            $role->users()->attach(User::factory()->create()->id, ['level' => 'admin']);
        }

        $this->from('/somewhere')->add($owner, $role, ['name' => 'X', 'email' => 'sixth@gmail.com'])
            ->assertRedirect('/somewhere')
            ->assertSessionHas('error', __('messages.team_member_limit'));
        $this->assertFalse(User::where('email', 'sixth@gmail.com')->exists());
    }
}
