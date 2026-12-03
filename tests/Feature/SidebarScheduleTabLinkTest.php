<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The sidebar's schedule links keep the admin tab you are on when you move to another schedule
 * (from one schedule's Team tab to the next one's). That tab is the schedule page's own route
 * parameter. Read as `request()->tab`, it also took the `?tab=` of /analytics and /sales, and the
 * links from the Analytics page's Revenue and Check-ins tabs led to /{schedule}/revenue and
 * /{schedule}/checkins, which are no page (found by the v1.0.153 update rehearsal's crawl).
 */
class SidebarScheduleTabLinkTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_a_tab_of_another_page_is_not_carried_to_a_schedule(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $talent = $this->createRole($owner, 'talent');

        foreach ([['analytics', 'revenue'], ['analytics', 'checkins'], ['sales', 'installments']] as [$page, $tab]) {
            $html = $this->actingAs($owner)->get(route($page, ['tab' => $tab]))->assertOk()->getContent();

            foreach ([$venue, $talent] as $role) {
                $this->assertStringNotContainsString('href="'.url($role->subdomain.'/'.$tab).'"', $html, "/$page?tab=$tab links {$role->subdomain} to a tab that does not exist");
                $this->assertStringContainsString('href="'.route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']).'"', $html, "/$page?tab=$tab: {$role->subdomain} opens on its Schedule tab");
            }
        }
    }

    public function test_the_admin_tab_you_are_on_is_kept_when_moving_to_another_schedule(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $talent = $this->createRole($owner, 'talent');

        $html = $this->actingAs($owner)->get(route('role.view_admin', ['subdomain' => $venue->subdomain, 'tab' => 'team']))->assertOk()->getContent();

        $this->assertStringContainsString('href="'.route('role.view_admin', ['subdomain' => $talent->subdomain, 'tab' => 'team']).'"', $html);
        $this->assertStringContainsString('href="'.route('role.view_admin', ['subdomain' => $venue->subdomain, 'tab' => 'schedule']).'"', $html, 'the schedule you are on links to its Schedule tab');
    }
}
