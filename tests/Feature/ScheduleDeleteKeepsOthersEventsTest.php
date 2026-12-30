<?php

namespace Tests\Feature;

use App\Jobs\SyncEventToCalDAV;
use App\Jobs\SyncEventToGoogleCalendar;
use App\Jobs\SyncEventToMicrosoftCalendar;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Schedules\ScheduleDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A performer's schedule goes with the events that are its own. An event another schedule owns
 * stays, with its tickets, its sales and its copies in other people's calendars, and only loses
 * the performer. On every road that takes a schedule away.
 */
class ScheduleDeleteKeepsOthersEventsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mail.default' => 'array']);
    }

    /** @return array<string, array{string}> */
    public static function doors(): array
    {
        return ['the website' => ['web'], 'the API' => ['api']];
    }

    private function deleteThrough(string $door, Role $schedule): void
    {
        $owner = User::findOrFail($schedule->user_id);
        app()->forgetInstance('userRoles');

        if ($door === 'web') {
            $this->actingAs($owner)->delete(route('role.delete', ['subdomain' => $schedule->subdomain]))->assertRedirect(route('home'));
        } else {
            $key = 'testapikey_'.Str::random(24);
            $owner->forceFill(['api_key' => substr(hash('sha256', $key), 0, 8), 'api_key_hash' => Hash::make($key)])->save();
            $this->deleteJson('/api/schedules/'.$schedule->subdomain, [], ['X-API-Key' => $key])->assertOk();
        }

        $this->assertNull(Role::find($schedule->id), 'the schedule itself is gone');
    }

    private function performer(): Role
    {
        return $this->createRole($this->createOwner(), 'talent');
    }

    /** An event of the schedule's own, as the event form saves one. */
    private function eventOf(Role $schedule, array $attrs = []): Event
    {
        return $this->createEvent($schedule, $attrs + ['creator_role_id' => $schedule->id]);
    }

    private function assertStaysWithout(Role $performer, Event $event, int $links = 1): void
    {
        $this->assertNotNull(Event::find($event->id), 'the event is still there');
        $this->assertSame(0, DB::table('event_role')->where('role_id', $performer->id)->count(), 'the performer is off it');
        $this->assertSame($links, DB::table('event_role')->where('event_id', $event->id)->count(), 'everybody else is still on it');
    }

    #[DataProvider('doors')]
    public function test_another_schedules_event_stays_whatever_the_performer_answered(string $door): void
    {
        foreach (['venue', 'curator'] as $type) {
            foreach (['accepted' => true, 'not answered' => null, 'declined' => false] as $answer) {
                $theirs = $this->createRole($this->createOwner(), $type);
                $event = $this->eventOf($theirs, ['tickets_enabled' => true]);
                $sale = $this->createSale($event, $theirs, ['status' => 'paid'], $this->createTicket($event));
                $performer = $this->performer();
                $event->roles()->attach($performer->id, ['is_accepted' => $answer]);

                $this->deleteThrough($door, $performer);

                $this->assertStaysWithout($performer, $event);
                $this->assertSame('paid', Sale::findOrFail($sale->id)->status);
                $this->assertSame(1, $event->tickets()->count());
            }
        }
    }

    #[DataProvider('doors')]
    public function test_a_repeating_event_of_another_schedule_stays(string $door): void
    {
        $venue = $this->createRole($this->createOwner(), 'venue');
        $event = $this->eventOf($venue, ['days_of_week' => '1111111', 'recurring_frequency' => 'daily']);
        $performer = $this->performer();
        $event->roles()->attach($performer->id, ['is_accepted' => true]);

        $this->deleteThrough($door, $performer);

        $this->assertStaysWithout($performer, $event);
        $this->assertSame('1111111', $event->fresh()->days_of_week);
    }

    #[DataProvider('doors')]
    public function test_the_performers_own_events_go_as_they_always_did(string $door): void
    {
        $performer = $this->performer();
        $venue = $this->createRole($this->createOwner(), 'venue');
        $own = $this->eventOf($performer);
        $atVenue = $this->eventOf($performer);
        $atVenue->roles()->attach($venue->id, ['is_accepted' => true]);

        $this->deleteThrough($door, $performer);

        $this->assertNull(Event::find($own->id));
        $this->assertNull(Event::find($atVenue->id));
        $this->assertNotNull(Role::find($venue->id));
    }

    /** An event with no owner on record belongs to the schedule it was first put on. */
    #[DataProvider('doors')]
    public function test_an_event_from_before_owners_were_kept_goes_by_the_first_schedule_on_it(string $door): void
    {
        $performer = $this->performer();
        $venue = $this->createRole($this->createOwner(), 'venue');
        $theirs = $this->createEvent($venue);
        $theirs->roles()->attach($performer->id, ['is_accepted' => true]);
        $own = $this->createEvent($performer);
        $own->roles()->attach($venue->id, ['is_accepted' => true]);
        $this->assertNull($theirs->fresh()->creator_role_id);

        $this->deleteThrough($door, $performer);

        $this->assertStaysWithout($performer, $theirs);
        $this->assertNull(Event::find($own->id));
    }

    #[DataProvider('doors')]
    public function test_an_event_whose_own_schedule_was_taken_down_or_is_nobodys_stays(string $door): void
    {
        $down = $this->createRole($this->createOwner(), 'venue');
        $ofDown = $this->eventOf($down);
        app(ScheduleDeletionService::class)->markDeleted($down);

        $nobodys = $this->createRole($maker = $this->createOwner(), 'venue');
        $ofNobody = $this->eventOf($nobodys);
        DB::table('role_user')->where('role_id', $nobodys->id)->delete();
        DB::table('roles')->where('id', $nobodys->id)->update(['user_id' => null, 'email_verified_at' => null]);

        $performer = $this->performer();
        $ofDown->roles()->attach($performer->id, ['is_accepted' => true]);
        $ofNobody->roles()->attach($performer->id, ['is_accepted' => true]);

        $this->deleteThrough($door, $performer);

        $this->assertStaysWithout($performer, $ofDown);
        $this->assertStaysWithout($performer, $ofNobody);
        $this->assertNotNull(Role::find($nobodys->id));
        $this->assertSame($maker->id, (int) $ofNobody->fresh()->user_id);
    }

    #[DataProvider('doors')]
    public function test_other_schedules_calendars_keep_their_copy_of_a_kept_event(string $door): void
    {
        Bus::fake([SyncEventToGoogleCalendar::class, SyncEventToMicrosoftCalendar::class, SyncEventToCalDAV::class]);
        $owner = $this->createOwner();
        $owner->forceFill(['google_token' => 'g', 'microsoft_token' => 'm'])->save();
        $venue = $this->createRole($owner, 'venue', [
            'sync_direction' => 'to', 'microsoft_sync_direction' => 'to', 'caldav_sync_direction' => 'to',
        ]);
        $performer = $this->performer();
        $kept = $this->eventOf($venue);
        $kept->roles()->attach($performer->id, ['is_accepted' => true]);
        DB::table('calendar_syncs')->insert([
            'user_id' => $owner->id, 'event_id' => $kept->id, 'role_id' => $venue->id, 'google_event_id' => 'copy-1',
        ]);

        // The performer's own event at the same venue goes, and takes its copies along: what makes
        // the silence about the kept one mean something.
        $gone = $this->eventOf($performer);
        $gone->roles()->attach($venue->id, ['is_accepted' => true]);

        $this->deleteThrough($door, $performer);

        foreach ([SyncEventToGoogleCalendar::class, SyncEventToMicrosoftCalendar::class, SyncEventToCalDAV::class] as $job) {
            $told = Bus::dispatchedSync($job)->map(fn ($sync) => (fn () => $this->event->id)->call($sync))->unique()->values()->all();
            $this->assertSame([$gone->id], $told, $job);
        }
        $this->assertSame(1, DB::table('calendar_syncs')->where('google_event_id', 'copy-1')->count());
        $this->assertStaysWithout($performer, $kept);
    }

    /** The roads that take a schedule away without DeleteSchedule. */
    public function test_a_takedown_and_a_deleted_account_leave_other_schedules_events(): void
    {
        $venue = $this->createRole($this->createOwner(), 'venue');
        $event = $this->eventOf($venue, ['tickets_enabled' => true]);
        $sale = $this->createSale($event, $venue, ['status' => 'paid'], $this->createTicket($event));

        $down = $this->performer();
        $event->roles()->attach($down->id, ['is_accepted' => true]);
        app(ScheduleDeletionService::class)->markDeleted($down);
        $this->assertNotNull(Event::find($event->id));

        $performer = $this->performer();
        $event->roles()->attach($performer->id, ['is_accepted' => true]);
        $owner = User::findOrFail($performer->user_id);
        $owner->forceFill(['password' => Hash::make('password')])->save();
        app()->forgetInstance('userRoles');
        $this->actingAs($owner->fresh())->delete(route('profile.destroy'), ['password' => 'password']);

        $this->assertNull(User::find($owner->id));
        $this->assertNull(Role::find($performer->id));
        $this->assertNotNull(Event::find($event->id));
        $this->assertSame('paid', Sale::findOrFail($sale->id)->status);
    }
}
