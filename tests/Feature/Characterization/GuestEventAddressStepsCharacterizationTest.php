<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Queries\Events\GuestEventLookup;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The event, sub-schedule and date a guest address names, as ResolveGuestPage::event() decides
 * them (docs/REFACTOR_PLAN.md, lane 14g), for the breaks planted in it that the guest page tests
 * did not catch: the id in the path, the month the page opens on, what a schedule's own people
 * (and only they) see of a pending or draft event, a link removed under the lookup, the members-only
 * guard, and the day a date in the address is read in.
 *
 * Planted breaks this file does not hold, because nothing reachable can tell them apart:
 * - The members' fallback without its "on this schedule" condition for a draft: an event the
 *   schedule is not on is turned away a few lines further down (the "link removed" check), so the
 *   page answers the same 404.
 * - The slug left uncleared after it named a sub-schedule, and an empty slug handed back as null:
 *   the slug is read again only to pick the schedule shown beside an EVENT (display()), and a
 *   sub-schedule's address has none; a performer's subdomain is never empty.
 * - The slug lookup asked again when the address carries an id: the members' fallback aside, it is
 *   the same getEvent() call with the same arguments as the one that just found nothing.
 * - A '1970-01-01' kept as the date: no event matches it, so it is dropped (a ?date=) or
 *   redirected (a path date) as any other day the event does not happen on.
 * - The query appended after '?' only: the undated address never carries a query of its own, since
 *   every key EventUrls::getGuestUrlData() returns is a route parameter.
 */
class GuestEventAddressStepsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function title(string $url): string
    {
        return preg_match('/<title>(.*?)<\/title>/s', $this->get($url)->assertOk()->getContent(), $m) ? $m[1] : '';
    }

    /**
     * The id in the PATH names the event, even one that shares its sub-schedule's slug, and ahead
     * of an ?id= (the door reads `$request->id`, which falls back to the route's id, so the two
     * differ only when both are sent).
     */
    public function test_an_id_in_the_path_names_the_event_ahead_of_a_sub_schedule_and_a_query_id(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');
        $this->createGroup($role, ['name' => 'Jazz Nights', 'slug' => 'jazz']);
        $event = $this->createEvent($role, ['name' => 'The Jazz Evening', 'slug' => 'jazz', 'creator_role_id' => $role->id]);
        $other = $this->createEvent($role, ['name' => 'The Folk Evening', 'slug' => 'folk', 'creator_role_id' => $role->id]);
        $path = '/'.$role->subdomain.'/jazz/'.UrlUtils::encodeId($event->id);

        $this->assertStringContainsString('The Jazz Evening', $this->title($path));
        $this->assertStringContainsString('The Jazz Evening', $this->title($path.'?id='.UrlUtils::encodeId($other->id)));
        $this->assertStringContainsString('Jazz Nights', $this->title('/'.$role->subdomain.'/jazz'));
    }

    /** A month that is not one opens the page on this month. */
    public function test_a_month_that_is_not_one_opens_on_this_month(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');

        foreach (['13', 'abc', '0'] as $month) {
            $this->get('/'.$role->subdomain.'?month='.$month.'&year='.now()->year)->assertOk()
                ->assertSee('pageMonth: '.now()->month.',', false);
        }
    }

    /** An event still waiting for the schedule's answer is shown to its people and nobody else signed in. */
    public function test_a_pending_event_is_for_the_schedules_people_only(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $talent = $this->createRole($this->createOwner(), 'talent');
        $event = $this->createEvent($talent, ['name' => 'Waiting Night', 'creator_role_id' => $talent->id]);
        $event->roles()->attach($venue->id, ['is_accepted' => null]);
        $url = $this->guestEventUrl($venue, $event);

        $this->actingAs($this->createOwner())->get($url)->assertNotFound();
        $this->actingAs($owner)->get($url)->assertOk()->assertSee('Waiting Night');
    }

    /** A draft is shown to the schedule's people at its own address, and it is that draft, not another. */
    public function test_a_member_opens_the_draft_the_address_names(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $first = $this->createEvent($role, ['name' => 'First Draft Night', 'is_draft' => true, 'creator_role_id' => $role->id]);
        $second = $this->createEvent($role, ['name' => 'Second Draft Night', 'is_draft' => true, 'creator_role_id' => $role->id]);

        $this->actingAs($owner)->get($this->guestEventUrl($role, $second))->assertOk()
            ->assertSee('Second Draft Night')->assertDontSee('First Draft Night');
        $this->actingAs($owner)->get($this->guestEventUrl($role, $first))->assertOk()->assertSee('First Draft Night');
    }

    /**
     * The lookup finds the schedule's link in one query and loads the event's schedules in the
     * next; a link removed in between (the hourly demo reset rebuilds them) answers as a missing
     * event. The removal is made between the two here, by a lookup that drops the link after it.
     */
    public function test_a_link_removed_under_the_lookup_answers_as_missing(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');
        $event = $this->createEvent($role, ['name' => 'Rebuilt Night', 'creator_role_id' => $role->id]);

        // Bound before any request: the router keeps the controller (and the lookup inside it) it
        // made for the first one.
        $this->app->bind(GuestEventLookup::class, fn () => new class extends GuestEventLookup
        {
            public function getEvent($subdomain, $slug, $date = null, $eventId = null, $role = null)
            {
                $event = parent::getEvent($subdomain, $slug, $date, $eventId, $role);

                if ($event && $role) {
                    DB::table('event_role')->where('event_id', $event->id)->where('role_id', $role->id)->delete();
                    $event->load('roles');
                }

                return $event;
            }
        });

        $this->get($this->guestEventUrl($role, $event))->assertNotFound();
    }

    /** An appointment booking is members only: a visitor gets a 404, a platform admin the page. */
    public function test_a_booking_is_for_members_and_admins_only(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $type = $this->createAppointmentType($role);
        $booking = $this->createEvent($role, ['name' => 'Consultation', 'appointment_type_id' => $type->id, 'creator_role_id' => $role->id]);
        $this->assertTrue($booking->fresh()->isMembersOnly(), 'fixture: a booking');
        $url = $this->guestEventUrl($role, $booking);

        $this->get($url)->assertNotFound();
        $this->actingAs($this->createOwner())->get($url)->assertNotFound();
        $this->actingAs($this->createOwner(admin: true))->get($url)->assertOk();
    }

    /** A date in the address is a day in the schedule's zone, not in UTC. */
    public function test_a_dated_address_is_read_in_the_schedules_zone(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['timezone' => 'America/New_York']);
        // 23:30 in New York on the 15th is 03:30 UTC on the 16th.
        $event = $this->createEvent($role, ['name' => 'Late Night', 'creator_role_id' => $role->id, 'starts_at' => '2027-03-16 03:30:00']);
        $this->assertSame('2027-03-15', $event->saleEventDateFromStartsAt(), 'fixture');

        $this->get($this->guestEventUrl($role, $event, '2027-03-15'))->assertOk()->assertSee('Late Night');
        $this->get($this->guestEventUrl($role, $event, '2027-03-16'))->assertRedirect();
    }
}
