<?php

namespace Tests\Feature;

use App\Models\CarpoolOffer;
use App\Models\CarpoolReport;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Process\Process;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Two things about the event form's markup that broke real actions without failing anything.
 *
 * A form inside the form. The carpool tab wrote its "remove offer" and "dismiss report" forms
 * inside the event form. A browser drops the first nested <form> tag, so that form's
 * _method=DELETE became a field of the event form, after the event's own _method=put. PHP keeps
 * the last one, the update route only accepts PUT, and every save of an event with a carpool
 * offer answered 405 - while that offer's Remove button submitted the event.
 *
 * A link to an id that is not there. Notification emails, push messages and seventeen redirects
 * linked to #section-fan-content and #section-polls, which name tabs inside Engagement and have
 * no element of their own, so all of them opened the form's first section.
 */
class EventFormStructureTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true]);
    }

    /** @return array{0: User, 1: Role, 2: Event, 3: CarpoolOffer, 4: CarpoolReport} */
    private function eventWithCarpool(): array
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue', ['carpool_enabled' => true]);
        $event = $this->createEvent($venue);
        $driver = $this->createOwner();
        $reporter = $this->createOwner();

        // Two offers, each reported: the browser treats the first nested form differently from the
        // rest, so one of each is not enough to see every button's owner.
        foreach (['Brooklyn', 'Queens'] as $city) {
            $offer = CarpoolOffer::create([
                'event_id' => $event->id, 'user_id' => $driver->id, 'role_id' => $venue->id,
                'event_date' => now()->addDays(7)->format('Y-m-d'), 'direction' => 'to_event', 'city' => $city,
                'departure_time' => '18:30', 'meeting_point' => 'Atlantic Ave', 'total_spots' => 3, 'status' => 'active',
            ]);
            $report = CarpoolReport::create([
                'reporter_user_id' => $reporter->id, 'reported_user_id' => $driver->id,
                'carpool_offer_id' => $offer->id, 'reason' => 'late',
            ]);
        }

        return [$owner, $venue, $event, $offer, $report];
    }

    private function editUrl(Role $role, Event $event): string
    {
        return route('event.edit', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]);
    }

    /** From the event form's opening tag to the first closing tag after it. */
    private function mainForm(string $html): string
    {
        $start = strpos($html, 'id="edit-form"');
        $this->assertNotFalse($start, 'the event form was rendered');
        $end = strpos($html, '</form>', $start);

        return substr($html, $start, $end - $start);
    }

    public function test_the_event_form_holds_no_other_form(): void
    {
        [$owner, $venue, $event] = $this->eventWithCarpool();

        $html = $this->actingAs($owner)->get($this->editUrl($venue, $event))->assertOk()->getContent();

        $this->assertStringContainsString('carpool/remove-offer', $html, 'sanity check: the carpool actions were rendered');
        $this->assertStringContainsString('carpool/dismiss-report', $html);

        $form = $this->mainForm($html);

        $this->assertStringNotContainsString('<form', $form, 'a form nested in the event form posts its fields with the event');
        $this->assertSame(1, substr_count($form, 'name="_method"'), 'the event form carries its own method override and no other');
        $this->assertStringContainsString('name="starts_at"', $form, 'sanity check: this is the whole event form, not a fragment of it');
    }

    /** A button outside its form reaches it by id. One that names a form that is not there does nothing. */
    public function test_every_button_that_names_a_form_names_one_that_exists(): void
    {
        [$owner, $venue, $event] = $this->eventWithCarpool();

        $html = $this->actingAs($owner)->get($this->editUrl($venue, $event))->assertOk()->getContent();

        preg_match_all('/<button[^>]*\sform="([^"{}]+)"/', $html, $buttons);
        preg_match_all('/<form[^>]*\sid="([^"]+)"/', $html, $forms);

        $this->assertGreaterThanOrEqual(4, count($buttons[1]), 'the four carpool buttons were found');
        $this->assertSame([], array_values(array_diff(array_unique($buttons[1]), $forms[1])));
    }

    /**
     * A browser fires `input` and then `change` when a person picks from a dropdown, and Vue
     * redraws between the two if the page's data was written to on the first. The redraw puts a
     * dropdown back on the value its model still holds, so `change` reads the old value: from
     * 1.0.135 the form's unsaved-changes listener did exactly that, and no venue, frequency,
     * payment method or performer could be picked from a list. A checkbox bound to a list (the
     * ticket types a promo code covers) was unticked again the same way.
     *
     * tests/Browser/EventFormJourneyTest.php picks from a list by hand, which is the real check.
     * This reads the same rule off the page, where a run without a browser can see it.
     */
    public function test_the_forms_own_listener_leaves_a_dropdown_to_its_change_event(): void
    {
        [$owner, $venue, $event] = $this->eventWithCarpool();

        $this->actingAs($owner)->get($this->editUrl($venue, $event))->assertOk();
        // The listener is in the form's script, a Vite module since F1.
        $html = file_get_contents(resource_path('js/pages/event-edit.js'));

        $this->assertSame(1, preg_match("/dirtyForm\.addEventListener\('input', \(e\) => \{(.*?)\}\);/s", $html, $listener), 'the form hears every input in one place');
        $guard = strpos($listener[1], 'if (this.saysItWithChange(e.target))');
        $this->assertNotFalse($guard, 'a control that says its value with change is not acted on at its input');

        foreach (['this.markDirty(', 'this.readPlainFields('] as $write) {
            $at = strpos($listener[1], $write);
            $this->assertNotFalse($at, 'sanity check: this is the listener that writes to the page');
            $this->assertLessThan($at, $guard, $write.' runs only after the guard has let the event through');
        }

        $this->assertSame(1, preg_match('/saysItWithChange\(el\) \{(.*?)\n      \},/s', $html, $helper));
        foreach (["el.tagName === 'SELECT'", "el.type === 'checkbox'", "el.type === 'radio'"] as $kind) {
            $this->assertStringContainsString($kind, $helper[1]);
        }
        $this->assertSame(1, preg_match("/dirtyForm\.addEventListener\('change', \(e\) => \{[^\n]*this\.markDirty\(e\.target\)/", $html), 'and the change that follows still counts');
    }

    /**
     * A new event of a schedule was named after the schedule before anybody typed a name, and events
     * went live under it. The field is empty now, with the schedule's name as a hint the page alone
     * knows, and a save with no name is refused by the server too. The page's half is in the
     * browser journey (EventFormJourneyTest).
     */
    public function test_a_new_event_has_no_name_until_one_is_typed(): void
    {
        $owner = $this->createOwner();
        $act = $this->createRole($owner, 'talent', ['name' => 'Riverside Trio']);
        $html = $this->actingAs($owner)->get(route('event.create', ['subdomain' => $act->subdomain]))->assertOk()->getContent();

        preg_match('/<input[^>]*id="event_name"[^>]*>/s', $html, $field);
        $this->assertStringContainsString('v-bind:placeholder="eventNameHint"', $field[0]);
        $this->assertStringNotContainsString('Riverside Trio', $field[0]);
        $this->assertStringContainsString(__('messages.new_event_needs_both'), $html);

        $script = file_get_contents(resource_path('js/pages/event-edit.js'));
        foreach (['newValue.length === 1', 'this.selectedMembers.length === 1'] as $only) {
            $this->assertMatchesRegularExpression('/'.preg_quote($only).' && [\w.]+\[0\]\.id !== this\.roleEncodedId\)/', $script, 'both places that name an event after its one performer leave the schedule itself out');
        }

        $this->post(route('event.store', ['subdomain' => $act->subdomain]), ['name' => '  ', 'starts_at' => now()->addWeek()->format('Y-m-d H:i:s')])
            ->assertSessionHasErrors('name');
        $this->assertSame(0, Event::count());
    }

    public function test_removing_a_carpool_offer_still_works_and_comes_back_to_its_tab(): void
    {
        [$owner, $venue, $event, $offer, $report] = $this->eventWithCarpool();
        $editUrl = $this->editUrl($venue, $event);

        $this->actingAs($owner)->from($editUrl)
            ->delete(route('carpool.admin_dismiss_report', ['subdomain' => $venue->subdomain, 'report_hash' => UrlUtils::encodeId($report->id)]))
            ->assertRedirect($editUrl.'#section-carpool');
        $this->assertNull(CarpoolReport::find($report->id));

        $this->actingAs($owner)->from($editUrl)
            ->delete(route('carpool.admin_remove_offer', ['subdomain' => $venue->subdomain, 'offer_hash' => UrlUtils::encodeId($offer->id)]))
            ->assertRedirect($editUrl.'#section-carpool');
        $this->assertNotSame('active', CarpoolOffer::find($offer->id)->status);
    }

    /** What the server does with the request the old markup produced. Pins why nesting matters. */
    public function test_an_update_carrying_a_delete_override_is_refused(): void
    {
        [$owner, $venue, $event] = $this->eventWithCarpool();

        $this->actingAs($owner)
            ->post(route('event.update', ['subdomain' => $venue->subdomain, 'hash' => UrlUtils::encodeId($event->id)]), ['_method' => 'DELETE', 'name' => 'Renamed'])
            ->assertStatus(405);
    }

    /**
     * Every #section-... fragment the application builds has to land somewhere: an element on one
     * of the three tabbed forms, or a fragment the event form resolves to a tab of its own.
     */
    public function test_every_section_fragment_the_app_builds_exists(): void
    {
        $known = [];
        foreach (['event/edit', 'role/edit', 'profile/edit'] as $view) {
            preg_match_all('/id="(section-[a-z-]+)"/', file_get_contents(resource_path("views/{$view}.blade.php")), $ids);
            $known = array_merge($known, $ids[1]);
        }
        $known = array_merge($known, $this->aliases());

        $built = [];
        $files = Finder::create()->files()->name('*.php')
            ->in([app_path(), resource_path('views')])
            ->notPath('marketing');
        foreach ($files as $file) {
            preg_match_all('/#(section-[a-z-]+)/', $file->getContents(), $found);
            foreach ($found[1] as $fragment) {
                $built[$fragment][] = $file->getRelativePathname();
            }
        }

        $this->assertGreaterThan(20, count($built), 'the scan found the fragments, not nothing');
        $this->assertArrayHasKey('section-fan-content', $built, 'sanity check: the scan sees the fragment this test exists for');

        $dead = array_diff_key($built, array_flip($known));
        $this->assertSame([], array_map(fn ($files) => array_values(array_unique($files)), $dead));
    }

    /** The aliases are JavaScript, so they are run, not read. */
    public function test_the_fragments_that_name_an_engagement_tab_resolve_to_it(): void
    {
        // The form's script is a Vite module (resources/js/pages/event-edit.js), so the block is read
        // from there; the page's data island stands in as an empty object.
        $module = file_get_contents(resource_path('js/pages/event-edit.js'));

        $this->assertSame(1, preg_match('#// event-section-aliases:start(.*?)// event-section-aliases:end#s', $module, $block));

        // [hash, query, tab, Engagement row, Page content row, element brought into view]
        $cases = [
            ['#section-fan-content', '', 'section-engagement', 'fan_content', '', ''],
            // Approving fan content from a page opened on the polls tab comes back with both.
            ['#section-fan-content', '?engagement=polls', 'section-engagement', 'fan_content', '', ''],
            ['#section-polls', '', 'section-engagement', 'polls', '', ''],
            ['#section-carpool', '?engagement=feedback', 'section-engagement', 'carpool', '', ''],
            ['#section-engagement', '?engagement=carpool', 'section-engagement', 'carpool', '', ''],
            // Nothing named, or nonsense: the tab opens with every row closed.
            ['#section-engagement', '?engagement=nonsense', 'section-engagement', '', '', ''],
            ['#section-engagement', '', 'section-engagement', '', '', ''],
            ['#section-tickets', '', 'section-tickets', '', '', ''],
            ['#section-page', '', 'section-page', '', '', ''],
            ['', '', '', '', '', ''],
            // Tabs that were folded into others. Links to them are in sent email and in bookmarks.
            ['#section-venue', '', 'section-details', '', '', ''],
            ['#section-recurring', '', 'section-details', '', '', ''],
            ['#section-schedules', '', 'section-listing', '', '', ''],
            // Gallery and Sponsors are rows of Page content, and Calendar sync the end of Listing
            // (2026-10): the row opens, or the block comes into view.
            ['#section-gallery', '', 'section-page', '', 'gallery', ''],
            ['#section-event-settings', '', 'section-page', '', 'sponsors', ''],
            ['#section-calendar-sync', '', 'section-listing', '', '', 'listing-calendar-sync'],
            ['#section-google-calendar', '', 'section-listing', '', '', 'listing-calendar-sync'],
            ['#section-microsoft-calendar', '?engagement=polls', 'section-listing', 'polls', '', 'listing-calendar-sync'],
            // The FAQ, a row of the About card (2026-12): the Event tab, with the row in view.
            ['#section-faq', '', 'section-details', '', '', 'event-faq'],
        ];

        $script = 'const window = {}; const EventEditConfig = {};'.$block[1]
            .'const cases = '.json_encode($cases).';'
            .'console.log(JSON.stringify(cases.map(c => { const r = window.resolveEventSectionHash(c[0], c[1]); return [c[0], c[1], r.section, r.engagementTab, r.pageTab, r.focus]; })));';

        $process = new Process(['node', '-e', $script]);
        $process->setTimeout(30);
        $process->run();

        $this->assertTrue($process->isSuccessful(), "The alias resolver did not run in Node. If node is missing, install it - this test must not be skipped.\n".$process->getErrorOutput());
        $this->assertSame($cases, json_decode($process->getOutput(), true));
    }

    /**
     * The Help button reads the raw fragment, so each alias needs its own entry in the map the
     * layout inlines for this page (HelpLink::anchorMap() answers for the current request).
     */
    public function test_each_alias_has_a_help_page(): void
    {
        [$owner, $venue, $event] = $this->eventWithCarpool();

        $pages = [
            $this->editUrl($venue, $event),
            route('event.create', ['subdomain' => $venue->subdomain]),
        ];

        foreach ($pages as $url) {
            $html = $this->actingAs($owner)->get($url)->assertOk()->getContent();

            foreach ($this->aliases() as $alias) {
                $this->assertMatchesRegularExpression('/"'.preg_quote($alias, '/').'":"[^"]*docs[^"]*#[a-z-]+"/', $html, "{$alias} on {$url}");
            }
        }
    }

    /** @return string[] */
    private function aliases(): array
    {
        $view = file_get_contents(resource_path('views/event/edit.blade.php')).file_get_contents(resource_path('js/pages/event-edit.js'));
        $this->assertSame(1, preg_match('/window\.eventSectionAliases = \{(.*?)\};/s', $view, $block));
        preg_match_all("/'(section-[a-z-]+)':/", $block[1], $keys);
        $this->assertNotEmpty($keys[1]);

        return $keys[1];
    }

    /**
     * The time lists step every quarter of an hour: at half hours, an agenda part could not be
     * picked to start at 9:45 or end at 10:15 (a customer, 2026-11-18), nor an event start there.
     * A time typed by hand may still be any minute. Mutation: put either list back on 30.
     */
    public function test_the_time_lists_step_every_quarter_hour(): void
    {
        $form = file_get_contents(resource_path('views/event/edit.blade.php')).file_get_contents(resource_path('js/pages/event-edit.js')).file_get_contents(resource_path('js/pages/event-edit/times.js'));

        $this->assertStringContainsString('var TIME_STEP_MINUTES = 15;', $form);
        $this->assertSame(2, substr_count($form, 'm += TIME_STEP_MINUTES'), 'the event and the agenda pickers both read the step');
        $this->assertStringNotContainsString('m += 30', $form);
        $this->assertStringNotContainsString('m += 30', file_get_contents(resource_path('views/event/import.blade.php')));
    }
}
