<?php

namespace Tests\Feature\Characterization;

use App\Models\AuditLog;
use App\Models\CalendarExposure;
use App\Models\CalendarSyncSetting;
use App\Models\Event;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Calendars\CalDAVService;
use App\Services\Calendars\CalendarArrival;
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
 *
 * Two planted breaks are equivalent, explained here: dropping the filter() of empty UIDs from the
 * etag query (a null in whereIn() matches no row), and dropping the in-memory etag advance after an
 * entry is applied (every path that advances it also marks the UID handled, and a handled UID's
 * later instances are skipped before the etag is read).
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

    public function test_the_first_read_marks_the_full_read_done(): void
    {
        $role = $this->schedule();

        $this->pull($role, [$this->entry('c-1')]);

        $this->assertFalse(CalendarArrival::needsReread($role->fresh(), CalendarArrival::CALDAV));
    }

    public function test_without_leave_to_reread_a_read_owed_the_full_read_is_an_ordinary_one(): void
    {
        $role = $this->schedule();
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);
        $this->pull($role, [$this->entry('c-1', ['etag' => 'e1'])]);
        $role->writeOperationalColumns(['caldav_last_sync_at' => now()->subHour()]);
        CalendarSyncSetting::where('role_id', $role->id)->update(['caldav_reread_at' => null]);

        $results = $this->pull($role, [$this->entry('c-1', ['etag' => 'e1', 'summary' => 'Not rewritten']), $this->entry('c-new')]);

        $this->assertSame(['created' => 1, 'updated' => 0, 'errors' => 0], $results);
        $this->assertSame(['Entry c-1', 'Entry c-new'], Event::orderBy('name')->pluck('name')->all());
        $this->assertTrue(CalendarArrival::needsReread($role->fresh(), CalendarArrival::CALDAV), 'an ordinary read does not finish the full one');
    }

    public function test_a_read_after_one_that_failed_on_the_same_service_is_not_taken_for_failed(): void
    {
        $role = $this->schedule();
        $service = $this->service([$this->entry('c-1')]);
        (new \ReflectionProperty(CalDAVService::class, 'reportFailed'))->setValue($service, true);

        $this->assertSame(['created' => 1, 'updated' => 0, 'errors' => 0], $service->syncFromCalDAV($role->fresh()));
    }

    public function test_a_sync_that_was_publishing_before_bindings_is_bound_to_the_calendar_it_reads(): void
    {
        $role = $this->schedule();
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);
        CalendarSyncSetting::where('role_id', $role->id)->update(['caldav_publish_binding' => null]);

        $this->pull($role, []);

        $this->assertNotNull(CalendarSyncSetting::where('role_id', $role->id)->value('caldav_publish_binding'), 'even a read that brings nothing in binds it');
    }

    public function test_another_schedules_entry_with_the_same_uid_is_not_this_ones(): void
    {
        $other = $this->schedule();
        $this->pull($other, [$this->entry('c-shared', ['etag' => 'e1', 'summary' => 'Theirs'])]);
        $role = $this->schedule();

        $results = $this->pull($role, [$this->entry('c-shared', ['etag' => 'e1', 'summary' => 'Ours', 'start' => $this->at->copy()->addDay()])]);

        $this->assertSame(['created' => 1, 'updated' => 0, 'errors' => 0], $results);
        $this->assertSame('Ours', $this->state($role)['events']['c-shared'][0]);
    }

    public function test_a_stored_entry_now_marked_private_is_rejudged_not_deleted(): void
    {
        $role = $this->schedule(['calendar_delete_action' => 'delete']);
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);
        $this->pull($role, [$this->entry('c-1', ['etag' => 'e1'])]);

        $results = $this->pull($role, [$this->entry('c-1', ['etag' => 'e1b', 'class' => 'PRIVATE'])]);

        $this->assertSame(['created' => 0, 'updated' => 1, 'errors' => 0], $results);
        $this->assertSame(['Entry c-1', 'e1b', false, true], $this->state($role)['events']['c-1']);
        $this->assertSame(0, AuditLog::whereIn('action', [AuditService::EVENT_DELETE, AuditService::EVENT_CANCEL])->count());
    }

    public function test_a_cancelled_entry_whose_event_has_sales_is_hidden_and_audited_as_a_cancellation(): void
    {
        $role = $this->schedule(['calendar_delete_action' => 'delete']);
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);
        $this->pull($role, [$this->entry('c-1', ['etag' => 'e1'])]);
        $event = Event::first();
        $this->createSale($event, $role);

        $results = $this->pull($role, [$this->entry('c-1', ['etag' => 'e1b', 'status' => 'CANCELLED'])]);

        $this->assertSame(['created' => 0, 'updated' => 0, 'errors' => 0, 'cancelled' => 1], $results);
        $this->assertNotNull(Event::find($event->id));
        $this->assertSame([AuditService::EVENT_CANCEL], AuditLog::whereIn('action', [AuditService::EVENT_DELETE, AuditService::EVENT_CANCEL])->pluck('action')->all());
    }

    public function test_the_instances_after_a_cancelled_one_are_not_reconciled(): void
    {
        $role = $this->schedule(['calendar_delete_action' => 'cancel']);
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);
        $this->pull($role, [$this->entry('c-1', ['etag' => 'e1'])]);

        $results = $this->pull($role, [
            $this->entry('c-1', ['etag' => 'e1b', 'status' => 'CANCELLED']),
            $this->entry('c-1', ['etag' => 'e1c', 'summary' => 'An override of c-1']),
        ]);

        $this->assertSame(['created' => 0, 'updated' => 0, 'errors' => 0, 'cancelled' => 1], $results);
        $this->assertSame('Entry c-1', $this->state($role)['events']['c-1'][0]);
    }

    public function test_the_instances_after_the_first_of_an_entry_with_no_etag_change_nothing(): void
    {
        $role = $this->schedule();
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);
        $first = $this->pull($role, [$this->entry('c-1'), $this->entry('c-1', ['summary' => 'An override of c-1'])]);
        $this->pull($role, [$this->entry('c-2')]);

        $again = $this->pull($role, [
            $this->entry('c-2', ['summary' => 'Renamed c-2']),
            $this->entry('c-2', ['summary' => 'An override of c-2']),
        ]);

        $this->assertSame(['created' => 1, 'updated' => 0, 'errors' => 0], $first);
        $this->assertSame(['created' => 0, 'updated' => 1, 'errors' => 0], $again);
        $this->assertSame([
            'events' => ['c-1' => ['Entry c-1', null, false, false], 'c-2' => ['Renamed c-2', null, false, false]],
            'total' => 2,
            'stamped' => true,
        ], $this->state($role));
    }

    public function test_the_name_and_time_check_reads_the_time_in_utc_this_schedule_and_untitled_names(): void
    {
        $role = $this->schedule();
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);
        $other = $this->schedule();
        $utc = $this->at->copy()->setTimezone('UTC')->format('Y-m-d H:i:s');
        $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => __('messages.untitled_event'), 'starts_at' => $utc]);
        $this->createEvent($other, ['creator_role_id' => $other->id, 'name' => 'Entry c-theirs', 'starts_at' => $utc]);
        $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'Entry c-ny', 'starts_at' => $utc]);

        $results = $this->pull($role, [
            $this->entry('c-untitled', ['summary' => '']),
            $this->entry('c-theirs'),
            $this->entry('c-ny', ['start' => $this->at->copy()->setTimezone('America/New_York')]),
        ]);

        $this->assertSame(['created' => 1, 'updated' => 0, 'errors' => 0], $results);
        $this->assertSame(['c-theirs'], array_keys($this->state($role)['events']));
    }

    public function test_meeting_details_are_counted_per_entry_and_recorded_as_exposures(): void
    {
        $role = $this->schedule();
        CalendarArrival::setPublishing($role, CalendarArrival::CALDAV, true);
        $zoom = 'Join https://us02web.zoom.us/j/81234567890?pwd=Xq7rTzLmPa2wKdE9vB.1';

        $results = $this->pull($role, [
            $this->entry('c-1', ['description' => $zoom]),
            $this->entry('c-2', ['description' => $zoom]),
            $this->entry('c-3', ['etag' => 'e3']),
        ]);
        $updated = $this->pull($role, [$this->entry('c-3', ['etag' => 'e3b', 'description' => $zoom])]);

        $this->assertSame(['created' => 3, 'updated' => 0, 'errors' => 0, 'held' => 2], $results);
        $this->assertSame(['created' => 0, 'updated' => 1, 'errors' => 0], $updated);
        $this->assertSame(3, CalendarExposure::count());
    }
}
