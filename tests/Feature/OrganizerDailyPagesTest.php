<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Newsletter;
use App\Models\Role;
use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use App\Utils\CountryUtils;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

    public function test_the_browser_tab_names_the_page_in_the_readers_language_and_shows_no_id(): void
    {
        $this->owner->update(['language_code' => 'he']);
        $event = $this->eventOn('Lantern & Friends', now('UTC')->addDays(3));

        $title = function (string $url): string {
            $html = $this->actingAs($this->owner->fresh())->get($url)->assertOk()->getContent();
            $this->assertSame(1, preg_match('/<title>(.*?)<\/title>/s', $html, $m));

            return html_entity_decode($m[1], ENT_QUOTES);
        };
        $he = fn (string $key) => __('messages.'.$key, [], 'he');

        $this->assertSame($he('dashboard').' | Event Schedule', $title(route('home')));
        $this->assertSame($he('sales').' | Event Schedule', $title(route('sales')));
        $this->assertSame($he('settings').' | Event Schedule', $title(route('profile.edit')));
        $this->assertSame($this->role->name.' > '.$he('followers').' | Event Schedule',
            $title(route('role.view_admin', ['subdomain' => $this->role->subdomain, 'tab' => 'followers'])));
        $this->assertSame('Lantern & Friends | Event Schedule',
            $title(route('event.edit', ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId($event->id)])));
    }

    public function test_countries_and_gift_card_dates_are_in_the_readers_language(): void
    {
        $this->assertSame('United States', CountryUtils::getLocalName('US', 'en'));
        $this->assertSame('Deutschland', CountryUtils::getLocalName('de', 'de'));
        $this->assertSame('ארצות הברית', CountryUtils::getLocalName('US', 'he'));
        $this->assertSame('QQ', CountryUtils::getLocalName('QQ', 'en'));

        DB::table('analytics_locations_daily')->insert([
            'role_id' => $this->role->id, 'date' => now()->toDateString(), 'country_code' => 'US', 'views' => 4,
        ]);
        app()->setLocale('he');
        $rows = app(AnalyticsService::class)->getLocationBreakdown($this->owner, 10, now()->subDay(), now()->addDay());
        $this->assertSame('ארצות הברית', $rows[0]['country_name']);
    }

    public function test_an_address_and_a_number_keep_their_place_on_a_hebrew_page(): void
    {
        $this->owner->update(['language_code' => 'he']);
        $fan = $this->createOwner();
        $fan->update(['name' => 'Maya', 'email' => '7maya@guests.test']);
        $this->followRole($fan, $this->role);

        $home = $this->actingAs($this->owner->fresh())->get(route('home'))->assertOk()->getContent();
        $this->assertStringContainsString('<bdi>7maya@guests.test</bdi>', $home);

        // The Hebrew week is lettered: by first letters, four of its days were two letters.
        $this->createAppointmentType($this->role);
        $types = $this->get(route('role.view_admin', ['subdomain' => $this->role->subdomain, 'tab' => 'appointments']))->assertOk()->getContent();
        preg_match_all('/class="appt-day [^"]*">([^<]+)</', $types, $letters);
        $this->assertEqualsCanonicalizing(['א', 'ב', 'ג', 'ד', 'ה', 'ו', 'ש'], $letters[1]);
    }

    public function test_a_request_is_called_a_request_and_not_by_the_forms_own_button(): void
    {
        $event = $this->eventOn('Sent In', now('UTC')->addDays(5), ['contact_name' => 'Maya']);
        DB::table('event_role')->where('event_id', $event->id)->update(['is_accepted' => null]);

        $this->actingAs($this->owner)
            ->get(route('role.view_admin', ['subdomain' => $this->role->subdomain, 'tab' => 'requests']))->assertOk()
            ->assertSee('<p class="request-kind">Event request</p>', false);
    }

    public function test_the_followers_tab_counts_who_the_schedule_reaches(): void
    {
        $this->followRole($this->createOwner(), $this->role);
        foreach (['in@guests.test' => now(), 'waiting@guests.test' => null] as $email => $confirmed) {
            DB::table('role_subscribers')->insert([
                'role_id' => $this->role->id, 'email' => $email, 'confirmed_at' => $confirmed,
                'token' => Str::random(40), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $html = $this->actingAs($this->owner)
            ->get(route('role.view_admin', ['subdomain' => $this->role->subdomain, 'tab' => 'followers']))->assertOk()->getContent();

        preg_match('/Followers\s*(?:<\/span>)?\s*<span class="ap-tab-count ?">(\d+)/', $html, $count);
        $this->assertSame('2', $count[1] ?? null, 'The sign-up nobody confirmed is not somebody the schedule reaches.');
    }

    public function test_an_amount_that_does_not_match_asks_to_be_looked_at(): void
    {
        $this->assertSame(
            '<span class="event-status is-warn">Amount mismatch</span>',
            trim(Blade::render('<x-sale-status status="amount_mismatch" />'))
        );
    }

    public function test_a_draft_with_no_subject_can_be_opened_from_the_list(): void
    {
        Newsletter::create([
            'role_id' => $this->role->id, 'user_id' => $this->owner->id, 'subject' => '', 'status' => 'draft',
        ]);

        $this->actingAs($this->owner)
            ->get(route('newsletter.index', ['role_id' => UrlUtils::encodeId($this->role->id)]))->assertOk()
            ->assertSee('<bdi>No subject yet</bdi></a>', false);
    }
}
