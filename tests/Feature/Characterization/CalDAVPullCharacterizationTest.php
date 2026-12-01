<?php

namespace Tests\Feature\Characterization;

use App\Models\AuditLog;
use App\Models\CalendarSyncSetting;
use App\Models\Event;
use App\Models\Role;
use App\Services\AuditService;
use App\Services\CalDAVService;
use App\Services\CalendarArrival;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Characterization of CalDAVService::syncFromCalDAV(), the inbound CalDAV read, before it is
 * shaped into named steps (lane 14e). The server is never reached: getEventsFromCalDAV() is
 * mocked to answer with the entries a read would parse, and each case compares what the read
 * returns with what it left behind (the events, their UIDs and etags, the sync stamp, the audit
 * rows). Pinned: a schedule that does not read, or names no calendar, reads nothing; an entry
 * with no UID is skipped; the instances of one UID after the first are skipped; an unchanged etag
 * is the fast path and a changed one updates once; an etag-less entry counts as updated only when
 * something changed; an entry cancelled on the server follows the schedule's delete action, with
 * its audit row, or under "ignore" is reconciled; an event already there by name and time is not
 * read in twice; a private entry is counted once and not read in; a failure on one entry is
 * counted and the rest are read; a failed read stamps nothing; the one full read re-judges a
 * stored entry without rewriting it and reads nothing new in.
 */
class CalDAVPullCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const SETTINGS = ['server_url' => 'https://dav.example.org', 'username' => 'me@example.org', 'password' => 'p', 'calendar_url' => 'https://dav.example.org/cal'];

    private Carbon $at;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.google.backend' => '']);
        $this->at = now()->addDays(5)->setTime(18, 0)->startOfMinute();
    }

    private function schedule(array $attrs = [], ?array $settings = self::SETTINGS): Role
    {
        $role = $this->createRole($this->createOwner(), 'talent', $attrs + ['sync_direction' => null, 'caldav_sync_direction' => 'from']);
        $role->forceFill(['caldav_settings' => $settings])->save();

        return $role->fresh();
    }

    private function entry(?string $uid, array $extra = []): array
    {
        return $extra + [
            'uid' => $uid, 'etag' => null, 'summary' => 'Entry '.$uid, 'description' => '', 'location' => null,
            'start' => $this->at->copy(), 'end' => $this->at->copy()->addHour(), 'duration' => 1, 'attendees' => [],
        ];
    }

    private function service(array $entries): CalDAVService
    {
        $service = Mockery::mock(CalDAVService::class, [])->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('getEventsFromCalDAV')->andReturn($entries);

        return $service;
    }

    private function pull(Role $role, array $entries): array
    {
        return $this->service($entries)->syncFromCalDAV($role->fresh());
    }

    /** What the read left behind: each event by UID, and whether the sync was stamped. */
    private function state(Role $role): array
    {
        $rows = DB::table('event_role')->where('role_id', $role->id)->whereNotNull('caldav_event_uid')
            ->orderBy('caldav_event_uid')->get(['event_id', 'caldav_event_uid', 'caldav_event_etag']);
        $events = [];
        foreach ($rows as $row) {
            $event = Event::find($row->event_id);
            $events[$row->caldav_event_uid] = $event
                ? [$event->name, $row->caldav_event_etag, (bool) $event->is_cancelled, (bool) $event->is_draft]
                : 'gone';
        }

        return [
            'events' => $events,
            'total' => Event::count(),
            'stamped' => $role->fresh()->caldav_last_sync_at !== null,
        ];
    }

    public function test_a_schedule_that_does_not_read_from_caldav_reads_nothing(): void
    {
        $role = $this->schedule(['caldav_sync_direction' => 'to']);
        $service = Mockery::mock(CalDAVService::class, [])->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldNotReceive('getEventsFromCalDAV');
        $before = [$this->state($role), $role->fresh()->caldav_last_sync_at];

        $this->assertSame(['created' => 0, 'updated' => 0, 'errors' => 0], $service->syncFromCalDAV($role));
        $this->assertEquals($before, [$this->state($role), $role->fresh()->caldav_last_sync_at]);
    }

    public function test_a_schedule_that_names_no_calendar_reads_nothing(): void
    {
        $role = $this->schedule([], ['server_url' => 'https://dav.example.org', 'username' => 'me', 'password' => 'p']);
        $service = Mockery::mock(CalDAVService::class, [])->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldNotReceive('getEventsFromCalDAV');
        $before = [$this->state($role), $role->fresh()->caldav_last_sync_at];

        $this->assertSame(['created' => 0, 'updated' => 0, 'errors' => 0], $service->syncFromCalDAV($role));
        $this->assertEquals($before, [$this->state($role), $role->fresh()->caldav_last_sync_at]);
    }

    public function test_a_first_read_creates_each_uid_once_and_skips_an_entry_without_one(): void
    {
        $role = $this->schedule();
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);

        $results = $this->pull($role, [
            $this->entry(null, ['summary' => 'No uid']),
            $this->entry('c-1', ['etag' => 'e1']),
            $this->entry('c-1', ['etag' => 'e1', 'summary' => 'An override of c-1', 'start' => $this->at->copy()->addWeek()]),
            $this->entry('c-2', ['etag' => 'e2']),
        ]);

        $this->assertSame(['created' => 2, 'updated' => 0, 'errors' => 0], $results);
        $this->assertSame([
            'events' => ['c-1' => ['Entry c-1', 'e1', false, false], 'c-2' => ['Entry c-2', 'e2', false, false]],
            'total' => 2,
            'stamped' => true,
        ], $this->state($role));
        $this->assertNotNull(CalendarSyncSetting::where('role_id', $role->id)->value('caldav_first_pull'));
    }

    public function test_an_unchanged_etag_is_skipped_and_a_changed_one_updates_once(): void
    {
        $role = $this->schedule();
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);
        $this->pull($role, [$this->entry('c-1', ['etag' => 'e1']), $this->entry('c-2', ['etag' => 'e2'])]);

        $results = $this->pull($role, [
            $this->entry('c-1', ['etag' => 'e1', 'summary' => 'Renamed but the etag says no']),
            $this->entry('c-2', ['etag' => 'e2b', 'summary' => 'Renamed c-2']),
            $this->entry('c-2', ['etag' => 'e2b', 'summary' => 'An override of c-2']),
        ]);

        $this->assertSame(['created' => 0, 'updated' => 1, 'errors' => 0], $results);
        $this->assertSame([
            'events' => ['c-1' => ['Entry c-1', 'e1', false, false], 'c-2' => ['Renamed c-2', 'e2b', false, false]],
            'total' => 2,
            'stamped' => true,
        ], $this->state($role));
    }

    public function test_an_entry_with_no_etag_counts_as_updated_only_when_something_changed(): void
    {
        $role = $this->schedule();
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);
        $this->pull($role, [$this->entry('c-1'), $this->entry('c-2')]);

        $results = $this->pull($role, [$this->entry('c-1'), $this->entry('c-2', ['summary' => 'Renamed c-2'])]);

        $this->assertSame(['created' => 0, 'updated' => 1, 'errors' => 0], $results);
        $this->assertSame([
            'events' => ['c-1' => ['Entry c-1', null, false, false], 'c-2' => ['Renamed c-2', null, false, false]],
            'total' => 2,
            'stamped' => true,
        ], $this->state($role));
    }

    public function test_an_entry_cancelled_on_the_server_is_deleted_under_delete_with_its_audit_row(): void
    {
        $role = $this->schedule(['calendar_delete_action' => 'delete']);
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);
        $this->pull($role, [$this->entry('c-1', ['etag' => 'e1']), $this->entry('c-2', ['etag' => 'e2'])]);
        $eventId = DB::table('event_role')->where('caldav_event_uid', 'c-1')->value('event_id');

        $results = $this->pull($role, [
            $this->entry('c-1', ['etag' => 'e1b', 'status' => 'CANCELLED']),
            $this->entry('c-1', ['etag' => 'e1b', 'status' => 'CANCELLED']),
            $this->entry('c-2', ['etag' => 'e2']),
        ]);

        $this->assertSame(['created' => 0, 'updated' => 0, 'errors' => 0, 'cancelled' => 1], $results);
        $this->assertNull(Event::find($eventId));
        $this->assertSame([
            'events' => ['c-2' => ['Entry c-2', 'e2', false, false]],
            'total' => 1,
            'stamped' => true,
        ], $this->state($role));
        $this->assertSame([[AuditService::EVENT_DELETE, $eventId, 'Entry c-1']], AuditLog::whereIn('action', [AuditService::EVENT_DELETE, AuditService::EVENT_CANCEL])
            ->get()->map(fn ($l) => [$l->action, $l->model_id, $l->metadata])->all());
    }

    public function test_an_entry_cancelled_on_the_server_is_cancelled_under_cancel_with_its_audit_row(): void
    {
        $role = $this->schedule(['calendar_delete_action' => 'cancel']);
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);
        $this->pull($role, [$this->entry('c-1', ['etag' => 'e1'])]);
        $eventId = DB::table('event_role')->where('caldav_event_uid', 'c-1')->value('event_id');

        $results = $this->pull($role, [$this->entry('c-1', ['etag' => 'e1b', 'status' => 'CANCELLED'])]);
        $again = $this->pull($role, [$this->entry('c-1', ['etag' => 'e1c', 'status' => 'CANCELLED'])]);

        $this->assertSame(['created' => 0, 'updated' => 0, 'errors' => 0, 'cancelled' => 1], $results);
        $this->assertSame(['created' => 0, 'updated' => 0, 'errors' => 0], $again, 'an event already cancelled is reconciled, not cancelled again');
        $this->assertSame([[AuditService::EVENT_CANCEL, $eventId, 'Entry c-1']], AuditLog::whereIn('action', [AuditService::EVENT_DELETE, AuditService::EVENT_CANCEL])
            ->get()->map(fn ($l) => [$l->action, $l->model_id, $l->metadata])->all());
        $this->assertTrue((bool) Event::find($eventId)->is_cancelled);
    }

    public function test_an_entry_cancelled_on_the_server_is_reconciled_under_ignore(): void
    {
        $role = $this->schedule();
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);
        $this->pull($role, [$this->entry('c-1', ['etag' => 'e1'])]);

        $results = $this->pull($role, [$this->entry('c-1', ['etag' => 'e1b', 'status' => 'CANCELLED', 'summary' => 'Renamed c-1'])]);

        $this->assertSame(['created' => 0, 'updated' => 1, 'errors' => 0], $results);
        $this->assertSame(0, AuditLog::whereIn('action', [AuditService::EVENT_DELETE, AuditService::EVENT_CANCEL])->count());
        $this->assertSame('Renamed c-1', $this->state($role)['events']['c-1'][0]);
    }

    public function test_an_event_already_there_by_name_and_time_is_not_read_in_twice(): void
    {
        $role = $this->schedule();
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);
        $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'Entry c-9', 'duration' => 1,
            'starts_at' => $this->at->copy()->setTimezone('UTC')->format('Y-m-d H:i:s')]);

        $results = $this->pull($role, [$this->entry('c-9'), $this->entry('c-8')]);

        $this->assertSame(['created' => 1, 'updated' => 0, 'errors' => 0], $results);
        $this->assertSame([
            'events' => ['c-8' => ['Entry c-8', null, false, false]],
            'total' => 2,
            'stamped' => true,
        ], $this->state($role));
    }

    public function test_a_private_entry_is_counted_once_and_not_read_in(): void
    {
        $role = $this->schedule();
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);

        $results = $this->pull($role, [
            $this->entry('c-p', ['class' => 'PRIVATE']),
            $this->entry('c-p', ['class' => 'PRIVATE']),
            $this->entry('c-1'),
        ]);

        $this->assertSame(['created' => 1, 'updated' => 0, 'errors' => 0, 'private' => 1], $results);
        $this->assertSame([
            'events' => ['c-1' => ['Entry c-1', null, false, false]],
            'total' => 1,
            'stamped' => true,
        ], $this->state($role));
    }

    public function test_a_failure_on_one_entry_is_counted_and_the_rest_are_read(): void
    {
        $role = $this->schedule();
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);
        $service = $this->service([$this->entry('c-bad'), $this->entry('c-1'), $this->entry('c-bad', ['summary' => 'Again'])]);
        $service->shouldReceive('createEventFromCalDAV')->with(Mockery::on(fn ($d) => $d['uid'] === 'c-bad'), Mockery::any())->andThrow(new \RuntimeException('boom'));
        $service->shouldReceive('createEventFromCalDAV')->with(Mockery::on(fn ($d) => $d['uid'] !== 'c-bad'), Mockery::any())->passthru();

        $results = $service->syncFromCalDAV($role->fresh());

        $this->assertSame(['created' => 1, 'updated' => 0, 'errors' => 2], $results, 'a failed entry is not marked handled, so its next instance is tried again');
        $this->assertSame([
            'events' => ['c-1' => ['Entry c-1', null, false, false]],
            'total' => 1,
            'stamped' => true,
        ], $this->state($role));
    }

    public function test_a_read_that_fails_stamps_nothing(): void
    {
        $role = $this->schedule();
        $service = Mockery::mock(CalDAVService::class, [])->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('getEventsFromCalDAV')->andThrow(new \RuntimeException('down'));

        $this->assertSame(['created' => 0, 'updated' => 0, 'errors' => 1], $service->syncFromCalDAV($role));
        $this->assertSame(['events' => [], 'total' => 0, 'stamped' => false], $this->state($role));
    }

    public function test_the_full_read_rejudges_what_is_stored_and_reads_nothing_new_in(): void
    {
        $role = $this->schedule();
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);
        $this->pull($role, [$this->entry('c-1', ['etag' => 'e1']), $this->entry('c-2', ['etag' => 'e2'])]);
        $role->writeOperationalColumns(['caldav_last_sync_at' => now()->subHour()]);
        CalendarSyncSetting::where('role_id', $role->id)->update(['caldav_reread_at' => null]);
        $this->assertTrue(CalendarArrival::needsReread($role->fresh(), CalendarArrival::CALDAV));

        $service = $this->service([
            $this->entry('c-1', ['etag' => 'e1', 'summary' => 'Not rewritten', 'class' => 'PRIVATE']),
            $this->entry('c-2', ['etag' => 'e2b', 'summary' => 'Renamed c-2']),
            $this->entry('c-new'),
        ]);
        $service->rereadAllowed = true;
        $results = $service->syncFromCalDAV($role->fresh());

        $this->assertSame(['created' => 0, 'updated' => 2, 'errors' => 0], $results);
        $this->assertSame([
            'events' => ['c-1' => ['Entry c-1', 'e1', false, true], 'c-2' => ['Renamed c-2', 'e2b', false, false]],
            'total' => 2,
            'stamped' => true,
        ], $this->state($role));
        $this->assertFalse(CalendarArrival::needsReread($role->fresh(), CalendarArrival::CALDAV));
    }
}
