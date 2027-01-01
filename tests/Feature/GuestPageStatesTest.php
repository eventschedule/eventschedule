<?php

namespace Tests\Feature;

use App\Models\CarpoolOffer;
use App\Models\Event;
use App\Models\Role;
use App\Services\Events\Occurrences;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/** What a guest page says when there is nothing left to do on it: an event that is over or off. */
class GuestPageStatesTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function schedule(): Role
    {
        return $this->createRole($this->createOwner(), 'venue', ['carpool_enabled' => true, 'timezone' => 'UTC']);
    }

    private function page(Role $role, array $event): string
    {
        return $this->get($this->guestEventUrl($role, $this->createEvent($role, $event)))->assertOk()->getContent();
    }

    /** It offered "Add to calendar" and a shared ride, and said nowhere that the night was over. */
    public function test_an_event_that_is_over_says_so(): void
    {
        $role = $this->schedule();

        foreach ([false, true] as $tickets) {
            $over = $this->page($role, ['name' => 'Last Night '.(int) $tickets, 'starts_at' => now()->subDays(2)->format('Y-m-d H:i:s'), 'duration' => 2, 'tickets_enabled' => $tickets]);
            $this->assertSame(2, substr_count($over, __('messages.event_has_ended')), 'beside the facts, and in the phone\'s bar');
            $this->assertStringNotContainsString('id="mobile-calendar-cta"', $over);
            $this->assertStringNotContainsString('calendar-popup-toggle inline-flex', $over);
            $this->assertStringNotContainsString('calendar-card-toggle inline-flex', $over);
            $this->assertStringNotContainsString('id="gp-event-carpool"', $over);
        }

        $coming = $this->page($role, ['name' => 'Next Week', 'starts_at' => now()->addWeek()->format('Y-m-d H:i:s'), 'duration' => 2]);
        $this->assertStringNotContainsString(__('messages.event_has_ended'), $coming);
        $this->assertStringContainsString('id="mobile-calendar-cta"', $coming);
        $this->assertStringContainsString('id="gp-event-carpool"', $coming);
    }

    public function test_a_cancelled_event_offers_no_ride(): void
    {
        $page = $this->page($this->schedule(), ['name' => 'Called Off', 'is_cancelled' => true, 'starts_at' => now()->addWeek()->format('Y-m-d H:i:s')]);

        $this->assertStringNotContainsString('id="gp-event-carpool"', $page);
    }

    public function test_when_an_event_has_ended(): void
    {
        $at = fn (string $when, $hours, ?string $days = null) => (new Event)->forceFill([
            'starts_at' => now()->modify($when)->format('Y-m-d H:i:s'), 'duration' => $hours, 'days_of_week' => $days, 'timezone' => 'UTC',
        ]);
        $ended = fn (Event $event, ?string $date = null) => (new Occurrences($event))->hasEnded($date);

        $this->assertTrue($ended($at('-3 hours', 2)));
        $this->assertFalse($ended($at('-1 hour', 2)));
        $this->assertFalse($ended($at('-3 hours', 0)), 'no length given: still on');
        $this->assertTrue($ended($at('-7 hours', 0)));
        $this->assertFalse($ended((new Event)->forceFill(['starts_at' => null])));

        $weekly = $at('-30 days', 2, '1111111');
        $this->assertFalse($ended($weekly), 'a series, asked about no night');
        $this->assertTrue($ended($weekly, now()->subDays(3)->format('Y-m-d')));
        $this->assertFalse($ended($weekly, now()->addDays(3)->format('Y-m-d')));
    }

    /** An email box and a button, and nothing that said what they stop. */
    public function test_the_unsubscribe_page_says_what_it_stops(): void
    {
        $this->get(route('role.show_unsubscribe', ['lang' => 'de']))->assertOk()->assertSee(__('messages.schedule_unsubscribe_body', [], 'de'));
        $this->post(route('role.unsubscribe', ['lang' => 'de']), ['email' => 'maya@guests.dev'])
            ->assertRedirect(route('role.show_unsubscribe', ['lang' => 'de']));
    }

    /** The ride board said 17:30 beside an event at 7:00 PM, and the feedback page the reverse. */
    public function test_a_ride_and_its_event_are_told_by_one_clock(): void
    {
        foreach ([[false, '5:30 PM'], [true, '17:30']] as [$use24, $time]) {
            $role = $this->schedule();
            $role->forceFill(['use_24_hour_time' => $use24])->save();
            $event = $this->createEvent($role, ['name' => 'Porch Songs', 'creator_role_id' => $role->id]);
            $driver = $this->createOwner();
            $driver->forceFill(['carpool_agreed_at' => now(), 'use_24_hour_time' => null])->save();
            $offer = new CarpoolOffer;
            $offer->forceFill(['event_id' => $event->id, 'user_id' => $driver->id, 'role_id' => $role->id, 'event_date' => now()->addWeek()->format('Y-m-d'), 'direction' => 'to_event', 'city' => 'Brunswick', 'departure_time' => '17:30', 'total_spots' => 3, 'status' => 'active'])->save();

            $this->actingAs($driver)->get(route('carpool.index', ['subdomain' => $role->subdomain, 'event_hash' => UrlUtils::encodeId($event->id)]))
                ->assertOk()->assertSee('<bdi dir="ltr">'.$time.'</bdi>', false);
        }
    }

    /**
     * Vue skips every directive of an element that carries v-pre, its v-if with them: the line that
     * says nothing is coming stood on every schedule's list until the two were taken apart.
     */
    public function test_no_element_asks_for_v_if_and_v_pre_at_once(): void
    {
        $both = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            $view = preg_replace('/\{\{--.*?--\}\}/s', '', $file->getContents());
            preg_match_all('/<[a-zA-Z][\w.:-]*(?:"[^"]*"|\'[^\']*\'|[^<>"\'])*+>/', $view, $tags);

            foreach ($tags[0] as $tag) {
                if (preg_match('/\sv-pre[\s>\/]/', $tag) && preg_match('/\sv-(if|else|else-if|show|for)[\s=>]/', $tag)) {
                    $both[] = $file->getRelativePathname().': '.$tag;
                }
            }
        }

        $this->assertSame([], $both);
    }
}
