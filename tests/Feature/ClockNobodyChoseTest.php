<?php

namespace Tests\Feature;

use App\Mail\EventAccepted;
use App\Models\Role;
use App\Models\TicketWaitlist;
use App\Models\User;
use App\Services\Events\NewVenue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * 24 or 12 hours is one rule everywhere (uses_24_hour_time()): what the person chose, or what the
 * schedule says, or what the time zone is used to. A person who never chose, in Berlin, had a month
 * that read "8 PM" above a list that read "20:00".
 */
class ClockNobodyChoseTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function person(string $timezone, ?bool $clock = null): User
    {
        $user = $this->createOwner();
        $user->forceFill(['timezone' => $timezone, 'use_24_hour_time' => $clock])->save();

        return $user->fresh();
    }

    private function saveProfile(User $user, array $extra): ?bool
    {
        $this->actingAs($user)->patch(route('profile.update'), $extra + [
            'name' => $user->name,
            'email' => $user->email,
            'timezone' => $user->timezone,
            'language_code' => 'en',
        ])->assertSessionHasNoErrors();

        return $user->fresh()->use_24_hour_time;
    }

    public function test_the_month_of_several_schedules_follows_the_persons_time_zone(): void
    {
        foreach ([['Europe/Berlin', null, 'true'], ['America/Chicago', null, 'false'], ['Europe/Berlin', false, 'false'], ['America/Chicago', true, 'true']] as [$zone, $chose, $says]) {
            $user = $this->person($zone, $chose);
            $role = $this->createRole($user, 'venue', ['timezone' => $zone]);
            $this->createEvent($role, ['name' => 'Night']);

            $this->assertStringContainsString('use24Hour: '.$says, $this->actingAs($user)->get(route('home'))->assertOk()->getContent(), $zone);
        }
    }

    public function test_an_event_says_its_schedules_clock_where_the_address_names_no_schedule(): void
    {
        $role = $this->createRole($this->person('Europe/Berlin'), 'venue', ['timezone' => 'Europe/Berlin']);
        $event = $this->createEvent($role, ['starts_at' => now('UTC')->addWeek()->setTime(18, 0), 'creator_role_id' => $role->id]);
        $at = $event->getStartDateTime(null, true)->format('H:i');

        $this->assertStringContainsString($at, $event->localStartsAt(true));
        $this->assertStringContainsString($at, (new EventAccepted($event, $role, $this->person('Europe/Berlin')))->content()->with['eventDate']);
        // Chosen by the person the mail is for.
        $this->assertStringContainsString('PM', (new EventAccepted($event, $role, $this->person('Europe/Berlin', false)))->content()->with['eventDate']);
    }

    public function test_a_schedule_nobody_was_asked_about_starts_on_its_time_zones_clock(): void
    {
        $make = fn (string $zone) => app(NewVenue::class)->make(['name' => 'The Hall', 'country_code' => 'de', 'language_code' => 'en'], null, $zone);

        $this->assertTrue((bool) $make('Europe/Berlin')->use_24_hour_time);
        $this->assertFalse((bool) $make('America/Chicago')->use_24_hour_time);
        // Said by whoever made it, it stays as said.
        $chosen = $this->createRole($this->createOwner(), 'venue', ['timezone' => 'Europe/Berlin', 'use_24_hour_time' => false]);
        $this->assertFalse((bool) Role::find($chosen->id)->use_24_hour_time);
    }

    public function test_a_first_schedule_starts_on_the_persons_clock(): void
    {
        $html = $this->actingAs($this->person('Europe/Berlin'))->get(route('new', ['type' => 'venue']))->assertOk()->getContent();

        $this->assertStringContainsString('name="use_24_hour_time" value="1"', $html);
    }

    public function test_the_settings_switch_shows_the_clock_in_use_and_turning_it_off_holds(): void
    {
        $user = $this->person('Europe/Berlin');
        $html = $this->actingAs($user)->get(route('profile.edit'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<input[^>]*type="checkbox"[^>]*id="use_24_hour_time"[^>]*\schecked/s', $html);

        // Saved as it was shown, nothing was chosen; turned off, it stays off.
        $this->assertNull($this->saveProfile($user, ['use_24_hour_time' => '1']));
        $this->assertFalse($this->saveProfile($user->fresh(), ['use_24_hour_time' => '0']));
        $this->assertFalse($this->saveProfile($user->fresh(), ['use_24_hour_time' => '0']));
        $this->assertTrue($this->saveProfile($user->fresh(), ['use_24_hour_time' => '1']));
    }

    public function test_the_waiting_list_says_when_somebody_joined_on_the_same_clock(): void
    {
        $user = $this->person('Europe/Berlin');
        $role = $this->createRole($user, 'venue', ['timezone' => 'Europe/Berlin']);
        $event = $this->createEvent($role, ['tickets_enabled' => true]);
        TicketWaitlist::create([
            'event_id' => $event->id, 'event_date' => $event->getStartDateTime(null, true)->format('Y-m-d'),
            'name' => 'Waiting Guest', 'email' => 'waiting@gmail.com', 'subdomain' => $role->subdomain, 'status' => 'waiting',
        ])->forceFill(['created_at' => '2026-12-20 19:45:00'])->save();

        $this->actingAs($user)->get(route('waitlist.index'))->assertOk()
            ->assertSee('Dec 20, 2026 19:45')->assertDontSee('7:45');
    }
}
