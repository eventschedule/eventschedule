<?php

namespace App\Services\Events\Faq;

use App\Models\Event;
use App\Models\EventFaq;
use App\Models\User;
use App\Support\LostTransaction;
use Illuminate\Support\Collection;

/**
 * "Also change it on ...": when an organizer rewrites a saved answer, the same question with the
 * same OLD answer on the other coming events of the schedule that owns this one can be changed in
 * the same save. The refund answer on eight events is one edit, not eight forms.
 *
 * Only the owning schedule's own events (`creator_role_id`), never those of the schedule in the
 * address: a venue editing a performer's event must not reach the performer's other events. Only
 * for somebody who runs the event (User::runsEvent()), which a venue or a curator that lists it does
 * not. Only events with an occurrence still ahead, never an appointment booking, and only where the
 * question AND the old answer match exactly, compared in PHP because the database's collation would
 * call "Yes." and "yes." the same. The form offers it and the API never does.
 */
final class FaqPropagation
{
    /** Events other than this one whose FAQ a change here may reach, or none for this person. */
    public function candidates(Event $event, ?User $actor): Collection
    {
        if (! $event->exists || ! $event->creator_role_id || ! $actor || ! $actor->runsEvent($event)) {
            return collect();
        }

        return Event::query()
            ->where('creator_role_id', $event->creator_role_id)
            ->where('events.id', '!=', $event->id)
            ->whereNull('appointment_type_id')
            ->hasUpcomingOccurrence()
            ->get(['events.id', 'events.name', 'events.starts_at', 'events.creator_role_id']);
    }

    /**
     * For each of this event's questions, the other events holding the same question with the same
     * answer: [faq id => list of events]. One query for the lot.
     *
     * @param  Collection<int, EventFaq>  $faqs
     * @return array<int, Collection<int, Event>>
     */
    public function sharedWith(Event $event, ?User $actor, Collection $faqs): array
    {
        $answered = $faqs->filter(fn (EventFaq $f) => $f->isAnswered());
        if ($answered->isEmpty()) {
            return [];
        }

        $events = $this->candidates($event, $actor)->keyBy('id');
        if ($events->isEmpty()) {
            return [];
        }

        $others = EventFaq::whereIn('event_id', $events->keys())
            ->whereIn('question', $answered->pluck('question')->unique()->values())
            ->get(['id', 'event_id', 'question', 'answer']);

        $shared = [];
        foreach ($answered as $faq) {
            $on = $others->filter(fn (EventFaq $o) => $o->question === $faq->question && $o->answer === $faq->answer)
                ->map(fn (EventFaq $o) => $events->get($o->event_id))
                ->filter()->unique('id')->sortBy('starts_at')->values();

            if ($on->isNotEmpty()) {
                $shared[$faq->id] = $on;
            }
        }

        return $shared;
    }

    /** Write the new answer on every other event that still has the question with the old one. */
    public function apply(Event $event, ?User $actor, string $question, string $oldAnswer, string $newAnswer): int
    {
        $events = $this->candidates($event, $actor);
        if ($events->isEmpty()) {
            return 0;
        }

        $changed = 0;
        $touched = [];

        $rows = EventFaq::whereIn('event_id', $events->pluck('id'))->where('question', $question)->get();
        foreach ($rows as $row) {
            if ($row->question !== $question || $row->answer !== $oldAnswer) {
                continue;
            }

            try {
                $row->answer = $newAnswer;
                $row->save();
                $changed++;
                $touched[$row->event_id] = true;
            } catch (\Throwable $e) {
                LostTransaction::rethrow($e);
                // One event that cannot be written must not undo the save the organizer pressed.
                report($e);
            }
        }

        if ($touched) {
            Event::whereIn('id', array_keys($touched))->update(['updated_at' => now()]);
        }

        return $changed;
    }
}
