<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\EventPoll;
use App\Models\EventPollVote;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Characterization\Concerns\SavesEventsOverHttp;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * An event's polls as rows: a guest votes and suggests a choice, an editor approves or drops one, and
 * the poll itself by both of its doors, the event form and the poll's own address (App\Actions\Polls).
 * Who is let in is held by PollVoteVisibilityTest and EventPollRoutesCharacterizationTest.
 */
class EventPollUseCasesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SavesEventsOverHttp;

    private User $owner;

    private User $guest;

    private Role $role;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => false]);
        Carbon::setTestNow('2026-11-23 12:00:00');
        $this->owner = $this->createOwner();
        $this->guest = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['timezone' => 'America/New_York']);
        $this->event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Every Friday evening from the 27th of November 2026. */
    private function makeWeekly(): void
    {
        $this->event->forceFill(['starts_at' => '2026-11-28 01:00:00', 'days_of_week' => '0000010', 'recurring_frequency' => 'weekly'])->save();
    }

    private function poll(array $attrs = []): EventPoll
    {
        return EventPoll::create($attrs + ['event_id' => $this->event->id, 'question' => 'Favorite color?', 'options' => ['Red', 'Blue'], 'is_active' => true]);
    }

    private function send(string $route, EventPoll $poll, array $data, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->guest)->postJson(route($route, [
            'subdomain' => $this->role->subdomain, 'event_hash' => UrlUtils::encodeId($this->event->id), 'poll_hash' => UrlUtils::encodeId($poll->id),
        ]), $data);
    }

    private function votes(EventPoll $poll): array
    {
        return $poll->votes()->orderBy('id')->get()->map(fn ($vote) => [$vote->user_id, $vote->option_index, $vote->event_date])->all();
    }

    public function test_one_vote_each_and_the_first_stands(): void
    {
        $poll = $this->poll();
        $this->send('event.vote_poll', $poll, ['option_index' => 1, 'event_date' => '2026-11-27'])->assertOk()
            ->assertExactJson(['success' => true, 'options' => ['Red', 'Blue'], 'results' => ['1' => 1], 'total_votes' => 1]);
        $this->send('event.vote_poll', $poll, ['option_index' => 0])->assertOk()->assertJson(['results' => ['1' => 1], 'total_votes' => 1]);
        $this->assertSame([[$this->guest->id, 1, '']], $this->votes($poll), 'one evening, so no date is kept');

        $this->send('event.vote_poll', $poll, ['option_index' => 2], $this->owner)->assertStatus(422)->assertExactJson(['error' => __('messages.invalid_option')]);
        $poll->update(['is_active' => false]);
        $this->send('event.vote_poll', $poll, ['option_index' => 0], $this->owner)->assertNotFound();
        $this->assertCount(1, $this->votes($poll));
    }

    public function test_a_poll_closed_while_the_guest_was_answering_it(): void
    {
        $poll = $this->poll(['allow_user_options' => true]);
        $closed = true;
        DB::listen(function ($query) use (&$closed, $poll) {
            if (! $closed && str_starts_with($query->sql, 'select * from `event_polls`')) {
                $closed = true;
                DB::table('event_polls')->where('id', $poll->id)->update(['is_active' => false]);
            }
        });

        foreach (['event.vote_poll' => [422, 'poll_closed'], 'event.suggest_poll_option' => [403, 'not_authorized']] as $route => [$status, $message]) {
            $poll->fresh()->update(['is_active' => true]);
            $closed = false;
            $this->send($route, $poll, ['option_index' => 1, 'label' => 'Green'])->assertStatus($status)->assertExactJson(['error' => __('messages.'.$message)]);
            $this->assertTrue($closed);
        }
        $this->assertSame([[], ['Red', 'Blue']], [$this->votes($poll), $poll->fresh()->options]);
    }

    public function test_a_schedule_whose_plan_has_no_polls_takes_no_votes(): void
    {
        $free = $this->createFreeRole($this->owner, 'venue');
        config(['app.hosted' => true]);
        $event = $this->createEvent($free);
        $poll = EventPoll::create(['event_id' => $event->id, 'question' => 'Q', 'options' => ['A', 'B'], 'allow_user_options' => true]);

        foreach (['event.vote_poll', 'event.suggest_poll_option'] as $route) {
            $this->actingAs($this->guest)->postJson(route($route, ['subdomain' => $free->subdomain, 'event_hash' => UrlUtils::encodeId($event->id), 'poll_hash' => UrlUtils::encodeId($poll->id)]), ['option_index' => 1, 'label' => 'C'])
                ->assertForbidden()->assertExactJson(['error' => __('messages.not_authorized')]);
        }
        $this->assertSame([], $this->votes($poll));
    }

    /**
     * On a series one vote a date. Until 2026-12-29 the date was taken as it was sent, so one account
     * could vote as often as it could name a date, and the schedule's page counts them all.
     */
    public function test_a_vote_on_a_series_is_for_one_of_its_dates(): void
    {
        $this->makeWeekly();
        $poll = $this->poll();

        $this->send('event.vote_poll', $poll, ['option_index' => 0, 'event_date' => '2026-11-27'])->assertOk()->assertJson(['total_votes' => 1]);
        $this->send('event.vote_poll', $poll, ['option_index' => 1, 'event_date' => '2026-12-04'])->assertOk()->assertJson(['results' => ['1' => 1], 'total_votes' => 1]);
        $this->send('event.vote_poll', $poll, ['option_index' => 1])->assertOk();
        $expected = [[$this->guest->id, 0, '2026-11-27'], [$this->guest->id, 1, '2026-12-04'], [$this->guest->id, 1, '']];
        $this->assertSame($expected, $this->votes($poll));

        foreach (['2026-11-28', '2026-11-20', '2031-01-01'] as $date) {
            $this->send('event.vote_poll', $poll, ['option_index' => 1, 'event_date' => $date])->assertStatus(422)->assertExactJson(['error' => __('messages.invalid_request')]);
        }
        $this->assertSame($expected, $this->votes($poll));
    }

    public function test_a_suggested_choice_is_added_with_its_vote(): void
    {
        $poll = $this->poll(['allow_user_options' => true]);

        $this->send('event.suggest_poll_option', $poll, ['label' => '  Purple '])->assertOk()
            ->assertExactJson(['success' => true, 'options' => ['Red', 'Blue', 'Purple'], 'message' => __('messages.option_suggested')]);
        $this->assertSame([['Red', 'Blue', 'Purple'], null], [$poll->fresh()->options, $poll->fresh()->pending_options]);
        $this->assertSame([[$this->guest->id, 2, '']], $this->votes($poll));

        // They voted already, so the choice is added and their vote stays where it is.
        $this->send('event.suggest_poll_option', $poll, ['label' => 'Green'])->assertOk();
        $this->assertSame([[$this->guest->id, 2, '']], $this->votes($poll));

        $this->send('event.suggest_poll_option', $poll, ['label' => 'red'])->assertStatus(422)->assertExactJson(['error' => __('messages.duplicate_option')]);
        $this->send('event.suggest_poll_option', $poll, ['label' => str_repeat('x', 201)])->assertStatus(422)->assertJsonValidationErrors('label');

        $poll->update(['allow_user_options' => false]);
        $this->send('event.suggest_poll_option', $poll, ['label' => 'Black'])->assertNotFound();
        $this->assertCount(4, $poll->fresh()->options);
    }

    public function test_a_suggestion_waits_where_choices_are_approved(): void
    {
        $poll = $this->poll(['allow_user_options' => true, 'require_option_approval' => true, 'options' => ['1', '2', '3', '4', '5', '6', '7', '8']]);

        $this->send('event.suggest_poll_option', $poll, ['label' => 'Nine'])->assertOk()->assertExactJson(['success' => true, 'message' => __('messages.option_suggested_approval')]);
        $this->assertEquals([['label' => 'Nine', 'user_id' => $this->guest->id, 'event_date' => '', 'created_at' => now()->toIso8601String()]], $poll->fresh()->pending_options);
        $this->assertSame([], $this->votes($poll));

        $this->send('event.suggest_poll_option', $poll, ['label' => 'NINE'])->assertStatus(422)->assertExactJson(['error' => __('messages.duplicate_option')]);
        $this->send('event.suggest_poll_option', $poll, ['label' => 'Ten'])->assertOk();
        $this->send('event.suggest_poll_option', $poll, ['label' => 'Eleven'])->assertStatus(422)->assertExactJson(['error' => __('messages.max_options_reached')]);
        $this->assertCount(2, $poll->fresh()->pending_options);

        // Ten choices take no more, and what waits can still be dropped.
        $poll->update(['options' => range(1, 10)]);
        $this->send('event.approve_poll_option', $poll, ['option_index' => 0], $this->owner)->assertStatus(422);
        $this->send('event.reject_poll_option', $poll, ['option_index' => 0], $this->owner)->assertOk();
        $this->assertSame(['Ten'], array_column($poll->fresh()->pending_options, 'label'));
    }

    /** Until 2026-12-29 the case of a letter outside the Latin alphabet's 26 made another choice. */
    public function test_a_choice_that_is_there_in_another_case_is_there(): void
    {
        $poll = $this->poll(['allow_user_options' => true, 'options' => ['Émilie', 'Другое']]);

        foreach (['émilie', 'ДРУГОЕ'] as $label) {
            $this->send('event.suggest_poll_option', $poll, ['label' => $label])->assertStatus(422)->assertExactJson(['error' => __('messages.duplicate_option')]);
        }
        $this->assertCount(2, $poll->fresh()->options);
    }

    /**
     * Until 2026-12-29 the date a suggestion came with was not looked at: too long for its column, it
     * was a 500 for the guest, or was stored and then a 500 for the owner at every Approve.
     */
    public function test_a_suggestion_is_for_one_of_the_series_dates_too(): void
    {
        $this->makeWeekly();
        $poll = $this->poll(['allow_user_options' => true]);
        $this->send('event.suggest_poll_option', $poll, ['label' => 'Green', 'event_date' => '2026-12-04'])->assertOk();
        $this->assertSame([[$this->guest->id, 2, '2026-12-04']], $this->votes($poll));

        foreach ([false, true] as $approval) {
            $poll->update(['require_option_approval' => $approval]);
            foreach (['the fourth of December', ['2026-12-04'], '2026-12-05'] as $date) {
                $this->send('event.suggest_poll_option', $poll, ['label' => 'Black', 'event_date' => $date], $this->owner)->assertStatus(422)->assertExactJson(['error' => __('messages.invalid_request')]);
            }
        }
        $this->assertSame([['Red', 'Blue', 'Green'], null], [$poll->fresh()->options, $poll->fresh()->pending_options]);
    }

    public function test_a_suggestion_stored_with_a_date_that_is_none_is_approved_without_its_vote(): void
    {
        $poll = $this->poll(['pending_options' => [['label' => 'Green', 'user_id' => $this->guest->id, 'event_date' => 'the fourth of December'], ['label' => 'Black', 'user_id' => $this->guest->id, 'event_date' => '2026-12-04']]]);

        $this->send('event.approve_poll_option', $poll, ['option_index' => 0], $this->owner)->assertOk();
        $this->assertSame([], $this->votes($poll));
        $this->send('event.approve_poll_option', $poll, ['option_index' => 0], $this->owner)->assertOk();
        $this->assertSame([['Red', 'Blue', 'Green', 'Black'], [[$this->guest->id, 3, '2026-12-04']]], [$poll->fresh()->options, $this->votes($poll)]);
    }

    /** The guest who asked for it has voted meanwhile: theirs stands. */
    public function test_an_approved_choice_leaves_a_vote_already_cast(): void
    {
        $poll = $this->poll(['pending_options' => [['label' => 'Green', 'user_id' => $this->guest->id, 'event_date' => '']]]);
        $this->send('event.vote_poll', $poll, ['option_index' => 1])->assertOk();

        $this->send('event.approve_poll_option', $poll, ['option_index' => 0], $this->owner)->assertOk();

        $this->assertSame([[$this->guest->id, 1, '']], $this->votes($poll));
    }

    private function postedPoll(string $question, mixed $options, array $extra = []): array
    {
        return $extra + ['question' => $question, 'options' => json_encode($options)];
    }

    /** Until 2026-12-29 a choice of "0" was dropped by the form as an empty one, and with it the poll of "0" or "1". */
    public function test_the_form_keeps_a_choice_of_nought(): void
    {
        $this->putUpdateEvent($this->owner, $this->role, $this->event, ['polls' => [
            $this->postedPoll('How many children?', ['0', '1']),
            $this->postedPoll('How many dogs?', ['0', ' ', '1', '2']),
            $this->postedPoll('Long', [str_repeat('x', 250), 'y']),
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame([['0', '1'], ['0', '1', '2'], [str_repeat('x', 200), 'y']], $this->event->polls()->orderBy('id')->get()->pluck('options')->all());
    }

    public function test_the_form_skips_what_is_no_poll(): void
    {
        $this->putUpdateEvent($this->owner, $this->role, $this->event, ['polls' => [
            'a poll', $this->postedPoll('Q', 5), $this->postedPoll('Q', [['a'], ['b']]), ['question' => ['Q'], 'options' => ['a', 'b']], ['question' => 'Q'],
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $this->putUpdateEvent($this->owner, $this->role, $this->event, ['polls' => 'none'])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(0, EventPoll::count());
    }

    /** Until 2026-12-29 the form asked whether anybody had voted without holding the poll, and wrote the choices after. */
    public function test_a_vote_that_arrives_during_the_forms_save_keeps_the_choices_it_was_for(): void
    {
        $poll = $this->poll();
        $voted = false;
        // The guest's vote holds the poll's row while it is written, so it is in before the save has the row.
        DB::listen(function ($query) use (&$voted, $poll) {
            if (! $voted && str_starts_with($query->sql, 'select * from `event_polls` where `event_id` = ?') && str_contains($query->sql, 'for update')) {
                $voted = true;
                EventPollVote::create(['event_poll_id' => $poll->id, 'user_id' => $this->guest->id, 'option_index' => 0, 'event_date' => '']);
            }
        });

        $this->putUpdateEvent($this->owner, $this->role, $this->event, ['polls' => [$this->postedPoll('Color?', ['Blue', 'Red'], ['hash' => UrlUtils::encodeId($poll->id)])]])->assertRedirect();

        $this->assertTrue($voted, 'the poll is read under its lock');
        // An address that is no poll's, by the poll's own route and by the form.
        $this->putUpdateEvent($this->owner, $this->role, $this->event, ['polls' => [$this->postedPoll('Color?', ['a', 'b'], ['hash' => 'nonsense'])]])->assertRedirect()->assertSessionHasNoErrors();
        $this->put(route('event.update_poll', ['subdomain' => $this->role->subdomain, 'event_hash' => UrlUtils::encodeId($this->event->id), 'poll_hash' => 'nonsense']), ['question' => 'Q', 'options' => ['A', 'B']])->assertNotFound();
        $this->assertSame(1, EventPoll::count());
        $this->assertSame(['Color?', ['Red', 'Blue']], [$poll->fresh()->question, $poll->fresh()->options]);
    }

    public function test_a_poll_added_by_its_own_address_is_answered_as_the_open_one_it_is(): void
    {
        $this->actingAs($this->owner)->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->post(route('event.store_poll', ['subdomain' => $this->role->subdomain, 'event_hash' => UrlUtils::encodeId($this->event->id)]), ['question' => 'Q', 'options' => ['0', 'B'], 'require_option_approval' => '1'])
            ->assertOk()->assertJson(['is_active' => true, 'options' => ['0', 'B'], 'require_option_approval' => true, 'allow_user_options' => false]);
        $this->assertSame([1, true], [EventPoll::sole()->sort_order, EventPoll::sole()->is_active]);
    }
}
