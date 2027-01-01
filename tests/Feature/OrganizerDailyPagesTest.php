<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/** The pages an organizer opens every day say what is so: what is on, which door is next. */
class OrganizerDailyPagesTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['timezone' => 'UTC']);
    }

    private function eventOn(string $name, Carbon $when, array $attrs = []): Event
    {
        return $this->createEvent($this->role, $attrs + [
            'name' => $name, 'starts_at' => $when->format('Y-m-d H:i:s'), 'duration' => 2, 'creator_role_id' => $this->role->id,
        ]);
    }

    public function test_the_dashboards_month_leaves_out_what_was_not_accepted(): void
    {
        $day = now('UTC')->startOfMonth()->addDays(14)->setTime(18, 0);
        $this->eventOn('Accepted Night', $day);
        // As AppointmentService and the guest form store them: the owner's own event, its link open.
        foreach (['Waiting Request' => null, 'Declined Request' => false] as $name => $answer) {
            $event = $this->eventOn($name, $day, ['user_id' => $this->owner->id]);
            DB::table('event_role')->where('event_id', $event->id)->update(['is_accepted' => $answer]);
        }

        $this->actingAs($this->owner)
            ->getJson(route('home.calendar_events', ['month' => $day->month, 'year' => $day->year]))
            ->assertOk()
            ->assertSee('Accepted Night')
            ->assertDontSee('Waiting Request')
            ->assertDontSee('Declined Request');
    }

    public function test_the_dashboards_month_keeps_what_somebody_sent_to_another_schedule(): void
    {
        $day = now('UTC')->startOfMonth()->addDays(14)->setTime(18, 0);
        $other = $this->createRole($this->createOwner(), 'venue', ['timezone' => 'UTC']);
        $event = $this->createEvent($other, [
            'name' => 'My Sent Night', 'starts_at' => $day->format('Y-m-d H:i:s'), 'creator_role_id' => $other->id, 'user_id' => $this->owner->id,
        ]);
        DB::table('event_role')->where('event_id', $event->id)->update(['is_accepted' => null]);

        $this->actingAs($this->owner)
            ->getJson(route('home.calendar_events', ['month' => $day->month, 'year' => $day->year]))
            ->assertOk()
            ->assertSee('My Sent Night');
    }

    public function test_check_in_opens_on_the_next_door_and_not_the_furthest(): void
    {
        $this->createTicket($this->eventOn('Last Week', now('UTC')->subWeek()));
        $next = $this->eventOn('Next Night', now('UTC')->addDays(3));
        $this->createTicket($next);
        $this->createTicket($this->eventOn('Far Night', now('UTC')->addDays(50)));
        $this->createTicket($this->eventOn('Called Off', now('UTC')->addDay(), ['is_cancelled' => true]));

        $this->actingAs($this->owner)->get(route('checkin.index'))->assertOk()
            ->assertSee('selectedEventId: "'.UrlUtils::encodeId($next->id).'"', false);
    }

    public function test_check_in_opens_on_the_last_door_when_nothing_is_ahead(): void
    {
        $this->createTicket($this->eventOn('Long Ago', now('UTC')->subMonth()));
        $last = $this->eventOn('Last Week', now('UTC')->subWeek());
        $this->createTicket($last);

        $this->actingAs($this->owner)->get(route('checkin.index'))->assertOk()
            ->assertSee('selectedEventId: "'.UrlUtils::encodeId($last->id).'"', false);
    }

    public function test_an_events_short_date_is_in_the_readers_language(): void
    {
        $one = $this->eventOn('One', Carbon::parse('2027-10-15 18:00:00', 'UTC'));
        $long = $this->eventOn('Long', Carbon::parse('2027-10-30 18:00:00', 'UTC'), ['duration' => 72]);

        $this->assertSame('Fri, Oct 15, 2027', $one->getShortDateRangeDisplay('D, M j, Y'));
        $this->assertSame('Oct 30 - Nov 2, 2027', $long->getShortDateRangeDisplay('D, M j, Y'));

        app()->setLocale('de');
        $this->assertSame('Fr., 15. Okt. 2027', $one->getShortDateRangeDisplay('D, M j, Y'));
        $this->assertSame('30. Okt. - 2. Nov. 2027', $long->getShortDateRangeDisplay('D, M j, Y'));

        app()->setLocale('he');
        $this->assertStringNotContainsString('Oct', $one->getShortDateRangeDisplay('M j, Y'));
    }
}
