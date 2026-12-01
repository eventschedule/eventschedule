<?php

namespace Tests\Feature\Characterization;

use App\Models\AnalyticsSocialClicksDaily;
use App\Models\RoleSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A schedule's settings page (RoleController::edit()), pinned before its reads become a page
 * view-model (docs/REFACTOR_PLAN.md, lane 12): what the page is handed that the HTML snapshots'
 * fixture does not show. ScheduleFormShellTest, CuratorSourcesUiTest, ListAnimationSettingTest
 * and the snapshots hold the rest.
 */
class EditSchedulePageCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_a_venue_names_the_schedules_it_approves_and_keeps_an_unknown_one_bare(): void
    {
        $owner = $this->createOwner();
        $band = $this->createRole($owner, 'talent', ['subdomain' => 'approvedband', 'name' => 'Approved Band']);
        $venue = $this->createVenueWithAddress($owner, ['subdomain' => 'approvinghall']);
        DB::table('roles')->where('id', $venue->id)->update(['approved_subdomains' => json_encode(['approvedband', 'nosuchband'])]);

        $response = $this->actingAs($owner)->get('/approvinghall/edit')->assertOk();

        $this->assertSame(['approvedband' => 'Approved Band'], $response->viewData('approvedSubdomainNames'));
        $response->assertSee('value="Approved Band (approvedband)"', false);
        $response->assertSee('value="nosuchband"', false);
    }

    public function test_a_curator_is_offered_no_curators_and_a_venue_is(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner, ['subdomain' => 'offeringcurator', 'name' => 'Offering Curator']);
        $this->createVenueWithAddress($owner, ['subdomain' => 'offeredvenue']);

        $this->assertCount(0, $this->actingAs($owner)->get('/offeringcurator/edit')->viewData('availableCurators'));
        $this->assertContains($curator->id, $this->actingAs($owner)->get('/offeredvenue/edit')->viewData('availableCurators')->pluck('id')->all());
    }

    /** An unclaimed venue is offered a merge into one of the editor's venues of its name, city and country. */
    public function test_the_merge_suggestion_wants_the_same_name_city_and_country(): void
    {
        // Each case its own editor, so the one candidate is the only venue the suggestion can be.
        $suggested = function (array $candidate, string $sub) {
            $owner = $this->createOwner();
            $other = $this->createVenueWithAddress($owner, ['subdomain' => $sub.'c'] + $candidate);
            $this->createVenueWithAddress($owner, ['subdomain' => $sub.'u', 'name' => 'Twin Hall', 'city' => 'Tel Aviv', 'country_code' => 'IL', 'email_verified_at' => null]);
            $response = $this->actingAs($owner)->get('/'.$sub.'u/edit')->assertOk();
            $this->assertSame([$other->id], $response->viewData('mergeCandidates')->pluck('id')->all());

            return $response->viewData('mergeSuggestion')?->id === $other->id;
        };

        $this->assertTrue($suggested(['name' => 'twin hall', 'city' => 'tel aviv', 'country_code' => 'il'], 'twina'));
        $this->assertFalse($suggested(['name' => 'Twin Hall', 'city' => 'Haifa', 'country_code' => 'IL'], 'twinb'), 'another city');
        $this->assertFalse($suggested(['name' => 'Twin Hall', 'city' => 'Tel Aviv', 'country_code' => 'US'], 'twinc'), 'another country');
        $this->assertFalse($suggested(['name' => 'Other Hall', 'city' => 'Tel Aviv', 'country_code' => 'IL'], 'twind'), 'another name');
    }

    /** The calendars and notification choices are the viewer's own, from their row on the schedule. */
    public function test_the_viewers_own_calendars_and_notifications(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['subdomain' => 'calendarband']);
        $admin = $this->createOwner();
        $role->users()->attach($admin->id, ['level' => 'admin']);
        DB::table('role_user')->where('role_id', $role->id)->where('user_id', $owner->id)->update([
            'google_calendar_id' => 'owner-google', 'microsoft_calendar_id' => 'owner-outlook',
            'notification_settings' => json_encode(['new_sale' => true]),
        ]);
        DB::table('role_user')->where('role_id', $role->id)->where('user_id', $admin->id)->update([
            'google_calendar_id' => 'admin-google', 'microsoft_calendar_id' => null,
        ]);

        $mine = $this->actingAs($owner)->get('/calendarband/edit')->assertOk();
        $this->assertSame('owner-google', $mine->viewData('userCalendarId'));
        $this->assertSame('owner-outlook', $mine->viewData('userMicrosoftCalendarId'));
        $this->assertSame(['new_sale' => true, 'new_request' => true, 'new_fan_content' => false, 'new_feedback' => false, 'new_poll_option' => false, 'installment_due' => true, 'weekly_digest' => true, 'feed' => true], $mine->viewData('notificationSettings'));

        $theirs = $this->actingAs($admin)->get('/calendarband/edit')->assertOk();
        $this->assertSame('admin-google', $theirs->viewData('userCalendarId'));
        $this->assertNull($theirs->viewData('userMicrosoftCalendarId'));
        $this->assertFalse($theirs->viewData('notificationSettings')['new_sale']);
    }

    public function test_the_link_clicks_are_summed_over_every_day(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['subdomain' => 'clickingband']);
        $other = $this->createRole($owner, 'talent', ['subdomain' => 'otherband']);
        foreach ([['2026-07-13', 'instagram', 2], ['2026-07-14', 'instagram', 3], ['2026-07-14', 'fb', 4]] as [$date, $platform, $clicks]) {
            AnalyticsSocialClicksDaily::create(['role_id' => $role->id, 'date' => $date, 'platform' => $platform, 'clicks' => $clicks]);
        }
        AnalyticsSocialClicksDaily::create(['role_id' => $other->id, 'date' => '2026-07-14', 'platform' => 'instagram', 'clicks' => 9]);

        $totals = $this->actingAs($owner)->get('/clickingband/edit')->assertOk()->viewData('socialClickTotals');

        $this->assertEquals(['fb' => 4, 'instagram' => 5], collect($totals)->sortKeys()->all());
        $this->assertSame(5, $totals['instagram']);
    }

    public function test_the_category_counts_leave_out_events_with_none(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['subdomain' => 'countingband']);
        $this->createEvent($role, ['category_id' => 3]);
        $this->createEvent($role, ['category_id' => 3]);
        $this->createEvent($role, ['category_id' => 5]);
        $this->createEvent($role, ['category_id' => null]);

        $counts = $this->actingAs($owner)->get('/countingband/edit')->assertOk()->viewData('event_category_counts');

        $this->assertEquals([3 => 2, 5 => 1], $counts);
    }

    public function test_a_curators_sources_are_by_name_and_one_whose_schedule_is_gone_is_left_out(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner, ['subdomain' => 'sortingcurator']);
        $zed = $this->createRole($owner, 'talent', ['subdomain' => 'zedband', 'name' => 'Zed Band']);
        $abe = $this->createRole($owner, 'talent', ['subdomain' => 'abeband', 'name' => 'Abe Band']);
        $gone = $this->createRole($owner, 'talent', ['subdomain' => 'goneband', 'name' => 'Gone Band']);
        RoleSource::create(['role_id' => $curator->id, 'source_role_id' => $zed->id]);
        RoleSource::create(['role_id' => $curator->id, 'source_role_id' => $gone->id]);
        RoleSource::create(['role_id' => $curator->id, 'source_role_id' => $abe->id]);
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('roles')->where('id', $gone->id)->delete();
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $sources = $this->actingAs($owner)->get('/sortingcurator/edit')->assertOk()->viewData('sourceSchedules');

        $this->assertSame(['Abe Band', 'Zed Band'], $sources->map(fn ($s) => $s->sourceRole->name)->all());
        $this->assertSame([0, 1], $sources->keys()->all());
    }
}
