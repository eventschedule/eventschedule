<?php

namespace Tests\Feature\Actions;

use App\Actions\Events\SubmitBookingRequest;
use App\Actions\Events\SubmitBookingRequestInput;
use App\Models\Event;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * SubmitBookingRequest on its own, without the door: what it files from an input, and that filing
 * one asks the same queries however many requests the schedule already holds. The door's
 * validation, sign-in and answer are held by BookingRequestFormTest, BookingRequestProtectionTest
 * and BookingRequestSubmitCharacterizationTest.
 */
class SubmitBookingRequestTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Mail::fake();
    }

    private function schedule(): Role
    {
        return $this->createRole($this->createOwner(), 'curator', [
            'accept_requests' => true,
            'require_account' => false,
            'require_approval' => true,
            'event_request_form' => 'booking',
            'timezone' => 'Europe/Berlin',
        ]);
    }

    private function input(Role $role, string $name = 'Late Night Set'): SubmitBookingRequestInput
    {
        return new SubmitBookingRequestInput(
            role: $role,
            submitter: null,
            eventName: $name,
            date: '2030-05-10',
            startTime: '20:00',
            endTime: '01:30',
            description: 'An evening set.',
            wantsOnline: false,
            eventUrl: null,
            venueName: null,
            venueNameEn: null,
            venueAddress1: null,
            venueCity: null,
            venueState: null,
            venuePostalCode: null,
            venueCountryCode: null,
            contactName: 'Sam Guest',
            contactEmail: 'sam.guest@gmail.com',
            contactPhone: null,
            requestFields: [],
            customFieldValues: [],
        );
    }

    public function test_an_anonymous_request_is_filed_waiting_under_the_owner(): void
    {
        $role = $this->schedule();

        $filed = app(SubmitBookingRequest::class)->handle($this->input($role));

        $this->assertNull($filed->isAccepted);
        $this->assertTrue($filed->isGuestSubmission);
        $event = Event::findOrFail($filed->event->id);
        $this->assertSame('Late Night Set', $event->name);
        $this->assertSame('2030-05-10 18:00:00', $event->getRawOriginal('starts_at'));
        // 20:00 to 01:30 the next morning.
        $this->assertEquals(5.5, $event->duration);
        $this->assertSame($role->user_id, $event->user_id);
        $this->assertSame($role->id, $event->creator_role_id);
        $this->assertSame('Sam Guest', $event->contact_name);
        $this->assertNull($event->roles()->where('roles.id', $role->id)->first()->pivot->is_accepted);
    }

    public function test_filing_asks_the_same_queries_however_many_requests_the_schedule_holds(): void
    {
        $role = $this->schedule();
        $made = 0;
        $runs = 0;

        $this->assertQueriesDoNotGrow(
            function (int $requests) use ($role, &$made) {
                for (; $made < $requests; $made++) {
                    $this->createEvent($role, ['creator_role_id' => $role->id, 'is_accepted' => null]);
                }
            },
            function () use ($role, &$runs) {
                $runs++;
                app(SubmitBookingRequest::class)->handle($this->input($role, 'Request '.$runs));
            },
            label: 'SubmitBookingRequest filing a request',
        );
    }
}
