<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Appointments\AppointmentService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The Bookings list belongs to the schedule, so it says things to the schedule: what state each
 * booking is in, never what the guest has to do next.
 */
class OrganizerBookingsPageTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    private function book(string $email, array $type = []): Sale
    {
        if (! isset($this->role)) {
            $this->owner = $this->createOwner();
            $this->role = $this->createRole($this->owner, 'talent', ['name' => 'Dr. Who', 'timezone' => 'America/New_York']);
        }

        $type = $this->createAppointmentType($this->role, $type + [
            'weekly_windows' => array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['start' => '09:00', 'end' => '17:00']]),
        ]);
        // A day each, so one booking never takes the other's slot.
        $from = Carbon::now('America/New_York')->addDays(1 + Sale::count())->format('Y-m-d');
        $slots = app(AppointmentService::class)->availableSlots($type, $from, 1);

        $this->postJson(route('appointments.book.store', ['subdomain' => $this->role->subdomain, 'typeSlug' => $type->slug]), [
            'name' => 'Guest', 'email' => $email,
            'slot' => $slots['days'][array_key_first($slots['days'])][0]['utc'],
            'guest_timezone' => 'America/New_York',
        ])->assertOk();

        return Sale::where('email', $email)->firstOrFail();
    }

    private function bookings(string $filter): string
    {
        $tab = route('role.view_admin', ['subdomain' => $this->role->subdomain, 'tab' => 'appointments']);

        return $this->actingAs($this->owner)->get($tab.'?view=bookings&filter='.$filter)->assertOk()->getContent();
    }

    public function test_a_status_says_what_the_booking_is_and_not_what_the_guest_must_do(): void
    {
        $unpaid = $this->book('unpaid@gmail.com');
        Event::whereKey($unpaid->event_id)->update(['payment_method' => 'stripe']);
        Sale::whereKey($unpaid->id)->update(['status' => 'unpaid', 'payment_method' => 'stripe']);
        $this->book('pending@gmail.com', ['requires_approval' => true]);
        $off = $this->book('off@gmail.com');
        Event::whereKey($off->event_id)->update(['is_cancelled' => true]);
        Sale::whereKey($off->id)->update(['status' => 'cancelled']);

        $upcoming = $this->bookings('upcoming');
        $this->assertStringContainsString('<span class="event-status is-warn">Unpaid</span>', $upcoming);
        $this->assertStringNotContainsString(__('messages.appointments_awaiting_payment'), $upcoming);
        // One type a row, and the links that matter may take a second line rather than leave the card.
        $this->assertStringContainsString('<th scope="col" role="columnheader">Type</th>', $upcoming);
        $this->assertStringContainsString('class="page-table is-snug"', $upcoming);
        // A field with no class of its own stays white in the dark.
        $this->assertMatchesRegularExpression('/<input[^>]*dark:bg-gray-900[^>]*id="booking-search"/', $upcoming);

        $pending = $this->bookings('pending');
        $this->assertStringContainsString('<span class="event-status is-warn">Pending</span>', $pending);
        $this->assertStringNotContainsString(__('messages.appointments_request_sent'), $pending);

        $cancelled = $this->bookings('cancelled');
        $this->assertStringContainsString('<span class="event-status ">Cancelled</span>', $cancelled);
        $this->assertStringNotContainsString(__('messages.appointments_cancelled'), $cancelled);
    }

    public function test_the_owner_is_not_told_their_own_appointment_is_off_or_to_contact_themselves(): void
    {
        $sale = $this->book('guest@gmail.com');
        $on = ['subdomain' => $this->role->subdomain, 'saleHash' => UrlUtils::encodeId($sale->id)];

        $this->actingAs($this->owner)->post(route('appointments.booking_cancel', $on))
            ->assertSessionHas('message', 'The appointment has been cancelled.');

        $this->actingAs($this->owner)->get(route('appointments.booking_reschedule', $on))
            ->assertSessionHas('error', 'This appointment can no longer be moved.');
    }
}
