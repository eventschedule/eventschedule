<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\User;
use App\Services\Demo\DemoService;
use App\Services\Schedules\ScheduleAccess;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins who may see, edit, claim and index a schedule, and whether an event attaching to it is
 * accepted, rule by rule, ahead of the move of Role's access and claim rules out of the model
 * (REFACTOR_PLAN.md P-B): registration, the account a subscription mints, demo content (in PHP and
 * in SQL), placeholders, guest visibility, a verified contact, indexability, edit rights and event
 * acceptance. hasRealOwner() and isClaimed() stay on the model and are read here only through these.
 */
class ScheduleAccessCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true]);
    }

    private function schedule(array $attrs = [], ?User $owner = null): Role
    {
        return $this->createRole($owner ?? $this->createOwner(), 'venue', $attrs);
    }

    /** A schedule nobody runs: the owner id is a stranger's and the pivot names nobody. */
    private function placeholder(array $attrs = []): Role
    {
        $role = $this->schedule(['email_verified_at' => null] + $attrs);
        DB::table('role_user')->where('role_id', $role->id)->delete();
        DB::table('roles')->where('id', $role->id)->update(['email_verified_at' => null] + array_intersect_key($attrs, ['phone_verified_at' => 1]));

        return Role::find($role->id);
    }

    private function member(Role $role, string $level): User
    {
        $user = $this->createOwner();
        $role->users()->attach($user->id, ['level' => $level]);

        return $user;
    }

    public function test_registered_and_the_account_a_subscription_mints(): void
    {
        $this->assertTrue((new ScheduleAccess($this->schedule(['email' => 'a@mailbox.org', 'phone' => null])))->isRegistered());
        $this->assertTrue((new ScheduleAccess($this->schedule(['email' => null, 'phone' => '+15551234567'])))->isRegistered());
        $this->assertFalse((new ScheduleAccess($this->schedule(['email' => null, 'phone' => null])))->isRegistered());

        $claimed = $this->schedule();
        $this->assertTrue((new ScheduleAccess($claimed))->willCreateAccountOnConfirm());
        $this->assertFalse((new ScheduleAccess($this->schedule(['email_verified_at' => null])->fresh()->forceFill(['email_verified_at' => null])))->willCreateAccountOnConfirm());
        $this->assertFalse((new ScheduleAccess($this->schedule(['subdomain' => DemoService::DEMO_ROLE_SUBDOMAIN])))->willCreateAccountOnConfirm());

        config(['app.hosted' => false, 'app.allow_registration' => false]);
        $this->assertFalse((new ScheduleAccess($claimed))->willCreateAccountOnConfirm());
        config(['app.allow_registration' => true]);
        $this->assertTrue((new ScheduleAccess($claimed))->willCreateAccountOnConfirm());
    }

    public function test_demo_content_in_php_and_in_sql(): void
    {
        $demoOwner = $this->createOwner();
        $demoOwner->forceFill(['email' => DemoService::DEMO_EMAIL])->save();

        $byEmail = $this->schedule(['email' => 'CONTACT@eventschedule.com ']);
        $bySubdomain = $this->schedule(['subdomain' => DemoService::DEMO_ROLE_SUBDOMAIN]);
        $byOwner = $this->schedule([], $demoOwner);
        $plain = $this->schedule(['email' => 'venue@mailbox.org']);
        $noEmail = $this->schedule(['email' => null, 'phone' => '+15551234567', 'phone_verified_at' => now()]);
        $ownerless = $this->schedule(['email' => 'other@mailbox.org']);
        DB::table('roles')->where('id', $ownerless->id)->update(['user_id' => null]);
        $ownerless = Role::find($ownerless->id);

        $sql = fn () => Role::query()->demoContent()->orderBy('id')->pluck('id')->all();
        $notSql = fn () => Role::query()->whereNot(fn ($q) => ScheduleAccess::constrainDemoContent($q))->orderBy('id')->pluck('id')->all();
        $this->assertSame([$byEmail->id, $bySubdomain->id, $byOwner->id], $sql());
        $this->assertSame([$plain->id, $noEmail->id, $ownerless->id], $notSql());

        foreach ([$byEmail, $bySubdomain, $byOwner] as $role) {
            $this->assertTrue((new ScheduleAccess($role))->isDemoContent(), $role->subdomain);
        }
        foreach ([$plain, $noEmail, $ownerless] as $role) {
            $this->assertFalse((new ScheduleAccess($role))->isDemoContent(), $role->subdomain);
        }
        $this->assertTrue((new ScheduleAccess($byOwner))->isDemoContent($demoOwner->id));
        $this->assertFalse((new ScheduleAccess($byOwner))->isDemoContent(0));
        $this->assertFalse((new ScheduleAccess($plain))->isDemoContent($plain->user_id + 1000));
        $this->assertTrue((new ScheduleAccess($plain))->isDemoContent($plain->user_id));
        $this->assertFalse((new ScheduleAccess($ownerless))->isDemoContent(0));

        // Demo content exists on the hosted install and in the test suite, nowhere else.
        config(['app.is_testing' => false]);
        $this->assertTrue((new ScheduleAccess($byEmail))->isDemoContent());
        $this->assertSame([$byEmail->id, $bySubdomain->id, $byOwner->id], $sql());
        config(['app.hosted' => false]);
        $this->assertFalse((new ScheduleAccess($byEmail))->isDemoContent());
        $this->assertSame([], $sql());
        config(['app.is_testing' => true]);
        $this->assertTrue((new ScheduleAccess($byEmail))->isDemoContent());
    }

    public function test_a_placeholder_may_be_claimed(): void
    {
        $this->assertTrue((new ScheduleAccess($this->placeholder()))->isClaimable());
        $this->assertFalse((new ScheduleAccess($this->placeholder(['is_deleted' => true])))->isClaimable());
        $this->assertFalse((new ScheduleAccess($this->placeholder(['phone' => '+15551234567', 'phone_verified_at' => now()])))->isClaimable());
        $verified = $this->placeholder();
        $verified->email_verified_at = now();
        $this->assertFalse((new ScheduleAccess($verified))->isClaimable());
        $this->assertFalse((new ScheduleAccess($this->placeholder(['subdomain' => DemoService::DEMO_ROLE_SUBDOMAIN])))->isClaimable());
        $this->assertFalse((new ScheduleAccess($this->placeholder(['subdomain' => 'demo-night'])))->isClaimable());
        $this->assertTrue((new ScheduleAccess($this->placeholder(['subdomain' => 'mydemo-night'])))->isClaimable());
        $this->assertFalse((new ScheduleAccess($this->schedule(['email_verified_at' => null])->forceFill(['email_verified_at' => null])))->isClaimable());
    }

    public function test_who_a_schedules_guest_routes_answer(): void
    {
        $claimed = $this->schedule();
        $placeholder = $this->placeholder();
        $unpublished = $this->schedule();
        DB::table('roles')->where('id', $unpublished->id)->update(['email_verified_at' => null]);
        $unpublished = Role::find($unpublished->id);
        $deleted = $this->schedule(['is_deleted' => true]);

        $stranger = $this->createOwner();
        $admin = $this->createOwner(true);
        $viewer = $this->member($unpublished, 'viewer');
        $follower = $this->member($unpublished, 'follower');

        $this->assertTrue((new ScheduleAccess($claimed))->isVisibleToGuest(null));
        $this->assertTrue((new ScheduleAccess($placeholder))->isVisibleToGuest(null));
        $this->assertFalse((new ScheduleAccess($deleted))->isVisibleToGuest(null));
        $this->assertFalse((new ScheduleAccess($deleted))->isVisibleToGuest($admin));
        $this->assertFalse((new ScheduleAccess($unpublished))->isVisibleToGuest(null));
        $this->assertFalse((new ScheduleAccess($unpublished))->isVisibleToGuest($stranger));
        $this->assertFalse((new ScheduleAccess($unpublished))->isVisibleToGuest($follower));
        $this->assertTrue((new ScheduleAccess($unpublished))->isVisibleToGuest($viewer));
        $this->assertTrue((new ScheduleAccess($unpublished))->isVisibleToGuest($admin));

        $this->assertSame($claimed->id, ScheduleAccess::findForGuestOrFail($claimed->subdomain)->id);
        $this->assertSame($placeholder->id, ScheduleAccess::findForGuestOrFail($placeholder->subdomain)->id);
        foreach (['nothing-here', $unpublished->subdomain, $deleted->subdomain] as $subdomain) {
            try {
                ScheduleAccess::findForGuestOrFail($subdomain);
                $this->fail('found '.$subdomain);
            } catch (ModelNotFoundException $e) {
                $this->assertSame(Role::class, $e->getModel());
            }
        }

        $this->actingAs($viewer);
        $this->assertSame($unpublished->id, ScheduleAccess::findForGuestOrFail($unpublished->subdomain)->id);
    }

    public function test_a_verified_contact_in_php_and_in_sql(): void
    {
        $cases = [
            'email' => [['email' => 'a@mailbox.org', 'email_verified_at' => now()], true],
            'email unverified' => [['email' => 'a@mailbox.org', 'email_verified_at' => null], false],
            'email empty' => [['email' => '', 'email_verified_at' => now()], false],
            'email null' => [['email' => null, 'email_verified_at' => now()], false],
            'phone' => [['email' => null, 'email_verified_at' => null, 'phone' => '+15551234567', 'phone_verified_at' => now()], true],
            'phone unverified' => [['email' => null, 'email_verified_at' => null, 'phone' => '+15551234567', 'phone_verified_at' => null], false],
            'phone empty' => [['email' => null, 'email_verified_at' => null, 'phone' => '', 'phone_verified_at' => now()], false],
            'phone null' => [['email' => null, 'email_verified_at' => null, 'phone' => null, 'phone_verified_at' => now()], false],
            'no owner' => [['email' => 'a@mailbox.org', 'email_verified_at' => now(), 'user_id' => null], false],
        ];

        $expected = [];
        foreach ($cases as $name => [$attrs, $verified]) {
            $role = $this->schedule();
            DB::table('roles')->where('id', $role->id)->update($attrs);
            $role = Role::find($role->id);
            $this->assertSame($verified, (new ScheduleAccess($role))->hasVerifiedContact(), $name);
            if ($verified) {
                $expected[] = $role->id;
            }
        }

        $this->assertSame($expected, Role::query()->where(fn ($q) => ScheduleAccess::constrainVerifiedContact($q))->orderBy('id')->pluck('id')->all());
    }

    public function test_an_indexable_host_in_php_and_in_sql(): void
    {
        $indexable = $this->schedule();
        $deleted = $this->schedule(['is_deleted' => true]);
        $unverified = $this->schedule();
        DB::table('roles')->where('id', $unverified->id)->update(['email_verified_at' => null]);
        $unverified = Role::find($unverified->id);
        $demo = $this->schedule(['subdomain' => DemoService::DEMO_ROLE_SUBDOMAIN]);

        $this->assertTrue((new ScheduleAccess($indexable))->isIndexableHost());
        $this->assertFalse((new ScheduleAccess($deleted))->isIndexableHost());
        $this->assertFalse((new ScheduleAccess($unverified))->isIndexableHost());
        $this->assertFalse((new ScheduleAccess($demo))->isIndexableHost());
        $this->assertFalse((new ScheduleAccess($indexable))->isIndexableHost($indexable->user_id));
        $this->assertTrue((new ScheduleAccess($indexable))->isIndexableHost(0));
        $this->assertFalse((new ScheduleAccess((new Role)->forceFill($indexable->getAttributes())))->isIndexableHost());

        $this->assertSame([$indexable->id], Role::query()->indexableHost()->pluck('id')->all());
        $this->assertSame([$indexable->id], Role::query()->where(fn ($q) => ScheduleAccess::constrainIndexableHost($q))->pluck('id')->all());
    }

    public function test_who_may_edit_a_schedule(): void
    {
        $claimed = $this->schedule();
        $owner = $claimed->user;
        $admin = $this->member($claimed, 'admin');
        $viewer = $this->member($claimed, 'viewer');
        $follower = $this->member($claimed, 'follower');

        $this->assertFalse((new ScheduleAccess($claimed))->isEditableBy(null));
        $this->assertTrue((new ScheduleAccess($claimed))->isEditableBy($owner));
        $this->assertTrue((new ScheduleAccess($claimed))->isEditableBy($admin));
        $this->assertFalse((new ScheduleAccess($claimed))->isEditableBy($viewer));
        $this->assertFalse((new ScheduleAccess($claimed))->isEditableBy($follower));
        $this->assertFalse((new ScheduleAccess($claimed))->isEditableBy($this->createOwner()));

        // Nobody runs it: anybody who follows it may tidy it.
        $placeholder = $this->placeholder();
        $this->assertTrue((new ScheduleAccess($placeholder))->isEditableBy($this->member($placeholder, 'follower')));
        $this->assertFalse((new ScheduleAccess($placeholder))->isEditableBy($this->createOwner()));

        // An owner who never verified still runs it.
        $unverified = $this->schedule();
        DB::table('roles')->where('id', $unverified->id)->update(['email_verified_at' => null]);
        $unverified = Role::find($unverified->id);
        $this->assertFalse((new ScheduleAccess($unverified))->isEditableBy($this->member($unverified, 'follower')));

        // A verified contact with nobody behind the owner id is still a claimed schedule.
        $stamped = $this->schedule();
        DB::table('role_user')->where('role_id', $stamped->id)->delete();
        $stamped = Role::find($stamped->id);
        $this->assertFalse((new ScheduleAccess($stamped))->isEditableBy($this->member($stamped, 'follower')));
    }

    public function test_whether_an_event_request_is_accepted(): void
    {
        // A claimed schedule answers with the column as it is stored, an integer, not a bool.
        $this->assertSame(1, (new ScheduleAccess($this->schedule(['accept_requests' => true])))->acceptEventRequests());
        $this->assertSame(0, (new ScheduleAccess($this->schedule(['accept_requests' => false])))->acceptEventRequests());
        $this->assertTrue((new ScheduleAccess($this->placeholder(['accept_requests' => false])))->acceptEventRequests());

        $moderated = $this->schedule(['accept_requests' => true, 'require_approval' => true, 'approved_subdomains' => ['friends']]);
        $friend = $this->schedule(['subdomain' => 'friends']);
        $stranger = $this->schedule();

        $this->assertFalse((new ScheduleAccess($moderated))->autoAcceptsEventFrom());
        $this->assertFalse((new ScheduleAccess($moderated))->autoAcceptsEventFrom($this->createOwner(), $stranger));
        $this->assertTrue((new ScheduleAccess($moderated))->autoAcceptsEventFrom(null, $friend));
        $this->assertTrue((new ScheduleAccess($moderated))->autoAcceptsEventFrom($moderated->user));
        $this->assertTrue((new ScheduleAccess($moderated))->autoAcceptsEventFrom($this->member($moderated, 'viewer')));
        $this->assertFalse((new ScheduleAccess($moderated))->autoAcceptsEventFrom($this->member($moderated, 'follower')));

        $this->assertTrue((new ScheduleAccess($this->schedule(['accept_requests' => true, 'require_approval' => false])))->autoAcceptsEventFrom());
        $this->assertFalse((new ScheduleAccess($this->schedule(['accept_requests' => false, 'require_approval' => false])))->autoAcceptsEventFrom());
        $this->assertTrue((new ScheduleAccess($this->schedule(['accept_requests' => true, 'require_approval' => false, 'approved_subdomains' => null])))->autoAcceptsEventFrom(null, $stranger));
        $this->assertFalse((new ScheduleAccess($this->schedule(['accept_requests' => true, 'require_approval' => true, 'approved_subdomains' => null])))->autoAcceptsEventFrom(null, $friend));

        $nobody = $this->schedule(['accept_requests' => false, 'require_approval' => true]);
        DB::table('roles')->where('id', $nobody->id)->update(['user_id' => null]);
        $this->assertTrue((new ScheduleAccess(Role::find($nobody->id)))->autoAcceptsEventFrom());
    }
}
