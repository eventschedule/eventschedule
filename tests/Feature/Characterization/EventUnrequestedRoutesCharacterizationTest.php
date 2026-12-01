<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\User;
use App\Services\Ai\DetailsWriter;
use App\Services\Ai\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The rest of the EventController routes no test requested (CI's route records of 2026-11-29),
 * each requested once before S2.8 splits the controller (docs/REFACTOR_PLAN.md): the AI flyer
 * (start it and poll it), the AI details prompt and the AI details themselves, the guest form's
 * email check, and clearing a pending request from the session. The polls and the fan content
 * moderation have files of their own. Nothing here reaches a provider: the flyer is queued and
 * never run, the details answer comes from GeminiClient::fakeResponses(), and stray HTTP fails.
 */
class EventUnrequestedRoutesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['services.openai.api_key' => null, 'services.google.gemini_key' => null]);

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['name' => 'Corner Hall']);
    }

    protected function tearDown(): void
    {
        GeminiClient::fakeResponses(null);

        parent::tearDown();
    }

    private function sub(): array
    {
        return ['subdomain' => $this->role->subdomain];
    }

    public function test_generate_flyer_refuses_a_stranger_and_an_install_with_no_ai_key(): void
    {
        $this->actingAs($this->createOwner())
            ->postJson(route('event.generate_flyer', $this->sub()), ['name' => 'Jazz'])
            ->assertStatus(403)
            ->assertExactJson(['error' => __('messages.not_authorized')]);

        $this->actingAs($this->owner)
            ->postJson(route('event.generate_flyer', $this->sub()), ['name' => 'Jazz'])
            ->assertStatus(422)
            ->assertExactJson(['error' => __('messages.openai_key_required')]);
    }

    public function test_generate_flyer_queues_the_work_and_poll_flyer_reads_its_state(): void
    {
        Bus::fake();
        config(['services.google.gemini_key' => 'test-key']);

        $requestId = $this->actingAs($this->owner)
            ->postJson(route('event.generate_flyer', $this->sub()), ['name' => 'Jazz', 'venue_name' => 'Corner Hall'])
            ->assertOk()
            ->json('request_id');

        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $requestId);
        $this->assertSame(['status' => 'processing'], Cache::get("ai_flyer_{$requestId}"));

        $poll = route('event.poll_flyer', $this->sub() + ['requestId' => $requestId]);

        $this->actingAs($this->owner)->getJson($poll)
            ->assertOk()
            ->assertExactJson(['status' => 'processing']);

        Cache::put("ai_flyer_{$requestId}", ['status' => 'completed', 'success' => true, 'flyer_image_url' => 'https://example.test/f.png'], 300);
        $this->actingAs($this->owner)->getJson($poll)
            ->assertOk()
            ->assertExactJson(['status' => 'completed', 'success' => true, 'flyer_image_url' => 'https://example.test/f.png']);

        $this->actingAs($this->owner)->getJson(route('event.poll_flyer', $this->sub() + ['requestId' => 'missing']))
            ->assertNotFound()
            ->assertExactJson(['status' => 'not_found']);

        $this->actingAs($this->createOwner())->getJson($poll)
            ->assertStatus(403)
            ->assertExactJson(['error' => __('messages.not_authorized')]);
    }

    public function test_the_details_prompt_is_built_here_without_asking_a_model(): void
    {
        $this->actingAs($this->createOwner())
            ->postJson(route('event.get_event_details_prompt', $this->sub()), ['elements' => ['short_description'], 'name' => 'Jazz'])
            ->assertStatus(403)
            ->assertExactJson(['error' => __('messages.not_authorized')]);

        $text = $this->actingAs($this->owner)
            ->postJson(route('event.get_event_details_prompt', $this->sub()), ['elements' => ['short_description'], 'name' => 'Jazz Night'])
            ->assertOk()
            ->assertJsonMissingPath('image_prompts')
            ->assertJson(['success' => true]);

        $this->assertSame(
            DetailsWriter::buildEventDetailsPrompt('Jazz Night', null, 'Corner Hall', 'venue', ['short_description'], null),
            $text->json('prompt')
        );

        $both = $this->actingAs($this->owner)
            ->postJson(route('event.get_event_details_prompt', $this->sub()), ['elements' => ['flyer_image'], 'name' => 'Jazz Night', 'venue_name' => 'Corner Hall'])
            ->assertOk()
            ->assertJson(['success' => true, 'prompt' => '']);

        $this->assertIsString($both->json('image_prompts.flyer_image'));
        $this->assertStringContainsString('Jazz Night', $both->json('image_prompts.flyer_image'));

        $this->actingAs($this->owner)
            ->postJson(route('event.get_event_details_prompt', $this->sub()), ['elements' => ['tickets'], 'name' => 'Jazz'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('elements.0');
    }

    public function test_generate_event_details_returns_what_the_model_wrote_and_can_keep_the_instructions(): void
    {
        $this->actingAs($this->createOwner())
            ->postJson(route('event.generate_event_details', $this->sub()), ['elements' => ['short_description'], 'name' => 'Jazz'])
            ->assertStatus(403)
            ->assertExactJson(['error' => __('messages.not_authorized')]);

        $prompts = [];
        GeminiClient::fakeResponses(function ($prompt) use (&$prompts) {
            $prompts[] = $prompt;

            return [['short_description' => 'An evening of jazz', 'category_id' => 99]];
        });

        $this->actingAs($this->owner)
            ->postJson(route('event.generate_event_details', $this->sub()), [
                'elements' => ['short_description', 'category_id'],
                'name' => 'Jazz Night',
                'style_instructions' => 'Keep it short',
                'save_instructions' => true,
            ])
            ->assertOk()
            ->assertExactJson(['short_description' => 'An evening of jazz', 'success' => true]);

        $this->assertCount(1, $prompts);
        $this->assertStringEndsWith("\n\nAdditional instructions: Keep it short", $prompts[0]);
        $this->assertSame('Keep it short', $this->role->fresh()->ai_content_instructions);

        GeminiClient::fakeResponses(fn () => null);
        $this->actingAs($this->owner)
            ->postJson(route('event.generate_event_details', $this->sub()), ['elements' => ['description'], 'name' => 'Jazz Night'])
            ->assertStatus(500)
            ->assertExactJson(['error' => __('messages.ai_details_generation_failed')]);
    }

    public function test_check_email_says_whether_an_account_exists_and_whether_it_is_waiting(): void
    {
        $url = route('event.check_email', $this->sub());

        $this->postJson($url, ['email' => strtoupper($this->owner->email)])
            ->assertOk()
            ->assertExactJson(['exists' => true, 'stub' => false]);

        $stub = User::factory()->create(['password' => null]);
        $this->assertTrue($stub->isStub());
        $this->postJson($url, ['email' => $stub->email])
            ->assertOk()
            ->assertExactJson(['exists' => true, 'stub' => true]);

        $this->postJson($url, ['email' => 'nobody-here@gmail.com'])
            ->assertOk()
            ->assertExactJson(['exists' => false, 'stub' => false]);

        $this->postJson($url, ['email' => 'not an address'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_clear_pending_request_forgets_it_and_redirects_only_to_this_host(): void
    {
        $pending = ['pending_request' => 'abc', 'pending_request_allow_guest' => true, 'pending_request_form' => 'x'];
        $here = url('/'.$this->role->subdomain);

        $this->withSession($pending)
            ->post(route('event.clear_pending_request'), ['redirect_url' => $here])
            ->assertRedirect($here)
            ->assertSessionMissing(['pending_request', 'pending_request_allow_guest', 'pending_request_form']);

        $this->withSession($pending)
            ->post(route('event.clear_pending_request'), ['redirect_url' => 'https://evil.example.org/phish'])
            ->assertRedirect(url('/'));

        $this->withSession($pending)
            ->post(route('event.clear_pending_request'), ['redirect_url' => 'javascript:alert(1)'])
            ->assertRedirect(url('/'));

        $this->withSession($pending)
            ->post(route('event.clear_pending_request'))
            ->assertRedirect(route('event.clear_pending_request'))
            ->assertSessionMissing('pending_request');
    }
}
