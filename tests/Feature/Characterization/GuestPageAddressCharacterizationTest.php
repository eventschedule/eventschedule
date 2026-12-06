<?php

namespace Tests\Feature\Characterization;

use App\Models\AnalyticsDaily;
use App\Models\Event;
use App\Models\EventFeedback;
use App\Models\EventPhoto;
use App\Models\EventPoll;
use App\Models\Role;
use App\Services\GuestPages\GuestSeo;
use App\Services\Schedules\ScheduleAccess;
use App\Utils\UrlUtils;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What a guest address answers (RoleGuestController::viewGuest()), for the breaks planted in it before
 * S2.5 moves it (docs/REFACTOR_PLAN.md) that no other test caught. GuestPageCharacterizationTest
 * holds the rest of S2.5's list.
 */
class GuestPageAddressCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function placeholder(): Role
    {
        $role = new Role;
        $role->subdomain = 'act'.strtolower(Str::random(10));
        $role->type = 'talent';
        $role->name = 'Placeholder Act';
        $role->timezone = 'America/New_York';
        $role->save();

        return $role->fresh();
    }

    /**
     * ?graphic='s own data: the month's events (allEvents) and the past events before it
     * (pastEvents), as the page hands them to its script. Not the whole page: its title and
     * description name the schedule's next events whatever the month draws.
     *
     * @return array{month: string, past: string}
     */
    private function graphic(string $url): array
    {
        $html = $this->get($url)->assertOk()->getContent();
        $this->assertSame(1, preg_match('/allEvents: (\[.*?\]),\n/', $html, $month));
        $this->assertSame(1, preg_match('/pastEvents: (\[.*?\]),\n/', $html, $past));

        return ['month' => $month[1], 'past' => $past[1]];
    }

    /** A placeholder answers at its root only: ?id= and ?date= are sent to the app, as a path is. */
    public function test_a_placeholder_sends_every_deeper_address_to_the_app(): void
    {
        $placeholder = $this->placeholder();
        $this->assertTrue((new ScheduleAccess($placeholder))->isClaimable(), 'sanity check');

        $this->get('/'.$placeholder->subdomain)->assertOk();
        $this->get('/'.$placeholder->subdomain.'/some-event')->assertRedirect(app_url());
        $this->get('/'.$placeholder->subdomain.'?id=abc')->assertRedirect(app_url());
        $this->get('/'.$placeholder->subdomain.'?date=2026-07-01')->assertRedirect(app_url());
    }

    /** A placeholder's page loads the placeholder's own font. */
    public function test_a_placeholder_loads_its_font(): void
    {
        $placeholder = $this->placeholder();
        $placeholder->forceFill(['font_family' => 'Abril_Fatface'])->save();

        $this->get('/'.$placeholder->subdomain)->assertOk()->assertSee('vendor/fonts/Abril_Fatface/font.css', false);
    }

    /** A placeholder lists the events a guest could see on it, never an unlisted or a cancelled one. */
    public function test_a_placeholder_does_not_list_an_unlisted_or_cancelled_event(): void
    {
        $placeholder = $this->placeholder();
        $venue = $this->createRole($this->createOwner(), 'venue', ['name' => 'Corner Bar']);
        foreach ([['Open Night', []], ['Quiet Night', ['is_private' => true]], ['Called Off Night', ['is_cancelled' => true]]] as [$name, $attrs]) {
            $event = $this->createEvent($venue, ['name' => $name, 'creator_role_id' => $venue->id, 'starts_at' => now()->addDays(3)] + $attrs);
            $event->roles()->attach($placeholder->id, ['is_accepted' => true]);
        }

        $this->get('/'.$placeholder->subdomain)->assertOk()
            ->assertSee('Open Night')->assertDontSee('Quiet Night')->assertDontSee('Called Off Night');
    }

    /**
     * The schedule a placeholder names as its creator is the one behind its next event, not the
     * one that listed it first; the first only where it has no event to come.
     */
    public function test_a_placeholder_names_the_creator_of_its_next_event(): void
    {
        $placeholder = $this->placeholder();
        $first = $this->createRole($this->createOwner(), 'venue', ['name' => 'First Lister Hall']);
        $next = $this->createRole($this->createOwner(), 'venue', ['name' => 'Next Night Club']);
        $later = $this->createEvent($first, ['name' => 'Later Show', 'creator_role_id' => $first->id, 'starts_at' => now()->addDays(20)]);
        $later->forceFill(['created_at' => now()->subDays(30)])->save();
        $later->roles()->attach($placeholder->id, ['is_accepted' => true]);
        $sooner = $this->createEvent($next, ['name' => 'Sooner Show', 'creator_role_id' => $next->id, 'starts_at' => now()->addDays(2)]);
        $sooner->roles()->attach($placeholder->id, ['is_accepted' => true]);

        $html = $this->get('/'.$placeholder->subdomain)->assertOk()->getContent();
        $this->assertStringContainsString(e(__('messages.claim_strip_title', ['schedule' => 'Next Night Club'])), $html);
        $this->assertStringNotContainsString(e(__('messages.claim_strip_title', ['schedule' => 'First Lister Hall'])), $html);
    }

    /**
     * ?lang= naming the schedule's translation language draws the page in it and remembers it. As a
     * signed-in visitor: for a guest, SetUserLanguage already set the locale from ?lang= and the
     * session, and only for an account (whose own language it sets) is this page's choice seen.
     */
    public function test_lang_draws_the_page_in_the_translation_language(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['language_code' => 'en', 'translation_language_code' => 'es']);
        $visitor = $this->createOwner();
        $visitor->forceFill(['language_code' => 'en'])->save();
        $this->actingAs($visitor);

        $this->get('/'.$role->subdomain.'?lang=es')->assertOk()->assertSee('<html lang="es"', false);
        $this->assertTrue(session('translate'));
        $this->get('/'.$role->subdomain)->assertOk()->assertSee('<html lang="es"', false);

        // Back to the schedule's own language: the choice is forgotten, and ?lang= dropped.
        $this->get('/'.$role->subdomain.'?lang=en&month=7')->assertRedirect(url('/'.$role->subdomain.'?month=7'));
        $this->assertFalse(session()->has('translate'));
        $this->get('/'.$role->subdomain)->assertOk()->assertSee('<html lang="en"', false);
    }

    /**
     * ?id= is the old query form of the path's event id: with it, a slug that is also a short link
     * names the event, as /{slug}/{id} does.
     */
    public function test_a_query_id_names_the_event_ahead_of_a_short_link(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['social_links' => json_encode([['url' => 'https://facebook.com/somebandpage', 'name' => 'Facebook']])]);
        $event = $this->createEvent($role, ['name' => 'Facebook Live Night', 'slug' => 'facebook', 'creator_role_id' => $role->id, 'starts_at' => now()->addDays(4)]);

        $this->get('/'.$role->subdomain.'/facebook')->assertRedirect('https://facebook.com/somebandpage');
        $this->get('/'.$role->subdomain.'/facebook?id='.UrlUtils::encodeId($event->id))->assertOk()->assertSee('Facebook Live Night');
    }

    /**
     * A suggested short link (a link on a domain nobody owns answers to its brand name) is the
     * ladder's last rung, and an event id in the address keeps it off: an id that names no event
     * is a missing address, not the link.
     */
    public function test_an_event_id_keeps_a_suggested_short_link_off(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $role->social_links = json_encode([['name' => 'Promee', 'url' => 'https://promee.co.il/?r=33221']]);
        $role->save();

        $this->get('/'.$role->subdomain.'/promee')->assertRedirect('https://promee.co.il/?r=33221');
        $this->get('/'.$role->subdomain.'/promee/'.UrlUtils::encodeId(999999))->assertNotFound();
    }

    /** The schedule page opens on the month its address names: ?date=, else ?month= and ?year=. */
    public function test_the_schedule_page_opens_on_the_month_its_address_names(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');
        $later = now()->addMonths(5)->startOfMonth()->addDays(9);

        $this->get('/'.$role->subdomain.'?date='.$later->format('Y-m-d'))->assertOk()
            ->assertSee('pageMonth: '.$later->month.',', false)->assertSee('pageYear: '.$later->year.',', false);
        $this->get('/'.$role->subdomain.'?month='.$later->month.'&year='.$later->year)->assertOk()
            ->assertSee('pageMonth: '.$later->month.',', false)->assertSee('pageYear: '.$later->year.',', false);
        $this->get('/'.$role->subdomain)->assertOk()
            ->assertSee('pageMonth: '.now()->month.',', false)->assertSee('pageYear: '.now()->year.',', false);
    }

    /**
     * The trailing slash to an event's registration link counts the visit as a view of the
     * schedule, as the page would have. Sent through the HTTP kernel with a browser's headers: the
     * test client trims the slash, and the counter drops a request that is not a browser's.
     */
    public function test_the_registration_redirect_counts_a_view(): void
    {
        config(['app.hosted' => false]);
        $role = $this->createRole($this->createOwner(), 'talent');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'registration_url' => 'https://tickets.example.org/night']);

        $request = Request::create(rtrim(url('/'.$role->subdomain.'/'.$event->slug), '/').'/', 'GET', [], [], [], [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36',
            'HTTP_ACCEPT_LANGUAGE' => 'en-US,en;q=0.9',
            'HTTP_ACCEPT' => 'text/html,application/xhtml+xml',
        ]);
        $response = $this->app->make(Kernel::class)->handle($request);
        $this->app->make(Kernel::class)->terminate($request, $response);

        $this->assertSame('https://tickets.example.org/night', $response->headers->get('Location'));
        $this->assertSame(1, (int) AnalyticsDaily::where('role_id', $role->id)->sum('desktop_views'));
    }

    /** A sub-schedule in the path wins over ?schedule=, which names one only where the path does not. */
    public function test_a_sub_schedule_in_the_path_wins_over_the_query(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');
        $this->createGroup($role, ['name' => 'Jazz Nights', 'slug' => 'jazz']);
        $this->createGroup($role, ['name' => 'Folk Nights', 'slug' => 'folk']);

        $title = fn (string $url) => preg_match('/<title>(.*?)<\/title>/s', $this->get($url)->assertOk()->getContent(), $m) ? $m[1] : '';
        $this->assertStringContainsString('Jazz Nights', $title('/'.$role->subdomain.'/jazz?schedule=folk'));
        $this->assertStringContainsString('Folk Nights', $title('/'.$role->subdomain.'?schedule=folk'));
    }

    /**
     * An event page wears the background of the schedule it is shown beside ($otherRole), where
     * that schedule is claimed and chose one: on a curator's page its first claimed performer,
     * else its claimed venue; on a talent's page its venue; on a venue's page the performer the
     * address names, else its first.
     */
    public function test_an_event_page_wears_the_background_of_the_schedule_beside_it(): void
    {
        $solid = fn (string $colour) => ['background' => 'solid', 'background_color' => $colour];
        $placeholder = $this->placeholder();
        $curator = $this->createRole($this->createOwner(), 'curator', $solid('#c1c1c1'));
        $venue = $this->createRole($this->createOwner(), 'venue', $solid('#a1a1a1'));
        $band = $this->createRole($this->createOwner(), 'talent', $solid('#b1b1b1'));
        $second = $this->createRole($this->createOwner(), 'talent', $solid('#d1d1d1'));
        $page = fn (Role $on, $event) => $this->get('/'.$on->subdomain.'/'.$event->slug)->assertOk()->getContent();

        // A curator's: its first CLAIMED performer, not the placeholder listed ahead of it.
        $gig = $this->createEvent($curator, ['name' => 'Curated Gig', 'creator_role_id' => $curator->id]);
        $gig->roles()->attach($venue->id, ['is_accepted' => true]);
        $gig->roles()->attach($placeholder->id, ['is_accepted' => true]);
        $gig->roles()->attach($band->id, ['is_accepted' => true]);
        $html = $page($curator, $gig);
        $this->assertStringContainsString('#b1b1b1', $html);
        $this->assertStringNotContainsString('#c1c1c1', $html);

        // A curator's with no claimed performer: its claimed venue.
        $venueGig = $this->createEvent($curator, ['name' => 'Venue Gig', 'creator_role_id' => $curator->id]);
        $venueGig->roles()->attach($venue->id, ['is_accepted' => true]);
        $html = $page($curator, $venueGig);
        $this->assertStringContainsString('#a1a1a1', $html);
        $this->assertStringNotContainsString('#c1c1c1', $html);

        // A talent's: its venue.
        $bandGig = $this->createEvent($band, ['name' => 'Band Gig', 'creator_role_id' => $band->id]);
        $bandGig->roles()->attach($venue->id, ['is_accepted' => true]);
        $this->assertStringContainsString('#a1a1a1', $page($band, $bandGig));

        // A venue's: the performer whose address the event's slug is, else the first.
        $double = $this->createEvent($venue, ['name' => 'Double Bill', 'slug' => $second->subdomain, 'creator_role_id' => $venue->id]);
        $double->roles()->attach($band->id, ['is_accepted' => true]);
        $double->roles()->attach($second->id, ['is_accepted' => true]);
        $html = $page($venue, $double);
        $this->assertStringContainsString('#d1d1d1', $html);
        $this->assertStringNotContainsString('#b1b1b1', $html);
    }

    /**
     * ?graphic= asks for the month's grid in the SCHEDULE's timezone: on a schedule fourteen hours
     * ahead of UTC, an event early on the grid's first day is the day before in UTC and still drawn.
     */
    public function test_graphic_asks_for_the_month_in_the_schedules_timezone(): void
    {
        $first = now('Pacific/Kiritimati')->addMonths(2)->startOfMonth();
        $role = $this->createRole($this->createOwner(), 'talent', ['timezone' => 'Pacific/Kiritimati', 'first_day_of_week' => $first->dayOfWeek]);
        $this->createEvent($role, [
            'name' => 'Dawn Set',
            'creator_role_id' => $role->id,
            'starts_at' => $first->copy()->setTime(5, 0)->setTimezone('UTC')->format('Y-m-d H:i:s'),
        ]);

        $this->assertStringContainsString('Dawn Set', $this->graphic('/'.$role->subdomain.'?graphic=true&month='.$first->month.'&year='.$first->year)['month']);
    }

    /** ?graphic= draws a draft and an unlisted event for the schedule's own people, never for a visitor. */
    public function test_graphic_draws_drafts_and_unlisted_events_for_the_schedules_people_only(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $day = now()->addMonth()->startOfMonth()->addDays(10)->setTime(12, 0);
        $this->createEvent($role, ['name' => 'Public Gig', 'creator_role_id' => $role->id, 'starts_at' => $day->copy()]);
        $this->createEvent($role, ['name' => 'Draft Gig', 'creator_role_id' => $role->id, 'starts_at' => $day->copy()->addDay(), 'is_draft' => true]);
        $this->createEvent($role, ['name' => 'Unlisted Gig', 'creator_role_id' => $role->id, 'starts_at' => $day->copy()->addDays(2), 'is_private' => true]);
        $this->createEvent($role, ['name' => 'Called Off Gig', 'creator_role_id' => $role->id, 'starts_at' => $day->copy()->addDays(4), 'is_cancelled' => true]);
        $venue = $this->createRole($this->createOwner(), 'venue');
        $asked = $this->createEvent($venue, ['name' => 'Asked Gig', 'creator_role_id' => $venue->id, 'starts_at' => $day->copy()->addDays(3)]);
        $asked->roles()->attach($role->id, ['is_accepted' => null]);
        $url = '/'.$role->subdomain.'?graphic=true&month='.$day->month.'&year='.$day->year;

        $month = $this->graphic($url)['month'];
        $this->assertStringContainsString('Public Gig', $month);
        foreach (['Draft Gig', 'Unlisted Gig', 'Asked Gig', 'Called Off Gig'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $month);
        }
        $this->actingAs($owner);
        $month = $this->graphic($url)['month'];
        foreach (['Public Gig', 'Draft Gig', 'Unlisted Gig', 'Called Off Gig'] as $shown) {
            $this->assertStringContainsString($shown, $month);
        }
        $this->assertStringNotContainsString('Asked Gig', $month);
    }

    /**
     * A curator's ?graphic= draws the events it accepted, and for a visitor never a draft, a
     * cancelled or a password one; the past events before the month likewise.
     */
    public function test_a_curators_graphic_draws_only_what_a_visitor_may_see(): void
    {
        $curator = $this->createRole($this->createOwner(), 'curator');
        $venue = $this->createRole($this->createOwner(), 'venue');
        $day = now()->addMonth()->startOfMonth()->addDays(10)->setTime(12, 0);
        foreach ([
            ['Listed Gig', true, [], 0], ['Asked Gig', null, [], 1], ['Draft Listed', true, ['is_draft' => true], 2],
            ['Called Off Listed', true, ['is_cancelled' => true], 3], ['Locked Listed', true, ['event_password' => 'opensesame'], 4],
            ['Old Listed', true, [], -60], ['Old Asked', null, [], -61], ['Old Draft', true, ['is_draft' => true], -62],
            ['Old Locked', true, ['event_password' => 'opensesame'], -63], ['Old Called Off', true, ['is_cancelled' => true], -64],
            ['Old Weekly Listed', true, ['days_of_week' => '1111111', 'recurring_frequency' => 'weekly'], -65],
        ] as [$name, $accepted, $attrs, $offset]) {
            $starts = $offset < 0 ? now()->addDays($offset) : $day->copy()->addDays($offset);
            $event = $this->createEvent($venue, ['name' => $name, 'creator_role_id' => $venue->id, 'starts_at' => $starts] + $attrs);
            $event->roles()->attach($curator->id, ['is_accepted' => $accepted]);
        }

        $drawn = $this->graphic('/'.$curator->subdomain.'?graphic=true&month='.$day->month.'&year='.$day->year);
        $this->assertStringContainsString('Listed Gig', $drawn['month']);
        $this->assertStringContainsString('Old Listed', $drawn['past']);
        foreach (['Asked Gig', 'Draft Listed', 'Called Off Listed', 'Locked Listed', 'Old Asked', 'Old Draft', 'Old Locked', 'Old Called Off'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $drawn['month'].$drawn['past']);
        }
        $this->assertStringNotContainsString('Old Weekly Listed', $drawn['past'], 'a series is not a past event');
    }

    /**
     * ?graphic='s past events are the one-off events the schedule accepted: never a series that
     * began in the past, an event it was only asked to list, or a draft or a cancelled one.
     */
    public function test_graphic_past_events_are_accepted_one_off_events(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');
        $this->createEvent($role, ['name' => 'Old One Off', 'creator_role_id' => $role->id, 'starts_at' => now()->subDays(30)]);
        $this->createRecurringEvent($role, ['name' => 'Weekly Jam', 'creator_role_id' => $role->id, 'starts_at' => now()->subDays(30)]);
        $this->createEvent($role, ['name' => 'Old Draft Night', 'creator_role_id' => $role->id, 'starts_at' => now()->subDays(31), 'is_draft' => true]);
        $this->createEvent($role, ['name' => 'Old Called Off', 'creator_role_id' => $role->id, 'starts_at' => now()->subDays(32), 'is_cancelled' => true]);
        $venue = $this->createRole($this->createOwner(), 'venue');
        $asked = $this->createEvent($venue, ['name' => 'Old Asked Night', 'creator_role_id' => $venue->id, 'starts_at' => now()->subDays(33)]);
        $asked->roles()->attach($role->id, ['is_accepted' => null]);

        $html = $this->get('/'.$role->subdomain.'?graphic=true')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/pastEvents: (\[.*?\]),\n/', $html, $m));
        $this->assertStringContainsString('Old One Off', $m[1]);
        foreach (['Weekly Jam', 'Old Draft Night', 'Old Called Off', 'Old Asked Night'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $m[1]);
        }
    }

    /** ?graphic= draws the fifty newest past events, and says when there are more. */
    public function test_graphic_draws_fifty_past_events_and_says_there_are_more(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');
        $pastUrl = '/'.$role->subdomain.'?graphic=true';
        for ($i = 1; $i <= 51; $i++) {
            $this->createEvent($role, ['name' => 'Old Night '.$i, 'creator_role_id' => $role->id, 'starts_at' => now()->subDays(10 + $i)]);
        }

        $html = $this->get($pastUrl)->assertOk()->getContent();
        $this->assertSame(1, preg_match('/pastEvents: (\[.*?\]),\n/', $html, $m));
        $this->assertCount(50, json_decode($m[1], true));
        $this->assertStringContainsString('hasMorePastEvents: true,', $html);
        $this->assertStringNotContainsString('Old Night 51"', $m[1]);

        Event::where('name', 'Old Night 51')->delete();
        $this->assertStringContainsString('hasMorePastEvents: false,', $this->get($pastUrl)->assertOk()->getContent());
    }

    /**
     * An unlisted event a visitor's session has unlocked (event_password_{id}, which the password
     * form writes) is drawn for that visitor on ?graphic=, in the month and among the past events.
     */
    public function test_graphic_draws_an_unlisted_event_this_session_unlocked(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');
        $day = now()->addMonth()->startOfMonth()->addDays(10)->setTime(12, 0);
        $coming = $this->createEvent($role, ['name' => 'Unlisted Coming', 'creator_role_id' => $role->id, 'starts_at' => $day->copy(), 'is_private' => true]);
        $past = $this->createEvent($role, ['name' => 'Unlisted Past', 'creator_role_id' => $role->id, 'starts_at' => now()->subDays(20), 'is_private' => true]);
        $url = '/'.$role->subdomain.'?graphic=true&month='.$day->month.'&year='.$day->year;

        $drawn = $this->graphic($url);
        $this->assertStringNotContainsString('Unlisted Coming', $drawn['month']);
        $this->assertStringNotContainsString('Unlisted Past', $drawn['past']);
        $this->withSession(['event_password_'.$coming->id => true, 'event_password_'.$past->id => true]);
        $drawn = $this->graphic($url);
        $this->assertStringContainsString('Unlisted Coming', $drawn['month']);
        $this->assertStringContainsString('Unlisted Past', $drawn['past']);
    }

    /**
     * The carousel links each of its events, which asks for the event's creator: loaded with the
     * events in one query, not one query an event (QueryGuard fails the request otherwise).
     */
    public function test_the_carousel_loads_its_events_creators_at_once(): void
    {
        $venue = $this->createRole($this->createOwner(), 'venue');
        foreach (['bbbbbbbbbb1', 'bbbbbbbbbb2', 'bbbbbbbbbb3'] as $i => $video) {
            $band = $this->createRole($this->createOwner(), 'talent', ['youtube_links' => json_encode([['url' => 'https://www.youtube.com/watch?v='.$video, 'name' => 'Live']])]);
            $event = $this->createEvent($band, ['name' => 'Carousel Night '.$i, 'creator_role_id' => $band->id, 'starts_at' => now()->addDays(5 + $i)]);
            $event->roles()->attach($venue->id, ['is_accepted' => true]);
        }

        $this->get('/'.$venue->subdomain)->assertOk()->assertSee('bbbbbbbbbb1', false)->assertSee('bbbbbbbbbb3', false);
    }

    /** The videos carousel is a venue's and a curator's: a talent page does not carry its guests' videos. */
    public function test_a_talent_page_has_no_videos_carousel(): void
    {
        $band = $this->createRole($this->createOwner(), 'talent', ['name' => 'Host Band']);
        $guest = $this->createRole($this->createOwner(), 'talent', ['name' => 'Guest Band', 'youtube_links' => json_encode([['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'name' => 'Live']])]);
        $event = $this->createEvent($band, ['name' => 'Shared Bill', 'creator_role_id' => $band->id, 'starts_at' => now()->addDays(5)]);
        $event->roles()->attach($guest->id, ['is_accepted' => true]);
        $curator = $this->createRole($this->createOwner(), 'curator');
        $event->roles()->attach($curator->id, ['is_accepted' => true]);

        $this->get('/'.$curator->subdomain)->assertOk()->assertSee('dQw4w9WgXcQ', false);
        $this->get('/'.$band->subdomain)->assertOk()->assertDontSee('dQw4w9WgXcQ', false);
    }

    /**
     * A venue's videos carousel draws the coming events it accepted whose performers have videos,
     * and for a visitor never one it was only asked to list, a draft, an unlisted, a cancelled, a
     * password or a past one.
     */
    public function test_the_carousel_draws_only_what_a_visitor_may_see(): void
    {
        $venue = $this->createRole($this->createOwner(), 'venue');
        $videos = ['shown' => 'aaaaaaaaaa1', 'asked' => 'aaaaaaaaaa2', 'draft' => 'aaaaaaaaaa3', 'unlisted' => 'aaaaaaaaaa4',
            'cancelled' => 'aaaaaaaaaa5', 'locked' => 'aaaaaaaaaa6', 'past' => 'aaaaaaaaaa7'];
        $attrs = ['asked' => [], 'draft' => ['is_draft' => true], 'unlisted' => ['is_private' => true], 'cancelled' => ['is_cancelled' => true],
            'locked' => ['event_password' => 'opensesame'], 'past' => ['starts_at' => now()->subDays(5)], 'shown' => []];
        foreach ($videos as $key => $video) {
            $band = $this->createRole($this->createOwner(), 'talent', ['youtube_links' => json_encode([['url' => 'https://www.youtube.com/watch?v='.$video, 'name' => 'Live']])]);
            $event = $this->createEvent($band, $attrs[$key] + ['name' => 'Band Night '.$key, 'creator_role_id' => $band->id, 'starts_at' => now()->addDays(5)]);
            $event->roles()->attach($venue->id, ['is_accepted' => $key === 'asked' ? null : true]);
        }

        $html = $this->get('/'.$venue->subdomain)->assertOk()->getContent();
        $this->assertStringContainsString($videos['shown'], $html);
        foreach (array_diff_key($videos, ['shown' => 1]) as $key => $video) {
            $this->assertStringNotContainsString($video, $html, $key);
        }
    }

    /**
     * The event page's more events, for a visitor browsing a category, look further down the
     * schedule's list than the plain twenty, so a category whose events come later still has some.
     */
    public function test_more_events_in_a_category_look_further_down_the_list(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');
        $first = $this->createEvent($role, ['name' => 'Opening Night', 'creator_role_id' => $role->id, 'starts_at' => now()->addDays(1)]);
        for ($i = 2; $i <= 26; $i++) {
            $this->createEvent($role, ['name' => 'Plain Night '.$i, 'creator_role_id' => $role->id, 'starts_at' => now()->addDays($i)]);
        }
        $this->createEvent($role, ['name' => 'Late Category Night', 'creator_role_id' => $role->id, 'starts_at' => now()->addDays(30), 'category_id' => 5]);

        $this->get('/'.$role->subdomain.'/'.$first->slug.'?category=5')->assertOk()->assertSee('Late Category Night');
    }

    /** On a series' dated page the visitor's own tickets are the ones for that date. */
    public function test_a_dated_page_links_the_tickets_for_that_date(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');
        $buyer = $this->createOwner();
        $event = $this->createRecurringEvent($role, ['name' => 'Daily Class', 'creator_role_id' => $role->id, 'starts_at' => now()->addDays(1)->setTime(12, 0)]);
        $first = now()->addDays(3)->format('Y-m-d');
        $second = now()->addDays(4)->format('Y-m-d');
        $this->createSale($event, $role, ['user_id' => $buyer->id, 'event_date' => $first, 'secret' => str_repeat('a', 32)]);
        $this->createSale($event, $role, ['user_id' => $buyer->id, 'event_date' => $second, 'secret' => str_repeat('b', 32)]);
        $this->createSale($event, $role, ['user_id' => $buyer->id, 'event_date' => $first, 'secret' => str_repeat('c', 32), 'is_deleted' => true]);

        $html = $this->actingAs($buyer)->get('/'.$role->subdomain.'/'.$event->slug.'?date='.$first)->assertOk()->getContent();
        $this->assertStringContainsString(str_repeat('a', 32), $html);
        $this->assertStringNotContainsString(str_repeat('b', 32), $html);
        $this->assertStringNotContainsString(str_repeat('c', 32), $html, 'a deleted sale');
    }

    /** The undated page of a series with no day left claims no tickets for the days gone by. */
    public function test_a_finished_series_claims_no_tickets(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');
        $buyer = $this->createOwner();
        $event = $this->createRecurringEvent($role, [
            'name' => 'Old Daily Class', 'creator_role_id' => $role->id, 'starts_at' => now()->subDays(30)->setTime(12, 0),
            'recurring_end_type' => 'on_date', 'recurring_end_value' => now()->subDays(20)->format('Y-m-d'),
        ]);
        $this->createSale($event, $role, ['user_id' => $buyer->id, 'event_date' => now()->subDays(25)->format('Y-m-d'), 'secret' => str_repeat('e', 32)]);

        $this->actingAs($buyer)->get('/'.$role->subdomain.'/'.$event->slug)->assertOk()->assertDontSee(str_repeat('e', 32), false);
    }

    /**
     * A ticket bought under the visitor's address, not their account, is theirs on the page once
     * the account has proved that address; never for an account that has not.
     */
    public function test_a_ticket_bought_under_the_visitors_address_needs_a_verified_account(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');
        $event = $this->createEvent($role, ['name' => 'Gala', 'creator_role_id' => $role->id, 'starts_at' => now()->addDays(3)]);
        $buyer = $this->createOwner();
        $this->createSale($event, $role, ['email' => $buyer->email, 'secret' => str_repeat('d', 32)]);

        $this->actingAs($buyer)->get('/'.$role->subdomain.'/'.$event->slug)->assertOk()->assertSee(str_repeat('d', 32), false);
        $buyer->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($buyer->fresh())->get('/'.$role->subdomain.'/'.$event->slug)->assertDontSee(str_repeat('d', 32), false);
    }

    /** Public reviews are a Pro feature: a free hosted schedule that publishes them shows none. */
    public function test_a_free_schedule_shows_no_public_reviews(): void
    {
        $role = $this->createFreeRole(null, 'talent', ['feedback_enabled' => true, 'feedback_public' => true]);
        $this->assertFalse($role->isPro(), 'sanity check');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'Reviewed Night', 'starts_at' => now()->subDays(3)]);
        $sale = $this->createSale($event, $role, ['email' => 'fan@gmail.com']);
        EventFeedback::create(['event_id' => $event->id, 'sale_id' => $sale->id, 'event_date' => $sale->event_date, 'rating' => 5, 'comment' => 'Best night out all year']);

        $html = $this->get('/'.$role->subdomain.'/'.$event->slug)->assertOk()->getContent();
        $this->assertStringContainsString('Reviewed Night', $html);
        $this->assertStringNotContainsString('Best night out all year', $html);
    }

    /** The installation's admins get past a password event's prompt, as the schedule's own people do. */
    public function test_an_admin_gets_past_the_password_prompt(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');
        $event = $this->createEvent($role, ['name' => 'Locked Night', 'creator_role_id' => $role->id, 'event_password' => 'opensesame']);
        $url = '/'.$role->subdomain.'/'.$event->slug;

        $this->get($url)->assertOk()->assertViewIs('event.password-prompt');
        $this->actingAs($this->createOwner(true))->get($url)->assertOk()->assertViewIs('event.show-guest');
    }

    /** A series' dated page shows the reviews of that date. */
    public function test_a_dated_page_shows_that_dates_reviews(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['feedback_enabled' => true, 'feedback_public' => true]);
        $event = $this->createRecurringEvent($role, ['name' => 'Daily Class', 'creator_role_id' => $role->id, 'starts_at' => now()->subDays(10)->setTime(12, 0)]);
        $first = now()->subDays(5)->format('Y-m-d');
        foreach ([[$first, 'Great Tuesday class'], [now()->subDays(4)->format('Y-m-d'), 'Great Wednesday class']] as [$date, $comment]) {
            $sale = $this->createSale($event, $role, ['email' => 'fan'.$date.'@gmail.com', 'event_date' => $date]);
            EventFeedback::create(['event_id' => $event->id, 'sale_id' => $sale->id, 'event_date' => $date, 'rating' => 5, 'comment' => $comment]);
        }

        $this->get('/'.$role->subdomain.'/'.$event->slug.'?date='.$first)->assertOk()
            ->assertSee('Great Tuesday class')->assertDontSee('Great Wednesday class');
    }

    /** An event that turned feedback off shows no reviews, though its schedule publishes them. */
    public function test_an_event_with_feedback_off_shows_no_reviews(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['feedback_enabled' => true, 'feedback_public' => true]);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'Quiet Night', 'starts_at' => now()->subDays(3), 'feedback_enabled' => false]);
        $sale = $this->createSale($event, $role, ['email' => 'fan@gmail.com']);
        EventFeedback::create(['event_id' => $event->id, 'sale_id' => $sale->id, 'event_date' => $sale->event_date, 'rating' => 5, 'comment' => 'Best night out all year']);

        $html = $this->get('/'.$role->subdomain.'/'.$event->slug)->assertOk()->getContent();
        $this->assertStringContainsString('Quiet Night', $html);
        $this->assertStringNotContainsString('Best night out all year', $html);
    }

    /**
     * An event page loads the fonts of its venue and of its claimed performers, not of a
     * placeholder performer; the schedule page loads its own.
     */
    public function test_an_event_page_loads_its_venue_and_performers_fonts(): void
    {
        $band = $this->createRole($this->createOwner(), 'talent', ['font_family' => 'Abel']);
        $venue = $this->createRole($this->createOwner(), 'venue', ['font_family' => 'Acme']);
        $placeholder = $this->placeholder();
        $placeholder->forceFill(['font_family' => 'Alef'])->save();
        $event = $this->createEvent($band, ['name' => 'Font Night', 'creator_role_id' => $band->id]);
        $event->roles()->attach($venue->id, ['is_accepted' => true]);
        $event->roles()->attach($placeholder->id, ['is_accepted' => true]);

        $this->get('/'.$band->subdomain.'/'.$event->slug)->assertOk()
            ->assertSee('vendor/fonts/Abel/font.css', false)
            ->assertSee('vendor/fonts/Acme/font.css', false)
            ->assertDontSee('vendor/fonts/Alef/font.css', false);
        $this->get('/'.$venue->subdomain)->assertOk()->assertSee('vendor/fonts/Acme/font.css', false)->assertDontSee('vendor/fonts/Abel/font.css', false);
    }

    /** ?graphic='s grid starts on the schedule's first day of the week, a Saturday before a Sunday the first. */
    public function test_graphic_starts_the_grid_on_the_schedules_first_day_of_the_week(): void
    {
        $first = now('UTC')->addMonth()->startOfMonth();
        while ($first->dayOfWeek !== 0) {
            $first->addMonth();
        }
        $role = $this->createRole($this->createOwner(), 'talent', ['timezone' => 'UTC', 'first_day_of_week' => 6]);
        $this->createEvent($role, ['name' => 'Saturday Before Set', 'creator_role_id' => $role->id, 'starts_at' => $first->copy()->subDay()->setTime(12, 0)->format('Y-m-d H:i:s')]);

        $this->assertStringContainsString('Saturday Before Set', $this->graphic('/'.$role->subdomain.'?graphic=true&month='.$first->month.'&year='.$first->year)['month']);
    }

    /** The poll celebration script loads for an active poll on an event the schedule accepted, not one it was asked to list. */
    public function test_the_poll_script_loads_only_for_an_accepted_events_poll(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');
        $venue = $this->createRole($this->createOwner(), 'venue');
        $asked = $this->createEvent($venue, ['name' => 'Asked Poll Night', 'creator_role_id' => $venue->id, 'starts_at' => now()->addDays(3)]);
        $asked->roles()->attach($role->id, ['is_accepted' => null]);
        EventPoll::create(['event_id' => $asked->id, 'question' => 'Encore?', 'options' => ['Yes', 'No'], 'is_active' => true]);

        $this->get('/'.$role->subdomain)->assertOk()->assertDontSee('poll-confetti.js', false);
        $asked->roles()->updateExistingPivot($role->id, ['is_accepted' => true]);
        $this->get('/'.$role->subdomain)->assertOk()->assertSee('poll-confetti.js', false);
    }

    /** The event page's more events stay inside the sub-schedule the visitor is browsing (?schedule=). */
    public function test_more_events_stay_inside_the_sub_schedule(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');
        $jazz = $this->createGroup($role, ['name' => 'Jazz Nights', 'slug' => 'jazz']);
        $folk = $this->createGroup($role, ['name' => 'Folk Nights', 'slug' => 'folk']);
        $in = function (string $name, int $days, $group) use ($role) {
            $event = $this->createEvent($role, ['name' => $name, 'creator_role_id' => $role->id, 'starts_at' => now()->addDays($days)]);
            $event->roles()->updateExistingPivot($role->id, ['group_id' => $group->id]);

            return $event;
        };
        $first = $in('Jazz Opener', 1, $jazz);
        $in('Jazz Follow Up', 2, $jazz);
        $in('Folk Follow Up', 3, $folk);

        $this->get('/'.$role->subdomain.'/'.$first->slug.'?schedule=jazz')->assertOk()
            ->assertSee('Jazz Follow Up')->assertDontSee('Folk Follow Up');
    }

    /** On a free hosted schedule, an event page stops offering to add a photo at the plan's limit. */
    public function test_the_add_photo_button_goes_at_the_photo_limit(): void
    {
        $role = $this->createFreeRole(null, 'talent', ['fan_photos_enabled' => true]);
        $event = $this->createEvent($role, ['name' => 'Photo Night', 'creator_role_id' => $role->id, 'fan_photos_enabled' => true, 'starts_at' => now()->subDays(2)]);
        for ($i = 0; $i < 24; $i++) {
            EventPhoto::create(['event_id' => $event->id, 'photo_url' => 'p'.$i.'.jpg', 'is_approved' => true]);
        }
        $url = '/'.$role->subdomain.'/'.$event->slug;

        $this->get($url)->assertOk()->assertSee(__('messages.add_photo'));
        EventPhoto::create(['event_id' => $event->id, 'photo_url' => 'p24.jpg', 'is_approved' => true]);
        $this->get($url)->assertOk()->assertDontSee(__('messages.add_photo'));
    }

    /**
     * ?graphic= on the schedule page still asks for the schedule's next events, which title it
     * ("Upcoming Events"), though the month it draws is its own query.
     */
    public function test_the_graphic_page_is_titled_by_the_schedules_next_events(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['name' => 'Titled Band']);
        $this->createEvent($role, ['name' => 'Coming Soon Gig', 'creator_role_id' => $role->id, 'starts_at' => now()->addDays(3)]);

        $this->get('/'.$role->subdomain.'?graphic=true')->assertOk()
            ->assertSee('<title>'.e(GuestSeo::scheduleTitle($role->fresh(), true)).'</title>', false);
    }

    /** Public reviews are listed newest first. */
    public function test_public_reviews_are_newest_first(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['feedback_enabled' => true, 'feedback_public' => true]);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'Reviewed Night', 'starts_at' => now()->subDays(3)]);
        foreach ([['Older praise here', 2], ['Newer praise here', 1]] as [$comment, $daysAgo]) {
            $sale = $this->createSale($event, $role, ['email' => 'fan'.$daysAgo.'@gmail.com']);
            $feedback = EventFeedback::create(['event_id' => $event->id, 'sale_id' => $sale->id, 'event_date' => $sale->event_date, 'rating' => 5, 'comment' => $comment]);
            $feedback->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
        }

        $html = $this->get('/'.$role->subdomain.'/'.$event->slug)->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'Older praise here'), strpos($html, 'Newer praise here'));
    }

    /** ?graphic= draws the whole grid: the days of the month before that start the first week. */
    public function test_graphic_draws_the_days_before_the_first_of_the_month(): void
    {
        $first = now('UTC')->addMonths(2)->startOfMonth();
        $role = $this->createRole($this->createOwner(), 'talent', ['timezone' => 'UTC', 'first_day_of_week' => ($first->dayOfWeek + 1) % 7]);
        $this->createEvent($role, [
            'name' => 'Eve Of Month Set',
            'creator_role_id' => $role->id,
            'starts_at' => $first->copy()->subDay()->setTime(12, 0)->format('Y-m-d H:i:s'),
        ]);

        $this->assertStringContainsString('Eve Of Month Set', $this->graphic('/'.$role->subdomain.'?graphic=true&month='.$first->month.'&year='.$first->year)['month']);
    }

    /** With no event to come, the creator named is the one behind the event listed first. */
    public function test_a_placeholder_with_only_past_events_names_who_listed_it_first(): void
    {
        $placeholder = $this->placeholder();
        foreach ([['First Lister Hall', 40], ['Second Lister Hall', 10]] as [$name, $daysAgo]) {
            $venue = $this->createRole($this->createOwner(), 'venue', ['name' => $name]);
            $event = $this->createEvent($venue, ['name' => $name.' Show', 'creator_role_id' => $venue->id, 'starts_at' => now()->subDays($daysAgo)]);
            $event->forceFill(['created_at' => now()->subDays($daysAgo + 1)])->save();
            $event->roles()->attach($placeholder->id, ['is_accepted' => true]);
        }

        $html = $this->get('/'.$placeholder->subdomain)->assertOk()->getContent();
        $this->assertStringContainsString(e(__('messages.claim_strip_title', ['schedule' => 'First Lister Hall'])), $html);
        $this->assertStringNotContainsString(e(__('messages.claim_strip_title', ['schedule' => 'Second Lister Hall'])), $html);
    }
}
