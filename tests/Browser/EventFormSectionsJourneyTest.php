<?php

namespace Tests\Browser;

use App\Models\Event;
use App\Models\EventPart;
use App\Models\EventPoll;
use App\Models\ParticipantBooking;
use App\Models\PromoCode;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Models\Ticket;
use App\Models\TicketPreset;
use App\Models\User;
use App\Services\Storage\StoredFiles;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The event form's Polls and Sponsors, typed and pressed by hand, saved, and read back from the
 * database.
 *
 * EventFormJourneyTest has their rows and what the save bar says. Nothing typed a poll or added a
 * sponsor and saved it, and both are lists the page's script draws and posts: a field that goes
 * missing there is a poll or a sponsor lost, with no error anywhere.
 */
class EventFormSectionsJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private const POLLS = '[data-engagement-pane="polls"]';

    private const SPONSORS = '#page-tab-sponsors';

    private User $owner;

    private Role $talent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now()]);

        $role = new Role;
        $role->subdomain = 'sectionstalent';
        $role->user_id = $this->owner->id;
        $role->type = 'talent';
        $role->name = 'Sections Quartet';
        $role->email = 'sectionstalent@gmail.com';
        $role->timezone = 'America/New_York';
        $role->email_verified_at = now();
        $role->plan_type = 'enterprise';
        $role->plan_expires = now()->addYear()->format('Y-m-d');
        $role->save();
        $role->users()->attach($this->owner->id, ['level' => 'owner']);
        $this->talent = $role->fresh();
    }

    private function makeEvent(array $attrs = []): Event
    {
        $event = new Event;
        $event->user_id = $this->owner->id;
        $event->creator_role_id = $this->talent->id;
        $event->name = 'Jazz Night';
        $event->slug = 'jazz-night';
        $event->starts_at = Carbon::now()->addDays(10)->setTime(18, 0)->format('Y-m-d H:i:s');
        $event->duration = 2;
        foreach ($attrs as $key => $value) {
            $event->{$key} = $value;
        }
        $event->save();
        $event->roles()->attach($this->talent->id, ['is_accepted' => true]);

        return $event->fresh();
    }

    private function makePoll(Event $event, string $question, array $options, array $attrs = []): EventPoll
    {
        return EventPoll::create($attrs + ['event_id' => $event->id, 'question' => $question, 'options' => $options, 'is_active' => true, 'sort_order' => 0]);
    }

    private function open(Browser $browser, Event $event, string $fragment): void
    {
        // See EventFormJourneyTest::leave(): the same address from a changed form is not a load.
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/sectionstalent/edit-event/'.UrlUtils::encodeId($event->id).'?visit='.uniqid().$fragment)
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.vueApp !== undefined && window.vueApp.dirtyArmed', 15)
            ->pause(500);
    }

    private function save(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
        $browser->waitUntil('! window.location.pathname.includes("edit-event")', 25);
    }

    /** Pressed, and expected to stay on the form. */
    private function saveHeld(Browser $browser): void
    {
        $browser->script('document.getElementById("edit-form").requestSubmit();');
        $browser->pause(700);
        $this->assertStringContainsString('edit-event', $browser->driver->getCurrentURL(), 'the save was held');
    }

    /** A name longer than the server stores, set past the field's own limit: only the server objects. */
    private function refuseOverTheName(Browser $browser): void
    {
        $browser->script('
            window.__beforeRefusal = true;
            var name = document.getElementById("event_name");
            name.value = "x".repeat(300);
            name.dispatchEvent(new Event("input", { bubbles: true }));
        ');
        $browser->pause(200);
        $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
        $browser->waitUntil('window.__beforeRefusal === undefined && window.vueApp !== undefined && window.location.pathname.includes("edit-event")', 25);
        $browser->pause(800);
        $browser->script('var name = document.getElementById("event_name"); name.value = "Jazz Night"; name.dispatchEvent(new Event("input", { bubbles: true }));');
    }

    /** To the middle of the window: the save bar sits over the bottom of the page. */
    private function center(Browser $browser, string $selector): void
    {
        $browser->waitFor($selector, 5);
        $browser->script('document.querySelector('.json_encode($selector).').scrollIntoView({ block: "center" });');
        $browser->pause(150);
    }

    private function press(Browser $browser, string $selector): void
    {
        $this->center($browser, $selector);
        $browser->click($selector)->pause(250);
    }

    /**
     * Over what the field holds, key by key. Not clear(): it empties the field with a `change` and
     * no `input`, so the page's script never hears it and puts the old text back.
     */
    private function typeIn(Browser $browser, string $selector, string $text): void
    {
        $this->center($browser, $selector);
        $browser->click($selector);
        $browser->script('document.querySelector('.json_encode($selector).').select();');
        $browser->driver->getKeyboard()->sendKeys($text);
        $browser->pause(150);
    }

    private function barText(Browser $browser): string
    {
        return trim(preg_replace('/\s+/', ' ', $browser->script('return document.querySelector(".event-save-status").innerText;')[0]));
    }

    private function text(Browser $browser, string $selector): string
    {
        return trim(preg_replace('/\s+/', ' ', (string) $browser->script('var el = document.querySelector('.json_encode($selector).'); return el ? el.innerText : "";')[0]));
    }

    private function values(Browser $browser, string $selector): array
    {
        return $browser->script('return Array.prototype.map.call(document.querySelectorAll('.json_encode($selector).'), function (el) { return el.value; });')[0];
    }

    /** What the form would send for names that start this way, in order. */
    private function posted(Browser $browser, string $prefix): array
    {
        return $browser->script('
            return Array.from(new FormData(document.getElementById("edit-form"))).filter(function (pair) {
                return pair[0].indexOf('.json_encode($prefix).') === 0;
            }).map(function (pair) { return pair[0] + "=" + (pair[1] instanceof File ? pair[1].name : pair[1]); });
        ')[0];
    }

    private function pollCard(int $n): string
    {
        return self::POLLS.' .space-y-4 > div:nth-child('.$n.')';
    }

    private function option(int $poll, int $n): string
    {
        // The line of one option: an input of its own and, past two, its Remove.
        return $this->pollCard($poll).' .mb-4 > div:nth-of-type('.$n.')';
    }

    private const QUESTION = ' input[maxlength="500"]';

    private const OPTION = ' input[maxlength="200"]';

    public function test_a_poll_typed_on_the_form_is_the_poll_that_is_saved(): void
    {
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-polls');
            $this->assertSame(__('messages.no_polls'), $this->text($browser, self::POLLS.' > p'));
            $this->assertSame([], $this->posted($browser, 'polls'));
            $this->assertSame('No unsaved changes', $this->barText($browser));

            // Adding one is a change, though nothing has been typed.
            $this->press($browser, self::POLLS.' > button');
            $this->assertStringContainsString('Engagement', $this->barText($browser));
            $this->assertSame(['', ''], $this->values($browser, $this->pollCard(1).self::OPTION), 'two options to begin with');

            $this->typeIn($browser, $this->pollCard(1).self::QUESTION, 'Which song first?');
            $this->assertSame('Which song first?', $this->text($browser, '.engagement-tab[data-tab="polls"] .event-row-summary'), 'the row says the question');
            $this->typeIn($browser, $this->option(1, 1).' input', 'So What');

            // Enter in a field of a poll is not Save.
            $browser->keys($this->option(1, 1).' input', '{enter}')->pause(300);
            $this->assertFalse($browser->script('return window.vueApp.formSubmitAttempted;')[0]);

            $this->typeIn($browser, $this->option(1, 2).' input', 'Freddie');
            $this->press($browser, $this->pollCard(1).' .mb-4 > .justify-between button:first-child');
            $this->typeIn($browser, $this->option(1, 3).' input', 'Blue in Green');

            // With a third, each can go. The second does.
            $this->press($browser, $this->option(1, 2).' button');
            $this->assertSame(['So What', 'Blue in Green'], $this->values($browser, $this->pollCard(1).self::OPTION));
            $this->assertSame(0, count($browser->elements($this->pollCard(1).' .event-icon-btn')), 'never fewer than two');

            // Guests may add options, and theirs are asked about; switching the first off takes the second with it.
            $switches = $this->pollCard(1).' .mb-3.space-y-2 > div';
            $this->press($browser, $switches.':nth-child(1) label');
            $this->press($browser, $switches.':nth-child(2) label');
            $this->assertSame(['polls[0][hash]=', 'polls[0][question]=Which song first?', 'polls[0][options]=["So What","Blue in Green"]', 'polls[0][allow_user_options]=1', 'polls[0][require_option_approval]=1'], $this->posted($browser, 'polls'));
            $this->press($browser, $switches.':nth-child(1) label');
            $this->assertSame(1, count($browser->elements($switches)), 'the second switch belongs to the first');
            $this->assertSame('polls[0][require_option_approval]=0', $this->posted($browser, 'polls')[4]);
            $this->press($browser, $switches.':nth-child(1) label');

            $this->save($browser);
        });

        $poll = EventPoll::where('event_id', $event->id)->sole();
        $this->assertSame('Which song first?', $poll->question);
        $this->assertSame(['So What', 'Blue in Green'], $poll->options);
        $this->assertTrue($poll->allow_user_options);
        $this->assertFalse($poll->require_option_approval);

        // Opened again: the same poll, changed, and not a second one.
        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-polls');
            $this->assertSame('No unsaved changes', $this->barText($browser), 'opening it is not an edit');
            $this->assertSame(['So What', 'Blue in Green'], $this->values($browser, $this->pollCard(1).self::OPTION));
            $this->typeIn($browser, $this->pollCard(1).self::QUESTION, 'Which song last?');
            $this->assertStringContainsString('Engagement', $this->barText($browser), 'typing in it is');
            $this->typeIn($browser, $this->option(1, 2).' input', 'All Blues');
            $this->save($browser);
        });

        $again = EventPoll::where('event_id', $event->id)->sole();
        $this->assertSame($poll->id, $again->id);
        $this->assertSame('Which song last?', $again->question);
        $this->assertSame(['So What', 'All Blues'], $again->options);
    }

    /** Up to five, one with no hash can be taken off again, and an unfinished one holds the save. */
    public function test_polls_stop_at_five_and_an_unfinished_one_is_shown(): void
    {
        $event = $this->makeEvent();
        foreach (['One?', 'Two?', 'Three?', 'Four?'] as $i => $question) {
            $this->makePoll($event, $question, ['Yes', 'No'], ['sort_order' => $i]);
        }

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-polls');
            $this->press($browser, self::POLLS.' > button');
            $this->assertSame(5, count($browser->elements(self::POLLS.self::QUESTION)));
            $this->assertSame(0, count($browser->elements(self::POLLS.' > button')), 'no sixth');
            // A saved poll is closed or deleted; only one never saved is simply removed.
            $this->assertSame(0, count($browser->elements($this->pollCard(1).' .mb-4 > .justify-between .text-red-600')));

            $this->typeIn($browser, $this->pollCard(5).self::QUESTION, 'Five?');
            $browser->script('window.showEventSection("section-details");');
            $this->saveHeld($browser);
            $browser->waitFor(self::POLLS.' .bg-red-50', 5);
            $this->assertSame('A poll needs a question and at least two options.', $this->text($browser, self::POLLS.' .bg-red-50'));

            $this->press($browser, $this->pollCard(5).' .mb-4 > .justify-between .text-red-600');
            $this->assertSame(['One?', 'Two?', 'Three?', 'Four?'], $this->values($browser, self::POLLS.self::QUESTION));
            $this->save($browser);
        });

        $this->assertSame(['One?', 'Two?', 'Three?', 'Four?'], EventPoll::where('event_id', $event->id)->orderBy('sort_order')->pluck('question')->all());
    }

    /** Close, reopen, approve, turn down and delete are done at once, and none of them is an unsaved change. */
    public function test_the_buttons_of_a_saved_poll_act_at_once_and_leave_the_form_clean(): void
    {
        $event = $this->makeEvent();
        $voted = $this->makePoll($event, 'Which song first?', ['So What', 'Freddie'], [
            'allow_user_options' => true, 'require_option_approval' => true,
            'pending_options' => [['label' => 'All {{ 7 * 7 }} Blues'], ['label' => 'Wonderwall']],
        ]);
        foreach ([0, 0, 1] as $option) {
            $voted->votes()->create(['user_id' => User::factory()->create()->id, 'option_index' => $option, 'event_date' => '2030-01-01']);
        }
        $other = $this->makePoll($event, 'Encore?', ['Yes', 'No'], ['sort_order' => 1]);

        $this->browse(function (Browser $browser) use ($event, $voted, $other) {
            $this->open($browser, $event, '#section-polls');
            $browser->script('window.confirm = function (q) { window._asked = q; return true; };');

            // Voted on: the options are read, not typed.
            $this->assertSame(0, count($browser->elements($this->pollCard(1).self::OPTION)));
            $card = $this->text($browser, $this->pollCard(1));
            $this->assertStringContainsString('So What 2 (67%)', $card);
            $this->assertStringContainsString('Freddie 1 (33%)', $card);
            $this->assertStringContainsString('3 votes', $card);
            $this->assertStringContainsString(__('messages.cannot_edit_poll_with_votes'), $card);
            $this->assertStringContainsString('All {{ 7 * 7 }} Blues', $card, 'a guest\'s own words, as they wrote them');
            $this->assertSame('2', $this->text($browser, '.engagement-tab[data-tab="polls"] .event-badge-count'));
            $bars = $browser->script('return Array.prototype.map.call(document.querySelectorAll('.json_encode($this->pollCard(1).' .h-2 > .h-2').'), function (bar) { return bar.style.width + " " + bar.style.backgroundColor; });')[0];
            $this->assertSame(['67% var(--brand-blue)', '33% rgb(156, 163, 175)'], $bars, 'the leader in the brand colour');

            // Approved: it is the poll's third option. Turned down: gone.
            $this->press($browser, $this->pollCard(1).' .bg-amber-50 .bg-green-100');
            $browser->waitForTextIn(self::POLLS.' .bg-green-50', __('messages.option_approved'), 10);
            $this->assertStringContainsString('All {{ 7 * 7 }} Blues 0 (0%)', $this->text($browser, $this->pollCard(1)));
            $this->assertSame('1', $this->text($browser, '.engagement-tab[data-tab="polls"] .event-badge-count'));
            $this->press($browser, $this->pollCard(1).' .bg-amber-50 .bg-red-100');
            $browser->waitUntilMissing($this->pollCard(1).' .bg-amber-50', 10);
            $this->assertSame(0, count($browser->elements('.engagement-tab[data-tab="polls"] .event-badge-count')));
            $this->assertNull($voted->fresh()->pending_options);
            $this->assertSame(['So What', 'Freddie', 'All {{ 7 * 7 }} Blues'], $voted->fresh()->options);

            // Closed, and open again.
            $this->press($browser, $this->pollCard(1).' .event-link:not(.is-danger)');
            $browser->waitForTextIn($this->pollCard(1), __('messages.reopen_poll'), 10);
            $this->assertStringContainsString(__('messages.poll_closed_status'), $this->text($browser, $this->pollCard(1).' .flex.items-start'));
            $this->assertFalse($voted->fresh()->is_active);
            $this->press($browser, $this->pollCard(1).' .event-link:not(.is-danger)');
            $browser->waitForTextIn($this->pollCard(1), __('messages.close_poll'), 10);
            $this->assertTrue($voted->fresh()->is_active);

            // Deleted, once it has been asked about.
            $this->press($browser, $this->pollCard(2).' .event-link.is-danger');
            $browser->waitForTextIn(self::POLLS.' .bg-green-50', __('messages.poll_deleted'), 10);
            $this->assertSame(__('messages.delete_poll').'?', $browser->script('return window._asked;')[0]);
            $this->assertNull(EventPoll::find($other->id));
            $this->assertSame(['Which song first?'], $this->values($browser, self::POLLS.self::QUESTION));

            $this->assertSame('No unsaved changes', $this->barText($browser), 'all of it is done already');
            $this->assertFalse($browser->script('return window.vueApp.isDirty;')[0]);

            // What could not be done is said.
            EventPoll::find($voted->id)->delete();
            $this->press($browser, $this->pollCard(1).' .event-link:not(.is-danger)');
            $browser->waitFor(self::POLLS.' .bg-red-50', 10);
            $this->assertSame(0, count($browser->elements(self::POLLS.' .bg-green-50')));
        });
    }

    public function test_polls_are_on_screen_as_they_were_left_after_a_refused_save(): void
    {
        $event = $this->makeEvent();
        $poll = $this->makePoll($event, 'Stored?', ['A', 'B']);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-polls');
            $this->typeIn($browser, $this->pollCard(1).self::QUESTION, 'Edited?');
            $this->press($browser, self::POLLS.' > button');
            $this->typeIn($browser, $this->pollCard(2).self::QUESTION, 'New?');
            $this->typeIn($browser, $this->option(2, 1).' input', 'Yes');
            $this->typeIn($browser, $this->option(2, 2).' input', 'No');
            $this->refuseOverTheName($browser);

            $this->assertSame(['Edited?', 'New?'], $this->values($browser, self::POLLS.self::QUESTION));
            $this->assertSame(['A', 'B', 'Yes', 'No'], $this->values($browser, self::POLLS.self::OPTION));
            $this->save($browser);
        });

        $this->assertSame([$poll->id => 'Edited?'], EventPoll::where('id', $poll->id)->pluck('question', 'id')->all());
        $this->assertSame(['Yes', 'No'], EventPoll::where('event_id', $event->id)->where('question', 'New?')->sole()->options);
        $this->assertSame(2, EventPoll::where('event_id', $event->id)->count());
    }

    private const LOGO = 'images/favicon-96.png';

    private const ADD_BOX = self::SPONSORS.' .event-add-box';

    /** The add form's own button: Add sponsor, or Done while one is being edited. */
    private const ADD = self::ADD_BOX.' .gap-2 button:not(.event-link)';

    private function sponsorRow(int $n): string
    {
        return '#event-sponsors-list .sponsor-item:nth-child('.$n.')';
    }

    private function sponsorNames(Browser $browser): array
    {
        return $browser->script('return Array.prototype.map.call(document.querySelectorAll("#event-sponsors-list .sponsor-item .truncate.font-medium"), function (el) { return el.textContent.trim(); });')[0];
    }

    private function stored(Event $event): array
    {
        return json_decode(Event::findOrFail($event->id)->sponsor_logos ?? '[]', true);
    }

    /** Two sponsors the event already has; their pictures are the demo's, which every install ships. */
    private function sponsored(): Event
    {
        return $this->makeEvent(['sponsor_mode' => 'custom', 'sponsor_logos' => json_encode([
            ['name' => 'Duff', 'logo' => 'demo_flyer_jazz.jpg', 'url' => 'https://duff.example.org', 'tier' => 'gold'],
            ['name' => 'Buzz Cola', 'logo' => 'demo_flyer_dj.jpg', 'url' => null, 'tier' => ''],
        ])]);
    }

    public function test_a_sponsor_is_added_with_its_logo_and_saved(): void
    {
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-event-settings');
            $this->assertFalse($browser->element('#event-sponsors-list')->isDisplayed(), 'nothing to choose until its own is chosen');
            $this->assertSame(['sponsor_mode=default'], $this->posted($browser, 'sponsor_mode'));

            $this->press($browser, self::SPONSORS.' .event-tile:nth-child(3)');
            $this->assertSame(['sponsor_mode=custom'], $this->posted($browser, 'sponsor_mode'));
            $this->assertStringContainsString('Page content', $this->barText($browser), 'a tile is a change');
            $this->assertSame('true', $browser->attribute(self::SPONSORS.' .event-tile:nth-child(3)', 'aria-pressed'));

            // The form is open: there is nobody in the list. A logo is what a sponsor is shown by.
            $this->typeIn($browser, '#event_sponsor_name_input', 'Krusty Burger');
            $this->press($browser, self::ADD);
            $this->assertSame(__('messages.sponsor_needs_logo'), $this->text($browser, self::ADD_BOX.' [role="alert"]'));
            $this->assertSame([], $this->sponsorNames($browser));

            $this->typeIn($browser, '#event_sponsor_url_input', 'https://krusty.example.org');
            $this->center($browser, '#event_sponsor_tier_input');
            // By the keyboard, the way a person picks: the browser fires `input` and then `change`.
            $browser->keys('#event_sponsor_tier_input', 'S')->pause(300);
            $this->assertSame('silver', $browser->value('#event_sponsor_tier_input'));
            $browser->attach(self::ADD_BOX.' input[type="file"]', public_path(self::LOGO));
            $browser->waitFor(self::ADD_BOX.' img', 5);

            $this->press($browser, self::ADD);
            $this->assertSame(['Krusty Burger'], $this->sponsorNames($browser));
            $this->assertStringContainsString('https://krusty.example.org', $this->text($browser, $this->sponsorRow(1)));
            $this->assertStringContainsString(__('messages.silver'), $this->text($browser, $this->sponsorRow(1)));
            $this->assertStringStartsWith('data:image/png', $browser->attribute($this->sponsorRow(1).' img', 'src'));
            $this->assertSame(0, count($browser->elements(self::ADD_BOX)), 'and the form is put away');
            $this->assertSame('Krusty Burger', $this->text($browser, '.page-tab[data-tab="sponsors"] .event-row-summary'));

            // Another, in the form as it comes back: empty, its file with it.
            $this->press($browser, self::SPONSORS.' .event-link');
            $this->assertSame('', $browser->value('#event_sponsor_name_input'));
            $this->assertSame('', $browser->value(self::ADD_BOX.' input[type="file"]'));
            $this->assertSame(0, count($browser->elements(self::ADD_BOX.' img')));

            $this->assertSame([
                'event_sponsor_logos[0]=favicon-96.png', 'event_sponsor_names[0]=Krusty Burger',
                'event_sponsor_urls[0]=https://krusty.example.org', 'event_sponsor_tiers[0]=silver', 'event_sponsor_positions[0]=0',
            ], $this->posted($browser, 'event_sponsor_'));
            $this->assertSame(['existing_event_sponsors=[]'], $this->posted($browser, 'existing_event_sponsors'));
            $this->save($browser);
        });

        $stored = $this->stored($event);
        $this->assertCount(1, $stored);
        $this->assertSame(['Krusty Burger', 'https://krusty.example.org', 'silver'], [$stored[0]['name'], $stored[0]['url'], $stored[0]['tier']]);
        $this->assertMatchesRegularExpression('/^sponsor_[a-z0-9]{32}\.png$/', $stored[0]['logo'], 'the file arrived');
        StoredFiles::delete($stored[0]['logo']);
    }

    /** Typed and not added: Save adds it. With no logo it cannot be, and it is shown instead of dropped. */
    public function test_a_sponsor_typed_but_not_added_is_saved_or_shown(): void
    {
        $event = $this->sponsored();

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-event-settings');
            $this->press($browser, self::SPONSORS.' .event-link');
            $this->typeIn($browser, '#event_sponsor_name_input', 'Krusty Burger');

            // From another tab, with its row closed.
            $this->press($browser, '.page-tab[data-tab="sponsors"]');
            $browser->script('window.showEventSection("section-details");');
            $this->saveHeld($browser);
            $browser->waitFor('#event_sponsor_name_input', 5);
            $this->assertSame('Krusty Burger', $browser->value('#event_sponsor_name_input'));
            $this->assertSame(__('messages.sponsor_needs_logo'), $this->text($browser, self::ADD_BOX.' [role="alert"]'));

            $this->center($browser, self::ADD_BOX);
            $browser->attach(self::ADD_BOX.' input[type="file"]', public_path(self::LOGO));
            $browser->waitFor(self::ADD_BOX.' img', 5);

            // With the mouse: the press itself is what the save has to outlive (sendOnceAdded()).
            $browser->script('window._skipUnsavedWarning = true;');
            $browser->click('.event-bar-save');
            $browser->waitUntil('! window.location.pathname.includes("edit-event")', 25);
        });

        $stored = $this->stored($event);
        $this->assertSame(['Duff', 'Buzz Cola', 'Krusty Burger'], array_column($stored, 'name'));
        StoredFiles::delete($stored[2]['logo']);
    }

    public function test_a_saved_sponsor_is_edited_and_another_removed(): void
    {
        $event = $this->sponsored();

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-event-settings');
            $this->assertSame('No unsaved changes', $this->barText($browser), 'opening it is not an edit');
            $this->assertSame('Duff, Buzz Cola', $this->text($browser, '.page-tab[data-tab="sponsors"] .event-row-summary'));

            // Edited and left: nothing changed.
            $this->press($browser, $this->sponsorRow(1).' .event-icon-btn:nth-of-type(1)');
            $this->assertStringContainsString('ring-2', $browser->attribute($this->sponsorRow(1), 'class'));
            $this->assertSame('Duff', $browser->value('#event_sponsor_name_input'));
            $this->assertSame('https://duff.example.org', $browser->value('#event_sponsor_url_input'));
            $this->assertSame('gold', $browser->value('#event_sponsor_tier_input'));
            $this->assertSame(__('messages.done'), $this->text($browser, self::ADD));
            $this->press($browser, self::ADD_BOX.' .event-link-quiet');
            $this->assertSame(0, count($browser->elements(self::ADD_BOX)));
            $this->assertSame(['Duff', 'Buzz Cola'], $this->sponsorNames($browser));

            // Left while the add form is open under it: that form comes back empty, its file with it.
            $this->press($browser, self::SPONSORS.' .event-link');
            $this->press($browser, $this->sponsorRow(1).' .event-icon-btn:nth-of-type(1)');
            $browser->attach(self::ADD_BOX.' input[type="file"]', public_path(self::LOGO));
            $browser->waitFor(self::ADD_BOX.' img', 5);
            $this->press($browser, self::ADD_BOX.' .event-link-quiet');
            $this->assertSame(['', ''], [$browser->value('#event_sponsor_name_input'), $browser->value(self::ADD_BOX.' input[type="file"]')]);
            $this->assertSame(0, count($browser->elements(self::ADD_BOX.' img')));

            // Left by choosing another tile: nobody is being edited when its own is chosen again.
            $this->press($browser, $this->sponsorRow(1).' .event-icon-btn:nth-of-type(1)');
            $this->press($browser, self::SPONSORS.' .event-tile:nth-child(2)');
            $this->press($browser, self::SPONSORS.' .event-tile:nth-child(3)');
            $this->assertStringNotContainsString('ring-2', $browser->attribute($this->sponsorRow(1), 'class'));
            $this->assertSame('', $browser->value('#event_sponsor_name_input'));

            // Edited for good: the second, while the first is removed from above it.
            $this->press($browser, $this->sponsorRow(2).' .event-icon-btn:nth-of-type(1)');
            $this->press($browser, $this->sponsorRow(1).' .event-icon-btn:nth-of-type(2)');
            $this->assertSame(['Buzz Cola'], $this->sponsorNames($browser));
            $this->assertStringContainsString('Page content', $this->barText($browser));
            $this->typeIn($browser, '#event_sponsor_name_input', 'Buzz Cola Zero');
            $this->press($browser, self::ADD);
            $this->assertSame(['Buzz Cola Zero'], $this->sponsorNames($browser));
            $this->save($browser);
        });

        $stored = $this->stored($event);
        $this->assertCount(1, $stored);
        $this->assertSame(['Buzz Cola Zero', 'demo_flyer_dj.jpg', null, ''], [$stored[0]['name'], $stored[0]['logo'], $stored[0]['url'], $stored[0]['tier']]);
    }

    /** A saved sponsor given a new logo, and a new one, through a save the server refuses: files do not come back. */
    public function test_sponsors_are_on_screen_as_they_were_left_after_a_refused_save(): void
    {
        $event = $this->sponsored();

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-event-settings');
            $this->press($browser, $this->sponsorRow(2).' .event-icon-btn:nth-of-type(1)');
            $this->typeIn($browser, '#event_sponsor_name_input', 'Buzz Cola Zero');
            $browser->attach(self::ADD_BOX.' input[type="file"]', public_path(self::LOGO));
            $browser->waitFor(self::ADD_BOX.' img', 5);
            $this->press($browser, self::ADD);

            $this->press($browser, self::SPONSORS.' .event-link');
            $this->typeIn($browser, '#event_sponsor_name_input', 'Krusty Burger');
            $browser->attach(self::ADD_BOX.' input[type="file"]', public_path(self::LOGO));
            $browser->waitFor(self::ADD_BOX.' img', 5);
            $this->press($browser, self::ADD);
            $this->assertSame(['Duff', 'Buzz Cola Zero', 'Krusty Burger'], $this->sponsorNames($browser));
            $this->assertSame(0, count($browser->elements(self::ADD_BOX)), 'added, and the form opened for it put away');
            $this->assertSame(['event_sponsor_names[0]=Buzz Cola Zero', 'event_sponsor_names[1]=Krusty Burger'], $this->posted($browser, 'event_sponsor_names'));

            $this->refuseOverTheName($browser);

            $this->assertSame(['Duff', 'Buzz Cola Zero'], $this->sponsorNames($browser), 'the stored one is still there, with what was typed');
            $this->assertSame('Krusty Burger', $browser->script('return document.getElementById("event_sponsor_name_input").value;')[0], 'and the new one in the form');
            $this->assertStringContainsString(__('messages.sponsor_needs_logo'), $browser->script('return document.querySelector('.json_encode(self::ADD_BOX).').textContent;')[0]);
        });

        $this->assertSame(['Duff', 'Buzz Cola'], array_column($this->stored($event), 'name'), 'nothing was saved');
    }

    /**
     * One sponsor dragged onto the far side of another, as Sortable hears it. WebDriver's mouse never
     * starts a browser's own drag (the press and the moves arrive, dragstart does not), so the drag
     * events are sent by hand; everything from there on is Sortable's and the page's.
     */
    private function dragSponsor(Browser $browser, int $from, int $to): void
    {
        $this->center($browser, '#event-sponsors-list');
        $browser->driver->manage()->timeouts()->setScriptTimeout(20);
        $browser->driver->executeAsyncScript(<<<'JS'
            var from = arguments[0] - 1, to = arguments[1] - 1, done = arguments[2];
            var rows = Array.from(document.querySelectorAll('#event-sponsors-list .sponsor-item'));
            var item = rows[from], handle = item.querySelector('.drag-handle'), data = new DataTransfer();
            var fire = function (el, type, part, Kind) {
                var box = el.getBoundingClientRect();
                el.dispatchEvent(new (Kind || DragEvent)(type, {
                    bubbles: true, cancelable: true, composed: true, button: 0, buttons: 1, pointerType: 'mouse',
                    clientX: box.left + 20, clientY: box.top + box.height * part, dataTransfer: data,
                }));
            };
            fire(handle, 'pointerdown', 0.5, PointerEvent);
            fire(item, 'dragstart', 0.5);
            var step = to > from ? 1 : -1, at = from;
            // Sortable starts on the next turn; what comes before that it does not hear.
            setTimeout(function next() {
                if (at !== to) {
                    at += step;
                    // Past the middle of the row, on the side it is heading for.
                    fire(rows[at], 'dragover', step > 0 ? 0.9 : 0.1);
                    return setTimeout(next, 250);
                }
                fire(item, 'drop', 0.5);
                fire(item, 'dragend', 0.5);
                setTimeout(done, 500);
            }, 250);
        JS, [$from, $to]);
    }

    /** The row was moved twice, by the drag and then by the redraw: the screen showed an order Save did not keep. */
    public function test_a_dragged_sponsor_is_where_it_was_dropped(): void
    {
        $event = $this->makeEvent(['sponsor_mode' => 'custom', 'sponsor_logos' => json_encode(array_map(
            fn ($name, $logo) => ['name' => $name, 'logo' => 'demo_flyer_'.$logo.'.jpg', 'url' => null, 'tier' => ''],
            ['Duff', 'Buzz Cola', 'Krusty Burger'],
            ['jazz', 'dj', 'comedy'],
        ))]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-event-settings');
            $this->dragSponsor($browser, 1, 3);
            $this->assertSame(['Buzz Cola', 'Krusty Burger', 'Duff'], $this->sponsorNames($browser), 'on the screen');
            $this->assertSame('Buzz Cola, Krusty Burger, Duff', $this->text($browser, '.page-tab[data-tab="sponsors"] .event-row-summary'), 'and in the list');
            $this->assertStringContainsString('Page content', $this->barText($browser));

            // While one is open in the form: Done changes that one, wherever it has gone.
            $this->press($browser, $this->sponsorRow(3).' .event-icon-btn:nth-of-type(1)');
            $this->typeIn($browser, '#event_sponsor_name_input', 'Duff Dry');
            $this->dragSponsor($browser, 3, 1);
            $this->assertSame(['Duff', 'Buzz Cola', 'Krusty Burger'], $this->sponsorNames($browser));
            $this->assertStringContainsString('ring-2', $browser->attribute($this->sponsorRow(1), 'class'));
            $this->press($browser, self::ADD);
            $this->assertSame(['Duff Dry', 'Buzz Cola', 'Krusty Burger'], $this->sponsorNames($browser));

            // Two not saved yet: their files are sent in the order they are in.
            foreach (['New one', 'New two'] as $name) {
                $this->press($browser, self::SPONSORS.' .event-link');
                $this->typeIn($browser, '#event_sponsor_name_input', $name);
                $browser->attach(self::ADD_BOX.' input[type="file"]', public_path(self::LOGO));
                $browser->waitFor(self::ADD_BOX.' img', 5);
                $this->press($browser, self::ADD);
            }
            $this->dragSponsor($browser, 5, 4);
            $this->assertSame(['event_sponsor_names[0]=New two', 'event_sponsor_names[1]=New one'], $this->posted($browser, 'event_sponsor_names'));
            $this->press($browser, $this->sponsorRow(5).' .event-icon-btn:nth-of-type(2)');
            $this->press($browser, $this->sponsorRow(4).' .event-icon-btn:nth-of-type(2)');
            $this->assertSame([], $this->posted($browser, 'event_sponsor_names'));

            // The order on the screen goes on being the list's once it has been moved about.
            $this->dragSponsor($browser, 2, 3);
            $this->press($browser, $this->sponsorRow(1).' .event-icon-btn:nth-of-type(2)');
            $this->assertSame(['Krusty Burger', 'Buzz Cola'], $this->sponsorNames($browser));
            $this->save($browser);
        });

        $this->assertSame(['Krusty Burger', 'Buzz Cola'], array_column($this->stored($event), 'name'));
    }

    private const ADD_PART = '#section-agenda > div > div.mt-3 > button.event-link';

    private const SHOW_TIMES = '#section-agenda .event-tab-title button[role=switch]';

    /** Another schedule of the owner's, which the Lineup's picker offers. */
    private function ownSchedule(string $subdomain, string $name, ?User $owner = null): Role
    {
        $owner ??= $this->owner;
        $role = new Role;
        $role->subdomain = $subdomain;
        $role->user_id = $owner->id;
        $role->type = 'talent';
        $role->name = $name;
        $role->email = $subdomain.'@gmail.com';
        $role->timezone = 'America/New_York';
        $role->email_verified_at = now();
        $role->save();
        $role->users()->attach($owner->id, ['level' => 'owner']);

        return $role->fresh();
    }

    /** The names on the Lineup, in order (not the "Matching schedules" under the add form). */
    private function lineupNames(Browser $browser): array
    {
        return $browser->script('return Array.prototype.map.call(document.querySelectorAll("#section-participants .event-list-row:not(.is-centered) .event-list-name"), function (el) { return el.childNodes[0].textContent.trim() || el.innerText.trim(); });')[0];
    }

    /** "+ Add participant", found by its words: once a new row is there, its Edit is an .event-link too. */
    private function addParticipant(Browser $browser): void
    {
        $browser->script('
            document.querySelectorAll("[data-net-add]").forEach(function (el) { el.removeAttribute("data-net-add"); });
            var add = Array.prototype.find.call(document.querySelectorAll("#section-participants button.event-link"), function (el) { return el.textContent.trim() === '.json_encode('+ '.__('messages.add_participant')).'; });
            if (add) { add.setAttribute("data-net-add", "1"); }
        ');
        $this->press($browser, '[data-net-add]');
    }

    private function pickerOptions(Browser $browser): array
    {
        return $browser->script('return Array.prototype.map.call(document.querySelectorAll("#selected_member option"), function (o) { return o.value === "" ? "" : (o.parentNode.tagName === "OPTGROUP" ? o.parentNode.label + ": " : "") + o.textContent.replace(/\s+/g, " ").trim(); });')[0];
    }

    private function displayed(Browser $browser, string $selector): bool
    {
        return (bool) $browser->script('var el = document.querySelector('.json_encode($selector).'); return !! el && el.offsetParent !== null;')[0];
    }

    /** The members[...] pairs the form would send, with a new row's key made the same each run. */
    private function postedMembers(Browser $browser): array
    {
        return array_map(fn ($pair) => preg_replace('/^members\[new_\d+\]/', 'members[new]', $pair), $this->posted($browser, 'members['));
    }

    private function lineup(Event $event): array
    {
        return Event::findOrFail($event->id)->roles()->where('roles.type', 'talent')->orderBy('roles.name')->get()
            ->map(fn ($role) => [$role->name, $role->email, $role->phone ?: null])->all();
    }

    /** Someone new, typed with every field, edited, and saved: the person stored is the one on the screen. */
    public function test_a_participant_added_on_the_form_is_saved_with_what_was_typed(): void
    {
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-participants');
            $this->assertSame('No unsaved changes', $this->barText($browser));
            $this->assertSame(['Sections Quartet'], $this->lineupNames($browser), 'the schedule itself');
            $this->assertSame(['members_submitted=1'], $this->posted($browser, 'members_submitted'));

            $this->addParticipant($browser);
            $browser->waitFor('#member_name', 5)->pause(300);
            $this->assertSame('member_name', $browser->script('return document.activeElement && document.activeElement.id;')[0], 'nobody to pick from: the caret is in Name');
            $this->typeIn($browser, '#member_name', 'Bleeding Gums Murphy');
            // An address that is not one is not added.
            $this->typeIn($browser, '#member_email', 'murphy@');
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::ENTER);
            $browser->pause(400);
            $this->assertSame(['Sections Quartet'], $this->lineupNames($browser));
            $this->typeIn($browser, '#member_email', 'murphy@gmail.com');
            $this->press($browser, '#section-participants .event-links .event-link');
            $this->typeIn($browser, '#member_phone_input', '2015550123');
            // Enter in a field of the add form adds; it is never Save.
            $browser->keys('#member_name', '{enter}')->pause(400);
            $this->assertStringContainsString('edit-event', $browser->driver->getCurrentURL());
            $this->assertSame(['Sections Quartet', 'Bleeding Gums Murphy'], $this->lineupNames($browser));
            $this->assertStringContainsString(__('messages.participants'), $this->barText($browser));
            $this->assertSame('', $browser->value('#member_name'), 'the form is emptied');
            $this->assertFalse($this->displayed($browser, '#member_name'), 'and closed');
            $this->assertSame([
                'members[new][email]=murphy@gmail.com', 'members[new][phone]=+12015550123',
                'members[new][name]=Bleeding Gums Murphy', 'members[new][email]=murphy@gmail.com', 'members[new][youtube_url]=',
            ], array_values(array_filter($this->postedMembers($browser), fn ($pair) => str_starts_with($pair, 'members[new]'))));

            // Edited: a new name and number; Cancel on a second edit puts back what Done kept.
            $row = '#section-participants .event-list-row:nth-child(2)';
            $this->press($browser, $row.' .event-list-actions .event-link:not(.is-danger)');
            $this->typeIn($browser, $row.' input[id^="edit_member_name_"]', 'Bleeding Gums');
            $this->typeIn($browser, $row.' input[id^="edit_member_phone_"]', '2015550199');
            $this->press($browser, $row.' .mt-3 button:not(.event-link)');
            $this->assertSame(['Sections Quartet', 'Bleeding Gums'], $this->lineupNames($browser));
            $this->press($browser, $row.' .event-list-actions .event-link:not(.is-danger)');
            $this->typeIn($browser, $row.' input[id^="edit_member_name_"]', 'Somebody Else');
            $this->press($browser, $row.' .mt-3 .event-link');
            $this->assertSame(['Sections Quartet', 'Bleeding Gums'], $this->lineupNames($browser));
            $this->assertContains('members[new][phone]=+12015550199', $this->postedMembers($browser));
            $this->save($browser);
        });

        $this->assertSame([['Bleeding Gums', 'murphy@gmail.com', '+12015550199'], ['Sections Quartet', 'sectionstalent@gmail.com', null]], $this->lineup($event));
    }

    /** One of the owner's own schedules, picked from the list, taken off and picked again. */
    public function test_a_schedule_is_picked_from_the_list_and_taken_off(): void
    {
        $this->ownSchedule('sectionsother', 'Other Band');
        $this->ownSchedule('sectionsthird', 'Third Band');
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-participants');
            $this->addParticipant($browser);
            $browser->waitFor('#selected_member', 5);
            $this->assertSame(['', 'Other Band (sectionsother@gmail.com)', 'Third Band (sectionsthird@gmail.com)'], $this->pickerOptions($browser));
            // Typed into, as a person does (a script's select() fires change with no input first).
            $browser->click('#selected_member')->keys('#selected_member', 'Third', '{enter}')->pause(400);
            $this->assertSame(['Sections Quartet', 'Third Band'], $this->lineupNames($browser));
            $this->assertFalse($this->displayed($browser, '#selected_member'), 'the picker closes');
            $this->assertStringContainsString(__('messages.participants'), $this->barText($browser));

            $this->addParticipant($browser);
            $browser->waitFor('#selected_member', 5);
            $this->assertSame(['', 'Other Band (sectionsother@gmail.com)'], $this->pickerOptions($browser), 'one on the event is not offered again');
            $this->assertSame(0, $browser->script('return document.getElementById("selected_member").selectedIndex;')[0], 'it starts on "Please select" again');
            $browser->click('#selected_member')->keys('#selected_member', 'Other', '{enter}')->pause(400);
            $this->assertSame(['Sections Quartet', 'Third Band', 'Other Band'], $this->lineupNames($browser));
            // The one pressed goes, from the middle of the list.
            $this->press($browser, '#section-participants .event-list-row:nth-child(2) .event-link.is-danger');
            $this->assertSame(['Sections Quartet', 'Other Band'], $this->lineupNames($browser));
            $this->assertSame(0, count($browser->elements('#section-participants .event-list-row:nth-child(1) .event-link.is-danger')), 'the schedule itself cannot be taken off');
            $this->assertSame([], array_values(array_filter($this->postedMembers($browser), fn ($pair) => str_contains($pair, UrlUtils::encodeId(Role::where('subdomain', 'sectionsthird')->value('id'))))), 'nothing of it is sent');
            $this->save($browser);
        });

        $this->assertSame(['Other Band', 'Sections Quartet'], array_column($this->lineup($event), 0));
    }

    /** A booking of the schedule's own (the Participants tab), picked by name: no address to edit, linked on save. */
    public function test_a_booking_is_picked_from_the_list_and_linked_when_saved(): void
    {
        $booking = new ParticipantBooking(['name' => 'Booked Act']);
        $booking->role_id = $this->talent->id;
        $booking->save();
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-participants');
            $this->addParticipant($browser);
            $browser->waitFor('#selected_member', 5);
            $this->assertSame(['', __('messages.participant_booking_not_on_event').': Booked Act'], $this->pickerOptions($browser));
            $browser->click('#selected_member')->keys('#selected_member', 'Booked', '{enter}')->pause(400);
            $this->assertSame(['Sections Quartet', 'Booked Act'], $this->lineupNames($browser));

            $row = '#section-participants .event-list-row:nth-child(2)';
            $this->press($browser, $row.' .event-list-actions .event-link:not(.is-danger)');
            $this->assertSame(0, count($browser->elements($row.' input[id^="edit_member_email_"]')), 'a booking has no address here');
            $this->assertFalse($this->displayed($browser, $row.' input[id^="edit_member_phone_"]'));
            $this->typeIn($browser, $row.' input[id^="edit_member_name_"]', 'Booked Act Live');
            $this->press($browser, $row.' .mt-3 button:not(.event-link)');
            $this->save($browser);
        });

        $this->assertSame(['Booked Act Live', 'Sections Quartet'], array_column($this->lineup($event), 0));
        $this->assertNotNull($booking->fresh()->participant_id, 'the booking is linked to the participant it made');
    }

    /** Past fifteen schedules the picker is a search box: typed, moved through and taken with Enter. */
    public function test_a_long_list_of_schedules_is_searched(): void
    {
        foreach (range(1, 16) as $n) {
            $this->ownSchedule('sectionsband'.$n, 'Band '.str_pad((string) $n, 2, '0', STR_PAD_LEFT));
        }
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-participants');
            $this->addParticipant($browser);
            $browser->waitFor('#member_combobox', 5);
            $this->assertSame(0, count($browser->elements('#selected_member')), 'no dropdown');
            $this->typeIn($browser, '#member_combobox', 'Band 1');
            $this->assertSame(['Band 10', 'Band 11', 'Band 12', 'Band 13', 'Band 14', 'Band 15', 'Band 16'], $browser->script('return Array.prototype.map.call(document.querySelectorAll("#member_combobox_list li bdi"), function (el) { return el.textContent; });')[0]);
            $this->assertSame('member_combo_opt_0', $browser->attribute('#member_combobox', 'aria-activedescendant'), 'the first match is the one Enter takes');
            $browser->driver->getKeyboard()->sendKeys([WebDriverKeys::ARROW_DOWN, WebDriverKeys::ENTER]);
            $browser->pause(400);
            $this->assertSame(['Sections Quartet', 'Band 11'], $this->lineupNames($browser));
            $this->assertSame('', $browser->value('#member_combobox'), 'the box is emptied');
            $this->save($browser);
        });

        $this->assertSame(['Band 11', 'Sections Quartet'], array_column($this->lineup($event), 0));
    }

    /** An address typed into the add form finds a schedule somebody else runs, which is picked rather than made again. */
    public function test_a_schedule_found_by_its_address_is_selected(): void
    {
        $other = User::factory()->create(['email_verified_at' => now()]);
        $this->ownSchedule('sectionskrusty', 'Krusty Band', $other);
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-participants');
            $this->addParticipant($browser);
            $browser->waitFor('#member_email', 5);
            $this->typeIn($browser, '#member_email', 'sectionskrusty@gmail.com');
            $this->press($browser, '#member_name');
            $browser->waitFor('#section-participants .event-list-row.is-centered', 10);
            $this->assertSame('Krusty Band', $this->text($browser, '#section-participants .event-list-row.is-centered .event-list-name'));
            $this->press($browser, '#section-participants .event-list-row.is-centered button');
            $this->assertSame(['Sections Quartet', 'Krusty Band'], $this->lineupNames($browser));
            $this->assertSame('', $browser->value('#member_email'), 'the form is emptied');
            $this->assertSame(0, count($browser->elements('#section-participants .event-list-row.is-centered')));
            $this->save($browser);
        });

        $this->assertContains('Krusty Band', array_column($this->lineup($event), 0));
    }

    /** After a refused save the Lineup is on the screen as it was left. */
    public function test_a_lineup_is_on_screen_as_it_was_left_after_a_refused_save(): void
    {
        $this->ownSchedule('sectionsother', 'Other Band');
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-participants');
            $this->addParticipant($browser);
            $browser->waitFor('#selected_member', 5);
            $browser->click('#selected_member')->keys('#selected_member', 'Other', '{enter}')->pause(400);
            $this->addParticipant($browser);
            $browser->waitFor('#member_name', 5);
            $this->typeIn($browser, '#member_name', 'Lisa Simpson');
            $this->typeIn($browser, '#member_email', 'lisa@gmail.com');
            $this->press($browser, '#add-member-btn');
            $this->assertSame(['Sections Quartet', 'Other Band', 'Lisa Simpson'], $this->lineupNames($browser), 'Add adds');
            $this->refuseOverTheName($browser);

            $browser->script('window.showEventSection("section-participants");');
            $browser->pause(400);
            $this->assertSame(['Sections Quartet', 'Other Band', 'Lisa Simpson'], $this->lineupNames($browser));
            $this->assertFalse($this->displayed($browser, '#member_name'), 'the add form is closed');
            $this->assertContains('lisa@gmail.com', $this->values($browser, '#section-participants input[name$="[email]"]'));
            $this->save($browser);
        });

        $this->assertSame([['Lisa Simpson', 'lisa@gmail.com', null], ['Other Band', 'sectionsother@gmail.com', null], ['Sections Quartet', 'sectionstalent@gmail.com', null]], $this->lineup($event));
    }

    private function partRow(int $n): string
    {
        return '.event-agenda-row:nth-child('.$n.')';
    }

    private function partNames(Browser $browser): array
    {
        return $this->values($browser, '.event-agenda-row .event-agenda-name');
    }

    /** What a part's description editor holds, or null when the part has none. */
    private function editorText(Browser $browser, int $n): ?string
    {
        return $browser->script('var cm = document.querySelector('.json_encode($this->partRow($n).' .CodeMirror').'); return cm ? cm.CodeMirror.getValue() : null;')[0];
    }

    private function typeInEditor(Browser $browser, int $n, string $text): void
    {
        $this->center($browser, $this->partRow($n).' .CodeMirror');
        $browser->click($this->partRow($n).' .CodeMirror');
        $browser->script('var cm = document.querySelector('.json_encode($this->partRow($n).' .CodeMirror').').CodeMirror; cm.focus(); cm.setCursor(cm.lineCount(), 0);');
        $browser->driver->getKeyboard()->sendKeys($text);
        $browser->pause(250);
    }

    private function storedParts(Event $event): array
    {
        return EventPart::where('event_id', $event->id)->orderBy('sort_order')->get()
            ->map(fn ($part) => [$part->name, $part->start_time ?: null, $part->end_time ?: null, $part->description ?: null])->all();
    }

    /** A part dragged by its handle onto the far side of another (see dragSponsor(): the drag events are sent by hand). */
    private function dragPart(Browser $browser, int $from, int $to): void
    {
        $this->center($browser, '.event-agenda');
        $browser->driver->manage()->timeouts()->setScriptTimeout(20);
        $browser->driver->executeAsyncScript(<<<'JS'
            var from = arguments[0] - 1, to = arguments[1] - 1, done = arguments[2];
            var rows = Array.from(document.querySelectorAll('.event-agenda-row'));
            var handle = rows[from].querySelector('.event-drag'), data = new DataTransfer();
            var fire = function (el, type, part) {
                var box = el.getBoundingClientRect();
                el.dispatchEvent(new DragEvent(type, { bubbles: true, cancelable: true, clientX: box.left + 20, clientY: box.top + box.height * part, dataTransfer: data }));
            };
            fire(handle, 'dragstart', 0.5);
            setTimeout(function () {
                fire(rows[to], 'dragover', to > from ? 0.9 : 0.1);
                setTimeout(function () {
                    fire(rows[to], 'drop', 0.5);
                    fire(handle, 'dragend', 0.5);
                    setTimeout(done, 400);
                }, 200);
            }, 200);
        JS, [$from, $to]);
    }

    /** Added, named, timed, described, moved about and saved: what is on the screen is what is stored. */
    public function test_an_agenda_typed_on_the_form_is_the_agenda_that_is_saved(): void
    {
        $event = $this->makeEvent();
        EventPart::create(['event_id' => $event->id, 'name' => 'Doors', 'start_time' => '19:00', 'end_time' => '20:00', 'description' => '', 'sort_order' => 0]);
        EventPart::create(['event_id' => $event->id, 'name' => 'First set', 'start_time' => '20:00', 'end_time' => '21:00', 'description' => 'Standards.', 'sort_order' => 1]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-agenda');
            $browser->waitFor($this->partRow(2).' .CodeMirror', 10);
            $this->assertSame('No unsaved changes', $this->barText($browser), 'opening it is not an edit');
            $this->assertSame(['Doors', 'First set'], $this->partNames($browser));
            $this->assertSame('Standards.', $this->editorText($browser, 2), 'a saved description opens in its editor');
            $this->assertSame('+ '.__('messages.add_description'), $this->text($browser, $this->partRow(1).' .event-agenda-sub > button'), 'an empty one waits behind its link');
            $this->assertSame('Doors, First set', $this->text($browser, 'a[data-section="section-agenda"] .section-nav-summary'));

            // Adding one is a change, though nothing has been typed.
            $this->press($browser, self::ADD_PART);
            $this->assertStringContainsString('Agenda', $this->barText($browser));
            $this->typeIn($browser, $this->partRow(3).' .event-agenda-name', 'Encore');
            $this->typeIn($browser, $this->partRow(3).' .event-agenda-times > div:nth-child(1) input', '9:30 pm');
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $this->typeIn($browser, $this->partRow(3).' .event-agenda-times > div:nth-child(2) input', '10 pm');
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $browser->pause(300);
            $this->assertSame(['9:30 PM', '10:00 PM'], $this->values($browser, $this->partRow(3).' .event-agenda-times input'));

            // Its description: behind the link, then in an editor of its own.
            $this->press($browser, $this->partRow(3).' .event-agenda-sub > button');
            $browser->waitFor($this->partRow(3).' .CodeMirror', 5);
            $this->typeInEditor($browser, 3, 'One more song.');
            $this->assertSame('One more song.', $this->editorText($browser, 3));
            // And in what the form would send, at once: a new part is not left behind its editor.
            $this->assertSame(['event_parts[2][description]=One more song.'], $this->posted($browser, 'event_parts[2][description]'));

            $this->press($browser, self::ADD_PART);
            $this->typeIn($browser, $this->partRow(4).' .event-agenda-name', 'Interval');
            // Enter in a part's name is not Save.
            $browser->keys($this->partRow(4).' .event-agenda-name', '{enter}')->pause(300);
            $this->assertFalse($browser->script('return window.vueApp.formSubmitAttempted;')[0]);

            // Up, down, dragged and removed: each description and time goes with its part.
            $this->press($browser, $this->partRow(4).' .event-agenda-actions button:nth-child(1)');
            $this->assertSame(['Doors', 'First set', 'Interval', 'Encore'], $this->partNames($browser));
            $this->press($browser, $this->partRow(1).' .event-agenda-actions button:nth-child(2)');
            $this->assertSame(['First set', 'Doors', 'Interval', 'Encore'], $this->partNames($browser));
            $this->assertSame('true', $browser->attribute($this->partRow(1).' .event-agenda-actions button:nth-child(1)', 'disabled'), 'the first cannot go up');
            $this->assertSame('true', $browser->attribute($this->partRow(4).' .event-agenda-actions button:nth-child(2)', 'disabled'), 'nor the last down');
            $this->dragPart($browser, 4, 1);
            $this->assertSame(['Encore', 'First set', 'Doors', 'Interval'], $this->partNames($browser));
            // And down, past two, then back.
            $this->dragPart($browser, 1, 3);
            $this->assertSame(['First set', 'Doors', 'Encore', 'Interval'], $this->partNames($browser));
            $this->dragPart($browser, 3, 1);
            $this->assertSame(['Encore', 'First set', 'Doors', 'Interval'], $this->partNames($browser));
            $this->press($browser, $this->partRow(4).' .event-agenda-actions .is-remove');
            $this->assertSame(['Encore', 'First set', 'Doors'], $this->partNames($browser));
            $this->assertSame('One more song.', $this->editorText($browser, 1));
            $this->assertSame('Standards.', $this->editorText($browser, 2));
            $this->assertSame(['9:30 PM', '10:00 PM'], $this->values($browser, $this->partRow(1).' .event-agenda-times input'));
            $this->assertSame('Encore, First set, Doors', $this->text($browser, 'a[data-section="section-agenda"] .section-nav-summary'));

            $this->assertSame([
                'event_parts[0][name]=Encore', 'event_parts[0][start_time]=21:30', 'event_parts[0][end_time]=22:00', 'event_parts[0][id]=', 'event_parts[0][description]=One more song.',
                'event_parts[1][name]=First set', 'event_parts[1][start_time]=20:00', 'event_parts[1][end_time]=21:00',
            ], array_slice($this->posted($browser, 'event_parts'), 0, 8));
            $this->assertSame(['agenda_show_times=1'], $this->posted($browser, 'agenda_show_times'));
            $this->save($browser);
        });

        $this->assertSame([['Encore', '21:30', '22:00', 'One more song.'], ['First set', '20:00', '21:00', 'Standards.'], ['Doors', '19:00', '20:00', null]], $this->storedParts($event));
        $kept = EventPart::where('event_id', $event->id)->where('name', 'First set')->value('id');

        // Opened again: the same parts, changed, and not added a second time.
        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-agenda');
            $browser->waitFor($this->partRow(2).' .CodeMirror', 10);
            $this->assertSame('No unsaved changes', $this->barText($browser));
            $this->assertSame(['Encore', 'First set', 'Doors'], $this->partNames($browser));
            $this->assertSame('One more song.', $this->editorText($browser, 1));
            $this->typeInEditor($browser, 2, ' And a ballad.');
            $this->assertStringContainsString('Agenda', $this->barText($browser), 'typing in a description is a change');
            $this->save($browser);
        });

        $this->assertSame([['Encore', '21:30', '22:00', 'One more song.'], ['First set', '20:00', '21:00', 'Standards. And a ballad.'], ['Doors', '19:00', '20:00', null]], $this->storedParts($event));
        $this->assertSame($kept, EventPart::where('event_id', $event->id)->where('name', 'First set')->value('id'));
    }

    /** Show times off is said on the page and done by Save; taking every part off leaves no agenda. */
    public function test_an_agenda_saved_without_its_times_or_its_parts(): void
    {
        $event = $this->makeEvent();
        EventPart::create(['event_id' => $event->id, 'name' => 'Doors', 'start_time' => '19:00', 'end_time' => '20:00', 'description' => '', 'sort_order' => 0]);
        EventPart::create(['event_id' => $event->id, 'name' => 'First set', 'start_time' => '20:00', 'end_time' => '21:00', 'description' => '', 'sort_order' => 1]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-agenda');
            $this->assertSame('true', $browser->attribute(self::SHOW_TIMES, 'aria-checked'));
            $this->assertSame('', $this->text($browser, '#section-agenda p.event-hint'), 'no word about times while they show');
            $this->press($browser, self::SHOW_TIMES);
            $this->assertSame('false', $browser->attribute(self::SHOW_TIMES, 'aria-checked'));
            $this->assertSame(__('messages.agenda_show_times_help'), $this->text($browser, '#section-agenda p.event-hint'));
            $this->assertSame(0, count($browser->elements('.event-agenda-times')));
            $this->assertSame(['event_parts[0][start_time]='], $this->posted($browser, 'event_parts[0][start_time]'));
            $this->assertSame(['event_parts[1][end_time]='], $this->posted($browser, 'event_parts[1][end_time]'));
            $this->assertSame(['agenda_show_times=0'], $this->posted($browser, 'agenda_show_times'));

            // A part added now has no times to show.
            $this->press($browser, self::ADD_PART);
            $this->typeIn($browser, $this->partRow(3).' .event-agenda-name', 'Late set');
            $this->save($browser);
        });

        $this->assertSame([['Doors', null, null, null], ['First set', null, null, null], ['Late set', null, null, null]], $this->storedParts($event));
        $this->assertFalse((bool) $this->talent->fresh()->agenda_show_times, 'and the schedule remembers the choice');

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-agenda');
            $this->assertSame('false', $browser->attribute(self::SHOW_TIMES, 'aria-checked'));
            foreach ([3, 2, 1] as $n) {
                $this->press($browser, $this->partRow($n).' .event-agenda-actions .is-remove');
            }
            $this->assertSame(__('messages.agenda_empty_help'), $this->text($browser, '#section-agenda p.event-empty'));
            $this->assertSame(0, count($browser->elements(self::SHOW_TIMES)), 'no parts, no switch');
            $this->assertSame([], $this->posted($browser, 'event_parts'));
            $this->assertStringContainsString('Agenda', $this->barText($browser));
            $this->save($browser);
        });

        $this->assertSame([], $this->storedParts($event));
    }

    public function test_an_agenda_is_on_screen_as_it_was_left_after_a_refused_save(): void
    {
        $event = $this->makeEvent();
        EventPart::create(['event_id' => $event->id, 'name' => 'Doors', 'start_time' => '19:00', 'end_time' => '', 'description' => 'Early.', 'sort_order' => 0]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-agenda');
            $browser->waitFor($this->partRow(1).' .CodeMirror', 10);
            $this->typeIn($browser, $this->partRow(1).' .event-agenda-name', 'Doors open');
            $this->press($browser, self::ADD_PART);
            $this->typeIn($browser, $this->partRow(2).' .event-agenda-name', 'Headliner');
            $this->typeIn($browser, $this->partRow(2).' .event-agenda-times > div:nth-child(1) input', '8:45 pm');
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $this->press($browser, $this->partRow(2).' .event-agenda-sub > button');
            $browser->waitFor($this->partRow(2).' .CodeMirror', 5);
            $this->typeInEditor($browser, 2, 'Loud.');
            $this->refuseOverTheName($browser);

            $browser->script('window.showEventSection("section-agenda");');
            $browser->waitFor($this->partRow(2).' .CodeMirror', 10)->pause(300);
            $this->assertSame(['Doors open', 'Headliner'], $this->partNames($browser));
            $this->assertSame(['7:00 PM', '', '8:45 PM', ''], $this->values($browser, '.event-agenda-times input'));
            $this->assertSame('Early.', $this->editorText($browser, 1));
            $this->assertSame('Loud.', $this->editorText($browser, 2), 'what was typed comes back in its editor');
            $this->save($browser);
        });

        $this->assertSame([['Doors open', '19:00', null, 'Early.'], ['Headliner', '20:45', null, 'Loud.']], $this->storedParts($event));
    }

    /**
     * A sponsor not saved yet, dragged above saved ones, and a saved one given a new logo: the order
     * on the screen is the order stored. The server used to take the saved ones and then the
     * uploads, so both went to the end.
     */
    public function test_new_and_relogoed_sponsors_are_stored_where_they_were_dropped(): void
    {
        $event = $this->sponsored();

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-event-settings');
            $this->press($browser, self::SPONSORS.' .event-link');
            $this->typeIn($browser, '#event_sponsor_name_input', 'Krusty Burger');
            $browser->attach(self::ADD_BOX.' input[type="file"]', public_path(self::LOGO));
            $browser->waitFor(self::ADD_BOX.' img', 5);
            $this->press($browser, self::ADD);
            $this->dragSponsor($browser, 3, 1);
            $this->assertSame(['Krusty Burger', 'Duff', 'Buzz Cola'], $this->sponsorNames($browser));

            // Duff, in the middle, is given a new logo.
            $this->press($browser, $this->sponsorRow(2).' .event-icon-btn:nth-of-type(1)');
            $browser->attach(self::ADD_BOX.' input[type="file"]', public_path(self::LOGO));
            $browser->waitFor(self::ADD_BOX.' img', 5);
            $this->press($browser, self::ADD);
            $this->assertSame(['Krusty Burger', 'Duff', 'Buzz Cola'], $this->sponsorNames($browser));
            $this->save($browser);
        });

        $stored = $this->stored($event);
        $this->assertSame(['Krusty Burger', 'Duff', 'Buzz Cola'], array_column($stored, 'name'));
        $this->assertSame('https://duff.example.org', $stored[1]['url'], 'Duff keeps what it had');
        $this->assertNotSame('demo_flyer_jazz.jpg', $stored[1]['logo'], 'with its new logo');
        $this->assertSame('demo_flyer_dj.jpg', $stored[2]['logo']);
    }

    /** Every switch on screen whose knob is outside its track, as "label: track / knob". */
    private function knobsOutside(Browser $browser): array
    {
        return $browser->script('
            return Array.from(document.querySelectorAll("#edit-form button[role=switch]")).filter(function (sw) {
                return sw.offsetParent !== null && sw.querySelector("span");
            }).map(function (sw) {
                var t = sw.getBoundingClientRect(), k = sw.querySelector("span").getBoundingClientRect();
                return k.left >= t.left - 1 && k.right <= t.right + 1 ? null : (sw.closest("label, div").innerText.trim().slice(0, 30) + ": " + [t.left, t.right] + " / " + [k.left, k.right]);
            }).filter(Boolean);
        ')[0];
    }

    /**
     * In Hebrew the knob of a switch drawn with translate-x went the left-to-right way, out of its
     * track (the agenda's Show times, a ticket type's pass switches, installments, the agenda
     * import's two), and a promo code's "%" sat on its number, which a number field writes from
     * the left whatever the page's direction.
     */
    public function test_in_hebrew_a_switch_knob_stays_in_its_track_and_the_promo_sign_clears_its_number(): void
    {
        $this->owner->forceFill(['language_code' => 'he'])->save();
        $event = $this->makeEvent(['tickets_enabled' => true, 'ticket_currency_code' => 'USD', 'payment_method' => 'cash']);
        EventPart::create(['event_id' => $event->id, 'name' => 'Doors', 'start_time' => '19:00', 'end_time' => '20:00', 'description' => '', 'sort_order' => 0]);
        $ticket = new Ticket;
        $ticket->event_id = $event->id;
        $ticket->type = 'General';
        $ticket->price = 25;
        $ticket->quantity = 100;
        $ticket->save();
        PromoCode::create(['event_id' => $event->id, 'code' => 'EARLY', 'type' => 'percentage', 'value' => 15, 'is_active' => true]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-agenda');
            $this->assertSame('rtl', $browser->script('return document.documentElement.getAttribute("dir");')[0]);
            $this->assertSame([], $this->knobsOutside($browser), 'Show times, on');
            $this->press($browser, self::SHOW_TIMES);
            $this->assertSame([], $this->knobsOutside($browser), 'and off');

            $browser->script('window.showEventSection("section-tickets");');
            $browser->pause(500);
            $this->assertSame([], $this->knobsOutside($browser), 'the ticket type');
            $this->press($browser, '.ticket-tab[data-tab="payment"]');
            $this->assertSame([], $this->knobsOutside($browser), 'payment');

            $this->press($browser, '.ticket-tab[data-tab="promo_codes"]');
            $clear = $browser->script('
                var field = document.querySelector("input[name=\'promo_codes[0][value]\']");
                var sign = field.parentNode.querySelector("span.absolute").getBoundingClientRect();
                var box = field.getBoundingClientRect(), style = getComputedStyle(field);
                // A number is written from the left of its field (it has no right-to-left letters).
                var from = style.direction === "ltr" ? box.left + parseFloat(style.paddingLeft) : box.right - parseFloat(style.paddingRight);
                return { value: field.value, overlaps: from >= sign.left && from <= sign.right, sign: field.parentNode.querySelector("span.absolute").innerText };
            ')[0];
            $this->assertSame(['overlaps' => false, 'sign' => '%'], ['overlaps' => $clear['overlaps'], 'sign' => trim($clear['sign'])]);
            $this->assertSame(15.0, (float) $clear['value']);
        });
    }

    /**
     * The agenda's times, a ticket type's sales times and a promo code's. Every key was an unsaved
     * change, which redraws the form, and the redraw put the field back to what is stored: from
     * 2026-10 no time could be typed, only picked from the list, which has the quarter hours alone.
     */
    public function test_a_time_typed_by_hand_is_the_time_that_is_saved(): void
    {
        $event = $this->makeEvent(['tickets_enabled' => true, 'ticket_currency_code' => 'USD', 'payment_method' => 'cash']);
        EventPart::create(['event_id' => $event->id, 'name' => 'Doors', 'start_time' => '19:00', 'end_time' => '', 'description' => '', 'sort_order' => 0]);
        EventPart::create(['event_id' => $event->id, 'name' => 'First set', 'start_time' => '20:00', 'end_time' => '21:00', 'description' => '', 'sort_order' => 1]);
        $ticket = new Ticket;
        $ticket->event_id = $event->id;
        $ticket->type = 'General';
        $ticket->price = 25;
        $ticket->quantity = 100;
        $ticket->sales_start_at = now()->addDay()->format('Y-m-d').' 08:00:00';
        $ticket->sales_end_at = now()->addDays(3)->format('Y-m-d').' 20:00:00';
        $ticket->save();
        $promo = PromoCode::create(['event_id' => $event->id, 'code' => 'EARLY', 'type' => 'percentage', 'value' => 10, 'is_active' => true, 'expires_at' => now()->addDays(2)->format('Y-m-d').' 12:00:00']);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-agenda');
            $start = '.event-agenda-row:nth-child(1) .event-agenda-times > div:nth-child(1) input';
            $end = '.event-agenda-row:nth-child(1) .event-agenda-times > div:nth-child(2) input';

            // The first thing done on the page, a key at a time.
            $this->typeIn($browser, $end, '9:4');
            $this->assertSame('9:4', $browser->value($end), 'the keys stay where they were typed');
            $browser->driver->getKeyboard()->sendKeys('7 pm');
            $browser->pause(200);
            $this->assertSame('9:47 pm', $browser->value($end));
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $browser->pause(300);
            $this->assertSame('9:47 PM', $browser->value($end));
            $this->assertSame(['event_parts[0][end_time]=21:47'], $this->posted($browser, 'event_parts[0][end_time]'));

            // Something that is no time, over one that is stored: the field says what will be kept.
            $this->typeIn($browser, '.event-agenda-row:nth-child(2) .event-agenda-times > div:nth-child(2) input', 'late');
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $browser->pause(300);
            $this->assertSame('', $browser->value('.event-agenda-row:nth-child(2) .event-agenda-times > div:nth-child(2) input'));
            $this->assertSame(['event_parts[1][end_time]='], $this->posted($browser, 'event_parts[1][end_time]'));
            // And again over nothing, where nothing changes.
            $this->typeIn($browser, '.event-agenda-row:nth-child(2) .event-agenda-times > div:nth-child(2) input', 'late');
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $browser->pause(300);
            $this->assertSame('', $browser->value('.event-agenda-row:nth-child(2) .event-agenda-times > div:nth-child(2) input'));

            // Picked from the list, as it always could be.
            $this->press($browser, $start);
            $browser->driver->getKeyboard()->sendKeys([WebDriverKeys::ARROW_DOWN]);
            $browser->driver->getKeyboard()->sendKeys([WebDriverKeys::ENTER]);
            $browser->pause(300);
            $this->assertSame('7:15 PM', $browser->value($start));
            $this->assertSame(['event_parts[0][start_time]=19:15'], $this->posted($browser, 'event_parts[0][start_time]'));

            $browser->script('window.showEventSection("section-tickets");');
            $browser->pause(400);
            $this->typeIn($browser, '.ticket-sales-start-time-input', '8:05 am');
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $this->typeIn($browser, '.ticket-sales-end-time-input', '8:10 pm');
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $browser->pause(300);
            $this->assertSame(['8:05 AM', '8:10 PM'], array_merge($this->values($browser, '.ticket-sales-start-time-input'), $this->values($browser, '.ticket-sales-end-time-input')));

            // The last one saved from inside its field: Ctrl+S leaves no field, so nothing has said it yet.
            $this->press($browser, '.ticket-tab[data-tab="promo_codes"]');
            $this->typeIn($browser, '.promo-time-input', '12:34 pm');
            $browser->script('window._skipUnsavedWarning = true;');
            $browser->driver->getKeyboard()->sendKeys([WebDriverKeys::CONTROL, 's']);
            $browser->waitUntil('! window.location.pathname.includes("edit-event")', 25);
        });

        $this->assertSame([['19:15', '21:47'], ['20:00', null]], EventPart::where('event_id', $event->id)->orderBy('sort_order')->get()->map(fn ($part) => [$part->start_time, $part->end_time ?: null])->all());
        $this->assertSame('08:05', Carbon::parse($ticket->fresh()->sales_start_at)->format('H:i'));
        $this->assertSame('20:10', Carbon::parse($ticket->fresh()->sales_end_at)->format('H:i'));
        $this->assertSame('12:34', Carbon::parse($promo->fresh()->expires_at)->format('H:i'));
    }

    // The Tickets tab's promo codes and add-ons. EventFormJourneyTest has their rows, the save bar
    // and the codes after a refused save made with tickets off; nothing typed a code or an add-on
    // by hand and saved it.

    private const PROMOS = '[data-ticket-pane="promo_codes"]';

    private const ADDONS = '[data-ticket-pane="add_ons"]';

    private const PICTURE = 'images/favicon-96.png';

    /** An event that sells General and VIP. */
    private function sellingEvent(): Event
    {
        $event = $this->makeEvent(['tickets_enabled' => true, 'ticket_currency_code' => 'USD', 'payment_method' => 'cash']);
        foreach ([['General', 25, 100], ['VIP', 60, 20]] as [$type, $price, $quantity]) {
            $ticket = new Ticket;
            $ticket->event_id = $event->id;
            $ticket->type = $type;
            $ticket->price = $price;
            $ticket->quantity = $quantity;
            $ticket->save();
        }

        return $event->fresh();
    }

    private function makeAddon(Event $event, string $type, array $attrs = []): Ticket
    {
        $addon = new Ticket;
        $addon->event_id = $event->id;
        $addon->type = $type;
        $addon->is_addon = true;
        foreach ($attrs as $key => $value) {
            $addon->{$key} = $value;
        }
        $addon->save();

        return $addon;
    }

    private function ticketId(Event $event, string $type): int
    {
        return (int) Ticket::where('event_id', $event->id)->where('type', $type)->value('id');
    }

    private function openTicketRow(Browser $browser, Event $event, string $row): void
    {
        $this->open($browser, $event, '#section-tickets');
        $this->press($browser, '.ticket-tab[data-tab="'.$row.'"]');
    }

    private function promoRow(int $n): string
    {
        return self::PROMOS.' .mb-6 > div:nth-of-type('.$n.')';
    }

    private function addonRow(int $n): string
    {
        return self::ADDONS.' > div:nth-of-type('.$n.')';
    }

    /** The button inside $scope that says $words, pressed by hand. */
    private function pressWords(Browser $browser, string $scope, string $words): void
    {
        $found = $browser->script('
            document.querySelectorAll("[data-b4-press]").forEach(function (el) { el.removeAttribute("data-b4-press"); });
            var hit = Array.prototype.find.call(document.querySelectorAll('.json_encode($scope.' button').'), function (b) {
                return b.innerText.replace(/\s+/g, " ").trim() === '.json_encode($words).' && b.offsetParent !== null;
            });
            if (hit) { hit.setAttribute("data-b4-press", "1"); }
            return !! hit;
        ')[0];
        $this->assertTrue($found, 'a button "'.$words.'" in '.$scope);
        $this->press($browser, '[data-b4-press]');
    }

    /** Emptied with an input event, as the delete key does, then typed key by key. */
    private function retype(Browser $browser, string $selector, string $text): void
    {
        $this->center($browser, $selector);
        $browser->click($selector);
        $browser->script('var el = document.querySelector('.json_encode($selector).'); el.value = ""; el.dispatchEvent(new Event("input", { bubbles: true }));');
        $browser->driver->getKeyboard()->sendKeys($text);
        $browser->pause(150);
    }

    /** A date picked in a promo code's expiry picker, as its calendar sets it. */
    private function pickPromoDate(Browser $browser, int $index, string $date): void
    {
        $browser->script('document.querySelector(".datepicker-promo-date[data-pc-index=\''.$index.'\']")._flatpickr.setDate("'.$date.'", true);');
        $browser->pause(200);
    }

    private function promoDateShown(Browser $browser, int $index): string
    {
        return (string) $browser->script('var el = document.querySelector(".datepicker-promo-date[data-pc-index=\''.$index.'\']"); return el && el._flatpickr ? el._flatpickr.altInput.value : "no picker";')[0];
    }

    private function promoTimeShown(Browser $browser, int $index): string
    {
        return (string) $browser->script('return document.querySelector(".promo-time-input[data-pc-index=\''.$index.'\']").value;')[0];
    }

    private function rowSummary(Browser $browser, string $row): string
    {
        return $this->text($browser, '.event-subrow[data-tab='.$row.'] .event-row-summary');
    }

    public function test_promo_codes_typed_edited_and_removed_are_the_codes_that_are_saved(): void
    {
        $event = $this->sellingEvent();
        $general = $this->ticketId($event, 'General');
        $vip = $this->ticketId($event, 'VIP');
        $expires = now()->addDays(2)->format('Y-m-d');
        $newDate = now()->addDays(5)->format('Y-m-d');
        $groupDate = now()->addDays(7)->format('Y-m-d');
        $early = PromoCode::create(['event_id' => $event->id, 'code' => 'EARLY', 'type' => 'percentage', 'value' => 10, 'max_uses' => 5, 'times_used' => 3, 'is_active' => true, 'expires_at' => $expires.' 12:00:00']);
        $middle = PromoCode::create(['event_id' => $event->id, 'code' => 'FRIENDS', 'type' => 'fixed', 'value' => 5, 'is_active' => true, 'ticket_ids' => [$vip]]);
        $last = PromoCode::create(['event_id' => $event->id, 'code' => 'GROUP', 'type' => 'percentage', 'value' => 20, 'is_active' => false]);

        $this->browse(function (Browser $browser) use ($event, $early, $middle, $last, $general, $vip, $expires, $newDate, $groupDate) {
            $this->openTicketRow($browser, $event, 'promo_codes');

            // As stored.
            $this->assertSame([
                'promo_codes[0][id]='.$early->id, 'promo_codes[0][code]=EARLY', 'promo_codes[0][type]=percentage', 'promo_codes[0][value]=10', 'promo_codes[0][max_uses]=5', 'promo_codes[0][expires_at]='.$expires.' 12:00:00', 'promo_codes[0][is_active]=1', 'promo_codes[0][ticket_ids]=[]',
                'promo_codes[1][id]='.$middle->id, 'promo_codes[1][code]=FRIENDS', 'promo_codes[1][type]=fixed', 'promo_codes[1][value]=5', 'promo_codes[1][max_uses]=', 'promo_codes[1][expires_at]=', 'promo_codes[1][is_active]=1', 'promo_codes[1][ticket_ids]=['.$vip.']',
                'promo_codes[2][id]='.$last->id, 'promo_codes[2][code]=GROUP', 'promo_codes[2][type]=percentage', 'promo_codes[2][value]=20', 'promo_codes[2][max_uses]=', 'promo_codes[2][expires_at]=', 'promo_codes[2][is_active]=0', 'promo_codes[2][ticket_ids]=[]',
            ], $this->posted($browser, 'promo_codes'));
            $drawn = $browser->script('
                var row = function (n) { return document.querySelector('.json_encode(self::PROMOS.' .mb-6 > div:nth-of-type').' + "(" + n + ")"); };
                return {
                    signs: [1, 2, 3].map(function (n) { return row(n).querySelector("span.absolute").innerText.trim(); }),
                    specific: [1, 2, 3].map(function (n) { return row(n).querySelector("input[value=specific]").checked; }),
                    ticked: Array.prototype.filter.call(row(2).querySelectorAll("input[type=checkbox]:not(.sr-only)"), function (box) { return box.checked; }).map(function (box) { return box.value; }),
                    switches: [1, 2, 3].map(function (n) { return row(n).querySelector("label.relative input[type=checkbox]").checked; }),
                    used: [1, 2, 3].map(function (n) { return row(n).innerText.indexOf('.json_encode(__('messages.times_used').': 3').') !== -1; }),
                    link: row(1).querySelector("a[target=_blank]").innerText.trim(),
                    href: row(1).querySelector("a[target=_blank]").getAttribute("href"),
                };
            ')[0];
            $this->assertSame(['%', 'USD', '%'], $drawn['signs']);
            $this->assertSame([false, true, false], $drawn['specific']);
            $this->assertSame([(string) $vip], $drawn['ticked']);
            $this->assertSame([true, true, false], $drawn['switches']);
            $this->assertSame([true, false, false], $drawn['used'], 'how often a code was used is said on its row');
            $this->assertStringEndsWith('?promo=EARLY', $drawn['href']);
            $this->assertSame(preg_replace('#^https?://#', '', $drawn['href']), $drawn['link']);
            $this->assertSame(Carbon::parse($expires)->format('M j, Y'), $this->promoDateShown($browser, 0));
            $this->assertSame('12:00 PM', $this->promoTimeShown($browser, 0));
            $this->assertSame('no picker', $this->promoDateShown($browser, 3), 'sanity check: three rows');
            $this->assertSame('EARLY, FRIENDS, GROUP', $this->rowSummary($browser, 'promo_codes'));

            // The share link is copied, and the row says so.
            $browser->script('window.__copied = null; navigator.clipboard.writeText = function (text) { window.__copied = text; return Promise.resolve(); };');
            $this->press($browser, $this->promoRow(1).' a[target=_blank] + button');
            $this->assertSame([$drawn['href'], true], $browser->script('return [window.__copied, !! document.querySelector('.json_encode($this->promoRow(1).' a[target=_blank] + button svg.text-green-500').')];')[0]);

            // EARLY: a new value, and a time that is no time typed over its own: the date is kept, to the
            // end of its day. FRIENDS, the one in the middle, goes.
            $this->retype($browser, $this->promoRow(1).' input[type=number][step="0.01"]', '15');
            $this->typeIn($browser, '.promo-time-input[data-pc-index="0"]', 'late');
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $browser->pause(300);
            $this->assertSame('', $this->promoTimeShown($browser, 0));
            $this->assertSame(['promo_codes[0][expires_at]='.$expires.' 23:59:00'], $this->posted($browser, 'promo_codes[0][expires_at]'));
            $this->pressWords($browser, $this->promoRow(2), __('messages.remove'));
            $this->assertSame(Carbon::parse($expires)->format('M j, Y'), $this->promoDateShown($browser, 0), 'the rows left keep their dates');
            $this->assertSame('', $this->promoDateShown($browser, 1));

            // GROUP: fixed, from the dropdown by its keys; switched on; for General alone. VIP, the dearest
            // and so the first type, is ticked to start with.
            $browser->keys($this->promoRow(2).' select', 'f');
            $browser->pause(200);
            $this->press($browser, $this->promoRow(2).' label.relative');
            $this->press($browser, $this->promoRow(2).' input[value=specific]');
            $this->assertSame([(string) $vip], $this->values($browser, $this->promoRow(2).' input[type=checkbox]:checked:not(.sr-only)'), 'a type is ticked to start with');
            $this->press($browser, $this->promoRow(2).' input[type=checkbox][value="'.$general.'"]');
            $this->press($browser, $this->promoRow(2).' input[type=checkbox][value="'.$vip.'"]');
            // A date with no time is the end of that day; a time picked from the list joins it.
            $this->pickPromoDate($browser, 1, $groupDate);
            $this->assertSame(['promo_codes[1][expires_at]='.$groupDate.' 23:59:00'], $this->posted($browser, 'promo_codes[1][expires_at]'));
            $this->press($browser, '.promo-time-input[data-pc-index="1"]');
            $browser->driver->getKeyboard()->sendKeys([WebDriverKeys::ARROW_DOWN]);
            $browser->driver->getKeyboard()->sendKeys([WebDriverKeys::ENTER]);
            $browser->pause(300);
            $this->assertSame('9:15 AM', $this->promoTimeShown($browser, 1));
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $browser->pause(200);

            // A new one: typed, dated, timed, switched off, for VIP alone.
            $this->pressWords($browser, self::PROMOS, '+ '.__('messages.add_promo_code'));
            $this->typeIn($browser, $this->promoRow(3).' input[maxlength="50"]', 'summer');
            $this->retype($browser, $this->promoRow(3).' input[type=number][step="0.01"]', '7');
            $this->retype($browser, $this->promoRow(3).' input[type=number][min="1"]', '20');
            $this->pickPromoDate($browser, 2, $newDate);
            $this->typeIn($browser, '.promo-time-input[data-pc-index="2"]', '9:30 pm');
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $browser->pause(300);
            $this->press($browser, $this->promoRow(3).' label.relative');
            $this->press($browser, $this->promoRow(3).' input[value=specific]');
            $this->press($browser, $this->promoRow(3).' input[type=checkbox][value="'.$general.'"]');
            $this->press($browser, $this->promoRow(3).' input[type=checkbox][value="'.$general.'"]');
            // Its link names it in capitals, as the code is stored, and so does what is copied.
            $link = $browser->script('return document.querySelector('.json_encode($this->promoRow(3).' a[target=_blank]').').getAttribute("href");')[0];
            $this->assertStringEndsWith('?promo=SUMMER', $link);
            $this->press($browser, $this->promoRow(3).' a[target=_blank] + button');
            $this->assertSame($link, $browser->script('return window.__copied;')[0]);

            $this->assertSame([
                'promo_codes[0][id]='.$early->id, 'promo_codes[0][code]=EARLY', 'promo_codes[0][type]=percentage', 'promo_codes[0][value]=15', 'promo_codes[0][max_uses]=5', 'promo_codes[0][expires_at]='.$expires.' 23:59:00', 'promo_codes[0][is_active]=1', 'promo_codes[0][ticket_ids]=[]',
                'promo_codes[1][id]='.$last->id, 'promo_codes[1][code]=GROUP', 'promo_codes[1][type]=fixed', 'promo_codes[1][value]=20', 'promo_codes[1][max_uses]=', 'promo_codes[1][expires_at]='.$groupDate.' 09:15:00', 'promo_codes[1][is_active]=1', 'promo_codes[1][ticket_ids]=['.$general.']',
                'promo_codes[2][id]=', 'promo_codes[2][code]=summer', 'promo_codes[2][type]=percentage', 'promo_codes[2][value]=7', 'promo_codes[2][max_uses]=20', 'promo_codes[2][expires_at]='.$newDate.' 21:30:00', 'promo_codes[2][is_active]=0', 'promo_codes[2][ticket_ids]=['.$vip.']',
            ], $this->posted($browser, 'promo_codes'));
            $this->assertSame([Carbon::parse($newDate)->format('M j, Y'), '9:30 PM'], [$this->promoDateShown($browser, 2), $this->promoTimeShown($browser, 2)]);
            $this->assertSame('USD', $this->text($browser, $this->promoRow(2).' span.absolute'), 'the sign follows the type');
            $this->assertSame('EARLY, GROUP, summer', $this->rowSummary($browser, 'promo_codes'));
            $this->assertTrue($browser->script('return window.vueApp.isDirty;')[0]);

            $this->save($browser);
        });

        $saved = PromoCode::where('event_id', $event->id)->orderBy('id')->get();
        $this->assertSame(['EARLY', 'GROUP', 'SUMMER'], $saved->pluck('code')->all());
        $this->assertNull(PromoCode::find($middle->id), 'the code removed on the form is gone');
        $this->assertEquals(15, (float) $saved[0]->value);
        $this->assertSame([5, $expires.' 23:59:00', true, null], [$saved[0]->max_uses, $saved[0]->expires_at->format('Y-m-d H:i:s'), $saved[0]->is_active, $saved[0]->ticket_ids]);
        $this->assertSame(['fixed', true, [$general], $groupDate.' 09:15:00'], [$saved[1]->type, $saved[1]->is_active, $saved[1]->ticket_ids, $saved[1]->expires_at->format('Y-m-d H:i:s')]);
        $this->assertEquals(7, (float) $saved[2]->value);
        $this->assertSame(['percentage', 20, $newDate.' 21:30:00', false, [$vip]], [$saved[2]->type, $saved[2]->max_uses, $saved[2]->expires_at->format('Y-m-d H:i:s'), $saved[2]->is_active, $saved[2]->ticket_ids]);
    }

    public function test_add_ons_typed_edited_and_removed_are_the_add_ons_that_are_saved(): void
    {
        $event = $this->sellingEvent();
        $parking = $this->makeAddon($event, 'Parking', ['price' => 15, 'quantity' => 50, 'description' => 'Lot B', 'url' => 'https://example.com/parking', 'max_per_order' => 2, 'image_url' => 'addon_parkingpicture.png']);
        $shirt = $this->makeAddon($event, 'Shirt', ['price' => 10]);
        $poster = $this->makeAddon($event, 'Poster', ['price' => 5]);

        $this->browse(function (Browser $browser) use ($event, $parking, $shirt, $poster) {
            $this->openTicketRow($browser, $event, 'add_ons');

            $this->assertSame([
                'addons[0][type]=Parking', 'addons[0][price]=15.000', 'addons[0][quantity]=50', 'addons[0][description]=Lot B', 'addons[0][url]=https://example.com/parking', 'addons[0][remove_image]=0', 'addons[0][max_per_order]=2', 'addons[0][id]='.$parking->id,
                'addons[1][type]=Shirt', 'addons[1][price]=10.000', 'addons[1][quantity]=', 'addons[1][description]=', 'addons[1][url]=', 'addons[1][remove_image]=0', 'addons[1][max_per_order]=', 'addons[1][id]='.$shirt->id,
                'addons[2][type]=Poster', 'addons[2][price]=5.000', 'addons[2][quantity]=', 'addons[2][description]=', 'addons[2][url]=', 'addons[2][remove_image]=0', 'addons[2][max_per_order]=', 'addons[2][id]='.$poster->id,
            ], $this->posted($browser, 'addons'));
            $this->assertSame([], $this->posted($browser, 'addon_image_data'));
            $drawn = $browser->script('
                var row = function (n) { return document.querySelector('.json_encode(self::ADDONS.' > div:nth-of-type').' + "(" + n + ")"); };
                return [1, 2, 3].map(function (n) {
                    var limit = row(n).querySelector(".p-3 input[type=number]");
                    return { picture: !! row(n).querySelector("img"), limit: limit ? limit.value : null, choose: !! row(n).querySelector(".mt-3 button.inline-flex") };
                });
            ')[0];
            $this->assertEquals([
                ['picture' => true, 'limit' => '2', 'choose' => false],
                ['picture' => false, 'limit' => null, 'choose' => true],
                ['picture' => false, 'limit' => null, 'choose' => true],
            ], $drawn);
            $this->assertSame('Parking, Shirt, Poster', $this->rowSummary($browser, 'add_ons'));

            // Parking: a new price, its picture taken off (asked first), and its limit.
            $this->retype($browser, $this->addonRow(1).' input[step="0.01"]', '12');
            $browser->script('window.confirm = function (q) { window._asked = q; return true; };');
            $this->press($browser, $this->addonRow(1).' .relative.inline-block > button');
            $this->assertSame(__('messages.are_you_sure'), $browser->script('return window._asked;')[0]);
            $this->assertSame([false, true], $browser->script('return [!! document.querySelector('.json_encode($this->addonRow(1).' img').'), !! document.querySelector('.json_encode($this->addonRow(1).' .mt-3 button.inline-flex').')];')[0]);
            $this->pressWords($browser, $this->addonRow(1).' .p-3', __('messages.remove'));
            // And another picture chosen for it: it is no longer taken off.
            $this->assertSame(['addons[0][remove_image]=1'], $this->posted($browser, 'addons[0][remove_image]'));
            $browser->script('document.querySelector('.json_encode($this->addonRow(1).' input[type=file]').').classList.remove("hidden");');
            $browser->attach($this->addonRow(1).' input[type=file]', public_path(self::PICTURE));
            $browser->waitUntil('!! document.querySelector('.json_encode($this->addonRow(1).' img').')', 10);

            // Shirt, the one in the middle, goes; Poster is given a limit.
            $this->pressWords($browser, $this->addonRow(2), __('messages.remove'));
            $this->pressWords($browser, $this->addonRow(2), '+ '.__('messages.add_limit'));
            $this->assertSame('1', $browser->value($this->addonRow(2).' .p-3 input[type=number]'));
            $this->retype($browser, $this->addonRow(2).' .p-3 input[type=number]', '3');

            // A new one, with a picture chosen from its own button.
            $this->pressWords($browser, self::ADDONS, '+ '.__('messages.add_add_on'));
            $this->typeIn($browser, $this->addonRow(3).' input[type=text]', 'Program');
            $this->retype($browser, $this->addonRow(3).' input[step="0.01"]', '3');
            $this->retype($browser, $this->addonRow(3).' input[min="0"]:not([step])', '40');
            $this->typeIn($browser, $this->addonRow(3).' textarea', 'Signed by the band');
            $this->typeIn($browser, $this->addonRow(3).' input[type=url]', 'https://example.com/program');
            $browser->script('
                window.__chosen = null;
                var click = HTMLInputElement.prototype.click;
                HTMLInputElement.prototype.click = function () { if (this.type === "file") { window.__chosen = this; return; } return click.call(this); };
            ');
            $this->pressWords($browser, $this->addonRow(3), __('messages.choose_file'));
            $this->assertTrue($browser->script('return window.__chosen === document.querySelector('.json_encode($this->addonRow(3).' input[type=file]').');')[0], 'the button opens its own row\'s file');
            $browser->script('document.querySelector('.json_encode($this->addonRow(3).' input[type=file]').').classList.remove("hidden");');
            $browser->attach($this->addonRow(3).' input[type=file]', public_path(self::PICTURE));
            $browser->waitUntil('!! document.querySelector('.json_encode($this->addonRow(3).' img').')', 10);
            // Taken off and the same file chosen again: the field was emptied, so it is heard.
            $this->press($browser, $this->addonRow(3).' .relative.inline-block > button');
            $this->assertSame('', $browser->value($this->addonRow(3).' input[type=file]'), 'the file field is emptied with the picture');
            $browser->attach($this->addonRow(3).' input[type=file]', public_path(self::PICTURE));
            $browser->waitUntil('!! document.querySelector('.json_encode($this->addonRow(3).' img').')', 10);

            $this->assertSame([
                'addons[0][type]=Parking', 'addons[0][price]=12', 'addons[0][quantity]=50', 'addons[0][description]=Lot B', 'addons[0][url]=https://example.com/parking', 'addons[0][remove_image]=0', 'addons[0][max_per_order]=', 'addons[0][id]='.$parking->id,
                'addons[1][type]=Poster', 'addons[1][price]=5.000', 'addons[1][quantity]=', 'addons[1][description]=', 'addons[1][url]=', 'addons[1][remove_image]=0', 'addons[1][max_per_order]=3', 'addons[1][id]='.$poster->id,
                'addons[2][type]=Program', 'addons[2][price]=3', 'addons[2][quantity]=40', 'addons[2][description]=Signed by the band', 'addons[2][url]=https://example.com/program', 'addons[2][remove_image]=0', 'addons[2][max_per_order]=', 'addons[2][id]=',
            ], $this->posted($browser, 'addons'));
            $pictures = $this->posted($browser, 'addon_image_data');
            $this->assertCount(2, $pictures);
            $this->assertStringStartsWith('addon_image_data[0]=data:image/jpeg;base64,', $pictures[0]);
            $this->assertStringStartsWith('addon_image_data[2]=data:image/jpeg;base64,', $pictures[1]);
            $this->assertSame('Parking, Poster, Program', $this->rowSummary($browser, 'add_ons'));

            $this->save($browser);
        });

        $this->assertTrue((bool) $shirt->fresh()->is_deleted, 'the add-on removed on the form is gone');
        $parking = $parking->fresh();
        $this->assertSame(['Parking', '12.000', 50, null, 'Lot B', 'https://example.com/parking'], [$parking->type, (string) $parking->price, (int) $parking->quantity, $parking->max_per_order, $parking->description, $parking->url]);
        $this->assertMatchesRegularExpression('/^addon_[a-z0-9]{32}\.jpg$/', (string) $parking->getAttributes()['image_url'], 'the picture chosen after the old one was taken off');
        $this->assertSame(3, (int) $poster->fresh()->max_per_order);
        $program = Ticket::where('event_id', $event->id)->where('type', 'Program')->firstOrFail();
        $this->assertSame([true, '3.000', 40, 'Signed by the band', 'https://example.com/program', null], [(bool) $program->is_addon, (string) $program->price, (int) $program->quantity, $program->description, $program->url, $program->max_per_order]);
        $this->assertMatchesRegularExpression('/^addon_[a-z0-9]{32}\.jpg$/', (string) DB::table('tickets')->where('id', $program->id)->value('image_url'), 'the picture arrived');
    }

    /**
     * While tickets are off the two rows are in disabled fieldsets: nothing is sent, nothing is
     * asked. Saved that way, the add-ons are deleted with the ticket types and the codes are left
     * alone (SyncTicketSetup).
     */
    public function test_promo_codes_and_add_ons_are_not_sent_while_tickets_are_off(): void
    {
        $event = $this->sellingEvent();
        $code = PromoCode::create(['event_id' => $event->id, 'code' => 'EARLY', 'type' => 'percentage', 'value' => 10, 'is_active' => true]);
        $parking = $this->makeAddon($event, 'Parking', ['price' => 10]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'promo_codes');
            $codes = $this->posted($browser, 'promo_codes');
            $addons = $this->posted($browser, 'addons');
            $this->assertCount(8, $codes);
            $this->assertCount(8, $addons);

            $this->press($browser, '#ticket_choice_none');
            $this->assertSame([[], []], [$this->posted($browser, 'promo_codes'), $this->posted($browser, 'addons')]);
            $this->assertSame([true, true], $browser->script('return [document.querySelector("[name=\'promo_codes[0][code]\']").matches(":disabled"), document.querySelector("[name=\'addons[0][type]\']").matches(":disabled")];')[0]);

            $this->press($browser, '#ticket_choice_tickets');
            $this->assertSame([$codes, $addons], [$this->posted($browser, 'promo_codes'), $this->posted($browser, 'addons')]);

            $this->press($browser, '#ticket_choice_none');
            $this->save($browser);
        });

        $this->assertTrue((bool) $parking->fresh()->is_deleted, 'saved with tickets off, the add-ons go');
        $this->assertNotNull(PromoCode::find($code->id), 'and the codes stay');
    }

    /** What was typed comes back after a save the server refused, and is what the next save sends. */
    public function test_promo_codes_and_add_ons_typed_before_a_refused_save_come_back(): void
    {
        $event = $this->sellingEvent();
        $vip = $this->ticketId($event, 'VIP');
        PromoCode::create(['event_id' => $event->id, 'code' => 'EARLY', 'type' => 'percentage', 'value' => 10, 'is_active' => true]);
        $parking = $this->makeAddon($event, 'Parking', ['price' => 10, 'image_url' => 'addon_parkingpicture.png']);
        $newDate = now()->addDays(6)->format('Y-m-d');

        $this->browse(function (Browser $browser) use ($event, $newDate) {
            $this->openTicketRow($browser, $event, 'promo_codes');
            $this->retype($browser, $this->promoRow(1).' input[type=number][step="0.01"]', '12');
            $this->pressWords($browser, self::PROMOS, '+ '.__('messages.add_promo_code'));
            $this->typeIn($browser, $this->promoRow(2).' input[maxlength="50"]', 'NEW');
            $browser->keys($this->promoRow(2).' select', 'f');
            $this->retype($browser, $this->promoRow(2).' input[type=number][step="0.01"]', '3');
            $this->pickPromoDate($browser, 1, $newDate);
            $this->typeIn($browser, '.promo-time-input[data-pc-index="1"]', '9:30 pm');
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::TAB);
            $this->press($browser, $this->promoRow(2).' label.relative');
            $this->press($browser, $this->promoRow(2).' input[value=specific]');
            // All tickets again empties the list, and Specific starts it over.
            $this->press($browser, $this->promoRow(2).' input[value=all]');
            $this->assertSame(['promo_codes[1][ticket_ids]=[]'], $this->posted($browser, 'promo_codes[1][ticket_ids]'));
            $this->assertSame(0, $browser->script('return document.querySelectorAll('.json_encode($this->promoRow(2).' .ms-6 input').').length;')[0]);
            $this->press($browser, $this->promoRow(2).' input[value=specific]');

            $this->press($browser, '.ticket-tab[data-tab="add_ons"]');
            $this->typeIn($browser, $this->addonRow(1).' input[type=text]', 'Parking lot');
            $browser->script('window.confirm = function () { return true; };');
            $this->press($browser, $this->addonRow(1).' .relative.inline-block > button');
            $this->pressWords($browser, self::ADDONS, '+ '.__('messages.add_add_on'));
            $this->typeIn($browser, $this->addonRow(2).' input[type=text]', 'Program');
            $this->retype($browser, $this->addonRow(2).' input[step="0.01"]', '3');
            $this->pressWords($browser, $this->addonRow(2), '+ '.__('messages.add_limit'));
            $this->retype($browser, $this->addonRow(2).' .p-3 input[type=number]', '4');
            $browser->script('document.querySelector('.json_encode($this->addonRow(2).' input[type=file]').').classList.remove("hidden");');
            $browser->attach($this->addonRow(2).' input[type=file]', public_path(self::PICTURE));
            $browser->waitUntil('!! document.querySelector('.json_encode($this->addonRow(2).' img').')', 10);

            $sent = [$this->posted($browser, 'promo_codes'), $this->posted($browser, 'addons'), $this->posted($browser, 'addon_image_data')];
            $this->assertContains('addons[0][remove_image]=1', $sent[1]);
            $this->assertCount(16, $sent[0]);
            $this->assertCount(1, $sent[2]);

            $this->refuseOverTheName($browser);
            $browser->script('window.showEventSection("section-tickets");');
            $browser->pause(400);

            $this->assertSame($sent, [$this->posted($browser, 'promo_codes'), $this->posted($browser, 'addons'), $this->posted($browser, 'addon_image_data')], 'what was sent is what the page holds again');
            $this->assertSame([Carbon::parse($newDate)->format('M j, Y'), '9:30 PM'], [$this->promoDateShown($browser, 1), $this->promoTimeShown($browser, 1)]);
            $this->assertTrue($browser->script('return !! document.querySelector('.json_encode($this->addonRow(2).' img').');')[0], 'the picture is drawn again');

            $this->save($browser);
        });

        $codes = PromoCode::where('event_id', $event->id)->orderBy('id')->get();
        $this->assertSame(['EARLY', 'NEW'], $codes->pluck('code')->all());
        $this->assertEquals(12, (float) $codes[0]->value);
        $this->assertSame(['fixed', $newDate.' 21:30:00', false, [$vip]], [$codes[1]->type, $codes[1]->expires_at->format('Y-m-d H:i:s'), $codes[1]->is_active, $codes[1]->ticket_ids]);
        $this->assertSame('Parking lot', $parking->fresh()->type);
        $this->assertNull($parking->fresh()->getAttributes()['image_url'], 'the picture taken off before the refusal is still off');
        $program = Ticket::where('event_id', $event->id)->where('type', 'Program')->firstOrFail();
        $this->assertSame(4, (int) $program->max_per_order);
        $this->assertMatchesRegularExpression('/^addon_[a-z0-9]{32}\.jpg$/', (string) DB::table('tickets')->where('id', $program->id)->value('image_url'));
    }

    /** An add-on with no name, or a code with no code, holds the save and opens its own row. */
    public function test_an_add_on_or_promo_code_left_empty_opens_its_row(): void
    {
        $event = $this->sellingEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'add_ons');
            $this->pressWords($browser, self::ADDONS, '+ '.__('messages.add_add_on'));
            $this->assertSame(['addons[0][remove_image]=0', 'addons[0][max_per_order]=', 'addons[0][id]='], array_slice($this->posted($browser, 'addons'), 5));
            $this->press($browser, '.ticket-tab[data-tab="add_ons"]');
            $browser->script('window.showEventSection("section-details");');
            $browser->pause(300);
            $this->saveHeld($browser);
            $read = 'return { tab: document.getElementById("section-tickets").style.display, row: window.vueApp.activeTicketTab, focused: document.activeElement.getAttribute("name") };';
            $this->assertEquals(['tab' => 'block', 'row' => 'add_ons', 'focused' => 'addons[0][type]'], $browser->script($read)[0]);

            $this->typeIn($browser, $this->addonRow(1).' input[type=text]', 'Parking');
            $this->press($browser, '.ticket-tab[data-tab="promo_codes"]');
            $this->pressWords($browser, self::PROMOS, '+ '.__('messages.add_promo_code'));
            $this->retype($browser, $this->promoRow(1).' input[type=number][step="0.01"]', '5');
            $this->press($browser, '.ticket-tab[data-tab="promo_codes"]');
            $this->saveHeld($browser);
            $this->assertEquals(['tab' => 'block', 'row' => 'promo_codes', 'focused' => 'promo_codes[0][code]'], $browser->script($read)[0]);
            $browser->script('window._skipUnsavedWarning = true;');
        });

        $this->assertSame(0, PromoCode::where('event_id', $event->id)->count());
    }

    /** An Invoice Ninja payment link takes one code, for every ticket type. */
    public function test_with_an_invoice_ninja_payment_link_a_promo_code_is_one_for_every_type(): void
    {
        $event = $this->sellingEvent();
        PromoCode::create(['event_id' => $event->id, 'code' => 'EARLY', 'type' => 'percentage', 'value' => 10, 'is_active' => true]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'promo_codes');
            $read = 'return { add: document.querySelector('.json_encode(self::PROMOS.' .mb-6 > button').').offsetParent !== null, types: !! document.querySelector('.json_encode($this->promoRow(1).' input[value=specific]').') };';
            $this->assertEquals(['add' => true, 'types' => true], $browser->script($read)[0]);
            $browser->script('window.vueApp.isInvoiceNinjaPaymentLink = true; window.vueApp.event.payment_method = "invoiceninja";');
            $browser->pause(300);
            $this->assertEquals(['add' => false, 'types' => false], $browser->script($read)[0]);
            $browser->script('window.vueApp.event.payment_method = "cash";');
            $browser->pause(300);
            $this->assertEquals(['add' => true, 'types' => true], $browser->script($read)[0]);
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /** The box on promo code row $row for the ticket type named $type, marked so it can be pressed. */
    private function promoBox(Browser $browser, int $row, string $type): string
    {
        $found = $browser->script('
            var hit = Array.prototype.find.call(document.querySelectorAll('.json_encode($this->promoRow($row).' label').'), function (label) {
                return label.querySelector("input[type=checkbox]") && label.innerText.trim() === '.json_encode($type).';
            });
            if (! hit) { return null; }
            var box = hit.querySelector("input[type=checkbox]");
            box.setAttribute("data-b5-box", '.json_encode($row.'-'.$type).');
            return box.value;
        ')[0];
        $this->assertNotNull($found, 'a box for '.$type.' on code '.$row);

        return '[data-b5-box="'.$row.'-'.$type.'"]';
    }

    /**
     * A code limited to ticket types that are not saved yet (a new event's, from the default
     * preset, and one added on the page): each type's box is its own, and the code is stored for
     * the type that was ticked. Every unsaved type used to be the same box (its id, null), and the
     * code was saved for no ticket at all.
     */
    public function test_a_code_for_ticket_types_not_saved_yet_is_saved_for_the_type_ticked(): void
    {
        TicketPreset::create(['role_id' => $this->talent->id, 'name' => 'Usual', 'kind' => 'tickets', 'is_default' => true, 'sort_order' => 0, 'settings' => [
            'currency_code' => 'USD', 'payment_method' => 'cash',
            'tickets' => [['type' => 'VIP', 'price' => 50, 'quantity' => 20], ['type' => 'General', 'price' => 10, 'quantity' => 100]],
        ]]);

        $this->browse(function (Browser $browser) {
            $browser->script('window._skipUnsavedWarning = true;');
            $browser->loginAs($this->owner)
                ->visit('/sectionstalent/add-event?visit='.uniqid())
                ->waitFor('#edit-form', 15)
                ->waitUntil('window.vueApp !== undefined && window.vueApp.dirtyArmed', 15)
                ->pause(500);
            $browser->script('
                var set = function (el, value) { el.value = value; el.dispatchEvent(new Event("input", { bubbles: true })); };
                set(document.getElementById("event_name"), "Gala Night");
                document.getElementById("event_date")._flatpickr.setDate("'.now()->addDays(5)->format('Y-m-d').'", true);
                set(document.getElementById("start_time"), "8:00 PM");
                document.getElementById("start_time").dispatchEvent(new Event("change", { bubbles: true }));
                document.getElementById("start_time").dispatchEvent(new Event("blur", { bubbles: true }));
            ');
            $browser->pause(300);
            $browser->script('window.showEventSection("section-tickets");');
            $browser->pause(300);

            // A third type, added on the page.
            $this->press($browser, '#section-tickets button.event-ticket-add');
            $this->typeIn($browser, 'input[name="tickets[2][type]"]', 'Student');
            $this->typeIn($browser, 'input[name="tickets[2][price]"]', '5');

            $this->press($browser, '.ticket-tab[data-tab="promo_codes"]');
            $this->pressWords($browser, self::PROMOS, '+ '.__('messages.add_promo_code'));
            $this->typeIn($browser, $this->promoRow(1).' input[maxlength="50"]', 'door');
            $this->retype($browser, $this->promoRow(1).' input[type=number][step="0.01"]', '20');
            $this->pressWords($browser, self::PROMOS, '+ '.__('messages.add_promo_code'));
            $this->typeIn($browser, $this->promoRow(2).' input[maxlength="50"]', 'kids');
            $this->retype($browser, $this->promoRow(2).' input[type=number][step="0.01"]', '50');

            // DOOR: General alone. The first type, VIP, is ticked to start with.
            $this->press($browser, $this->promoRow(1).' input[value=specific]');
            $vip = $this->promoBox($browser, 1, 'VIP');
            $general = $this->promoBox($browser, 1, 'General');
            $this->promoBox($browser, 1, 'Student');
            $ticked = $this->promoRow(1).' input[type=checkbox]:checked:not(.sr-only)';
            $values = $this->values($browser, $this->promoRow(1).' input[type=checkbox]:not(.sr-only)');
            $this->assertCount(3, array_unique(array_filter($values)), 'each unsaved type has a box of its own');
            $this->assertSame($this->values($browser, $vip), $this->values($browser, $ticked));
            $this->press($browser, $general);
            $this->press($browser, $vip);
            $this->assertSame($this->values($browser, $general), $this->values($browser, $ticked), 'the box ticked is the one that sticks');

            // KIDS: the type added on the page alone.
            $this->press($browser, $this->promoRow(2).' input[value=specific]');
            $this->press($browser, $this->promoBox($browser, 2, 'Student'));
            $this->press($browser, $this->promoBox($browser, 2, 'VIP'));

            $keys = array_map(fn ($pair) => substr($pair, strpos($pair, '=') + 1), array_values(array_filter(
                $this->posted($browser, 'tickets['),
                fn ($pair) => preg_match('/^tickets\[\d+\]\[key\]=/', $pair) === 1
            )));
            $this->assertCount(3, array_unique(array_filter($keys)), 'each unsaved type posts a key of its own');
            $this->assertSame(['promo_codes[0][ticket_ids]='.json_encode([$keys[1]])], $this->posted($browser, 'promo_codes[0][ticket_ids]'));
            $this->assertSame(['promo_codes[1][ticket_ids]='.json_encode([$keys[2]])], $this->posted($browser, 'promo_codes[1][ticket_ids]'));

            // Refused by the server: the types come back with their keys, and the codes still name them.
            $browser->script('
                window.__beforeRefusal = true;
                var name = document.getElementById("event_name");
                name.value = "x".repeat(300);
                name.dispatchEvent(new Event("input", { bubbles: true }));
            ');
            $browser->pause(200);
            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitUntil('window.__beforeRefusal === undefined && window.vueApp !== undefined && window.location.pathname.includes("add-event")', 25);
            $browser->pause(800);
            $browser->script('var name = document.getElementById("event_name"); name.value = "Gala Night"; name.dispatchEvent(new Event("input", { bubbles: true }));');
            $this->assertSame(['promo_codes[0][ticket_ids]='.json_encode([$keys[1]])], $this->posted($browser, 'promo_codes[0][ticket_ids]'));
            $this->assertSame(['promo_codes[1][ticket_ids]='.json_encode([$keys[2]])], $this->posted($browser, 'promo_codes[1][ticket_ids]'));
            $browser->script('window.showEventSection("section-tickets");');
            $browser->pause(300);
            $this->press($browser, '.ticket-tab[data-tab="promo_codes"]');
            $this->promoBox($browser, 1, 'General');
            $this->assertSame([$keys[1]], $this->values($browser, $this->promoRow(1).' input[type=checkbox]:checked:not(.sr-only)'), 'General is still the one ticked');
            // A type added after the refusal has a key of its own.
            $this->press($browser, '#section-tickets button.event-ticket-add');
            $added = array_values(array_filter($this->posted($browser, 'tickets[3][key]')));
            $this->assertCount(1, $added);
            $this->assertNotContains(substr($added[0], strlen('tickets[3][key]=')), $keys);
            $browser->script('window.vueApp.$refs.ticketTypes.removeTicket(3);');
            $browser->pause(300);

            $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
            $browser->waitUntil('! window.location.pathname.includes("add-event")', 25);
        });

        $event = Event::where('name', 'Gala Night')->firstOrFail();
        $this->assertSame([$this->ticketId($event, 'General')], PromoCode::where('event_id', $event->id)->where('code', 'DOOR')->firstOrFail()->ticket_ids);
        $this->assertSame([$this->ticketId($event, 'Student')], PromoCode::where('event_id', $event->id)->where('code', 'KIDS')->firstOrFail()->ticket_ids);
    }

    /** A preset's codes and add-ons take the rows' place, and are what is sent. */
    public function test_a_preset_fills_the_promo_codes_and_add_ons(): void
    {
        $event = $this->sellingEvent();
        $preset = TicketPreset::create(['role_id' => $this->talent->id, 'name' => 'Festival', 'kind' => 'tickets', 'is_default' => false, 'sort_order' => 0, 'settings' => [
            'currency_code' => 'USD', 'payment_method' => 'cash',
            'tickets' => [['type' => 'Day pass', 'price' => 30]],
            'promo_codes' => [['code' => 'FEST10', 'type' => 'percentage', 'value' => 10, 'max_uses' => 50, 'is_active' => true]],
            'addons' => [['type' => 'Cushion', 'price' => 2, 'quantity' => 30, 'max_per_order' => 2, 'description' => 'Soft', 'url' => 'https://example.com/cushion']],
        ]]);

        $this->browse(function (Browser $browser) use ($event, $preset) {
            $this->open($browser, $event, '#section-tickets');
            $browser->script('window.confirm = function () { return true; };');
            $this->press($browser, '[data-preset-chip="'.$preset->encodeId().'"]');
            $browser->pause(600);
            $this->assertSame([
                'promo_codes[0][id]=', 'promo_codes[0][code]=FEST10', 'promo_codes[0][type]=percentage', 'promo_codes[0][value]=10', 'promo_codes[0][max_uses]=50', 'promo_codes[0][expires_at]=', 'promo_codes[0][is_active]=1',
            ], $this->posted($browser, 'promo_codes'));
            $this->assertSame([
                'addons[0][type]=Cushion', 'addons[0][price]=2', 'addons[0][quantity]=30', 'addons[0][description]=Soft', 'addons[0][url]=https://example.com/cushion', 'addons[0][remove_image]=0', 'addons[0][max_per_order]=2', 'addons[0][id]=',
            ], $this->posted($browser, 'addons'));
            $this->assertSame(['FEST10', 'Cushion'], [$this->rowSummary($browser, 'promo_codes'), $this->rowSummary($browser, 'add_ons')]);

            $this->save($browser);
        });

        $this->assertSame(['FEST10'], PromoCode::where('event_id', $event->id)->pluck('code')->all());
        $this->assertSame(['Cushion'], Ticket::where('event_id', $event->id)->where('is_addon', true)->where('is_deleted', false)->pluck('type')->all());
    }

    /** A new event starts on the schedule's default preset: its codes and add-ons are the rows. */
    public function test_a_new_event_starts_on_the_default_presets_promo_codes_and_add_ons(): void
    {
        TicketPreset::create(['role_id' => $this->talent->id, 'name' => 'Usual', 'kind' => 'tickets', 'is_default' => true, 'sort_order' => 0, 'settings' => [
            'currency_code' => 'USD', 'payment_method' => 'cash',
            'tickets' => [['type' => 'Entry', 'price' => 12]],
            'promo_codes' => [['code' => 'USUAL5', 'type' => 'percentage', 'value' => 5, 'max_uses' => 8, 'is_active' => true]],
            'addons' => [['type' => 'Program', 'price' => 3, 'quantity' => 40]],
        ]]);

        $this->browse(function (Browser $browser) {
            $browser->script('window._skipUnsavedWarning = true;');
            $browser->loginAs($this->owner)
                ->visit('/sectionstalent/add-event?visit='.uniqid())
                ->waitFor('#edit-form', 15)
                ->waitUntil('window.vueApp !== undefined && window.vueApp.dirtyArmed', 15)
                ->pause(500);
            $browser->script('window.showEventSection("section-tickets");');
            $browser->pause(300);
            $this->press($browser, '.ticket-tab[data-tab="promo_codes"]');
            $this->assertSame([
                'promo_codes[0][id]=', 'promo_codes[0][code]=USUAL5', 'promo_codes[0][type]=percentage', 'promo_codes[0][value]=5', 'promo_codes[0][max_uses]=8', 'promo_codes[0][expires_at]=', 'promo_codes[0][is_active]=1',
            ], $this->posted($browser, 'promo_codes'));
            $this->assertSame('', $this->promoDateShown($browser, 0), 'with a date picker of its own');
            $this->assertSame(['USUAL5', 'Program'], [$this->rowSummary($browser, 'promo_codes'), $this->rowSummary($browser, 'add_ons')]);
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    private const CHECKOUT = '[data-ticket-pane="checkout"]';

    private const RULES = '[data-ticket-pane="sales_rules"]';

    /** The names the Checkout and Sales rules rows post, in the order the form sends them. */
    private const ROW_FIELDS = [
        'donations_enabled', 'donation_custom', 'donation_amounts[]', 'donation_line', 'ask_phone', 'require_phone', 'country_code_phone',
        'custom_fields', 'individual_tickets', 'individual_ticket_fields', 'terms_url', 'ticket_notes',
        'sell_after_start', 'show_unavailable_tickets', 'expire_unpaid_tickets',
    ];

    /** What the form would send for these names, in order, the per-order questions read as a list. */
    private function rowsPosted(Browser $browser): array
    {
        $pairs = $browser->script('
            var names = '.json_encode(self::ROW_FIELDS).';
            return Array.from(new FormData(document.getElementById("edit-form"))).filter(function (pair) {
                return names.indexOf(pair[0]) !== -1;
            }).map(function (pair) { return [pair[0], pair[1]]; });
        ')[0];

        return array_map(fn ($pair) => $pair[0] === 'custom_fields' ? $pair[0].'='.json_encode($this->questions(json_decode($pair[1], true))) : $pair[0].'='.$pair[1], $pairs);
    }

    /** Per-order questions in order, without the keys the page makes up for them. */
    private function questions(?array $fields): array
    {
        $order = ['name', 'name_en', 'type', 'options', 'required', 'index'];

        return array_values(array_map(fn ($field) => array_filter(array_merge(array_fill_keys($order, null), array_intersect_key($field, array_flip($order))), fn ($value) => $value !== null), $fields ?? []));
    }

    /** The per-order questions the form would send, as a list. */
    private function postedQuestions(Browser $browser): array
    {
        return $this->questions(json_decode((string) $browser->script('return new FormData(document.getElementById("edit-form")).get("custom_fields");')[0], true));
    }

    private function question(int $n): string
    {
        return '#event-custom-fields-sortable > div:nth-of-type('.$n.')';
    }

    /** A per-order question dragged by its handle onto the far side of another (Sortable, as in dragSponsor()). */
    private function dragQuestion(Browser $browser, int $from, int $to): void
    {
        $this->center($browser, '#event-custom-fields-sortable');
        $browser->driver->manage()->timeouts()->setScriptTimeout(20);
        $browser->driver->executeAsyncScript(<<<'JS'
            var from = arguments[0] - 1, to = arguments[1] - 1, done = arguments[2];
            var rows = Array.from(document.querySelectorAll('#event-custom-fields-sortable > div'));
            var item = rows[from], handle = item.querySelector('.custom-field-drag-handle'), data = new DataTransfer();
            var fire = function (el, type, part, Kind) {
                var box = el.getBoundingClientRect();
                el.dispatchEvent(new (Kind || DragEvent)(type, {
                    bubbles: true, cancelable: true, composed: true, button: 0, buttons: 1, pointerType: 'mouse',
                    clientX: box.left + 20, clientY: box.top + box.height * part, dataTransfer: data,
                }));
            };
            fire(handle, 'pointerdown', 0.5, PointerEvent);
            fire(item, 'dragstart', 0.5);
            var step = to > from ? 1 : -1, at = from;
            setTimeout(function next() {
                if (at !== to) {
                    at += step;
                    fire(rows[at], 'dragover', step > 0 ? 0.9 : 0.1);
                    return setTimeout(next, 250);
                }
                fire(item, 'drop', 0.5);
                fire(item, 'dragend', 0.5);
                setTimeout(done, 500);
            }, 250);
        JS, [$from, $to]);
    }

    private function notesText(Browser $browser): ?string
    {
        return $browser->script('var cm = document.querySelector('.json_encode(self::CHECKOUT.' .CodeMirror').'); return cm ? cm.CodeMirror.getValue() : null;')[0];
    }

    private function typeInNotes(Browser $browser, string $text): void
    {
        $this->center($browser, self::CHECKOUT.' .CodeMirror');
        $browser->click(self::CHECKOUT.' .CodeMirror');
        $browser->script('var cm = document.querySelector('.json_encode(self::CHECKOUT.' .CodeMirror').').CodeMirror; cm.focus(); cm.setCursor(cm.lineCount(), 0);');
        $browser->driver->getKeyboard()->sendKeys($text);
        $browser->pause(250);
    }

    /** An event that sells a limited paid ticket, so every Sales rules switch is on the row. */
    private function checkoutEvent(array $attrs = []): Event
    {
        $event = $this->makeEvent($attrs + ['tickets_enabled' => true, 'ticket_currency_code' => 'USD', 'payment_method' => 'cash']);
        $ticket = new Ticket;
        $ticket->event_id = $event->id;
        $ticket->type = 'General';
        $ticket->price = 25;
        $ticket->quantity = 100;
        $ticket->save();

        return $event->fresh();
    }

    /**
     * Checkout typed and pressed by hand: the phone switches, donations with their amounts, the
     * per-order questions (added, typed, a type picked from its list, required, one removed, one
     * dragged), Individual tickets, the terms and the notes. Sent as shown, saved as sent.
     */
    public function test_checkout_typed_and_pressed_is_what_is_saved(): void
    {
        $event = $this->checkoutEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'checkout');

            $this->assertSame([
                'donations_enabled=0', 'donation_custom=1', 'ask_phone=0', 'require_phone=0', 'country_code_phone=0', 'custom_fields=[]',
                'individual_tickets=0', 'individual_ticket_fields=0', 'terms_url=', 'ticket_notes=',
                'sell_after_start=0', 'show_unavailable_tickets=0', 'expire_unpaid_tickets=0',
            ], $this->rowsPosted($browser));
            $this->assertSame(__('messages.none'), $this->rowSummary($browser, 'checkout'));

            // The phone: asked, then required and with its country code; off again clears both.
            $this->press($browser, 'label[for="ask_phone_checkbox"]');
            $this->press($browser, '#require_phone_checkbox');
            $this->press($browser, '#country_code_phone_checkbox');
            $this->assertSame(['ask_phone=1', 'require_phone=1', 'country_code_phone=1'], array_values(array_filter($this->rowsPosted($browser), fn ($p) => str_contains($p, 'phone'))));
            $this->press($browser, 'label[for="ask_phone_checkbox"]');
            $this->assertSame(['ask_phone=0', 'require_phone=0', 'country_code_phone=0'], array_values(array_filter($this->rowsPosted($browser), fn ($p) => str_contains($p, 'phone'))));
            $this->assertFalse($this->displayed($browser, '#require_phone_checkbox'));
            $this->press($browser, 'label[for="ask_phone_checkbox"]');
            $this->press($browser, '#require_phone_checkbox');

            // Donations: three amounts, any amount, a line. Paid at the door here, so the row says a
            // gateway is needed, and its button opens Payment.
            $this->press($browser, 'label[for="donations_enabled_checkbox"]');
            $this->assertSame(['', '', ''], $this->values($browser, 'input[name="donation_amounts[]"]'));
            $this->assertSame(['5', '10', '20'], $browser->script('return Array.prototype.map.call(document.querySelectorAll("input[name=\'donation_amounts[]\']"), function (el) { return el.placeholder; });')[0]);
            $this->typeIn($browser, 'input[name="donation_amounts[]"]:nth-of-type(1)', '4');
            $this->typeIn($browser, 'input[name="donation_amounts[]"]:nth-of-type(2)', '8');
            $this->typeIn($browser, 'input[name="donation_amounts[]"]:nth-of-type(3)', '15');
            // Any amount is offered unless switched off: off, then on again.
            $this->press($browser, 'label[for="donation_custom_checkbox"]');
            $this->assertSame(['donation_custom=0'], array_values(array_filter($this->rowsPosted($browser), fn ($p) => str_starts_with($p, 'donation_custom='))));
            $this->press($browser, 'label[for="donation_custom_checkbox"]');
            $this->typeIn($browser, '#donation_line', 'Keep the lights on');
            $this->pressWords($browser, self::CHECKOUT, __('messages.payment'));
            $this->assertSame('payment', $browser->script('return window.vueApp.activeTicketTab;')[0]);
            $this->press($browser, '.ticket-tab[data-tab="checkout"]');

            // Three questions: one removed, one a list with its options, the first required, then
            // the last dragged to the top.
            $this->pressWords($browser, self::CHECKOUT, '+ '.__('messages.add_field'));
            $this->pressWords($browser, self::CHECKOUT, '+ '.__('messages.add_field'));
            $this->pressWords($browser, self::CHECKOUT, '+ '.__('messages.add_field'));
            $this->typeIn($browser, $this->question(1).' .grid input', 'Company');
            $this->typeIn($browser, $this->question(2).' .grid input', 'Dropped');
            $this->typeIn($browser, $this->question(3).' .grid input', 'Diet');
            // Typed, as a person picks from a list: "Date" comes before "Dropdown".
            $browser->keys($this->question(3).' select', 'dro');
            $browser->pause(200);
            $this->typeIn($browser, $this->question(3).' .mt-2 input[type=text]', 'Meat, Veg');
            $this->press($browser, $this->question(1).' input[type=checkbox]');
            $this->pressWords($browser, $this->question(2), __('messages.remove'));
            $this->assertSame([
                ['name' => 'Company', 'type' => 'string', 'required' => true, 'index' => 1],
                ['name' => 'Diet', 'type' => 'dropdown', 'options' => 'Meat, Veg', 'required' => false, 'index' => 3],
            ], array_map(fn ($q) => array_diff_key($q, ['name_en' => 1]), $this->postedQuestions($browser)));
            $this->assertSame([true, true], [$this->displayed($browser, $this->question(1).' .custom-field-drag-handle'), $this->displayed($browser, $this->question(2).' .custom-field-drag-handle')], 'two questions can be dragged');
            $this->dragQuestion($browser, 2, 1);
            $this->assertSame(['Diet', 'Company'], array_column($this->postedQuestions($browser), 'name'), 'sent in the order dropped');
            $this->assertSame(['Diet', 'Company'], $this->values($browser, '#event-custom-fields-sortable > div .grid > div:first-child input'), 'drawn in the order dropped');

            // One ticket each, with their own questions.
            $this->assertFalse($this->displayed($browser, 'label[for="individual_ticket_fields_checkbox"]'), 'their questions only once each has a ticket');
            $this->press($browser, 'label[for="individual_tickets_checkbox"]');
            $this->assertTrue($this->displayed($browser, '#individual_ticket_fields_checkbox'));
            $this->press($browser, 'label[for="individual_ticket_fields_checkbox"]');

            $this->typeIn($browser, '#terms_url', 'https://example.com/terms');
            $this->typeInNotes($browser, 'Doors at seven.');

            $this->assertSame([
                'donations_enabled=1', 'donation_custom=1', 'donation_amounts[]=4', 'donation_amounts[]=8', 'donation_amounts[]=15', 'donation_line=Keep the lights on',
                'ask_phone=1', 'require_phone=1', 'country_code_phone=0',
            ], array_slice($this->rowsPosted($browser), 0, 9));
            $this->assertSame(['individual_tickets=1', 'individual_ticket_fields=1', 'terms_url=https://example.com/terms'], array_slice($this->rowsPosted($browser), 10, 3));
            $this->assertSame(implode(', ', [
                __('messages.summary_phone_number'), __('messages.donations'), __('messages.checkout_custom_fields'),
                __('messages.individual_tickets'), __('messages.summary_terms'), __('messages.ticket_notes'),
            ]), $this->rowSummary($browser, 'checkout'));
            $this->assertTrue($browser->script('return window.vueApp.isDirty;')[0]);

            $this->save($browser);
        });

        $saved = $event->fresh();
        $this->assertSame([true, true, false], [$saved->ask_phone, $saved->require_phone, $saved->country_code_phone]);
        $this->assertSame([true, true, 'Keep the lights on'], [$saved->donations_enabled, $saved->donation_custom, $saved->donation_line]);
        $this->assertEquals([4, 8, 15], $saved->donation_amounts);
        $this->assertSame(['Diet', 'Company'], array_column($this->questions($saved->custom_fields), 'name'));
        $this->assertSame([true, true], [$saved->individual_tickets, $saved->individual_ticket_fields]);
        $this->assertSame('https://example.com/terms', $saved->terms_url);
        $this->assertStringContainsString('Doors at seven.', (string) $saved->ticket_notes);

        // Opened again, the row is drawn from what was saved.
        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'checkout');
            $drawn = $browser->script('return {
                switches: ["ask_phone_checkbox", "donations_enabled_checkbox", "donation_custom_checkbox", "individual_tickets_checkbox", "individual_ticket_fields_checkbox"].map(function (id) { return document.getElementById(id).checked; }),
                required: document.getElementById("require_phone_checkbox").checked,
                line: document.getElementById("donation_line").value,
                terms: document.getElementById("terms_url").value,
            };')[0];
            $this->assertSame([[true, true, true, true, true], true, 'Keep the lights on', 'https://example.com/terms'], [$drawn['switches'], $drawn['required'], $drawn['line'], $drawn['terms']]);
            $this->assertSame(['4', '8', '15'], $this->values($browser, 'input[name="donation_amounts[]"]'));
            $this->assertSame(['Diet', 'Company'], $this->values($browser, '#event-custom-fields-sortable > div .grid > div:first-child input'));
            $this->assertSame('Meat,Veg', $this->values($browser, $this->question(1).' .mt-2 input[type=text]')[0]);
            $this->assertStringContainsString('Doors at seven.', (string) $this->notesText($browser));
            $this->assertFalse($browser->script('return window.vueApp.isDirty;')[0], 'opening the row changes nothing');
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /** Sales rules pressed by hand: the two switches, and unpaid tickets expiring after the hours typed. */
    public function test_sales_rules_pressed_are_what_is_saved(): void
    {
        $event = $this->checkoutEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'sales_rules');
            $this->assertSame(__('messages.none'), $this->rowSummary($browser, 'sales_rules'));
            $this->assertStringContainsString(__('messages.sales_dates_on_ticket_types', ['button' => __('messages.add_sales_dates')]), $this->text($browser, self::RULES), 'the row says where the sales dates are');
            $this->assertFalse($this->displayed($browser, '#expire_unpaid_tickets'));

            $this->press($browser, 'label[for="sell_after_start_checkbox"]');
            $this->press($browser, 'label[for="show_unavailable_tickets_checkbox"]');
            $this->press($browser, 'label[for="expire_unpaid_tickets_checkbox"]');
            $this->assertSame(['24'], $this->values($browser, '#expire_unpaid_tickets'), 'a day to start with');
            $this->retype($browser, '#expire_unpaid_tickets', '6');
            $this->assertSame(['sell_after_start=1', 'show_unavailable_tickets=1', 'expire_unpaid_tickets=6'], array_slice($this->rowsPosted($browser), -3));
            $this->assertSame(implode(', ', [__('messages.summary_sales_after_start'), __('messages.summary_unavailable_shown'), __('messages.summary_unpaid_expire')]), $this->rowSummary($browser, 'sales_rules'));

            // Off, the hours go, and 0 is sent; on again, a day.
            $this->press($browser, 'label[for="expire_unpaid_tickets_checkbox"]');
            $this->assertSame(['expire_unpaid_tickets=0'], array_slice($this->rowsPosted($browser), -1));
            $this->press($browser, 'label[for="expire_unpaid_tickets_checkbox"]');
            $this->assertSame(['24'], $this->values($browser, '#expire_unpaid_tickets'));
            $this->retype($browser, '#expire_unpaid_tickets', '12');
            $this->press($browser, 'label[for="show_unavailable_tickets_checkbox"]');

            $this->save($browser);
        });

        $saved = $event->fresh();
        $this->assertSame([true, false, 12], [$saved->sell_after_start, $saved->show_unavailable_tickets, (int) $saved->expire_unpaid_tickets]);

        // A free ticket, or one with no limit, never expires: the switch is not on the row, and nothing is sent for it.
        Ticket::where('event_id', $event->id)->update(['quantity' => null]);
        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'sales_rules');
            $this->assertSame([true, false], [$this->displayed($browser, 'label[for="sell_after_start_checkbox"]'), $this->displayed($browser, 'label[for="expire_unpaid_tickets_checkbox"]')]);
            $this->assertSame(['sell_after_start=1', 'show_unavailable_tickets=0'], array_slice($this->rowsPosted($browser), -2));
            $this->assertSame(__('messages.summary_sales_after_start'), $this->rowSummary($browser, 'sales_rules'));
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /** Free registration: the row is the Registration form, Sales rules is not offered, donations say why not. */
    public function test_the_registration_form_of_free_registration_is_what_is_saved(): void
    {
        $event = $this->makeEvent(['rsvp_enabled' => true, 'rsvp_limit' => 40]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'checkout');
            $this->assertSame(__('messages.ticket_row_registration_form'), $this->text($browser, '.event-subrow[data-tab=checkout] .event-row-title'));
            $this->assertFalse($this->displayed($browser, '.event-subrow[data-tab=sales_rules]'));
            $this->assertStringContainsString(__('messages.donations_need_tickets'), $this->text($browser, self::CHECKOUT));
            $this->assertFalse($this->displayed($browser, '#terms_url'));
            $this->assertFalse($this->displayed($browser, 'label[for="donations_enabled_checkbox"]'), 'no donations on free registration');
            $this->assertSame(__('messages.registration_notes'), trim(str_replace(__('messages.label_optional_suffix'), '', $this->text($browser, self::CHECKOUT.' label[for=ticket_notes]:not([style*="none"])'))));

            $this->press($browser, 'label[for="ask_phone_checkbox"]');
            $this->pressWords($browser, self::CHECKOUT, '+ '.__('messages.add_field'));
            $this->typeIn($browser, $this->question(1).' .grid input', 'Seat preference');
            $this->assertFalse($this->displayed($browser, $this->question(1).' .custom-field-drag-handle'), 'one question has nothing to be dragged past');
            $this->press($browser, 'label[for="individual_tickets_checkbox"]');
            $this->typeInNotes($browser, 'Bring a friend.');
            $this->assertSame(implode(', ', [__('messages.summary_phone_number'), __('messages.checkout_custom_fields'), __('messages.individual_tickets'), __('messages.registration_notes')]), $this->rowSummary($browser, 'checkout'));
            $this->assertSame(['ask_phone=1', 'require_phone=0', 'country_code_phone=0'], array_slice($this->rowsPosted($browser), 0, 3), 'no donation fields on free registration');

            $this->save($browser);
        });

        $saved = $event->fresh();
        $this->assertSame([true, true], [$saved->ask_phone, $saved->individual_tickets]);
        $this->assertSame(['Seat preference'], array_column($this->questions($saved->custom_fields), 'name'));
        $this->assertStringContainsString('Bring a friend.', (string) $saved->ticket_notes);
    }

    /** Both rows typed, then refused by the server: everything comes back as it was typed. */
    public function test_checkout_and_sales_rules_typed_before_a_refused_save_come_back(): void
    {
        $event = $this->checkoutEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'checkout');
            $this->press($browser, 'label[for="ask_phone_checkbox"]');
            $this->press($browser, '#country_code_phone_checkbox');
            $this->press($browser, 'label[for="donations_enabled_checkbox"]');
            $this->typeIn($browser, 'input[name="donation_amounts[]"]:nth-of-type(2)', '9');
            $this->typeIn($browser, '#donation_line', 'Thanks');
            $this->pressWords($browser, self::CHECKOUT, '+ '.__('messages.add_field'));
            $this->typeIn($browser, $this->question(1).' .grid input', 'Company');
            $this->press($browser, $this->question(1).' input[type=checkbox]');
            $this->press($browser, 'label[for="individual_tickets_checkbox"]');
            $this->typeIn($browser, '#terms_url', 'https://example.com/t');
            $this->press($browser, '.ticket-tab[data-tab="sales_rules"]');
            $this->press($browser, 'label[for="sell_after_start_checkbox"]');
            $this->press($browser, 'label[for="expire_unpaid_tickets_checkbox"]');
            $this->retype($browser, '#expire_unpaid_tickets', '3');
            $typed = $this->rowsPosted($browser);

            $this->refuseOverTheName($browser);

            $this->assertSame($typed, $this->rowsPosted($browser));
            $browser->script('window.showEventSection("section-tickets");');
            $browser->pause(300);
            $this->press($browser, '.ticket-tab[data-tab="checkout"]');
            $this->assertSame([true, false, true, true], $browser->script('return ["ask_phone_checkbox", "require_phone_checkbox", "donations_enabled_checkbox", "individual_tickets_checkbox"].map(function (id) { return document.getElementById(id).checked; });')[0]);
            $this->assertSame(['', '9', ''], $this->values($browser, 'input[name="donation_amounts[]"]'));
            $this->assertSame(['Company'], $this->values($browser, '#event-custom-fields-sortable > div .grid > div:first-child input'));
            $this->press($browser, '.ticket-tab[data-tab="sales_rules"]');
            $this->assertSame(['3'], $this->values($browser, '#expire_unpaid_tickets'));

            $this->save($browser);
        });

        $saved = $event->fresh();
        $this->assertSame([true, true, true, 3, 'https://example.com/t'], [$saved->ask_phone, $saved->donations_enabled, $saved->sell_after_start, (int) $saved->expire_unpaid_tickets, $saved->terms_url]);
        $this->assertSame([['name' => 'Company', 'type' => 'string', 'required' => true, 'index' => 1]], array_map(fn ($q) => array_diff_key($q, ['name_en' => 1]), $this->questions($saved->custom_fields)));
    }

    /**
     * Tickets off ("Not needed"): the donation fields, which sit in a fieldset disabled while
     * tickets are off, are not sent, and Sales rules is not on screen; on again, both are back.
     */
    public function test_checkout_and_sales_rules_with_tickets_off(): void
    {
        $event = $this->checkoutEvent(['donations_enabled' => true, 'donation_custom' => false, 'donation_line' => 'Kept']);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'checkout');
            $this->assertSame([true, false], $browser->script('return [document.getElementById("donations_enabled_checkbox").checked, document.getElementById("donation_custom_checkbox").checked];')[0], 'drawn as stored');
            $this->press($browser, '.ticket-tab[data-tab="sales_rules"]');
            $this->assertTrue($this->displayed($browser, self::RULES));
            $this->press($browser, '#ticket_choice_none');
            $this->assertFalse($this->displayed($browser, self::RULES), 'the row it was open on is gone, and so is its body');
            $this->assertSame([], array_values(array_filter($this->rowsPosted($browser), fn ($p) => str_starts_with($p, 'donation'))), 'no donation field is sent');
            $this->press($browser, '#ticket_choice_tickets');
            $this->assertSame(['donations_enabled=1', 'donation_custom=0', 'donation_line=Kept'], array_values(array_filter($this->rowsPosted($browser), fn ($p) => str_starts_with($p, 'donation') && ! str_starts_with($p, 'donation_amounts'))));
            // Free registration keeps the rows on screen, and Sales rules is not one of them.
            if ($browser->script('return window.vueApp.activeTicketTab;')[0] !== 'sales_rules') {
                $this->press($browser, '.ticket-tab[data-tab="sales_rules"]');
            }
            $this->assertTrue($this->displayed($browser, self::RULES));
            $this->press($browser, '#ticket_choice_rsvp');
            $this->assertTrue($this->displayed($browser, '.event-subrow[data-tab=checkout]'));
            $this->assertFalse($this->displayed($browser, self::RULES), 'no Sales rules on free registration');
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /** A pass is one per order: while a type is one, Individual tickets is drawn off, locked, says why and sends 0. */
    public function test_a_pass_turns_individual_tickets_off_in_checkout(): void
    {
        $event = $this->checkoutEvent(['individual_tickets' => true]);
        Ticket::where('event_id', $event->id)->update(['is_pass' => true, 'pass_usage_type' => 'total', 'pass_max_uses' => 5]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'checkout');
            $this->assertSame([false, true], $browser->script('var box = document.getElementById("individual_tickets_checkbox"); return [box.checked, box.disabled];')[0]);
            $this->assertTrue($this->displayed($browser, '[data-individual-tickets-pass-note]'));
            $this->assertFalse($this->displayed($browser, 'label[for="individual_ticket_fields_checkbox"]'));
            $this->assertSame(['individual_tickets=0'], array_values(array_filter($this->rowsPosted($browser), fn ($p) => str_starts_with($p, 'individual_tickets='))));
            $this->assertStringNotContainsString(__('messages.individual_tickets'), $this->rowSummary($browser, 'checkout'));
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /**
     * A saved event's questions can be dragged as soon as the row opens, before anything on it has
     * changed; and donations paid through an online gateway need no note about one.
     */
    public function test_checkout_as_saved_drags_its_questions_and_takes_donations_online(): void
    {
        $event = $this->checkoutEvent(['payment_method' => 'stripe', 'donations_enabled' => true, 'custom_fields' => [
            'field1' => ['name' => 'Company', 'type' => 'string', 'required' => false, 'index' => 1],
            'field2' => ['name' => 'Size', 'type' => 'string', 'required' => false, 'index' => 2],
        ]]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'checkout');
            $this->assertTrue($this->displayed($browser, 'input[name="donation_amounts[]"]'));
            $this->assertFalse($this->displayed($browser, self::CHECKOUT.' .bg-amber-50'), 'Stripe takes donations');
            $this->dragQuestion($browser, 2, 1);
            $this->assertSame(['Size', 'Company'], array_column($this->postedQuestions($browser), 'name'));
            $this->assertSame(['Size', 'Company'], $this->values($browser, '#event-custom-fields-sortable > div .grid > div:first-child input'));
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /** A question with no name holds the save, opens the Checkout row and marks the field. */
    public function test_a_question_with_no_name_opens_the_checkout_row(): void
    {
        $event = $this->checkoutEvent(['custom_fields' => ['field1' => ['name' => 'Company', 'type' => 'string', 'required' => false, 'index' => 1]]]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'checkout');
            $this->assertFalse($browser->script('return window.vueApp.isDirty;')[0]);
            $this->pressWords($browser, self::CHECKOUT, '+ '.__('messages.add_field'));
            $this->assertSame([true, true], $browser->script('return [window.vueApp.isDirty, !! window.vueApp.sectionDirty["section-tickets"]];')[0], 'a question added by its button is a change');
            $this->press($browser, '.ticket-tab[data-tab="promo_codes"]');
            $browser->script('window.__alerted = null; window.alert = function (text) { window.__alerted = text; };');
            $this->saveHeld($browser);
            $this->assertSame('checkout', $browser->script('return window.vueApp.activeTicketTab;')[0]);
            $this->assertTrue($this->displayed($browser, $this->question(2)));
            $this->assertTrue($browser->script('return document.querySelector('.json_encode($this->question(2).' .grid input').').classList.contains("border-red-500");')[0]);
            $this->assertSame(['Company', ''], $this->values($browser, '#event-custom-fields-sortable > div .grid > div:first-child input'));
            $this->assertNotNull($browser->script('return window.__alerted;')[0]);
            $this->assertSame([false, true], $browser->script('var name = document.querySelector('.json_encode($this->question(2).' .grid input').'); return [name.checkValidity(), document.querySelector('.json_encode($this->question(1).' .grid input').').checkValidity()];')[0], 'the browser holds a question with no name too');
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /** A schedule not in English asks for each question's English name too, and sends it. */
    public function test_a_question_on_a_schedule_not_in_english_has_its_english_name(): void
    {
        $this->talent->language_code = 'es';
        $this->talent->save();
        $event = $this->checkoutEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'checkout');
            $this->pressWords($browser, self::CHECKOUT, '+ '.__('messages.add_field'));
            $this->typeIn($browser, $this->question(1).' .grid input', 'Empresa');
            $this->typeIn($browser, $this->question(1).' > .flex-1 > .mt-2 input[type=text]', 'Company');
            $this->assertSame([['name' => 'Empresa', 'name_en' => 'Company', 'type' => 'string', 'required' => false, 'index' => 1]], $this->postedQuestions($browser));

            $this->save($browser);
        });

        $this->assertSame([['name' => 'Empresa', 'name_en' => 'Company', 'type' => 'string', 'required' => false, 'index' => 1]], $this->questions($event->fresh()->custom_fields));
    }

    /** A preset's checkout and sales rules take the rows' place. */
    public function test_a_preset_fills_checkout_and_sales_rules(): void
    {
        $event = $this->checkoutEvent();
        $preset = TicketPreset::create(['role_id' => $this->talent->id, 'name' => 'Gala', 'kind' => 'tickets', 'is_default' => false, 'sort_order' => 0, 'settings' => [
            'currency_code' => 'USD', 'payment_method' => 'cash',
            'tickets' => [['type' => 'Seat', 'price' => 40, 'quantity' => 80]],
            'ask_phone' => true, 'require_phone' => true, 'individual_tickets' => true, 'sell_after_start' => true, 'expire_unpaid_tickets' => 5,
            'terms_url' => 'https://example.com/gala-terms', 'ticket_notes' => 'Black tie.',
            'custom_fields' => ['f1' => ['name' => 'Table', 'type' => 'string', 'required' => true, 'index' => 1]],
        ]]);

        $this->browse(function (Browser $browser) use ($event, $preset) {
            $this->open($browser, $event, '#section-tickets');
            $browser->script('window.confirm = function () { return true; };');
            $this->press($browser, '[data-preset-chip="'.$preset->encodeId().'"]');
            $browser->pause(600);
            $this->assertSame([
                'donations_enabled=0', 'donation_custom=1', 'ask_phone=1', 'require_phone=1', 'country_code_phone=0',
                'custom_fields='.json_encode([['name' => 'Table', 'type' => 'string', 'required' => true, 'index' => 1]]),
                'individual_tickets=1', 'individual_ticket_fields=0', 'terms_url=https://example.com/gala-terms', 'ticket_notes=Black tie.',
                'sell_after_start=1', 'show_unavailable_tickets=0', 'expire_unpaid_tickets=5',
            ], $this->rowsPosted($browser));
            $this->press($browser, '.ticket-tab[data-tab="checkout"]');
            $this->assertSame(['Table'], $this->values($browser, '#event-custom-fields-sortable > div .grid > div:first-child input'));
            $this->assertSame('Black tie.', $this->notesText($browser));
            $this->press($browser, '.ticket-tab[data-tab="sales_rules"]');
            $this->assertSame(['5'], $this->values($browser, '#expire_unpaid_tickets'));

            $this->save($browser);
        });

        $saved = $event->fresh();
        $this->assertSame([true, true, true, 5, 'https://example.com/gala-terms'], [$saved->ask_phone, $saved->individual_tickets, $saved->sell_after_start, (int) $saved->expire_unpaid_tickets, $saved->terms_url]);
        $this->assertSame(['Table'], array_column($this->questions($saved->custom_fields), 'name'));
    }

    // ------------------------------------------------------------ Payment, and Tickets elsewhere

    private const PAYMENT = '[data-ticket-pane="payment"]';

    private const ELSEWHERE = '#section-tickets fieldset.event-fieldset';

    /** The names the Payment row posts, in the order the form sends them. */
    private const PAYMENT_FIELDS = [
        'payment_method', 'ticket_currency_code', 'payment_instructions',
        'installments_enabled', 'installment_count', 'installment_final_days_before', 'installment_min_order_amount',
    ];

    /** The names "Tickets elsewhere" posts (its currency is the Payment row's field too). */
    private const ELSEWHERE_FIELDS = ['registration_url', 'ticket_price', 'ticket_price_max', 'coupon_code', 'coupon_discount_type', 'coupon_discount'];

    /** The owner's own payment link and a PayPal account in test mode: with cash, three methods. */
    private function connectGateways(): void
    {
        $this->owner->forceFill([
            'payment_url' => 'https://pay.example.com/jazz',
            'paypal_client_id' => 'AaBbCc-client-id', 'paypal_client_secret' => 'super-secret', 'paypal_sandbox' => true,
        ])->save();
    }

    /** What the form would send for these names, in order. */
    private function postedOf(Browser $browser, array $names): array
    {
        return $browser->script('
            var names = '.json_encode($names).';
            return Array.from(new FormData(document.getElementById("edit-form"))).filter(function (pair) {
                return names.indexOf(pair[0]) !== -1;
            }).map(function (pair) { return pair[0] + "=" + pair[1]; });
        ')[0];
    }

    /** The payment method's choices, value => what it says. */
    private function methodOptions(Browser $browser): ?array
    {
        return $browser->script('var s = document.getElementById("payment_method"); if (! s) return null; var o = {}; Array.prototype.forEach.call(s.options, function (opt) { o[opt.value] = opt.textContent.replace(/\s+/g, " ").trim(); }); return o;')[0];
    }

    /**
     * Picked from a list as a person types into it. Waited out after, or the browser's type-ahead
     * (about a second) runs the next letters on from these.
     */
    private function typeInList(Browser $browser, string $selector, string $typed): void
    {
        $browser->keys($selector, $typed);
        $browser->pause(1200);
    }

    /** A leaf inside $scope that says exactly $words, on screen. */
    private function says(Browser $browser, string $scope, string $words): bool
    {
        return (bool) $browser->script('
            return Array.prototype.some.call(document.querySelectorAll('.json_encode($scope.' *').'), function (el) {
                return el.children.length === 0 && el.offsetParent !== null && el.textContent.replace(/\s+/g, " ").trim() === '.json_encode($words).';
            });
        ')[0];
    }

    /** A currency picked from its searchable list (public/js/searchable-select.js): typed, then Enter. */
    private function pickCurrency(Browser $browser, string $scope, string $typed): void
    {
        // Focused by script: a click lands on its Clear button where the box is narrow.
        $input = $scope.' input[role=combobox]';
        $this->center($browser, $input);
        $browser->script('var el = document.querySelector('.json_encode($input).'); el.focus(); el.select();');
        $browser->driver->getKeyboard()->sendKeys($typed);
        $browser->pause(300);
        $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::ENTER);
        $browser->pause(300);
    }

    private function instructionsText(Browser $browser): ?string
    {
        return $browser->script('var cm = document.querySelector('.json_encode(self::PAYMENT.' .CodeMirror').'); return cm ? cm.CodeMirror.getValue() : null;')[0];
    }

    private function typeInInstructions(Browser $browser, string $text): void
    {
        $this->center($browser, self::PAYMENT.' .CodeMirror');
        $browser->click(self::PAYMENT.' .CodeMirror');
        $browser->script('var cm = document.querySelector('.json_encode(self::PAYMENT.' .CodeMirror').').CodeMirror; cm.focus(); cm.setCursor(cm.lineCount(), 0);');
        $browser->driver->getKeyboard()->sendKeys($text);
        $browser->pause(250);
    }

    /** What the installments' preview says, and whether it says it as a warning. */
    private function installmentPreview(Browser $browser): array
    {
        return $browser->script('
            var box = document.getElementById("installment_count");
            box = box ? box.closest(".mt-4").querySelector(":scope > .pl-4.mt-4") : null;
            if (! box) return null;
            var warn = box.querySelector(".bg-amber-50");
            return [box.innerText.replace(/\s+/g, " ").trim(), !! warn && warn.offsetParent !== null];
        ')[0];
    }

    /**
     * The Payment row picked and typed by hand: the method from its list (cash, the owner's own
     * payment link, PayPal in test mode, which says so), the currency from its searchable list,
     * the instructions in their editor. Sent as shown, saved as sent, drawn again from what was saved.
     */
    public function test_the_payment_row_picked_and_typed_is_what_is_saved(): void
    {
        $this->connectGateways();
        $event = $this->sellingEvent();
        $gateways = payment_gateways();
        $owner = $this->owner->fresh();
        $paypal = $gateways->get('paypal')->label($owner);

        $this->browse(function (Browser $browser) use ($event, $gateways, $owner, $paypal) {
            $this->openTicketRow($browser, $event, 'payment');

            $this->assertSame([
                'cash' => __('messages.cash'),
                'payment_url' => $gateways->get('payment_url')->label($owner),
                'paypal' => $paypal,
            ], $this->methodOptions($browser));
            $this->assertSame(['payment_method=cash', 'ticket_currency_code=USD', 'payment_instructions=', 'installments_enabled=0'], $this->postedOf($browser, self::PAYMENT_FIELDS));
            $this->assertSame(__('messages.cash').' · USD', $this->rowSummary($browser, 'payment'));
            $this->assertSame([true, true], $browser->script('return [document.getElementById("payment_method").required, document.getElementById("ticket_currency_code").required];')[0], 'both are asked for while tickets are sold');
            $this->assertSame(['──────────', true], $browser->script('var o = document.getElementById("ticket_currency_code").options[2]; return [o.textContent.trim(), o.disabled];')[0], 'the line under the two most used is not a currency');
            $this->assertSame(content_dir($this->talent), $browser->attribute('#payment_instructions', 'data-content-dir'));
            $this->assertTrue($this->says($browser, self::PAYMENT, __('messages.payment_instructions_help')));
            $this->assertTrue($this->displayed($browser, self::PAYMENT.' .CodeMirror'), 'cash is paid as the instructions say');
            $this->assertFalse($this->displayed($browser, '#installments_enabled'), 'installments are Stripe\'s');
            $this->assertFalse($this->says($browser, self::PAYMENT, __('messages.paypal_test_mode_warning')));
            $this->assertFalse($this->says($browser, self::PAYMENT, __('messages.connect_stripe_to_get_paid')), 'connected, so no setup card');
            $links = $browser->script('return Array.prototype.map.call(document.querySelectorAll('.json_encode(self::PAYMENT.' a[href*="#section-payment-methods"]').'), function (a) { return [a.getAttribute("href"), a.getAttribute("target"), a.textContent.replace(/\s+/g, " ").trim(), a.offsetParent !== null]; });')[0];
            $this->assertSame([[route('profile.edit').'#section-payment-methods', '_blank', __('messages.manage_payment_methods'), true]], $links);

            $this->typeInInstructions($browser, 'Pay at the door.');
            $this->assertStringContainsString('Pay at the door.', (string) $browser->script('return window.vueApp.event.payment_instructions;')[0]);
            $this->assertTrue($browser->script('return window.vueApp.isDirty;')[0]);

            // Picked from the list, as a person types into it.
            $this->typeInList($browser, '#payment_method', 'payp');
            $this->assertSame('paypal', $browser->script('return window.vueApp.event.payment_method;')[0]);
            $this->assertTrue($this->says($browser, self::PAYMENT, __('messages.paypal_test_mode_warning')), 'PayPal in test mode says so');
            $this->assertFalse($this->displayed($browser, self::PAYMENT.' .CodeMirror'), 'PayPal is paid online');
            $this->assertSame($paypal.' · USD', $this->rowSummary($browser, 'payment'));
            $this->typeInList($browser, '#payment_method', 'payme');
            $this->assertSame('payment_url', $browser->script('return window.vueApp.event.payment_method;')[0]);
            $this->assertFalse($this->says($browser, self::PAYMENT, __('messages.paypal_test_mode_warning')));
            $this->typeInList($browser, '#payment_method', 'payp');

            $this->pickCurrency($browser, self::PAYMENT, 'EUR - ');
            $this->assertSame('EUR', $browser->script('return window.vueApp.event.ticket_currency_code;')[0]);
            $this->assertSame('EUR - Euro', $browser->script('return document.querySelector('.json_encode(self::PAYMENT.' input[role=combobox]').').value;')[0]);
            $posted = $this->postedOf($browser, self::PAYMENT_FIELDS);
            $this->assertSame(['payment_method=paypal', 'ticket_currency_code=EUR', 'installments_enabled=0'], array_values(array_filter($posted, fn ($p) => ! str_starts_with($p, 'payment_instructions='))), 'one currency is sent: the one under "Tickets elsewhere" is switched off');
            $this->assertSame($paypal.' · EUR', $this->rowSummary($browser, 'payment'));

            $this->save($browser);
        });

        $saved = $event->fresh();
        $this->assertSame(['paypal', 'EUR'], [$saved->payment_method, $saved->ticket_currency_code]);
        $this->assertStringContainsString('Pay at the door.', (string) $saved->payment_instructions);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'payment');
            $this->assertSame('paypal', $browser->script('return document.getElementById("payment_method").value;')[0]);
            $this->assertSame('EUR - Euro', $browser->script('return document.querySelector('.json_encode(self::PAYMENT.' input[role=combobox]').').value;')[0]);
            $this->assertTrue($this->says($browser, self::PAYMENT, __('messages.paypal_test_mode_warning')));
            $this->assertStringContainsString('Pay at the door.', (string) $this->instructionsText($browser));
            $this->assertFalse($browser->script('return window.vueApp.isDirty;')[0], 'opening the row changes nothing');
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /**
     * Installments, Stripe's alone. Dusk has no Stripe account, so the event is one saved on Stripe
     * that this owner can no longer offer: its method is still drawn (marked so) and chosen, and the
     * switch, the three fields and the live preview are the ones a Stripe seller has.
     */
    public function test_installments_switched_on_typed_and_off_are_what_is_saved(): void
    {
        $event = $this->sellingEvent();
        $event->forceFill(['payment_method' => 'stripe', 'starts_at' => Carbon::now()->addDays(400)->setTime(18, 0)->format('Y-m-d H:i:s')])->save();
        // The dates as the page writes them: month by month from today, and the event's own day, in UTC.
        $day = fn (Carbon $date) => $date->format('M j, Y');
        $preview = strtr(__('messages.installment_preview'), [':first' => __('messages.due_today'), ':count' => 5, ':last' => $day(Carbon::now('UTC')->addMonthsNoOverflow(5))]);
        $tooLate = strtr(__('messages.installments_does_not_fit'), [':count' => 12, ':last' => $day(Carbon::now('UTC')->addMonthsNoOverflow(11)), ':event' => $day(Carbon::parse($event->fresh()->starts_at, 'UTC'))]);

        $this->browse(function (Browser $browser) use ($event, $preview, $tooLate) {
            $this->openTicketRow($browser, $event, 'payment');

            $this->assertSame(['cash' => __('messages.cash'), 'stripe' => 'Stripe - '.__('messages.payment_method_unavailable')], $this->methodOptions($browser));
            $this->assertSame('stripe', $browser->script('return document.getElementById("payment_method").value;')[0]);
            $this->assertFalse($this->displayed($browser, self::PAYMENT.' .CodeMirror'), 'Stripe is paid online');
            $this->assertTrue($this->displayed($browser, '#installments_enabled'));
            $this->assertSame('false', $browser->attribute('#installments_enabled', 'aria-checked'));
            $this->assertSame(__('messages.installments_label'), $this->text($browser, 'label[for="installments_enabled"]'), 'on a Pro schedule, with no lock');
            $this->assertSame(['installments_enabled=0'], array_values(array_filter($this->postedOf($browser, self::PAYMENT_FIELDS), fn ($p) => str_starts_with($p, 'install'))));

            $this->press($browser, '#installments_enabled');
            $this->assertSame('true', $browser->attribute('#installments_enabled', 'aria-checked'));
            $this->assertSame(['installments_enabled=1', 'installment_count=4', 'installment_final_days_before=14', 'installment_min_order_amount='], array_values(array_filter($this->postedOf($browser, self::PAYMENT_FIELDS), fn ($p) => str_starts_with($p, 'install'))));
            $this->assertTrue($browser->script('return window.vueApp.isDirty;')[0]);

            $this->typeInList($browser, '#installment_count', '6');
            $this->retype($browser, '#installment_final_days_before', '30');
            $this->retype($browser, '#installment_min_order_amount', '50');
            [$text, $warns] = $this->installmentPreview($browser);
            $this->assertSame($preview, $text, 'six payments: today, then five more');
            $this->assertFalse($warns);

            // Twelve payments ending a hundred days before the doors open do not fit, and it says so.
            $this->typeInList($browser, '#installment_count', '12');
            $this->retype($browser, '#installment_final_days_before', '100');
            [$text, $warns] = $this->installmentPreview($browser);
            $this->assertSame($tooLate, $text);
            $this->assertTrue($warns);
            $this->typeInList($browser, '#installment_count', '6');
            $this->retype($browser, '#installment_final_days_before', '30');

            $this->assertSame(['installments_enabled=1', 'installment_count=6', 'installment_final_days_before=30', 'installment_min_order_amount=50'], array_values(array_filter($this->postedOf($browser, self::PAYMENT_FIELDS), fn ($p) => str_starts_with($p, 'install'))));
            $this->save($browser);
        });

        $saved = $event->fresh();
        $this->assertSame([true, 6, 30, 50.0], [(bool) $saved->installments_enabled, (int) $saved->installment_count, (int) $saved->installment_final_days_before, (float) $saved->installment_min_order_amount]);
        $this->assertSame('stripe', $saved->payment_method);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'payment');
            $this->assertSame('true', $browser->attribute('#installments_enabled', 'aria-checked'));
            $this->assertSame([6.0, 30.0, 50.0], array_map('floatval', [$browser->value('#installment_count'), $browser->value('#installment_final_days_before'), $browser->value('#installment_min_order_amount')]));

            $this->press($browser, '#installments_enabled');
            $this->assertFalse($this->displayed($browser, '#installment_count'));
            $this->assertSame(['installments_enabled=0'], array_values(array_filter($this->postedOf($browser, self::PAYMENT_FIELDS), fn ($p) => str_starts_with($p, 'install'))));
            $this->save($browser);
        });

        $this->assertFalse((bool) $event->fresh()->installments_enabled);
    }

    /**
     * What the row says follows what the owner has connected: nothing (a card that says how, its
     * heading dropped while the band above the ticket types says it), a Stripe account still being
     * verified, an account that cannot take this currency (named), and Razorpay with test keys.
     */
    public function test_the_payment_rows_notices_follow_what_the_owner_has_connected(): void
    {
        $event = $this->makeEvent(['tickets_enabled' => true, 'ticket_currency_code' => 'USD', 'payment_method' => 'cash']);
        $ticket = new Ticket;
        $ticket->forceFill(['event_id' => $event->id, 'type' => 'Free', 'price' => 0, 'quantity' => 50])->save();
        $rupees = $this->makeEvent(['slug' => 'rupee-night', 'tickets_enabled' => true, 'ticket_currency_code' => 'INR', 'payment_method' => 'cash']);
        $ticket = new Ticket;
        $ticket->forceFill(['event_id' => $rupees->id, 'type' => 'General', 'price' => 500, 'quantity' => 50])->save();

        $this->browse(function (Browser $browser) use ($event, $rupees) {
            // Nothing connected: the card, and no method to pick.
            $this->openTicketRow($browser, $event, 'payment');
            $this->assertNull($this->methodOptions($browser));
            $this->assertTrue($this->says($browser, self::PAYMENT, __('messages.connect_stripe_to_get_paid')), 'a free ticket raises no band, so the card has its heading');
            $this->assertTrue($this->says($browser, self::PAYMENT, __('messages.connect_stripe_to_get_paid_body')));
            $this->assertTrue($this->says($browser, self::PAYMENT, __('messages.connect_stripe_reload_hint')));
            $links = $browser->script('return Array.prototype.map.call(document.querySelectorAll('.json_encode(self::PAYMENT.' a[href*="#section-payment-methods"]').'), function (a) { return [a.getAttribute("href"), a.getAttribute("target"), a.textContent.replace(/\s+/g, " ").trim()]; });')[0];
            $this->assertSame([
                [route('profile.edit').'#section-payment-methods', '_blank', __('messages.connect_stripe')],
                [route('profile.edit').'#section-payment-methods', '_blank', __('messages.manage_payment_methods')],
            ], $links);
            $this->assertSame(['ticket_currency_code=USD', 'payment_instructions=', 'installments_enabled=0'], $this->postedOf($browser, self::PAYMENT_FIELDS), 'no method is sent');
            // A price typed: the band says it, and the card keeps only the how.
            $this->retype($browser, '#section-tickets [name="tickets[0][price]"]', '15');
            $this->assertFalse($this->says($browser, self::PAYMENT, __('messages.connect_stripe_to_get_paid')));
            $this->assertTrue($this->says($browser, self::PAYMENT, __('messages.connect_stripe_to_get_paid_body')));

            // A payment link and a Stripe account still being verified.
            $this->owner->forceFill(['payment_url' => 'https://pay.example.com/jazz', 'stripe_account_id' => 'acct_test', 'stripe_completed_at' => null])->save();
            $this->openTicketRow($browser, $event, 'payment');
            $this->assertTrue($this->says($browser, self::PAYMENT, __('messages.stripe_verifying')));
            $this->assertFalse($this->says($browser, self::PAYMENT, __('messages.connect_stripe_to_get_paid_body')));
            $this->assertSame(['cash', 'payment_url'], array_keys($this->methodOptions($browser)));

            // Only Razorpay, which takes rupees alone: on a dollar event that is named.
            $this->owner->forceFill(['payment_url' => null, 'stripe_account_id' => null, 'razorpay_key_id' => 'rzp_test_abc123', 'razorpay_key_secret' => 'secret'])->save();
            $this->openTicketRow($browser, $event, 'payment');
            $this->assertTrue($this->says($browser, self::PAYMENT, __('messages.no_payment_method_for_currency', ['currency' => 'USD'])));
            $this->assertTrue($this->says($browser, self::PAYMENT, __('messages.no_payment_method_for_currency_body', ['currency' => 'USD'])));
            $this->assertFalse($this->says($browser, self::PAYMENT, __('messages.stripe_verifying')));
            $this->assertSame(['cash'], array_keys($this->methodOptions($browser)));

            // On a rupee event Razorpay is offered, and says when its keys are test keys.
            $this->openTicketRow($browser, $rupees, 'payment');
            $this->assertSame(['cash', 'razorpay'], array_keys($this->methodOptions($browser)));
            $this->assertFalse($this->says($browser, self::PAYMENT, __('messages.razorpay_test_mode_warning')));
            $this->typeInList($browser, '#payment_method', 'raz');
            $this->assertSame('razorpay', $browser->script('return window.vueApp.event.payment_method;')[0]);
            $this->assertTrue($this->says($browser, self::PAYMENT, __('messages.razorpay_test_mode_warning')));
            $this->assertFalse($this->says($browser, self::PAYMENT, __('messages.no_payment_method_for_currency', ['currency' => 'INR'])));
            $this->typeInList($browser, '#payment_method', 'cas');
            $this->assertFalse($this->says($browser, self::PAYMENT, __('messages.razorpay_test_mode_warning')));
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /**
     * "Tickets elsewhere" typed by hand: the link, a price range with its currency, a coupon worth
     * a percentage. The browser holds the range's two rules. Kept, as hidden fields, while tickets
     * are sold here; "Not needed" empties them all.
     */
    public function test_tickets_elsewhere_typed_is_what_is_saved_and_kept_while_selling(): void
    {
        $event = $this->makeEvent(['ticket_currency_code' => 'USD']);
        $elsewhere = fn (Browser $browser) => $this->postedOf($browser, array_merge(self::ELSEWHERE_FIELDS, ['ticket_currency_code']));

        $this->browse(function (Browser $browser) use ($event, $elsewhere) {
            $this->open($browser, $event, '#section-tickets');
            $this->assertSame([
                'registration_url=', 'ticket_price=', 'ticket_price_max=', 'coupon_code=', 'coupon_discount_type=fixed', 'coupon_discount=', 'ticket_currency_code=USD',
            ], $elsewhere($browser), 'not chosen: the hidden fields only');
            $this->press($browser, '#ticket_choice_external');
            $this->assertTrue($this->displayed($browser, '#registration_url'));
            $this->assertSame([
                'registration_url=', 'ticket_currency_code=USD', 'ticket_price=', 'ticket_price_max=', 'coupon_code=', 'coupon_discount_type=fixed', 'coupon_discount=', 'ticket_currency_code=USD',
            ], $elsewhere($browser), 'chosen: the fields themselves');

            $this->typeIn($browser, '#registration_url', 'not a link');
            $this->assertFalse($browser->script('return document.getElementById("edit-form").checkValidity();')[0], 'a link is asked for');
            $this->typeIn($browser, '#registration_url', 'https://tickets.example.org/jazz');
            $this->retype($browser, self::ELSEWHERE.' input[name="ticket_price"]', '20');
            $this->retype($browser, '#ticket_price_max', '35');
            $this->assertSame(['──────', true], $browser->script('var o = document.querySelector('.json_encode(self::ELSEWHERE.' select[name="ticket_currency_code"]').').options[2]; return [o.textContent.trim(), o.disabled];')[0]);
            $this->assertSame([__('messages.price'), __('messages.ticket_price_max')], [$browser->attribute(self::ELSEWHERE.' input[name="ticket_price"]', 'aria-label'), $browser->attribute('#ticket_price_max', 'aria-label')]);
            $this->assertSame(__('messages.ticket_price_max_placeholder'), $browser->attribute('#ticket_price_max', 'placeholder'));
            $this->assertTrue($this->says($browser, '#section-tickets', __('messages.registration_url_help')));
            $this->assertTrue($this->says($browser, '#section-tickets', __('messages.external_price_help')));
            $this->assertTrue($this->says($browser, '#section-tickets', __('messages.coupon_discount_help')));
            $this->pickCurrency($browser, self::ELSEWHERE, 'GBP');
            $this->typeIn($browser, '#coupon_code', 'JAZZ10');
            $this->assertSame(['GBP', '%'], $browser->script('return Array.prototype.map.call(document.querySelectorAll("select[name=coupon_discount_type] option"), function (o) { return o.textContent.trim(); });')[0], 'a fixed discount is in the currency picked');
            $this->typeInList($browser, self::ELSEWHERE.' select[name="coupon_discount_type"]', '%');
            $this->retype($browser, '#coupon_discount', '10');
            $this->assertTrue($browser->script('return document.getElementById("edit-form").checkValidity();')[0]);

            // A top needs a price, and is not below it.
            $this->retype($browser, self::ELSEWHERE.' input[name="ticket_price"]', '');
            $this->assertFalse($browser->script('return document.getElementById("edit-form").checkValidity();')[0], 'a top with no price');
            $this->retype($browser, self::ELSEWHERE.' input[name="ticket_price"]', '40');
            $this->assertFalse($browser->script('return document.getElementById("edit-form").checkValidity();')[0], 'a top below the price');
            $this->retype($browser, self::ELSEWHERE.' input[name="ticket_price"]', '20');
            $this->assertTrue($browser->script('return document.getElementById("edit-form").checkValidity();')[0]);

            $this->assertSame([
                'registration_url=https://tickets.example.org/jazz', 'ticket_currency_code=GBP', 'ticket_price=20', 'ticket_price_max=35',
                'coupon_code=JAZZ10', 'coupon_discount_type=percentage', 'coupon_discount=10', 'ticket_currency_code=GBP',
            ], $elsewhere($browser));
            $this->save($browser);
        });

        $saved = $event->fresh();
        $this->assertSame(['https://tickets.example.org/jazz', 'GBP', 20.0, 35.0, 'JAZZ10', 'percentage', 10.0], [
            $saved->registration_url, $saved->ticket_currency_code, (float) $saved->ticket_price, (float) $saved->ticket_price_max,
            $saved->coupon_code, $saved->coupon_discount_type, (float) $saved->coupon_discount,
        ]);

        $this->browse(function (Browser $browser) use ($event, $elsewhere) {
            $this->open($browser, $event, '#section-tickets');
            $this->assertSame('external', $browser->script('return window.vueApp.ticketChoice;')[0]);
            $this->assertSame(['https://tickets.example.org/jazz', 'JAZZ10', 'percentage'], [$browser->value('#registration_url'), $browser->value('#coupon_code'), $browser->value(self::ELSEWHERE.' select[name="coupon_discount_type"]')]);
            $drawn = $elsewhere($browser);

            // Selling here: the fields are off, and what was saved rides in their place.
            $this->press($browser, '#ticket_choice_tickets');
            $this->assertSame([false, false, false, false], $browser->script('return Array.prototype.filter.call(document.querySelectorAll('.json_encode(self::ELSEWHERE).'), function (f) { return !! f.querySelector("#registration_url, #ticket_price_max, #coupon_code, #coupon_discount"); }).map(function (f) { return f.offsetParent !== null; });')[0], 'every field of the choice is put away');
            $this->assertFalse($this->displayed($browser, '#registration_url'));
            $this->assertTrue($browser->script('return document.getElementById("registration_url").matches(":disabled") && document.getElementById("coupon_code").matches(":disabled");')[0]);
            $standIns = $elsewhere($browser);
            $this->assertSame(array_values(array_filter($drawn, fn ($p) => ! str_starts_with($p, 'ticket_currency_code='))), array_values(array_filter($standIns, fn ($p) => ! str_starts_with($p, 'ticket_currency_code='))));
            $this->assertSame(['ticket_currency_code=GBP'], array_values(array_filter($standIns, fn ($p) => str_starts_with($p, 'ticket_currency_code='))), 'the Payment row\'s currency alone');
            $this->press($browser, '#ticket_choice_external');
            $this->assertSame($drawn, $elsewhere($browser), 'chosen again: as it was');

            // "Not needed" empties them.
            $this->press($browser, '#ticket_choice_none');
            $this->assertSame([
                'registration_url=', 'ticket_price=', 'ticket_price_max=', 'coupon_code=', 'coupon_discount_type=percentage', 'coupon_discount=', 'ticket_currency_code=GBP',
            ], $elsewhere($browser));
            $this->save($browser);
        });

        $saved = $event->fresh();
        $this->assertSame([null, null, null, null], [$saved->registration_url ?: null, $saved->ticket_price, $saved->ticket_price_max, $saved->coupon_code ?: null]);
    }

    /**
     * What the server refused, said under the field it is about: a coupon code longer than it stores,
     * a percentage over a hundred, a top below the price, and a currency it does not know (under both
     * of the event's Currency lists).
     */
    public function test_tickets_elsewhere_says_what_the_server_refused_under_its_fields(): void
    {
        $event = $this->makeEvent(['ticket_currency_code' => 'USD', 'registration_url' => 'https://tickets.example.org/jazz']);

        $this->browse(function (Browser $browser) use ($event) {
            $this->open($browser, $event, '#section-tickets');
            // Past what the browser checks: the values are set as a script would, the top's floor taken
            // off, and a currency the lists do not offer added to both.
            $browser->script('
                var app = window.vueApp;
                app.event.coupon_code = "x".repeat(300);
                app.event.coupon_discount_type = "percentage";
                app.event.coupon_discount = 150;
                app.event.ticket_price = 50;
                app.event.ticket_price_max = 40;
            ');
            $browser->pause(300);
            $browser->script('
                document.getElementById("ticket_price_max").min = "0";
                document.querySelectorAll("select[name=ticket_currency_code]").forEach(function (s) { s.add(new Option("ZZZ", "ZZZ")); s.value = "ZZZ"; });
                window.__beforeRefusal = true;
                window._skipUnsavedWarning = true;
                document.getElementById("edit-form").requestSubmit();
            ');
            $browser->waitUntil('window.__beforeRefusal === undefined && window.vueApp !== undefined && window.location.pathname.includes("edit-event")', 25);
            $browser->pause(800);
            $browser->script('window.showEventSection("section-tickets");');
            $browser->pause(300);

            // Each list of messages in the box of the field it is about, in order (the price's box has
            // the top's, then the currency's).
            $said = $browser->script('
                var lists = function (box) { return Array.prototype.map.call(box.querySelectorAll("ul.text-red-600"), function (ul) { return Array.prototype.map.call(ul.querySelectorAll("li"), function (li) { return li.textContent.trim(); }); }); };
                return {
                    code: lists(document.getElementById("coupon_code").closest("fieldset")),
                    discount: lists(document.getElementById("coupon_discount").closest("fieldset")),
                    price: lists(document.getElementById("ticket_price_max").closest("fieldset")),
                    paymentCurrency: lists(document.getElementById("ticket_currency_code").closest(".mb-6")),
                };
            ')[0];
            foreach (['code', 'discount', 'paymentCurrency'] as $field) {
                $this->assertCount(1, $said[$field], $field.' is said where it was refused');
                $this->assertCount(1, $said[$field][0]);
            }
            $this->assertCount(2, $said['price'], 'the top and the currency, each under its own');
            $this->assertSame($said['paymentCurrency'][0], $said['price'][1], 'the currency is said under both lists');
            $this->assertNotSame($said['price'][0], $said['price'][1]);
            $this->assertTrue($this->displayed($browser, '#coupon_code'), 'the row is open on what was refused');
            $browser->script('window._skipUnsavedWarning = true;');
        });

        $this->assertSame('https://tickets.example.org/jazz', $event->fresh()->registration_url, 'nothing was saved');
    }

    /** Once the event has taken money its currency is locked: both lists are off, say so, and send nothing. */
    public function test_the_currency_is_locked_in_the_payment_row_and_tickets_elsewhere_once_money_is_taken(): void
    {
        $event = $this->sellingEvent();
        $sale = new Sale;
        $sale->forceFill(['event_id' => $event->id, 'subdomain' => 'sectionstalent', 'name' => 'Buyer', 'email' => 'jazzbuyer@gmail.com', 'event_date' => Carbon::parse($event->starts_at)->format('Y-m-d'), 'status' => 'paid', 'payment_method' => 'cash', 'payment_amount' => 25, 'secret' => str_repeat('a', 32)])->save();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'payment');
            $this->assertSame([true, true], $browser->script('return Array.prototype.map.call(document.querySelectorAll("#section-tickets select[name=ticket_currency_code]"), function (s) { return s.disabled; });')[0]);
            $this->assertTrue($browser->script('return document.querySelector('.json_encode(self::PAYMENT.' input[role=combobox]').').disabled;')[0], 'the searchable box is off too');
            $this->assertTrue($this->says($browser, self::PAYMENT, __('messages.currency_locked_after_sales')));
            $this->assertSame([], $this->postedOf($browser, ['ticket_currency_code']), 'a list that is off sends nothing, so the save keeps the currency');
            $browser->script('window.confirm = function () { return true; };');
            $this->press($browser, '#ticket_choice_external');
            $this->assertTrue($this->says($browser, '#section-tickets', __('messages.currency_locked_after_sales')), 'said under the price too');
            $this->assertSame([], $this->postedOf($browser, ['ticket_currency_code']));
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /** The Payment row and "Tickets elsewhere" as they were typed, after a save the server refused. */
    public function test_payment_and_tickets_elsewhere_typed_before_a_refused_save_come_back(): void
    {
        $this->connectGateways();
        $event = $this->sellingEvent();
        $stripe = $this->sellingEvent();
        $stripe->forceFill(['slug' => 'stripe-night', 'payment_method' => 'stripe', 'starts_at' => Carbon::now()->addDays(400)->setTime(18, 0)->format('Y-m-d H:i:s')])->save();
        $outside = $this->makeEvent(['slug' => 'outside-night', 'ticket_currency_code' => 'USD']);

        $this->browse(function (Browser $browser) use ($event, $stripe, $outside) {
            $this->openTicketRow($browser, $event, 'payment');
            $this->typeInList($browser, '#payment_method', 'payme');
            $this->typeInList($browser, '#payment_method', 'cas');
            $this->typeInInstructions($browser, 'Bring exact change.');
            $this->pickCurrency($browser, self::PAYMENT, 'EUR - ');
            $typed = $this->postedOf($browser, self::PAYMENT_FIELDS);
            $this->refuseOverTheName($browser);
            $this->assertSame($typed, $this->postedOf($browser, self::PAYMENT_FIELDS));
            $browser->script('window.showEventSection("section-tickets");');
            $browser->pause(300);
            $this->press($browser, '.ticket-tab[data-tab="payment"]');
            $this->assertSame(['cash', 'EUR - Euro'], [$browser->value('#payment_method'), $browser->script('return document.querySelector('.json_encode(self::PAYMENT.' input[role=combobox]').').value;')[0]]);
            $this->assertStringContainsString('Bring exact change.', (string) $this->instructionsText($browser));

            $this->openTicketRow($browser, $stripe, 'payment');
            $this->press($browser, '#installments_enabled');
            $this->typeInList($browser, '#installment_count', '8');
            $this->retype($browser, '#installment_final_days_before', '21');
            $this->retype($browser, '#installment_min_order_amount', '75');
            $typed = $this->postedOf($browser, self::PAYMENT_FIELDS);
            $this->refuseOverTheName($browser);
            $this->assertSame($typed, $this->postedOf($browser, self::PAYMENT_FIELDS));
            $browser->script('window.showEventSection("section-tickets");');
            $browser->pause(300);
            $this->press($browser, '.ticket-tab[data-tab="payment"]');
            $this->assertSame('true', $browser->attribute('#installments_enabled', 'aria-checked'));
            $this->assertSame(['8', '21', '75'], [$browser->value('#installment_count'), $browser->value('#installment_final_days_before'), $browser->value('#installment_min_order_amount')]);

            $this->open($browser, $outside, '#section-tickets');
            $this->press($browser, '#ticket_choice_external');
            $this->typeIn($browser, '#registration_url', 'https://tickets.example.org/later');
            $this->retype($browser, self::ELSEWHERE.' input[name="ticket_price"]', '12');
            $this->retype($browser, '#ticket_price_max', '18');
            $this->typeIn($browser, '#coupon_code', 'EARLY');
            $this->retype($browser, '#coupon_discount', '3');
            $typed = $this->postedOf($browser, array_merge(self::ELSEWHERE_FIELDS, ['ticket_currency_code']));
            $this->refuseOverTheName($browser);
            $this->assertSame($typed, $this->postedOf($browser, array_merge(self::ELSEWHERE_FIELDS, ['ticket_currency_code'])));
            $browser->script('window.showEventSection("section-tickets");');
            $browser->pause(300);
            $this->assertSame(['https://tickets.example.org/later', '12', '18', 'EARLY', '3'], [
                $browser->value('#registration_url'), $browser->value(self::ELSEWHERE.' input[name="ticket_price"]'), $browser->value('#ticket_price_max'),
                $browser->value('#coupon_code'), $browser->value('#coupon_discount'),
            ]);
            $this->assertTrue($this->displayed($browser, '#registration_url'));
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /**
     * A preset fills the Payment row (its method where this account offers it, its currency, its
     * instructions in their editor) and empties "Tickets elsewhere"; a method the account does not
     * offer is left as it was, and the presets say so.
     */
    public function test_a_preset_fills_the_payment_row_and_empties_tickets_elsewhere(): void
    {
        $this->connectGateways();
        $event = $this->makeEvent(['ticket_currency_code' => 'USD', 'registration_url' => 'https://tickets.example.org/jazz', 'ticket_price' => 20, 'coupon_code' => 'OLD']);
        $usual = TicketPreset::create(['role_id' => $this->talent->id, 'name' => 'Usual', 'kind' => 'tickets', 'is_default' => false, 'sort_order' => 0, 'settings' => [
            'currency_code' => 'EUR', 'payment_method' => 'payment_url', 'payment_instructions' => 'Pay by the link.',
            'tickets' => [['type' => 'Seat', 'price' => 30, 'quantity' => 80]],
        ]]);
        $card = TicketPreset::create(['role_id' => $this->talent->id, 'name' => 'Card', 'kind' => 'tickets', 'is_default' => false, 'sort_order' => 1, 'settings' => [
            'currency_code' => 'GBP', 'payment_method' => 'stripe', 'installments_enabled' => true, 'installment_count' => 3,
            'tickets' => [['type' => 'Seat', 'price' => 30, 'quantity' => 80]],
        ]]);

        $this->browse(function (Browser $browser) use ($event, $usual, $card) {
            $this->open($browser, $event, '#section-tickets');
            $browser->script('window.confirm = function () { return true; };');
            $this->press($browser, '[data-preset-chip="'.$usual->encodeId().'"]');
            $browser->pause(600);
            $this->assertSame('tickets', $browser->script('return window.vueApp.ticketChoice;')[0]);
            $this->assertSame(['registration_url=', 'ticket_price=', 'ticket_price_max=', 'coupon_code=', 'coupon_discount=', 'ticket_currency_code=EUR'], array_values(array_filter(
                $this->postedOf($browser, array_merge(self::ELSEWHERE_FIELDS, ['ticket_currency_code'])), fn ($p) => ! str_starts_with($p, 'coupon_discount_type='))));
            $this->press($browser, '.ticket-tab[data-tab="payment"]');
            $this->assertSame(['payment_url', 'EUR - Euro'], [$browser->value('#payment_method'), $browser->script('return document.querySelector('.json_encode(self::PAYMENT.' input[role=combobox]').').value;')[0]]);
            $this->assertSame('Pay by the link.', $this->instructionsText($browser));

            // Stripe is not this account's: the method stays, the currency and the rest are the preset's.
            $this->press($browser, '[data-preset-chip="'.$card->encodeId().'"]');
            $browser->pause(600);
            $this->assertSame('payment_url', $browser->value('#payment_method'));
            $this->assertSame('GBP', $browser->script('return window.vueApp.event.ticket_currency_code;')[0]);
            $this->assertNotSame('', (string) $browser->script('return window.vueApp.presetMethodNote;')[0]);

            $this->press($browser, '[data-preset-chip="'.$usual->encodeId().'"]');
            $browser->pause(600);
            $this->save($browser);
        });

        $saved = $event->fresh();
        $this->assertSame(['payment_url', 'EUR', 'Pay by the link.'], [$saved->payment_method, $saved->ticket_currency_code, trim((string) $saved->payment_instructions)]);
        $this->assertSame([null, null, null], [$saved->registration_url ?: null, $saved->ticket_price, $saved->coupon_code ?: null]);
    }

    /** Tickets off: the Payment row is not offered, and its method is still sent as it was. */
    public function test_the_payment_row_with_tickets_off(): void
    {
        $this->connectGateways();
        $event = $this->sellingEvent();
        $event->forceFill(['payment_method' => 'payment_url'])->save();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openTicketRow($browser, $event, 'payment');
            $this->assertTrue($this->displayed($browser, '#payment_method'));
            $browser->script('window.confirm = function () { return true; };');
            $this->press($browser, '#ticket_choice_none');
            $this->assertFalse($this->displayed($browser, '.ticket-tab[data-tab="payment"]'));
            $this->assertFalse($this->displayed($browser, '#payment_method'));
            $this->assertSame(['payment_method=payment_url', 'ticket_currency_code=USD', 'payment_instructions=', 'installments_enabled=0'], $this->postedOf($browser, self::PAYMENT_FIELDS));
            $this->assertSame([false, false], $browser->script('return [document.getElementById("payment_method").required, document.getElementById("ticket_currency_code").required];')[0], 'nothing of it is asked for');
            $this->press($browser, '#ticket_choice_rsvp');
            $this->assertFalse($this->displayed($browser, '.ticket-tab[data-tab="payment"]'));
            $this->press($browser, '#ticket_choice_tickets');
            $this->assertTrue($this->displayed($browser, '.ticket-tab[data-tab="payment"]'));
            $this->assertFalse($this->displayed($browser, '#payment_method'), 'the row is closed until it is pressed');
            $this->press($browser, '.ticket-tab[data-tab="payment"]');
            $this->assertSame('payment_url', $browser->value('#payment_method'));
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    private const SEATING = '[data-ticket-pane="seating"]';

    /** The venue the Seating row is offered on (a plan is a venue's alone), Enterprise like every Dusk schedule. */
    private function seatedVenue(): Role
    {
        $role = new Role;
        $role->forceFill([
            'subdomain' => 'sectionsvenue', 'user_id' => $this->owner->id, 'type' => 'venue', 'name' => 'Sections Hall',
            'email' => 'sectionsvenue@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now(),
            'plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d'),
        ])->save();
        $role->users()->attach($this->owner->id, ['level' => 'owner']);

        return $role->fresh();
    }

    /**
     * A plan of seated bands (rows x seats each) and standing bands (a capacity), on one level, with
     * places so its thumbnail draws: Main House is Stalls 2x3, Circle 1x2 and Standing for 50.
     */
    private function seatingPlan(Role $venue, string $name, array $seated, array $standing = []): SeatingPlan
    {
        $plan = SeatingPlan::create(['role_id' => $venue->id, 'name' => $name]);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground', 'position' => 0]);
        foreach ($seated as $n => [$band, $rows, $cols]) {
            $section = SeatingSection::create([
                'seating_plan_id' => $plan->id, 'seating_level_id' => $level->id,
                'name' => $band, 'band' => $band, 'kind' => 'seated', 'color' => ['#e11d48', '#2563eb', '#16a34a'][$n % 3],
            ]);
            for ($r = 0; $r < $rows; $r++) {
                for ($c = 1; $c <= $cols; $c++) {
                    SeatingSeat::create([
                        'seating_plan_id' => $plan->id, 'seating_section_id' => $section->id,
                        'row_label' => chr(65 + $r), 'row_position' => $r + 1, 'seat_label' => (string) $c, 'position' => $c,
                        'x' => $c * 30, 'y' => ($n * 3 + $r) * 30,
                    ]);
                }
            }
        }
        foreach ($standing as [$band, $capacity]) {
            SeatingSection::create([
                'seating_plan_id' => $plan->id, 'seating_level_id' => $level->id,
                'name' => $band, 'band' => $band, 'kind' => 'standing', 'capacity' => $capacity,
            ]);
        }

        return $plan->fresh();
    }

    private function mainHouse(Role $venue): SeatingPlan
    {
        return $this->seatingPlan($venue, 'Main House', [['Stalls', 2, 3], ['Circle', 1, 2]], [['Standing', 50]]);
    }

    /** An event of the venue's own that sells General and VIP, a hundred of each. */
    private function venueEvent(Role $venue, array $attrs = []): Event
    {
        $event = new Event;
        $event->forceFill($attrs + [
            'user_id' => $this->owner->id, 'creator_role_id' => $venue->id, 'name' => 'Hall Night', 'slug' => 'hall-night',
            'starts_at' => Carbon::now()->addDays(10)->setTime(18, 0)->format('Y-m-d H:i:s'), 'duration' => 2,
            'tickets_enabled' => true, 'ticket_currency_code' => 'USD', 'payment_method' => 'cash',
        ])->save();
        $event->roles()->attach($venue->id, ['is_accepted' => true]);
        foreach ([['General', 25, 100], ['VIP', 60, 100]] as [$type, $price, $quantity]) {
            $ticket = new Ticket;
            $ticket->forceFill(['event_id' => $event->id, 'type' => $type, 'price' => $price, 'quantity' => $quantity])->save();
        }

        return $event->fresh();
    }

    private function openVenueEvent(Browser $browser, Event $event, string $fragment = '#section-tickets'): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/sectionsvenue/edit-event/'.UrlUtils::encodeId($event->id).'?visit='.uniqid().$fragment)
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.vueApp !== undefined && window.vueApp.dirtyArmed', 15)
            ->pause(500);
    }

    /** The plan select's choices, as [value, what it says]. */
    private function planOptions(Browser $browser): array
    {
        return $browser->script('return Array.prototype.map.call(document.querySelectorAll("#seating_plan_id option"), function (o) { return [o.value, o.textContent.replace(/\s+/g, " ").trim()]; });')[0];
    }

    /** Each ticket type's band choices as they read, or null where the type has no band select. */
    private function bandSelects(Browser $browser): array
    {
        return $browser->script('
            return window.vueApp.tickets.map(function (t, i) {
                var s = document.querySelector("select[name=\'tickets[" + i + "][seating_band]\']");
                if (! s) return null;
                return [s.value].concat(Array.prototype.map.call(s.options, function (o) { return o.value + "=" + o.textContent.replace(/\s+/g, " ").trim(); }));
            });
        ')[0];
    }

    /** Each ticket type's quantity: [value, read only, the "set by the plan" line on screen]. */
    private function quantities(Browser $browser): array
    {
        return $browser->script('
            return window.vueApp.tickets.map(function (t, i) {
                var q = document.querySelector("input[name=\'tickets[" + i + "][quantity]\']");
                var hint = q.parentNode.querySelector("p");
                return [q.value, q.readOnly, !! hint && hint.textContent.trim() === '.json_encode(__('messages.seating_quantity_from_plan')).'];
            });
        ')[0];
    }

    /** What the pane shows besides the select: the room's dots and seats, the warning, the two links. */
    private function seatingPane(Browser $browser): array
    {
        $pane = $browser->script('
            var pane = document.querySelector('.json_encode(self::SEATING).');
            var svg = pane.querySelector("svg.h-20");
            var shown = function (el) { return !! el && el.offsetParent !== null; };
            var warn = pane.querySelector(".bg-amber-50");
            return {
                dots: shown(svg) ? svg.querySelectorAll("circle").length : 0,
                fills: shown(svg) ? Array.from(new Set(Array.prototype.map.call(svg.querySelectorAll("circle"), function (c) { return c.getAttribute("fill"); }))) : [],
                viewBox: shown(svg) ? svg.getAttribute("viewBox") : null,
                seats: shown(svg) ? svg.parentNode.querySelector("p").textContent.replace(/\s+/g, " ").trim() : null,
                warning: shown(warn) ? warn.innerText.replace(/\s+/g, " ").trim() : null,
                links: Array.prototype.filter.call(pane.querySelectorAll("a"), shown).map(function (a) { return [a.getAttribute("href"), a.textContent.replace(/\s+/g, " ").trim()]; }),
                help: Array.prototype.some.call(pane.querySelectorAll("p"), function (p) { return shown(p) && p.textContent.trim() === '.json_encode(__('messages.seating_plan_help')).'; }),
            };
        ')[0];
        $order = ['dots', 'fills', 'viewBox', 'seats', 'warning', 'links', 'help'];

        return array_merge(array_flip($order), array_intersect_key($pane, array_flip($order)));
    }

    /** The $n-th ticket type's card opened by its head, as a person does (only the first starts open). */
    private function openTicketCard(Browser $browser, int $n): void
    {
        $browser->script('
            document.querySelectorAll("[data-b7-card]").forEach(function (el) { el.removeAttribute("data-b7-card"); });
            document.querySelectorAll("#section-tickets .event-ticket-card")['.($n - 1).'].querySelector(".event-ticket-head").setAttribute("data-b7-card", "1");
        ');
        $this->press($browser, '[data-b7-card]');
    }

    private function rowClasses(Browser $browser, string $row): array
    {
        return $browser->script('var s = document.querySelector(".event-subrow[data-tab='.$row.'] .event-row-summary"); return [s.classList.contains("is-empty"), s.classList.contains("is-warn")];')[0];
    }

    private function unmapped(string $bands, int $seats): string
    {
        return str_replace([':bands', ':count'], [$bands, (string) $seats], __('messages.seating_bands_unmapped'));
    }

    /**
     * The Seating row picked by hand: the plan from its list (the room's dots and seat count, the
     * warning about bands no ticket prices, a band select on every ticket type with its seats, the
     * house limit put away), a band for each type (the quantity then comes from the plan), saved,
     * drawn again with the box office's links, and the plan taken off again.
     */
    public function test_a_seating_plan_picked_on_the_form_is_the_plan_that_is_saved(): void
    {
        $venue = $this->seatedVenue();
        $annex = $this->seatingPlan($venue, 'Annex', [['Floor', 1, 4]]);
        $main = $this->mainHouse($venue);
        $event = $this->venueEvent($venue);
        $hash = UrlUtils::encodeId($event->id);

        $this->browse(function (Browser $browser) use ($event, $annex, $main) {
            $this->openVenueEvent($browser, $event);
            $this->assertTrue($this->displayed($browser, '.ticket-tab[data-tab="seating"]'));
            $this->assertSame(__('messages.seating_plan').' '.__('messages.none'), $this->text($browser, '.ticket-tab[data-tab="seating"]'));
            $this->assertSame([true, false], $this->rowClasses($browser, 'seating'));
            $this->assertSame('false', $browser->attribute('.ticket-tab[data-tab="seating"]', 'aria-expanded'));
            $this->assertFalse($this->displayed($browser, '#seating_plan_id'), 'the row is closed until pressed');
            $this->assertTrue($this->displayed($browser, '#total_tickets_individual'), 'two types of a hundred each may share one limit');
            $this->assertSame([null, null], $this->bandSelects($browser));

            $this->press($browser, '.ticket-tab[data-tab="seating"]');
            $this->assertSame('true', $browser->attribute('.ticket-tab[data-tab="seating"]', 'aria-expanded'));
            $this->assertSame([['', __('messages.seating_no_plan')], [(string) $annex->id, 'Annex'], [(string) $main->id, 'Main House']], $this->planOptions($browser));
            $this->assertSame(['dots' => 0, 'fills' => [], 'viewBox' => null, 'seats' => null, 'warning' => null, 'links' => [], 'help' => true], $this->seatingPane($browser));
            $this->assertSame(__('messages.seating_plan'), $this->text($browser, 'label[for="seating_plan_id"]'));
            $this->assertFalse($browser->script('return window.vueApp.isDirty;')[0], 'opening the row changes nothing');

            $this->typeInList($browser, '#seating_plan_id', 'main');
            $this->assertSame((string) $main->id, (string) $browser->script('return window.vueApp.event.seating_plan_id;')[0]);
            $this->assertTrue($browser->script('return window.vueApp.isDirty;')[0]);
            $this->assertSame('Main House', $this->rowSummary($browser, 'seating'));
            $this->assertSame([false, true], $this->rowClasses($browser, 'seating'), 'a band no ticket prices is said on the row');
            $pane = $this->seatingPane($browser);
            $this->assertSame([8, ['#e11d48', '#2563eb'], '8 '.__('messages.seating_seats'), $this->unmapped('Stalls, Circle, Standing', 58), []], [$pane['dots'], $pane['fills'], $pane['seats'], $pane['warning'], $pane['links']]);
            $bands = ['='.__('messages.seating_band_none'), 'Stalls=Stalls (6 seats)', 'Circle=Circle (2 seats)', 'Standing=Standing (50 seats)'];
            $this->assertSame([array_merge([''], $bands), array_merge([''], $bands)], $this->bandSelects($browser));
            $this->assertFalse($this->displayed($browser, '#total_tickets_individual'), 'a plan says how many, so there is no shared limit');
            $this->assertSame(['seating_plan_id='.$main->id], $this->postedOf($browser, ['seating_plan_id']));

            $this->typeInList($browser, 'select[name="tickets[0][seating_band]"]', 'stal');
            $this->assertSame([['100', true, true], ['100', false, false]], $this->quantities($browser), 'a banded type takes its quantity from the plan');
            $this->assertSame($this->unmapped('Circle, Standing', 52), $this->seatingPane($browser)['warning']);
            $this->openTicketCard($browser, 2);
            $this->typeInList($browser, 'select[name="tickets[1][seating_band]"]', 'cir');
            $this->assertSame($this->unmapped('Standing', 50), $this->seatingPane($browser)['warning']);
            $this->assertSame(['tickets[0][seating_band]=Stalls', 'tickets[1][seating_band]=Circle'], $this->postedOf($browser, ['tickets[0][seating_band]', 'tickets[1][seating_band]']));

            $this->save($browser);
        });

        $saved = $event->fresh();
        $this->assertSame($main->id, (int) $saved->seating_plan_id);
        $this->assertSame([['General', 'Circle', 2], ['VIP', 'Stalls', 6]], Ticket::where('event_id', $event->id)->where('is_deleted', false)->orderBy('id')->get()
            ->map(fn ($t) => [$t->type, $t->seating_band, (int) $t->quantity])->all());

        $this->browse(function (Browser $browser) use ($event, $main, $hash) {
            $this->openVenueEvent($browser, $event);
            $this->assertSame('Main House', $this->rowSummary($browser, 'seating'));
            $this->press($browser, '.ticket-tab[data-tab="seating"]');
            $this->assertSame((string) $main->id, $browser->value('#seating_plan_id'));
            $pane = $this->seatingPane($browser);
            $this->assertSame([
                [route('box_office.show', ['subdomain' => 'sectionsvenue', 'hash' => $hash]), __('messages.seating_box_office')],
                [route('seating.occurrence_design', ['subdomain' => 'sectionsvenue', 'hash' => $hash]), __('messages.seating_modify_this_date')],
            ], $pane['links']);
            $this->assertSame($this->unmapped('Standing', 50), $pane['warning']);
            $this->assertSame([['6', true, true], ['2', true, true]], $this->quantities($browser), 'the plan says how many');
            $this->assertSame(['Stalls', 'Circle'], array_map(fn ($s) => $s[0], $this->bandSelects($browser)), 'VIP first, as the types are listed');
            $this->assertFalse($browser->script('return window.vueApp.isDirty;')[0], 'opening the row changes nothing');

            // Taken off: no bands to pick, no room, no warning, no links.
            $this->typeInList($browser, '#seating_plan_id', 'no');
            $this->assertSame('', (string) $browser->script('return window.vueApp.event.seating_plan_id;')[0]);
            $this->assertSame(__('messages.none'), $this->rowSummary($browser, 'seating'));
            $this->assertSame([true, false], $this->rowClasses($browser, 'seating'));
            $this->assertSame([null, null], $this->bandSelects($browser));
            $this->assertSame(['dots' => 0, 'fills' => [], 'viewBox' => null, 'seats' => null, 'warning' => null, 'links' => [], 'help' => true], $this->seatingPane($browser));
            $this->assertSame(['seating_plan_id='], $this->postedOf($browser, ['seating_plan_id']));
            $this->assertSame([], $this->posted($browser, 'tickets[0][seating_band]'));
            $this->save($browser);
        });

        $this->assertNull($event->fresh()->seating_plan_id);
    }

    /** A pass draws on a pool of its own: it is given no band, while the types beside it are. */
    public function test_a_pass_is_given_no_seating_band(): void
    {
        $venue = $this->seatedVenue();
        $main = $this->mainHouse($venue);
        $event = $this->venueEvent($venue, ['seating_plan_id' => $main->id]);
        Ticket::where('event_id', $event->id)->where('type', 'VIP')->update(['is_pass' => true, 'pass_usage_type' => 'total', 'pass_max_uses' => 5]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openVenueEvent($browser, $event);
            $bands = ['='.__('messages.seating_band_none'), 'Stalls=Stalls (6 seats)', 'Circle=Circle (2 seats)', 'Standing=Standing (50 seats)'];
            $types = $browser->script('return window.vueApp.tickets.map(function (t) { return t.type; });')[0];
            $byType = array_combine($types, $this->bandSelects($browser));
            $this->assertSame(['General' => array_merge([''], $bands), 'VIP' => null], ['General' => $byType['General'], 'VIP' => $byType['VIP']]);
            $this->assertSame(1, count(array_filter($this->posted($browser, 'tickets['), fn ($p) => str_contains($p, '[seating_band]='))), 'the pass sends no band');
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /**
     * A venue with no plan yet: the row leads to where one is built (the Seating tab), opens
     * nothing, posts nothing, and goes with selling.
     */
    public function test_a_venue_with_no_seating_plan_is_offered_a_row_that_leads_to_one(): void
    {
        $venue = $this->seatedVenue();
        $event = $this->venueEvent($venue);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openVenueEvent($browser, $event);
            $row = '#section-tickets a[data-seating-row]';
            $this->assertTrue($this->displayed($browser, $row));
            $this->assertSame([
                route('role.view_admin', ['subdomain' => 'sectionsvenue', 'tab' => 'seating']), __('messages.seating_new_plan'), 'event-subrow event-subrow-link',
                __('messages.seating_plan'), __('messages.seating_sell_specific_seats'),
            ], $browser->script('var a = document.querySelector('.json_encode($row).'); return [a.getAttribute("href"), a.getAttribute("data-row-action"), a.className, a.querySelector(".event-row-title").textContent.trim(), a.querySelector(".event-row-summary").textContent.trim()];')[0]);
            $this->assertSame(1, (int) $browser->script('return document.querySelectorAll("#section-tickets .event-subrows > :first-child[data-seating-row]").length;')[0], 'the first of the rows');
            $this->assertSame(0, (int) $browser->script('return document.querySelectorAll('.json_encode('.ticket-tab[data-tab=seating], #seating_plan_id, '.self::SEATING).').length;')[0]);
            $this->assertSame([], $this->postedOf($browser, ['seating_plan_id']));
            $this->assertSame([null, null], $this->bandSelects($browser));

            $browser->script('window.confirm = function () { return true; };');
            $this->press($browser, '#ticket_choice_rsvp');
            $this->assertFalse($this->displayed($browser, $row), 'free registration sells no seats');
            $this->press($browser, '#ticket_choice_none');
            $this->assertFalse($this->displayed($browser, $row));
            $this->press($browser, '#ticket_choice_tickets');
            $this->assertTrue($this->displayed($browser, $row));
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /** The plan and the bands as they were picked, after a save the server refused. */
    public function test_a_seating_plan_picked_before_a_refused_save_comes_back(): void
    {
        $venue = $this->seatedVenue();
        $this->seatingPlan($venue, 'Annex', [['Floor', 1, 4]]);
        $main = $this->mainHouse($venue);
        $event = $this->venueEvent($venue);

        $this->browse(function (Browser $browser) use ($event, $main) {
            $this->openVenueEvent($browser, $event);
            $this->press($browser, '.ticket-tab[data-tab="seating"]');
            $this->typeInList($browser, '#seating_plan_id', 'main');
            $this->openTicketCard($browser, 2);
            $this->typeInList($browser, 'select[name="tickets[1][seating_band]"]', 'stan');
            $names = ['seating_plan_id', 'tickets[0][quantity]', 'tickets[0][seating_band]', 'tickets[1][quantity]', 'tickets[1][seating_band]'];
            $typed = $this->postedOf($browser, $names);
            $this->assertSame(['tickets[0][quantity]=100', 'tickets[0][seating_band]=', 'tickets[1][quantity]=100', 'tickets[1][seating_band]=Standing', 'seating_plan_id='.$main->id], $typed);
            $this->refuseOverTheName($browser);
            $this->assertSame($typed, $this->postedOf($browser, $names));
            $browser->script('window.showEventSection("section-tickets");');
            $browser->pause(300);
            $this->assertSame('Main House', $this->rowSummary($browser, 'seating'));
            $this->press($browser, '.ticket-tab[data-tab="seating"]');
            $this->assertSame((string) $main->id, $browser->value('#seating_plan_id'));
            $this->assertSame($this->unmapped('Stalls, Circle', 8), $this->seatingPane($browser)['warning']);
            $this->assertSame(['', 'Standing'], array_map(fn ($s) => $s[0], $this->bandSelects($browser)));
            $this->assertSame([['100', false, false], ['100', true, true]], $this->quantities($browser));
            $this->assertSame([], $this->seatingPane($browser)['links'], 'not saved with it yet, so no box office');
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /**
     * A preset replaces the ticket types a plan's bands are on, so pressing one takes the plan off
     * (as the server does); once an event is saved on a plan, or has sold, no preset can replace them.
     */
    public function test_a_preset_takes_the_plan_off_and_a_seated_event_is_frozen(): void
    {
        $venue = $this->seatedVenue();
        $main = $this->mainHouse($venue);
        $event = $this->venueEvent($venue);
        $seated = $this->venueEvent($venue, ['slug' => 'seated-night', 'seating_plan_id' => $main->id]);
        Ticket::where('event_id', $seated->id)->where('type', 'General')->update(['seating_band' => 'Stalls', 'quantity' => 6]);
        $sold = $this->venueEvent($venue, ['slug' => 'sold-night']);
        $sale = new Sale;
        $sale->forceFill(['event_id' => $sold->id, 'subdomain' => 'sectionsvenue', 'name' => 'Buyer', 'email' => 'hallbuyer@gmail.com', 'event_date' => Carbon::parse($sold->starts_at)->format('Y-m-d'), 'status' => 'paid', 'payment_method' => 'cash', 'payment_amount' => 25, 'secret' => str_repeat('b', 32)])->save();
        $usual = TicketPreset::create(['role_id' => $venue->id, 'name' => 'Usual', 'kind' => 'tickets', 'is_default' => false, 'sort_order' => 0, 'settings' => [
            'currency_code' => 'USD', 'payment_method' => 'cash', 'tickets' => [['type' => 'Seat', 'price' => 30, 'quantity' => 80]],
        ]]);

        $this->browse(function (Browser $browser) use ($event, $seated, $sold, $usual) {
            $this->openVenueEvent($browser, $event);
            $browser->script('window.confirm = function () { return true; };');
            $this->press($browser, '.ticket-tab[data-tab="seating"]');
            $this->typeInList($browser, '#seating_plan_id', 'main');
            $this->typeInList($browser, 'select[name="tickets[0][seating_band]"]', 'stal');
            $this->assertFalse($this->says($browser, '#section-tickets', __('messages.ticket_preset_frozen_seating_owner')), 'a plan picked and not saved freezes nothing');
            $this->press($browser, '[data-preset-chip="'.$usual->encodeId().'"]');
            $browser->pause(600);
            $this->assertSame('', (string) $browser->script('return window.vueApp.event.seating_plan_id;')[0]);
            $this->assertSame(__('messages.none'), $this->rowSummary($browser, 'seating'));
            $this->assertSame([null], $this->bandSelects($browser));
            $this->assertSame([['80', false, false]], $this->quantities($browser));
            $this->assertSame(['seating_plan_id='], $this->postedOf($browser, ['seating_plan_id']));
            $this->save($browser);

            foreach ([[$seated, 'ticket_preset_frozen_seating_owner'], [$sold, 'ticket_preset_frozen_owner']] as [$frozen, $words]) {
                $this->openVenueEvent($browser, $frozen);
                $this->assertTrue($this->says($browser, '#section-tickets', __('messages.'.$words)));
                $this->assertTrue($browser->script('return document.querySelector(\'[data-preset-chip="'.$usual->encodeId().'"]\').disabled;')[0]);
                $browser->script('window.vueApp.applyPreset(window.vueApp.presets[0]);');
                $browser->pause(300);
                $this->assertSame(['VIP', 'General'], $browser->script('return window.vueApp.tickets.map(function (t) { return t.type; });')[0], 'the types stay');
                $this->assertFalse($browser->script('return window.vueApp.isDirty;')[0]);
            }
            $browser->script('window._skipUnsavedWarning = true;');
        });

        $this->assertNull($event->fresh()->seating_plan_id);
        $this->assertSame([['Seat', null, 80]], Ticket::where('event_id', $event->id)->where('is_deleted', false)->get()->map(fn ($t) => [$t->type, $t->seating_band, (int) $t->quantity])->all());
        $this->assertSame($main->id, (int) $seated->fresh()->seating_plan_id);
    }

    /** Tickets off: the row and its pane are put away, and the plan is still sent as it was. */
    public function test_the_seating_row_with_tickets_off(): void
    {
        $venue = $this->seatedVenue();
        $main = $this->mainHouse($venue);
        $event = $this->venueEvent($venue, ['seating_plan_id' => $main->id]);

        $this->browse(function (Browser $browser) use ($event, $main) {
            $this->openVenueEvent($browser, $event);
            $this->press($browser, '.ticket-tab[data-tab="seating"]');
            $this->assertTrue($this->displayed($browser, '#seating_plan_id'));
            $browser->script('window.confirm = function () { return true; };');
            $this->press($browser, '#ticket_choice_none');
            $this->assertFalse($this->displayed($browser, '.ticket-tab[data-tab="seating"]'));
            $this->assertFalse($this->displayed($browser, '#seating_plan_id'));
            $this->assertSame(['seating_plan_id='.$main->id], $this->postedOf($browser, ['seating_plan_id']));
            $this->press($browser, '#ticket_choice_rsvp');
            $this->assertFalse($this->displayed($browser, '.ticket-tab[data-tab="seating"]'), 'free registration sells no seats');
            $this->assertFalse($this->displayed($browser, '#seating_plan_id'));
            $this->press($browser, '#ticket_choice_tickets');
            $this->assertTrue($this->displayed($browser, '.ticket-tab[data-tab="seating"]'));
            $this->assertSame('Main House', $this->rowSummary($browser, 'seating'));
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /**
     * The room beside the plan's seat count is drawn to fit its box. Its viewBox was bound as
     * `:viewBox` inside the form's mount, whose template the browser hands Vue with every
     * attribute name in lower case, so the drawing got `viewbox`, which SVG does not read: the
     * dots sat on the page's own scale, the first row cut in half and the rest off the box.
     */
    public function test_the_room_beside_the_plan_is_drawn_to_fit_its_box(): void
    {
        $venue = $this->seatedVenue();
        $main = $this->mainHouse($venue);
        $event = $this->venueEvent($venue, ['seating_plan_id' => $main->id]);
        $viewBox = $main->thumbnail(200)['viewBox'];

        $this->browse(function (Browser $browser) use ($event, $viewBox) {
            $this->openVenueEvent($browser, $event);
            $this->press($browser, '.ticket-tab[data-tab="seating"]');
            $this->assertSame([$viewBox, $viewBox], $browser->script('
                var svg = document.querySelector('.json_encode(self::SEATING.' svg.h-20').');
                var box = svg.viewBox.baseVal;
                return [svg.getAttribute("viewBox"), box ? [box.x, box.y, box.width, box.height].join(" ") : null];
            ')[0]);
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /** The plan select's chosen option, as [its place, what it says]. */
    private function planChosen(Browser $browser): array
    {
        return $browser->script('var s = document.getElementById("seating_plan_id"); var o = s.options[s.selectedIndex]; return [s.selectedIndex, o ? o.textContent.trim() : null];')[0];
    }

    /**
     * "No seating plan" is what an event without one opens on, and what is sent. The select was
     * bound to the event's null, which no option matches: it was drawn blank and sent nothing. So
     * after a save the server refused, a plan the owner had taken off came back blank, and the
     * next save kept the plan.
     */
    public function test_no_seating_plan_is_chosen_and_sent_for_an_event_without_one(): void
    {
        $venue = $this->seatedVenue();
        $main = $this->mainHouse($venue);
        $event = $this->venueEvent($venue);
        $seated = $this->venueEvent($venue, ['slug' => 'seated-night', 'seating_plan_id' => $main->id]);

        $this->browse(function (Browser $browser) use ($event, $seated) {
            $this->openVenueEvent($browser, $event);
            $this->press($browser, '.ticket-tab[data-tab="seating"]');
            $this->assertSame([0, __('messages.seating_no_plan')], $this->planChosen($browser));
            $this->assertSame(['seating_plan_id='], $this->postedOf($browser, ['seating_plan_id']));

            $this->openVenueEvent($browser, $seated);
            $this->press($browser, '.ticket-tab[data-tab="seating"]');
            $this->typeInList($browser, '#seating_plan_id', 'no');
            $this->assertSame(['seating_plan_id='], $this->postedOf($browser, ['seating_plan_id']));
            $this->refuseOverTheName($browser);
            $browser->script('window.showEventSection("section-tickets");');
            $browser->pause(300);
            $this->press($browser, '.ticket-tab[data-tab="seating"]');
            $this->assertSame([0, __('messages.seating_no_plan')], $this->planChosen($browser));
            $this->assertSame(['seating_plan_id='], $this->postedOf($browser, ['seating_plan_id']));
            $this->save($browser);
        });

        $this->assertNull($seated->fresh()->seating_plan_id, 'taken off, refused once, then saved');
    }

    /**
     * A banded type's quantity is the plan's, so it is read only while the event has a plan. The
     * type keeps its band when the plan is taken off (it is not sent, and the server leaves what it
     * was not sent), and the field stayed read only, "set by the seating plan", with no plan and no
     * band select left to undo it: the quantity could never be changed again.
     */
    public function test_a_quantity_can_be_typed_again_once_the_plan_is_taken_off(): void
    {
        $venue = $this->seatedVenue();
        $main = $this->mainHouse($venue);
        $event = $this->venueEvent($venue, ['seating_plan_id' => $main->id]);
        Ticket::where('event_id', $event->id)->where('type', 'VIP')->update(['seating_band' => 'Stalls', 'quantity' => 6]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openVenueEvent($browser, $event);
            $this->assertSame([['6', true, true], ['100', false, false]], $this->quantities($browser));
            $this->press($browser, '.ticket-tab[data-tab="seating"]');
            $this->typeInList($browser, '#seating_plan_id', 'no');
            $this->assertSame([['6', false, false], ['100', false, false]], $this->quantities($browser), 'no plan, no quantity of its');
            $this->retype($browser, 'input[name="tickets[0][quantity]"]', '40');
            $this->save($browser);

            $this->openVenueEvent($browser, $event);
            $this->assertSame([['40', false, false], ['100', false, false]], $this->quantities($browser));
            $browser->script('window._skipUnsavedWarning = true;');
        });

        $this->assertNull($event->fresh()->seating_plan_id);
        $this->assertSame(40, (int) Ticket::where('event_id', $event->id)->where('type', 'VIP')->value('quantity'));
    }

    /**
     * A copy of an event saved on a plan opens on that plan and its bands, and is offered no box
     * office until it is saved itself: there is no event yet for the links to open. The saved
     * event's two links are the portal's outlined buttons.
     */
    public function test_a_copy_of_a_seated_event_keeps_its_plan_and_has_no_box_office_yet(): void
    {
        $venue = $this->seatedVenue();
        $main = $this->mainHouse($venue);
        $seated = $this->venueEvent($venue, ['seating_plan_id' => $main->id]);
        Ticket::where('event_id', $seated->id)->where('type', 'General')->update(['seating_band' => 'Stalls', 'quantity' => 6]);

        $this->browse(function (Browser $browser) use ($seated, $main) {
            $this->openVenueEvent($browser, $seated);
            $this->press($browser, '.ticket-tab[data-tab="seating"]');
            $this->assertCount(2, $this->seatingPane($browser)['links']);
            $this->assertSame([true, true], $browser->script('return Array.prototype.map.call(document.querySelectorAll('.json_encode(self::SEATING.' a').'), function (a) { return a.classList.contains("ap-btn") && a.classList.contains("ap-secondary-btn") && a.classList.contains("rounded-xl"); });')[0]);

            $browser->script('window._skipUnsavedWarning = true;');
            $browser->visit('/sectionsvenue/clone-event/'.UrlUtils::encodeId($seated->id).'?visit='.uniqid().'#section-tickets')
                ->waitFor('#edit-form', 15)
                ->waitUntil('window.vueApp !== undefined && window.vueApp.dirtyArmed', 15)
                ->pause(500);
            $this->assertSame('Main House', $this->rowSummary($browser, 'seating'));
            $this->press($browser, '.ticket-tab[data-tab="seating"]');
            $this->assertSame((string) $main->id, $browser->value('#seating_plan_id'));
            $this->assertSame([], $this->seatingPane($browser)['links'], 'not saved yet, so no box office');
            $this->assertContains('Stalls', array_map(fn ($s) => $s[0] ?? null, $this->bandSelects($browser)));
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }

    /**
     * The plans offered are the venue's own that are not deleted, by name, and a band is what a
     * section is priced by: a section with no band is no band to pick. The room is drawn dot for dot
     * as the plan's thumbnail has it, and a venue with plans is not offered the row to build one.
     */
    public function test_the_plans_offered_are_the_venues_own_by_name(): void
    {
        $venue = $this->seatedVenue();
        $zeta = $this->seatingPlan($venue, 'Zeta Room', [['Floor', 1, 4]]);
        $main = $this->mainHouse($venue);
        $aisle = SeatingSection::create(['seating_plan_id' => $main->id, 'seating_level_id' => SeatingLevel::where('seating_plan_id', $main->id)->value('id'), 'name' => 'Aisle', 'band' => null, 'kind' => 'seated', 'color' => '#16a34a']);
        foreach ([1, 2] as $c) {
            SeatingSeat::create(['seating_plan_id' => $main->id, 'seating_section_id' => $aisle->id, 'row_label' => 'Z', 'row_position' => 9, 'seat_label' => (string) $c, 'position' => $c, 'x' => $c * 30, 'y' => 240]);
        }
        $this->seatingPlan($venue, 'Old Barn', [['Hay', 1, 2]])->forceFill(['is_deleted' => true])->save();
        $other = User::factory()->create(['email_verified_at' => now()]);
        $theirs = new Role;
        $theirs->forceFill(['subdomain' => 'othervenue', 'user_id' => $other->id, 'type' => 'venue', 'name' => 'Other Hall', 'email' => 'othervenue@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => now()])->save();
        $this->seatingPlan($theirs, 'Not Mine', [['Theirs', 1, 2]]);
        $event = $this->venueEvent($venue);
        $dots = SeatingPlan::find($main->id)->thumbnail(200)['dots'];

        $this->browse(function (Browser $browser) use ($event, $zeta, $main, $dots) {
            $this->openVenueEvent($browser, $event);
            $this->assertSame(0, (int) $browser->script('return document.querySelectorAll("#section-tickets a[data-seating-row]").length;')[0], 'a venue with plans is not offered one');
            $this->press($browser, '.ticket-tab[data-tab="seating"]');
            $this->assertSame([['', __('messages.seating_no_plan')], [(string) $main->id, 'Main House'], [(string) $zeta->id, 'Zeta Room']], $this->planOptions($browser));
            $this->typeInList($browser, '#seating_plan_id', 'main');
            $this->assertSame(['', '='.__('messages.seating_band_none'), 'Stalls=Stalls (6 seats)', 'Circle=Circle (2 seats)', 'Standing=Standing (50 seats)'], $this->bandSelects($browser)[0]);
            $this->assertSame('10 '.__('messages.seating_seats'), $this->seatingPane($browser)['seats'], 'every seat of the room, banded or not');
            $this->assertSame(array_map(fn ($d) => [(string) $d['x'], (string) $d['y'], $d['c'], '6', '0.75'], $dots), $browser->script('
                return Array.prototype.map.call(document.querySelectorAll('.json_encode(self::SEATING.' svg.h-20 circle').'), function (c) {
                    return ["cx", "cy", "fill", "r", "opacity"].map(function (a) { return c.getAttribute(a); });
                });
            ')[0]);
            $browser->script('window._skipUnsavedWarning = true;');
        });
    }
}
