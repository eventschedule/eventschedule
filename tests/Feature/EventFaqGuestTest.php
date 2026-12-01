<?php

namespace Tests\Feature;

use App\Mail\TicketPurchase;
use App\Mail\TicketReminder;
use App\Models\DismissedNextStep;
use App\Models\Event;
use App\Models\EventFaq;
use App\Models\Role;
use App\Models\User;
use App\Services\Dashboard\FaqStep;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Where an event's FAQ reaches people: its guest page (event/partials/faq-section), the embed, the
 * ticket mails and the ticket page (FaqMailLinks), and the dashboard's "Answer common questions".
 */
class EventFaqGuestTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** @return array{0: User, 1: Role, 2: Event} */
    private function eventWith(array $faqs, array $attrs = []): array
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, $attrs + ['creator_role_id' => $role->id]);
        foreach ($faqs as $i => [$q, $a, $anchor]) {
            EventFaq::forceCreate(['event_id' => $event->id, 'question' => $q, 'answer' => $a, 'anchor' => $anchor, 'sort_order' => $i]);
        }

        return [$owner, $role, $event->fresh()];
    }

    public function test_the_page_shows_answered_questions_only_each_at_its_address(): void
    {
        [, $role, $event] = $this->eventWith([
            ['Is it <script>alert(1)</script>?', 'See [the map](https://example.com/map)', 'is-it'],
            ['Unanswered?', null, 'unanswered'],
        ]);

        $html = $this->get($this->guestEventUrl($role, $event))->assertOk()->getContent();

        $this->assertStringContainsString('id="gp-faq"', $html);
        $this->assertStringContainsString('id="faq-is-it"', $html);
        $this->assertStringNotContainsString('Unanswered?', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('Is it &lt;script&gt;alert(1)&lt;/script&gt;?', $html);
        $this->assertStringContainsString('rel="nofollow noreferrer noopener" target="_blank">the map</a>', $html);
        $this->assertStringContainsString('<button type="button" class="gk-faq-link" data-faq-link', $html, 'a link to copy');
        $this->assertStringContainsString('data-keep-with-form', $html, 'shown under the open checkout');
    }

    public function test_a_page_with_no_answered_question_has_no_faq(): void
    {
        [, $role, $event] = $this->eventWith([['Unanswered?', null, 'unanswered']]);

        $this->assertStringNotContainsString('id="gp-faq"', $this->get($this->guestEventUrl($role, $event))->assertOk()->getContent());
    }

    public function test_the_link_to_an_answer_on_a_recurring_event_names_no_date(): void
    {
        [, $role, $event] = $this->eventWith([['Parking?', 'Yes', 'parking']], ['days_of_week' => '0100000']);

        $html = $this->get($this->guestEventUrl($role, $event))->assertOk()->getContent();

        $this->assertSame(1, preg_match('/data-url="([^"]+)#faq-parking"/', $html, $m));
        $this->assertDoesNotMatchRegularExpression('#/\d{4}-\d{2}-\d{2}#', html_entity_decode($m[1]));
    }

    public function test_the_embed_shows_the_answers_without_a_link_to_copy(): void
    {
        [, $role, $event] = $this->eventWith([['Parking?', 'Yes', 'parking']]);

        $html = $this->get($this->guestEventUrl($role, $event).'?embed=true&view=event')->assertOk()->getContent();

        $this->assertStringContainsString('id="faq-parking"', $html);
        $this->assertStringNotContainsString('class="gk-faq-link"', $html);
    }

    public function test_the_pointer_shows_where_the_faq_is_far_down(): void
    {
        [, $role, $event] = $this->eventWith([['One?', 'A', 'one'], ['Two?', 'B', 'two'], ['Three?', 'C', 'three']]);

        $this->assertStringContainsString('href="#gp-faq"', $this->get($this->guestEventUrl($role, $event))->getContent());

        [, $role, $event] = $this->eventWith([['One?', 'A', 'one']]);

        $this->assertStringNotContainsString('href="#gp-faq"', $this->get($this->guestEventUrl($role, $event))->getContent());
    }

    public function test_the_purchase_mail_links_the_faq_and_the_reminder_lists_three(): void
    {
        [, $role, $event] = $this->eventWith([
            ['One?', 'A', 'one'], ['Two?', 'B', 'two'], ['Unanswered?', null, 'unanswered'], ['Three?', 'C', 'three'], ['Four?', 'D', 'four'],
        ], ['tickets_enabled' => true, 'ticket_currency_code' => 'USD']);
        $ticket = $this->createTicket($event, ['price' => 10]);
        $sale = $this->createSale($event, $role, [], $ticket);

        $purchase = (new TicketPurchase($sale, $event, $role))->render();
        $this->assertStringContainsString('#gp-faq', $purchase);
        $this->assertStringContainsString(__('messages.faq_read'), $purchase);

        $reminder = (new TicketReminder($sale, $event, $role))->render();
        foreach (['#faq-one', '#faq-two', '#faq-three'] as $anchor) {
            $this->assertStringContainsString($anchor, $reminder);
        }
        $this->assertStringNotContainsString('#faq-four', $reminder, 'three, no more');
        $this->assertStringNotContainsString('Unanswered?', $reminder);
    }

    public function test_the_mail_says_nothing_without_an_answered_question(): void
    {
        [, $role, $event] = $this->eventWith([['Unanswered?', null, 'unanswered']], ['tickets_enabled' => true, 'ticket_currency_code' => 'USD']);
        $sale = $this->createSale($event, $role, [], $this->createTicket($event, ['price' => 10]));

        $this->assertStringNotContainsString('#gp-faq', (new TicketPurchase($sale, $event, $role))->render());
        $this->assertStringNotContainsString(__('messages.faq_mail_label'), (new TicketReminder($sale, $event, $role))->render());
    }

    public function test_the_ticket_page_links_the_faq(): void
    {
        [, $role, $event] = $this->eventWith([['Parking?', 'Yes', 'parking']], ['tickets_enabled' => true, 'ticket_currency_code' => 'USD']);
        $sale = $this->createSale($event, $role, [], $this->createTicket($event, ['price' => 10]));

        $html = $this->get(route('ticket.view', ['event_id' => UrlUtils::encodeId($event->id), 'secret' => $sale->secret]))->assertOk()->getContent();

        $this->assertStringContainsString('#gp-faq"', $html);
        $this->assertStringContainsString(e(__('messages.faq_pointer')), $html);
    }

    public function test_the_dashboard_asks_for_the_faq_of_the_next_event_without_one(): void
    {
        [, $role, $event] = $this->eventWith([], ['starts_at' => now()->addDays(5)->setTime(12, 0)->format('Y-m-d H:i:s')]);
        $this->createEvent($role, ['creator_role_id' => $role->id, 'starts_at' => now()->addDays(2)->setTime(12, 0)->format('Y-m-d H:i:s'), 'appointment_type_id' => $this->createAppointmentType($role)->id]);

        $items = collect();
        $this->assertTrue((new FaqStep(collect([$role])))->push($items, $role, false));
        $this->assertSame('next_step_faq', $items[0]['type']);
        $this->assertStringContainsString(UrlUtils::encodeId($event->id).'#section-faq', $items[0]['url'], 'the event, never the booking');
        $this->assertContains('next_step_faq', DismissedNextStep::STEP_TYPES, 'it can be dismissed');

        $this->assertFalse((new FaqStep(collect([$role])))->push(collect(), $role, true), 'dismissed');

        EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Q?', 'answer' => 'A', 'anchor' => 'q', 'sort_order' => 0]);
        $this->assertFalse((new FaqStep(collect([$role])))->push(collect(), $role, false), 'an event with questions is not asked about');
    }
}
