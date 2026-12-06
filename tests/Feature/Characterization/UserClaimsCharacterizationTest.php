<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Accounts\AccountClaims;
use App\Services\Admin\AuditService;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What an account takes over once it has proved an address or a phone number, asked of the model
 * directly: claimRolesByEmail(), claimSchedule() (with the listers it keeps listing),
 * claimSalesByEmail() and claimRolesByPhone(). Pinned one write at a time ahead of their move out
 * of App\Models\User (REFACTOR_PLAN.md P-B).
 */
class UserClaimsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function placeholder(array $attrs = []): Role
    {
        $role = new Role;
        $role->subdomain = 'act'.strtolower(Str::random(10));
        $role->type = 'talent';
        $role->name = 'The Wandering Few';
        $role->email = 'band@gmail.com';
        $role->timezone = 'America/New_York';
        $role->plan_type = 'free';

        foreach ($attrs as $key => $value) {
            $role->{$key} = $value;
        }

        $role->save();

        return $role->fresh();
    }

    private function account(array $attrs = []): User
    {
        return User::factory()->create($attrs + ['email_verified_at' => now()]);
    }

    private function level(User $user, Role $role): ?string
    {
        return DB::table('role_user')->where('user_id', $user->id)->where('role_id', $role->id)->value('level');
    }

    public function test_an_unverified_account_claims_nothing_by_email(): void
    {
        $placeholder = $this->placeholder();
        $user = $this->account(['email' => 'band@gmail.com', 'email_verified_at' => null]);

        $this->assertFalse((new AccountClaims($user))->claimRolesByEmail());
        $this->assertNull($placeholder->fresh()->user_id);
    }

    public function test_a_verified_account_claims_its_placeholders_and_no_others(): void
    {
        EventFacade::fake([Verified::class]);
        $first = $this->placeholder();
        $second = $this->placeholder();
        $owned = $this->createRole($this->createOwner(), 'talent', ['email' => 'band@gmail.com']);
        $elsewhere = $this->placeholder(['email' => 'other@gmail.com']);
        $user = $this->account(['email' => 'band@gmail.com']);

        $this->assertTrue((new AccountClaims($user))->claimRolesByEmail());

        foreach ([$first, $second] as $role) {
            $fresh = $role->fresh();
            $this->assertSame($user->id, $fresh->user_id);
            $this->assertNotNull($fresh->email_verified_at);
            $this->assertNull($fresh->phone_verified_at);
            $this->assertSame('owner', $this->level($user, $role));
        }
        EventFacade::assertDispatched(Verified::class, 2);
        $this->assertNotSame($user->id, $owned->fresh()->user_id);
        $this->assertNull($elsewhere->fresh()->user_id);
        // One of them becomes the default schedule (the query has no order).
        $this->assertContains($user->fresh()->default_role_id, [$first->id, $second->id]);
        $this->assertSame(2, DB::table('audit_logs')->where('action', AuditService::SCHEDULE_CLAIM)->where('user_id', $user->id)->count());

        $this->assertFalse((new AccountClaims($user->fresh()))->claimRolesByEmail());
    }

    public function test_claiming_keeps_an_existing_default_schedule(): void
    {
        $mine = $this->createRole($this->createOwner(), 'venue');
        $placeholder = $this->placeholder();
        $user = $this->account(['email' => 'band@gmail.com']);
        $user->default_role_id = $mine->id;
        $user->save();

        $this->assertTrue((new AccountClaims($user->fresh()))->claimSchedule($placeholder));
        $this->assertSame($mine->id, $user->fresh()->default_role_id);
    }

    public function test_a_claim_by_phone_stamps_the_phone_and_not_the_address(): void
    {
        EventFacade::fake([Verified::class]);
        $placeholder = $this->placeholder(['phone' => '+15555550120']);
        $user = $this->account();

        $this->assertTrue((new AccountClaims($user))->claimSchedule($placeholder, 'phone'));

        $fresh = $placeholder->fresh();
        $this->assertSame($user->id, $fresh->user_id);
        $this->assertNotNull($fresh->phone_verified_at);
        $this->assertNull($fresh->email_verified_at);
        EventFacade::assertNotDispatched(Verified::class);
        $this->assertSame('owner', $this->level($user, $placeholder));
    }

    public function test_a_schedule_no_longer_claimable_is_not_claimed(): void
    {
        $placeholder = $this->placeholder(['email_verified_at' => now()]);
        $user = $this->account();

        $this->assertFalse((new AccountClaims($user))->claimSchedule($placeholder));
        $this->assertNull($placeholder->fresh()->user_id);
        $this->assertNull($this->level($user, $placeholder));
        $this->assertNull($user->fresh()->default_role_id);
        $this->assertSame(0, DB::table('audit_logs')->where('action', AuditService::SCHEDULE_CLAIM)->count());
    }

    public function test_claiming_keeps_the_schedules_that_listed_the_act_listing_it(): void
    {
        $placeholder = $this->placeholder(['approved_subdomains' => ['kept-one']]);
        $promoter = $this->createRole($this->createOwner(), 'venue');
        $asker = $this->createRole($this->createOwner(), 'venue');
        $listed = $this->createEvent($placeholder, ['user_id' => $promoter->user_id, 'creator_role_id' => $promoter->id, 'is_accepted' => true]);
        $pending = $this->createEvent($placeholder, ['user_id' => $asker->user_id, 'creator_role_id' => $asker->id]);
        DB::table('event_role')->where('event_id', $pending->id)->update(['is_accepted' => null]);
        // An event the act made for itself names nobody else.
        $this->createEvent($placeholder, ['user_id' => $promoter->user_id, 'creator_role_id' => $placeholder->id, 'is_accepted' => true]);
        $user = $this->account();

        $this->assertTrue((new AccountClaims($user))->claimSchedule($placeholder));

        $this->assertSame(['kept-one', $promoter->subdomain], $placeholder->fresh()->approved_subdomains);
    }

    public function test_claiming_with_no_listers_leaves_the_pre_approvals_alone(): void
    {
        $placeholder = $this->placeholder();
        $user = $this->account();

        $this->assertTrue((new AccountClaims($user))->claimSchedule($placeholder));
        $this->assertNull($placeholder->fresh()->approved_subdomains);
    }

    public function test_an_account_with_an_empty_address_claims_nothing_by_email(): void
    {
        $placeholder = $this->placeholder(['email' => '']);
        $user = $this->account(['email' => '']);

        $this->assertFalse((new AccountClaims($user))->claimRolesByEmail());
        $this->assertNull($placeholder->fresh()->user_id);
    }

    public function test_sales_with_the_verified_address_are_linked_and_no_others(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'venue');
        $event = $this->createEvent($schedule);
        $mine = $this->createSale($event, $schedule, ['email' => 'buyer@gmail.com', 'user_id' => null]);
        $taken = $this->createSale($event, $schedule, ['email' => 'buyer@gmail.com', 'user_id' => $owner->id]);
        $theirs = $this->createSale($event, $schedule, ['email' => 'someone@gmail.com', 'user_id' => null]);

        $unverified = $this->account(['email' => 'buyer@gmail.com', 'email_verified_at' => null]);
        $this->assertFalse((new AccountClaims($unverified))->claimSalesByEmail());
        $this->assertNull(Sale::find($mine->id)->user_id);

        $unverified->forceFill(['email_verified_at' => now()])->saveQuietly();
        $this->assertTrue((new AccountClaims($unverified->fresh()))->claimSalesByEmail());
        $this->assertSame($unverified->id, Sale::find($mine->id)->user_id);
        $this->assertSame($owner->id, Sale::find($taken->id)->user_id);
        $this->assertNull(Sale::find($theirs->id)->user_id);

        $this->assertFalse((new AccountClaims($unverified->fresh()))->claimSalesByEmail());
    }

    public function test_a_phone_that_is_no_number_claims_nothing(): void
    {
        $user = $this->account();

        $this->assertFalse((new AccountClaims($user))->claimRolesByPhone('not a number'));
        $this->assertNull($user->fresh()->phone);
        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_a_stub_claiming_its_own_number_keeps_its_schedules(): void
    {
        $venue = $this->createRole($this->createOwner(), 'venue');
        $stub = User::factory()->create(['password' => null, 'phone' => '+15555550170']);
        $this->followRole($stub, $venue, 'admin');

        $this->assertFalse((new AccountClaims($stub->fresh()))->claimRolesByPhone('+15555550170'));
        $this->assertSame('admin', $this->level($stub, $venue));
    }

    public function test_an_account_signed_in_by_google_is_no_stub(): void
    {
        $user = $this->account();
        $venue = $this->createRole($this->createOwner(), 'venue');
        $google = User::factory()->create(['password' => null, 'google_id' => 'g-123', 'phone' => '+15555550171']);
        $this->followRole($google, $venue, 'admin');

        $this->assertFalse((new AccountClaims($user))->claimRolesByPhone('+15555550171'));
        $this->assertSame('admin', $this->level($google, $venue));
        $this->assertSame('+15555550171', $google->fresh()->phone);
    }

    public function test_a_phone_takes_over_the_stub_that_carried_it(): void
    {
        $user = $this->account();
        $venue = $this->createRole($this->createOwner(), 'venue');
        $talent = $this->createRole($this->createOwner(), 'talent');
        $both = $this->createRole($this->createOwner(), 'venue');

        $stub = User::factory()->create(['password' => null, 'phone' => '+15555550130']);
        $stub->forceFill(['phone_verified_at' => now(), 'default_role_id' => $venue->id])->saveQuietly();
        $this->followRole($stub, $venue, 'admin');
        $this->followRole($stub, $talent, 'follower');
        $this->followRole($stub, $both, 'admin');
        $this->followRole($user, $both, 'viewer');

        $real = User::factory()->create(['phone' => '+15555550131']);
        $this->followRole($real, $talent, 'admin');

        $this->assertTrue((new AccountClaims($user))->claimRolesByPhone('+1 (555) 555-0130'));

        $this->assertSame('admin', $this->level($user, $venue));
        $this->assertSame('follower', $this->level($user, $talent));
        // Already there: kept at its own level.
        $this->assertSame('viewer', $this->level($user, $both));
        $stub = $stub->fresh();
        $this->assertSame(0, DB::table('role_user')->where('user_id', $stub->id)->count());
        $this->assertNull($stub->phone);
        $this->assertNull($stub->phone_verified_at);
        $this->assertNull($stub->default_role_id);
        $this->assertNull($stub->password);
        $user = $user->fresh();
        $this->assertSame('+15555550130', $user->phone);
        $this->assertNotNull($user->phone_verified_at);

        // An account with a way to sign in is not a stub, whatever its number.
        $this->assertFalse((new AccountClaims($user))->claimRolesByPhone('+15555550131'));
        $this->assertSame('admin', $this->level($real, $talent));
        $this->assertSame('+15555550131', $real->fresh()->phone);
    }

    public function test_a_stub_with_nothing_new_claims_nothing_but_its_number(): void
    {
        $user = $this->account();
        $venue = $this->createRole($this->createOwner(), 'venue');
        $stub = User::factory()->create(['password' => null, 'phone' => '+15555550132']);
        $this->followRole($stub, $venue, 'follower');
        $this->followRole($user, $venue, 'follower');

        $this->assertFalse((new AccountClaims($user))->claimRolesByPhone('+15555550132'));
        $this->assertSame(0, DB::table('role_user')->where('user_id', $stub->id)->count());
        $this->assertSame('+15555550132', $user->fresh()->phone);
    }

    public function test_a_verified_phone_of_its_own_is_kept_and_an_unverified_one_replaced(): void
    {
        $kept = $this->account(['phone' => '+15555550140']);
        $kept->forceFill(['phone_verified_at' => now()])->saveQuietly();
        (new AccountClaims($kept->fresh()))->claimRolesByPhone('+15555550141');
        $this->assertSame('+15555550140', $kept->fresh()->phone);

        $replaced = $this->account(['phone' => '+15555550142']);
        $replaced->forceFill(['phone_verified_at' => null])->saveQuietly();
        (new AccountClaims($replaced->fresh()))->claimRolesByPhone('+15555550143');
        $this->assertSame('+15555550143', $replaced->fresh()->phone);
        $this->assertNotNull($replaced->fresh()->phone_verified_at);
    }

    public function test_a_phone_claims_this_years_placeholders_carrying_it(): void
    {
        $user = $this->account();
        $fresh = $this->placeholder(['phone' => '+15555550150']);
        $second = $this->placeholder(['phone' => '+15555550150']);
        $old = $this->placeholder(['phone' => '+15555550150']);
        Role::whereKey($old->id)->update(['created_at' => now()->subYear()->subDay()]);
        $owned = $this->createRole($this->createOwner(), 'talent', ['phone' => '+15555550150']);

        $this->assertTrue((new AccountClaims($user))->claimRolesByPhone('+15555550150'));

        foreach ([$fresh, $second] as $role) {
            $role = $role->fresh();
            $this->assertSame($user->id, $role->user_id);
            $this->assertNotNull($role->phone_verified_at);
            $this->assertSame('owner', $this->level($user, $role));
        }
        $this->assertSame($fresh->id, $user->fresh()->default_role_id);
        $this->assertNull($old->fresh()->user_id);
        $this->assertNotSame($user->id, $owned->fresh()->user_id);
    }

    public function test_a_phone_claim_keeps_an_existing_default_schedule(): void
    {
        $mine = $this->createRole($this->createOwner(), 'venue');
        $user = $this->account();
        $user->default_role_id = $mine->id;
        $user->save();
        $this->placeholder(['phone' => '+15555550160']);

        $this->assertTrue((new AccountClaims($user->fresh()))->claimRolesByPhone('+15555550160'));
        $this->assertSame($mine->id, $user->fresh()->default_role_id);
    }
}
