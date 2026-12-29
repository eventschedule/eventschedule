<?php

namespace Tests\Feature;

use App\Actions\Events\Save\EventFields;
use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\BackupJob;
use App\Models\Event;
use App\Models\EventFaq;
use App\Models\EventFeedItem;
use App\Models\Role;
use App\Models\User;
use App\Services\Backups\BackupExporter;
use App\Services\Backups\BackupImporter;
use App\Services\Events\ClonePayload;
use App\Services\Events\Faq\FaqAnchors;
use App\Services\Events\Faq\FaqMarkdown;
use App\Services\Feeds\FeedEventWriter;
use App\Services\Translation\TranslationQueue;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Characterization\Concerns\SavesEventsOverHttp;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * An event's FAQ (App\Models\EventFaq): what the event form saves, the addresses its answers get,
 * and what carries it (a copy, a feed's check, the translation pass). The guest page and the mail
 * have their own cases below; propagation is EventFaqPropagationTest.
 */
class EventFaqTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SavesEventsOverHttp;

    /** @return array{0: User, 1: Role, 2: Event} */
    private function ownEvent(array $attrs = []): array
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, $attrs + ['creator_role_id' => $role->id]);

        return [$owner, $role, $event];
    }

    private function save(User $owner, Role $role, Event $event, array $faqs, array $more = [])
    {
        return $this->putUpdateEvent($owner, $role, $event, ['faqs_submitted' => '1', 'faqs' => $faqs] + $more);
    }

    private function faqs(Event $event): array
    {
        return EventFaq::where('event_id', $event->id)->orderBy('sort_order')->get(['question', 'answer', 'anchor'])
            ->map(fn ($f) => [$f->question, $f->answer, $f->anchor])->all();
    }

    public function test_the_form_saves_the_questions_in_their_order_with_an_address_each(): void
    {
        [$owner, $role, $event] = $this->ownEvent();

        $this->save($owner, $role, $event, [
            ['question' => 'Is there parking?', 'answer' => 'Yes, behind the hall.'],
            ['question' => 'Can I get a refund?', 'answer' => ''],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame([
            ['Is there parking?', 'Yes, behind the hall.', 'is-there-parking'],
            ['Can I get a refund?', null, 'can-i-get-a-refund'],
        ], $this->faqs($event));
        $this->assertSame('<p>Yes, behind the hall.</p>', EventFaq::where('anchor', 'is-there-parking')->value('answer_html'));
    }

    public function test_a_new_event_keeps_the_questions_its_form_posted(): void
    {
        [$owner, $role] = $this->ownEvent();

        $this->actingAs($owner)->post(route('event.store', ['subdomain' => $role->subdomain]), [
            'name' => 'Opening night', 'starts_at' => now()->addWeek()->format('Y-m-d').' 19:00:00', 'duration' => 2,
            'faqs_submitted' => '1', 'faqs' => [['question' => 'Is there parking?', 'answer' => 'Yes']],
        ])->assertSessionHasNoErrors();

        $this->assertSame([['Is there parking?', 'Yes', 'is-there-parking']], $this->faqs(Event::where('name', 'Opening night')->sole()));
    }

    public function test_a_save_without_the_marker_leaves_the_faq_alone(): void
    {
        [$owner, $role, $event] = $this->ownEvent();
        EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Kept?', 'answer' => 'Yes', 'anchor' => 'kept', 'sort_order' => 0]);

        // A page whose script never started posts no marker, and its empty list is not "remove all".
        $this->putUpdateEvent($owner, $role, $event, ['faqs' => []])->assertRedirect();
        $this->putUpdateEvent($owner, $role, $event)->assertRedirect();

        $this->assertSame([['Kept?', 'Yes', 'kept']], $this->faqs($event));
    }

    public function test_an_empty_list_with_the_marker_removes_every_question(): void
    {
        [$owner, $role, $event] = $this->ownEvent();
        EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Gone?', 'answer' => 'Yes', 'anchor' => 'gone', 'sort_order' => 0]);

        $this->putUpdateEvent($owner, $role, $event, ['faqs_submitted' => '1'])->assertRedirect();

        $this->assertSame([], $this->faqs($event));
    }

    public function test_an_answer_without_a_question_is_refused_and_nothing_is_saved(): void
    {
        [$owner, $role, $event] = $this->ownEvent();

        $this->save($owner, $role, $event, [
            ['question' => 'Is there parking?', 'answer' => 'Yes'],
            ['question' => '', 'answer' => 'An answer to nothing'],
        ], ['name' => 'Renamed'])->assertSessionHasErrors(['faqs.1.question' => __('messages.faq_question_needed')]);

        $this->assertSame([], $this->faqs($event));
        $this->assertNotSame('Renamed', $event->fresh()->name);
    }

    public function test_the_limits_are_refused(): void
    {
        [$owner, $role, $event] = $this->ownEvent();

        $many = array_fill(0, EventFaq::MAX_PER_EVENT + 1, ['question' => 'Q?', 'answer' => 'A']);
        $this->save($owner, $role, $event, $many)->assertSessionHasErrors('faqs');

        $this->save($owner, $role, $event, [['question' => str_repeat('q', 256), 'answer' => 'A']])->assertSessionHasErrors('faqs.0.question');
        $this->save($owner, $role, $event, [['question' => 'Long?', 'answer' => str_repeat('a', 5001)]])->assertSessionHasErrors('faqs.0.answer');

        $this->assertSame([], $this->faqs($event));
    }

    public function test_a_row_with_neither_question_nor_answer_is_dropped(): void
    {
        [$owner, $role, $event] = $this->ownEvent();

        $this->save($owner, $role, $event, [['question' => '', 'answer' => ''], ['question' => 'Real?', 'answer' => 'Yes']])->assertSessionHasNoErrors();

        $this->assertSame([['Real?', 'Yes', 'real']], $this->faqs($event));
    }

    public function test_an_address_does_not_change_when_the_question_is_reworded(): void
    {
        [$owner, $role, $event] = $this->ownEvent();
        $this->save($owner, $role, $event, [['question' => 'Is there parking?', 'answer' => 'Yes']]);
        $faq = EventFaq::where('event_id', $event->id)->firstOrFail();

        $this->save($owner, $role, $event, [['id' => $faq->id, 'question' => 'Where do I park?', 'answer' => 'Behind the hall']]);

        $this->assertSame([['Where do I park?', 'Behind the hall', 'is-there-parking']], $this->faqs($event));
        $this->assertSame($faq->id, EventFaq::where('event_id', $event->id)->value('id'), 'the same row, not a new one');
    }

    public function test_a_question_with_no_latin_words_gets_a_number_that_is_never_reused(): void
    {
        [$owner, $role, $event] = $this->ownEvent();

        $this->save($owner, $role, $event, [['question' => 'יש חניה?', 'answer' => 'כן'], ['question' => '駐車場は?', 'answer' => 'はい']]);
        $this->assertSame(['q1', 'q2'], array_column($this->faqs($event), 2));

        // q2 deleted, a new one added: q3, never q2 again.
        $q1 = EventFaq::where('event_id', $event->id)->where('anchor', 'q1')->value('id');
        $this->save($owner, $role, $event, [['id' => $q1, 'question' => 'יש חניה?', 'answer' => 'כן'], ['question' => 'מתי נפתחות הדלתות?', 'answer' => 'בשבע']]);

        $this->assertSame(['q1', 'q3'], array_column($this->faqs($event), 2));
        $this->assertSame(3, (int) DB::table('events')->where('id', $event->id)->value('faq_anchor_seq'));
    }

    public function test_two_questions_with_the_same_words_get_two_addresses(): void
    {
        [$owner, $role, $event] = $this->ownEvent();

        $this->save($owner, $role, $event, [['question' => 'Parking?', 'answer' => 'Lot A'], ['question' => 'Parking!', 'answer' => 'Lot B']]);

        $this->assertSame(['parking', 'parking-2'], array_column($this->faqs($event), 2));
    }

    public function test_a_sent_anchor_is_ignored(): void
    {
        [$owner, $role, $event] = $this->ownEvent();

        $this->save($owner, $role, $event, [['question' => 'Parking?', 'answer' => 'Yes', 'anchor' => 'evil"onload']]);

        $this->assertSame('parking', EventFaq::where('event_id', $event->id)->value('anchor'));
    }

    public function test_a_list_sent_again_without_ids_keeps_every_address(): void
    {
        [$owner, $role, $event] = $this->ownEvent();
        $this->save($owner, $role, $event, [['question' => 'יש חניה?', 'answer' => 'כן'], ['question' => 'Refunds?', 'answer' => 'No']]);
        $before = EventFaq::where('event_id', $event->id)->orderBy('sort_order')->pluck('anchor', 'id')->all();

        $this->save($owner, $role, $event, [['question' => 'Refunds?', 'answer' => 'Up to a week before'], ['question' => 'יש חניה?', 'answer' => 'כן']]);

        $after = EventFaq::where('event_id', $event->id)->orderBy('sort_order')->get();
        $this->assertSame(['Refunds?', 'יש חניה?'], $after->pluck('question')->all(), 'reordered');
        $this->assertEqualsCanonicalizing($before, $after->pluck('anchor', 'id')->all(), 'the same rows and addresses');
        $this->assertSame(2, (int) DB::table('events')->where('id', $event->id)->value('faq_anchor_seq') + 1, 'no number was spent');
    }

    public function test_an_id_from_another_event_on_the_form_makes_a_new_question_there(): void
    {
        [$owner, $role, $event] = $this->ownEvent();
        $other = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $foreign = EventFaq::forceCreate(['event_id' => $other->id, 'question' => 'Theirs?', 'answer' => 'Yes', 'anchor' => 'theirs', 'sort_order' => 0]);

        $this->save($owner, $role, $event, [['id' => $foreign->id, 'question' => 'Mine?', 'answer' => 'Yes']]);

        $this->assertSame('Theirs?', $foreign->fresh()->question);
        $this->assertSame([['Mine?', 'Yes', 'mine']], $this->faqs($event));
    }

    public function test_a_door_that_hands_no_faq_cannot_write_one(): void
    {
        // The public submit form, the AI import, the feeds and the calendar imports build their
        // input without FaqRows: whatever they carry in the request is not read.
        [, $role, $event] = $this->ownEvent();
        $request = Request::create('/', 'POST', ['name' => 'Through another door', 'starts_at' => '2026-08-15 20:00:00', 'faqs_submitted' => '1', 'faqs' => [['question' => 'Smuggled?', 'answer' => 'Yes']]]);
        $request->setUserResolver(fn () => $role->user);

        $input = new SaveEventInput($role, EventFields::fromRequest($request), $role->user, $event, false);
        $this->assertNull($input->faqs);
        app(SaveEvent::class)->handle($input);

        $this->assertSame([], $this->faqs($event));
    }

    public function test_a_change_to_the_faq_alone_moves_the_events_last_modified(): void
    {
        [$owner, $role, $event] = $this->ownEvent();
        DB::table('events')->where('id', $event->id)->update(['updated_at' => '2026-01-02 03:04:05']);

        $this->save($owner, $role, $event->fresh(), [['question' => 'New?', 'answer' => 'Yes']], [
            'name' => $event->name, 'starts_at' => $event->starts_at, 'duration' => $event->duration,
        ]);

        $this->assertNotSame('2026-01-02 03:04:05', (string) DB::table('events')->where('id', $event->id)->value('updated_at'));
    }

    public function test_the_answer_renderer_keeps_only_light_markdown(): void
    {
        $html = FaqMarkdown::toHtml("# Big\n\nSee [the map](https://example.com/map) or https://example.com\n\n- one\n\n<script>alert(1)</script>\n\n![x](https://example.com/a.png) [bad](javascript:alert(1))");

        $this->assertStringContainsString('<p>Big</p>', $html, 'no heading');
        $this->assertStringContainsString('<a href="https://example.com/map" rel="nofollow noreferrer noopener" target="_blank">the map</a>', $html);
        $this->assertStringContainsString('<a href="https://example.com" rel="nofollow noreferrer noopener" target="_blank">', $html, 'a bare address is a link');
        $this->assertStringContainsString('<li>one</li>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html, 'raw HTML is shown as typed');
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString(' id=', $html);
    }

    public function test_the_anchor_slug_is_cut_at_a_word(): void
    {
        $slug = FaqAnchors::slug('Can I get a refund if I cannot come to the event at all, or only later?');

        $this->assertLessThanOrEqual(FaqAnchors::MAX_SLUG, strlen($slug));
        $this->assertSame('can-i-get-a-refund-if-i-cannot-come-to-the-event', $slug);
    }

    public function test_a_copy_carries_the_questions_without_ids_or_addresses(): void
    {
        [, , $event] = $this->ownEvent();
        EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Parking?', 'answer' => 'Yes', 'anchor' => 'parking', 'sort_order' => 0]);
        EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Refund?', 'answer' => null, 'anchor' => 'refund', 'sort_order' => 1]);

        $this->assertSame([
            ['question' => 'Parking?', 'answer' => 'Yes'],
            ['question' => 'Refund?', 'answer' => null],
        ], ClonePayload::of($event->fresh())['faqs']);
    }

    public function test_a_feed_leaves_an_event_with_an_faq_to_its_owner(): void
    {
        [, , $event] = $this->ownEvent();
        $writer = app(FeedEventWriter::class);
        $item = new EventFeedItem;
        $item->imported = ['row' => $writer->held($event) + ['flyer' => $event->getAttributes()['flyer_image_url'] ?? null]];

        $this->assertFalse($writer->hasOwnersWork($event, $item), 'sanity check: nothing of the owner\'s yet');
        EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Parking?', 'answer' => 'Yes', 'anchor' => 'parking', 'sort_order' => 0]);

        $this->assertTrue($writer->hasOwnersWork($event, $item));
    }

    public function test_the_translation_queue_takes_answered_questions_only(): void
    {
        [, , $event] = $this->ownEvent();
        $answered = EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Parking?', 'answer' => 'Yes', 'anchor' => 'parking', 'sort_order' => 0]);
        EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Refund?', 'answer' => null, 'anchor' => 'refund', 'sort_order' => 1]);

        $this->assertSame([$answered->id], TranslationQueue::eventFaqs($event->id)->pluck('id')->all());
    }

    public function test_an_edited_answer_drops_its_translation(): void
    {
        [, , $event] = $this->ownEvent();
        $faq = EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Parking?', 'question_en' => 'Parken?', 'answer' => 'Yes', 'answer_en' => 'Ja', 'anchor' => 'parking', 'sort_order' => 0]);
        $this->assertSame('<p>Ja</p>', $faq->fresh()->answer_html_en);

        $faq->update(['answer' => 'Yes, free']);

        $this->assertSame([null, 'Parken?', null], [$faq->answer_en, $faq->question_en, $faq->fresh()->answer_html_en]);
    }

    /** The island's `faq` as the page's script reads it. */
    private function faqIsland(string $html): ?array
    {
        $this->assertSame(1, preg_match('/^\s*faq: (.*),\s*$/m', $html, $seed), 'the FAQ seed was not found on the page');

        return json_decode($seed[1], true);
    }

    private function editPage(User $owner, Role $role, Event $event): string
    {
        return $this->actingAs($owner)->get(route('event.edit', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))->assertOk()->getContent();
    }

    public function test_the_form_hands_the_questions_to_its_script_and_nowhere_else(): void
    {
        [$owner, $role, $event] = $this->ownEvent();
        EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Is it {{ 7*7 }}?', 'answer' => '<b>Bold</b>', 'anchor' => 'is-it-7-7', 'sort_order' => 0]);

        $html = $this->editPage($owner, $role, $event);
        $faq = $this->faqIsland($html);

        $this->assertSame('Is it {{ 7*7 }}?', $faq['items'][0]['q']);
        $this->assertSame('is-it-7-7', $faq['items'][0]['anchor']);
        $this->assertTrue($faq['hasSaved']);
        // Only through the island, never as a text node of the Vue template.
        $this->assertStringNotContainsString('7*7', preg_replace('#<script\b[^>]*>.*?</script>#s', '', $html));
        $this->assertStringNotContainsString('<b>Bold</b>', $html);
        // The marker is Vue's to render: without a running script, no list is posted. The component
        // (resources/js/pages/event-edit/EventFaq.vue) draws it, and the page does not.
        $this->assertStringNotContainsString('name="faqs_submitted"', $html);
        $this->assertStringContainsString('<event-faq :faq="faq"', $html);
        $this->assertStringContainsString('<input type="hidden" name="faqs_submitted" value="1">', file_get_contents(resource_path('js/pages/event-edit/EventFaq.vue')));
        $this->assertStringContainsString('id="event-faq"', $html);
    }

    public function test_a_refused_save_comes_back_with_what_was_typed(): void
    {
        [$owner, $role, $event] = $this->ownEvent();
        $kept = EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Parking?', 'answer' => 'Yes', 'anchor' => 'parking', 'sort_order' => 0]);

        $this->from(route('event.edit', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))
            ->save($owner, $role, $event, [
                ['id' => $kept->id, 'question' => 'Parking?', 'answer' => 'Lot B'],
                ['question' => '', 'answer' => 'An answer to nothing'],
            ])->assertSessionHasErrors('faqs.1.question');

        $faq = $this->faqIsland($this->editPage($owner, $role, $event));

        $this->assertTrue($faq['open'], 'the row opens on the message');
        $this->assertSame(['Lot B', 'An answer to nothing'], array_column($faq['items'], 'a'));
        $this->assertSame($kept->id, $faq['items'][0]['id']);
        $this->assertSame('Yes', $faq['items'][0]['savedA']);
        $this->assertSame(__('messages.faq_question_needed'), $faq['items'][1]['err']);
    }

    public function test_a_new_event_that_is_refused_keeps_its_questions(): void
    {
        [$owner, $role] = $this->ownEvent();
        $form = route('event.create', ['subdomain' => $role->subdomain]);

        $this->actingAs($owner)->from($form)->post(route('event.store', ['subdomain' => $role->subdomain]), [
            'name' => '', 'faqs_submitted' => '1', 'faqs' => [['question' => 'Parking?', 'answer' => 'Lot B']],
        ])->assertRedirect($form)->assertSessionHasErrors('name');

        $faq = $this->faqIsland($this->actingAs($owner)->get($form)->assertOk()->getContent());
        $this->assertSame([['Parking?', 'Lot B']], array_map(fn ($item) => [$item['q'], $item['a']], $faq['items']));
    }

    /** A page whose script never started posts no marker, and its row has nothing to open on. */
    public function test_a_post_without_the_lists_marker_leaves_the_row_as_stored(): void
    {
        [$owner, $role, $event] = $this->ownEvent();
        EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Refunds?', 'answer' => 'No.', 'anchor' => 'refunds', 'sort_order' => 0]);
        $form = route('event.edit', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]);

        $this->from($form)->putUpdateEvent($owner, $role, $event, ['faqs' => [['question' => '', 'answer' => 'An answer to nothing']]])
            ->assertSessionHasErrors('faqs.0.question');

        $faq = $this->faqIsland($this->editPage($owner, $role, $event));
        $this->assertSame(['Refunds?'], array_column($faq['items'], 'q'));
        $this->assertFalse($faq['open']);
    }

    public function test_a_refusal_about_something_else_leaves_the_row_closed_and_keeps_the_tick(): void
    {
        [$owner, $role, $event] = $this->ownEvent();

        $this->from(route('event.edit', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))
            ->save($owner, $role, $event, [['question' => 'Parking?', 'answer' => 'Lot B', 'also' => '1'], ['question' => 'Refunds?', 'answer' => 'No', 'also' => '0']], ['name' => ''])
            ->assertSessionHasErrors('name');

        $faq = $this->faqIsland($this->editPage($owner, $role, $event));

        $this->assertSame(['Parking?', 'Refunds?'], array_column($faq['items'], 'q'));
        $this->assertSame([true, false], array_column($faq['items'], 'also'));
        $this->assertFalse($faq['open'], 'nothing in the row is wrong');
    }

    public function test_an_answer_that_is_refused_says_so_beside_its_question(): void
    {
        [$owner, $role, $event] = $this->ownEvent();

        $this->from(route('event.edit', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))
            ->save($owner, $role, $event, [['question' => 'Parking?', 'answer' => str_repeat('a', EventFaq::ANSWER_MAX + 1)]])
            ->assertSessionHasErrors('faqs.0.answer');
        $said = session('errors')->getBag('default')->first('faqs.0.answer');

        $faq = $this->faqIsland($this->editPage($owner, $role, $event));

        $this->assertNotSame('', $said);
        $this->assertSame($said, $faq['items'][0]['err']);
        $this->assertTrue($faq['open']);
    }

    public function test_a_duplicate_starts_with_the_questions_of_its_source(): void
    {
        [$owner, $role, $event] = $this->ownEvent();
        EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Parking?', 'answer' => 'Lot A', 'anchor' => 'parking', 'sort_order' => 0]);

        $this->actingAs($owner)->get(route('event.clone', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))->assertRedirect();
        $faq = $this->faqIsland($this->actingAs($owner)->get(route('event.create', ['subdomain' => $role->subdomain]))->assertOk()->getContent());

        $this->assertSame([['Parking?', 'Lot A', null]], array_map(fn ($it) => [$it['q'], $it['a'], $it['id']], $faq['items']));
        $this->assertFalse($faq['hasSaved']);
    }

    public function test_the_row_names_the_events_its_answer_also_stands_on(): void
    {
        [$owner, $role, $event] = $this->ownEvent();
        $faq = EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Refunds?', 'answer' => 'No.', 'anchor' => 'refunds', 'sort_order' => 0]);
        foreach (['Spring Gala', 'May Meetup', 'June Jam', 'July Jam'] as $i => $name) {
            $other = $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => $name, 'starts_at' => now()->addDays(10 + $i)->setTime(12, 0)->format('Y-m-d H:i:s')]);
            EventFaq::forceCreate(['event_id' => $other->id, 'question' => 'Refunds?', 'answer' => 'No.', 'anchor' => 'refunds', 'sort_order' => 0]);
        }

        $island = $this->faqIsland($this->editPage($owner, $role, $event));

        $this->assertSame(__('messages.faq_names_and_more', ['names' => 'Spring Gala, May Meetup', 'count' => 2]), $island['alsoOn'][$faq->id]);
        $this->assertSame('July Jam', $island['source']['name'], 'the latest event with questions');
    }

    public function test_a_backup_brings_the_questions_back_with_their_addresses(): void
    {
        [$owner, $role, $event] = $this->ownEvent();
        EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Parking?', 'answer' => 'See [the map](https://example.com/map)', 'anchor' => 'parking', 'sort_order' => 0]);
        EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'יש חניה?', 'answer' => 'כן', 'anchor' => 'q4', 'sort_order' => 1]);

        $exportJob = BackupJob::create(['user_id' => $owner->id, 'type' => 'export', 'status' => 'processing']);
        $data = app(BackupExporter::class)->exportSchedules([$role->fresh()], false, $exportJob)['json'];
        $rows = &$data['schedules'][0]['events'][0]['faqs'];
        $this->assertSame(['parking', 'q4'], array_column($rows, 'anchor'));

        // A hand-edited archive: a bad anchor, a clash, an answer with no question, too long a question.
        $rows[] = ['question' => 'Bad?', 'answer' => 'x', 'anchor' => 'x" onclick="1'];
        $rows[] = ['question' => 'Clash?', 'answer' => 'y', 'anchor' => 'parking'];
        $rows[] = ['question' => '', 'answer' => 'No question'];
        $rows[] = ['question' => str_repeat('L', 400), 'answer' => 'z', 'anchor' => 'long'];
        unset($rows);

        $importJob = BackupJob::create(['user_id' => $owner->id, 'type' => 'import', 'status' => 'processing']);
        app(BackupImporter::class)->importSchedules($data, [0], $owner->id, $importJob);

        $copy = Event::where('id', '!=', $event->id)->where('name', $event->name)->latest('id')->firstOrFail();
        $restored = EventFaq::where('event_id', $copy->id)->orderBy('sort_order')->get();

        $this->assertSame(['parking', 'q4', 'bad', 'clash', 'long'], $restored->pluck('anchor')->all());
        $this->assertStringContainsString('rel="nofollow noreferrer noopener"', $restored[0]->answer_html);
        $this->assertSame(255, mb_strlen($restored[4]->question));
        $this->assertSame(4, (int) DB::table('events')->where('id', $copy->id)->value('faq_anchor_seq'), 'a later q<n> never takes q4');
    }

    public function test_a_copy_of_a_question_placed_above_it_does_not_take_its_address(): void
    {
        [$owner, $role, $event] = $this->ownEvent();
        $this->save($owner, $role, $event, [['question' => 'Parking?', 'answer' => 'Lot A']]);
        $original = EventFaq::where('event_id', $event->id)->firstOrFail();

        $this->save($owner, $role, $event, [['question' => 'Parking?', 'answer' => 'Copied'], ['id' => $original->id, 'question' => 'Parking?', 'answer' => 'Lot A']]);

        $this->assertSame(['parking', 'Lot A'], [$original->fresh()->anchor, $original->fresh()->answer]);
        $this->assertSame('parking-2', EventFaq::where('event_id', $event->id)->where('id', '!=', $original->id)->value('anchor'));
    }

    public function test_a_long_answer_of_bare_addresses_still_saves(): void
    {
        [$owner, $role, $event] = $this->ownEvent();

        $this->save($owner, $role, $event, [['question' => 'Links?', 'answer' => trim(str_repeat('www.a ', 830))]])->assertSessionHasNoErrors();

        $this->assertGreaterThan(65535, strlen((string) EventFaq::where('event_id', $event->id)->value('answer_html')));
    }

    public function test_a_refused_list_of_the_wrong_shape_still_opens_the_form(): void
    {
        [$owner, $role, $event] = $this->ownEvent();

        $this->save($owner, $role, $event, [['question' => ['x'], 'answer' => ['y']]])->assertSessionHasErrors();

        $this->editPage($owner, $role, $event);
    }

    public function test_an_archived_anchor_past_the_counter_gets_a_new_one(): void
    {
        $this->assertFalse(FaqAnchors::isValid('q99999'));
        $this->assertTrue(FaqAnchors::isValid('q42'));
    }
}
