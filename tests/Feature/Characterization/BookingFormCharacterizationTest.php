<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins a schedule's booking form options, ahead of the move of Role's booking-form methods
 * (REFACTOR_PLAN.md P-B group B): which schedules use it and require an account, how a stored
 * config is read (stored strings like "false" read as booleans, a stored null allow_online read as
 * off, the defaults otherwise), and which fields are required (a venue's location never, the phone
 * only while it is asked, an unknown field never).
 */
class BookingFormCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function schedule(string $type, ?array $config, array $attrs = []): Role
    {
        $role = $this->createRole($this->createOwner(), $type, $attrs);
        $role->booking_form_config = $config;

        return $role;
    }

    public function test_who_uses_the_form_and_whether_it_wants_an_account(): void
    {
        $this->assertTrue($this->schedule('talent', null, ['event_request_form' => 'import'])->usesBookingForm());
        $this->assertTrue($this->schedule('venue', null, ['event_request_form' => 'booking'])->usesBookingForm());
        $this->assertFalse($this->schedule('venue', null, ['event_request_form' => 'import'])->usesBookingForm());

        $this->assertFalse($this->schedule('talent', null, ['require_account' => true])->bookingFormRequiresAccount());
        $this->assertTrue($this->schedule('venue', null, ['require_account' => true])->bookingFormRequiresAccount());
        $this->assertFalse($this->schedule('venue', null, ['require_account' => false])->bookingFormRequiresAccount());
    }

    public function test_how_a_stored_config_is_read(): void
    {
        $none = array_fill_keys(Role::BOOKING_FORM_REQUIRABLE_FIELDS, false);
        $this->assertSame(['required_fields' => $none, 'allow_online' => true, 'ask_phone' => false], $this->schedule('venue', null)->bookingFormConfig());
        $this->assertSame(['required_fields' => $none, 'allow_online' => true, 'ask_phone' => false], Role::normalizeBookingFormConfig('junk'));

        $read = $this->schedule('venue', [
            'required_fields' => ['event_name' => 'false', 'description' => '1', 'location' => 'yes', 'unknown' => true],
            'allow_online' => 'false',
            'ask_phone' => 'false',
        ])->bookingFormConfig();
        $this->assertSame(['event_name' => false, 'date_time' => false, 'description' => true, 'location' => true, 'phone' => false], $read['required_fields']);
        $this->assertFalse($read['allow_online']);
        $this->assertFalse($read['ask_phone']);

        $this->assertFalse($this->schedule('venue', ['allow_online' => null])->bookingFormAllowsOnline());
        $this->assertTrue($this->schedule('venue', ['allow_online' => 'on'])->bookingFormAllowsOnline());
        $this->assertTrue($this->schedule('venue', ['ask_phone' => 'true'])->bookingFormAsksPhone());
        $this->assertFalse($this->schedule('venue', ['required_fields' => 'event_name'])->bookingFormRequires('event_name'));
    }

    public function test_which_fields_are_required(): void
    {
        $all = array_fill_keys(Role::BOOKING_FORM_REQUIRABLE_FIELDS, true);

        $talent = $this->schedule('talent', ['required_fields' => $all, 'ask_phone' => true]);
        $this->assertSame($all, $talent->bookingFormRequiredFields());
        $this->assertFalse($talent->bookingFormRequires('unknown'));

        $venue = $this->schedule('venue', ['required_fields' => $all, 'ask_phone' => false]);
        $this->assertSame(['event_name' => true, 'date_time' => true, 'description' => true, 'location' => false, 'phone' => false], $venue->bookingFormRequiredFields());
        $this->assertFalse($venue->bookingFormRequires('location'));
        $this->assertFalse($venue->bookingFormRequires('phone'));
        $this->assertTrue($venue->bookingFormRequires('event_name'));
    }
}
