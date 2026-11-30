<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Actions\Events\SaveEventOutcome;
use App\Jobs\NotifyEventChange;
use App\Jobs\SyncEventToCalDAV;
use App\Jobs\SyncEventToGoogleCalendar;
use App\Jobs\SyncEventToMicrosoftCalendar;
use App\Models\CalendarExposure;
use App\Models\CalendarImportHold;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Repos\EventRepo;
use App\Services\AuditService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What EventRepo::saveEvent() does after the event's row is written, beyond
 * EventSaveLifecycleCharacterizationTest (REFACTOR_PLAN.md S2.7): the calendars told about a
 * publish and an unpublish, a calendar sync's held draft given the owner's decision, the operator's
 * exposure list read again, the audit row's name, and the change notice (the new venue it names,
 * the note's length, and none for an event published by this very save).
 */
class EventSaveAfterwardsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-08-01 12:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** What the last save() reported. */
    private ?SaveEventOutcome $outcome = null;

    private function save(User $owner, Role $schedule, array $fields, ?Event $event = null): Event
    {
        $this->actingAs($owner);

        $request = new Request(array_merge([
            'name' => 'Afterwards',
            'starts_at' => '2026-08-15 20:00:00',
            'duration' => 2,
            'schedule_type' => 'one_time',
        ], $fields));
        $request->setUserResolver(fn () => $owner);
        $this->app->instance('request', $request);

        $this->outcome = app(SaveEvent::class)->handle(SaveEventInput::fromRequest($schedule, $request, $event, true, 'America/New_York'));

        return $this->outcome->event;
    }

    private static function read(object $job, string $property): mixed
    {
        return (fn () => $this->{$property})->call($job);
    }

    private function syncingSchedule(User $owner): Role
    {
        $owner->forceFill(['google_token' => 'g-token', 'microsoft_token' => 'm-token'])->save();

        return $this->createRole($owner, 'talent', [
            'sync_direction' => 'to',
            'microsoft_sync_direction' => 'to',
            'caldav_sync_direction' => 'to',
        ]);
    }

    /** @return array<int, string> */
    private function actions(string $job): array
    {
        return Bus::dispatchedSync($job)->map(fn ($j) => self::read($j, 'action'))->values()->all();
    }

    public function test_publishing_a_draft_creates_it_on_each_calendar_and_unpublishing_deletes_it(): void
    {
        Bus::fake([SyncEventToGoogleCalendar::class, SyncEventToMicrosoftCalendar::class, SyncEventToCalDAV::class]);

        $owner = $this->createOwner();
        $schedule = $this->syncingSchedule($owner);
        $event = $this->createEvent($schedule, ['is_draft' => true, 'creator_role_id' => $schedule->id]);

        $this->save($owner, $schedule, ['is_draft' => '0'], $event);
        $this->assertSame(['create'], $this->actions(SyncEventToGoogleCalendar::class));
        $this->assertSame(['create'], $this->actions(SyncEventToMicrosoftCalendar::class));
        $this->assertSame(['create'], $this->actions(SyncEventToCalDAV::class));

        Bus::fake([SyncEventToGoogleCalendar::class, SyncEventToMicrosoftCalendar::class, SyncEventToCalDAV::class]);
        $this->save($owner, $schedule, ['is_draft' => '1'], $event->fresh());
        $this->assertSame(['delete'], $this->actions(SyncEventToGoogleCalendar::class));
        $this->assertSame(['delete'], $this->actions(SyncEventToMicrosoftCalendar::class));
        $this->assertSame(['delete'], $this->actions(SyncEventToCalDAV::class));
    }

    public function test_unpublishing_deletes_it_from_a_members_own_calendar_when_the_schedule_does_not_sync(): void
    {
        Bus::fake([SyncEventToGoogleCalendar::class]);

        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $member = $this->createOwner();
        $member->forceFill(['google_token' => 'member-token'])->save();
        $schedule->users()->attach($member->id, ['level' => 'admin', 'google_calendar_id' => 'member-cal']);
        $event = $this->createEvent($schedule, ['creator_role_id' => $schedule->id]);

        $this->save($owner, $schedule, ['is_draft' => '1'], $event);

        $jobs = Bus::dispatchedSync(SyncEventToGoogleCalendar::class)->values();
        $this->assertCount(1, $jobs);
        $this->assertSame('delete', self::read($jobs[0], 'action'));
        $this->assertSame($member->id, self::read($jobs[0], 'user')->id);
        $this->assertSame('member-cal', self::read($jobs[0], 'calendarId'));
    }

    public function test_publishing_a_held_calendar_draft_records_the_owners_decision(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['is_draft' => true, 'creator_role_id' => $schedule->id]);
        $hold = CalendarImportHold::create(['event_id' => $event->id, 'role_id' => $schedule->id, 'reason' => 'private']);

        $this->save($owner, $schedule, ['is_draft' => '0'], $event);

        $hold = $hold->fresh();
        $this->assertSame('published', $hold->decision);
        $this->assertSame($owner->id, (int) $hold->decided_by);
        $this->assertNotNull($hold->decided_at);
    }

    public function test_an_event_on_the_exposure_list_is_read_again_and_leaves_it_once_clean(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['creator_role_id' => $schedule->id]);
        CalendarExposure::create([
            'event_id' => $event->id, 'role_id' => $schedule->id, 'kinds' => ['passcode'],
            'text_hash' => str_repeat('a', 40), 'matched_at' => now(),
        ]);

        $this->save($owner, $schedule, ['description' => 'Nothing private here'], $event);

        $this->assertSame(0, CalendarExposure::where('event_id', $event->id)->count());
    }

    public function test_the_audit_row_carries_the_events_name_and_the_signed_in_user(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');

        $event = $this->save($owner, $schedule, ['name' => 'Audited Night']);

        $row = DB::table('audit_logs')->where('model_type', 'Event')->where('model_id', $event->id)->latest('id')->first();
        $this->assertSame(AuditService::EVENT_CREATE, $row->action);
        $this->assertSame($owner->id, (int) $row->user_id);
        $this->assertSame('Audited Night', $row->metadata);
    }

    private function notifyingSchedule(User $owner): Role
    {
        return $this->createRole($owner, 'talent', ['email_settings' => [
            'host' => 'smtp.test', 'username' => 'u', 'password' => 'p',
            'port' => 587, 'from_address' => 'sched@gmail.com', 'from_name' => 'Sched',
        ]]);
    }

    public function test_a_venue_change_names_the_new_venue_and_the_note_is_cut_to_280(): void
    {
        Bus::fake([NotifyEventChange::class]);

        $owner = $this->createOwner();
        $schedule = $this->notifyingSchedule($owner);
        $old = $this->createRole($owner, 'venue', ['name' => 'Old Room']);
        $new = $this->createRole($owner, 'venue', ['name' => 'New Room']);
        $event = $this->createEvent($schedule, ['starts_at' => '2026-08-16 00:00:00', 'timezone' => 'America/New_York', 'creator_role_id' => $schedule->id]);
        $event->roles()->attach($old->id, ['is_accepted' => true]);
        $this->createSale($event, $schedule, ['email' => 'attendee@gmail.com', 'status' => 'paid']);

        $this->save($owner, $schedule, [
            'venue_id' => UrlUtils::encodeId($new->id),
            'venue_submitted' => '1',
            'notify_attendees' => '1',
            'notify_message' => str_repeat('n', 400),
        ], $event->fresh());

        $jobs = Bus::dispatched(NotifyEventChange::class)->values();
        $this->assertCount(1, $jobs);
        $changes = self::read($jobs[0], 'changes');
        $this->assertSame('venue', $changes['location']['variant']);
        $this->assertSame('Old Room', $changes['location']['old_venue']);
        $this->assertSame('New Room', $changes['location']['new_venue']);
        $this->assertSame(280, mb_strlen(self::read($jobs[0], 'note')));
        $this->assertSame(1, $this->outcome->notifiedCount);
        $this->assertSame(0, $this->outcome->notifiedInterestCount);
    }

    public function test_an_event_this_save_publishes_sends_no_change_notice(): void
    {
        Bus::fake([NotifyEventChange::class]);

        $owner = $this->createOwner();
        $schedule = $this->notifyingSchedule($owner);
        $event = $this->createEvent($schedule, ['is_draft' => true, 'starts_at' => '2026-08-16 00:00:00', 'timezone' => 'America/New_York', 'creator_role_id' => $schedule->id]);
        $this->createSale($event, $schedule, ['email' => 'attendee@gmail.com', 'status' => 'paid']);

        $this->save($owner, $schedule, [
            'is_draft' => '0',
            'starts_at' => '2026-08-20 21:00:00',
            'notify_attendees' => '1',
        ], $event);

        Bus::assertNotDispatched(NotifyEventChange::class);
        $this->assertSame(0, (int) $event->fresh()->ical_sequence);
    }

    public function test_a_change_to_an_event_already_over_bumps_its_sequence_and_tells_nobody(): void
    {
        Bus::fake([NotifyEventChange::class]);
        Carbon::setTestNow(Carbon::parse('2026-09-01 12:00:00', 'UTC'));

        $owner = $this->createOwner();
        $schedule = $this->notifyingSchedule($owner);
        $event = $this->createEvent($schedule, ['starts_at' => '2026-08-16 00:00:00', 'timezone' => 'America/New_York', 'creator_role_id' => $schedule->id]);
        $this->createSale($event, $schedule, ['email' => 'attendee@gmail.com', 'status' => 'paid']);

        $this->save($owner, $schedule, ['starts_at' => '2026-08-20 21:00:00', 'notify_attendees' => '1'], $event);

        Bus::assertNotDispatched(NotifyEventChange::class);
        $this->assertSame(1, (int) $event->fresh()->ical_sequence);
    }
}
