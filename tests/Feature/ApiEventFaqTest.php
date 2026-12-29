<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventFaq;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * An event's FAQ over the API: `faqs` is read and written as a list of {id, question, answer,
 * anchor}. Absent keeps the stored list, `[]` clears it, a row with an id keeps what it did not
 * send, a row without one is matched by its words before it is new, and an id that is not this
 * event's is refused.
 */
class ApiEventFaqTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true]);
        Http::preventStrayRequests();
    }

    private function keyFor(User $owner): array
    {
        $raw = 'testapikey_'.Str::random(24);
        $owner->api_key = substr(hash('sha256', $raw), 0, 8);
        $owner->api_key_hash = Hash::make($raw);
        $owner->save();

        return ['X-API-Key' => $raw];
    }

    /** @return array{0: Event, 1: array, 2: EventFaq} */
    private function eventWithFaq(): array
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $faq = EventFaq::forceCreate(['event_id' => $event->id, 'question' => 'Parking?', 'answer' => 'Lot A', 'anchor' => 'parking', 'sort_order' => 0]);

        return [$event, $this->keyFor($owner), $faq];
    }

    private function update(Event $event, array $key, array $body)
    {
        return $this->putJson('/api/events/'.UrlUtils::encodeId($event->id), $body, $key);
    }

    public function test_a_new_event_takes_its_faq_and_ids_sent_with_it_are_dropped(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $key = $this->keyFor($owner);

        $response = $this->postJson('/api/events/'.$role->subdomain, [
            'name' => 'With questions',
            'starts_at' => now()->addWeek()->setTime(18, 0)->format('Y-m-d H:i:s'),
            'faqs' => [['id' => UrlUtils::encodeId(999), 'question' => 'Parking?', 'answer' => 'Lot A', 'anchor' => 'mine'], ['question' => 'Refunds?']],
        ], $key)->assertCreated();

        $response->assertJsonPath('data.faqs.0.question', 'Parking?')
            ->assertJsonPath('data.faqs.0.answer', 'Lot A')
            ->assertJsonPath('data.faqs.0.anchor', 'parking')
            ->assertJsonPath('data.faqs.1.answer', null);
        $this->assertSame(['id', 'question', 'answer', 'anchor'], array_keys($response->json('data.faqs.0')));
    }

    public function test_an_update_that_does_not_send_the_faq_keeps_it(): void
    {
        [$event, $key, $faq] = $this->eventWithFaq();

        $this->update($event, $key, ['name' => 'Renamed'])->assertOk()->assertJsonPath('data.faqs.0.id', UrlUtils::encodeId($faq->id));

        $this->assertSame('Lot A', $faq->fresh()->answer);
    }

    public function test_a_row_with_its_id_keeps_what_it_did_not_send(): void
    {
        [$event, $key, $faq] = $this->eventWithFaq();

        $this->update($event, $key, ['faqs' => [['id' => UrlUtils::encodeId($faq->id), 'answer' => 'Lot B']]])->assertOk();

        $this->assertSame(['Parking?', 'Lot B', 'parking'], [$faq->fresh()->question, $faq->fresh()->answer, $faq->fresh()->anchor]);
    }

    /** "Also change it on ..." is the form's, which shows what it will reach; the API changes one event. */
    public function test_the_forms_change_it_everywhere_is_not_the_apis(): void
    {
        [$event, $key, $faq] = $this->eventWithFaq();
        $sibling = $this->createEvent($event->creatorRole, ['creator_role_id' => $event->creator_role_id, 'starts_at' => now()->addMonth()->format('Y-m-d H:i:s')]);
        $same = EventFaq::forceCreate(['event_id' => $sibling->id, 'question' => 'Parking?', 'answer' => 'Lot A', 'anchor' => 'parking', 'sort_order' => 0]);

        $this->update($event, $key, ['faqs' => [['id' => UrlUtils::encodeId($faq->id), 'answer' => 'Lot B', 'also' => true]]])->assertOk();

        $this->assertSame(['Lot B', 'Lot A'], [$faq->fresh()->answer, $same->fresh()->answer]);
    }

    public function test_a_row_sent_again_without_its_id_keeps_its_address(): void
    {
        [$event, $key, $faq] = $this->eventWithFaq();

        $this->update($event, $key, ['faqs' => [['question' => 'Parking?', 'answer' => 'Lot C']]])->assertOk();

        $this->assertSame([$faq->id], EventFaq::where('event_id', $event->id)->pluck('id')->all());
        $this->assertSame('Lot C', $faq->fresh()->answer);
    }

    public function test_an_id_that_is_not_this_events_is_refused(): void
    {
        [$event, $key, $faq] = $this->eventWithFaq();
        [$other] = $this->eventWithFaq();
        $foreign = EventFaq::where('event_id', $other->id)->firstOrFail();

        $this->update($event, $key, ['faqs' => [['id' => UrlUtils::encodeId($foreign->id), 'answer' => 'Hijacked']]])
            ->assertStatus(422)->assertJsonValidationErrors(['faqs.0.id'], 'errors');

        $this->assertSame('Lot A', $foreign->fresh()->answer);
        $this->assertSame('Lot A', $faq->fresh()->answer);
    }

    public function test_an_invalid_row_is_refused_and_nothing_is_saved(): void
    {
        [$event, $key, $faq] = $this->eventWithFaq();

        $this->update($event, $key, ['name' => 'Renamed', 'faqs' => [['answer' => 'An answer to nothing']]])
            ->assertStatus(422)->assertJsonValidationErrors(['faqs.0.question'], 'errors');

        $this->assertNotSame('Renamed', $event->fresh()->name);
        $this->assertSame('Lot A', $faq->fresh()->answer);
    }

    public function test_an_empty_list_clears_the_faq(): void
    {
        [$event, $key] = $this->eventWithFaq();

        $this->update($event, $key, ['faqs' => []])->assertOk()->assertJsonPath('data.faqs', []);

        $this->assertSame(0, EventFaq::where('event_id', $event->id)->count());
    }

    public function test_a_stored_question_blanked_without_its_answer_is_refused(): void
    {
        [$event, $key, $faq] = $this->eventWithFaq();

        $this->update($event, $key, ['faqs' => [['id' => UrlUtils::encodeId($faq->id), 'question' => '']]])
            ->assertStatus(422)->assertJsonValidationErrors(['faqs.0.question'], 'errors');

        $this->assertSame('Lot A', $faq->fresh()->answer);
    }
}
