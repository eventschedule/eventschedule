<?php

namespace Tests\Feature\Characterization;

use App\Jobs\NotifyEventChange;
use App\Models\EventInterest;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Characterization\Concerns\SavesEventsOverHttp;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Characterizes saveEvent()'s lifecycle effects (REFACTOR_PLAN.md P11):
 * draft transitions, the iCal-sequence bump + attendee notification gate,
 * flyer storage priority, the audit-log chokepoint, and the NOT NULL boolean
 * re-coercion for non-JS clients (landmine L6).
 */
class EventSaveLifecycleCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SavesEventsOverHttp;

    /**
     * The dates in this class are absolute on purpose: eventPayload()'s
     * '2026-08-15 20:00:00' schedule-local default and createEvent()'s raw
     * '2026-08-16 00:00:00' UTC are the same instant in America/New_York (EDT),
     * which is exactly what test_immaterial_update pins. Freeze the clock before
     * that instant so saveEvent()'s $isPast guard (beside the notification
     * dispatch in EventRepo) stays on the upcoming side forever. Without this the
     * notify test silently stops notifying once the wall clock passes the
     * literals, and its without-notify sibling passes for the wrong reason.
     *
     * Do not switch these to relative dates: the local/UTC pair would then have
     * to be recomputed in the test, which is the production conversion this
     * characterization is supposed to be pinning.
     */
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

    public function test_draft_create_and_publish_transition(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->postCreateEvent($owner, $role, ['is_draft' => '1'])->assertRedirect();
        $event = $this->latestEvent();
        $this->assertDatabaseHas('events', ['id' => $event->id, 'is_draft' => 1]);

        $this->putUpdateEvent($owner, $role, $event, ['is_draft' => '0'])
            ->assertRedirect()
            ->assertSessionHas('message', __('messages.event_updated'));

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'is_draft' => 0,
            // Publishing is not a "material change": no sequence bump.
            'ical_sequence' => 0,
        ]);
    }

    public function test_material_change_with_notify_bumps_sequence_and_dispatches_notification(): void
    {
        Queue::fake();

        $owner = $this->createOwner();
        // The schedule now needs its own SMTP for this to notify anyone, and that is a DELIBERATE
        // change to what this test pinned.
        //
        // It used to use a schedule with no email settings and assert "1 attendee(s) notified" plus
        // a dispatched job. Both were true and both were a lie: NotifyEventChange::handle() bailed
        // on hasEmailSettings() before sending anything, so the organizer was told an attendee had
        // been emailed when none had. The gate now counts people who can actually be MAILED
        // (EventChangeNotifier::notifiableCount()), so the no-SMTP case reports honestly - pinned
        // by the sibling test below - and this one keeps the behaviour the test was written for.
        $role = $this->createRole($owner, 'talent', ['email_settings' => [
            'host' => 'smtp.test', 'username' => 'u', 'password' => 'p',
            'port' => 587, 'from_address' => 'sched@gmail.com', 'from_name' => 'Sched',
        ]]);
        $event = $this->createEvent($role, ['starts_at' => '2026-08-16 00:00:00', 'timezone' => 'America/New_York']);
        // Paid attendee with a REAL domain - example.com is excluded by
        // Sale::excludeTestEmails and would make hasRecipients() false.
        $this->createSale($event, $role, ['email' => 'attendee@gmail.com', 'status' => 'paid']);

        $response = $this->putUpdateEvent($owner, $role, $event, [
            'starts_at' => '2026-08-20 21:00:00',
            'notify_attendees' => '1',
            'notify_message' => 'Moved to Thursday!',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('message', __('messages.attendees_notified', ['count' => 1]));

        $this->assertDatabaseHas('events', ['id' => $event->id, 'ical_sequence' => 1]);
        Queue::assertPushed(NotifyEventChange::class);
    }

    public function test_a_notice_that_reaches_the_interest_list_says_people_not_attendees(): void
    {
        Queue::fake();

        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['email_settings' => [
            'host' => 'smtp.test', 'username' => 'u', 'password' => 'p',
            'port' => 587, 'from_address' => 'sched@gmail.com', 'from_name' => 'Sched',
        ]]);
        $event = $this->createEvent($role, ['starts_at' => '2026-08-16 00:00:00', 'timezone' => 'America/New_York', 'creator_role_id' => $role->id]);
        // Somebody who left an address on the public page: not an attendee, so the toast counts people.
        EventInterest::create([
            'event_id' => $event->id, 'event_date' => '', 'email' => 'fan@gmail.com',
            'confirmed_at' => now(), 'token' => Str::random(40),
        ]);

        $response = $this->putUpdateEvent($owner, $role, $event, [
            'starts_at' => '2026-08-20 21:00:00',
            'notify_attendees' => '1',
            'notify_message' => 'Moved to Thursday!',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('message', trans_choice('messages.people_notified', 1, ['count' => 1]));
    }

    public function test_material_change_without_notify_still_bumps_sequence_but_sends_nothing(): void
    {
        Queue::fake();

        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, ['starts_at' => '2026-08-16 00:00:00', 'timezone' => 'America/New_York']);
        $this->createSale($event, $role, ['email' => 'attendee@gmail.com', 'status' => 'paid']);

        $response = $this->putUpdateEvent($owner, $role, $event, [
            'starts_at' => '2026-08-20 21:00:00',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('message', __('messages.event_updated'));

        // Subscribed calendars still need the change -> sequence advances,
        // but no attendee notification is dispatched.
        $this->assertDatabaseHas('events', ['id' => $event->id, 'ical_sequence' => 1]);
        Queue::assertNotPushed(NotifyEventChange::class);
    }

    public function test_a_schedule_with_no_smtp_and_no_interest_list_notifies_nobody(): void
    {
        Queue::fake();

        // The other half of the change above. A schedule on the shared platform mailer cannot write
        // to its ticket holders at all - notifyChange() applies that gate to the sales half - so
        // there is nobody to tell, nothing is dispatched, and the organizer is told so rather than
        // being shown a count of people who were never emailed.
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, ['starts_at' => '2026-08-16 00:00:00', 'timezone' => 'America/New_York']);
        $this->createSale($event, $role, ['email' => 'attendee@gmail.com', 'status' => 'paid']);

        $response = $this->putUpdateEvent($owner, $role, $event, [
            'starts_at' => '2026-08-20 21:00:00',
            'notify_attendees' => '1',
            'notify_message' => 'Moved to Thursday!',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('message', __('messages.saved_without_notifying'));

        // The calendar correction still goes out; only the email does not.
        $this->assertDatabaseHas('events', ['id' => $event->id, 'ical_sequence' => 1]);
        Queue::assertNotPushed(NotifyEventChange::class);
    }

    public function test_past_event_bumps_sequence_but_never_notifies(): void
    {
        Queue::fake();

        // Overrides the class freeze: the event is now behind us. saveEvent refuses
        // to email attendees about a change to something that already happened, and
        // that suppression is what this pins - it is the only coverage the $isPast
        // guard has once the class stops drifting past its own literals.
        Carbon::setTestNow(Carbon::parse('2026-09-01 12:00:00', 'UTC'));

        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, ['starts_at' => '2026-08-16 00:00:00', 'timezone' => 'America/New_York']);
        $this->createSale($event, $role, ['email' => 'attendee@gmail.com', 'status' => 'paid']);

        $response = $this->putUpdateEvent($owner, $role, $event, [
            'starts_at' => '2026-08-20 21:00:00',
            'notify_attendees' => '1',
            'notify_message' => 'Moved to Thursday!',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('message', __('messages.saved_without_notifying'));

        // Subscribed calendars still need the correction, so the sequence advances.
        $this->assertDatabaseHas('events', ['id' => $event->id, 'ical_sequence' => 1]);
        Queue::assertNotPushed(NotifyEventChange::class);
    }

    public function test_immaterial_update_neither_bumps_sequence_nor_notifies(): void
    {
        Queue::fake();

        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, ['starts_at' => '2026-08-16 00:00:00', 'timezone' => 'America/New_York']);
        $this->createSale($event, $role, ['email' => 'attendee@gmail.com', 'status' => 'paid']);

        // Same wall clock and duration resubmitted; only the name changes.
        $this->putUpdateEvent($owner, $role, $event, [
            'name' => 'Renamed Event',
            'starts_at' => '2026-08-15 20:00:00',
            'duration' => 2,
            'notify_attendees' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'name' => 'Renamed Event',
            'ical_sequence' => 0,
        ]);
        Queue::assertNotPushed(NotifyEventChange::class);
    }

    public function test_flyer_upload_is_stored_and_recorded(): void
    {
        Storage::fake();

        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        // The form's file input is named flyer_image (the flyer_image_url
        // validation rule in EventCreateRequest does not carry the upload).
        $this->postCreateEvent($owner, $role, [
            'flyer_image' => UploadedFile::fake()->image('flyer.png', 400, 500),
        ])->assertRedirect();

        $event = $this->latestEvent();
        $filename = $event->getAttributes()['flyer_image_url'];
        $this->assertMatchesRegularExpression('/^flyer_[a-z0-9]+\.png$/', $filename);
        Storage::assertExists('public/'.$filename);
    }

    public function test_clone_flyer_image_copies_to_a_fresh_file(): void
    {
        Storage::fake();

        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        Storage::put('public/flyer_source123.png', 'png-bytes');

        $this->postCreateEvent($owner, $role, [
            'clone_flyer_image' => 'flyer_source123.png',
        ])->assertRedirect();

        $event = $this->latestEvent();
        $filename = $event->getAttributes()['flyer_image_url'];

        // A fresh filename, never the source's - deleting the clone's flyer
        // must not touch the original.
        $this->assertNotSame('flyer_source123.png', $filename);
        $this->assertMatchesRegularExpression('/^flyer_[a-z0-9]+\.png$/', $filename);
        Storage::assertExists('public/'.$filename);
        Storage::assertExists('public/flyer_source123.png');
        $this->assertSame('png-bytes', Storage::get('public/'.$filename));
    }

    public function test_audit_log_rows_on_create_and_update(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->postCreateEvent($owner, $role)->assertRedirect();
        $event = $this->latestEvent();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'event.create',
            'user_id' => $owner->id,
            'model_type' => 'Event',
            'model_id' => $event->id,
        ]);

        $this->putUpdateEvent($owner, $role, $event, ['name' => 'Renamed'])->assertRedirect();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'event.update',
            'user_id' => $owner->id,
            'model_type' => 'Event',
            'model_id' => $event->id,
        ]);
    }

    public function test_non_js_client_empty_boolean_fields_store_as_false_not_null(): void
    {
        // Landmine L6: the form's Vue-bound hidden inputs submit "" from
        // non-JS clients; ConvertEmptyStringsToNull turns them into null, and
        // saveEvent re-coerces the NOT NULL boolean columns via has()+boolean().
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->postCreateEvent($owner, $role, [
            'tickets_enabled' => '',
            'rsvp_enabled' => '',
            'ask_phone' => '',
            'require_phone' => '',
            'country_code_phone' => '',
            'individual_tickets' => '',
            'individual_ticket_fields' => '',
            'sell_after_start' => '',
            'show_unavailable_tickets' => '',
            'is_draft' => '',
            'is_private' => '',
        ])->assertRedirect();

        $this->assertDatabaseHas('events', [
            'id' => $this->latestEvent()->id,
            'tickets_enabled' => 0,
            'rsvp_enabled' => 0,
            'ask_phone' => 0,
            'require_phone' => 0,
            'country_code_phone' => 0,
            'individual_tickets' => 0,
            'individual_ticket_fields' => 0,
            'sell_after_start' => 0,
            'show_unavailable_tickets' => 0,
            'is_draft' => 0,
            'is_private' => 0,
        ]);
    }
}
