<?php

namespace Tests\Feature\Characterization;

use App\Models\User;
use App\Services\Demo\DemoService;
use App\Services\Schedules\ScheduleAdminTabs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The doors of the schedule admin page, RoleAdminController::viewAdmin() (docs/REFACTOR_PLAN.md,
 * S2.4), where an HTML snapshot sees only a redirect's address: who is sent away, where to, and
 * whether a message goes with them. The tab loaders' output is held by the snapshot harness
 * (tests/Snapshot, its `admin` run) and by the tab's own tests; these pin what runs before the
 * page is drawn, in the order viewAdmin() asks it.
 */
class ScheduleAdminTabsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function tab(string $subdomain, string $tab): string
    {
        return route('role.view_admin', ['subdomain' => $subdomain, 'tab' => $tab]);
    }

    public function test_somebody_off_the_team_is_sent_to_the_dashboard_with_a_message(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');
        $follower = $this->createOwner();
        $this->followRole($follower, $role);

        $this->actingAs($follower)->get($this->tab($role->subdomain, 'schedule'))
            ->assertRedirect(route('home'))
            ->assertSessionHas('error', __('messages.not_authorized'));
    }

    public function test_on_hosted_a_team_member_of_a_schedule_without_enterprise_is_sent_away_and_its_owner_is_not(): void
    {
        $owner = $this->createOwner();
        $role = $this->createFreeRole($owner, 'talent');
        $this->assertTrue(config('app.hosted'), 'sanity check: hosted');
        $this->assertFalse($role->fresh()->isEnterprise(), 'sanity check: a plan without a team');
        $admin = $this->createOwner();
        $role->users()->attach($admin->id, ['level' => 'admin']);

        $this->actingAs($admin)->get($this->tab($role->subdomain, 'schedule'))
            ->assertRedirect(route('home'))
            ->assertSessionHas('error', __('messages.enterprise_required_for_team_access'));

        $this->actingAs($owner)->get($this->tab($role->subdomain, 'schedule'))->assertOk();
    }

    /** A tab the schedule has no use for goes back to the calendar, and says nothing. */
    public function test_a_tab_this_schedule_does_not_have_goes_to_the_schedule_tab_without_a_message(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $curator = $this->createCurator($owner);
        $venue = $this->createRole($owner, 'venue');

        foreach ([
            [$talent, 'requests'], // none waiting
            [$curator, 'availability'],
            [$talent, 'videos'],
            [$venue, 'videos'],
            [$talent, 'seating'],
            [$curator, 'seating'],
            [$talent, 'vendor-map'],
            [$curator, 'vendor-map'],
        ] as [$role, $tab]) {
            $this->actingAs($owner)->get($this->tab($role->subdomain, $tab))
                ->assertRedirect($this->tab($role->subdomain, 'schedule'))
                ->assertSessionMissing('error');
            $this->flushSession();
        }

        foreach ([[$curator, 'videos'], [$venue, 'seating'], [$venue, 'vendor-map'], [$venue, 'availability']] as [$role, $tab]) {
            $this->actingAs($owner)->get($this->tab($role->subdomain, $tab))->assertOk();
        }
    }

    /** A viewer opens three tabs; every other is refused with a message, after the tab checks. */
    public function test_a_viewer_is_refused_every_tab_but_three_with_a_message(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $viewer = $this->createOwner();
        $role->users()->attach($viewer->id, ['level' => 'viewer']);

        foreach (['schedule', 'availability', 'participants'] as $tab) {
            $this->actingAs($viewer)->get($this->tab($role->subdomain, $tab))->assertOk();
        }

        foreach (['followers', 'team', 'plan', 'promoters', 'templates', 'feeds', 'appointments'] as $tab) {
            $this->actingAs($viewer)->get($this->tab($role->subdomain, $tab))
                ->assertRedirect($this->tab($role->subdomain, 'schedule'))
                ->assertSessionHas('error', __('messages.not_authorized'));
            $this->flushSession();
        }

        // The tab checks run first: a tab the schedule does not have redirects without the message.
        $this->actingAs($viewer)->get($this->tab($role->subdomain, 'videos'))
            ->assertRedirect($this->tab($role->subdomain, 'schedule'))
            ->assertSessionMissing('error');
    }

    /**
     * The Team tab lists by the sort its headings ask for, and by name when none is asked. Until the
     * owner approved the fix (2026-11-30) it listed by name whatever was asked: Role::members()
     * already orders by name, and the asked-for column was added after it, so it only ever ordered
     * members who share a name.
     */
    public function test_the_team_tab_lists_by_the_sort_it_is_asked_for(): void
    {
        $owner = User::factory()->create(['name' => 'Mia Owner', 'email' => 'zz.owner@gmail.com', 'email_verified_at' => now()]);
        $role = $this->createRole($owner, 'talent');
        foreach (['Ann Admin' => 'yy.ann@gmail.com', 'Zed Admin' => 'aa.zed@gmail.com'] as $name => $email) {
            $role->users()->attach(User::factory()->create(['name' => $name, 'email' => $email])->id, ['level' => 'admin']);
        }

        $orders = [
            'sort_by=name&sort_dir=desc' => ['Zed Admin', 'Mia Owner', 'Ann Admin'],
            'sort_by=email&sort_dir=asc' => ['Zed Admin', 'Ann Admin', 'Mia Owner'],
            'sort_by=email&sort_dir=desc' => ['Mia Owner', 'Ann Admin', 'Zed Admin'],
            'sort_by=name&sort_dir=asc' => ['Ann Admin', 'Mia Owner', 'Zed Admin'],
            'sort_by=phone&sort_dir=desc' => ['Ann Admin', 'Mia Owner', 'Zed Admin'],
            '' => ['Ann Admin', 'Mia Owner', 'Zed Admin'],
        ];
        foreach ($orders as $query => $names) {
            $html = $this->actingAs($owner)->get($this->tab($role->subdomain, 'team').($query ? '?'.$query : ''))->assertOk()->getContent();
            $body = substr($html, strpos($html, '<tbody'));
            $at = array_map(fn ($name) => strpos($body, $name), $names);
            $this->assertNotContains(false, $at, "every member listed for '{$query}'");
            $this->assertTrue($at[0] < $at[1] && $at[1] < $at[2], "the order for '{$query}'");
        }
    }

    /** The rule itself: three tabs for a viewer, every tab for an admin, isEditor() asked once a page. */
    public function test_the_rule_opens_three_tabs_to_a_viewer_and_asks_once(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $viewer = $this->createOwner();
        $role->users()->attach($viewer->id, ['level' => 'viewer']);
        $admin = $this->createOwner();
        $role->users()->attach($admin->id, ['level' => 'admin']);
        $tabs = ['schedule', 'availability', 'participants', 'followers', 'team', 'plan', 'requests', 'feeds', 'templates'];

        foreach ($tabs as $tab) {
            $this->assertSame(in_array($tab, ScheduleAdminTabs::FOR_VIEWERS, true), ScheduleAdminTabs::mayOpen($viewer, $role->subdomain, $tab), $tab);
            $this->assertTrue(ScheduleAdminTabs::mayOpen($admin, $role->subdomain, $tab), $tab);
        }

        DB::enableQueryLog();
        $admin->isEditor($role->subdomain);
        $one = count(DB::getQueryLog());
        DB::flushQueryLog();
        $mayOpen = ScheduleAdminTabs::opener($admin, $role->subdomain);
        $mayOpen('schedule');
        $this->assertCount(0, DB::getQueryLog(), 'a tab a viewer opens asks nothing');
        foreach ($tabs as $tab) {
            $mayOpen($tab);
        }
        $this->assertCount($one, DB::getQueryLog(), 'isEditor() once for the whole strip');
        DB::disableQueryLog();
    }

    /** The demo account is shown no import offer on an empty schedule. */
    public function test_the_demo_account_is_not_offered_an_import(): void
    {
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL, 'email_verified_at' => now()]);
        $role = $this->createRole($demo, 'talent');

        $html = $this->actingAs($demo)->get($this->tab($role->subdomain, 'schedule'))->assertOk()->getContent();
        $this->assertStringNotContainsString('aria-labelledby="import-schedule-title"', $html);

        $owner = $this->createOwner();
        $other = $this->createRole($owner, 'talent');
        $html = $this->actingAs($owner)->get($this->tab($other->subdomain, 'schedule'))->assertOk()->getContent();
        $this->assertStringContainsString('aria-labelledby="import-schedule-title"', $html, 'sanity check: an owner who is not the demo is offered one');
    }
}
