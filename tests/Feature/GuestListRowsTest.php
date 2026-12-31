<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Queries\Events\UpcomingEvents;
use App\Services\Ticketing\EventSelling;
use App\Utils\DateUtils;
use App\Utils\MoneyUtils;
use App\View\Events\EventPrices;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The schedule page's list: cards from a tablet up, rows on a phone, never both in the page,
 * and what either says about tickets.
 *
 * Every event used to be drawn twice, a compact card for a phone and a large one for a laptop
 * (performers, agenda preview, polls), one of them hidden: a busy schedule's page was 62,000
 * elements. And neither said what anything cost or that it had sold out.
 *
 * For a short while the rows were the list at every width. On a wide screen they read as a
 * table and lost what the cards have, so the cards are back there and say what the rows learnt
 * to: test_the_wide_list_is_the_rows_and_a_row_says_what_tickets_cost.
 */
class GuestListRowsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->role = $this->createRole($this->createOwner());
    }

    private function event(array $attrs = []): Event
    {
        return $this->createEvent($this->role, $attrs + [
            'starts_at' => now()->addDays(7)->setTime(12, 0)->format('Y-m-d H:i:s'),
            'tickets_enabled' => true,
            'ticket_currency_code' => 'USD',
            'creator_role_id' => $this->role->id,
        ]);
    }

    /** The row as the live page gets it: the JSON endpoint, the only builder that runs there. */
    private function row(Event $event): array
    {
        $when = now()->addDays(7);
        $events = $this->getJson('/'.$this->role->subdomain.'/api/calendar-events?year='.$when->year.'&month='.$when->month)->assertOk()->json('events');
        $row = collect($events)->firstWhere('name', $event->name);
        $this->assertNotNull($row, 'the event is in the month');

        return $row;
    }

    public function test_a_guest_page_holds_one_list_at_a_time_and_a_row_is_a_link(): void
    {
        $html = $this->get('/'.$this->role->subdomain)->assertOk()->getContent();

        // One list at every width (the 2026-11 redesign: the rows, laid out as wide cards from a
        // tablet up by partials/guest-stage-styles), so an event is in the page once. There used
        // to be two, one hidden by CSS, and then one per width.
        $this->assertSame(1, substr_count($html, '<div v-if="currentView === \'list\' && !isLoadingEvents"'));
        $this->assertStringNotContainsString('&& !isNarrow"', $html);
        $this->assertStringNotContainsString('v-show="currentView === \'list\' && !isLoadingEvents"', $html);
        $this->assertStringContainsString('class="gk-days"', $html);
        $this->assertSame(3, substr_count($html, 'class="gk-row gk-row-press"'), 'one row, drawn by the list, by its large cards for one or two events, and by the phone\'s month');

        $row = file_get_contents(resource_path('views/role/partials/guest-row.blade.php'));
        // The event's name is a real link inside a heading, as it is on a card: a reader can
        // move by heading, a crawler has an address to follow.
        $this->assertSame(1, preg_match('/<h3[^>]*>.*<a :href="getEventUrl\(event\)" :target="eventLinkTarget\(\)" @click="onEventLinkClick\(event, \$event\)" v-text="event\.name"><\/a>(@if \(\$rowFeature \?\? false\)<span class="sr-only"[^\n]*@endif)?\s*<\/h3>/s', $row));
        // A large card says its day and time inside its heading, for a reader moving by heading.
        $this->assertStringContainsString('<span class="sr-only" v-text="\', \' + formatDateHeader(group.date) + \', \' + getEventTime(event)"></span>', $row);
        // The day above it is a heading too.
        $this->assertSame(1, preg_match('/<h2 class="gk-dayhead-title" v-text="formatDateHeader\(group\.date\)"/', $html));
        // The picture's link repeats the name's, so it is out of the tab order and unannounced.
        $this->assertSame(1, preg_match('/data-reveal-media>\s*<a :href="getEventUrl\(event\)"[^>]*tabindex="-1" aria-hidden="true">\s*<img /s', $row));
        // The short description and the venue's own page are on the row, as they are on a card
        // (in this page's language, and from a curator's list with the way back: scheduleLink()).
        $this->assertStringContainsString('v-text="event.short_description"', $row);
        $this->assertStringContainsString('<a v-if="event.venue_guest_url" :href="scheduleLink(event.venue_guest_url)"', $row);
    }

    /**
     * The cards a wide schedule page always had: the big title, the date tile, the place, the
     * performers and the fan buttons. They said "Free entry" for a sign-up and the price an
     * owner typed for an event sold elsewhere, and nothing about tickets sold here.
     */
    public function test_one_or_two_coming_events_are_large_cards_and_three_are_the_list(): void
    {
        // The calendar's script is the Vite module the partial loads (F3); its values are in the page's island.
        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));
        $html = $this->get('/'.$this->role->subdomain)->assertOk()->getContent();

        // The large cards stand in front of the list and are chosen in the browser, from what
        // the list would draw: one or two coming events, no past rows, nothing cut off, never an
        // embed (his call, 2026-11-22: three stay a list).
        $this->assertStringContainsString('<ul v-if="fewCount" class="gk-few"', $html);
        $this->assertStringContainsString('<div v-else-if="allListGroups.length > 0" class="gk-days">', $html);
        $this->assertStringContainsString('++n > 2) return 0;', $script);
        $this->assertStringContainsString('if (e._isPast) return 0;', $script);
        $this->assertStringContainsString('this.hasMoreListRows || this.listTruncated || this.hasFoldedPast) return 0;', $script);
        // A card says its own day, shows its picture whole over a blurred copy, and stands a
        // day in for a picture it does not have.
        $this->assertStringContainsString('class="gk-row-day"', $html);
        $this->assertStringContainsString('class="gk-row-img-fill"', $html);
        $this->assertStringContainsString('gk-row-media gk-row-media-day', $html);

        $embed = $this->get('/'.$this->role->subdomain.'?embed=true')->getContent();
        $this->assertStringContainsString('if (ScheduleCalendarConfig.notGuestList || this.hasMoreListRows', $script);
        $this->assertStringContainsString('get notGuestList() { return false; },', $html);
        $this->assertStringContainsString('get notGuestList() { return true; },', $embed, 'an embed keeps the list');
    }

    public function test_the_first_large_cards_flyer_is_asked_for_in_the_head(): void
    {
        $this->event(['name' => 'Lantern Night', 'flyer_image_url' => 'lantern.jpg']);
        $html = $this->get('/'.$this->role->subdomain)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<link rel="preload" as="image" href="[^"]*lantern\.jpg"[^>]*fetchpriority="high">/', $html, 'one coming event: its flyer is the LCP');

        // Three are the list, whose pictures are small: nothing is preloaded for them.
        $this->event(['name' => 'Second', 'flyer_image_url' => 'second.jpg']);
        $this->event(['name' => 'Third', 'flyer_image_url' => 'third.jpg']);
        $html = $this->get('/'.$this->role->subdomain)->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/<link rel="preload" as="image" href="[^"]*(lantern|second|third)\.jpg"/', $html);
    }

    /** The next three lead the month, each event once and at most one for a venue or a performer. */
    public function test_the_month_leads_with_three_events_one_per_venue(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner);
        $bar = $this->createRole($owner, 'venue', ['name' => 'The Bar']);
        $hall = $this->createRole($owner, 'venue', ['name' => 'The Hall']);
        $at = fn (int $days) => now('UTC')->addDays($days)->setTime(20, 0)->format('Y-m-d H:i:s');
        $make = function (string $name, int $days, $venue) use ($curator, $at) {
            $event = $this->createEvent($venue, ['name' => $name, 'creator_role_id' => $venue->id, 'starts_at' => $at($days)]);
            $event->roles()->syncWithoutDetaching([$curator->id => ['is_accepted' => true]]);

            return $event;
        };
        $first = $make('Bar One', 1, $bar);
        $make('Bar Two', 2, $bar);
        $make('Bar Three', 3, $bar);
        $hallNight = $make('Hall Night', 4, $hall);

        $repo = app(UpcomingEvents::class);
        $rows = $repo->leadRowsOf($repo->upcomingForGuest($curator->fresh(), null, 12), '', 3, $curator->id);
        $this->assertSame([$first->id, $hallNight->id], array_map(fn ($row) => $row['event']->id, $rows), 'one from the bar, then the hall: never three nights at one bar');

        // On the bar's own page the bar is no venue of the three: its next three are the three.
        $rows = $repo->leadRowsOf($repo->upcomingForGuest($bar->fresh(), null, 12), '', 3, $bar->id);
        $this->assertCount(3, $rows);
    }

    public function test_the_wide_list_is_the_rows_and_a_row_says_what_tickets_cost(): void
    {
        // The calendar's script is the Vite module the partial loads (F3); its values are in the page's island.
        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));
        $html = $this->get('/'.$this->role->subdomain.'?layout=list')->assertOk()->getContent();

        // The rows at every width (the 2026-11 redesign replaced the wide cards, whose date tile,
        // performers and fan buttons are on the event's own page): what it costs, as chips.
        $this->assertStringNotContainsString("'list-d-' + group.date", $html.$script);
        $this->assertStringNotContainsString('data-card-tickets', $html.$script);
        $row = file_get_contents(resource_path('views/role/partials/guest-row.blade.php'));
        $this->assertStringContainsString('<span v-if="rowSoldOut(event)" class="gk-chip gk-chip-out">', $row);
        $this->assertStringContainsString('<span v-else-if="rowPrice(event)" class="gk-chip"><bdi v-text="rowPrice(event)"></bdi></span>', $row);
        $this->assertStringContainsString('<span v-if="rowLow(event)" class="gk-chip gk-chip-few">', $row);

        // The admin's Schedule tab is as it was, rendered and not read from the source: both
        // lists in the page behind the CSS switch, the phone's old cards, no ticket line, no
        // chips, and the typed price shown whatever the event sells here.
        $owner = $this->role->fresh()->members()->first() ?? User::find($this->role->user_id);
        $admin = $this->actingAs($owner)->get(route('role.view_admin', ['subdomain' => $this->role->subdomain, 'tab' => 'schedule']))->assertOk()->getContent();
        $this->assertSame(2, substr_count($admin, 'v-show="currentView === \'list\' && !isLoadingEvents"'));
        $this->assertStringContainsString('id="mobileEventsList"', $admin);
        foreach (['data-card-tickets', 'class="gk-pills ', 'class="gk-row gk-row-press"', 'class="gk-list" data-phone-month>', '!cardHasTickets(event)"', '&& !isNarrow"'] as $guestOnly) {
            $this->assertStringNotContainsString($guestOnly, $admin, $guestOnly.' is a guest page\'s');
        }
        $this->assertStringContainsString('phoneMonth: false,', $admin);
        auth()->logout();

        // The next-event card leads the month and stands aside in the list view, which opens
        // on today and what comes next itself. Hidden, its picture is not
        // fetched (a picture that is not lazy is, display:none or not).
        $this->assertStringContainsString('[data-lead-wrap][data-view="list"] { display: none; }', $html);
        $this->assertStringContainsString('leadWrap.dataset.view = view;', $script);
        $event = $this->event(['name' => 'Coming Up']);
        $this->assertSame(1, preg_match('/data-lead-wrap data-view="list"/', $this->get('/'.$this->role->subdomain.'?layout=list')->assertOk()->getContent()));
        $this->assertSame(1, preg_match('/data-lead-wrap data-view="calendar"/', $this->get('/'.$this->role->subdomain.'?layout=calendar')->assertOk()->getContent()));
        $this->assertSame(1, preg_match('/<img class="gk-lead-img"[^>]* loading="lazy"/', file_get_contents(resource_path('views/role/partials/lead-card.blade.php'))));
    }

    /**
     * The six list animations are written against a shape (resources/css/list-reveal.css): the
     * card is a div under the revealed element, the title's heading sits in a mask, the
     * picture's motion goes on a link inside its column. A row that is one <a> with a bare
     * <img> matched none of it: Shine had nothing to sweep and Curtain no panels to draw.
     */
    public function test_a_row_has_the_shape_the_list_animations_are_written_for(): void
    {
        $row = file_get_contents(resource_path('views/role/partials/guest-row.blade.php'));
        $css = file_get_contents(resource_path('css/list-reveal.css'));

        // What the stylesheet selects, so this fails if either side moves.
        foreach (['[data-list-reveal] > div::after', '[data-reveal-media] > a', '[data-reveal-title] > :is(h2, h3)', '[data-reveal-media]::before', '[data-reveal-body] > :not('] as $selector) {
            $this->assertStringContainsString($selector, $css, 'fixture: the animations still select '.$selector);
        }

        $this->assertSame(1, preg_match('/<li [^>]*v-list-reveal:m="event\.uniqueKey"[^>]*>\s*<div class="gk-row gk-row-press"/s', $row), 'a div directly under the revealed element');
        $this->assertSame(1, preg_match('/data-reveal-title>\s*<h3 /s', $row), 'the heading directly inside the title mask');
        $this->assertSame(1, preg_match('/<div [^>]*data-reveal-media>\s*<a /s', $row), 'a link directly inside the picture column, which is an element that can carry ::before');
        $this->assertStringContainsString('class="gk-row-body" data-reveal-body', $row);
        $this->assertStringNotContainsString('<img class="gk-row-img" data-reveal-media', $row);

        // And the phone month's rows are inside an animated list too, as the list's are.
        $html = $this->get('/'.$this->role->subdomain.'?layout=calendar')->assertOk()->getContent();
        $start = strpos($html, 'data-phone-month');
        $this->assertSame(1, preg_match('/class="gk-days" :data-list-anim="activeListAnimation !== \'none\' \? activeListAnimation : null"/', substr($html, $start, 9000)));
    }

    public function test_the_next_event_is_drawn_by_the_server_above_the_month(): void
    {
        $url = '/'.$this->role->subdomain;
        $lead = function (string $html): ?string {
            $start = strpos($html, 'id="gp-next-event"');

            return $start === false ? null : substr($html, $start, strpos($html, '</a>', $start) - $start);
        };

        // Nothing coming: no card, and no empty box where one would be.
        $this->assertNull($lead($this->get($url)->assertOk()->getContent()));

        $later = $this->event(['name' => 'Later Show', 'starts_at' => now()->addDays(9)->setTime(12, 0)->format('Y-m-d H:i:s')]);
        $this->createTicket($later, ['price' => 30, 'quantity' => 50]);
        // Sooner, and behind a password: it is not what the page leads with.
        $this->event(['name' => 'Members Only', 'event_password' => 'secret', 'is_private' => true, 'starts_at' => now()->addDays(2)->setTime(12, 0)->format('Y-m-d H:i:s')]);
        $next = $this->event(['name' => 'Next Show', 'starts_at' => now()->addDays(3)->setTime(12, 0)->format('Y-m-d H:i:s')]);
        $this->createTicket($next, ['price' => 15, 'quantity' => 2])->updateSold(now()->addDays(3)->format('Y-m-d'), 2);

        $html = $this->get($url)->assertOk()->getContent();
        $card = $lead($html);
        $this->assertNotNull($card, 'the page says what is next before its script has fetched anything');
        $this->assertStringContainsString('href="'.e($next->fresh()->getGuestUrl($this->role->subdomain)).'"', $card);
        $this->assertStringContainsString('Next Show', $card);
        $this->assertStringNotContainsString('Members Only', $card);
        $this->assertStringContainsString(__('messages.sold_out'), $card, 'and what a row would say about its tickets');
        // It comes before the list's own app in the page, and never asks for the page's one
        // high-priority picture.
        $this->assertLessThan(strpos($html, 'id="gp-calendar"'), strpos($html, 'id="gp-next-event"'));
        $this->assertStringNotContainsString('fetchpriority', $card);

        // An embed is the list alone, and the picture ?graphic=1 renders has neither the card
        // nor the chips.
        $this->assertNull($lead($this->get($url.'?embed=true')->assertOk()->getContent()));
        $graphic = $this->get($url.'?graphic=1')->assertOk()->getContent();
        $this->assertNull($lead($graphic));
        $this->assertStringNotContainsString('class="gk-pills ', $graphic);

        // ?category[]=x used to be cast to a string: an error page.
        $this->get($url.'?category[]=3')->assertOk();
        // An address narrowed by something the card was not chosen for gets no card, rather
        // than the schedule's next event whatever room it is in.
        $this->assertNull($lead($this->get($url.'?custom_1=room+b')->assertOk()->getContent()));
        // Its link keeps the category the page was asked for, as a row's does.
        $next->update(['category_id' => 4]);
        $this->assertStringContainsString('category=4', (string) $lead($this->get($url.'?category=4')->assertOk()->getContent()));
    }

    /**
     * A series is dated by its next occurrence from today, and today's counts after it has
     * begun. The first row of a schedule with a morning class was that class, hours over,
     * leading the page ahead of tonight's show.
     */
    public function test_the_next_event_is_one_that_has_not_begun_while_there_is_one(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['timezone' => 'UTC']);
        $this->travelTo(now('UTC')->addDay()->setTime(18, 0));
        $repo = app(UpcomingEvents::class);

        $class = $this->createEvent($role, [
            'name' => 'Morning Class', 'creator_role_id' => $role->id,
            'starts_at' => now('UTC')->subDays(10)->setTime(9, 0)->format('Y-m-d H:i:s'),
            'days_of_week' => '1111111', 'recurring_frequency' => 'daily',
        ]);
        $today = now('UTC')->format('Y-m-d');
        $tomorrow = now('UTC')->addDay()->format('Y-m-d');

        // On its own it still leads, as TOMORROW's class: there is nothing else to say.
        $upcoming = $repo->upcomingForGuest($role->fresh(), null, 12);
        $this->assertSame($today, $upcoming->first()['date'], 'fixture: the list itself dates it today');
        $lead = $repo->leadOf($upcoming);
        $this->assertSame([$class->id, $tomorrow], [$lead['event']->id, $lead['date']]);
        // And that walk is remembered for the day: it runs on every view of the page, once a
        // series that has begun, and an "after N events" series counts from its start each time.
        $this->assertSame($tomorrow, Cache::get('guest_lead_next:'.$class->id.':'.$today.':'.$class->fresh()->updated_at->getTimestamp()));

        // Tonight's show is what is next.
        Cache::flush();
        $show = $this->createEvent($role, [
            'name' => 'Tonight Show', 'creator_role_id' => $role->id,
            'starts_at' => now('UTC')->setTime(21, 0)->format('Y-m-d H:i:s'), 'duration' => 3,
        ]);
        $lead = $repo->leadOf($repo->upcomingForGuest($role->fresh(), null, 12));
        $this->assertSame([$show->id, $today], [$lead['event']->id, $lead['date']]);

        $html = $this->get('/'.$role->subdomain)->assertOk()->getContent();
        $start = strpos($html, 'id="gp-next-event"');
        $this->assertNotFalse($start);
        $card = substr($html, $start, strpos($html, '</a>', $start) - $start);
        $this->assertStringContainsString('Tonight Show', $card);
        $this->assertStringNotContainsString('Morning Class', $card);

        // Nothing but an event already under way (one over several days: a shorter one is
        // not listed once it has begun): it leads rather than nothing.
        Cache::flush();
        $class->delete();
        $show->update(['duration' => 48]);
        $this->travelTo(now('UTC')->setTime(21, 30));
        $lead = $repo->leadOf($repo->upcomingForGuest($role->fresh(), null, 12));
        $this->assertSame($show->id, $lead['event']->id ?? null);
    }

    /** The day on the card is written in the order the language writes it, as the list's are. */
    public function test_a_day_is_written_in_the_languages_own_order(): void
    {
        $day = Carbon::create(now()->year, 10, 9, 20, 0, 0, 'UTC');
        if (now()->gt($day)) {
            $day->addYear();
        }
        $this->travelTo($day->copy()->subDays(3));

        $english = DateUtils::dayLabel($day, 'en');
        $this->assertStringContainsString('October 9', $english);
        $this->assertStringNotContainsString((string) $day->year, $english, 'this year is not said');

        if (class_exists(\IntlDatePatternGenerator::class)) {
            $this->assertStringContainsString('9 octobre', DateUtils::dayLabel($day, 'fr'), 'not "octobre 9"');
            $this->assertStringContainsString('9. Oktober', DateUtils::dayLabel($day, 'de'));
        }
        // Another year is said.
        $this->assertStringContainsString((string) ($day->year + 1), DateUtils::dayLabel($day->copy()->addYear(), 'en'));
    }

    public function test_the_filter_most_visitors_want_is_a_row_of_chips_above_the_list(): void
    {
        // The calendar's script is the Vite module the partial loads (F3); its values are in the page's island.
        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));
        $html = $this->get('/'.$this->role->subdomain)->assertOk()->getContent();

        $start = strpos($html, '<div v-if="quickChips.length > 1 || menuPillsShown"');
        $this->assertNotFalse($start);
        $row = substr($html, $start, strpos($html, '</div>', $start) - $start);
        // Sub-schedules where the schedule has them, its categories otherwise: one press each.
        $this->assertStringContainsString('class="gk-pills ', $row);
        $this->assertStringContainsString('@click="pickQuickChip(chip.value, $event)"', $row);
        $this->assertStringContainsString(':aria-pressed="quickChipValue === chip.value', $row, 'which one is chosen is said, not only coloured');
        // A name is the owner's text and this is inside the list's Vue mount: drawn from data.
        $this->assertStringContainsString('<span v-text="chip.name"></span>', $row);
        $this->assertStringNotContainsString('{{ chip.name }}', $row);
        $this->assertStringContainsString("if (this.groups && this.groups.length > 1 && !(this.embed && ScheduleCalendarConfig.selectedGroup)) return 'group';", $script);

        // The next event steps aside by WHAT is chosen: one sub-schedule to another keeps the
        // number of filters at one.
        $this->assertStringContainsString("(lead.closest('[data-lead-wrap]') || lead).hidden = key !== this.leadFilterKeyAtLoad;", $script);
        // "As it loaded" is read when the app starts, never on the first change: read then, a
        // page that loads already filtered took the filtered state for the unfiltered one and
        // hid the card exactly when nothing was chosen.
        // (Only the dates of the address are read ahead of it, so the page as it loaded includes them.)
        $this->assertSame(1, preg_match('/created\(\) \{\s*(?:\/\/[^\n]*\n\s*if \(this\.route === \'guest\'\) \{\s*this\.applyDates\(ScheduleCalendarConfig\.initialDates\);\s*\}\s*)?this\.leadFilterKeyAtLoad = this\.leadFilterKey;\s*\}/', $script));
        $this->assertStringContainsString('data-lead-wrap', file_get_contents(resource_path('views/role/show-guest.blade.php')));

        // An embed is the list alone.
        $this->assertStringNotContainsString('class="gk-pills ', $this->get('/'.$this->role->subdomain.'?embed=true')->assertOk()->getContent());
    }

    public function test_a_phone_gets_a_month_it_can_pick_a_day_from(): void
    {
        // The calendar's script is the Vite module the partial loads (F3); its values are in the page's island.
        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));
        $html = $this->get('/'.$this->role->subdomain.'?layout=calendar')->assertOk()->getContent();

        $start = strpos($html, 'data-phone-month');
        $this->assertNotFalse($start, 'a phone used to get the month as a plain list, with nothing to jump to a date by');
        $month = substr($html, $start, strpos($html, '@click="phoneShowPast = true"', $start) - $start);

        // Which month it is and the way to its neighbours, in the panel itself.
        $this->assertStringContainsString('<span v-text="phoneMonthTitle" aria-live="polite"></span>', $month);
        $this->assertSame(1, preg_match('/@click="navigateMonth\(-1\)" aria-label="'.preg_quote(e(__('messages.previous_month')), '/').'"/', $month));
        // A day is a button that says its date and how many events it has; a day with none
        // cannot be pressed; today is said to be today.
        $this->assertStringContainsString(':disabled="cell.count === 0"', $month);
        $this->assertStringContainsString(":aria-label=\"formatDateHeader(cell.date) + (cell.count ? ' (' + cell.count + ')' : '')\"", $month);
        $this->assertStringContainsString(":aria-current=\"cell.today ? 'date' : null\"", $month);
        $this->assertStringContainsString('@click="pickPhoneDay(cell.date)"', $month);
        // Picked, the month folds to a line that opens it again, and focus goes with it both
        // ways: the pressed day is removed with the month it was in.
        $this->assertStringContainsString('class="gk-month-fold" ref="phoneFold" @click="unfoldPhoneMonth"', $month);
        $this->assertStringContainsString('this.$refs.phoneFold.focus({ preventScroll: true });', $script);
        $this->assertStringContainsString("document.querySelector('[data-phone-month] [data-day=\"' + date + '\"]')", $script);

        // Its rows are the list's own row, and the old phone list (#mobileEventsList) is the
        // admin's and the dashboard's now. Only the view on screen is in the page (v-if).
        $this->assertSame(3, substr_count($html, 'class="gk-row gk-row-press"'), 'the list, its large cards and the phone month draw the same row');
        $this->assertStringNotContainsString('id="mobileEventsList"', $html.$script);
        // v-cloak: before the script starts it is not drawn (a laptop showed its "No events").
        $this->assertStringContainsString('<div v-if="isNarrow && currentView === \'calendar\' && !isLoadingEvents" v-cloak class="gk-list" data-phone-month>', $html);

        // It reads the month as the laptop's grid does, from the server's map of it: the list
        // of UPCOMING occurrences it used to read has no day that is over, no earlier month,
        // and a series for six months only.
        $this->assertSame(1, preg_match('/phoneMonthByDay\(\) \{.{0,400}Object\.keys\(this\.eventsMap \|\| \{\}\)\.filter\(date => date\.startsWith\(prefix\)\)\.forEach\(date => \{\s*const rows = this\.getEventsForDate\(date\)/s', $script));
        $this->assertStringNotContainsString('this.allMobileOccurrences.forEach(event => {', $html.$script);
        // So the filters count the month it draws, and say so when nothing in it matches.
        $this->assertStringContainsString("return this.currentView === 'calendar' && (!this.isNarrow || this.phoneMonth);", $script);
        $this->assertStringContainsString('phoneMonth: true,', $html);
        $this->assertSame(1, preg_match('/narrowingFilterCount > 0 && monthMatchCount === 0"\s*class="flex mb-4/', $html), 'the "nothing matches this month" notice is a phone\'s too');
        // A month with nothing on is not an empty schedule: the next one is a press away.
        $this->assertSame(1, preg_match('/gk-month-none[^>]*>\s*<span>'.preg_quote(e(__('messages.no_events')), '/').'<\/span>\s*<button type="button" class="gk-pill" @click="navigateMonth\(1\)">/', $html));
        // Back to another month inside the page leaves no folded day from the month that was left.
        $this->assertSame(1, preg_match('/this\.pageYear = year;\s*this\.phoneDay = \'\';\s*this\.phoneShowPast = false;/', $script));

        // An embed in a narrow frame has the same month (2026-12): a site that asked for the
        // calendar got a list there.
        $embed = $this->get('/'.$this->role->subdomain.'?embed=true&layout=calendar')->assertOk()->getContent();
        $this->assertStringContainsString('phoneMonth: true,', $embed);
        $this->assertStringContainsString('class="gk-month-title"', $embed);
        // A picked day stands alone there, and nothing scrolls the page around the frame to it.
        $this->assertSame(1, preg_match('/phoneGroups\(\) \{\s*if \(!this\.embed\) \{ return this\.phoneMonthGroups; \}/', $script));
        $this->assertStringContainsString('const events = this.phoneMonthByDay[this.phoneDay];', $script);
        // The frame is as tall as its list, so a busy month is cut there, with a way to the rest.
        $this->assertStringContainsString('v-if="embedMonthHasMore"', $embed);
        $this->assertStringContainsString('const EMBED_MONTH_ROWS = 12;', $script);
        $this->assertSame(1, preg_match('/if \(this\.embed\) \{ return; \}\s*const panel/', $script));
    }

    public function test_the_list_is_put_back_as_it_was_left_when_a_visitor_comes_back(): void
    {
        // The calendar's script is the Vite module the partial loads (F3); its values are in the page's island.
        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));
        $html = $this->get('/'.$this->role->subdomain)->assertOk()->getContent();

        // Noted as the page is put away, under this page's own address, for this tab only.
        $this->assertStringContainsString("window.addEventListener('pagehide', () => this.rememberList());", $script);
        $this->assertStringContainsString("return 'es_list_' + window.location.pathname + window.location.search;", $script);
        $this->assertStringContainsString('y: Math.round(window.scrollY), limit: this.listRowLimit, pastLimit: Number.isFinite(this.pastRowLimit) ? this.pastRowLimit : 0, pastOpen: this.pastOpen, day: this.phoneDay, past: this.phoneShowPast, at: Date.now(),', $script);
        // Put back only on the browser's Back or Forward, never on a fresh visit or a reload.
        $this->assertStringContainsString("entry.type === 'back_forward' && left && Date.now() - left.at < 30 * 60 * 1000", $script);
        // And only once the rows are in: before that there is nothing to scroll to.
        $this->assertSame(1, preg_match('/isLoadingEvents\(loading\) \{\s*if \(loading \|\| !this\.listToRestore\) \{ return; \}/', $script));
        $this->assertStringContainsString('this.listRowLimit = Math.max(this.listRowLimit, left.limit || 0);', $script);
        // As far as the past rows had grown, too: the page would come back shorter than it was left.
        $this->assertStringContainsString('this.pastRowLimit = Math.max(this.pastRowLimit, left.pastLimit || 0);', $script);

        // A venue, Free, Online and a search are not in the address: Back returns the list
        // without them, so a place measured in the narrowed list is not kept. A city and dates
        // are in the address, so a list narrowed by them is.
        $this->assertSame(1, preg_match('/if \(this\.selectedVenue \|\| this\.showFreeOnly \|\| this\.showOnlineOnly \|\| this\.isSearching\) \{\s*sessionStorage\.removeItem\(this\.listMemoryKey\(\)\);\s*return;/', $script));

        // The admin's list and the dashboard's are not the visitor's to come back to.
        $this->assertStringContainsString("if (this.route === 'guest') {\n            this.recallList();", $script);
    }

    public function test_today_and_tomorrow_are_the_schedules_not_the_visitors(): void
    {
        // The calendar's script is the Vite module the partial loads (F3); its values are in the page's island.
        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));
        $role = $this->createRole($this->createOwner(), 'venue', ['timezone' => 'Asia/Tokyo']);
        $html = $this->get('/'.$role->subdomain)->assertOk()->getContent();

        // The clock the headings read is the one the rows are put into days by.
        $this->assertStringContainsString("userTimezone: 'Asia/Tokyo',", $html);
        $this->assertStringContainsString('dayWords: { today: ScheduleCalendarConfig.t.today, tomorrow: ScheduleCalendarConfig.t.tomorrow }', $script);
        $this->assertStringContainsString('        today: '.json_encode(__('messages.today')).",\n        tomorrow: ".json_encode(__('messages.tomorrow')).',', $html);
        $this->assertSame(1, preg_match('/scheduleDay\(offset\) \{\s*const there = this\.userTimezone \? new Date\(new Date\(\)\.toLocaleString\(\'en-US\', \{ timeZone: this\.userTimezone \}\)\)/', $script));
        $this->assertStringContainsString('<span v-if="dayWord(group.date)" class="gk-dayhead-word" v-text="dayWord(group.date)"></span>', $html);
    }

    public function test_a_row_says_what_tickets_cost(): void
    {
        $priced = $this->event(['name' => 'Two Prices']);
        $this->createTicket($priced, ['price' => 10, 'quantity' => 50]);
        $this->createTicket($priced, ['price' => 25, 'quantity' => 50]);
        $row = $this->row($priced);
        $this->assertSame(__('messages.price_from', ['price' => MoneyUtils::format(10, 'USD')]), $row['ticket_from']);
        $this->assertFalse($row['ticket_free']);

        $one = $this->event(['name' => 'One Price']);
        $this->createTicket($one, ['price' => 20, 'quantity' => 50]);
        $this->assertSame(MoneyUtils::format(20, 'USD'), $this->row($one)['ticket_from']);

        $free = $this->event(['name' => 'No Charge']);
        $this->createTicket($free, ['price' => 0, 'quantity' => 50]);
        $row = $this->row($free);
        $this->assertTrue($row['ticket_free']);
        $this->assertNull($row['ticket_from']);

        // Nothing of ours to sell: nothing said.
        $plain = $this->event(['name' => 'Just A Date', 'tickets_enabled' => false]);
        $row = $this->row($plain);
        $this->assertFalse($row['ticket_free']);
        $this->assertNull($row['ticket_from']);
    }

    /**
     * A row's button says what the event page offers: Tickets wherever the event has tickets
     * with a price, its own or sold somewhere else at a price the owner typed (an outside
     * link with a typed price said "Details" beside its own price chip), and Details where
     * there is nothing to get. Both words are the owner's to rename (Custom labels).
     */
    public function test_a_rows_button_says_tickets_wherever_the_event_has_a_price(): void
    {
        $elsewhere = $this->event(['name' => 'Sold Elsewhere', 'tickets_enabled' => false,
            'registration_url' => 'https://tickets.example.com/show', 'ticket_price' => 48]);
        $row = $this->row($elsewhere);
        $this->assertSame('https://tickets.example.com/show', $row['registration_url']);
        $this->assertEquals(48, $row['ticket_price']);
        $this->assertNull($row['ticket_from']);

        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));
        $this->assertSame(1, preg_match('/rowAction\(event\) \{(.*?)\n        \},/s', $script, $rule));
        $this->assertStringContainsString("if (event.rsvp_enabled) return 'register';", $rule[1]);
        $this->assertStringContainsString("return this.rowFree(event) ? 'get_tickets' : 'tickets';", $rule[1]);
        // A range typed as "Free - $80" (ticket_price_label) has a price to get too.
        $this->assertStringContainsString("if (this.rowSoldElsewhere(event) && (Number(event.ticket_price) > 0 || event.ticket_price_label)) return 'tickets';", $rule[1]);
        $this->assertStringContainsString("return 'details';", $rule[1]);

        $this->role->forceFill(['custom_labels' => [
            'tickets' => ['value' => 'Grab a seat'],
            'details' => ['value' => 'About the show'],
            'upcoming_events' => ['value' => 'Coming shows'],
        ]])->save();
        $html = $this->get('/'.$this->role->subdomain.'?layout=list')->assertOk()->getContent();
        $this->assertStringContainsString(":class=\"{ 'gk-row-more-buy': rowAction(event) !== 'details' }\"", $html);
        $this->assertStringContainsString("<template v-else-if=\"rowAction(event) === 'tickets'\">Grab a seat</template><template v-else>About the show</template>", $html);
        $this->assertStringContainsString('<h2 class="gk-head-tools-title">Coming shows</h2>', $html);
    }

    /**
     * The search box's hint is the owner's to word, so it can say what the search finds
     * ("Search by artist name") rather than the generic "Search events..." (a customer, 2026-12).
     */
    public function test_the_search_box_hint_is_a_custom_label(): void
    {
        $this->event(['name' => 'Searchable Night']);
        $this->event(['name' => 'Another Night']);

        $this->role->forceFill(['custom_labels' => [
            'search_events' => ['value' => 'Search by artist name'],
        ]])->save();
        $html = $this->get('/'.$this->role->subdomain.'?layout=list')->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'placeholder="Search by artist name"'), 'both the phone and the laptop filter panels');
        $this->assertStringNotContainsString('placeholder="'.__('messages.search_events').'"', $html);
    }

    /**
     * A coupon code is what a visitor types, so it stands apart from its label, and what it
     * takes off is a chip of its own that wraps, not the code (a customer, 2026-12). Hebrew says
     * the amount first, as it is said aloud ("12 ₪ הנחה").
     */
    public function test_a_coupon_code_stands_apart_from_its_label_and_its_discount(): void
    {
        $row = file_get_contents(resource_path('views/role/partials/guest-row.blade.php'));
        $this->assertStringContainsString('<bdi class="gk-coupon-code" dir="ltr" v-text="event.coupon_code"></bdi>', $row);
        $this->assertStringContainsString('class="gk-chip gk-chip-accent"><bdi v-text="event.coupon_discount_label"></bdi></span>', $row);
        $this->assertStringNotContainsString('(<bdi v-text="event.coupon_discount_label"></bdi>)', $row);

        $this->assertSame(':amount הנחה', trans('messages.discount_off', [], 'he'));
    }

    public function test_a_row_says_sold_out_and_few_left_by_day_and_never_how_many(): void
    {
        $date = now()->addDays(7)->format('Y-m-d');

        $gone = $this->event(['name' => 'All Gone']);
        $ticket = $this->createTicket($gone, ['price' => 10, 'quantity' => 2]);
        $ticket->updateSold($date, 2);
        $row = $this->row($gone);
        $this->assertSame([$date], $row['sold_out_dates']);
        $this->assertSame([], $row['low_stock_dates']);

        $nearly = $this->event(['name' => 'Nearly Gone']);
        $ticket = $this->createTicket($nearly, ['price' => 10, 'quantity' => 20]);
        $ticket->updateSold($date, 18);
        $row = $this->row($nearly);
        $this->assertSame([], $row['sold_out_dates']);
        $this->assertSame([$date], $row['low_stock_dates']);
        foreach (['remaining', 'seats_left', 'available', 'quantity'] as $count) {
            $this->assertArrayNotHasKey($count, $row, 'a row never carries a number of seats');
        }

        $plenty = $this->event(['name' => 'Plenty Left']);
        $this->createTicket($plenty, ['price' => 10, 'quantity' => 20])->updateSold($date, 3);
        $row = $this->row($plenty);
        $this->assertSame([[], []], [$row['sold_out_dates'], $row['low_stock_dates']]);

        // No ceiling, so nothing is running out.
        $open = $this->event(['name' => 'No Ceiling']);
        $this->createTicket($open, ['price' => 10, 'quantity' => 0])->updateSold($date, 500);
        $this->assertSame([], $this->row($open)['sold_out_dates']);
    }

    public function test_a_locked_event_and_one_with_a_pass_say_nothing(): void
    {
        $date = now()->addDays(7)->format('Y-m-d');

        $locked = $this->event(['name' => 'Members Night', 'event_password' => 'secret']);
        $this->createTicket($locked, ['price' => 10, 'quantity' => 1])->updateSold($date, 1);
        $this->assertSame(Event::NO_CARD_TICKET_FIELDS, (new EventPrices($locked->fresh()))->cardTicketFields());

        // A pass draws on its own pool and can hold seats on other dates: more than the rows
        // already loaded can answer, so the row leaves it to the event's page.
        $season = $this->event(['name' => 'Season Opener']);
        $this->createTicket($season, ['price' => 10, 'quantity' => 1])->updateSold($date, 1);
        $this->createTicket($season, ['price' => 90, 'quantity' => 10, 'is_pass' => true]);
        $this->assertSame([], (new EventPrices($season->fresh()))->cardTicketFields()['sold_out_dates']);
        $this->assertNull((new EventPrices($season->fresh()))->cardTicketFields()['ticket_from']);
    }

    /**
     * The card and the event's own page, asked the same question about the same event. The
     * first version of this test pinned the card's answer alone, and pinned it wrong: it said
     * Sold out for an early-bird type that had gone before the general release opened, where
     * the page says sales have not started.
     */
    public function test_a_card_says_what_the_events_own_page_says(): void
    {
        $date = now()->addDays(7)->format('Y-m-d');
        $page = fn (Event $event) => [(new EventSelling($event->fresh()))->ticketSaleState($date), (new EventPrices($event->fresh()))->ticketPriceSummary($date)];

        // A type that sold out is not the price: "From $10" nobody can pay.
        $early = $this->event(['name' => 'Early Bird Gone']);
        $this->createTicket($early, ['price' => 10, 'quantity' => 5])->updateSold($date, 5);
        $this->createTicket($early, ['price' => 25, 'quantity' => 50]);
        $row = $this->row($early);
        [$state, $summary] = $page($early);
        $this->assertSame(['open', 25.0, false], [$state, $summary['min'], $summary['from']], 'the page');
        $this->assertSame([MoneyUtils::format(25, 'USD'), []], [$row['ticket_from'], $row['sold_out_dates']], 'the card');

        // What is on sale is gone and more goes on sale in three days: the page says sales
        // have not started, and the card says nothing. Never Sold out.
        $staged = $this->event(['name' => 'Second Release Later']);
        $this->createTicket($staged, ['price' => 10, 'quantity' => 5])->updateSold($date, 5);
        $this->createTicket($staged, ['price' => 20, 'quantity' => 50, 'sales_start_at' => now()->addDays(3)->format('Y-m-d H:i:s')]);
        $this->assertSame('not_started', $page($staged)[0], 'the page');
        $this->assertSame(Event::NO_CARD_TICKET_FIELDS, (new EventPrices($staged->fresh()))->cardTicketFields(), 'the card');

        // What is on sale is gone and the other type's sales have CLOSED: sold out, both.
        $closed = $this->event(['name' => 'Presale Over']);
        $this->createTicket($closed, ['price' => 10, 'quantity' => 5])->updateSold($date, 5);
        $this->createTicket($closed, ['price' => 8, 'quantity' => 50, 'sales_end_at' => now()->subDay()->format('Y-m-d H:i:s')]);
        $this->assertSame('sold_out', $page($closed)[0], 'the page');
        $this->assertSame([$date], $this->row($closed)['sold_out_dates'], 'the card');

        // "Few left" is a share of the whole house, not of the types that happen to be on
        // sale: eighteen of twenty early birds gone beside two hundred seats not yet released.
        $house = $this->event(['name' => 'Big House']);
        $this->createTicket($house, ['price' => 10, 'quantity' => 20])->updateSold($date, 18);
        $this->createTicket($house, ['price' => 20, 'quantity' => 200, 'sales_start_at' => now()->addDays(3)->format('Y-m-d H:i:s')]);
        [$state, $summary] = $page($house);
        $this->assertSame(['open', false], [$state, $summary['low']], 'the page');
        $this->assertSame([], $this->row($house)['low_stock_dates'], 'the card');

        // And where the house IS nearly full, both say so.
        $nearly = $this->event(['name' => 'Nearly Full']);
        $this->createTicket($nearly, ['price' => 10, 'quantity' => 20])->updateSold($date, 18);
        $this->assertTrue($page($nearly)[1]['low'], 'the page');
        $this->assertSame([$date], $this->row($nearly)['low_stock_dates'], 'the card');

        // Sales close when it starts: once it has, the card says nothing of a price.
        $begun = $this->event(['name' => 'Already Started', 'starts_at' => now()->subHour()->format('Y-m-d H:i:s'), 'duration' => 3]);
        $this->createTicket($begun, ['price' => 20, 'quantity' => 50]);
        $this->assertSame(Event::NO_CARD_TICKET_FIELDS, (new EventPrices($begun->fresh()))->cardTicketFields());
        // Unless it sells after it starts, which the list is told so a series can be judged by day.
        $begun->update(['sell_after_start' => true]);
        $facts = (new EventPrices($begun->fresh()))->cardTicketFields();
        $this->assertSame([MoneyUtils::format(20, 'USD'), true], [$facts['ticket_from'], $facts['sells_after_start']]);
    }

    /**
     * Whether a night that has begun is still selling is a question about now, and the list
     * answers it in the browser, for a series and for a page left open. It is the server's
     * rule (EventSelling::passesSellingWindow()) branch for branch, on the EVENT's clock: on a
     * curator's page that is not the page's, and a New York curator's page dropped the price
     * of a Los Angeles 20:00 show at 17:00 there.
     */
    public function test_the_lists_clock_is_the_events_own_and_its_rule_the_servers(): void
    {
        // The calendar's script is the Vite module the partial loads (F3); its values are in the page's island.
        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));
        $la = $this->createRole($this->createOwner(), 'venue', ['timezone' => 'America/Los_Angeles']);
        $show = $this->createEvent($la, [
            'name' => 'West Coast Show', 'creator_role_id' => $la->id, 'tickets_enabled' => true, 'ticket_currency_code' => 'USD',
            'starts_at' => now()->addDays(7)->setTime(12, 0)->format('Y-m-d H:i:s'),
        ]);
        $this->createTicket($show, ['price' => 20, 'quantity' => 50]);
        $this->assertSame('America/Los_Angeles', (new EventPrices($show->fresh()))->cardTicketFields()['zone']);
        $this->assertNull(Event::NO_CARD_TICKET_FIELDS['zone']);

        $html = $this->get('/'.$this->role->subdomain)->assertOk()->getContent();
        // The clock: the row's own zone, the page's only where a row has none.
        $this->assertStringContainsString('const where = zone || this.userTimezone;', $script);
        $this->assertStringContainsString('const now = this.scheduleNow(event.zone);', $script);
        // The rule. Until it starts: a series whatever its length, and anything on one date
        // that is not over several days. Otherwise until it ends, and an event with no length
        // ends two hours in (Event::getEndDateTime()).
        $this->assertStringContainsString("if (!event.sells_after_start && (series || !event.is_multi_day)) { return now >= date + ' ' + time; }", $script);
        $this->assertStringContainsString('const hours = event.duration > 0 ? event.duration : 2;', $script);
        // The day tickets are sold under is the event's, not the day a running event is listed on.
        $this->assertSame(1, preg_match('/rowDate\(event\) \{\s*if \(event\.days_of_week && event\.days_of_week\.length\) \{\s*return event\._originalOccurrenceDate \|\| event\.occurrenceDate \|\| null;\s*\}\s*return event\.local_date \|\| null;/', $script));
        $this->assertStringContainsString('return event.ticket_from && !this.rowSalesOver(event) ? event.ticket_from : null;', $script);

        // The server half of the same rule, so the two cannot drift unseen: a series sells
        // until its occurrence starts even when it runs over several days.
        // Today's occurrence began an hour ago on the SCHEDULE's clock. A series keeps its local
        // time of day, so the first night is set three local days back at that time and stored in
        // UTC; three UTC days back failed on 2026-11-01, when New York's clocks went back an hour
        // in between and today's occurrence was starting just then.
        $zone = $this->role->timezone ?: config('app.timezone');
        // Mid-afternoon on that clock: in the schedule's first hour, "an hour ago" was YESTERDAY's
        // night, today's had not begun, and the window was still open (CI at 05:57 UTC, 00:57 in
        // New York). It also keeps the ninety minutes below on the same day.
        $this->travelTo(now($zone)->setTime(15, 0));
        $series = $this->event(['name' => 'Long Weekly', 'days_of_week' => '1111111', 'recurring_frequency' => 'daily', 'duration' => 30,
            'starts_at' => now($zone)->subHour()->subDays(3)->utc()->format('Y-m-d H:i:s')]);
        $this->createTicket($series, ['price' => 5, 'quantity' => 0]);
        $today = now($series->fresh()->scheduleTimezone())->format('Y-m-d');
        $this->assertFalse((new EventSelling($series->fresh()))->passesSellingWindow($today), 'begun an hour ago: over, though it runs thirty hours');
        $series->update(['sell_after_start' => true, 'duration' => 0]);
        $this->assertTrue((new EventSelling($series->fresh()))->passesSellingWindow($today), 'sells after its start, for the two hours an event with no length is given');
        $this->travel(90)->minutes();
        $this->assertFalse((new EventSelling($series->fresh()))->passesSellingWindow($today), 'and not until midnight');
    }

    /**
     * A curator lists other schedules' events, and what a paid ticket may be sold for is each
     * creator schedule's plan (its subscription, its owner for the demo check). Read lazily by
     * the ticket line that was up to two queries for EVERY schedule listed, on each load of
     * the list; they are loaded for all of them at once.
     */
    public function test_a_curators_list_does_not_ask_each_schedule_for_its_plan(): void
    {
        config(['app.hosted' => true]);
        $curator = $this->createRole($this->createOwner(), 'curator', ['name' => 'City Guide']);
        $when = now()->addDays(7);
        $url = '/'.$curator->subdomain.'/api/calendar-events?year='.$when->year.'&month='.$when->month;
        $add = function (int $n) use ($curator, $when) {
            $venue = $this->createRole($this->createOwner(), 'venue', ['name' => 'Room '.$n]);
            $event = $this->createEvent($venue, [
                'name' => 'Show '.$n, 'starts_at' => $when->copy()->setTime(12, 0)->format('Y-m-d H:i:s'), 'creator_role_id' => $venue->id,
                'tickets_enabled' => true, 'ticket_currency_code' => 'USD',
            ]);
            $this->createTicket($event, ['price' => 10 + $n, 'quantity' => 50]);
            $event->roles()->attach($curator->id, ['is_accepted' => true]);
        };
        $count = function () use ($url) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $rows = $this->getJson($url)->assertOk()->json('events');
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return [$queries, $rows];
        };

        $add(1);
        $add(2);
        $this->getJson($url)->assertOk();
        [$two, $rows] = $count();
        $this->assertCount(2, collect($rows)->whereNotNull('ticket_from'), 'fixture: each row says its price, so each plan was asked');

        foreach (range(3, 6) as $n) {
            $add($n);
        }
        [$six, $rows] = $count();
        $this->assertCount(6, collect($rows)->whereNotNull('ticket_from'));
        $this->assertSame($two, $six, 'six schedules ask what two did');
    }

    /**
     * What a row or a card says about tickets is worked out from what the list already loaded:
     * a longer list asks the database nothing more.
     */
    public function test_what_a_list_says_about_tickets_costs_no_query_an_event(): void
    {
        $when = now()->addDays(7);
        $url = '/'.$this->role->subdomain.'/api/calendar-events?year='.$when->year.'&month='.$when->month;
        $date = $when->format('Y-m-d');
        $add = function (int $n) use ($date) {
            $event = $this->event(['name' => 'Night '.$n]);
            $this->createTicket($event, ['price' => 10 * $n, 'quantity' => 10])->updateSold($date, 9);
        };
        $count = function () use ($url) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $rows = $this->getJson($url)->assertOk()->json('events');
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return [$queries, $rows];
        };

        $add(1);
        $add(2);
        $this->getJson($url)->assertOk();
        [$two, $rows] = $count();

        foreach ($rows as $row) {
            $this->assertNotNull($row['ticket_from']);
            $this->assertSame([$date], $row['low_stock_dates']);
        }

        foreach (range(3, 8) as $n) {
            $add($n);
        }
        [$eight, $rows] = $count();
        $this->assertCount(8, $rows);
        $this->assertSame($two, $eight, 'eight events ask what two did');
    }

    /**
     * Where the list turns from what is coming to what has been. It was a small pill between two
     * grey hairlines drawn straight over the owner's background, which vanished on one photograph
     * and scratched across the next, and on a phone it was plain dark text, unreadable on a dark
     * page. On a guest page it is the kit's marker now, at both widths; the admin's list, on the
     * portal's own surface, keeps its hairlines.
     */
    /**
     * A guest list leads with what a visitor can still go to: while anything is coming, the past
     * rows are folded under "Past events", a button that opens them in place and folds them
     * again (a customer, 2026-12: the past nights ran on under the coming ones). With nothing
     * coming they are open, or the page would look empty; an embed and the admin's list are as
     * they were, and "Hide past events" still hides them altogether. Back from an event finds
     * them as they were left.
     */
    public function test_past_events_are_folded_under_their_divider_while_anything_is_coming(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));

        $this->assertStringContainsString('return !ScheduleCalendarConfig.notGuestList && !this.hidePastEvents && this.flatUpcomingEvents.length > 0;', $script, 'never in an embed');
        $this->assertStringContainsString('return this.pastFoldable && !this.pastOpen;', $script);
        $this->assertStringContainsString("const twin = document.querySelector('.gk-past-toggle');", $script, 'focus follows the button');
        $this->assertStringContainsString('if (!this.hidePastEvents && !this.pastFolded) {', $script, 'folded, no past row is drawn');
        $this->assertStringContainsString('return !this.hidePastEvents && !this.pastFolded && this.flatPastEvents.length > this.pastRowLimit;', $script, 'folded, the past rows do not grow');
        $this->assertStringContainsString('pastOpen: this.pastOpen,', $script);
        $this->assertStringContainsString('this.pastOpen = !!left.pastOpen;', $script);
        // Two coming events with past ones behind the fold keep the list's shape, so opening
        // them never turns two large cards into rows.
        $this->assertStringContainsString('|| this.listTruncated || this.hasFoldedPast) return 0;', $script);

        $guest = $this->get('/'.$role->subdomain)->assertOk()->getContent();
        $this->assertSame(1, substr_count($guest, '<div v-if="hasFoldedPast" class="gk-past gk-past-folded" role="heading" aria-level="2">'));
        $this->assertStringContainsString('<button type="button" class="gk-past-label gk-past-toggle" aria-expanded="false" @click="togglePast()">', $guest);
        $this->assertStringContainsString('<div v-if="!hidePastEvents && !pastFolded && hasMorePastEvents && activeFilterCount === 0" class="mt-6 text-center">', $guest, 'older past events load only once opened');
        $this->assertMatchesRegularExpression('~\.gk-past-toggle \{[^}]*min-height: 2\.75rem;[^}]*font-size: \.875rem;~', $guest);

        $admin = $this->actingAs($owner)->get('/'.$role->subdomain.'/schedule')->assertOk()->getContent();
        $this->assertStringNotContainsString('gk-past-toggle', $admin);
    }

    /**
     * A guest list can be narrowed to dates (a customer, 2026-12, a single day the narrowest):
     * Today, Tomorrow, This weekend, Next 7 days, or a range picked on a calendar in the filter
     * panel. It is the list's: the month is laid out by date already. Days are the schedule's
     * own, a series is dated per occurrence, it counts as a filter (badge, chip, Clear filters),
     * and the dates are in the address (test_the_dates_are_in_the_address_and_open_from_a_pill()).
     */
    public function test_a_guest_list_can_be_narrowed_to_dates(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));

        $this->assertStringContainsString("return this.route === 'guest' && this.currentView === 'list';", $script);
        // Before the list's cut, by overlap, a run of days listed under its first day in the range.
        $this->assertStringContainsString('return this.datedOccurrences.slice(0, this.listRowCap);', $script);
        $this->assertStringContainsString('return this.datedOccurrences.slice(this.listRowLimit).some(e => this.isEventVisible(e));', $script);
        $this->assertStringContainsString('if (start > to || end < from) return;', $script);
        $this->assertStringContainsString('rows.push(start < from ? { ...row, occurrenceDate: from } : row);', $script);
        $this->assertStringContainsString('if (this.dateFilterOn) count++;', $script);
        $this->assertStringContainsString("chips.push({ id: 'when', text: this.dateRangeLabel, clear: () => { this.setDatePreset(''); } });", $script);
        $this->assertStringContainsString("this.clearSearch();\n            this.setDatePreset('');", $script);
        $this->assertStringContainsString('const days = this.weekendDays;', $script);
        $this->assertStringContainsString("mode: 'range',", $script);
        $this->assertStringContainsString("monthSelectorType: 'static',", $script);

        $guest = $this->get('/'.$role->subdomain)->assertOk()->getContent();
        // Both panels, the laptop's dialog and the phone's drawer.
        $this->assertStringContainsString('<p id="filter-when-d" ', $guest);
        $this->assertStringContainsString('<p id="filter-when-m" ', $guest);
        $this->assertSame(2, substr_count($guest, '<input type="text" data-date-pick class="sr-only" aria-label="Choose dates">'), 'reachable from the keyboard');
        // The weekend is the schedule's own: Friday to Sunday here, Thursday to Saturday in Hebrew.
        $this->assertStringContainsString('weekendDays: [5,6,0],', $guest);
        $role->forceFill(['language_code' => 'he'])->save();
        $this->assertStringContainsString('weekendDays: [4,5,6],', $this->get('/'.$role->subdomain.'?lang=en')->assertOk()->getContent());
        $role->forceFill(['language_code' => 'ar'])->save();
        $this->assertStringContainsString('weekendDays: [5,6],', $this->get('/'.$role->subdomain.'?lang=en')->assertOk()->getContent());
        // One day is handed to the picker as one date, or its next press starts a new range.
        $this->assertStringContainsString('return this.dateTo && this.dateTo !== this.dateFrom ? [this.dateFrom, this.dateTo] : [this.dateFrom];', $script);
        $this->assertStringContainsString('dateLabels: {"any_time":"Any time","today":"Today","tomorrow":"Tomorrow","this_weekend":"This weekend","next_7_days":"Next 7 days","this_month":"This month","choose_dates":"Choose dates","all_of_month":"All of :month","dates_pill":"Dates"},', $guest);

        $admin = $this->actingAs($owner)->get('/'.$role->subdomain.'/schedule')->assertOk()->getContent();
        $this->assertStringNotContainsString('id="filter-when-d"', $admin, 'the guest list\'s');
    }

    /**
     * A month in one press (a nationwide guide, 2026-12): "This month" after Next 7 days, from
     * today to the month's last day on the schedule's clock, and under the calendar of "Choose
     * dates" a button that takes the whole month the calendar shows ("All of March"), from
     * today when it is this month, following the month as the calendar pages.
     */
    public function test_a_month_is_one_press(): void
    {
        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));

        $this->assertStringContainsString("{ id: 'week', label: L.next_7_days },\n                { id: 'month', label: L.this_month },\n                { id: 'pick', label: L.choose_dates },", $script);
        $this->assertStringContainsString('this.dateFrom = today; this.dateTo = this.lastDayOfMonth(today);', $script);
        $this->assertStringContainsString('return new Date(Date.UTC(y, m, 0)).toISOString().slice(0, 10);', $script);
        // "All of <month>": the month on screen, never a day already over.
        $this->assertStringContainsString("this.dateFrom = month + '-01' < today ? today : month + '-01';", $script);
        $this->assertStringContainsString('this.dateTo = last;', $script);
        $this->assertStringContainsString('onMonthChange: (dates, str, fp) => { this.pickerMonth = this.pickerMonthOf(fp); },', $script);
        $this->assertStringContainsString("return String((this.dateLabels || {}).all_of_month || '').replace(':month', name);", $script);

        $role = $this->createRole($this->createOwner(), 'venue');
        $guest = $this->get('/'.$role->subdomain)->assertOk()->getContent();
        $this->assertSame(2, substr_count($guest, '@click="pickWholeMonth"'), 'in both panels');
        $this->assertStringContainsString('<div id="filter-when-group-d" ', $guest);
        $this->assertStringContainsString('<div id="filter-when-group-m" ', $guest);
    }

    /**
     * The dates are in the address: ?when= for a button, worked out again from today on arrival
     * (so a shared "this weekend" is always the coming one), ?start=&end= for days picked, with
     * days already over left out. Written with replaceState as the other filters are, read on
     * Back, and read (never written) by an embed. Only a real day reaches the page.
     *
     * Never ?from=: on a venue's or a performer's page that is the curator the visitor came from
     * (GuestHeader::cameFrom()), and writing the dates over it, or deleting it on every filter
     * change, lost the way back (v1.0.156 review). A ?from= that is a day (an address written
     * before the dates had names of their own) is still read as one, and only such a one is
     * ever taken out of the address.
     */
    public function test_the_dates_are_in_the_address(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $base = '/'.$role->subdomain;

        $this->assertStringContainsString('initialDates: {"when":"month","from":"","to":""},', $this->get($base.'?when=month')->assertOk()->getContent());
        $this->assertStringContainsString('initialDates: {"when":"","from":"2031-03-01","to":"2031-03-31"},', $this->get($base.'?start=2031-03-01&end=2031-03-31')->assertOk()->getContent());
        $this->assertStringContainsString('initialDates: {"when":"","from":"2031-03-01","to":"2031-03-31"},', $this->get($base.'?from=2031-03-01&to=2031-03-31')->assertOk()->getContent(), 'an address written with the old names');
        $this->assertStringContainsString('initialDates: {"when":"","from":"2031-03-01","to":"2031-03-31"},', $this->get($base.'?from=valleylive&start=2031-03-01&end=2031-03-31')->assertOk()->getContent(), 'beside the way back to a curator');
        $this->assertStringContainsString('initialDates: {"when":"","from":"","to":""},', $this->get($base.'?from=valleylive&to=2031-03-31')->assertOk()->getContent(), 'a curator is not a day');
        $this->assertStringContainsString('initialDates: {"when":"","from":"","to":""},', $this->get($base.'?when=yesterday&start=2031-02-30&end[]=x')->assertOk()->getContent(), 'no such button, no such day');
        $this->assertStringContainsString('initialDates: {"when":"week","from":"","to":""},', $this->get($base.'?embed=true&when=week')->assertOk()->getContent(), 'an embed reads them');

        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));
        $this->assertStringContainsString("const presets = ['today', 'tomorrow', 'weekend', 'week', 'month'];", $script);
        $this->assertStringContainsString('const from = d.from < today ? today : d.from;', $script);
        $this->assertStringContainsString("if (this.datePreset && this.datePreset !== 'pick') return [['when', this.datePreset]];", $script);
        $this->assertStringContainsString("return [['start', this.dateFrom], ['end', this.dateTo || this.dateFrom]];", $script);
        $this->assertStringContainsString("['when', 'start', 'end'].forEach(name => url.searchParams.delete(name));", $script);
        $this->assertStringContainsString("if (this.isDay(url.searchParams.get('from'))) ['from', 'to'].forEach(name => url.searchParams.delete(name));", $script);
        $this->assertStringContainsString('this.applyDates(this.datesInAddress(params));', $script);
        $this->assertStringNotContainsString("['when', 'from', 'to']", $script, 'the way back to a curator is never taken out of the address');
        $this->assertStringContainsString("this.applyDates(ScheduleCalendarConfig.initialDates);\n        }\n        this.leadFilterKeyAtLoad = this.leadFilterKey;", $script, 'before the lead\'s key is read');
    }

    /**
     * The Dates and City pills come first in the row above the list and open the filter panel
     * on their own section (the dialog on a laptop, the drawer on a phone), reading what is
     * chosen in the on state. The row shows for them alone, with no sub-schedule or category.
     */
    public function test_the_dates_and_city_pills_open_their_section_of_the_panel(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['event_layout' => 'list']);
        $this->createEvent($role, ['name' => 'One']);
        $this->createEvent($role, ['name' => 'Two', 'starts_at' => now()->addDays(9)->setTime(12, 0)->format('Y-m-d H:i:s')]);
        $guest = $this->get('/'.$role->subdomain)->assertOk()->getContent();

        $this->assertStringContainsString('<div v-if="quickChips.length > 1 || menuPillsShown" v-cloak class="gk-pills', $guest);
        $date = strpos($guest, '@click="openFilterSection(\'when\')"');
        $city = strpos($guest, '@click="openFilterSection(\'city\')"');
        $chips = strpos($guest, '<template v-if="quickChips.length > 1">');
        $this->assertNotFalse($date);
        $this->assertLessThan($city, $date, 'Dates, then City');
        $this->assertLessThan($chips, $city, 'before the sub-schedule or category pills');
        $this->assertStringContainsString(':aria-label="(dateLabels.dates_pill || \'\') + \': \' + datePillText"', $guest);
        $this->assertStringContainsString(':aria-label="(filterChipLabels.city || \'\') + \': \' + cityPillText"', $guest);
        // Both copies of the row (beside the month's name, and above the list) have the two.
        $this->assertSame(4, substr_count($guest, 'class="gk-pill gk-pill-menu"'));
        // Their room is kept while the events load, as the chips' is.
        $this->assertStringContainsString('class="gk-pills gk-pills-wait', $guest);

        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));
        $this->assertStringContainsString("target = document.getElementById('filter-city-' + suffix);", $script);
        $this->assertStringContainsString("const group = document.getElementById('filter-when-group-' + suffix);", $script);
        $this->assertStringContainsString('if (this.filterFocusSection && this.focusFilterSection(desktop)) return;', $script);
    }

    /**
     * A list is the nearest 400 events. Dates that start after the last of them, on a list cut
     * there, would show nothing where there are events: the list is loaded again from the
     * range's month (the endpoint's month and year), and from this month once more when the
     * dates are cleared or come back. A series is dated as far as the dates reach.
     */
    public function test_dates_past_the_lists_limit_load_their_own_month(): void
    {
        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));

        $this->assertStringContainsString("return this.listTruncated && this.dateFrom > this.lastLoadedDate ? month : '';", $script);
        $this->assertStringContainsString("if (month <= this.scheduleDay(0).slice(0, 7)) return '';", $script);
        $this->assertStringContainsString("url += '&month=' + anchorMonth + '&year=' + anchorYear;", $script);
        $this->assertStringContainsString('_list${this.listAnchor}${filterParams}', $script, 'its own cached copy');
        $this->assertStringContainsString("const anchor = this.currentView === 'list' ? this.wantedListAnchor : this.listAnchor;", $script);
        $this->assertStringContainsString('if (until > endDate) endDate.setTime(until.getTime());', $script);

        // The endpoint loads the nearest events from a month's grid on.
        $role = $this->createRole($this->createOwner(), 'venue');
        $this->createEvent($role, ['name' => 'Soon', 'starts_at' => now()->addDays(2)->setTime(12, 0)->format('Y-m-d H:i:s')]);
        $later = now()->addMonths(3)->startOfMonth()->addDays(14)->setTime(12, 0);
        $this->createEvent($role, ['name' => 'Later', 'starts_at' => $later->format('Y-m-d H:i:s')]);
        $url = route('role.calendar_events', ['subdomain' => $role->subdomain]).'?list=1&month='.$later->month.'&year='.$later->year;

        $this->assertSame(['Later'], collect($this->getJson($url)->assertOk()->json('events'))->pluck('name')->all());
    }

    public function test_the_past_events_marker_reads_on_any_background(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');

        $guest = $this->get('/'.$role->subdomain)->assertOk()->getContent();
        // Once, for the list's rows at every width: a button while anything is coming (it folds
        // the past rows), the marker alone while nothing is; and once more, folded, after the
        // coming rows (test_past_events_are_folded_under_their_divider_while_anything_is_coming).
        $this->assertSame(1, preg_match_all('~class="gk-past" role="heading" aria-level="2">\s*<button v-if="pastFoldable" type="button" class="gk-past-label gk-past-toggle" aria-expanded="true" @click="togglePast\(\)"><svg ~', $guest));
        $this->assertSame(1, preg_match_all('~<span v-else class="gk-past-label"><svg ~', $guest));
        $this->assertStringNotContainsString('gk-days-past', $guest);
        $this->assertStringNotContainsString('class="flex-1 h-px bg-gray-300 dark:bg-gray-600"', $guest, 'no grey hairline over the owner\'s background');
        // The label on the panel's own ground, and the rule a light line over a dark one.
        $this->assertMatchesRegularExpression('~\.gk-past-label \{[^}]*background: var\(--gk-panel\);~', $guest);
        $this->assertMatchesRegularExpression('~\.gk-past::before \{[^}]*rgb\(255 255 255 / \.62\)[^}]*rgb\(0 0 0 / \.32\)~', $guest);

        $admin = $this->actingAs($owner)->get('/'.$role->subdomain.'/schedule')->assertOk()->getContent();
        $this->assertStringNotContainsString('class="gk-past"', $admin, 'the kit is not on the portal\'s pages');
        $this->assertStringContainsString('class="flex-1 h-px bg-gray-300 dark:bg-gray-600"', $admin);
    }

    /**
     * The flyer is what a visitor scans a phone's list by. In October 2026 the cards became rows
     * in one white panel per day with a 76px picture, and the people who use the list said it
     * read like a chat full of text: the flyers had lost their room, and the owner's colours no
     * longer showed between the events. Each event is its own card again, on the page's own
     * background, with its picture down the card's end from edge to edge.
     */
    public function test_a_phones_list_gives_the_flyer_its_room(): void
    {
        $guest = $this->get('/'.$this->role->subdomain)->assertOk()->getContent();
        // A day is not a panel: the owner's background shows between its cards, and only the
        // day's name stands on a panel of its own.
        // Twice more for the list's loading placeholder (role/partials/guest-list-wait), which is
        // drawn in the same boxes so nothing moves when the events arrive.
        $this->assertSame(4, substr_count($guest, 'class="gk-day"'), 'the list, the days under a phone\'s month and the placeholder');
        $this->assertDoesNotMatchRegularExpression('~gk-panel gk-day[" ]~', $guest);
        $this->assertSame(4, substr_count($guest, 'class="gk-panel gk-dayhead"'));
        // Each card has an edge of its own, or a white card on a white page has none.
        $this->assertMatchesRegularExpression('~\.gk-row-item \{[^}]*border: 1px solid var\(--gk-line\);[^}]*background: var\(--gk-solid\);[^}]*box-shadow: var\(--gk-shadow\);~', $guest);
        $this->assertMatchesRegularExpression('~\.gk-rows \{[^}]*gap: \.75rem;~', $guest);
        // The day's name is a small panel centred over its cards.
        $this->assertMatchesRegularExpression('~\.gk-dayhead \{[^}]*width: fit-content;[^}]*margin: 0 auto \.75rem;~', $guest);
        // The picture runs the card's height, out through the row's padding to the card's edges,
        // and its column is a share of the card, not a thumbnail.
        $this->assertMatchesRegularExpression('~\.gk-row-media \{[^}]*align-self: stretch;[^}]*min-height: 8\.5rem;[^}]*margin-block: -\.875rem;~', $guest);
        $this->assertMatchesRegularExpression('~\.gk-row \{[^}]*grid-template-columns: minmax\(0, 1fr\) min\(10rem, 42%\);[^}]*padding-block: \.875rem; padding-inline: 1rem 0;~', $guest);
        $this->assertDoesNotMatchRegularExpression('~\.gk-row-media \{[^}]*width: 4\.75rem~', $guest);
        // One layout at every phone width: a column of its own for the time left the name 218px
        // wide at 640px beside a picture this size.
        $this->assertStringNotContainsString('grid-template-columns: 9.5rem', $guest);
        // A chip wraps inside the text column instead of running under the picture.
        // It is a flex box, so it is its parts that wrap (white-space alone left a coupon chip
        // on one line, its end under the flyer).
        $this->assertStringContainsString(':where(.gk-row-chips) .gk-chip { max-width: 100%; flex-wrap: wrap; row-gap: 0; padding-block: .0625rem; border-radius: .75rem; white-space: normal; overflow-wrap: anywhere; }', $guest);
        // A screen that needs more than the 480 derivative of a bigger picture gets the 960.
        $this->assertStringContainsString(':srcset="event.image_srcset || null" sizes="15rem"', $guest);
        // A flyer is shown whole at the column's width, and its card is that height before the
        // picture has loaded: the <img> is told the flyer's own shape.
        $this->assertStringContainsString(':width="event.flyer_url && event.flyer_width ? event.flyer_width : 160" :height="event.flyer_url && event.flyer_height ? event.flyer_height : 160"', $guest);
        // For an owner, Edit sits in the text column, so the picture still runs the card's height.
        $this->assertStringContainsString(':class="{ \'gk-row-editable\': event.can_edit }"', $guest);
        $this->assertMatchesRegularExpression('~\.gk-row-edit \{[^}]*position: absolute;[^}]*max-width: calc\(100% - min\(10rem, 42%\) - 2rem\);~', $guest);
        $this->assertStringContainsString(':where(.gk-row-editable) .gk-row-body { padding-bottom: 1.75rem; }', $guest);
    }

    /**
     * On a large card (a schedule with one or two events coming up) the owner's "Edit event" lay
     * over the Details button: the room kept for it was asked for inside :where(), which has no
     * weight, so the card's own padding won.
     */
    public function test_a_large_card_keeps_room_for_the_owners_edit_link(): void
    {
        $css = file_get_contents(resource_path('views/partials/guest-stage-styles.blade.php'));

        $this->assertStringContainsString('.gk-few .gk-row-body {', $css, 'the rule the room has to outweigh');
        $this->assertStringContainsString("\n    .gk-few .gk-row-editable .gk-row-body { padding-bottom: 2.75rem; }", $css);
        $this->assertStringContainsString("\n        .gk-few-1 .gk-row-editable .gk-row-body { padding-bottom: 4rem; }", $css);
        $this->assertStringNotContainsString(':where(.gk-few', $css);
    }
}
