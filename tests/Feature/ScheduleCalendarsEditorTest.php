<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\View\Schedules\CalendarsEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form's calendar rows start from: one island key, `calendarsSetup`, from
 * App\View\Schedules\CalendarsEditor, read by resources/js/pages/role-edit/calendars.js and by nothing
 * else. The rows themselves are driven in a browser by tests/Browser/ScheduleCalendarsJourneyTest.
 */
class ScheduleCalendarsEditorTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function setupOn(string $html): array
    {
        $this->assertSame(1, preg_match('/^\s*calendarsSetup: (\{.*\}),$/m', $html, $m), 'one island key for the calendar rows');

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_the_island_gives_the_owners_rows_what_they_read(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $role->users()->updateExistingPivot($owner->id, ['google_calendar_id' => 'cal-b', 'microsoft_calendar_id' => 'ms-2']);
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        $setup = $this->setupOn($html);

        $this->assertSame('cal-b', $setup['userCalendarId']);
        $this->assertSame('ms-2', $setup['userMicrosoftCalendarId']);
        $this->assertSame(url('/google-calendar/calendars'), $setup['googleCalendarsUrl']);
        $this->assertSame(url('/microsoft-calendar/calendars'), $setup['microsoftCalendarsUrl']);
        $this->assertSame(route('google.calendar.force_sync_to_google', ['subdomain' => $role->subdomain]), $setup['forceSyncToGoogleUrl']);
        $this->assertSame($role->subdomain, $setup['caldavSubdomain']);
        $this->assertSame(url('/caldav/settings').'/', $setup['caldavSettingsUrl']);
        $this->assertFalse($setup['memberGoogleSyncOn']);
        $this->assertArrayNotHasKey('memberSyncUrl', $setup);
        $this->assertSame(__('messages.google_force_resync_save_first'), $setup['t']['google_force_resync_save_first_u']);

        // The module reads what the island gives, and all of it (the member's part included).
        $member = (new CalendarsEditor($role, tap(User::factory()->create(), fn ($u) => $u->forceFill(['google_token' => 'x'])->save()), null, null))->setup();
        $module = file_get_contents(resource_path('js/pages/role-edit/calendars.js'));
        preg_match_all('/\bsetup\.(?:t\.)?([A-Za-z_]+)/', $module, $read);
        $given = array_merge(array_keys(array_diff_key($member, ['t' => 1])), array_keys($member['t']));
        $this->assertEqualsCanonicalizing($given, array_values(array_unique(array_diff($read[1], ['t']))));

        // The entry no longer reads them off the island, and the page no longer prints them there.
        $entry = file_get_contents(resource_path('js/pages/role-edit.js'));
        foreach (['googleCalendarsUrl', 'forceSyncToGoogleUrl', 'caldavSubdomain', 'memberGoogleSyncOn', 'userMicrosoftCalendarId', 'google_force_resync_confirm_u', 'confirm_disconnect_caldav_u'] as $key) {
            $this->assertStringNotContainsString($key, $entry);
            $this->assertSame(1, substr_count($html, $key), $key.' is printed once, inside calendarsSetup');
        }
        // The two loaders stay on window for role/partials/calendar-publish-script's Refresh.
        $this->assertStringContainsString('window.loadGoogleCalendars = loadGoogleCalendars;', $entry);
        $this->assertStringContainsString('window.loadMicrosoftCalendars = loadMicrosoftCalendars;', $entry);
    }

    public function test_a_team_member_with_google_gets_their_own_part(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $member = User::factory()->create(['email_verified_at' => now()]);
        $member->forceFill(['google_token' => 'member-token'])->save();
        $role->users()->attach($member->id, ['level' => 'admin', 'google_calendar_id' => 'mine-2']);
        $html = $this->actingAs($member)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        $setup = $this->setupOn($html);

        $this->assertTrue($setup['memberGoogleSyncOn']);
        $this->assertSame('mine-2', $setup['userCalendarId']);
        $this->assertSame(url('/google-calendar/member-sync/'.$role->subdomain), $setup['memberSyncUrl']);
        $this->assertSame('<option value="">'.e(__('messages.no_sync')).'</option>', $setup['noSyncOption']);
        $this->assertSame('<option value="">'.e(__('messages.error_loading_calendars')).'</option>', $setup['errorLoadingCalendarsOption']);
    }

    public function test_a_schedule_not_saved_yet_has_no_address_of_its_own(): void
    {
        $setup = (new CalendarsEditor(new Role, User::factory()->make(), null, null))->setup();

        $this->assertSame('', $setup['forceSyncToGoogleUrl']);
        $this->assertNull($setup['caldavSubdomain']);
        $this->assertSame('', $setup['userCalendarId']);
        $this->assertSame('', $setup['userMicrosoftCalendarId']);
    }
}
