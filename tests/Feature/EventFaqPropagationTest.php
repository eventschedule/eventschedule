<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventFaq;
use App\Models\Role;
use App\Models\User;
use App\Services\Events\Faq\FaqPropagation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PDOException;
use Tests\Feature\Characterization\Concerns\SavesEventsOverHttp;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * "Also change it on ..." (App\Services\Events\Faq\FaqPropagation): a rewritten answer reaches the
 * same question with the same old answer on the owning schedule's other coming events, when the
 * organizer ticks it, and nowhere else.
 */
class EventFaqPropagationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SavesEventsOverHttp;

    private function faq(Event $event, string $question, ?string $answer): EventFaq
    {
        return EventFaq::forceCreate(['event_id' => $event->id, 'question' => $question, 'answer' => $answer, 'anchor' => 'a'.$event->id.'-'.substr(md5($question), 0, 6), 'sort_order' => 0]);
    }

    private function event(Role $role, int $days = 7, array $attrs = []): Event
    {
        return $this->createEvent($role, $attrs + [
            'creator_role_id' => $role->id,
            'starts_at' => Carbon::now()->addDays($days)->setTime(12, 0)->format('Y-m-d H:i:s'),
        ]);
    }

    private function rewrite(User $user, Role $role, Event $event, EventFaq $faq, string $answer, bool $also = true)
    {
        return $this->putUpdateEvent($user, $role, $event, [
            'name' => $event->name,
            'starts_at' => $event->starts_at,
            'faqs_submitted' => '1',
            'faqs' => [['id' => $faq->id, 'question' => $faq->question, 'answer' => $answer, 'also' => $also ? '1' : '0']],
        ]);
    }

    public function test_the_same_question_with_the_old_answer_changes_on_coming_events(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->event($role);
        $faq = $this->faq($event, 'Refunds?', 'No refunds.');

        $same = $this->faq($this->event($role, 14), 'Refunds?', 'No refunds.');
        $otherAnswer = $this->faq($this->event($role, 21), 'Refunds?', 'Up to a day before.');
        $otherQuestion = $this->faq($this->event($role, 28), 'Refund?', 'No refunds.');
        $past = $this->faq($this->event($role, -30), 'Refunds?', 'No refunds.');

        $this->rewrite($owner, $role, $event, $faq, 'Up to a week before.')->assertSessionHasNoErrors();

        $this->assertSame('Up to a week before.', $faq->fresh()->answer);
        $this->assertSame('Up to a week before.', $same->fresh()->answer);
        $this->assertSame('Up to a day before.', $otherAnswer->fresh()->answer, 'a different old answer');
        $this->assertSame('No refunds.', $otherQuestion->fresh()->answer, 'a different question');
        $this->assertSame('No refunds.', $past->fresh()->answer, 'a past event');
    }

    public function test_nothing_else_changes_unless_it_is_ticked(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->event($role);
        $faq = $this->faq($event, 'Refunds?', 'No refunds.');
        $same = $this->faq($this->event($role, 14), 'Refunds?', 'No refunds.');

        $this->rewrite($owner, $role, $event, $faq, 'Up to a week before.', also: false);

        $this->assertSame('No refunds.', $same->fresh()->answer);
    }

    public function test_only_the_owning_schedules_events_and_only_for_who_runs_the_event(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $event = $this->event($talent);
        $faq = $this->faq($event, 'Refunds?', 'No refunds.');

        // A venue the event is at edits it, and has events of its own with the same question.
        $venueOwner = $this->createOwner();
        $venue = $this->createRole($venueOwner, 'venue');
        $event->roles()->attach($venue->id, ['is_accepted' => true]);
        $venuesOwn = $this->faq($this->event($venue, 14), 'Refunds?', 'No refunds.');
        $talentsOther = $this->faq($this->event($talent, 14), 'Refunds?', 'No refunds.');

        $this->rewrite($venueOwner, $venue, $event, $faq, 'Changed by the venue.')->assertSessionHasNoErrors();

        $this->assertSame('Changed by the venue.', $faq->fresh()->answer, 'sanity check: the venue may edit the event');
        $this->assertSame('No refunds.', $talentsOther->fresh()->answer, 'the venue does not run the event');
        $this->assertSame('No refunds.', $venuesOwn->fresh()->answer, 'the schedule in the address is not the owner');
    }

    public function test_a_booking_is_never_reached(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->event($role);
        $type = $this->createAppointmentType($role);
        $booking = $this->event($role, 14, ['appointment_type_id' => $type->id]);

        $plain = $this->event($role, 21);

        $ids = (new FaqPropagation)->candidates($event, $owner)->pluck('id')->all();
        $this->assertContains($plain->id, $ids, 'sanity check');
        $this->assertNotContains($booking->id, $ids);
    }

    public function test_shared_with_names_the_events_holding_the_same_answer_in_one_query(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->event($role);
        $faq = $this->faq($event, 'Refunds?', 'No refunds.');
        $unanswered = $this->faq($event, 'Parking?', null);
        $a = $this->event($role, 14, ['name' => 'Spring Gala']);
        $b = $this->event($role, 21, ['name' => 'May Meetup']);
        $this->faq($a, 'Refunds?', 'No refunds.');
        $this->faq($b, 'Refunds?', 'No refunds.');
        $this->faq($b, 'Parking?', null);

        $shared = (new FaqPropagation)->sharedWith($event, $owner, $event->faqs()->get());

        $this->assertSame([$faq->id], array_keys($shared));
        $this->assertSame(['Spring Gala', 'May Meetup'], $shared[$faq->id]->pluck('name')->all());
        $this->assertArrayNotHasKey($unanswered->id, $shared);
    }

    public function test_a_reworded_question_still_finds_the_events_holding_the_old_one(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->event($role);
        $faq = $this->faq($event, 'Refunds?', 'No refunds.');
        $same = $this->faq($this->event($role, 14), 'Refunds?', 'No refunds.');

        $this->putUpdateEvent($owner, $role, $event, [
            'name' => $event->name, 'starts_at' => $event->starts_at, 'faqs_submitted' => '1',
            'faqs' => [['id' => $faq->id, 'question' => 'Can I get a refund?', 'answer' => 'Up to a week before.', 'also' => '1']],
        ])->assertSessionHasNoErrors();

        $this->assertSame('Up to a week before.', $same->fresh()->answer);
    }

    /** MySQL has taken the whole save back by then: gone on with, it would store half of itself and say it was saved. */
    public function test_an_event_that_cannot_be_written_is_left_out_but_a_lost_transaction_is_not_passed_over(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->event($role);
        $this->faq($event, 'Refunds?', 'No refunds.');
        $this->faq($this->event($role, 14), 'Refunds?', 'No refunds.');

        $failure = 'Incorrect string value';
        EventFaq::updating(function () use (&$failure) {
            throw new QueryException('mysql', 'update event_faqs', [], new PDOException($failure));
        });
        $apply = fn () => app(FaqPropagation::class)->apply($event, $owner, 'Refunds?', 'No refunds.', 'Up to a day before.');

        $this->assertSame(0, $apply());

        $failure = 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction';
        $this->expectException(QueryException::class);
        $apply();
    }
}
