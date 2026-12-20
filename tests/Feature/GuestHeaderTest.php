<?php

namespace Tests\Feature;

use App\Queries\Events\UpcomingEvents;
use App\Services\GuestPages\GuestHeader;
use App\Services\Schedules\ScheduleSelling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The header of a schedule's public page (role/partials/headers/banner).
 *
 * It was two hand-copied bodies, one for a phone and one for a laptop, in which Follow was one of
 * six look-alike buttons and nothing said how much was on. It is drawn once now: one main button
 * beside the logo, a line of facts, the list's own tools in grey, and a slim bar that follows the
 * visitor down the page. These hold the rules a redesign would otherwise lose without anyone
 * seeing it happen: which button leads, what the facts may and may not say, and that the ids the
 * list's script and owners' custom CSS depend on are still there.
 */
class GuestHeaderTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function page($role, string $query = ''): string
    {
        return $this->get('/'.$role->subdomain.$query)->assertOk()->getContent();
    }

    /** The header's card alone, so nothing else on the page can satisfy an assertion about it. */
    private function header(string $html): string
    {
        $this->assertSame(1, preg_match('~<div id="gp-header".*?</header>~s', $html, $m), 'the page has one header card');

        return $m[0];
    }

    private function part(string $header, string $class): string
    {
        return preg_match('~<(div|ul) class="'.preg_quote($class, '~').'">(.*?)</\1>~s', $header, $m) ? $m[2] : '';
    }

    public function test_the_facts_say_where_and_how_much_is_on(): void
    {
        $venue = $this->createRole($this->createOwner(), 'venue', ['address1' => '12 Main St', 'city' => 'Springfield']);
        foreach (range(1, 3) as $i) {
            $this->createEvent($venue, ['name' => 'Show '.$i]);
        }

        $facts = $this->part($this->header($this->page($venue)), 'gk-head-facts');

        $this->assertStringContainsString('<b>3</b> upcoming events', $facts);
        // A venue's place is its address, and it still opens a map.
        $this->assertMatchesRegularExpression('~<a href="https://www\.google\.com/maps/search/[^"]+"[^>]*>12 Main St~', $facts);

        // An act says where it is based, as plain text: there is no address to open.
        $act = $this->createRole($this->createOwner(), 'talent', ['city' => 'Shelbyville']);
        $actFacts = $this->part($this->header($this->page($act)), 'gk-head-facts');
        $this->assertStringContainsString('<span>Shelbyville</span>', $actFacts);
        $this->assertStringNotContainsString('google.com/maps', $actFacts);
        $this->assertStringNotContainsString('upcoming event', $actFacts, 'nothing coming up is not a fact worth a line');
    }

    public function test_the_count_is_the_real_number_and_takes_the_owners_word(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');

        $this->assertNull(GuestHeader::upcomingFact($role, 0));
        $this->assertSame('1 upcoming event', GuestHeader::upcomingFact($role, 1));
        $this->assertSame('50 upcoming events', GuestHeader::upcomingFact($role, GuestHeader::UPCOMING_CAP));

        $role->custom_labels = ['events' => ['value' => 'Classes']];
        $this->assertSame('12 Classes', GuestHeader::upcomingFact($role, 12));
    }

    /**
     * The page lists fifty events, and the header said "50+" whenever that list came back full
     * (a customer asked for the number, 2026-12). Past the list it is counted under the list's
     * own rules: one-offs that are coming, a running series once, never a draft or a past one.
     */
    public function test_a_schedule_with_more_than_the_list_holds_says_how_many(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        foreach (range(1, GuestHeader::UPCOMING_CAP + 2) as $i) {
            $this->createEvent($role, ['name' => 'Night '.$i, 'starts_at' => now()->addDays($i)->setTime(12, 0)->format('Y-m-d H:i:s')]);
        }
        $this->createRecurringEvent($role, ['name' => 'Every Day', 'starts_at' => now()->subDays(3)->setTime(12, 0)->format('Y-m-d H:i:s')]);
        $this->createEvent($role, ['name' => 'Not Yet', 'is_draft' => true]);
        $this->createEvent($role, ['name' => 'Gone', 'starts_at' => now()->subDays(5)->format('Y-m-d H:i:s')]);

        $facts = $this->part($this->header($this->page($role)), 'gk-head-facts');
        $this->assertStringContainsString('53 upcoming events', preg_replace('/\s+/', ' ', strip_tags($facts)));
        $this->assertStringNotContainsString('50+', $facts);
        $this->assertSame(GuestHeader::UPCOMING_CAP + 3, GuestHeader::upcomingCount($role, null, range(1, GuestHeader::UPCOMING_CAP)));
        $this->assertSame(7, GuestHeader::upcomingCount($role, null, range(1, 7)), 'a list that is not full is its own count');
    }

    /**
     * A visitor who opens a venue from a curator's list can go back to it (a customer, 2026-12):
     * the list's links carry ?from=<curator>, and the venue's header offers the way back. The
     * address is anybody's to type, so the link is drawn only for a live, listed curator that
     * has an accepted event of this venue on its own list.
     */
    /**
     * A venue whose own custom domain sits under a curator's (babity.valley.test under
     * valley.test) lives on that curator's site, so its page offers the way back to a visitor who
     * came straight in, with no ?from= (the same curator, 2026-12). Only the parent domain counts,
     * both domains must be live, and the curator must still list one of the venue's events.
     */
    public function test_a_venue_on_a_curators_domain_offers_the_way_back_to_everyone(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue', ['name' => 'Babity']);
        $curator = $this->createRole($owner, 'curator', ['name' => 'Valley Live', 'subdomain' => 'valleylive']);
        $event = $this->createEvent($venue, ['name' => 'Flora']);
        $event->roles()->attach($curator->id, ['is_accepted' => true]);

        $live = ['custom_domain_mode' => 'direct', 'custom_domain_status' => 'active'];
        DB::table('roles')->where('id', $curator->id)->update(['custom_domain_host' => 'valley.test'] + $live);
        DB::table('roles')->where('id', $venue->id)->update(['custom_domain_host' => 'babity.valley.test'] + $live);

        $this->assertSame($curator->id, GuestHeader::cameFrom($venue->fresh(), null)?->id);
        $this->assertSame($curator->id, GuestHeader::cameFrom($venue->fresh(), '')?->id);

        // Not while the venue's domain is still being set up.
        DB::table('roles')->where('id', $venue->id)->update(['custom_domain_status' => 'pending']);
        $this->assertNull(GuestHeader::cameFrom($venue->fresh(), null));
        DB::table('roles')->where('id', $venue->id)->update(['custom_domain_status' => 'active']);

        // Not once the curator no longer lists any of the venue's events.
        $event->roles()->updateExistingPivot($curator->id, ['is_accepted' => false]);
        $this->assertNull(GuestHeader::cameFrom($venue->fresh(), null));
        $event->roles()->updateExistingPivot($curator->id, ['is_accepted' => true]);

        // A venue on an address of its own names nobody.
        DB::table('roles')->where('id', $venue->id)->update(['custom_domain_host' => 'babity.test']);
        $this->assertNull(GuestHeader::cameFrom($venue->fresh(), null));
    }

    public function test_a_venue_opened_from_a_curators_list_offers_the_way_back(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue', ['name' => 'Narbata']);
        $curator = $this->createRole($owner, 'curator', ['name' => 'Valley Live', 'subdomain' => 'valleylive']);
        $event = $this->createEvent($venue, ['name' => 'Flora']);
        $event->roles()->attach($curator->id, ['is_accepted' => true]);

        $header = $this->header($this->page($venue, '?from=valleylive'));
        $this->assertStringContainsString('<a href="'.$curator->getGuestUrl().'" class="gk-came-from" v-pre>', $header);
        $this->assertStringContainsString('<bdi>Valley Live</bdi>', $header);
        $this->assertStringContainsString(str_replace('__N__', '<bdi>Valley Live</bdi>', e(__('messages.back_to_name', ['name' => '__N__']))), $header, 'it says Back to, with the name');
        $this->assertSame('Valley Live', GuestHeader::cameFrom($venue, 'ValleyLive ')?->name, 'case and spaces are forgiven');

        // Nothing without the word, for a curator that does not list this venue, for one that
        // declined its event, for a schedule that is not a curator, an unlisted or a deleted one,
        // and for the page itself.
        $this->assertStringNotContainsString('gk-came-from', $this->header($this->page($venue)));
        $stranger = $this->createRole($this->createOwner(), 'curator', ['subdomain' => 'stranger']);
        $this->assertNull(GuestHeader::cameFrom($venue, 'stranger'));
        $this->assertStringNotContainsString('gk-came-from', $this->header($this->page($venue, '?from=stranger')));
        // ?via= is a promoter's code on these pages (PromoterLinks), never the way back.
        $this->assertStringNotContainsString('gk-came-from', $this->header($this->page($venue, '?via=valleylive')));
        // An event a visitor may not see does not make the link: it would say the event exists.
        $hidden = $this->createRole($this->createOwner(), 'curator', ['subdomain' => 'hidden']);
        $private = $this->createEvent($venue, ['name' => 'Private', 'is_private' => true]);
        $private->roles()->attach($hidden->id, ['is_accepted' => true]);
        $this->assertNull(GuestHeader::cameFrom($venue, 'hidden'));
        $declined = $this->createRole($this->createOwner(), 'curator', ['subdomain' => 'declined']);
        $event->roles()->attach($declined->id, ['is_accepted' => false]);
        $this->assertNull(GuestHeader::cameFrom($venue, 'declined'));
        $act = $this->createRole($owner, 'talent', ['subdomain' => 'anact']);
        $event->roles()->attach($act->id, ['is_accepted' => true]);
        $this->assertNull(GuestHeader::cameFrom($venue, 'anact'));
        $curator->forceFill(['is_unlisted' => true])->save();
        $this->assertNull(GuestHeader::cameFrom($venue, 'valleylive'));
        $curator->forceFill(['is_unlisted' => false, 'is_deleted' => true])->save();
        $this->assertNull(GuestHeader::cameFrom($venue, 'valleylive'));
        $this->assertNull(GuestHeader::cameFrom($venue, $venue->subdomain));
        $this->assertNull(GuestHeader::cameFrom($venue, ['valleylive']));

        // The curator's own list sends the word; a venue's list does not.
        $curator->forceFill(['is_deleted' => false])->save();
        $this->assertStringContainsString('backFrom: "valleylive",', $this->page($curator));
        $this->assertStringContainsString('backFrom: "",', $this->page($venue));
        $this->assertStringContainsString(':href="scheduleLink(event.venue_guest_url)"', file_get_contents(resource_path('views/role/partials/guest-row.blade.php')));
    }

    public function test_no_follower_figure_is_on_the_page(): void
    {
        // A place and an event, so the facts line is drawn: a schedule with neither has no line
        // for a follower count to be on, and this would pass whatever the header did.
        $role = $this->createRole($this->createOwner(), 'venue', ['address1' => '12 Main St', 'city' => 'Springfield']);
        $this->createEvent($role);
        foreach (range(1, 30) as $i) {
            $this->createOwner()->roles()->attach($role->id, ['level' => 'follower', 'created_at' => now()]);
        }
        $this->assertSame(30, $role->followers()->count(), 'fixture: thirty people follow this schedule');

        $html = $this->page($role);

        $this->assertStringContainsString('<b>1</b> upcoming event', $this->part($this->header($html), 'gk-head-facts'), 'fixture: the facts line is on the page');
        $this->assertDoesNotMatchRegularExpression('~\b30\s*(\+\s*)?followers?\b~i', $html);
        $this->assertDoesNotMatchRegularExpression('~\d\s*followers?\b~i', $this->header($html));
    }

    public function test_follow_is_the_one_main_button_and_stands_beside_the_logo(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['accept_requests' => true]);

        $header = $this->header($this->page($role));

        $this->assertSame(1, substr_count($header, 'gk-btn-primary'), 'one button in the schedule\'s colour');
        $this->assertMatchesRegularExpression('~<div class="gk-head-actions">.*?<button type="button"\s+data-follow-trigger[^>]*class="gk-btn gk-btn-primary\s+gk-head-follow"~s', $header);
        // What else a visitor may do is the second row, under the description.
        $rest = $this->part($header, 'gk-head-more-actions');
        $this->assertStringContainsString('>Submit event</a>', $rest);
        $this->assertStringNotContainsString('data-follow-trigger', $rest);
    }

    public function test_book_a_time_leads_where_there_are_appointments_and_follow_steps_back(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent');
        $this->createAppointmentType($role);
        $this->assertTrue((new ScheduleSelling($role->fresh()))->hasBookableAppointments(), 'fixture: this schedule takes appointments');

        $header = $this->header($this->page($role));

        $this->assertSame(1, substr_count($header, 'gk-btn-primary'));
        $this->assertMatchesRegularExpression('~<div class="gk-head-actions">.*?<a href="[^"]+" class="gk-btn gk-btn-primary ">[^<]*Book~s', $header);
        $this->assertMatchesRegularExpression('~data-follow-trigger[^>]*class="gk-btn gk-btn-secondary\s+gk-head-follow"~s', $this->part($header, 'gk-head-more-actions'));
    }

    public function test_a_schedule_with_nothing_else_to_offer_has_no_second_row(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['accept_requests' => false]);

        $this->assertStringNotContainsString('gk-head-more-actions', $this->header($this->page($role)));
    }

    public function test_a_follower_is_told_so_and_a_member_gets_manage(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $follower = $this->createOwner();
        $follower->roles()->attach($role->id, ['level' => 'follower', 'created_at' => now()]);

        $asFollower = $this->header($this->actingAs($follower)->get('/'.$role->subdomain)->assertOk()->getContent());
        // Among the facts, where it takes no room from the buttons on a phone.
        $this->assertStringContainsString('<li class="gk-head-fact gk-head-following">', $this->part($asFollower, 'gk-head-facts'));
        $this->assertStringNotContainsString('data-follow-trigger', $asFollower);
        $this->assertStringNotContainsString('gk-head-manage', $asFollower);

        $asOwner = $this->header($this->actingAs($owner)->get('/'.$role->subdomain)->assertOk()->getContent());
        // Manage is drawn twice and the stylesheet shows one: beside the main button on a laptop,
        // in the second row on a phone, where three buttons do not fit beside a logo.
        $this->assertSame(1, preg_match_all('~<a href="[^"]+" class="gk-btn gk-btn-quiet gk-head-manage gk-head-manage-desk">~', $this->part($asOwner, 'gk-head-actions')));
        $this->assertSame(1, preg_match_all('~<a href="[^"]+" class="gk-btn gk-btn-secondary gk-head-manage-phone">~', $asOwner));
        $this->assertStringNotContainsString('gk-head-following', $asOwner);
        $this->assertStringNotContainsString('data-follow-trigger', $asOwner);
    }

    public function test_the_lists_tools_keep_their_ids_and_say_which_view_is_on(): void
    {
        $list = $this->createRole($this->createOwner(), 'venue', ['event_layout' => 'list']);
        $calendar = $this->createRole($this->createOwner(), 'venue', ['event_layout' => 'calendar']);
        // A sub-schedule each, so there is something to filter (GuestHeader::offersFilters()).
        $this->createGroup($list);
        $this->createGroup($calendar);

        foreach ([[$list, '', 'list'], [$calendar, '', 'calendar'], [$list, '?layout=calendar', 'calendar']] as [$role, $query, $on]) {
            $header = $this->header($this->page($role, $query));
            $off = $on === 'list' ? 'calendar' : 'list';

            $this->assertMatchesRegularExpression('~id="toggle-'.$on.'-btn" class="gk-head-seg-btn" aria-pressed="true"~', $header, $on.' is pressed');
            $this->assertMatchesRegularExpression('~id="toggle-'.$off.'-btn" class="gk-head-seg-btn" aria-pressed="false"~', $header);
            // role/partials/calendar finds each of these by id, and wires a click to each.
            foreach (['hero-filters-btn', 'hero-filters-btn-mobile', 'hero-filters-badge', 'hero-filters-badge-mobile'] as $id) {
                $this->assertSame(1, substr_count($header, 'id="'.$id.'"'), $id);
            }
            // Grey: the filter and the switch carry no colour of the schedule's.
            $this->assertStringNotContainsString('style="border-color', $header);
        }
    }

    /**
     * Filter events is offered where there is something to filter: events in more than one
     * place or category, sub-schedules, enough events to search, or a filter already in the
     * address. A venue's own small page held a search box and nothing else behind it, and a
     * customer pressed it looking for the filters the curator's page has (2026-12).
     */
    public function test_filter_events_is_offered_only_where_there_is_something_to_filter(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        foreach (range(1, 3) as $i) {
            $this->createEvent($venue, ['name' => 'Night '.$i]);
        }
        $this->assertStringNotContainsString('id="hero-filters-btn"', $this->header($this->page($venue)), 'three events, one night, one place');
        $this->assertStringContainsString('id="hero-filters-btn"', $this->header($this->page($venue, '?category=jazz')), 'a filter in the address can be taken off');

        // Two nights: the When filter has something to narrow.
        $twoNights = $this->createRole($owner, 'venue');
        $this->createEvent($twoNights, ['name' => 'First']);
        $this->createEvent($twoNights, ['name' => 'Second', 'starts_at' => now()->addDays(8)->setTime(12, 0)->format('Y-m-d H:i:s')]);
        $this->assertStringContainsString('id="hero-filters-btn"', $this->header($this->page($twoNights)));

        // One weekly class: one row in the page's list, weeks of nights in the visitor's.
        $weekly = $this->createRole($owner, 'venue');
        $this->createRecurringEvent($weekly, ['name' => 'Weekly', 'days_of_week' => '0010000']);
        $this->assertStringContainsString('id="hero-filters-btn"', $this->header($this->page($weekly)));

        // Two categories among the coming events.
        $this->createEvent($venue, ['name' => 'Night 4', 'category_id' => 2]);
        $this->assertStringContainsString('id="hero-filters-btn"', $this->header($this->page($venue)));

        // Two places, on a curator's list.
        $curator = $this->createRole($owner, 'curator');
        foreach ([$this->createRole($owner, 'venue'), $this->createRole($owner, 'venue')] as $place) {
            $event = $this->createEvent($curator, ['name' => 'At '.$place->subdomain]);
            $event->roles()->attach($place->id, ['is_accepted' => true]);
        }
        $this->assertStringContainsString('id="hero-filters-btn-mobile"', $this->header($this->page($curator)));

        // Enough to search, all in one place and one category.
        $busy = $this->createRole($owner, 'venue');
        foreach (range(1, GuestHeader::FILTER_MIN_EVENTS) as $i) {
            $this->createEvent($busy, ['name' => 'Busy '.$i]);
        }
        $this->assertTrue(GuestHeader::offersFilters($busy->fresh('groups'), app(UpcomingEvents::class)->upcomingForGuest($busy)));
        $this->assertFalse(GuestHeader::offersFilters($busy->fresh('groups'), app(UpcomingEvents::class)->upcomingForGuest($busy)->take(GuestHeader::FILTER_MIN_EVENTS - 1)));
    }

    public function test_the_compact_header_has_the_same_buttons_and_tools(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['header_style' => 'compact', 'accept_requests' => true]);
        $this->createGroup($role);

        $html = $this->page($role);

        $this->assertSame(1, preg_match('~<div id="gp-header" class="relative z-20.*?</header>~s', $html, $m));
        $this->assertSame(1, substr_count($m[0], 'gk-btn-primary'));
        $this->assertStringContainsString('>Submit event</a>', $m[0]);
        $this->assertSame(1, substr_count($m[0], 'id="hero-filters-btn"'));
        $this->assertSame(1, substr_count($m[0], 'id="hero-filters-btn-mobile"'));
        $this->assertSame(1, substr_count($m[0], 'id="toggle-list-btn"'));
        // The slim bar belongs to the banner: compact IS a bar across the top.
        $this->assertStringNotContainsString('id="gp-header-bar"', $html);
    }

    public function test_the_slim_bar_follows_the_banner_and_stays_out_of_the_picture_render(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');

        $html = $this->page($role);
        $this->assertSame(1, preg_match('~<div id="gp-header-bar" class="gk-headbar[^"]*" inert>.*?</script>~s', $html, $bar), 'inert until it is shown');
        // A second Follow, wired by markup alone (the follow script listens on the document).
        $this->assertMatchesRegularExpression('~<button type="button"\s+data-follow-trigger[^>]*class="gk-btn gk-btn-primary gk-btn-sm gk-head-follow"~s', $bar[0]);
        // After the header: its script looks the header up when it runs.
        $this->assertGreaterThan(strpos($html, 'id="schedule-header"'), strpos($html, 'id="gp-header-bar"'));
        // Never inside the header's card, whose backdrop-filter would un-fix it.
        $this->assertStringNotContainsString('gp-header-bar', $this->header($html));
        // What the page scrolls to the top of the window (the map as it opens) stops under the
        // bar: without this its title row and Hide map were behind it (VenueMapJourneyTest).
        $this->assertMatchesRegularExpression('~:where\(html:has\(\.gk-headbar\)\)\s*\{\s*scroll-padding-top:~', $html);

        $this->assertStringNotContainsString('id="gp-header-bar"', $this->page($role, '?graphic=1'));
    }

    /**
     * The wash of the accent across the top of the card is a Header Image choice ("Accent color
     * gradient"), stored as the header_image value 'gradient'. That column otherwise names a
     * built-in picture, so every place that turns it into a file's address has to know the
     * value is not one (Role::HEADER_IMAGE_KEYWORDS).
     */
    public function test_the_wash_of_the_accent_is_the_owners_choice_and_is_never_read_as_a_picture(): void
    {
        $owner = $this->createOwner();
        $plain = $this->createRole($owner, 'venue');
        $this->assertSame('none', $plain->header_image, 'fixture: a new schedule has no header image');
        $this->assertStringNotContainsString('gk-head-washed', $this->header($this->page($plain)), '"None" is a plain card');

        // With an upload still on file: choosing the gradient puts the picture away, as choosing
        // None does.
        $washed = $this->createRole($owner, 'venue', ['header_image' => 'gradient', 'header_image_url' => 'header_abc.png', 'accept_requests' => true]);
        $html = $this->page($washed);
        $header = $this->header($html);

        $this->assertMatchesRegularExpression('~<div id="gp-header"\s+class="gk-head [^"]*gk-head-washed ~', $header);
        $this->assertStringNotContainsString('gk-head-pictured', $header);
        $this->assertStringNotContainsString('class="gk-head-picture"', $header);
        $this->assertNull($washed->headerImageUrl());
        // The stylesheet draws it only where the card says so.
        $this->assertMatchesRegularExpression('~:where\(\.gk-head-washed\) \.gk-head-stage \{ background: linear-gradient~', $html);
        // The panel reaches past the column, so the name keeps the list's left edge and still keeps off the panel's.
        $this->assertStringContainsString('.gk-stage .gk-head-washed .gk-head-stage { inset-inline: calc(-1 * clamp(', $html);
        $this->assertDoesNotMatchRegularExpression('~\n\s*\.gk-head-stage \{[^}]*background~', $html, 'a card that did not choose it has no wash');

        // No page asks for a picture called "gradient": not the schedule's own, and not the two
        // request forms, which draw the schedule's header picture above the form. Each form is
        // opened with a built-in header first, to know the picture's address is there to be seen.
        $this->assertStringNotContainsString('images/headers/gradient', $html);
        // What each form needs to be drawn at all: the booking form its own switch and no
        // account wall, the submit form the account wall.
        $form = ['accept_requests' => true, 'require_approval' => true];
        foreach ([
            ['venue', 'event.booking_request', ['require_account' => false, 'event_request_form' => 'booking']],
            ['curator', 'event.guest_submit', ['require_account' => true]],
        ] as [$type, $route, $extra]) {
            $pictured = $this->createRole($owner, $type, $form + $extra + ['header_image' => 'Arena']);
            $this->assertStringContainsString('images/headers/Arena', $this->get(route($route, ['subdomain' => $pictured->subdomain]))->assertOk()->getContent(), $route.' draws a built-in header');

            $gradient = $this->createRole($owner, $type, $form + $extra + ['header_image' => 'gradient']);
            $this->assertStringNotContainsString('images/headers/gradient', $this->get(route($route, ['subdomain' => $gradient->subdomain]))->assertOk()->getContent(), $route);
        }

        // And the schedule form offers it, chosen, with no thumbnail of a picture beside it.
        $edit = $this->actingAs($owner)->get('/'.$washed->subdomain.'/edit')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~<option value="gradient" SELECTED>\s*'.preg_quote(__('messages.header_image_gradient'), '~').'</option>~', $edit);
        $this->assertStringNotContainsString('images/headers/gradient', $edit);
        // The form's script is a module since F2a (docs/REFACTOR_PLAN.md); the page's island holds the list.
        $this->assertStringContainsString('get headerImageKeywords() { return ["none","gradient","logos"]; }', $edit);
        $this->assertStringContainsString('RoleEditConfig.headerImageKeywords.indexOf(value) === -1', file_get_contents(resource_path('js/pages/role-edit.js')), 'the form\'s script knows the value names no picture');
    }

    public function test_the_name_is_text_whatever_it_holds_and_steps_down_when_long(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['name' => '<b>Bold</b> & {{ 7*7 }}']);

        $header = $this->header($this->page($role));

        $this->assertMatchesRegularExpression('~<h1 class="gk-head-name "[^>]*>\s*&lt;b&gt;Bold&lt;/b&gt; &amp; \{\{ 7\*7 \}\}\s*</h1>~', $header);
        $this->assertStringNotContainsString('<b>Bold</b>', $header);
        $this->assertMatchesRegularExpression('~<header id="schedule-header" class="gk-head-body[^"]*" v-pre>~', $header, 'and nothing in it is compiled as a template');

        $this->assertSame('', GuestHeader::nameStep('Moe\'s Tavern'));
        $this->assertSame('gk-head-name-m', GuestHeader::nameStep('The Simpsons - Springfield Events'));
        $this->assertSame('gk-head-name-s', GuestHeader::nameStep('Capital City Arena and Convention Centre East'));
        $this->assertSame('', GuestHeader::nameStep(null), 'a schedule with no name still draws');
    }

    public function test_a_schedule_with_no_name_still_draws_its_page(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $role->forceFill(['name' => null, 'name_en' => null])->saveQuietly();

        $this->assertStringContainsString('class="gk-head-name "', $this->header($this->page($role)));
    }
}
