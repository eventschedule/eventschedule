<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Notifications\NewRequestsNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the booking request door (EventSubmissionController::bookingRequest()) decides before it
 * hands the request to SubmitBookingRequest, beyond what BookingRequestFormTest,
 * BookingRequestProtectionTest and BookingRequestSubmitCharacterizationTest hold: which schedules
 * take a booking request at all, the daily cap, what a signed-in visitor is not asked, the
 * lengths each field is held to, and which of the form's fields reach the event and its place.
 * And what SubmitBookingRequest makes of a place nobody named before: its name, language and
 * colour, a signed-in visitor's verified address and default schedule, a length of nothing, and
 * the owners' notice, told only of a request that waits. Written before the door's rules,
 * validator, account and input become named steps of the door and the Action's run becomes named
 * steps of the Action (docs/REFACTOR_PLAN.md, lane 14i), against the code as it was.
 *
 * Planted breaks no test here can catch, each for a reason: an empty end time or phone read with
 * input() instead of filled() (ConvertEmptyStringsToNull has made both null already); a signed-in
 * visitor's posted contact name and email handed on (the Action reads them only from a guest); a
 * place's name, a country code's case and its white font (Role's saving hook and the column
 * default write the same); a start or a length worked out from a date without a time (the door's
 * rules refuse a date, a time or an end without the others); and the submitter passed to the
 * acceptance rule for a guest (null either way).
 */
class BookingRequestDoorCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Mail::fake();
    }

    private function bookingSchedule(string $type = 'curator', array $attributes = []): Role
    {
        return $this->createRole($this->createOwner(), $type, array_merge([
            'accept_requests' => true,
            'require_account' => false,
            'require_approval' => true,
            'event_request_form' => 'booking',
        ], $attributes));
    }

    private function sendRequest(Role $role, array $payload, bool $withContact = true)
    {
        return $this->postJson(route('event.booking_request.store', ['subdomain' => $role->subdomain]), $payload + ($withContact ? [
            'contact_name' => 'Sam Guest',
            'contact_email' => 'sam.guest@gmail.com',
        ] : []) + [
            'event_name' => 'Late Night Set',
            'date' => '2030-05-10',
            'start_time' => '20:00',
        ]);
    }

    public function test_only_a_schedule_with_the_booking_form_that_takes_requests_is_asked(): void
    {
        // A schedule on AI import offers the booking form beside its AI box ("Fill in the details
        // yourself", 2026-12-04), unless it requires an account, which goes through the router.
        $this->sendRequest($this->bookingSchedule('curator', ['event_request_form' => 'default', 'require_account' => true]), [])->assertForbidden();
        $this->sendRequest($this->bookingSchedule('curator', ['accept_requests' => false]), [])->assertForbidden();
        $this->assertSame(0, Event::count());
    }

    public function test_a_schedule_at_its_daily_cap_takes_no_request(): void
    {
        $role = $this->bookingSchedule();
        config(['app.hosted' => true, 'usage.event_create_daily_limit_enterprise' => 0]);

        $response = $this->sendRequest($role, []);

        $this->assertNotSame(200, $response->status());
        $this->assertSame(0, Event::count());
    }

    public function test_a_signed_in_visitor_is_asked_for_no_contact_and_makes_no_account(): void
    {
        $role = $this->bookingSchedule();
        $user = $this->createOwner();
        $users = User::count();

        $this->actingAs($user);
        $this->sendRequest($role, ['create_account' => '1'], withContact: false)->assertOk();

        $this->assertSame($users, User::count());
        $event = Event::where('name', 'Late Night Set')->sole();
        $this->assertSame($user->name, $event->contact_name);
        $this->assertSame($user->email, $event->contact_email);
    }

    public function test_a_guest_must_give_a_name(): void
    {
        $this->postJson(route('event.booking_request.store', ['subdomain' => $this->bookingSchedule()->subdomain]), [
            'contact_email' => 'sam.guest@gmail.com', 'event_name' => 'Late Night Set',
        ])->assertStatus(422)->assertJsonValidationErrors(['contact_name']);
    }

    public function test_each_field_is_held_to_the_length_of_its_column(): void
    {
        $role = $this->bookingSchedule();

        $this->sendRequest($role, ['event_name' => str_repeat('n', 256)])->assertStatus(422)->assertJsonValidationErrors(['event_name']);
        $this->sendRequest($role, ['venue_name' => str_repeat('v', 256)])->assertStatus(422)->assertJsonValidationErrors(['venue_name']);
        $this->sendRequest($role, ['venue_name' => 'Hall', 'venue_country_code' => 'usa'])->assertStatus(422)->assertJsonValidationErrors(['venue_country_code']);
        $this->sendRequest($role, ['venue_name' => 'Hall', 'venue_postal_code' => str_repeat('9', 21)])->assertStatus(422)->assertJsonValidationErrors(['venue_postal_code']);
        $this->assertSame(0, Event::count());
    }

    public function test_the_place_a_guest_types_reaches_the_venue_and_an_online_link_the_event(): void
    {
        $role = $this->bookingSchedule();

        $this->sendRequest($role, [
            'venue_name' => 'אולם',
            'venue_name_en' => 'The Cellar',
            'venue_address1' => '1 Main St',
            'venue_state' => 'NY',
            'venue_postal_code' => '10001',
        ])->assertOk();

        $venue = Role::where('type', 'venue')->where('address1', '1 Main St')->sole();
        $this->assertSame('NY', $venue->state);
        $this->assertSame('10001', $venue->postal_code);
        $this->assertStringStartsWith('the-cellar', $venue->subdomain, 'a name with no Latin letters takes its address from the English one');

        $this->sendRequest($role, ['event_name' => 'Streamed', 'is_online' => '1', 'event_url' => 'https://meet.example.org/abc'])->assertOk();
        $this->assertSame('https://meet.example.org/abc', Event::where('name', 'Streamed')->value('event_url'));
    }

    public function test_a_place_given_only_an_address_is_named_after_it_in_the_schedules_language(): void
    {
        $role = $this->bookingSchedule('curator', ['language_code' => 'he']);

        $this->sendRequest($role, ['venue_address1' => '5 Harbour Road', 'venue_city' => 'Haifa'])->assertOk();

        $venue = Role::where('type', 'venue')->where('address1', '5 Harbour Road')->sole();
        $this->assertNotEmpty($venue->name, 'named from the address');
        $this->assertSame('he', $venue->language_code);
        $this->assertSame('#ffffff', $venue->font_color);
    }

    public function test_a_signed_in_visitors_new_place_is_verified_as_they_are_and_keeps_their_default(): void
    {
        $role = $this->bookingSchedule();
        $visitor = $this->createOwner();
        $home = $this->createRole($visitor, 'talent');
        $visitor->forceFill(['default_role_id' => $home->id])->save();

        $this->actingAs($visitor);
        $this->sendRequest($role, ['venue_name' => 'Back Room'], withContact: false)->assertOk();

        $venue = Role::where('name', 'Back Room')->sole();
        $this->assertNotNull($venue->getRawOriginal('email_verified_at'));
        $this->assertSame((string) $visitor->fresh()->getRawOriginal('email_verified_at'), (string) $venue->getRawOriginal('email_verified_at'));
        $this->assertSame($home->id, $visitor->fresh()->default_role_id, 'a default already chosen stays');
    }

    public function test_an_end_at_the_start_is_no_length(): void
    {
        $this->sendRequest($this->bookingSchedule(), ['start_time' => '20:00', 'end_time' => '20:00'])->assertOk();

        $this->assertNull(Event::where('name', 'Late Night Set')->value('duration'));
    }

    public function test_a_request_that_is_listed_at_once_does_not_use_up_the_owners_notice(): void
    {
        $role = $this->bookingSchedule();

        $this->actingAs($role->user);
        $this->sendRequest($role, ['event_name' => 'Owners own'], withContact: false)->assertOk()->assertJsonPath('status', 'live');
        auth()->logout();

        $this->sendRequest($role, ['event_name' => 'A strangers'])->assertOk()->assertJsonPath('status', 'pending');

        Notification::assertSentToTimes($role->user, NewRequestsNotification::class, 1);
    }

    public function test_a_free_schedule_asks_none_of_its_own_questions(): void
    {
        $free = $this->createFreeRole($this->createOwner(), 'curator', [
            'accept_requests' => true, 'require_account' => false, 'require_approval' => true, 'event_request_form' => 'booking',
            'event_custom_fields' => ['ref' => ['name' => 'Booking reference', 'type' => 'string', 'regex' => '[A-Z]{3}-[0-9]{4}', 'show_on_request' => true]],
        ]);
        $this->assertFalse($free->fresh()->isPro());

        $this->sendRequest($free, ['custom_field_values' => ['ref' => 'not a reference']])->assertOk();
    }

    public function test_an_account_made_here_takes_the_address_typed_as_its_email_over_the_contact_one(): void
    {
        config(['app.is_testing' => false, 'app.hosted' => true]);
        $role = $this->bookingSchedule();
        Cache::put('signup_code_email_123456', 'account.owner@gmail.com', 600);

        $this->sendRequest($role, [
            'create_account' => '1', 'password' => 'long-enough-password', 'terms' => 'on', 'verification_code' => '123456',
            'email' => 'account.owner@gmail.com',
        ])->assertOk();

        $this->assertTrue(User::where('email', 'account.owner@gmail.com')->exists());
        $this->assertFalse(User::where('email', 'sam.guest@gmail.com')->exists());
    }
}
