<?php

namespace Tests\Browser;

use App\Models\Event;
use App\Models\EventFaq;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * An event's FAQ as an organizer writes it and a guest reads it: the row under About on the event
 * form, a starter question, a question typed by hand, Save, and the guest page opening the answer
 * a shared link names (#faq-<anchor>).
 *
 * tests/Feature/EventFaq*Test.php hold the save, the markup and the endpoints. This runs what only
 * a browser does: the editor is the page's Vue mixin (resources/js/pages/event-faq-editor.js), and
 * the guest page opens and marks the answer a link names with its own script.
 */
class EventFaqJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private User $owner;

    private Role $talent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now()]);

        $role = new Role;
        $role->subdomain = 'faqjourney';
        $role->user_id = $this->owner->id;
        $role->type = 'talent';
        $role->name = 'FAQ Journey Band';
        $role->email = 'faqjourney@gmail.com';
        $role->timezone = 'America/New_York';
        $role->email_verified_at = now();
        $role->plan_type = 'enterprise';
        $role->plan_expires = now()->addYear()->format('Y-m-d');
        $role->save();
        $role->users()->attach($this->owner->id, ['level' => 'owner']);
        $this->talent = $role->fresh();
    }

    private function makeEvent(): Event
    {
        $event = new Event;
        $event->user_id = $this->owner->id;
        $event->creator_role_id = $this->talent->id;
        $event->name = 'Harbor Jazz Night';
        $event->slug = 'harbor-jazz-night';
        $event->starts_at = Carbon::now()->addDays(10)->setTime(19, 0)->format('Y-m-d H:i:s');
        $event->duration = 3;
        $event->save();
        $event->roles()->attach($this->talent->id, ['is_accepted' => true]);

        return $event->fresh();
    }

    private function openEvent(Browser $browser, Event $event): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/faqjourney/edit-event/'.UrlUtils::encodeId($event->id).'?visit='.uniqid())
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.vueApp !== undefined', 15);
    }

    /** The FAQ row in the About card, opened. */
    private function openFaqRow(Browser $browser): void
    {
        $browser->script('document.getElementById("event-faq").scrollIntoView({ block: "center" });');
        $browser->pause(150)->click('#event-faq')
            ->waitUntil('document.getElementById("event-faq-body") && document.getElementById("event-faq-body").offsetParent !== null', 10);
    }

    /** Types into a field the way a person does, so Vue's v-model hears it. */
    private function type(Browser $browser, string $selector, string $value): void
    {
        $browser->script('
            var el = document.querySelector('.json_encode($selector).');
            el.focus();
            el.value = '.json_encode($value).';
            el.dispatchEvent(new Event("input", { bubbles: true }));
        ');
        $browser->pause(150);
    }

    private function save(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true; document.getElementById("edit-form").requestSubmit();');
        $browser->waitUntil('! window.location.pathname.includes("edit-event")', 25);
    }

    public function test_an_organizer_adds_a_question_and_a_guest_opens_the_answer_its_link_names(): void
    {
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openEvent($browser, $event);
            $this->openFaqRow($browser);

            // The save bar sits over the bottom of the window: bring the link to the middle first.
            $browser->script('document.querySelector(".faq-add").scrollIntoView({ block: "center" });');
            $browser->pause(150)->click('.faq-add')->waitFor('.faq-item.is-open input[id^="faq_q_"]', 10);
            $this->type($browser, '.faq-item.is-open input[id^="faq_q_"]', 'Is there parking?');
            $this->type($browser, '.faq-item.is-open textarea[id^="faq_a_"]', 'Yes, the garage on Pier Street is free after 6 pm.');

            // The row's summary names the question, before anything is saved.
            $this->assertStringContainsString('Is there parking?', $browser->script('return document.querySelector("#event-faq .event-row-summary").innerText;')[0]);

            $this->save($browser);
        });

        $faq = EventFaq::where('event_id', $event->id)->firstOrFail();
        $this->assertSame('Is there parking?', $faq->question);
        $this->assertSame('is-there-parking', $faq->anchor);

        $this->browse(function (Browser $browser) use ($event, $faq) {
            $browser->logout()
                ->visit('/faqjourney/'.$event->slug.'#faq-'.$faq->anchor)
                ->waitFor('#gp-faq', 15)
                // The link opens that answer and marks it, for the person who followed it.
                ->waitUntil('document.getElementById("faq-'.$faq->anchor.'").open === true', 10)
                ->assertSeeIn('#faq-'.$faq->anchor, 'the garage on Pier Street');

            $this->assertTrue($browser->script('return document.getElementById("faq-'.$faq->anchor.'").classList.contains("is-arrived");')[0]);
        });
    }

    public function test_a_starter_question_puts_the_cursor_in_its_answer_and_a_removed_one_can_come_back(): void
    {
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openEvent($browser, $event);
            $this->openFaqRow($browser);

            $browser->waitFor('.faq-starter:not(.is-used)', 10);
            $starter = trim($browser->script('return document.querySelector(".faq-starter:not(.is-used)").innerText;')[0], "+ \n");
            $browser->script('document.querySelector(".faq-starter:not(.is-used)").scrollIntoView({ block: "center" });');
            $browser->pause(150)->click('.faq-starter:not(.is-used)')->waitFor('.faq-item.is-open', 10)->pause(300);

            // The question is filled in, and the answer is where the cursor went.
            $this->assertSame($starter, $browser->script('return document.querySelector(".faq-item.is-open input[id^=\"faq_q_\"]").value;')[0]);
            $this->assertTrue($browser->script('return document.activeElement && document.activeElement.id.indexOf("faq_a_") === 0;')[0]);
            // The starter stays where it was, marked as used, so a second press cannot add it twice.
            $this->assertSame(1, $browser->script('return document.querySelectorAll(".faq-starter.is-used").length;')[0]);

            $this->type($browser, '.faq-item.is-open textarea[id^="faq_a_"]', 'Up to 48 hours before the doors open.');
            $browser->script('document.querySelector(".faq-item .is-remove").click();');
            $browser->waitFor('.faq-undo', 5);
            $this->assertSame(0, $browser->script('return document.querySelectorAll(".faq-item").length;')[0]);

            $browser->script('document.querySelector(".faq-undo").click();');
            $browser->waitFor('.faq-item', 5);
            $this->assertSame('Up to 48 hours before the doors open.', $browser->script('return document.querySelector(".faq-item textarea[id^=\"faq_a_\"]").value;')[0]);

            $this->save($browser);
        });

        $this->assertSame(1, EventFaq::where('event_id', $event->id)->count());
    }

    private function barText(Browser $browser): string
    {
        return trim(preg_replace('/\s+/', ' ', $browser->script('return document.querySelector(".event-save-status").innerText;')[0]));
    }

    /** What the form would send for names that start this way, in order. */
    private function posted(Browser $browser, string $prefix): array
    {
        return $browser->script('
            return Array.from(new FormData(document.getElementById("edit-form"))).filter(function (pair) {
                return pair[0].indexOf('.json_encode($prefix).') === 0;
            }).map(function (pair) { return pair[0] + "=" + pair[1]; });
        ')[0];
    }

    private function press(Browser $browser, string $selector): void
    {
        $browser->script('document.querySelector('.json_encode($selector).').scrollIntoView({ block: "center" });');
        $browser->pause(150)->click($selector)->pause(300);
    }

    private function questions(Browser $browser): array
    {
        return $browser->script('return Array.prototype.map.call(document.querySelectorAll(".faq-item input[id^=\'faq_q_\']"), function (el) { return el.value; });')[0];
    }

    private function row(int $n): string
    {
        return '.faq-item[data-faq-index="'.($n - 1).'"]';
    }

    /** A question dragged by its handle onto another (the drag events are sent by hand: WebDriver's mouse starts none). */
    private function dragQuestion(Browser $browser, int $from, int $to): void
    {
        $browser->driver->manage()->timeouts()->setScriptTimeout(20);
        $browser->driver->executeAsyncScript(<<<'JS'
            var from = arguments[0] - 1, to = arguments[1] - 1, done = arguments[2];
            var rows = Array.from(document.querySelectorAll('.faq-item')), data = new DataTransfer();
            var fire = function (el, type) { el.dispatchEvent(new DragEvent(type, { bubbles: true, cancelable: true, dataTransfer: data })); };
            var handle = rows[from].querySelector('.faq-drag');
            fire(handle, 'dragstart');
            setTimeout(function () { fire(rows[to], 'dragover'); fire(rows[to], 'drop'); fire(handle, 'dragend'); setTimeout(done, 300); }, 200);
        JS, [$from, $to]);
    }

    private function stored(Event $event): array
    {
        return EventFaq::where('event_id', $event->id)->orderBy('sort_order')->get()->map(fn ($faq) => [$faq->question, $faq->answer])->all();
    }

    /** Added, moved by button and by drag, removed and brought back, and saved: the order on the screen is the order stored. */
    public function test_questions_are_added_moved_removed_and_saved_in_their_order(): void
    {
        $event = $this->makeEvent();
        $saved = EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Is there parking?', 'answer' => 'Yes, on Pier Street.', 'anchor' => 'is-there-parking', 'sort_order' => 0]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openEvent($browser, $event);
            $browser->waitUntil('window.vueApp.dirtyArmed', 10)->pause(300);
            $this->openFaqRow($browser);
            $this->assertSame('No unsaved changes', $this->barText($browser), 'opening it is not an edit');
            $this->assertSame(['Is there parking?'], $this->questions($browser));

            foreach ([['Can I bring a camera?', 'Phones only.'], ['Is it all ages?', 'Eighteen and over.']] as [$question, $answer]) {
                $this->press($browser, '.faq-add');
                $browser->waitFor('.faq-item.is-open input[id^="faq_q_"]', 5);
                $this->type($browser, '.faq-item.is-open input[id^="faq_q_"]', $question);
                $this->type($browser, '.faq-item.is-open textarea[id^="faq_a_"]', $answer);
                $browser->script('document.querySelector(".faq-item.is-open .faq-fold").click();');
                $browser->pause(200);
            }
            $this->assertStringContainsString('Event', $this->barText($browser));
            $this->assertSame('Is there parking? · Can I bring a camera? · Is it all ages?', trim($browser->script('return document.querySelector("#event-faq .event-row-summary").innerText;')[0]));

            $this->press($browser, $this->row(3).' .faq-acts .faq-ibtn:nth-child(1)');
            $this->assertSame(['Is there parking?', 'Is it all ages?', 'Can I bring a camera?'], $this->questions($browser));
            $this->press($browser, $this->row(1).' .faq-acts .faq-ibtn:nth-child(2)');
            $this->assertSame(['Is it all ages?', 'Is there parking?', 'Can I bring a camera?'], $this->questions($browser));
            $this->dragQuestion($browser, 2, 3);
            $this->assertSame(['Is it all ages?', 'Can I bring a camera?', 'Is there parking?'], $this->questions($browser));

            // A question not saved yet goes and comes back; the saved one, going, is said by the bar.
            $this->press($browser, $this->row(2).' .faq-acts .is-remove');
            $this->assertSame(['Is it all ages?', 'Is there parking?'], $this->questions($browser));
            $this->assertStringNotContainsString(__('messages.faq_saving_removes'), $this->barText($browser));
            $this->press($browser, '.faq-undo');
            $this->assertSame(['Is it all ages?', 'Can I bring a camera?', 'Is there parking?'], $this->questions($browser));
            $this->press($browser, $this->row(3).' .faq-acts .is-remove');
            $this->assertStringContainsString(__('messages.faq_saving_removes'), $this->barText($browser));
            $this->press($browser, '.faq-undo');
            $this->assertStringNotContainsString(__('messages.faq_saving_removes'), $this->barText($browser));

            // The saved question reworded: still the stored row, so the link shared to it still answers.
            $this->type($browser, $this->row(3).' input[id^="faq_q_"]', 'Where do I park?');

            $this->assertSame(['faqs_submitted=1'], $this->posted($browser, 'faqs_submitted'));
            $this->assertSame([
                'faqs[0][id]=', 'faqs[0][question]=Is it all ages?', 'faqs[0][answer]=Eighteen and over.',
                'faqs[1][id]=', 'faqs[1][question]=Can I bring a camera?', 'faqs[1][answer]=Phones only.',
            ], array_slice($this->posted($browser, 'faqs['), 0, 6));
            $this->save($browser);
        });

        $this->assertSame([['Is it all ages?', 'Eighteen and over.'], ['Can I bring a camera?', 'Phones only.'], ['Where do I park?', 'Yes, on Pier Street.']], $this->stored($event));
        // The saved question is the same row, moved and reworded, never deleted and written again.
        $this->assertSame([$saved->id, 'is-there-parking'], EventFaq::where('event_id', $event->id)->where('question', 'Where do I park?')->get(['id', 'anchor'])->map(fn ($faq) => [$faq->id, $faq->anchor])->first());
    }

    /** An answer under no question: the browser's own check holds Save and the row says why. */
    public function test_an_answer_with_no_question_holds_the_save_and_says_so(): void
    {
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openEvent($browser, $event);
            $this->openFaqRow($browser);
            $this->press($browser, '.faq-add');
            $browser->waitFor('.faq-item.is-open textarea[id^="faq_a_"]', 5);
            $this->type($browser, '.faq-item.is-open textarea[id^="faq_a_"]', 'An answer to nothing.');
            $browser->script('document.querySelector(".faq-item.is-open .faq-fold").click();');
            $browser->pause(200);
            $browser->script('document.getElementById("event-faq").click();');
            $browser->pause(300);

            $browser->script('window.__heldHere = true; document.getElementById("edit-form").requestSubmit();');
            $browser->pause(800);
            $this->assertStringContainsString('edit-event', $browser->driver->getCurrentURL(), 'the save was held');
            // Held by the browser's own check, not refused by the server and drawn again.
            $this->assertTrue($browser->script('return window.__heldHere === true;')[0], 'the page was not sent');
            $this->assertTrue($browser->script('return document.getElementById("event-faq-body").offsetParent !== null;')[0], 'the row opened');
            $this->assertSame(__('messages.faq_question_needed'), trim($browser->script('return document.querySelector(".faq-item .faq-error").innerText;')[0]));

            $this->type($browser, '.faq-item input[id^="faq_q_"]', 'What is this?');
            $this->assertSame(0, $browser->script('return document.querySelectorAll(".faq-item .faq-error").length;')[0], 'typing a question clears it');
            $this->save($browser);
        });

        $this->assertSame([['What is this?', 'An answer to nothing.']], $this->stored($event));
    }

    /** Copied from another event of the schedule: the ticked ones are added, an unticked one is not. */
    public function test_questions_are_copied_from_another_event(): void
    {
        $source = $this->makeEvent();
        $source->forceFill(['name' => 'Last Spring', 'slug' => 'last-spring'])->save();
        EventFaq::forceCreate(['event_id' => $source->id, 'question' => 'Where is the entrance?', 'answer' => 'On the side street.', 'anchor' => 'where-is-the-entrance', 'sort_order' => 0]);
        EventFaq::forceCreate(['event_id' => $source->id, 'question' => 'Is there a coat check?', 'answer' => 'Yes.', 'anchor' => 'is-there-a-coat-check', 'sort_order' => 1]);
        $event = $this->makeEvent();

        $this->browse(function (Browser $browser) use ($event) {
            $this->openEvent($browser, $event);
            $this->openFaqRow($browser);
            $this->press($browser, '.faq-copy-open');
            $browser->waitFor('.faq-pick .faq-check', 10)->pause(300);
            $this->assertSame(2, $browser->script('return document.querySelectorAll(".faq-pick .faq-check").length;')[0]);
            $this->press($browser, '.faq-pick li:nth-child(2) .faq-check');
            $this->press($browser, '.faq-pick-btns button:last-child');
            $this->assertSame(['Where is the entrance?'], $this->questions($browser));
            $this->assertSame(0, $browser->script('return document.querySelectorAll(".faq-pick").length;')[0]);
            $this->save($browser);
        });

        $this->assertSame([['Where is the entrance?', 'On the side street.']], $this->stored($event));
    }

    /** After a refused save the questions are on screen as they were typed, in their order. */
    public function test_questions_are_on_screen_as_they_were_left_after_a_refused_save(): void
    {
        $event = $this->makeEvent();
        EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Stored?', 'answer' => 'Stored.', 'anchor' => 'stored', 'sort_order' => 0]);

        $this->browse(function (Browser $browser) use ($event) {
            $this->openEvent($browser, $event);
            $this->openFaqRow($browser);
            $this->press($browser, '.faq-add');
            $browser->waitFor('.faq-item.is-open input[id^="faq_q_"]', 5);
            $this->type($browser, '.faq-item.is-open input[id^="faq_q_"]', 'Typed?');
            $this->type($browser, '.faq-item.is-open textarea[id^="faq_a_"]', 'Typed.');
            $this->press($browser, $this->row(2).' .faq-acts .faq-ibtn:nth-child(1)');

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
            $browser->script('var name = document.getElementById("event_name"); name.value = "Harbor Jazz Night"; name.dispatchEvent(new Event("input", { bubbles: true }));');

            $this->assertSame(['Typed?', 'Stored?'], $this->questions($browser));
            $this->save($browser);
        });

        $this->assertSame([['Typed?', 'Typed.'], ['Stored?', 'Stored.']], $this->stored($event));
    }
}
