<?php

namespace Tests\Feature\Characterization;

use App\Exceptions\BusinessException;
use App\Exceptions\SlotUnavailableException;
use App\Jobs\SyncEventToGoogleCalendar;
use App\Models\AppointmentType;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Appointments\AppointmentService;
use Carbon\Carbon;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * AppointmentService::reschedule(), held before it is cut into steps (lane 14k): what
 * AppointmentRescheduleTest, which holds most of it, leaves open. The locks and their order, each
 * state of a booking that no longer stands, the slot a guest and an owner may have, and the calendar
 * told once the move is written.
 */
class AppointmentMoveCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $host;

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        // A Wednesday, ten in the morning in New York.
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));

        // Made before the owner, so the two are locked in an order neither list would have them in by chance.
        $this->host = $this->createOwner();
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'talent', ['name' => 'Dr. Who']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function service(): AppointmentService
    {
        return app(AppointmentService::class);
    }

    /** A booking at 9 on Thursday morning (14:00 UTC), half an hour long, any day from 9 to 5. */
    private function booking(array $type = [], string $slot = '2026-12-03T14:00:00Z'): Sale
    {
        $type = $this->createAppointmentType($this->role, $type + [
            'weekly_windows' => array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['start' => '09:00', 'end' => '17:00']]),
            'min_notice_hours' => 0,
        ]);

        return $this->service()->book($type, $this->role, ['name' => 'Jane Guest', 'email' => 'jane@gmail.com', 'slot' => $slot, 'guest_timezone' => 'America/New_York'])->fresh();
    }

    private function assertRefused(string $why, string $message, string $class, callable $move): void
    {
        try {
            $move();
            $this->fail('moved: '.$why);
        } catch (BusinessException $e) {
            $this->assertSame([$message, $class], [$e->getMessage(), get_class($e)], $why);
        }
    }

    public function test_what_is_no_booking_is_refused_before_anything_is_locked(): void
    {
        $taken = __('messages.appointments_slot_taken');
        $sale = $this->booking();
        $this->assertRefused('no time', $taken, BusinessException::class, fn () => $this->service()->reschedule($sale, 'tomorrow, perhaps'));

        $gone = $sale->fresh()->setRelation('event', null);
        $this->assertRefused('no event', $taken, BusinessException::class, fn () => $this->service()->reschedule($gone, '2026-12-03T16:00:00Z'));
        $noType = $sale->fresh();
        $noType->event->setRelation('appointmentType', null);
        $this->assertRefused('no type', $taken, BusinessException::class, fn () => $this->service()->reschedule($noType, '2026-12-03T16:00:00Z'));
        $noSchedule = $sale->fresh();
        $noSchedule->event->setRelation('creatorRole', null);
        $this->assertRefused('no schedule', $taken, BusinessException::class, fn () => $this->service()->reschedule($noSchedule, '2026-12-03T16:00:00Z'));
    }

    public function test_a_booking_that_no_longer_stands_is_not_moved(): void
    {
        $said = __('messages.appointments_reschedule_unavailable', ['schedule' => 'Dr. Who']);

        foreach ([['is_deleted' => true], ['status' => 'cancelled'], ['status' => 'refunded'], ['status' => 'expired']] as $i => $values) {
            $sale = $this->booking(slot: '2026-12-0'.(3 + $i).'T14:00:00Z');
            // Written by somebody else since the page was opened: the sale in hand does not know.
            DB::table('sales')->where('id', $sale->id)->update($values);
            $this->assertRefused(json_encode($values), $said, BusinessException::class, fn () => $this->service()->reschedule($sale, '2026-12-09T16:00:00Z'));
            $this->assertSame('14:00:00', substr(Event::find($sale->event_id)->starts_at, 11));
        }
    }

    public function test_a_time_the_page_did_not_show_is_refused(): void
    {
        $sale = $this->booking();

        foreach (['not a time', '2026-12-03T14:30:00Z'] as $from) {
            $this->assertRefused($from, __('messages.appointments_slot_taken'), SlotUnavailableException::class,
                fn () => $this->service()->reschedule($sale->fresh(), '2026-12-03T16:00:00Z', 'guest', $from));
            // Unless it is there already: the first of two presses got through.
            $this->assertSame('2026-12-03 14:00:00', $this->service()->reschedule($sale->fresh(), '2026-12-03T14:00:00Z', 'guest', $from));
        }
        $this->assertSame('2026-12-03 14:00:00', $this->service()->reschedule($sale->fresh(), '2026-12-03T16:00:00Z', 'guest', '2026-12-03T14:00:00Z'));
        $this->assertSame('2026-12-03 16:00:00', Event::find($sale->event_id)->starts_at);
    }

    /** Its own time and the pause after it do not stand in a booking's way, and an owner needs no notice. */
    public function test_the_slots_a_guest_and_an_owner_may_have(): void
    {
        $sale = $this->booking(['buffer_after_minutes' => 60]);
        $this->assertSame('2026-12-03 14:00:00', $this->service()->reschedule($sale, '2026-12-03T14:30:00Z'));

        $soon = $this->booking(['min_notice_hours' => 0], '2026-12-06T14:00:00Z');
        AppointmentType::whereKey($soon->event->appointment_type_id)->update(['min_notice_hours' => 48]);
        $move = fn (bool $owner) => $this->service()->reschedule($soon->fresh(), '2026-12-04T14:00:00Z', $owner ? 'owner' : 'guest', null, null, $owner);
        $this->assertRefused('too little notice', __('messages.appointments_slot_taken'), SlotUnavailableException::class, fn () => $move(false));
        $this->assertSame('2026-12-06 14:00:00', $move(true));
    }

    /** People first, in order of their ids, then the schedule, then the sale. */
    public function test_the_locks_and_their_order(): void
    {
        $sale = $this->booking();
        $lock = function () use ($sale): array {
            $locked = [];
            $listening = true;
            DB::listen(function ($query) use (&$locked, &$listening) {
                if ($listening && preg_match('/from `(\w+)` .*for update$/', $query->sql, $m)) {
                    $locked[] = [$m[1], (int) $query->bindings[0]];
                }
            });
            Event::whereKey($sale->event_id)->update(['rescheduled_at' => null]);
            $at = Event::find($sale->event_id)->starts_at;
            $this->service()->reschedule($sale->fresh(), $at === '2026-12-03 14:00:00' ? '2026-12-03T16:00:00Z' : '2026-12-03T14:00:00Z');
            $listening = false;

            return $locked;
        };
        $rest = [['roles', $this->role->id], ['sales', $sale->id]];

        $this->assertSame([['users', $this->owner->id], ...$rest], $lock());

        Event::whereKey($sale->event_id)->update(['appointment_host_user_id' => $this->host->id]);
        $this->assertSame([['users', $this->host->id], ['users', $this->owner->id], ...$rest], $lock());

        Event::whereKey($sale->event_id)->update(['appointment_host_user_id' => $this->owner->id]);
        $this->assertSame([['users', $this->owner->id], ...$rest], $lock());

        $last = $this->createOwner();
        Event::whereKey($sale->event_id)->update(['appointment_host_user_id' => $last->id]);
        $this->assertSame([['users', $this->owner->id], ['users', $last->id], ...$rest], $lock());
    }

    public function test_what_a_move_writes_beside_the_time(): void
    {
        $sale = $this->booking(['requires_approval' => true]);
        $event = $sale->event;
        $event->roles()->updateExistingPivot($this->role->id, ['is_accepted' => true, 'request_notified_at' => now()]);
        Sale::whereKey($sale->id)->update(['reminder_sent_at' => now(), 'confirmed_at' => now()]);

        $this->service()->reschedule($sale, '2026-12-03T16:00:00Z');

        // The objects in the caller's hands know where the booking is now.
        $this->assertSame(['2026-12-03 16:00:00', '2026-12-03'], [$event->starts_at, $sale->event_date]);
        $pivot = DB::table('event_role')->where('event_id', $event->id)->where('role_id', $this->role->id)->first();
        $this->assertSame([null, null], [$pivot->is_accepted, $pivot->request_notified_at]);
        $row = DB::table('sales')->find($sale->id);
        $this->assertSame([null, null], [$row->reminder_sent_at, $row->confirmed_at]);
    }

    public function test_the_calendars_are_told_once_it_is_written(): void
    {
        $sale = $this->booking();
        $this->role->forceFill(['sync_direction' => 'both'])->saveQuietly();
        $this->owner->forceFill(['google_token' => '{"access_token":"x"}'])->save();
        Bus::fake();

        $this->service()->reschedule($sale, '2026-12-03T16:00:00Z');

        Bus::assertDispatchedSync(SyncEventToGoogleCalendar::class, fn ($job) => (fn () => [$this->event->starts_at, $this->action])->call($job) === ['2026-12-03 16:00:00', 'update']);
    }

    public function test_a_calendar_that_fails_is_reported_and_the_move_stands(): void
    {
        $sale = $this->booking();
        $this->role->forceFill(['sync_direction' => 'both'])->saveQuietly();
        $this->owner->forceFill(['google_token' => '{"access_token":"x"}'])->save();
        Exceptions::fake();
        $this->mock(Dispatcher::class, function ($mock) {
            $mock->shouldReceive('dispatchSync')->once()->andThrow(new \Error('Google is down'));
            $mock->shouldReceive('dispatch');
        });

        $this->assertSame('2026-12-03 14:00:00', $this->service()->reschedule($sale, '2026-12-03T16:00:00Z'));

        $this->assertSame('2026-12-03 16:00:00', Event::find($sale->event_id)->starts_at);
        Exceptions::assertReported(fn (\Error $e) => $e->getMessage() === 'Google is down');
    }
}
