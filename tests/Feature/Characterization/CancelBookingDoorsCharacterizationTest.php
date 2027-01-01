<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendQueuedEmail;
use App\Mail\AppointmentBookedNotification;
use App\Mail\AppointmentCancelled;
use App\Mail\AppointmentDeclined;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The doors that cancel an appointment booking (App\Actions\Appointments\CancelBooking): the guest on
 * its manage page, the owner in the Bookings list, on the event (cancel and delete) and on the Requests
 * tab (Decline). Each is held to the rows it leaves, whom it mails and what it says.
 *
 * Until 2026-12-29 only the guest's page took the sale's lock. The owner's three wrote over the sale as
 * they had read it, so a payment that arrived in between was lost with nobody told to give it back, and
 * a second cancel took the takings off twice and mailed everybody again.
 */
class CancelBookingDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const OWNER_DOORS = ['the bookings list', 'the event cancelled', 'the event deleted', 'the request declined'];

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Queue::fake();
        // Past the transport gate, so appointment mail is queued (Queue::fake() keeps it there).
        config(['mail.default' => 'smtp', 'app.hosted' => false]);
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'talent');
        // The owner asks to hear about sales, which a refund reminder is told by.
        $this->role->users()->updateExistingPivot($this->owner->id, ['notification_settings' => json_encode(['new_sale' => true])]);
    }

    /** @return array<string, array{0: string}> */
    public static function ownerDoors(): array
    {
        return collect(self::OWNER_DOORS)->mapWithKeys(fn ($door) => [$door => [$door]])->all();
    }

    /** @return array<string, array{0: string}> */
    public static function everyDoor(): array
    {
        return self::ownerDoors() + ['the guest' => ['the guest']];
    }

    /** @return array{0: Event, 1: Sale} */
    private function booking(array $sale = [], array $event = []): array
    {
        $type = $this->createAppointmentType($this->role);
        $booked = $this->createEvent($this->role, $event + ['creator_role_id' => $this->role->id, 'appointment_type_id' => $type->id, 'starts_at' => now()->addWeek()->format('Y-m-d H:i:s')]);
        $row = $this->createSale($booked, $this->role, $sale + ['status' => 'paid', 'payment_method' => 'cash', 'payment_amount' => 40, 'email' => 'guest@bookings.test']);
        DB::table('analytics_events_daily')->insert(['event_id' => $booked->id, 'date' => $row->created_at->toDateString(), 'sales_count' => 3, 'revenue' => 100]);

        return [$booked, $row];
    }

    private function cancel(string $door, Event $event, Sale $sale)
    {
        $on = ['subdomain' => $this->role->subdomain];
        $hash = UrlUtils::encodeId($event->id);

        return match ($door) {
            'the guest' => $this->post(route('appointments.manage_cancel', ['event_id' => $hash, 'secret' => $sale->secret])),
            'the bookings list' => $this->actingAs($this->owner)->post(route('appointments.booking_cancel', $on + ['saleHash' => UrlUtils::encodeId($sale->id)])),
            'the event cancelled' => $this->actingAs($this->owner)->post(route('event.cancel', $on + ['hash' => $hash])),
            'the event deleted' => $this->actingAs($this->owner)->delete(route('event.delete', $on + ['hash' => $hash])),
            'the request declined' => $this->actingAs($this->owner)->post(route('event.decline', $on + ['hash' => $hash])),
        };
    }

    /** @return array{0: int, 1: float} */
    private function takings(Event $event): array
    {
        $row = DB::table('analytics_events_daily')->where('event_id', $event->id)->sole();

        return [(int) $row->sales_count, (float) $row->revenue];
    }

    /** @return list<string> what is queued, each as who gets it and which mail; the owner's says whether to refund */
    private function mails(): array
    {
        $said = [];
        Queue::assertPushed(SendQueuedEmail::class, function (SendQueuedEmail $job) use (&$said) {
            [$mail, $to] = (fn () => [$this->mailable, $this->recipient])->call($job);
            $said[] = match (true) {
                $mail instanceof AppointmentBookedNotification => 'owner:'.(fn () => $this->kind.($this->wasPaid ? ':refund' : ''))->call($mail),
                $mail instanceof AppointmentCancelled => 'guest:cancelled:'.$to,
                $mail instanceof AppointmentDeclined => 'guest:declined:'.$to,
                default => $mail::class,
            };

            return true;
        });
        sort($said);

        return $said;
    }

    private function noMails(): void
    {
        Queue::assertNotPushed(SendQueuedEmail::class);
    }

    /** Changes the sale the way another request would, right after this one has first read it. */
    private function meanwhile(Sale $sale, array $change): \Closure
    {
        $done = false;
        DB::listen(function ($query) use (&$done, $sale, $change) {
            if (! $done && str_starts_with($query->sql, 'select * from `sales` where') && ! str_contains($query->sql, 'for update')) {
                $done = true;
                DB::table('sales')->where('id', $sale->id)->update($change);
            }
        });

        return function () use (&$done) {
            $this->assertTrue($done, 'The sale was never read, so nothing raced.');
        };
    }

    private function guestMail(string $door): string
    {
        return $door === 'the request declined' ? 'guest:declined:guest@bookings.test' : 'guest:cancelled:guest@bookings.test';
    }

    #[DataProvider('ownerDoors')]
    public function test_a_paid_booking_the_owner_cancels(string $door): void
    {
        [$event, $sale] = $this->booking();

        $this->cancel($door, $event, $sale)->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertTrue((bool) $event->fresh()->is_cancelled);
        $this->assertSame([2, 60.0], $this->takings($event));
        $this->assertSame([$this->guestMail($door), 'owner:cancelled:refund'], $this->mails());
    }

    #[DataProvider('ownerDoors')]
    public function test_an_unpaid_booking_the_owner_cancels(string $door): void
    {
        [$event, $sale] = $this->booking(['status' => 'unpaid']);

        $this->cancel($door, $event, $sale)->assertRedirect()->assertSessionMissing('error');

        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertTrue((bool) $event->fresh()->is_cancelled);
        $this->assertSame([3, 100.0], $this->takings($event));
        $this->assertSame([$this->guestMail($door)], $this->mails());
    }

    /** Money that arrived and did not match the price: it was never counted, and it has to go back. */
    #[DataProvider('ownerDoors')]
    public function test_a_booking_whose_payment_is_under_review_is_asked_back(string $door): void
    {
        [$event, $sale] = $this->booking(['status' => 'amount_mismatch', 'transaction_reference' => 'pi_short']);

        $this->cancel($door, $event, $sale)->assertRedirect()->assertSessionMissing('error');

        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertSame([3, 100.0], $this->takings($event), 'a payment under review is not in the figures');
        $this->assertSame([$this->guestMail($door), 'owner:cancelled:refund'], $this->mails());
    }

    /** An event can be cancelled or deleted after it was held: its guest was there. */
    #[TestWith(['the event cancelled'])]
    #[TestWith(['the event deleted'])]
    public function test_the_guest_of_a_booking_that_is_over_is_not_mailed(string $door): void
    {
        [$event, $sale] = $this->booking([], ['starts_at' => now()->subDays(3)->format('Y-m-d H:i:s'), 'duration' => 1]);

        $this->cancel($door, $event, $sale)->assertRedirect()->assertSessionMissing('error');

        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertSame([2, 60.0], $this->takings($event));
        $this->assertSame(['owner:cancelled:refund'], $this->mails(), 'the owner is still told of the money');

        // One that is under way is not over.
        [$now, $theirs] = $this->booking([], ['starts_at' => now()->subMinutes(20)->format('Y-m-d H:i:s'), 'duration' => 1]);
        $this->cancel($door, $now, $theirs)->assertRedirect();
        $this->assertContains($this->guestMail($door), $this->mails());
    }

    /** The guest asked, and Decline is the answer, however late it comes. */
    public function test_a_request_whose_time_has_passed_is_still_answered(): void
    {
        [$event, $sale] = $this->booking(['status' => 'unpaid'], ['starts_at' => now()->subDays(3)->format('Y-m-d H:i:s')]);

        $this->cancel('the request declined', $event, $sale)->assertRedirect();

        $this->assertSame([$this->guestMail('the request declined')], $this->mails());
    }

    #[DataProvider('ownerDoors')]
    public function test_a_free_booking_leaves_the_count_and_asks_for_no_refund(string $door): void
    {
        [$event, $sale] = $this->booking(['payment_amount' => 0]);

        $this->cancel($door, $event, $sale)->assertRedirect();

        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertSame([2, 100.0], $this->takings($event));
        $this->assertSame([$this->guestMail($door)], $this->mails());
    }

    public function test_a_booking_its_guest_cancels(): void
    {
        [$event, $sale] = $this->booking();

        $this->cancel('the guest', $event, $sale)
            ->assertRedirect(route('appointments.manage', ['event_id' => UrlUtils::encodeId($event->id), 'secret' => $sale->secret]))
            ->assertSessionHas('message', __('messages.appointments_cancelled_message'));

        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertTrue((bool) $event->fresh()->is_cancelled);
        $this->assertSame([2, 60.0], $this->takings($event));
        $this->assertSame(['owner:cancelled:refund'], $this->mails());

        // Again, from another tab: the page as it is, and nothing more.
        $this->cancel('the guest', $event, $sale)->assertRedirect()->assertSessionMissing('message');
        $this->assertSame([2, 60.0], $this->takings($event));
        $this->assertCount(1, $this->mails());
    }

    public function test_a_free_booking_its_guest_cancels(): void
    {
        [$event, $sale] = $this->booking(['payment_amount' => 0]);

        $this->cancel('the guest', $event, $sale)->assertSessionHas('message', __('messages.appointments_cancelled_message'));

        $this->assertSame(['cancelled', [2, 100.0], ['owner:cancelled']], [$sale->fresh()->status, $this->takings($event), $this->mails()]);
    }

    #[DataProvider('everyDoor')]
    public function test_a_payment_that_arrives_meanwhile_is_asked_back(string $door): void
    {
        [$event, $sale] = $this->booking(['status' => 'unpaid']);
        $raced = $this->meanwhile($sale, ['status' => 'paid', 'transaction_reference' => 'pi_late']);

        $this->cancel($door, $event, $sale)->assertRedirect();

        $raced();
        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertSame([2, 60.0], $this->takings($event), 'the payment that was counted comes off the figures');
        $this->assertContains('owner:cancelled:refund', $this->mails(), 'the owner is told to give it back');
    }

    #[DataProvider('everyDoor')]
    public function test_a_booking_cancelled_meanwhile_is_cancelled_once(string $door): void
    {
        [$event, $sale] = $this->booking();
        $raced = $this->meanwhile($sale, ['status' => 'cancelled']);

        $this->cancel($door, $event, $sale)->assertRedirect()->assertSessionMissing('error');

        $raced();
        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertSame([3, 100.0], $this->takings($event), 'the other cancel took it off the figures');
        $this->noMails();
    }

    /** Deleting a live sale cancels it first today, but an older install keeps deleted sales that were never cancelled. */
    public function test_the_guest_of_a_deleted_booking_is_not_mailed(): void
    {
        foreach (['the event cancelled', 'the event deleted', 'the request declined'] as $door) {
            [$event, $sale] = $this->booking(['is_deleted' => true, 'status' => 'unpaid']);

            $this->cancel($door, $event, $sale)->assertRedirect();

            $this->noMails();
            $this->assertSame([3, 100.0], $this->takings($event), $door);
            // Its time is free again: a booking with no sale is cancelled on the event itself.
            $this->assertSame($door !== 'the request declined', (bool) $event->fresh()->is_cancelled, $door);
        }
    }

    public function test_the_bookings_list_answers(): void
    {
        $list = route('role.view_admin', ['subdomain' => $this->role->subdomain, 'tab' => 'appointments']).'?view=bookings';

        [$event, $sale] = $this->booking();
        $this->cancel('the bookings list', $event, $sale)->assertRedirect($list)->assertSessionHas('message', __('messages.appointments_cancelled_by_schedule'));

        // One already over, and one already cancelled.
        [$past, $gone] = $this->booking([], ['starts_at' => now()->subDays(3)->format('Y-m-d H:i:s')]);
        $this->cancel('the bookings list', $past, $gone)->assertRedirect($list)->assertSessionHas('error', __('messages.appointments_cannot_cancel_past'));
        $this->assertSame('paid', $gone->fresh()->status);
        $this->cancel('the bookings list', $event, $sale)->assertRedirect($list)->assertSessionHas('message', __('messages.appointments_cancelled_by_schedule'));
        $this->assertCount(2, $this->mails(), 'the first cancel alone');
    }
}
