<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Plans\GrantedNewSchedules;
use App\Services\Schedules\SchedulePlan;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A platform admin can give an account every schedule it makes from now on, on a plan we give away
 * (GrantedNewSchedules): the switch on a schedule's plan card sets it for that schedule's owner,
 * and the new-schedule page and the API both start the account's next schedule on it, as a grant
 * that carries the page credit.
 */
class GrantedNewSchedulesTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => true, 'app.is_nexus' => true]);
    }

    private function actingAsAdmin(): self
    {
        if (! Route::has('admin.schedules.update')) {
            $this->markTestSkipped('Hosted-only admin routes are not registered in this environment.');
        }

        return $this->withSession(['admin_password_confirmed_at' => now()->timestamp])
            ->actingAs($this->createOwner(true));
    }

    private function savePlan(Role $role, array $fields): void
    {
        $this->actingAsAdmin()
            ->put(route('admin.schedules.update', ['role' => UrlUtils::encodeId($role->id)]), $fields + [
                'plan_term' => 'year',
                'plan_expires' => '3000-01-01',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.schedules'));
    }

    private function grantedOwner(string $plan = 'enterprise'): User
    {
        $owner = $this->createOwner();
        GrantedNewSchedules::setFor($owner, $plan);

        return $owner;
    }

    public function test_the_plan_card_switch_gives_the_owners_new_schedules_the_plan(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['plan_type' => 'free', 'plan_expires' => null]);

        $this->savePlan($role, ['plan_type' => 'enterprise', 'owner_new_schedules' => '1']);
        $this->assertSame('enterprise', $owner->fresh()->new_schedule_plan);

        $this->savePlan($role, ['plan_type' => 'enterprise', 'owner_new_schedules' => '0']);
        $this->assertNull($owner->fresh()->new_schedule_plan, 'turned off, new schedules start on Free again');
    }

    public function test_a_free_plan_gives_nothing_and_a_card_without_the_switch_changes_nothing(): void
    {
        $owner = $this->grantedOwner('pro');
        $role = $this->createRole($owner, 'venue');

        $this->savePlan($role, ['plan_type' => 'enterprise']);
        $this->assertSame('pro', $owner->fresh()->new_schedule_plan, 'a post without the switch leaves it alone');

        $this->savePlan($role, ['plan_type' => 'free', 'owner_new_schedules' => '1']);
        $this->assertNull($owner->fresh()->new_schedule_plan, 'Free is not a plan to give away');
    }

    public function test_the_card_shows_the_switch_as_it_is(): void
    {
        $owner = $this->grantedOwner();
        $role = $this->createRole($owner, 'venue');

        $html = $this->actingAsAdmin()
            ->get(route('admin.schedules.edit', ['role' => UrlUtils::encodeId($role->id)]))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/<input type="checkbox" id="owner_new_schedules"[^>]*checked/', $html);
        $this->assertStringContainsString(__('messages.owner_new_schedules_plan'), $html);
    }

    public function test_a_schedule_made_on_the_page_starts_on_the_granted_plan(): void
    {
        $owner = $this->grantedOwner();
        $this->actingAs($owner);

        $role = $this->submitNewScheduleForm('venue');

        $this->assertSame('enterprise', $role->plan_type);
        $this->assertSame(GrantedNewSchedules::EXPIRES, $role->plan_expires);
        $this->assertSame('admin', $role->plan_source);
        $this->assertSame('granted_plan', (new SchedulePlan($role))->creditChipReason(), 'a grant carries the page credit');
    }

    public function test_an_account_without_it_starts_as_before(): void
    {
        $this->actingAs($this->createOwner());

        $role = $this->submitNewScheduleForm('venue');

        $this->assertNull($role->plan_source);
        $this->assertNotSame(GrantedNewSchedules::EXPIRES, $role->plan_expires);
    }

    public function test_a_schedule_made_over_the_api_starts_on_the_granted_plan(): void
    {
        Notification::fake();
        $owner = $this->grantedOwner('pro');
        $raw = 'testapikey_'.Str::random(24);
        $owner->api_key = substr(hash('sha256', $raw), 0, 8);
        $owner->api_key_hash = Hash::make($raw);
        $owner->save();

        $this->postJson('/api/schedules', ['name' => 'Granted Hall', 'type' => 'venue'], ['X-API-Key' => $raw])->assertCreated();

        $role = Role::where('name', 'Granted Hall')->firstOrFail();
        $this->assertSame('pro', $role->plan_type);
        $this->assertSame('admin', $role->plan_source);
        $this->assertTrue($role->isPro());
    }

    public function test_off_hosted_there_are_no_plans_to_give(): void
    {
        config(['app.hosted' => false]);
        $owner = $this->grantedOwner();
        $role = new Role;

        GrantedNewSchedules::applyTo($role, $owner);

        $this->assertNull($role->plan_source);
    }
}
