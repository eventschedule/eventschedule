<?php

namespace Tests\Feature;

use App\Models\BackupJob;
use App\Models\Event;
use App\Models\EventComment;
use App\Models\EventFeedback;
use App\Models\EventInterest;
use App\Models\EventPhoto;
use App\Models\EventPoll;
use App\Models\EventVideo;
use App\Models\PromoCode;
use App\Models\Role;
use App\Models\Sale;
use App\Models\TicketWaitlist;
use App\Models\User;
use App\Services\Backups\BackupImporter;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What a schedule's backup says about the events on it: all of its own and of those it accepted as
 * the venue or a performer, which are the events whose sales it reads anyway, and of anybody else's
 * no more than a guest could. Asked the way an owner asks: the Backup page's own addresses.
 */
class BackupOthersEventsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** Everything about an event that is between its own people and its guests. */
    private const PRIVATE = [
        'buyer@people.dev', 'Bea Buyer', '15550001111', 'pi_secret_1', 'buyers-answer', 'waiting@people.dev', 'Wanda Waiting',
        'interested@people.dev', 'feedback-words', 'CODE-SECRET', 'asker@people.dev', 'Asker Name', '15550002222',
        'https://meet.example.org/private', 'notes-for-ticket-holders', 'pay-to-account-77', 'agenda-prompt', 'field-answer',
        'comment-waiting', 'videoWait12', 'option-waiting', 'poll-closed',
    ];

    private const PUBLIC = ['The Show', 'Balcony', 'comment-shown', 'videoShown1', 'poll-open'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => true, 'app.is_nexus' => true, 'mail.default' => 'array', 'queue.default' => 'sync']);
        Http::preventStrayRequests();
        Storage::fake('backups');
        Storage::fake(config('filesystems.default'));
    }

    /** An event with one of everything on it, owned by $schedule. */
    private function fullEvent(Role $schedule, array $attrs = []): Event
    {
        $event = $this->createEvent($schedule, $attrs + [
            'name' => 'The Show', 'creator_role_id' => $schedule->id, 'tickets_enabled' => true, 'rsvp_sold' => '{"2031-01-01":3}',
            'event_url' => 'https://meet.example.org/private', 'ticket_notes' => 'notes-for-ticket-holders',
            'payment_instructions' => 'pay-to-account-77', 'agenda_ai_prompt' => 'agenda-prompt',
            'custom_field_values' => ['new_1' => 'field-answer'], 'custom_field_values_role_id' => $schedule->id,
            'contact_name' => 'Asker Name', 'contact_email' => 'asker@people.dev', 'contact_phone' => '+15550002222',
        ]);
        $ticket = $this->createTicket($event, ['type' => 'Balcony', 'quantity' => 50]);
        $sale = $this->createSale($event, $schedule, [
            'status' => 'paid', 'name' => 'Bea Buyer', 'email' => 'buyer@people.dev', 'phone' => '+15550001111',
            'transaction_reference' => 'pi_secret_1', 'custom_value1' => 'buyers-answer',
        ], $ticket);
        TicketWaitlist::create(['event_id' => $event->id, 'event_date' => '2031-01-01', 'name' => 'Wanda Waiting', 'email' => 'waiting@people.dev', 'status' => 'waiting', 'subdomain' => $schedule->subdomain]);
        EventInterest::create(['event_id' => $event->id, 'email' => 'interested@people.dev', 'token' => str_repeat('t', 32).$event->id, 'source' => 'event']);
        EventFeedback::create(['event_id' => $event->id, 'sale_id' => $sale->id, 'event_date' => '2031-01-01', 'rating' => 2, 'comment' => 'feedback-words']);
        PromoCode::create(['event_id' => $event->id, 'code' => 'CODE-SECRET', 'type' => 'percentage', 'value' => 100, 'is_active' => true]);
        foreach (['comment-shown' => true, 'comment-waiting' => false] as $words => $approved) {
            EventComment::create(['event_id' => $event->id, 'guest_name' => 'Fan', 'comment' => $words, 'is_approved' => $approved]);
        }
        foreach (['videoShown1' => true, 'videoWait12' => false] as $id => $approved) {
            EventVideo::create(['event_id' => $event->id, 'guest_name' => 'Fan', 'youtube_url' => 'https://www.youtube.com/watch?v='.$id, 'is_approved' => $approved]);
        }
        EventPoll::create(['event_id' => $event->id, 'question' => 'poll-open', 'options' => ['a', 'b'], 'pending_options' => ['option-waiting'], 'is_active' => true]);
        EventPoll::create(['event_id' => $event->id, 'question' => 'poll-closed', 'options' => ['a', 'b'], 'is_active' => false]);
        foreach (['photo_shown.png' => true, 'photo_waiting.png' => false] as $file => $approved) {
            Storage::put(config('filesystems.default') == 'local' ? 'public/'.$file : $file, 'picture');
            EventPhoto::create(['event_id' => $event->id, 'guest_name' => 'Fan', 'photo_url' => $file, 'is_approved' => $approved]);
        }

        return $event;
    }

    private function as(User $user): static
    {
        app()->forgetInstance('userRoles');

        return $this->actingAs($user->fresh());
    }

    /** The backup of one schedule, asked for and read as its owner would. @return array{string, array, array<int, string>} */
    private function backupOf(Role $schedule): array
    {
        $owner = User::findOrFail($schedule->user_id);
        $id = $this->as($owner)->postJson(route('backup.export'), ['role_ids' => [$schedule->id], 'include_images' => true])->assertOk()->json('job_id');
        $job = BackupJob::findOrFail($id);
        $this->assertSame('completed', $job->status);

        $zip = new \ZipArchive;
        $zip->open(Storage::disk('backups')->path($job->file_path));
        $files = array_map(fn ($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        $json = $zip->getFromName('backup.json');

        return [stripslashes($json), json_decode($json, true), $files];
    }

    private function restored(Role $schedule, array $data): Role
    {
        $job = BackupJob::create(['user_id' => $schedule->user_id, 'type' => 'import', 'status' => 'processing']);
        app(BackupImporter::class)->importSchedules($data, [0], $schedule->user_id, $job);

        return Role::where('user_id', $schedule->user_id)->where('id', '!=', $schedule->id)->latest('id')->firstOrFail();
    }

    private function assertOnlyThePublicPart(Role $schedule): array
    {
        [$json, $data, $files] = $this->backupOf($schedule);

        foreach (self::PUBLIC as $words) {
            $this->assertStringContainsString($words, $json);
        }
        foreach (self::PRIVATE as $words) {
            $this->assertStringNotContainsString($words, $json);
        }
        $this->assertContains('images/photo_shown.png', $files);
        $this->assertNotContains('images/photo_waiting.png', $files);

        $event = $data['schedules'][0]['events'][0];
        foreach (['sales', 'waitlists', 'interests', 'feedbacks', 'promo_codes', 'seating_maps'] as $rows) {
            $this->assertSame([], $event[$rows], $rows);
        }
        $this->assertNull($event['rsvp_sold']);
        $this->assertSame([null], array_column($event['tickets'], 'sold'));

        return $data;
    }

    private function assertTheWholeEvent(Role $schedule, array $but = []): array
    {
        [$json, $data, $files] = $this->backupOf($schedule);

        foreach (array_diff([...self::PUBLIC, ...self::PRIVATE], $but) as $words) {
            $this->assertStringContainsString($words, $json);
        }
        foreach ($but as $words) {
            $this->assertStringNotContainsString($words, $json);
        }
        $this->assertContains('images/photo_shown.png', $files);
        $this->assertContains('images/photo_waiting.png', $files);

        $restored = $this->restored($schedule, $data);
        $copy = Event::where('creator_role_id', $restored->id)->sole();
        $this->assertSame('buyer@people.dev', Sale::where('event_id', $copy->id)->sole()->email);
        $this->assertSame('waiting@people.dev', TicketWaitlist::where('event_id', $copy->id)->sole()->email);
        $this->assertSame('interested@people.dev', EventInterest::where('event_id', $copy->id)->sole()->email);
        $this->assertSame('feedback-words', EventFeedback::where('event_id', $copy->id)->sole()->comment);
        $this->assertSame('CODE-SECRET', PromoCode::where('event_id', $copy->id)->sole()->code);
        $this->assertSame(2, EventComment::where('event_id', $copy->id)->count());
        $this->assertSame(2, EventPoll::where('event_id', $copy->id)->count());
        $this->assertSame('https://meet.example.org/private', $copy->event_url);
        $this->assertSame($schedule->events()->sole()->tickets()->sole()->getRawOriginal('sold'), $copy->tickets()->sole()->getRawOriginal('sold'));

        return [$copy, $restored];
    }

    public function test_a_curators_backup_has_the_public_part_of_an_event_it_lists_and_restores_it(): void
    {
        foreach (['free', 'enterprise'] as $plan) {
            $event = $this->fullEvent($this->createRole($this->createOwner(), 'venue'));
            $curator = $this->createRole($owner = $this->createOwner(), 'curator', ['plan_type' => $plan]);
            $this->as($owner)->post(route('event.curate', ['subdomain' => $curator->subdomain, 'hash' => UrlUtils::encodeId($event->id)]));
            $this->assertSame(1, $curator->events()->count(), 'the curator lists it');

            $restored = $this->restored($curator, $this->assertOnlyThePublicPart($curator));

            $copy = $restored->events()->sole();
            $this->assertTrue((bool) $copy->pivot->is_accepted);
            $this->assertSame('The Show', $copy->name);
            $this->assertSame($event->starts_at, $copy->starts_at);
            $this->assertSame('Balcony', $copy->tickets()->sole()->type);
            $this->assertSame(0, Sale::where('event_id', $copy->id)->count());
        }
    }

    public function test_a_request_nobody_answered_and_a_declined_one_are_the_public_part_too(): void
    {
        foreach (['venue', 'talent'] as $type) {
            foreach ([null, false] as $answer) {
                $event = $this->fullEvent($this->createRole($this->createOwner(), $type === 'venue' ? 'talent' : 'venue'));
                $schedule = $this->createRole($this->createOwner(), $type);
                $event->roles()->attach($schedule->id, ['is_accepted' => $answer]);

                $this->assertOnlyThePublicPart($schedule);
            }
        }
    }

    public function test_somebody_elses_event_no_guest_can_open_is_left_out(): void
    {
        $curator = $this->createRole($this->createOwner(), 'curator');
        $venue = $this->createRole($this->createOwner(), 'venue');
        foreach ([['is_draft' => true], ['is_internal' => true], ['event_password' => 'sesame'], []] as $attrs) {
            $event = $this->createEvent($venue, $attrs + ['name' => 'Show '.json_encode($attrs), 'creator_role_id' => $venue->id]);
            $event->roles()->attach($curator->id, ['is_accepted' => true]);
        }

        [$json, $data] = $this->backupOf($curator);

        $this->assertSame(['Show []'], array_column($data['schedules'][0]['events'], 'name'));
        $this->assertStringNotContainsString('sesame', $json);

        // Its own schedule's backup has all four.
        $this->assertCount(4, $this->backupOf($venue)[1]['schedules'][0]['events']);
    }

    public function test_a_schedules_own_event_goes_in_and_comes_back_whole(): void
    {
        foreach (['venue', 'talent', 'curator'] as $type) {
            [$copy] = $this->assertTheWholeEvent($this->fullOwner($type, 'creator'));
            $this->assertSame('asker@people.dev', $copy->contact_email);
        }
    }

    /** From before events.creator_role_id: the schedule an event was first put on is its own. */
    public function test_an_event_with_no_owner_on_record_goes_in_whole_for_the_first_schedule_on_it_alone(): void
    {
        $first = $this->fullOwner('venue', null);
        $second = $this->createRole($this->createOwner(), 'curator');
        $first->events()->sole()->roles()->attach($second->id, ['is_accepted' => true]);

        $this->assertTheWholeEvent($first);
        $this->assertOnlyThePublicPart($second);
    }

    /** They read its sales anyway. Who sent another schedule's booking form is that schedule's to know. */
    public function test_an_event_a_venue_or_a_performer_accepted_goes_in_whole_but_for_who_asked(): void
    {
        foreach (['venue', 'talent'] as $type) {
            $event = $this->fullEvent($this->createRole($this->createOwner(), $type === 'venue' ? 'talent' : 'venue'));
            $schedule = $this->createRole($this->createOwner(), $type);
            $event->roles()->attach($schedule->id, ['is_accepted' => true]);

            // 'field-answer' is an answer to the other schedule's own field.
            $this->assertTheWholeEvent($schedule, but: ['asker@people.dev', 'Asker Name', '15550002222', 'field-answer']);
        }
    }

    public function test_only_who_runs_the_schedule_asks_for_a_backup_and_only_who_asked_gets_the_file(): void
    {
        $schedule = $this->fullOwner('venue', 'creator');
        $others = ['a stranger' => null, 'a follower' => 'follower', 'a viewer' => 'viewer'];
        foreach ($others as $who => $level) {
            $user = $this->createOwner();
            if ($level) {
                $schedule->users()->attach($user->id, ['level' => $level]);
            }
            $this->as($user)->postJson(route('backup.export'), ['role_ids' => [$schedule->id]])->assertForbidden();
            $this->assertSame(0, BackupJob::where('user_id', $user->id)->count(), $who);
        }

        $this->backupOf($schedule);
        $job = BackupJob::where('user_id', $schedule->user_id)->latest('id')->firstOrFail();
        $link = URL::temporarySignedRoute('backup.download', $job->file_expires_at, ['backupJob' => $job->id]);

        $this->as($user)->get($link)->assertForbidden();
        $this->as($user)->getJson(route('backup.status', $job))->assertForbidden();
        $this->as($user)->postJson(route('backup.cancel', $job))->assertForbidden();
        $this->as(User::findOrFail($schedule->user_id))->get($link)->assertOk();
        $this->get(route('backup.download', $job))->assertForbidden();
        $job->update(['file_expires_at' => now()->subMinute()]);
        $this->get(URL::temporarySignedRoute('backup.download', now()->addDay(), ['backupJob' => $job->id]))->assertNotFound();
    }

    private function fullOwner(string $type, ?string $creator): Role
    {
        $schedule = $this->createRole($this->createOwner(), $type);
        $event = $this->fullEvent($schedule);
        if ($creator === null) {
            $event->forceFill(['creator_role_id' => null])->saveQuietly();
        }

        return $schedule;
    }
}
