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
}
