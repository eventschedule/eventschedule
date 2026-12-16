<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Group;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use App\View\Events\TicketTypesEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The shape of the event form: the essentials on the first tab, the rest behind tabs that say
 * what they hold.
 *
 * Location and the ticket choice used to live behind tabs most people never opened, so events
 * were published with no place and no way to sign up. They are on the Event tab now, and the old
 * Venue, Recurring and Schedules tabs are gone. What this file holds in place:
 *
 *   - every tab that is rendered has a summary, on the sidebar and on a phone, and the page's
 *     data can answer for it (a tab without one renders an empty line and throws in the browser);
 *   - a refused save says which tab its errors are on, by the field they are keyed on;
 *   - tickets live in the Tickets tab and nowhere else: its three tiles are the choice, and what
 *     were four more tabs inside it are rows that open in place;
 *   - the Event tab is two sections (what and when; where) and an event opens on its fields;
 *   - picking a saved venue, and finding one by email or phone, are still on the page.
 *
 * tests/Browser/EventFormJourneyTest.php runs the same things in a browser.
 */
class EventFormSectionsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true]);

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'talent');
    }

    private function createUrl(?Role $role = null): string
    {
        return route('event.create', ['subdomain' => ($role ?? $this->role)->subdomain]);
    }

    private function editUrl(Event $event, ?Role $role = null): string
    {
        return route('event.edit', ['subdomain' => ($role ?? $this->role)->subdomain, 'hash' => UrlUtils::encodeId($event->id)]);
    }

    private function page(string $url, ?User $user = null): string
    {
        return $this->actingAs($user ?? $this->owner)->get($url)->assertOk()->getContent();
    }

    /** The page as it comes back from a save the server refused over these fields. */
    private function pageWithErrors(string $url, array $keys): string
    {
        $bag = new MessageBag(array_fill_keys($keys, ['Refused.']));

        return $this->actingAs($this->owner)
            ->withSession(['errors' => (new ViewErrorBag)->put('default', $bag)])
            ->get($url)->assertOk()->getContent();
    }

    /** One element by id, up to the comment or element that follows it in the view. */
    private function slice(string $html, string $from, string $to): string
    {
        $start = strpos($html, $from);
        $this->assertNotFalse($start, "{$from} is on the page");
        $end = strpos($html, $to, $start);
        $this->assertNotFalse($end, "{$to} follows {$from}");

        return substr($html, $start, $end - $start);
    }

    /** @return string[] the section each sidebar tab opens, in order */
    private function tabs(string $html): array
    {
        preg_match_all('/<a href="#(section-[a-z-]+)" class="section-nav-link" data-section="\1"/', $html, $found);

        return $found[1];
    }

    public function test_the_tabs_are_the_essentials_then_the_rest(): void
    {
        $event = $this->createEvent($this->role);

        $this->assertSame(
            ['section-details', 'section-tickets', 'section-participants', 'section-agenda', 'section-page', 'section-listing', 'section-engagement'],
            $this->tabs($this->page($this->editUrl($event))),
        );

        // The tabs that were folded into the Event tab, into Listing and into Page content are not
        // sections any more.
        $html = $this->page($this->createUrl());
        foreach (['section-venue', 'section-recurring', 'section-schedules', 'section-google-calendar', 'section-microsoft-calendar', 'section-gallery', 'section-event-settings', 'section-calendar-sync'] as $retired) {
            $this->assertStringNotContainsString('id="'.$retired.'"', $html);
            $this->assertStringNotContainsString('data-section="'.$retired.'"', $html);
        }
    }

    public function test_every_tab_has_a_summary_on_the_sidebar_and_on_a_phone(): void
    {
        $event = $this->createEvent($this->role);

        foreach (['create' => $this->createUrl(), 'edit' => $this->editUrl($event)] as $name => $url) {
            $html = $this->page($url);
            $tabs = $this->tabs($html);
            $this->assertGreaterThanOrEqual(7, count($tabs), "sanity check: the {$name} page has its tabs");

            foreach ($tabs as $tab) {
                $summary = '<span class="section-nav-summary" v-cloak :class="{ \'is-empty\': tabSummaries[\''.$tab.'\'].empty, \'is-warn\': tabSummaries[\''.$tab.'\'].warn }"><bdi dir="auto" v-text="tabSummaries[\''.$tab.'\'].text"></bdi></span>';
                $this->assertSame(2, substr_count($html, $summary), "{$tab} has a summary on the sidebar and on its phone header ({$name})");
                $this->assertSame(2, substr_count($html, 'v-show="sectionDirty[\''.$tab.'\']"'), "{$tab} can show unsaved changes in both places ({$name})");
                // What the page's data answers with, and the name the save bar calls the tab by.
                $this->assertStringContainsString("'{$tab}': ", $this->slice(file_get_contents(resource_path('js/pages/event-edit.js')), 'tabSummaries() {', 'barStatus() {'), "{$tab} has a summary to show ({$name})");
                $this->assertMatchesRegularExpression('/"tabs":\{[^}]*"'.$tab.'":"/', $html, "{$tab} has a name ({$name})");
            }
        }
    }

    public function test_one_save_bar_holds_save_and_cancel(): void
    {
        $event = $this->createEvent($this->role, ['is_draft' => true]);

        foreach ([$this->createUrl(), $this->editUrl($event)] as $url) {
            $html = $this->page($url);
            $form = $this->slice($html, 'id="edit-form"', '</form>');

            $this->assertSame(1, preg_match_all('/class="event-save-bar( is-stacked)?"/', $form));
            // The only button that submits the event form; every other submit names another form.
            $this->assertSame(1, preg_match_all('/<button(?![^>]*\sform=)[^>]*type="submit"/', $form));
            $this->assertSame(1, substr_count($form, 'id="event-cancel-real"'));
        }

        // A draft can be published from the bar.
        $bar = $this->slice($this->page($this->editUrl($event)), 'class="event-save-bar"', '</form>');
        $this->assertStringContainsString('@click="publishEvent()"', $bar);
    }

    public function test_a_refused_save_names_the_tab_each_error_is_on(): void
    {
        $event = $this->createEvent($this->role);
        $url = $this->editUrl($event);

        // First, before this test's session holds any errors: an ordinary load names no tab.
        $this->assertStringContainsString('sectionErrors: [],', $this->page($url));

        $cases = [
            'section-tickets' => ['promo_codes.0.code', 'tickets.1.type', 'payment_method', 'registration_url'],
            'section-participants' => ['members.0.email'],
            'section-agenda' => ['event_parts.0.name'],
            'section-listing' => ['slug', 'category_id', 'curators.0'],
            'section-page' => ['new_event_sponsor_name', 'event_sponsor_logos.0'],
            // Anything that names no other tab is the Event tab's.
            'section-details' => ['name', 'venue_email', 'event_url', 'something_new'],
        ];

        foreach ($cases as $tab => $keys) {
            foreach ($keys as $key) {
                $this->assertStringContainsString('sectionErrors: ["'.$tab.'"],', $this->pageWithErrors($url, [$key]), "{$key} belongs to {$tab}");
            }
        }

        $this->assertStringContainsString('sectionErrors: ["section-tickets","section-listing"],', $this->pageWithErrors($url, ['tickets.0.price', 'slug', 'promo_codes.0.code']));

        // The Tickets tab has tabs of its own: it opens on the one the error is under.
        $this->assertStringContainsString('activeTicketTab: "promo_codes",', $this->pageWithErrors($url, ['promo_codes.0.code']));
        $this->assertStringContainsString('activeTicketTab: "add_ons",', $this->pageWithErrors($url, ['addons.0.price']));
        $this->assertStringContainsString('activeTicketTab: "payment",', $this->pageWithErrors($url, ['payment_method']));
        $this->assertStringContainsString('activeTicketTab: "tickets",', $this->pageWithErrors($url, ['slug']));
        $this->assertStringContainsString('activeTicketTab: "checkout",', $this->pageWithErrors($url, ['terms_url']));
        $this->assertStringContainsString('activeTicketTab: "sales_rules",', $this->pageWithErrors($url, ['expire_unpaid_tickets']));
        // And Page content opens its Sponsors row on a sponsor's error, and no row otherwise.
        $this->assertStringContainsString('var onError = EventEditConfig.pageTabOnError;', file_get_contents(resource_path('js/pages/event-edit.js')));
        $this->assertStringContainsString('get pageTabOnError() { return "sponsors"; },', $this->pageWithErrors($url, ['event_sponsor_logos.0']));
        $this->assertStringContainsString('get pageTabOnError() { return ""; },', $this->pageWithErrors($url, ['slug']));
        $this->assertStringContainsString('activeTicketTab: "payment",', $this->pageWithErrors($url, ['ticket_currency_code']));
        // The seating plan is a row of its own since the 2026-11 review (a venue with plans).
        $this->assertStringContainsString('activeTicketTab: "seating",', $this->pageWithErrors($url, ['seating_plan_id']));
    }

    public function test_an_event_that_exists_opens_on_its_fields(): void
    {
        $event = $this->createEvent($this->role, ['name' => 'Saved Name']);
        $html = $this->page($this->editUrl($event));

        // No card to click through, and nothing folded: the fields are the page.
        $this->assertStringNotContainsString('event-card', $html);
        $this->assertStringNotContainsString('basicsOpen', $html);
        $this->assertStringContainsString('<div class="ap-card rounded-xl p-4 sm:p-6" id="event-basics">', $html);
        $this->assertStringContainsString('<div class="ap-card rounded-xl p-4 sm:p-6" id="event-location">', $html);

        // The page is titled with the event, over a small "Edit Event", with what is SAVED beside it.
        $this->assertMatchesRegularExpression('/<p class="event-eyebrow">'.preg_quote(__('messages.edit_event'), '/').'<\/p>/', $html);
        $this->assertMatchesRegularExpression('/<h2 [^>]*v-pre>\s*Saved Name\s*<\/h2>/', $html);
        $this->assertMatchesRegularExpression('/<button type="button" class="event-badge is-public" id="event-saved-state" @click="goToTab\(\'section-listing\'\)">'.preg_quote(__('messages.public'), '/').'<\/button>/', $html);
        $this->assertStringContainsString('savedVisibility: "public",', $html);
        $this->assertStringContainsString('class="event-url-strip"', $html);

        $draft = $this->createEvent($this->role, ['is_draft' => true]);
        $this->assertStringContainsString('class="event-badge is-draft" id="event-saved-state"', $this->page($this->editUrl($draft)));
    }

    public function test_a_new_event_keeps_the_plain_title_and_has_no_badge(): void
    {
        $html = $this->page($this->createUrl());

        $this->assertStringNotContainsString('class="event-eyebrow"', $html);
        $this->assertStringNotContainsString('id="event-saved-state"', $html);
        $this->assertStringNotContainsString('class="event-url-strip"', $html);
        $this->assertStringContainsString('<div class="ap-card rounded-xl p-4 sm:p-6" id="event-basics">', $html);
    }

    /**
     * Two sections and About: what and when, then where. And nothing about tickets: they were
     * asked about here and again on their own tab, which was one place too many.
     */
    public function test_the_event_tab_is_two_sections_and_holds_no_tickets(): void
    {
        $this->createRole($this->owner, 'venue', ['name' => 'Blue Note']);
        $event = $this->createEvent($this->role, ['tickets_enabled' => true]);
        $this->createTicket($event, ['type' => 'Door', 'price' => 10]);

        foreach (['create' => $this->createUrl(), 'edit' => $this->editUrl($event)] as $name => $url) {
            $html = $this->page($url);
            $tab = $this->slice($html, 'id="section-details"', 'data-section="section-tickets"');

            $basics = strpos($tab, 'id="event-basics"');
            $location = strpos($tab, 'id="event-location"');
            $about = strpos($tab, 'id="event-about"');
            $this->assertTrue($basics !== false && $location !== false && $about !== false, "the {$name} Event tab has its three parts");
            $this->assertTrue($basics < $location && $location < $about, "in order ({$name})");

            $what = substr($tab, $basics, $location - $basics);
            $where = substr($tab, $location, $about - $location);
            foreach (['id="event_name"', 'id="event_date"', 'id="start_time"'] as $field) {
                $this->assertStringContainsString($field, $what, "{$field} is in the first section ({$name})");
            }
            // The flyer is beside the name on a later event, new or existing; only a first event
            // has it as the first row of "Optional", after the place
            // (test_a_first_event_is_one_column_and_a_later_one_has_the_tabs).
            $this->assertTrue(str_contains($what, 'id="flyer_image"'), "where the flyer is ({$name})");
            $this->assertStringNotContainsString('id="in_person"', $what);
            foreach (['id="in_person"', 'id="online"', 'name="venue_id"', 'name="venue_submitted"'] as $field) {
                $this->assertStringContainsString($field, $where, "{$field} is in the location section ({$name})");
            }

            foreach (['chooseTickets', 'event-tile', 'ticketChoice', 'name="rsvp_limit"', '<event-tickets-elsewhere', 'tickets[', 'event-ticket-choice', 'event-tickets-row'] as $ticketThing) {
                $this->assertStringNotContainsString($ticketThing, $tab, "{$ticketThing} is not on the {$name} Event tab");
            }
        }
    }

    /**
     * The three tiles are the Tickets tab's own choice (ticketMode), where three radios were. One
     * set of fields for each thing: nothing is asked in two places.
     */
    public function test_the_tiles_are_the_tickets_tabs_own_choice(): void
    {
        $html = $this->page($this->createUrl());
        $panel = $this->slice($html, '<div id="section-tickets"', 'id="section-participants"');

        foreach (['rsvp', 'tickets', 'external'] as $choice) {
            $this->assertMatchesRegularExpression(
                '/<button type="button" class="event-tile ticket-mode-radio" id="ticket_choice_'.$choice.'" value="'.$choice.'"[^>]*@click="chooseTickets\(\''.$choice.'\'\)"/',
                $panel
            );
            $this->assertStringNotContainsString('id="ticket_mode_'.$choice.'"', $html, 'the radio it replaced is gone');
        }
        $this->assertStringContainsString('id="ticket_choice_none" @click="chooseTickets(null)"', $panel);

        $form = $this->slice($html, 'id="edit-form"', '</form>');
        foreach (['id="rsvp_limit" name="rsvp_limit"', '<event-tickets-elsewhere ', 'name="tickets_enabled"', 'name="rsvp_enabled"', '<event-ticket-types '] as $field) {
            $this->assertSame(1, substr_count($form, $field), "{$field} is asked in one place");
            $this->assertStringContainsString($field, $panel);
        }
        // A type's price is EventTicketTypes.vue's, drawn where its tag is.
        $this->assertSame(1, substr_count(file_get_contents(resource_path('js/pages/event-edit/EventTicketTypes.vue')), 'v-bind:name="`tickets[${index}][price]`"'), 'a price is asked in one place');
        $this->assertStringNotContainsString('tickets[${index}][price]', $form);
        // "Tickets elsewhere" and the stand-ins are EventTicketsElsewhere.vue's, drawn where its tag is.
        $elsewhere = file_get_contents(resource_path('js/pages/event-edit/EventTicketsElsewhere.vue'));
        $this->assertSame(1, substr_count($elsewhere, 'id="registration_url" name="registration_url"'), 'the link is asked in one place');

        // A choice that is not the one chosen has its fields switched off, so that a value left in
        // one cannot refuse the save from where nobody can see it, and what they hold is sent by a
        // hidden stand-in instead: one of the two is live at a time, never both.
        $this->assertSame(5, substr_count($elsewhere, '<fieldset class="mb-6 event-fieldset" v-show="ticketChoice === \'external\'" :disabled="ticketChoice !== \'external\'">'));
        $this->assertMatchesRegularExpression('/<template v-if="ticketChoice !== \'external\'">\s*<input type="hidden" name="registration_url" :value="event\.registration_url \|\| \'\'">/', $elsewhere);
        $this->assertStringContainsString('v-model="event.rsvp_limit" v-bind:disabled="ticketChoice !== \'rsvp\'"', $panel);
        $this->assertStringContainsString('<input type="hidden" name="rsvp_limit" v-if="ticketChoice !== \'rsvp\'"', $elsewhere);
        $this->assertStringContainsString('<event-tickets-elsewhere :event="event" :ticket-choice="ticketChoice"', $panel);
        // "No tickets" is always there (a tile since the 2026-11 redesign), and says when it is the
        // one in force.
        $this->assertStringContainsString(':class="{ \'is-on\': ! ticketChoice, \'is-current\': ! ticketChoice }"', $panel);
        $this->assertStringNotContainsString('quick_', $html);
    }

    /**
     * The ticket types ask each question's English name too only on a schedule not written in
     * English, and nothing is read for them where the Tickets tab does not draw its own rows.
     */
    public function test_the_ticket_types_setup_asks_an_english_name_only_off_english(): void
    {
        $this->role->forceFill(['language_code' => 'en'])->save();
        $this->assertFalse((new TicketTypesEditor($this->role->fresh(), true, false))->setup(1)['englishName']);

        $this->role->forceFill(['language_code' => 'es'])->save();
        $this->assertTrue((new TicketTypesEditor($this->role->fresh(), true, false))->setup(1)['englishName']);
        $this->assertNull((new TicketTypesEditor($this->role->fresh(), false, false))->setup(1), 'nothing for a tab that is not drawn');
    }

    /**
     * Each panel says what is in force, not what could be: a row with nothing in it reads "None",
     * an Engagement row gives the setting and then whether it is the schedule's, the three choices
     * of a setting are three different words, and a new public event is published by a button
     * that says so.
     */
    public function test_each_panel_says_what_is_in_force(): void
    {
        $this->role->forceFill(['fan_photos_enabled' => false])->save();
        $event = $this->createEvent($this->role);
        $html = $this->page($this->editUrl($event));

        // What "same as the schedule" comes to, for the summaries and beside each setting's name.
        $this->assertSame(1, preg_match('/^\s*engagementInherited: (\{.*\}),$/m', $html, $seed));
        $this->assertSame(
            ['fan_comments_enabled' => true, 'fan_photos_enabled' => false, 'fan_videos_enabled' => true, 'feedback_enabled' => false],
            json_decode($seed[1], true)
        );
        $this->assertMatchesRegularExpression('/id="fan_comments_enabled_label">Comments<span class="event-tab-aside block font-normal">Schedule: enabled<\/span>/', $html);
        $this->assertMatchesRegularExpression('/id="fan_photos_enabled_label">Photos<span class="event-tab-aside block font-normal">Schedule: disabled<\/span>/', $html);
        $this->assertStringNotContainsString('Same as schedule (', $html, 'the first choice no longer reads as a second "Enabled"');

        $view = file_get_contents(resource_path('views/event/edit.blade.php')).file_get_contents(resource_path('js/pages/event-edit.js'));
        $this->assertStringContainsString("return list.length ? { text: list.join(', '), empty: false } : { text: this.tabLabels.none, empty: true };", $view);
        $this->assertStringContainsString('checkout: line(asked),', $view);
        $this->assertStringContainsString('sales_rules: line(rules),', $view);
        $this->assertStringNotContainsString("@json(__('messages.add_add_on')), empty: true", $view);
        $this->assertStringContainsString("return ! this.eventIsSaved && this.visibility === 'public' ? this.tabLabels.publish : this.tabLabels.save;", $view);

        // Visibility: one line right under the choices says what the chosen one means (or the one
        // being pointed at). A separate list of all four was tried and taken back: it parted each
        // choice from its own text.
        $this->assertStringNotContainsString('event-visibility-key', $html);
        $this->assertSame(1, preg_match('/<div class="mt-2 min-h-\[1\.25rem\]" id="visibility-desc">(.*?)<\/div>/s', $html, $line));
        foreach (['public', 'draft', 'internal', 'unlisted'] as $choice) {
            $this->assertMatchesRegularExpression(
                '/<p class="[^"]*"\s+'.($choice === 'public' ? '' : 'v-cloak\s+').'v-show="\(hoveredVisibility \|\| visibility\) === \''.$choice.'\'">'.preg_quote(e(__('messages.visibility_'.$choice.'_desc')), '/').'<\/p>/',
                $line[1],
                $choice.' has its line, and only the chosen one shows before the page script runs'
            );
        }

        // The price says what it is in, and tickets with no way to be paid say so under the tiles.
        // (a type's price is drawn by EventTicketTypes.vue, in the words its setup carries)
        $this->assertStringContainsString('{{ words.price }} (<span v-cloak v-text="event.ticket_currency_code"></span>)', file_get_contents(resource_path('js/pages/event-edit/EventTicketTypes.vue')));
        $this->assertSame(__('messages.price'), (new TicketTypesEditor($this->role, true, false))->setup(1)['words']['price']);
        $this->assertStringContainsString('v-show="ticketChoice === \'tickets\' && anyTicketPriced && paymentWarning && ! ticketsNeedPro"', $html);

        // Participants are the people on stage; said whether or not anyone is listed.
        $this->assertSame(1, substr_count($html, '<p class="event-hint">'.e(__('messages.participants_help')).'</p>'));
        // The agenda's says why the times went, in its own words (resources/js/pages/event-edit/EventAgenda.vue).
        $this->assertStringContainsString('<p v-if="parts.length && ! showTimes" class="event-hint">{{ words.agenda_show_times_help }}</p>', file_get_contents(resource_path('js/pages/event-edit/EventAgenda.vue')));
        $this->assertStringContainsString('<event-agenda :parts="eventParts" :show-times="agendaShowTimes"', $html);
        $this->assertSame(1, preg_match('/^\s*agendaSetup: (\{.*\}),$/m', $html, $agendaSetup));
        $this->assertSame(__('messages.agenda_show_times_help'), json_decode($agendaSetup[1], true)['words']['agenda_show_times_help']);
    }

    /** The "Same as schedule" choice for sponsors names them, or says the schedule has none. */
    public function test_the_sponsor_choice_names_the_schedules_sponsors(): void
    {
        $event = $this->createEvent($this->role);
        $none = $this->page($this->editUrl($event));
        $said = function (string $html): string {
            $this->assertSame(1, preg_match('/^\s*sponsorsSetup: (\{.*\}),$/m', $html, $setup));

            return json_decode($setup[1], true)['sameAsSchedule'];
        };
        $this->assertSame(__('messages.sponsors_same_help').': '.mb_strtolower(__('messages.none')), $said($none));

        $this->role->forceFill(['sponsor_logos' => json_encode([
            ['logo' => 'sponsor_a.png', 'name' => 'Duff {{ 7*7 }}', 'url' => '', 'tier' => ''],
            ['logo' => 'sponsor_b.png', 'name' => 'Kwik-E-Mart', 'url' => '', 'tier' => ''],
        ])])->save();
        $named = $this->page($this->editUrl($event));
        // The names are the owner's text: in the page's data, which the component prints as text, and
        // nowhere in the markup that Vue compiles.
        $this->assertSame('Duff {{ 7*7 }}, Kwik-E-Mart', $said($named));
        $this->assertStringNotContainsString('Duff', substr($named, strpos($named, '<div id="app">'), strpos($named, 'window.EventEditConfig = {') - strpos($named, '<div id="app">')));
        $this->assertStringContainsString('<span class="event-tile-help">{{ setup.sameAsSchedule }}</span>', file_get_contents(resource_path('js/pages/event-edit/EventSponsors.vue')));

        // Switched off on the schedule: an event that follows it shows none.
        $this->role->forceFill(['show_sponsors' => false])->save();
        $this->assertSame('Duff {{ 7*7 }}, Kwik-E-Mart · '.__('messages.sponsors_hidden'), $said($this->page($this->editUrl($event))));
    }

    /** A sub-schedule is optional, and its empty choice says "None" where it said "Please select". */
    public function test_no_sub_schedule_is_a_choice_that_says_so(): void
    {
        $group = new Group;
        $group->role_id = $this->role->id;
        $group->name = 'Late shows';
        $group->slug = 'late-shows';
        $group->save();

        $html = $this->page($this->createUrl());
        $this->assertMatchesRegularExpression('/<select id="current_role_group_id"[^>]*>\s*<option value="">None<\/option>/', $html);
    }

    /**
     * A calendar that has not been sent the event says why. The tab is only there when the
     * schedule sends its events out, so the reasons are three: members only, cancelled, or not
     * saved since (EventFormPlacementTest renders each).
     */
    public function test_an_event_that_is_not_synced_says_why(): void
    {
        $view = file_get_contents(resource_path('views/event/edit.blade.php'));
        $this->assertSame(2, substr_count($view, '<p class="event-list-sub">{{ $calendarNotSyncedLine }}</p>'));
        foreach (['calendar_not_synced_cancelled', 'calendar_not_synced_draft', 'calendar_not_synced_next_save'] as $key) {
            $this->assertStringContainsString("__('messages.{$key}')", $view);
        }
        $this->assertStringNotContainsString('calendar_not_synced_manual', $view);
    }

    /**
     * Payment, Options, Promo codes and Add-ons were a second row of tabs inside the tab. Each is a
     * row that opens in place; "tickets" is the name for none of them being open.
     */
    public function test_the_tickets_tab_has_rows_where_it_had_tabs(): void
    {
        $event = $this->createEvent($this->role, ['rsvp_enabled' => true]);

        foreach ([$this->createUrl(), $this->editUrl($event)] as $url) {
            $html = $this->page($url);
            $panel = $this->slice($html, '<div id="section-tickets"', 'id="section-participants"');

            $this->assertStringNotContainsString('class="ticket-tab text-center', $panel, 'the strip is gone');
            $at = [];
            foreach (['payment', 'checkout', 'sales_rules', 'promo_codes', 'add_ons'] as $row) {
                // ticket-tab and data-tab are what the Help link reads (layouts/navigation).
                $this->assertSame(1, preg_match_all('/<button type="button" class="event-subrow ticket-tab" data-tab="'.$row.'"[^>]*@click="toggleTicketRow\(\''.$row.'\'\)"/', $panel), "{$row} is a row");
                $this->assertStringContainsString('v-text="ticketRows.'.$row.'.text"', $panel);
                $this->assertStringContainsString('data-ticket-pane="'.$row.'"', $panel);
                $at[$row] = strpos($panel, 'data-tab="'.$row.'"');
            }
            // Payment, then what a buyer is asked and told, then how sales run (all off until turned
            // on), then the extras.
            $sorted = $at;
            asort($sorted);
            $this->assertSame(['payment', 'checkout', 'sales_rules', 'promo_codes', 'add_ons'], array_keys($sorted));
            $this->assertStringNotContainsString('data-tab="options"', $panel, 'the two blocks once run together under one name');
            $this->assertStringContainsString('<div v-show="event.tickets_enabled" data-ticket-pane="tickets">', $panel, 'the ticket types are always showing while tickets are on');
            // Whatever the event's choice, no row is open on an ordinary load.
            $this->assertStringContainsString('activeTicketTab: "tickets",', $html);
        }
    }

    /**
     * A promo code or add-on row left half-filled, in a choice that has since been switched off,
     * refused the save in the browser and again on the server with nothing on screen to say why.
     */
    public function test_promo_codes_and_add_ons_are_disabled_while_tickets_are_off(): void
    {
        $panel = $this->slice($this->page($this->createUrl()), '<div id="section-tickets"', 'id="section-participants"');

        $this->assertSame(2, substr_count($panel, '<fieldset class="event-fieldset" :disabled="! event.tickets_enabled">'));
        foreach (['promo_codes', 'add_ons'] as $pane) {
            $this->assertMatchesRegularExpression('/<fieldset class="event-fieldset" :disabled="! event\.tickets_enabled">\s*<!--[^>]*-->\s*<div v-show="activeTicketTab === \''.$pane.'\'" data-ticket-pane="'.$pane.'"/', $panel);
        }
    }

    public function test_the_payment_row_says_connect_stripe_only_to_someone_with_nothing_connected(): void
    {
        config(['services.stripe_platform.secret' => null]);
        $html = $this->page($this->createUrl());

        // PaymentMethodEventFormTest holds the other half: an owner whose gateway cannot take the
        // currency must never be sent these words.
        $this->assertStringContainsString('paymentWarning: '.json_encode(__('messages.connect_stripe_to_get_paid')).',', $html);
        $this->assertStringContainsString('if (this.anyTicketPriced && this.paymentWarning) {', file_get_contents(resource_path('js/pages/event-edit.js')), 'and only once a price is typed');
    }

    /**
     * The form is unsaved while these are on screen: Connect Stripe (whose onboarding returns to
     * Settings) and the free plan's "See what Pro adds" open in a new tab, as the Payment pane's
     * own button does, so a new event is not left behind half typed.
     */
    public function test_the_ways_out_of_the_tickets_tab_open_in_a_new_tab(): void
    {
        config(['services.stripe_platform.secret' => null]);
        $free = $this->createRole($this->owner, 'talent', ['plan_type' => 'free', 'plan_expires' => null]);
        $html = $this->page($this->createUrl($free));

        foreach (['event-warn-band-act', 'event-pro-note-link'] as $class) {
            $this->assertMatchesRegularExpression('/<a href="[^"]+" target="_blank" rel="noopener" class="'.$class.'">/', $html, "{$class} opens in a new tab");
            $this->assertDoesNotMatchRegularExpression('/<a href="[^"]+" class="'.$class.'">/', $html, "{$class} never navigates the form away");
        }
    }

    /** Asked for by name: the venue picker and the email and phone lookup moved, and must not be lost. */
    public function test_location_keeps_the_saved_venue_list_and_the_lookup_by_email_or_phone(): void
    {
        $this->createRole($this->owner, 'venue', ['name' => 'Blue Note', 'address1' => '131 W 3rd St', 'city' => 'New York']);
        $html = $this->page($this->createUrl());
        $location = $this->slice($html, 'id="event-location"', 'id="event-about"');

        $this->assertStringContainsString('<select id="selected_venue"', $location);
        $this->assertStringContainsString('v-model="selectedVenue"', $location);
        $this->assertStringContainsString('venueType: "use_existing",', $html);

        // The lookup: leaving the email searches, the phone searches as it is typed, the results
        // can be selected, and the invitation is still offered.
        $this->assertMatchesRegularExpression('/id="venue_email"[^>]*@blur="searchVenues"/', $location);
        $this->assertStringContainsString('name="venue_phone"', $location);
        $this->assertStringContainsString('@click="selectVenue(venue)"', $location);
        $this->assertStringContainsString('@click="openVenueContact"', $location);
        foreach (['venue_id', 'venue_submitted', 'venue_details_editable', 'venue_name', 'venue_address1', 'venue_city', 'venue_state', 'venue_postal_code', 'venue_website'] as $field) {
            $this->assertStringContainsString('name="'.$field.'"', $location, "{$field} is still posted from the Event tab");
        }
    }

    /**
     * A FIRST event is one focused column (the 2026-11 design, "Add your first event"), which is
     * also what leaves the setup guide's card its place beside it; the flyer follows the location
     * so the place stays on the first screen. Every later event, new or existing, has the tabs:
     * adding an event looks like editing one (2026-11-24).
     */
    public function test_a_first_event_is_one_column_and_a_later_one_has_the_tabs(): void
    {
        $first = $this->page($this->createUrl());
        $this->assertStringContainsString('data-first-event-lead', $first, 'sanity check: this is a first event');
        $this->assertStringContainsString('<div class="event-tab event-tab-first max-w-xl">', $first);
        $this->assertSame(1, substr_count($first, 'id="flyer_image"'), 'the flyer field is rendered exactly once');
        $this->assertGreaterThan(strpos($first, 'id="event-location"'), strpos($first, 'id="flyer_image"'));
        $this->assertStringContainsString('<div class="max-w-xl">', $this->slice($first, '<div id="section-tickets"', 'id="ticket_choice_rsvp"'));
        $this->assertStringContainsString(e(__('messages.first_event_optional_label')), $first);
        $this->assertStringContainsString('class="event-first-more"', $first, 'a first event folds the later tabs into More options');

        $event = $this->createEvent($this->role, ['user_id' => $this->owner->id]);
        $later = $this->page($this->createUrl());
        $this->assertStringNotContainsString('data-first-event-lead', $later);
        $this->assertStringNotContainsString('event-first-stack lg:col-span-12', $later, 'a later new event is not the one column');
        $this->assertStringContainsString('lg:col-span-9 space-y-6 lg:space-y-0', $later, 'a later new event has the tabs, as editing does');
        $this->assertStringContainsString('<div class="event-tab">', $later);
        $this->assertStringNotContainsString('<div class="ap-card rounded-xl event-main-card">', $later);
        $this->assertSame(1, substr_count($later, 'id="flyer_image"'));
        $this->assertLessThan(strpos($later, 'id="event-location"'), strpos($later, 'id="flyer_image"'));
        $this->assertStringContainsString('class="event-save-bar"', $later);
        $this->assertStringNotContainsString('class="event-save-bar is-stacked"', $later);

        $edit = $this->page($this->editUrl($event));
        $this->assertStringContainsString('lg:col-span-9 space-y-6 lg:space-y-0', $edit, 'an event that exists keeps its tabs');
        $this->assertStringContainsString('<div class="event-tab">', $edit);
        $this->assertStringNotContainsString('<div class="ap-card rounded-xl event-main-card">', $edit);
        $this->assertLessThan(strpos($edit, 'id="event-location"'), strpos($edit, 'id="flyer_image"'));
        $this->assertStringContainsString('<div class="event-tickets-wide">', $this->slice($edit, '<div id="section-tickets"', 'id="ticket_choice_rsvp"'));
        $this->assertStringContainsString('class="event-save-bar"', $edit);

        // The user guide says the same: it described every new event as the one column.
        $guide = file_get_contents(resource_path('views/marketing/docs/creating-events.blade.php'));
        $this->assertStringContainsString('Adding an event uses the same page as editing one, with the tabs beside the form. The very first event you create is laid out differently, as one column', $guide);
        $this->assertStringNotContainsString('A new event is added on one page', $guide);
    }

    public function test_the_recent_venues_are_the_ones_this_schedule_was_last_at(): void
    {
        $venues = [];
        foreach (['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo'] as $name) {
            $venues[$name] = $this->createRole($this->owner, 'venue', ['name' => $name.' Hall']);
        }

        // Oldest to newest: Delta, Alpha, Echo, Bravo. Charlie has never been played.
        foreach (['Delta', 'Alpha', 'Echo', 'Bravo'] as $name) {
            $event = $this->createEvent($this->role, ['name' => 'At '.$name]);
            $event->roles()->attach($venues[$name]->id, ['is_accepted' => true]);
        }
        // Somebody else's night at Charlie is not this schedule's.
        $other = $this->createRole($this->owner, 'talent');
        $this->createEvent($other)->roles()->attach($venues['Charlie']->id, ['is_accepted' => true]);

        $ids = array_map(fn ($name) => UrlUtils::encodeId($venues[$name]->id), ['Bravo', 'Echo', 'Alpha']);
        $this->assertStringContainsString('recentVenueIds: '.json_encode($ids).',', $this->page($this->createUrl()));
    }

    public function test_a_short_venue_list_is_its_own_shortcut(): void
    {
        foreach (['Alpha', 'Bravo', 'Charlie'] as $name) {
            $venue = $this->createRole($this->owner, 'venue', ['name' => $name.' Hall']);
            $this->createEvent($this->role)->roles()->attach($venue->id, ['is_accepted' => true]);
        }

        $this->assertStringContainsString('recentVenueIds: [],', $this->page($this->createUrl()));
    }

    /**
     * Until 2026-10 a curator that listed an event was given its form with the Event tab and no
     * Tickets panel, and this held what that page left out. Listing an event is no longer editing
     * it (EventListingRightsTest), so the curator is sent back, and what it is sent holds none of
     * it either. EventTicketSetupProtectionTest holds the same from the save's side.
     */
    public function test_a_curator_that_only_lists_the_event_is_given_neither_its_form_nor_its_tickets(): void
    {
        $event = $this->createEvent($this->role, ['tickets_enabled' => true]);
        $this->createTicket($event, ['type' => 'SECRETTIER', 'price' => 25]);

        $curatorUser = $this->createOwner();
        $curator = $this->createRole($curatorUser, 'curator');
        $event->roles()->attach($curator->id, ['is_accepted' => true]);

        $response = $this->actingAs($curatorUser)->get($this->editUrl($event, $curator));

        $response->assertRedirect();
        $html = (string) $response->getContent();
        $this->assertStringNotContainsString('id="edit-form"', $html);
        $this->assertStringNotContainsString('id="section-tickets"', $html);
        $this->assertStringNotContainsString('SECRETTIER', $html);

        // Control: the schedule's own owner is given the form, and the tickets with it.
        $own = $this->page($this->editUrl($event, $this->role));
        $this->assertStringContainsString('id="section-tickets"', $own);
        $this->assertStringContainsString('SECRETTIER', $own);
    }

    public function test_a_later_event_lands_on_a_strip_with_its_link_and_what_it_lacks(): void
    {
        // The first event keeps its panel.
        $this->createEvent($this->role, ['user_id' => $this->owner->id]);

        $response = $this->actingAs($this->owner)->post(route('event.store', ['subdomain' => $this->role->subdomain]), [
            'name' => 'Second Night',
            'starts_at' => now()->addDays(9)->format('Y-m-d').' 20:00:00',
            'duration' => 2,
        ]);

        $response->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('first_event_created');
        $created = session('event_created');
        $this->assertIsArray($created);
        $this->assertSame('Second Night', $created['name']);
        $this->assertFalse($created['has_location']);
        $this->assertFalse($created['has_tickets']);
        $this->assertFalse($created['is_draft']);
        $this->assertNotEmpty($created['url']);

        $html = $this->actingAs($this->owner)->withSession(['event_created' => $created])
            ->get(route('role.view_admin', ['subdomain' => $this->role->subdomain, 'tab' => 'schedule']))->assertOk()->getContent();
        $strip = $this->slice($html, 'id="event-created-strip"', '</script>');

        $this->assertStringContainsString(e(__('messages.event_created_on_schedule', ['name' => 'Second Night'])), $strip);
        $this->assertStringContainsString($created['edit_url'].'#section-venue', $strip);
        $this->assertStringContainsString($created['edit_url'].'#section-tickets', $strip);
        $this->assertStringContainsString('data-url="'.e($created['url']).'"', $strip);
    }

    public function test_the_strip_offers_nothing_an_event_already_has(): void
    {
        $this->createEvent($this->role, ['user_id' => $this->owner->id]);

        $this->actingAs($this->owner)->post(route('event.store', ['subdomain' => $this->role->subdomain]), [
            'name' => 'Online Night',
            'starts_at' => now()->addDays(9)->format('Y-m-d').' 20:00:00',
            'duration' => 2,
            'event_url' => 'https://example.org/stream',
            'rsvp_enabled' => 1,
            'is_draft' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $created = session('event_created');
        $this->assertTrue($created['has_location'], 'an online link is a location');
        $this->assertTrue($created['has_tickets']);
        $this->assertTrue($created['is_draft']);
        $this->assertNull($created['url'], 'a draft has no public page to link to');

        $html = $this->actingAs($this->owner)->withSession(['event_created' => $created])
            ->get(route('role.view_admin', ['subdomain' => $this->role->subdomain, 'tab' => 'schedule']))->assertOk()->getContent();
        $strip = $this->slice($html, 'id="event-created-strip"', "\n</div>\n");

        $this->assertStringContainsString(e(__('messages.event_created_as_draft', ['name' => 'Online Night'])), $strip);
        $this->assertStringNotContainsString('#section-venue', $strip);
        $this->assertStringNotContainsString('#section-tickets', $strip);
        $this->assertStringNotContainsString('id="event-created-copy"', $strip);
    }

    public function test_a_first_event_saved_without_a_place_is_offered_one_first(): void
    {
        $this->actingAs($this->owner)->post(route('event.store', ['subdomain' => $this->role->subdomain]), [
            'name' => 'Opening Night',
            'starts_at' => now()->addDays(9)->format('Y-m-d').' 20:00:00',
            'duration' => 2,
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('event_created');

        $first = session('first_event_created');
        $this->assertIsArray($first);
        $this->assertFalse($first['has_location']);
    }
}
