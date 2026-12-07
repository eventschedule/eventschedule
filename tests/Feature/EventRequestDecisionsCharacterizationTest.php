<?php

namespace Tests\Feature;

use App\Jobs\SendQueuedEmail;
use App\Mail\AppointmentBookedNotification;
use App\Mail\AppointmentDeclined;
use App\Mail\EventAccepted;
use App\Models\AppointmentType;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Accepting and declining a request on a schedule's Requests tab (EventListingController::accept(),
 * ::decline() and ::acceptAll()), pinned before the three become doors over shared Actions
 * (docs/REFACTOR_PLAN.md, lane 13): where each lands and what it says, the request counter they
 * reset, the audit row (one per event accepted or declined, by either door), the unowned venue a
 * booking-form request brings with it, a booking whose time has passed, and the refusals. The
 * mail and push rule is EventAcceptNotificationTest's and EventDeclineNotificationTest's, a
 * booking's own steps AppointmentApprovalTest's.
 */
class EventRequestDecisionsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    /** A curator with a request waiting from somebody else's event. */
    private function curatorWithRequest(): array
    {
        $curatorOwner = $this->createOwner();
        $curator = $this->createCurator($curatorOwner);
        $this->setCount($curator, 3);

        $event = $this->waitingOn($curator);

        return [$curatorOwner, $curator, $event];
    }

    private function waitingOn(Role $curator, array $attrs = []): Event
    {
        $submitter = $this->createOwner();
        $home = $this->createRole($submitter, 'talent');
        $event = $this->createEvent($home, $attrs);
        $event->roles()->attach($curator->id, ['is_accepted' => null]);

        return $event->fresh();
    }

    /** A booking on its own schedule, waiting for the owner's answer. */
    private function booking(Role $role, AppointmentType $type, string $startsAt): Event
    {
        $event = $this->createEvent($role, [
            'appointment_type_id' => $type->id,
            'starts_at' => $startsAt,
            'creator_role_id' => $role->id,
        ]);
        DB::table('event_role')->where('event_id', $event->id)->where('role_id', $role->id)->update(['is_accepted' => null]);

        return $event->fresh();
    }

    private function setCount(Role $role, int $count): void
    {
        DB::table('roles')->where('id', $role->id)->update(['last_notified_request_count' => $count]);
    }

    private function requestCount(Role $role): int
    {
        return (int) DB::table('roles')->where('id', $role->id)->value('last_notified_request_count');
    }

    private function pivot(Event $event, Role $role): mixed
    {
        return DB::table('event_role')->where('event_id', $event->id)->where('role_id', $role->id)->value('is_accepted');
    }

    private function decide(User $actor, string $route, Role $role, Event $event, array $data = [])
    {
        return $this->actingAs($actor)->post(route($route, [
            'subdomain' => $role->subdomain,
            'hash' => UrlUtils::encodeId($event->id),
        ]), $data);
    }

    public function test_accept_lists_the_event_resets_the_counter_writes_the_audit_row_and_lands_on_the_schedule(): void
    {
        [$owner, $curator, $event] = $this->curatorWithRequest();

        $this->decide($owner, 'event.accept', $curator, $event)
            ->assertRedirect('/'.$curator->subdomain.'/schedule')
            ->assertSessionHas('message', __('messages.request_accepted'))
            ->assertSessionMissing('error');

        $this->assertSame(1, (int) $this->pivot($event, $curator));
        $this->assertSame(0, $this->requestCount($curator));

        $audit = AuditLog::where('action', AuditService::EVENT_ACCEPT)->sole();
        $this->assertSame($owner->id, $audit->user_id);
        $this->assertSame('Event', $audit->model_type);
        $this->assertSame($event->id, $audit->model_id);
        $this->assertSame($curator->name, $audit->metadata);
    }

    public function test_decline_turns_it_down_resets_the_counter_writes_the_audit_row_and_lands_on_the_requests(): void
    {
        [$owner, $curator, $event] = $this->curatorWithRequest();

        $this->decide($owner, 'event.decline', $curator, $event)
            ->assertRedirect('/'.$curator->subdomain.'/requests')
            ->assertSessionHas('message', __('messages.request_declined'));

        $this->assertSame(0, (int) $this->pivot($event, $curator));
        $this->assertNotNull($this->pivot($event, $curator));
        $this->assertSame(0, $this->requestCount($curator));

        $audit = AuditLog::where('action', AuditService::EVENT_DECLINE)->sole();
        $this->assertSame($owner->id, $audit->user_id);
        $this->assertSame($event->id, $audit->model_id);
        $this->assertSame($curator->name, $audit->metadata);
    }

    public function test_where_each_decision_lands_for_each_redirect_to(): void
    {
        $cases = [
            ['event.accept', 'appointments', 'appointments'],
            ['event.accept', 'requests', 'requests'],
            ['event.accept', 'schedule', 'schedule'],
            ['event.accept', 'elsewhere', 'schedule'],
            ['event.decline', 'appointments', 'appointments'],
            ['event.decline', 'schedule', 'schedule'],
            ['event.decline', 'elsewhere', 'requests'],
            ['event.decline', '', 'requests'],
        ];

        foreach ($cases as [$route, $to, $lands]) {
            [$owner, $curator, $event] = $this->curatorWithRequest();

            $expected = match ($lands) {
                'appointments' => route('role.view_admin', ['subdomain' => $curator->subdomain, 'tab' => 'appointments', 'view' => 'bookings', 'filter' => 'pending']),
                'requests' => '/'.$curator->subdomain.'/requests',
                'schedule' => '/'.$curator->subdomain.'/schedule',
            };

            $this->decide($owner, $route, $curator, $event, ['redirect_to' => $to])
                ->assertRedirect($expected);
        }
    }

    public function test_a_member_who_may_not_edit_is_sent_back_and_nothing_changes(): void
    {
        [$owner, $curator, $event] = $this->curatorWithRequest();
        $viewer = $this->createOwner();
        $curator->users()->attach($viewer->id, ['level' => 'viewer']);

        foreach (['event.accept', 'event.decline'] as $route) {
            $this->from('/somewhere');
            $this->decide($viewer, $route, $curator, $event)
                ->assertRedirect('/somewhere')
                ->assertSessionHas('error', __('messages.not_authorized'));
        }

        $this->from('/somewhere');
        $this->actingAs($viewer)->post(route('event.accept_all', ['subdomain' => $curator->subdomain]))
            ->assertRedirect('/somewhere')
            ->assertSessionHas('error', __('messages.not_authorized'));

        $this->assertNull($this->pivot($event, $curator));
        $this->assertSame(3, $this->requestCount($curator));
        $this->assertSame(0, AuditLog::count());
    }

    public function test_an_event_not_on_the_schedule_is_404(): void
    {
        [$owner, $curator] = $this->curatorWithRequest();
        $stranger = $this->createEvent($this->createRole($this->createOwner(), 'talent'));

        $this->decide($owner, 'event.accept', $curator, $stranger)->assertNotFound();
        $this->decide($owner, 'event.decline', $curator, $stranger)->assertNotFound();
        $this->assertSame(3, $this->requestCount($curator));
    }

    public function test_accepting_takes_the_unowned_venue_that_came_with_and_no_other(): void
    {
        foreach (['event.accept', 'event.accept_all'] as $route) {
            [$owner, $curator, $event] = $this->curatorWithRequest();

            $unowned = $this->createRole($owner, 'venue');
            DB::table('roles')->where('id', $unowned->id)->update(['user_id' => null]);
            $owned = $this->createRole($this->createOwner(), 'venue');
            $declined = $this->createRole($owner, 'venue');
            DB::table('roles')->where('id', $declined->id)->update(['user_id' => null]);
            $event->roles()->attach($unowned->id, ['is_accepted' => null]);
            $event->roles()->attach($owned->id, ['is_accepted' => null]);
            $event->roles()->attach($declined->id, ['is_accepted' => false]);
            // A schedule nobody owns that is not a venue is no place, and stays waiting.
            $performer = $this->createRole($owner, 'talent');
            DB::table('roles')->where('id', $performer->id)->update(['user_id' => null]);
            $event->roles()->attach($performer->id, ['is_accepted' => null]);

            if ($route === 'event.accept') {
                $this->decide($owner, $route, $curator, $event);
            } else {
                $this->actingAs($owner)->post(route($route, ['subdomain' => $curator->subdomain]));
            }

            $this->assertSame(1, (int) $this->pivot($event, $unowned), $route);
            $this->assertNull($this->pivot($event, $owned), $route);
            $this->assertSame(0, (int) $this->pivot($event, $declined), $route);
            $this->assertNull($this->pivot($event, $performer), $route);
        }
    }

    public function test_declining_leaves_the_venue_that_came_with_waiting(): void
    {
        [$owner, $curator, $event] = $this->curatorWithRequest();
        $unowned = $this->createRole($owner, 'venue');
        DB::table('roles')->where('id', $unowned->id)->update(['user_id' => null]);
        $event->roles()->attach($unowned->id, ['is_accepted' => null]);

        $this->decide($owner, 'event.decline', $curator, $event);

        $this->assertNull($this->pivot($event, $unowned));
    }

    public function test_accept_all_accepts_every_request_skips_a_past_booking_says_both_and_audits_each_accepted_event(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['timezone' => 'America/New_York']);
        $this->setCount($role, 4);
        $type = $this->createAppointmentType($role, ['requires_approval' => true]);

        $first = $this->waitingOn($role);
        $second = $this->waitingOn($role);
        $past = $this->booking($role, $type, now()->subDays(2)->format('Y-m-d H:i:s'));
        $decided = $this->waitingOn($role);
        DB::table('event_role')->where('event_id', $decided->id)->where('role_id', $role->id)->update(['is_accepted' => false]);

        $this->actingAs($owner)->post(route('event.accept_all', ['subdomain' => $role->subdomain]))
            ->assertRedirect('/'.$role->subdomain.'/requests')
            ->assertSessionHas('message', __('messages.all_requests_accepted', ['count' => 2]))
            ->assertSessionHas('error', trans_choice('messages.appointments_skipped_past', 1, ['count' => 1]));

        $this->assertSame(1, (int) $this->pivot($first, $role));
        $this->assertSame(1, (int) $this->pivot($second, $role));
        $this->assertNull($this->pivot($past, $role));
        $this->assertSame(0, (int) $this->pivot($decided, $role));
        $this->assertSame(0, $this->requestCount($role));

        // One row per event accepted, as Accept writes it; none for the booking it skipped. Until
        // 2026-12 Accept all wrote none at all.
        $audits = AuditLog::where('action', AuditService::EVENT_ACCEPT)->orderBy('model_id')->get();
        $this->assertSame([$first->id, $second->id], $audits->pluck('model_id')->all());
        foreach ($audits as $audit) {
            $this->assertSame($owner->id, $audit->user_id);
            $this->assertSame('Event', $audit->model_type);
            $this->assertSame($role->name, $audit->metadata);
        }
        $this->assertSame(2, AuditLog::count());
    }

    public function test_accept_all_with_nothing_waiting_still_resets_the_counter(): void
    {
        $owner = $this->createOwner();
        $role = $this->createCurator($owner);
        $this->setCount($role, 2);

        $this->actingAs($owner)->post(route('event.accept_all', ['subdomain' => $role->subdomain]))
            ->assertRedirect('/'.$role->subdomain.'/requests')
            ->assertSessionHas('message', __('messages.all_requests_accepted', ['count' => 0]))
            ->assertSessionMissing('error');

        $this->assertSame(0, $this->requestCount($role));
    }

    public function test_accept_refuses_a_booking_whose_time_has_passed_and_changes_nothing(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['timezone' => 'America/New_York']);
        $this->setCount($role, 4);
        $type = $this->createAppointmentType($role, ['requires_approval' => true]);
        $past = $this->booking($role, $type, now()->subDays(2)->format('Y-m-d H:i:s'));

        $this->decide($owner, 'event.accept', $role, $past, ['redirect_to' => 'appointments'])
            ->assertRedirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'appointments', 'view' => 'bookings', 'filter' => 'pending']))
            ->assertSessionHas('error', __('messages.appointments_cannot_approve_past'))
            ->assertSessionMissing('message');

        $this->assertNull($this->pivot($past, $role));
        $this->assertSame(4, $this->requestCount($role));
        $this->assertSame(0, AuditLog::count());
    }

    /**
     * A sale the organizer deleted is gone from every list, and neither door confirms it: before
     * 2026-12 Accept asked for the booking's sale without leaving deleted ones out, as Accept all
     * did, and mailed the guest "You're booked!" for it. Deleting a live sale cancels it first
     * today, but an older install keeps deleted sales that were never cancelled.
     */
    public function test_neither_door_confirms_a_bookings_deleted_sale(): void
    {
        foreach (['event.accept', 'event.accept_all'] as $route) {
            $owner = $this->createOwner();
            $role = $this->createRole($owner, 'talent', ['timezone' => 'America/New_York']);
            $type = $this->createAppointmentType($role, ['requires_approval' => true]);
            $booking = $this->booking($role, $type, now()->addDays(2)->format('Y-m-d H:i:s'));
            $sale = $this->createSale($booking, $role, ['status' => 'unpaid', 'payment_method' => 'cash', 'is_deleted' => true]);

            if ($route === 'event.accept') {
                $this->decide($owner, $route, $role, $booking);
            } else {
                $this->actingAs($owner)->post(route($route, ['subdomain' => $role->subdomain]));
            }

            $this->assertSame(1, (int) $this->pivot($booking, $role), $route);
            $this->assertNull($sale->fresh()->confirmed_at, $route);
        }
    }

    public function test_accepting_a_booking_paid_by_cash_confirms_it_through_either_door(): void
    {
        foreach (['event.accept', 'event.accept_all'] as $route) {
            $owner = $this->createOwner();
            $role = $this->createRole($owner, 'talent', ['timezone' => 'America/New_York']);
            $type = $this->createAppointmentType($role, ['requires_approval' => true]);
            $booking = $this->booking($role, $type, now()->addDays(2)->format('Y-m-d H:i:s'));
            $sale = $this->createSale($booking, $role, ['status' => 'unpaid', 'payment_method' => 'cash']);
            $online = $this->createSale($booking, $role, ['status' => 'cancelled', 'payment_method' => 'stripe']);

            if ($route === 'event.accept') {
                $this->decide($owner, $route, $role, $booking);
            } else {
                $this->actingAs($owner)->post(route($route, ['subdomain' => $role->subdomain]));
            }

            $this->assertNotNull($sale->fresh()->confirmed_at, $route);
            $this->assertNull($online->fresh()->confirmed_at, $route);
        }
    }

    public function test_an_unpaid_online_booking_waits_for_its_payment(): void
    {
        foreach (['event.accept', 'event.accept_all'] as $route) {
            $owner = $this->createOwner();
            $role = $this->createRole($owner, 'talent', ['timezone' => 'America/New_York']);
            $type = $this->createAppointmentType($role, ['requires_approval' => true]);
            $booking = $this->booking($role, $type, now()->addDays(2)->format('Y-m-d H:i:s'));
            $unpaid = $this->createSale($booking, $role, ['status' => 'unpaid', 'payment_method' => 'stripe']);

            if ($route === 'event.accept') {
                $this->decide($owner, $route, $role, $booking);
            } else {
                $this->actingAs($owner)->post(route($route, ['subdomain' => $role->subdomain]));
            }

            $this->assertSame(1, (int) $this->pivot($booking, $role), $route);
            $this->assertNull($unpaid->fresh()->confirmed_at, $route);

            $paidOwner = $this->createOwner();
            $paidRole = $this->createRole($paidOwner, 'talent', ['timezone' => 'America/New_York']);
            $paidType = $this->createAppointmentType($paidRole, ['requires_approval' => true]);
            $paidBooking = $this->booking($paidRole, $paidType, now()->addDays(2)->format('Y-m-d H:i:s'));
            $paid = $this->createSale($paidBooking, $paidRole, ['status' => 'paid', 'payment_method' => 'stripe']);

            if ($route === 'event.accept') {
                $this->decide($paidOwner, $route, $paidRole, $paidBooking);
            } else {
                $this->actingAs($paidOwner)->post(route($route, ['subdomain' => $paidRole->subdomain]));
            }

            $this->assertNotNull($paid->fresh()->confirmed_at, $route);
        }
    }

    public function test_declining_a_paid_booking_cancels_its_sale_and_takes_it_off_the_figures(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['timezone' => 'America/New_York']);
        $type = $this->createAppointmentType($role, ['requires_approval' => true]);
        $booking = $this->booking($role, $type, now()->addDays(2)->format('Y-m-d H:i:s'));
        $sale = $this->createSale($booking, $role, ['status' => 'paid', 'payment_method' => 'stripe', 'payment_amount' => 40]);
        DB::table('analytics_events_daily')->where('event_id', $booking->id)->delete();
        DB::table('analytics_events_daily')->insert([
            'event_id' => $booking->id, 'date' => $sale->created_at->toDateString(), 'sales_count' => 2, 'revenue' => 100,
        ]);
        $expired = $this->createSale($booking, $role, ['status' => 'expired', 'payment_method' => 'stripe']);

        $this->decide($owner, 'event.decline', $role, $booking);

        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertSame('expired', $expired->fresh()->status);
        $row = DB::table('analytics_events_daily')->where('event_id', $booking->id)->sole();
        $this->assertEqualsWithDelta(60, (float) $row->revenue, 0.001);
        $this->assertSame(1, (int) $row->sales_count);
        $this->assertSame(0, (int) $this->pivot($booking, $role));
    }

    /** The mail queued so far, unwrapped past SendQueuedEmail's protected properties. */
    private function queuedMail(): Collection
    {
        return collect(Queue::pushedJobs()[SendQueuedEmail::class] ?? [])
            ->map(fn ($pushed) => (function () {
                return ['mailable' => $this->mailable, 'recipient' => $this->recipient];
            })->call($pushed['job']));
    }

    public function test_declining_a_booking_tells_the_guest_and_asks_the_owner_to_refund_only_money_taken(): void
    {
        // Past the transport gate, so appointment mail is queued (Queue::fake() keeps it there).
        config(['app.hosted' => false, 'mail.default' => 'smtp']);

        foreach ([['paid', 40, true], ['paid', 0, false], ['unpaid', 0, false]] as [$status, $amount, $refund]) {
            Queue::fake();
            $owner = User::factory()->create(['email' => 'owner'.uniqid().'@gmail.com', 'email_verified_at' => now()]);
            $role = $this->createRole($owner, 'talent', ['timezone' => 'America/New_York']);
            // The owner asks to hear about sales, which a refund reminder is told by.
            $role->users()->updateExistingPivot($owner->id, ['notification_settings' => json_encode(['new_sale' => true])]);
            $type = $this->createAppointmentType($role, ['requires_approval' => true]);
            $booking = $this->booking($role, $type, now()->addDays(2)->format('Y-m-d H:i:s'));
            $this->createSale($booking, $role, [
                'status' => $status, 'payment_method' => 'cash', 'payment_amount' => $amount, 'email' => 'jane@gmail.com',
            ]);

            $this->decide($owner, 'event.decline', $role, $booking);

            $mail = $this->queuedMail();
            $label = "{$status} {$amount}";
            $this->assertSame(['jane@gmail.com'], $mail->filter(fn ($m) => $m['mailable'] instanceof AppointmentDeclined)->pluck('recipient')->values()->all(), $label);

            $owners = $mail->filter(fn ($m) => $m['mailable'] instanceof AppointmentBookedNotification);
            if ($refund) {
                $this->assertContains($owner->email, $owners->pluck('recipient')->all(), $label);
                $notice = $owners->firstWhere('recipient', $owner->email)['mailable'];
                $this->assertSame(['cancelled', true], (fn () => [$this->kind, $this->wasPaid])->call($notice), $label);
            } else {
                $this->assertCount(0, $owners, $label);
            }
        }
    }

    /**
     * A sale the organizer deleted is gone from every list, and Decline leaves it alone, as both
     * Accept doors do: it is not cancelled, not taken off the figures again, and nobody is mailed
     * about it. Until 2026-12 Decline asked for the booking's sale without leaving deleted ones
     * out, so the guest of a sale the organizer had removed was mailed "declined" and the owner
     * asked to refund it. Deleting a live sale cancels it first today, which Decline already
     * skips; a deleted `amount_mismatch` sale keeps its status, and an older install keeps
     * deleted sales that were never cancelled.
     */
    public function test_declining_leaves_a_bookings_deleted_sale_alone_and_mails_nobody_about_it(): void
    {
        config(['app.hosted' => false, 'mail.default' => 'smtp']);

        foreach ([['unpaid', 0], ['paid', 40], ['amount_mismatch', 25]] as [$status, $amount]) {
            Queue::fake();
            $owner = User::factory()->create(['email' => 'owner'.uniqid().'@gmail.com', 'email_verified_at' => now()]);
            $role = $this->createRole($owner, 'talent', ['timezone' => 'America/New_York']);
            $role->users()->updateExistingPivot($owner->id, ['notification_settings' => json_encode(['new_sale' => true])]);
            $type = $this->createAppointmentType($role, ['requires_approval' => true]);
            $booking = $this->booking($role, $type, now()->addDays(2)->format('Y-m-d H:i:s'));
            $sale = $this->createSale($booking, $role, [
                'status' => $status, 'payment_method' => 'cash', 'payment_amount' => $amount,
                'email' => 'jane@gmail.com', 'is_deleted' => true,
            ]);
            DB::table('analytics_events_daily')->where('event_id', $booking->id)->delete();
            DB::table('analytics_events_daily')->insert([
                'event_id' => $booking->id, 'date' => $sale->created_at->toDateString(), 'sales_count' => 2, 'revenue' => 100,
            ]);

            $this->decide($owner, 'event.decline', $role, $booking)
                ->assertSessionHas('message', __('messages.request_declined'));

            $this->assertSame(0, (int) $this->pivot($booking, $role), $status);
            $this->assertSame($status, $sale->fresh()->status, $status);
            $row = DB::table('analytics_events_daily')->where('event_id', $booking->id)->sole();
            $this->assertEqualsWithDelta(100, (float) $row->revenue, 0.001, $status);
            $this->assertSame(2, (int) $row->sales_count, $status);
            $mail = $this->queuedMail();
            $this->assertCount(0, $mail->filter(fn ($m) => $m['mailable'] instanceof AppointmentDeclined), $status);
            $this->assertCount(0, $mail->filter(fn ($m) => $m['mailable'] instanceof AppointmentBookedNotification), $status);
        }
    }

    public function test_declining_cancels_the_live_sale_beside_a_deleted_one(): void
    {
        config(['app.hosted' => false, 'mail.default' => 'smtp']);

        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['timezone' => 'America/New_York']);
        $type = $this->createAppointmentType($role, ['requires_approval' => true]);
        $booking = $this->booking($role, $type, now()->addDays(2)->format('Y-m-d H:i:s'));
        // The deleted one is the older row; the live one is the booking's sale.
        $deleted = $this->createSale($booking, $role, ['status' => 'unpaid', 'payment_method' => 'cash', 'email' => 'old@gmail.com', 'is_deleted' => true]);
        $live = $this->createSale($booking, $role, ['status' => 'unpaid', 'payment_method' => 'cash', 'email' => 'jane@gmail.com']);

        $this->decide($owner, 'event.decline', $role, $booking);

        $this->assertSame('unpaid', $deleted->fresh()->status);
        $this->assertSame('cancelled', $live->fresh()->status);
        $this->assertSame(['jane@gmail.com'], $this->queuedMail()->filter(fn ($m) => $m['mailable'] instanceof AppointmentDeclined)->pluck('recipient')->values()->all());
    }

    public function test_a_maker_with_no_address_is_not_mailed(): void
    {
        [$owner, $curator, $event] = $this->curatorWithRequest();
        DB::table('users')->where('id', $event->user_id)->update(['email' => '']);

        $this->decide($owner, 'event.accept', $curator, $event);

        $this->assertCount(0, $this->queuedMail()->filter(fn ($m) => $m['mailable'] instanceof EventAccepted));
        $this->assertSame(1, (int) $this->pivot($event, $curator));
    }
}
