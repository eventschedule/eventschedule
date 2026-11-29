<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\EventPoll;
use App\Models\EventPollVote;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The poll routes an organizer uses (create, edit, delete, open and close, and approving or
 * rejecting a choice a guest suggested), which only Dusk or nothing requested before S2.8 splits
 * EventController (docs/REFACTOR_PLAN.md). A split moves each method and changes only the class in
 * its route, so these hold that each address still reaches its method, with its answer (a redirect
 * to the page's polls section, or JSON for a script), its effect, and who it turns away.
 *
 * Voting and suggesting a choice are held by PollVoteVisibilityTest.
 */
class EventPollRoutesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    private Event $event;

    private string $from;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner);
        $this->event = $this->createEvent($this->role);
        $this->from = url('/'.$this->role->subdomain.'/edit-event/'.UrlUtils::encodeId($this->event->id));
    }

    private function poll(array $attrs = []): EventPoll
    {
        return EventPoll::create(array_merge([
            'event_id' => $this->event->id,
            'question' => 'Favorite color?',
            'options' => ['Red', 'Blue'],
            'is_active' => true,
        ], $attrs));
    }

    private function params(?EventPoll $poll = null): array
    {
        $params = ['subdomain' => $this->role->subdomain, 'event_hash' => UrlUtils::encodeId($this->event->id)];

        if ($poll) {
            $params['poll_hash'] = UrlUtils::encodeId($poll->id);
        }

        return $params;
    }

    /** A request from a script: the header sticks to the test case, so form() takes it off again. */
    private function ajax()
    {
        return $this->withHeader('X-Requested-With', 'XMLHttpRequest');
    }

    /** A request from the edit page's own form, which the answer redirects back to. */
    private function form()
    {
        $this->flushHeaders();

        return $this->from($this->from);
    }

    public function test_store_creates_a_poll_and_answers_the_form_with_a_redirect_to_the_polls_section(): void
    {
        $this->actingAs($this->owner)->form()
            ->post(route('event.store_poll', $this->params()), [
                'question' => 'Which night?',
                'options' => ['Friday', 'Saturday'],
                'allow_user_options' => '1',
            ])
            ->assertRedirect($this->from.'#section-polls')
            ->assertSessionHas('message', __('messages.poll_created'));

        $poll = EventPoll::where('event_id', $this->event->id)->sole();
        $this->assertSame('Which night?', $poll->question);
        $this->assertSame(['Friday', 'Saturday'], $poll->options);
        $this->assertSame(1, $poll->sort_order);
        $this->assertTrue($poll->allow_user_options);
        $this->assertFalse($poll->require_option_approval);
    }

    public function test_store_answers_a_script_with_the_new_poll_and_counts_toward_five(): void
    {
        $this->poll(['sort_order' => 3]);

        $response = $this->actingAs($this->owner)->ajax()
            ->post(route('event.store_poll', $this->params()), [
                'question' => 'Which night?',
                'options' => ['Friday', 'Saturday'],
            ])
            ->assertOk()
            ->assertJson([
                'question' => 'Which night?',
                'options' => ['Friday', 'Saturday'],
                'allow_user_options' => false,
                'require_option_approval' => false,
                'pending_options' => [],
                'votes_count' => 0,
                'results' => [],
                'poll_count' => 2,
            ]);

        $poll = EventPoll::where('event_id', $this->event->id)->where('question', 'Which night?')->sole();
        $this->assertSame(UrlUtils::encodeId($poll->id), $response->json('hash'));
        $this->assertSame(4, $poll->sort_order);

        foreach (range(1, 3) as $i) {
            $this->poll(['question' => 'Extra '.$i]);
        }

        $this->actingAs($this->owner)->ajax()
            ->post(route('event.store_poll', $this->params()), ['question' => 'Sixth', 'options' => ['A', 'B']])
            ->assertStatus(422)
            ->assertExactJson(['error' => __('messages.max_polls_reached')]);

        $this->actingAs($this->owner)->form()
            ->post(route('event.store_poll', $this->params()), ['question' => 'Sixth', 'options' => ['A', 'B']])
            ->assertRedirect($this->from.'#section-polls')
            ->assertSessionHas('error', __('messages.max_polls_reached'));

        $this->assertSame(5, EventPoll::where('event_id', $this->event->id)->count());
    }

    public function test_store_is_refused_to_anyone_who_cannot_edit_the_event_and_on_a_free_plan(): void
    {
        $stranger = $this->createOwner();

        $this->actingAs($stranger)->form()
            ->post(route('event.store_poll', $this->params()), ['question' => 'Q', 'options' => ['A', 'B']])
            ->assertRedirect($this->from)
            ->assertSessionHas('error', __('messages.not_authorized'));

        $this->actingAs($stranger)->ajax()
            ->post(route('event.store_poll', $this->params()), ['question' => 'Q', 'options' => ['A', 'B']])
            ->assertStatus(403)
            ->assertExactJson(['error' => __('messages.not_authorized')]);

        $viewer = $this->createOwner();
        $this->role->users()->attach($viewer->id, ['level' => 'viewer']);
        $this->actingAs($viewer)->ajax()
            ->post(route('event.store_poll', $this->params()), ['question' => 'Q', 'options' => ['A', 'B']])
            ->assertStatus(403);

        $this->assertSame(0, EventPoll::count());

        $freeOwner = $this->createOwner();
        $free = $this->createFreeRole($freeOwner);
        $freeEvent = $this->createEvent($free);
        $this->actingAs($freeOwner)->ajax()
            ->post(route('event.store_poll', ['subdomain' => $free->subdomain, 'event_hash' => UrlUtils::encodeId($freeEvent->id)]), ['question' => 'Q', 'options' => ['A', 'B']])
            ->assertStatus(403)
            ->assertExactJson(['error' => __('messages.not_authorized')]);

        $this->assertSame(0, EventPoll::count());
    }

    public function test_store_sends_a_signed_out_visitor_to_sign_in(): void
    {
        $this->post(route('event.store_poll', $this->params()), ['question' => 'Q', 'options' => ['A', 'B']])
            ->assertRedirect(route('login'));

        $this->assertSame(0, EventPoll::count());
    }

    public function test_update_rewrites_the_choices_only_while_nobody_has_voted(): void
    {
        $poll = $this->poll();

        $this->actingAs($this->owner)->form()
            ->put(route('event.update_poll', $this->params($poll)), [
                'question' => 'Favourite colour?',
                'options' => ['Green', 'Yellow', 'Pink'],
                'require_option_approval' => '1',
            ])
            ->assertRedirect($this->from.'#section-polls')
            ->assertSessionHas('message', __('messages.poll_updated'));

        $poll->refresh();
        $this->assertSame('Favourite colour?', $poll->question);
        $this->assertSame(['Green', 'Yellow', 'Pink'], $poll->options);
        $this->assertTrue($poll->require_option_approval);

        EventPollVote::create(['event_poll_id' => $poll->id, 'user_id' => $this->owner->id, 'option_index' => 0, 'event_date' => '']);

        $this->actingAs($this->owner)->form()
            ->put(route('event.update_poll', $this->params($poll)), [
                'question' => 'Colour?',
                'options' => ['Black', 'White'],
            ])
            ->assertRedirect($this->from.'#section-polls');

        $poll->refresh();
        $this->assertSame('Colour?', $poll->question);
        $this->assertSame(['Green', 'Yellow', 'Pink'], $poll->options);
        $this->assertFalse($poll->require_option_approval);
    }

    public function test_update_is_refused_to_a_stranger_and_answers_404_for_another_events_poll(): void
    {
        $poll = $this->poll();

        $this->actingAs($this->createOwner())->form()
            ->put(route('event.update_poll', $this->params($poll)), ['question' => 'Hijacked', 'options' => ['A', 'B']])
            ->assertRedirect($this->from)
            ->assertSessionHas('error', __('messages.not_authorized'));

        $this->assertSame('Favorite color?', $poll->fresh()->question);

        $otherEvent = $this->createEvent($this->role);
        $otherPoll = EventPoll::create(['event_id' => $otherEvent->id, 'question' => 'Other', 'options' => ['A', 'B']]);

        $this->actingAs($this->owner)
            ->put(route('event.update_poll', $this->params($otherPoll)), ['question' => 'Moved', 'options' => ['A', 'B']])
            ->assertNotFound();

        $this->assertSame('Other', $otherPoll->fresh()->question);
    }

    public function test_delete_removes_the_poll_for_the_form_and_for_a_script(): void
    {
        $first = $this->poll();
        $second = $this->poll(['question' => 'Second']);

        $this->actingAs($this->owner)->form()
            ->delete(route('event.delete_poll', $this->params($first)))
            ->assertRedirect($this->from.'#section-polls')
            ->assertSessionHas('message', __('messages.poll_deleted'));

        $this->assertNull(EventPoll::find($first->id));

        $this->actingAs($this->owner)->ajax()
            ->delete(route('event.delete_poll', $this->params($second)))
            ->assertOk()
            ->assertExactJson(['message' => __('messages.poll_deleted'), 'poll_count' => 0]);

        $this->assertSame(0, EventPoll::count());
    }

    public function test_delete_is_refused_to_a_stranger(): void
    {
        $poll = $this->poll();

        $this->actingAs($this->createOwner())->ajax()
            ->delete(route('event.delete_poll', $this->params($poll)))
            ->assertStatus(403)
            ->assertExactJson(['error' => __('messages.not_authorized')]);

        $this->actingAs($this->createOwner())->form()
            ->delete(route('event.delete_poll', $this->params($poll)))
            ->assertRedirect($this->from)
            ->assertSessionHas('error', __('messages.not_authorized'));

        $this->assertNotNull($poll->fresh());
    }

    public function test_toggle_closes_and_reopens_a_poll(): void
    {
        $poll = $this->poll();

        $this->actingAs($this->owner)->ajax()
            ->post(route('event.toggle_poll', $this->params($poll)))
            ->assertOk()
            ->assertExactJson(['is_active' => false, 'message' => __('messages.poll_closed')]);

        $this->assertFalse($poll->fresh()->is_active);

        $this->actingAs($this->owner)->form()
            ->post(route('event.toggle_poll', $this->params($poll)))
            ->assertRedirect($this->from.'#section-polls')
            ->assertSessionHas('message', __('messages.poll_reopened'));

        $this->assertTrue($poll->fresh()->is_active);
    }

    public function test_toggle_is_refused_to_a_stranger(): void
    {
        $poll = $this->poll();

        $this->actingAs($this->createOwner())->ajax()
            ->post(route('event.toggle_poll', $this->params($poll)))
            ->assertStatus(403)
            ->assertExactJson(['error' => __('messages.not_authorized')]);

        $this->actingAs($this->createOwner())->form()
            ->post(route('event.toggle_poll', $this->params($poll)))
            ->assertRedirect($this->from)
            ->assertSessionHas('error', __('messages.not_authorized'));

        $this->assertTrue($poll->fresh()->is_active);
    }

    public function test_approving_a_suggested_choice_adds_it_and_casts_the_suggesters_vote(): void
    {
        $guest = $this->createOwner();
        $poll = $this->poll([
            'allow_user_options' => true,
            'require_option_approval' => true,
            'pending_options' => [
                ['label' => 'Purple', 'user_id' => $guest->id, 'event_date' => ''],
                ['label' => 'Orange', 'user_id' => null],
            ],
        ]);

        $this->actingAs($this->owner)
            ->postJson(route('event.approve_poll_option', $this->params($poll)), ['option_index' => 0])
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => __('messages.option_approved'),
                'options' => ['Red', 'Blue', 'Purple'],
                'pending_options' => [['label' => 'Orange', 'user_id' => null]],
            ]);

        $poll->refresh();
        $this->assertSame(['Red', 'Blue', 'Purple'], $poll->options);
        $this->assertSame([['label' => 'Orange', 'user_id' => null]], $poll->pending_options);
        $this->assertDatabaseHas('event_poll_votes', ['event_poll_id' => $poll->id, 'user_id' => $guest->id, 'option_index' => 2, 'event_date' => '']);

        // The last one: no vote to cast, and the pending list is emptied to null.
        $this->actingAs($this->owner)
            ->postJson(route('event.approve_poll_option', $this->params($poll)), ['option_index' => 0])
            ->assertOk()
            ->assertJson(['options' => ['Red', 'Blue', 'Purple', 'Orange'], 'pending_options' => []]);

        $this->assertNull($poll->fresh()->pending_options);
        $this->assertSame(1, EventPollVote::count());

        $this->actingAs($this->owner)
            ->postJson(route('event.approve_poll_option', $this->params($poll)), ['option_index' => 0])
            ->assertStatus(422)
            ->assertExactJson(['error' => __('messages.invalid_option')]);
    }

    public function test_approving_stops_at_ten_choices_and_is_refused_to_a_stranger(): void
    {
        $poll = $this->poll([
            'options' => ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10'],
            'pending_options' => [['label' => 'Eleven', 'user_id' => null]],
        ]);

        $this->actingAs($this->owner)
            ->postJson(route('event.approve_poll_option', $this->params($poll)), ['option_index' => 0])
            ->assertStatus(422)
            ->assertExactJson(['error' => __('messages.max_options_reached')]);

        $this->actingAs($this->createOwner())
            ->postJson(route('event.approve_poll_option', $this->params($poll)), ['option_index' => 0])
            ->assertStatus(403)
            ->assertExactJson(['error' => __('messages.not_authorized')]);

        $this->actingAs($this->owner)
            ->postJson(route('event.approve_poll_option', $this->params($poll)), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('option_index');

        $this->assertCount(10, $poll->fresh()->options);
        $this->assertCount(1, $poll->fresh()->pending_options);
    }

    public function test_rejecting_a_suggested_choice_drops_it(): void
    {
        $poll = $this->poll([
            'pending_options' => [
                ['label' => 'Purple', 'user_id' => null],
                ['label' => 'Orange', 'user_id' => null],
            ],
        ]);

        $this->actingAs($this->createOwner())
            ->postJson(route('event.reject_poll_option', $this->params($poll)), ['option_index' => 0])
            ->assertStatus(403)
            ->assertExactJson(['error' => __('messages.not_authorized')]);

        $this->actingAs($this->owner)
            ->postJson(route('event.reject_poll_option', $this->params($poll)), ['option_index' => 0])
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => __('messages.option_rejected'),
                'pending_options' => [['label' => 'Orange', 'user_id' => null]],
            ]);

        $this->assertSame(['Red', 'Blue'], $poll->fresh()->options);

        $this->actingAs($this->owner)
            ->postJson(route('event.reject_poll_option', $this->params($poll)), ['option_index' => 0])
            ->assertOk()
            ->assertJson(['pending_options' => []]);

        $this->assertNull($poll->fresh()->pending_options);

        $this->actingAs($this->owner)
            ->postJson(route('event.reject_poll_option', $this->params($poll)), ['option_index' => 0])
            ->assertStatus(422)
            ->assertExactJson(['error' => __('messages.invalid_option')]);
    }
}
