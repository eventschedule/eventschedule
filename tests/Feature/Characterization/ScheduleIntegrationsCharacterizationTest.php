<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Services\Schedules\ScheduleCalendars;
use App\Services\Schedules\ScheduleMailServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins a schedule's connected calendars and its own mail server, ahead of the move of Role's
 * integration methods (REFACTOR_PLAN.md P-B group E): the owner's calendar is read from the owner's
 * row and no follower's, each sync direction, when a push channel is live, what a deletion in a
 * connected calendar does, when CalDAV and a mail server count as set up, and the failure record that
 * pauses a schedule's mail server for a day.
 */
class ScheduleIntegrationsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const MAIL = ['host' => 'smtp.test.dev', 'port' => 587, 'username' => 'mailer', 'password' => 'secret'];

    /** A schedule whose follower's row comes BEFORE the owner's, each with its own calendars. */
    private function followedFirst(?string $ownerGoogle, ?string $ownerMicrosoft): Role
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $role->users()->detach($owner->id);
        $role->users()->attach($this->createOwner()->id, ['level' => 'follower', 'google_calendar_id' => 'theirs@group', 'microsoft_calendar_id' => 'theirs-ms']);
        $role->users()->attach($owner->id, ['level' => 'owner', 'google_calendar_id' => $ownerGoogle, 'microsoft_calendar_id' => $ownerMicrosoft]);

        return $role->fresh();
    }

    public function test_the_owners_calendars(): void
    {
        $none = $this->followedFirst(null, null);
        $this->assertSame('primary', (new ScheduleCalendars($none))->getGoogleCalendarId());
        $this->assertFalse((new ScheduleCalendars($none))->hasGoogleCalendarIntegration());
        $this->assertNull((new ScheduleCalendars($none))->getMicrosoftCalendarId());
        $this->assertFalse((new ScheduleCalendars($none))->hasMicrosoftCalendarIntegration());

        $set = $this->followedFirst('mine@group', 'mine-ms');
        $this->assertSame('mine@group', (new ScheduleCalendars($set))->getGoogleCalendarId());
        $this->assertTrue((new ScheduleCalendars($set))->hasGoogleCalendarIntegration());
        $this->assertSame('mine-ms', (new ScheduleCalendars($set))->getMicrosoftCalendarId());
        $this->assertTrue((new ScheduleCalendars($set))->hasMicrosoftCalendarIntegration());

        $this->assertNull((new ScheduleCalendars($this->followedFirst(null, '')))->getMicrosoftCalendarId());
        $this->assertSame([$none->id => 'primary', $set->id => 'mine@group'], ScheduleCalendars::googleCalendarIds([$none, $set]));
    }

    public function test_the_sync_directions(): void
    {
        $directions = fn (?string $d) => (new Role)->forceFill(['sync_direction' => $d, 'microsoft_sync_direction' => $d, 'caldav_sync_direction' => $d]);

        foreach (['to' => [true, false], 'from' => [false, true], 'both' => [true, true], null => [false, false]] as $d => [$to, $from]) {
            $role = $directions($d === '' ? null : $d);
            $this->assertSame([$to, $from, $to, $from, $to, $from], [
                (new ScheduleCalendars($role))->syncsToGoogle(), (new ScheduleCalendars($role))->syncsFromGoogle(),
                (new ScheduleCalendars($role))->syncsToMicrosoft(), (new ScheduleCalendars($role))->syncsFromMicrosoft(),
                (new ScheduleCalendars($role))->syncsToCalDAV(), (new ScheduleCalendars($role))->syncsFromCalDAV(),
            ], (string) $d);
        }
    }

    public function test_live_push_channels_and_what_a_deletion_does(): void
    {
        $role = fn (array $attrs) => (new Role)->forceFill($attrs);

        $this->assertTrue((new ScheduleCalendars($role(['google_webhook_id' => 'w', 'google_webhook_expires_at' => now()->addHour()])))->hasActiveWebhook());
        $this->assertFalse((new ScheduleCalendars($role(['google_webhook_id' => 'w', 'google_webhook_expires_at' => now()->subHour()])))->hasActiveWebhook());
        $this->assertFalse((new ScheduleCalendars($role(['google_webhook_id' => 'w'])))->hasActiveWebhook());
        $this->assertFalse((new ScheduleCalendars($role(['google_webhook_expires_at' => now()->addHour()])))->hasActiveWebhook());

        $this->assertTrue((new ScheduleCalendars($role(['microsoft_webhook_id' => 'w', 'microsoft_webhook_expires_at' => now()->addHour()])))->hasActiveMicrosoftWebhook());
        $this->assertFalse((new ScheduleCalendars($role(['microsoft_webhook_id' => 'w', 'microsoft_webhook_expires_at' => now()->subHour()])))->hasActiveMicrosoftWebhook());
        $this->assertFalse((new ScheduleCalendars($role(['microsoft_webhook_id' => 'w'])))->hasActiveMicrosoftWebhook());
        $this->assertFalse((new ScheduleCalendars($role(['microsoft_webhook_expires_at' => now()->addHour()])))->hasActiveMicrosoftWebhook());

        $this->assertSame('delete', (new ScheduleCalendars($role(['calendar_delete_action' => 'delete'])))->calendarDeleteAction());
        $this->assertSame('cancel', (new ScheduleCalendars($role(['calendar_delete_action' => 'cancel'])))->calendarDeleteAction());
        $this->assertSame('ignore', (new ScheduleCalendars($role(['calendar_delete_action' => 'junk'])))->calendarDeleteAction());
        $this->assertSame('ignore', (new ScheduleCalendars($role(['calendar_delete_action' => null])))->calendarDeleteAction());
    }

    public function test_when_caldav_and_a_mail_server_are_set_up(): void
    {
        $role = new Role;
        $this->assertFalse((new ScheduleCalendars($role))->hasCalDAVSettings());
        (new ScheduleCalendars($role))->setCalDAVSettings(['server_url' => 'https://dav.test.dev', 'username' => 'me', 'password' => 'p']);
        $this->assertTrue((new ScheduleCalendars($role))->hasCalDAVSettings());
        (new ScheduleCalendars($role))->setCalDAVSettings(['server_url' => 'https://dav.test.dev', 'password' => 'p']);
        $this->assertFalse((new ScheduleCalendars($role))->hasCalDAVSettings());
        (new ScheduleCalendars($role))->setCalDAVSettings(['username' => 'me', 'password' => 'p']);
        $this->assertFalse((new ScheduleCalendars($role))->hasCalDAVSettings());

        $role = new Role;
        $this->assertFalse($role->hasEmailSettings());
        (new ScheduleMailServer($role))->setEmailSettings(self::MAIL);
        $this->assertTrue($role->hasEmailSettings());
        (new ScheduleMailServer($role))->setEmailSettings(['host' => 'smtp.test.dev', 'password' => 'p']);
        $this->assertFalse($role->hasEmailSettings());
        (new ScheduleMailServer($role))->setEmailSettings(['username' => 'mailer', 'password' => 'p']);
        $this->assertFalse($role->hasEmailSettings());
    }

    private function columns(Role $role): array
    {
        return (array) DB::table('roles')->where('id', $role->id)->first(['email_settings_failed_at', 'email_settings_failed_message', 'email_settings_failure_notified_at']);
    }

    public function test_the_mail_server_failure_record(): void
    {
        $role = $this->createRole($this->createOwner());
        $this->assertFalse((new ScheduleMailServer($role))->isEmailSettingsFailureActive());

        (new ScheduleMailServer($role))->markEmailSettingsFailed(str_repeat('x', 1500));
        $stored = $this->columns($role);
        $this->assertNotNull($stored['email_settings_failed_at']);
        $this->assertSame(1000, mb_strlen($stored['email_settings_failed_message']));
        $this->assertNull($stored['email_settings_failure_notified_at']);
        $this->assertTrue((new ScheduleMailServer($role->fresh()))->isEmailSettingsFailureActive());

        (new ScheduleMailServer($role))->markEmailSettingsFailed(null);
        $this->assertNull($this->columns($role)['email_settings_failed_message']);

        (new ScheduleMailServer($role))->markEmailSettingsFailureNotified();
        $this->assertNotNull($this->columns($role)['email_settings_failure_notified_at']);

        (new ScheduleMailServer($role->fresh()))->clearEmailSettingsFailure();
        $this->assertSame(['email_settings_failed_at' => null, 'email_settings_failed_message' => null, 'email_settings_failure_notified_at' => null], $this->columns($role));

        // Any one of the three left over is cleared.
        foreach (['email_settings_failed_at' => now(), 'email_settings_failed_message' => 'left', 'email_settings_failure_notified_at' => now()] as $column => $value) {
            DB::table('roles')->where('id', $role->id)->update([$column => $value]);
            (new ScheduleMailServer($role->fresh()))->clearEmailSettingsFailure();
            $this->assertNull($this->columns($role)[$column], $column);
        }

        DB::table('roles')->where('id', $role->id)->update(['email_settings_failed_at' => now()->subHours(25)]);
        $this->assertFalse((new ScheduleMailServer($role->fresh()))->isEmailSettingsFailureActive(), 'the day is over');
        DB::table('roles')->where('id', $role->id)->update(['email_settings_failed_at' => now()->subHours(23)]);
        $this->assertTrue((new ScheduleMailServer($role->fresh()))->isEmailSettingsFailureActive());
    }
}
