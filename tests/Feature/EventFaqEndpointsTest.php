<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventFaq;
use App\Models\Role;
use App\Models\UsageDaily;
use App\Models\User;
use App\Services\Admin\UsageTrackingService;
use App\Services\Ai\GeminiClient;
use App\Services\Demo\DemoService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the event form's FAQ row asks while it is open (EventFaqController): the events to copy
 * questions from, one event's questions, and suggestions from the AI. Each is read only, and each
 * is the schedule's editors' alone.
 */
class EventFaqEndpointsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        GeminiClient::fakeResponses(null);
        parent::tearDown();
    }

    private function faq(Event $event, string $question, ?string $answer = 'Yes'): EventFaq
    {
        return EventFaq::forceCreate(['event_id' => $event->id, 'question' => $question, 'answer' => $answer, 'anchor' => 'a'.$event->id.'-'.md5($question), 'sort_order' => 0]);
    }

    /** @return array{0: User, 1: Role} */
    private function schedule(array $attrs = []): array
    {
        $owner = $this->createOwner();

        return [$owner, $this->createRole($owner, 'talent', $attrs)];
    }

    public function test_the_sources_are_the_schedules_own_events_with_questions(): void
    {
        [$owner, $role] = $this->schedule();
        $with = $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'Spring Gala']);
        $this->faq($with, 'Parking?');
        $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'No questions']);
        $current = $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'This one']);
        $this->faq($current, 'Refunds?');
        $booking = $this->createEvent($role, ['creator_role_id' => $role->id, 'name' => 'A guest', 'appointment_type_id' => $this->createAppointmentType($role)->id]);
        $this->faq($booking, 'Booked?');

        $this->actingAs($owner)->getJson(route('event.faq_sources', ['subdomain' => $role->subdomain, 'except' => UrlUtils::encodeId($current->id)]))
            ->assertOk()
            ->assertJsonPath('events.0.name', 'Spring Gala')
            ->assertJsonPath('events.0.hash', UrlUtils::encodeId($with->id))
            ->assertJsonCount(1, 'events');

        $this->actingAs($this->createOwner())->getJson(route('event.faq_sources', ['subdomain' => $role->subdomain]))->assertForbidden();
    }

    public function test_an_events_questions_are_read_only_by_who_may_edit_it(): void
    {
        [$owner, $role] = $this->schedule();
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $this->faq($event, 'Parking?', 'Lot A');
        $this->faq($event, 'Refunds?', null);

        $this->actingAs($owner)->getJson(route('event.faqs', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))
            ->assertOk()
            ->assertJsonPath('faqs.0.question', 'Parking?')
            ->assertJsonPath('faqs.0.answer', 'Lot A')
            ->assertJsonPath('faqs.1.answer', '');

        // Another schedule's event, through a schedule the person does edit.
        [$other, $otherRole] = $this->schedule();
        $this->actingAs($other)->getJson(route('event.faqs', ['subdomain' => $otherRole->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))->assertForbidden();
        $this->actingAs($other)->getJson(route('event.faqs', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))->assertForbidden();
    }

    public function test_a_bookings_questions_are_not_offered(): void
    {
        [$owner, $role] = $this->schedule();
        $booking = $this->createEvent($role, ['creator_role_id' => $role->id, 'appointment_type_id' => $this->createAppointmentType($role)->id]);
        $this->faq($booking, 'Booked?');

        $this->actingAs($owner)->getJson(route('event.faqs', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($booking->id)]))->assertForbidden();
    }

    private function suggest(User $user, Role $role, array $body = [])
    {
        return $this->actingAs($user)->postJson(route('event.faq_suggestions', ['subdomain' => $role->subdomain]), $body + [
            'name' => 'Harbor Jazz Night',
            'description' => 'Doors open at 6:30 pm. The bar is open all night.',
            'venue' => 'The Harbor Room',
            'tickets' => true,
            'existing' => ['Is there parking?'],
        ]);
    }

    public function test_suggestions_come_back_answered_only_from_the_events_details(): void
    {
        config(['app.hosted' => true, 'services.google.gemini_key' => 'test-key']);
        [$owner, $role] = $this->schedule();
        $prompts = [];
        GeminiClient::fakeResponses(function ($prompt) use (&$prompts) {
            $prompts[] = $prompt;

            return ['faqs' => [
                ['question' => 'When do doors open?', 'answer' => "Doors open at 6:30 pm \u{2014} half an hour early."],
                ['question' => 'Can I get a refund?', 'answer' => ''],
                ['question' => '', 'answer' => 'Dropped'],
            ]];
        });

        $this->suggest($owner, $role)
            ->assertOk()
            ->assertJsonPath('faqs.0.question', 'When do doors open?')
            ->assertJsonPath('faqs.0.answer', 'Doors open at 6:30 pm - half an hour early.')
            ->assertJsonPath('faqs.1.answer', '')
            ->assertJsonCount(2, 'faqs');

        $this->assertStringContainsString('Harbor Jazz Night', $prompts[0]);
        $this->assertStringContainsString('Is there parking?', $prompts[0], 'what the FAQ already has is skipped');
        $this->assertSame(1, (int) UsageDaily::where('role_id', $role->id)->where('operation', UsageTrackingService::GEMINI_SUGGEST_EVENT_FAQS)->sum('count'));
    }

    public function test_suggestions_are_enterprise_and_need_an_ai_key(): void
    {
        config(['app.hosted' => true, 'services.google.gemini_key' => 'test-key']);
        GeminiClient::fakeResponses(fn () => ['faqs' => [['question' => 'Q?', 'answer' => 'A']]]);
        [$owner, $role] = $this->schedule(['plan_type' => 'pro']);

        $this->suggest($owner, $role)->assertForbidden();

        $role->update(['plan_type' => 'enterprise']);
        config(['services.google.gemini_key' => null, 'services.openai.api_key' => null]);
        $this->suggest($owner, $role)->assertForbidden();

        config(['services.google.gemini_key' => 'test-key']);
        $this->suggest($this->createOwner(), $role)->assertForbidden();
    }

    public function test_suggestions_stop_at_the_daily_allowance_and_in_the_demo(): void
    {
        config(['app.hosted' => true, 'services.google.gemini_key' => 'test-key', 'usage.ai_content_daily_limit_enterprise' => 2]);
        GeminiClient::fakeResponses(fn () => ['faqs' => [['question' => 'Q?', 'answer' => 'A']]]);
        [$owner, $role] = $this->schedule();
        UsageDaily::forceCreate(['role_id' => $role->id, 'operation' => UsageTrackingService::GEMINI_GENERATE_EVENT_DETAILS, 'date' => now()->toDateString(), 'count' => 2]);

        $this->suggest($owner, $role)->assertStatus(422);

        $demo = $this->createOwner();
        $demo->forceFill(['email' => DemoService::DEMO_EMAIL])->save();
        $demoRole = $this->createRole($demo, 'talent');
        $this->assertNotSame(200, $this->suggest($demo, $demoRole)->getStatusCode());
        $this->assertSame(0, (int) UsageDaily::where('role_id', $demoRole->id)->where('operation', UsageTrackingService::GEMINI_SUGGEST_EVENT_FAQS)->sum('count'));
    }

    public function test_suggestions_are_throttled(): void
    {
        // The throttle middleware stands aside under test (App\Http\Middleware\ThrottleRequests), so
        // the route is held to carrying it.
        $this->assertContains('throttle:10,1', app('router')->getRoutes()->getByName('event.faq_suggestions')->middleware());
    }

    public function test_a_failed_answer_is_a_generic_sentence(): void
    {
        config(['app.hosted' => false, 'services.google.gemini_key' => 'test-key']);
        GeminiClient::fakeResponses(fn () => throw new \RuntimeException('Gemini said: secret detail'));
        [$owner, $role] = $this->schedule();

        $response = $this->suggest($owner, $role)->assertStatus(500)->assertJsonPath('error', __('messages.faq_failed'));
        $this->assertStringNotContainsString('secret detail', $response->getContent());
    }
}
