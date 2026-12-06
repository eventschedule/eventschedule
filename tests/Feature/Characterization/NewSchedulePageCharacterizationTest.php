<?php

namespace Tests\Feature\Characterization;

use App\Models\User;
use App\Services\Demo\DemoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The new-schedule page's door (RoleController::create()), pinned before its reads become a page
 * view-model (docs/REFACTOR_PLAN.md, lane 12): what it refuses, what it records on the account
 * and what it restores into the session. FirstScheduleFormTest, SignupScheduleNameTest and the
 * HTML snapshots hold the form it draws.
 */
class NewSchedulePageCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_the_demo_account_is_sent_back(): void
    {
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL]);

        $this->actingAs($demo)->from('/somewhere')->get('/new/talent')
            ->assertRedirect('/somewhere')
            ->assertSessionHas('error', __('messages.not_authorized'));

        $this->assertNull($demo->fresh()->schedule_form_viewed_at);
    }

    public function test_on_hosted_a_fifty_first_schedule_is_sent_home(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        $now = now();
        for ($i = 0; $i < 50; $i++) {
            $id = DB::table('roles')->insertGetId([
                'subdomain' => 'mine-'.$i, 'name' => 'Mine '.$i, 'type' => 'talent', 'user_id' => $owner->id,
                'timezone' => 'UTC', 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('role_user')->insert(['user_id' => $owner->id, 'role_id' => $id, 'level' => 'owner', 'created_at' => $now, 'updated_at' => $now]);
        }

        $this->actingAs($owner)->get('https://app.'.parse_url(config('app.url'), PHP_URL_HOST).'/new/talent')
            ->assertRedirect(route('home'))
            ->assertSessionHas('error', __('messages.schedule_limit'));
    }

    public function test_on_hosted_a_fiftieth_schedule_is_offered(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        $now = now();
        for ($i = 0; $i < 49; $i++) {
            $id = DB::table('roles')->insertGetId([
                'subdomain' => 'mine-'.$i, 'name' => 'Mine '.$i, 'type' => 'talent', 'user_id' => $owner->id,
                'timezone' => 'UTC', 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('role_user')->insert(['user_id' => $owner->id, 'role_id' => $id, 'level' => 'owner', 'created_at' => $now, 'updated_at' => $now]);
        }

        $this->actingAs($owner)->get('https://app.'.parse_url(config('app.url'), PHP_URL_HOST).'/new/talent')
            ->assertOk()->assertViewIs('role.create');
    }

    public function test_the_first_visit_is_stamped_once(): void
    {
        $user = User::factory()->create();
        $this->travelTo('2026-07-01 10:00:00');
        $this->actingAs($user)->get('/new/venue')->assertOk();
        $first = $user->fresh()->schedule_form_viewed_at;
        $this->assertNotNull($first);

        $this->travelTo('2026-07-02 10:00:00');
        $this->actingAs($user)->get('/new/venue')->assertOk();
        $this->assertEquals($first, $user->fresh()->schedule_form_viewed_at, 'a first-touch stamp');
    }

    public function test_a_first_schedule_keeps_its_type_and_name_on_the_account(): void
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['pending_schedule_name' => 'kept-name']);

        $role = $this->actingAs($user->fresh())->get('/new/curator')->assertOk()->viewData('role');

        $fresh = $user->fresh();
        $this->assertSame('curator', $fresh->pending_schedule_type);
        $this->assertSame('kept-name', $fresh->pending_schedule_name, 'a name is never replaced by an absent one');
        $this->assertSame('Kept Name', $role->name, 'the name kept on the account stands in for the session copy');
    }

    public function test_an_owner_keeps_no_pending_choice(): void
    {
        $owner = $this->createOwner();
        $this->createRole($owner, 'talent');

        $this->actingAs($owner)->withSession(['signup_schedule_name' => 'blue-room'])->get('/new/venue')
            ->assertOk()->assertSessionMissing('signup_schedule_name');

        $this->assertNull($owner->fresh()->pending_schedule_type);
    }

    /** The name kept on the account stands in only for a first schedule. */
    public function test_an_owner_is_not_given_the_name_kept_on_the_account(): void
    {
        $owner = $this->createOwner();
        $this->createRole($owner, 'talent');
        DB::table('users')->where('id', $owner->id)->update(['pending_schedule_name' => 'old-claim']);

        $role = $this->actingAs($owner->fresh())->get('/new/venue')->assertOk()->viewData('role');

        $this->assertNull($role->name);
    }

    public function test_a_pending_action_token_is_restored_into_the_session(): void
    {
        $user = User::factory()->create();
        Cache::put('pending_action:tok123', ['signup_schedule_name' => 'green-hall', 'pending_follow' => 'somewhere'], 60);

        $response = $this->actingAs($user)->get('/new/venue?pa=tok123')->assertOk();

        $response->assertSessionHas('signup_schedule_name', 'green-hall');
        $response->assertSessionHas('pending_follow', 'somewhere');
        $this->assertSame('Green Hall', $response->viewData('role')->name);
        $this->assertNull(Cache::get('pending_action:tok123'), 'pulled, so it is used once');
    }

    public function test_the_page_starts_from_the_account(): void
    {
        $user = User::factory()->create(['timezone' => 'Asia/Tokyo', 'language_code' => 'he', 'use_24_hour_time' => true]);

        $role = $this->actingAs($user)->get('/new/curator')->assertOk()->viewData('role');

        $this->assertSame('Asia/Tokyo', $role->timezone);
        $this->assertSame('he', $role->language_code);
        $this->assertTrue((bool) $role->use_24_hour_time);
        $this->assertTrue((bool) $role->require_account, 'a curator asks for an account');
        $this->assertSame('enterprise', $role->plan_type, 'while testing');
    }

    /**
     * What the new schedule starts with that role/create draws no field for: the full settings
     * form this page replaced did, and store() would have kept a value it painted as off.
     */
    public function test_the_page_starts_with_the_column_defaults_and_the_style(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/new/venue')->assertOk();
        $role = $response->viewData('role');

        $this->assertSame(__('messages.new_schedule'), $response->viewData('title'), 'no view reads it today; the page hands it on');
        $this->assertSame([], $response->viewData('socialClickTotals'));
        $this->assertSame('list', $role->event_layout);
        $this->assertTrue($role->announce_new_events);
        $this->assertTrue($role->show_subscribe_panel);
        $this->assertTrue($role->show_sponsors);
        $this->assertSame('Roboto', $role->font_family);
        $this->assertSame('#ffffff', $role->font_color);
        $this->assertSame('#888888', $role->background_color);
        $this->assertSame('aurora', $role->background);
        $this->assertTrue($role->auroraSetting->motion);
        $this->assertNull($role->auroraSetting->colors);
        $this->assertFalse((bool) $role->require_account, 'only a curator asks for an account');
    }

    public function test_only_a_verified_phone_is_carried_over(): void
    {
        $verified = User::factory()->create(['phone' => '+15551234567', 'phone_verified_at' => now()]);
        $unverified = User::factory()->create(['phone' => '+15557654321', 'phone_verified_at' => null]);

        $this->assertSame('+15551234567', $this->actingAs($verified)->get('/new/venue')->viewData('role')->phone);
        $this->assertNull($this->actingAs($unverified)->get('/new/venue')->viewData('role')->phone);
    }
}
