<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Models\UsageDaily;
use App\Services\Admin\UsageTrackingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What a booking request writes, beyond what BookingRequestFormTest, BookingRequestProtectionTest
 * and RequestMailTest hold, before the part of EventSubmissionController::bookingRequest() after
 * the sign-in becomes App\Actions\Events\SubmitBookingRequest (docs/REFACTOR_PLAN.md, Stage 4 for
 * events; S2.8's tail). Breaks planted there that those files missed are each caught here: the
 * venue a request names (its country, its timezone, its owner's default schedule), the event's
 * start in the schedule's zone and the zone stored, the owner an anonymous request is filed under,
 * the count toward the daily cap, a venue its submitter owns accepting on its own rule, the
 * schedule's default curators, the booking word in an address the name cannot give, and the
 * pending request forgotten from the session. Two plants cannot be caught here: a venue schedule
 * that is not its own venue changes nothing, because the venue is attached only when it is not the
 * schedule itself; and a country code left in capitals is lowercased again by Role's saving hook
 * (CountryUtils::normalizeCountryCode()), the second copy of that rule.
 */
class BookingRequestSubmitCharacterizationTest extends TestCase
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
            'timezone' => 'Asia/Tokyo',
            'country_code' => 'jp',
        ], $attributes));
    }

    private function send(Role $role, array $payload)
    {
        return $this->postJson(route('event.booking_request.store', ['subdomain' => $role->subdomain]), $payload + [
            'contact_name' => 'Sam Guest',
            'contact_email' => 'sam.guest@gmail.com',
            'event_name' => 'Late Night Set',
            'date' => '2030-05-10',
            'start_time' => '20:00',
        ])->assertOk();
    }

    public function test_the_venue_a_guest_names_takes_the_schedules_country_and_zone_and_the_event_its_start(): void
    {
        $role = $this->bookingSchedule();
        // Somebody else with an account, so "filed under the owner" is a choice between two.
        $this->createOwner();

        $this->send($role, ['venue_name' => 'The Cellar', 'venue_city' => 'Osaka']);

        $event = Event::where('name', 'Late Night Set')->sole();
        $venue = Role::where('name', 'The Cellar')->sole();
        $this->assertSame('jp', $venue->country_code);
        $this->assertSame('Asia/Tokyo', $venue->timezone);
        // 20:00 in Tokyo, stored in UTC, and the zone it was typed in kept beside it.
        $this->assertSame('2030-05-10 11:00:00', $event->getRawOriginal('starts_at'));
        $this->assertSame('Asia/Tokyo', $event->timezone);
        // Nobody signed in: the request is filed under the schedule's owner.
        $this->assertSame($role->user_id, $event->user_id);
        $this->assertTrue((bool) $event->is_guest_submission);
    }

    public function test_a_venue_country_typed_in_capitals_is_stored_lowercase(): void
    {
        $role = $this->bookingSchedule();

        $this->send($role, ['venue_name' => 'The Cellar', 'venue_country_code' => 'DE']);

        $this->assertSame('de', Role::where('name', 'The Cellar')->sole()->country_code);
    }

    public function test_a_signed_in_visitors_start_is_in_the_schedules_zone_and_their_new_venue_becomes_their_default(): void
    {
        $role = $this->bookingSchedule();
        $visitor = $this->createOwner();
        $visitor->forceFill(['timezone' => 'America/New_York', 'default_role_id' => null])->save();

        $this->actingAs($visitor);
        $this->send($role, ['venue_name' => 'Home Stage']);

        $event = Event::where('name', 'Late Night Set')->sole();
        $venue = Role::where('name', 'Home Stage')->sole();
        $this->assertSame('2030-05-10 11:00:00', $event->getRawOriginal('starts_at'));
        $this->assertSame($visitor->id, $event->user_id);
        $this->assertSame($venue->id, $visitor->fresh()->default_role_id);

        // The schedule waits to answer; the venue the visitor owns lists it on its own rule.
        $this->assertNull($event->roles()->where('roles.id', $role->id)->first()->pivot->is_accepted);
        $this->assertSame(1, (int) $event->roles()->where('roles.id', $venue->id)->first()->pivot->is_accepted);
    }

    public function test_a_request_counts_toward_the_schedules_daily_cap_on_hosted(): void
    {
        $role = $this->bookingSchedule();
        config(['app.hosted' => true]);

        $this->send($role, []);

        $this->assertSame(1, (int) UsageDaily::where('role_id', $role->id)->where('operation', UsageTrackingService::EVENT_CREATE)->sum('count'));
    }

    public function test_a_request_reaches_the_schedules_default_curators(): void
    {
        $curatorOwner = $this->createOwner();
        $curator = $this->createCurator($curatorOwner, ['accept_requests' => true, 'require_approval' => true]);
        $role = $this->bookingSchedule('talent', ['default_curator_ids' => [$curator->id]]);

        $this->send($role, []);

        $event = Event::where('name', 'Late Night Set')->sole();
        $this->assertTrue($event->roles()->where('roles.id', $curator->id)->exists());
    }

    public function test_a_name_with_nothing_to_slug_gets_the_booking_word_in_its_address(): void
    {
        $role = $this->bookingSchedule();

        $this->send($role, ['event_name' => '🎵🎵']);

        $this->assertMatchesRegularExpression('/^booking-[a-z0-9]{6}$/', Event::where('name', '🎵🎵')->sole()->slug);
    }

    public function test_the_answer_says_live_or_pending_by_the_schedules_answer_not_by_who_sent_it(): void
    {
        // A signed-in stranger's request waits, and they will be told by mail.
        $role = $this->bookingSchedule();
        $this->actingAs($this->createOwner());
        $this->send($role, [])->assertJson(['success' => true, 'status' => 'pending', 'emails_you' => true]);

        // An anonymous request on a schedule that lists requests at once is live, and nobody is mailed.
        $open = $this->bookingSchedule('curator', ['require_approval' => false]);
        auth()->logout();
        $this->send($open, [])->assertJson(['success' => true, 'status' => 'live', 'emails_you' => false]);
    }

    public function test_sending_forgets_the_pending_request_in_the_session(): void
    {
        $role = $this->bookingSchedule();

        $this->withSession(['pending_request' => $role->subdomain, 'pending_request_allow_guest' => true, 'pending_request_form' => 'booking']);
        $this->send($role, [])->assertSessionMissing(['pending_request', 'pending_request_allow_guest', 'pending_request_form']);
    }
}
