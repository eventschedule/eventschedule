<?php

namespace App\Actions\Events\Save;

use App\Models\Event;
use App\Models\EventFaq;
use App\Models\User;
use App\Services\Events\Faq\FaqAnchors;
use App\Services\Events\Faq\FaqPropagation;
use Illuminate\Support\Facades\DB;

/**
 * Writes an event's FAQ from what a door sent (FaqRows), after the event itself is saved.
 *
 * A row with an id names a stored question; a row without one is matched to a stored question with
 * the same words first (an API client that re-sends the list without ids keeps every link), and is
 * new otherwise. A field the row did not send is kept. Stored questions the list leaves out are
 * deleted BEFORE new anchors are given out, so a question removed and written again in other words
 * does not push its replacement to "-2". A row with neither a question nor an answer is dropped.
 */
final class SyncFaqs
{
    public function __construct(private FaqPropagation $propagation) {}

    public function handle(FaqRows $sent, Event $event, ?User $actor): void
    {
        $stored = $event->faqs()->get()->keyBy('id');
        $matched = [];
        $plan = [];

        foreach ($sent->rows as $row) {
            $faq = ($row['id'] && $stored->has($row['id']) && ! isset($matched[$row['id']])) ? $stored->get($row['id']) : null;

            if (! $faq && array_key_exists('question', $row) && $row['question'] !== null) {
                $faq = $stored->first(fn (EventFaq $f) => ! isset($matched[$f->id]) && $f->question === $row['question']);
            }

            $question = array_key_exists('question', $row) ? $row['question'] : $faq?->question;
            $answer = array_key_exists('answer', $row) ? $row['answer'] : $faq?->answer;

            if ($question === null) {
                continue;
            }

            if ($faq) {
                $matched[$faq->id] = true;
            }

            $plan[] = [$faq, $question, $answer, $row['also'] ?? false];
        }

        $changed = false;

        $gone = $stored->keys()->diff(array_keys($matched));
        if ($gone->isNotEmpty()) {
            EventFaq::whereIn('id', $gone->all())->delete();
            $changed = true;
        }

        $anchors = null;

        foreach ($plan as $order => [$faq, $question, $answer, $also]) {
            if ($faq) {
                $oldAnswer = $faq->answer;
                $faq->fill(['question' => $question, 'answer' => $answer, 'sort_order' => $order]);

                if ($faq->isDirty()) {
                    $faq->save();
                    $changed = true;
                }

                if ($also && $oldAnswer !== null && $oldAnswer !== $answer && $answer !== null) {
                    $this->propagation->apply($event, $actor, $question, $oldAnswer, $answer);
                }

                continue;
            }

            $anchors ??= new FaqAnchors(
                $stored->only(array_keys($matched))->pluck('anchor'),
                (int) DB::table('events')->where('id', $event->id)->value('faq_anchor_seq'),
            );

            $faq = new EventFaq(['question' => $question, 'answer' => $answer, 'sort_order' => $order]);
            $faq->event_id = $event->id;
            $faq->anchor = $anchors->next($question);
            $faq->save();
            $changed = true;
        }

        if ($anchors && $anchors->seq() !== (int) $event->faq_anchor_seq) {
            // Not through save(): the counter is the FAQ's bookkeeping, not an edit of the event.
            DB::table('events')->where('id', $event->id)->update(['faq_anchor_seq' => $anchors->seq()]);
            $event->faq_anchor_seq = $anchors->seq();
            $event->syncOriginalAttribute('faq_anchor_seq');
        }

        $event->unsetRelation('faqs');

        // The page changed, so its <lastmod> does too, when nothing else on the event did.
        if ($changed && ! $event->wasChanged()) {
            $event->touchQuietly();
        }
    }
}
