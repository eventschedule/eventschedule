<?php

namespace App\Services\Backups;

use App\Models\Event;
use App\Models\EventFaq;
use App\Services\Events\Faq\FaqAnchors;
use App\Services\Events\Faq\FaqMarkdown;
use Illuminate\Support\Facades\DB;

/**
 * An event's FAQ out of a backup. An archive is a file anybody can edit, and a restore writes rows
 * without the form's checks, so each row is held to what the form allows: at most
 * EventFaq::MAX_PER_EVENT questions, the column lengths, a question for every answer. The HTML is
 * rendered here (the model's saving hook renders it too, and does again for anything not set).
 *
 * The anchors come back as they were, so a link that was sent before still opens its answer, but
 * only one that is a plain anchor (FaqAnchors::isValid()) and not taken twice; any other row gets a
 * new one. The event's counter is set past the highest q<n>, so a later question never takes the
 * address of one that is gone.
 */
final class FaqRestore
{
    public static function import(mixed $rows, Event $event): void
    {
        if (! is_array($rows) || $rows === []) {
            return;
        }

        $kept = [];
        foreach (array_slice(array_values($rows), 0, EventFaq::MAX_PER_EVENT) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $question = self::text($row['question'] ?? null, EventFaq::QUESTION_MAX);
            if ($question === null) {
                continue;
            }
            $anchor = is_string($row['anchor'] ?? null) && FaqAnchors::isValid($row['anchor']) ? $row['anchor'] : null;
            $kept[] = [$question, $row, $anchor];
        }

        $taken = [];
        $seq = 0;
        foreach ($kept as [, , $anchor]) {
            if ($anchor && preg_match('/^q(\d+)$/', $anchor, $m)) {
                $seq = max($seq, (int) $m[1]);
            }
        }

        $later = [];
        foreach ($kept as $order => [$question, $row, $anchor]) {
            if (! $anchor || isset($taken[$anchor])) {
                $later[] = [$order, $question, $row];

                continue;
            }
            $taken[$anchor] = true;
            self::write($event, $order, $question, $row, $anchor);
        }

        $anchors = new FaqAnchors(array_keys($taken), $seq);
        foreach ($later as [$order, $question, $row]) {
            self::write($event, $order, $question, $row, $anchors->next($question));
        }

        DB::table('events')->where('id', $event->id)->update(['faq_anchor_seq' => min(65535, $anchors->seq())]);
    }

    private static function write(Event $event, int $order, string $question, array $row, string $anchor): void
    {
        try {
            $faq = new EventFaq([
                'question' => $question,
                'question_en' => self::text($row['question_en'] ?? null, EventFaq::QUESTION_MAX),
                'answer' => self::text($row['answer'] ?? null, EventFaq::ANSWER_MAX),
                'answer_en' => self::text($row['answer_en'] ?? null, EventFaq::ANSWER_MAX),
                'sort_order' => $order,
            ]);
            $faq->event_id = $event->id;
            $faq->anchor = $anchor;
            $faq->answer_html = FaqMarkdown::toHtml($faq->answer);
            $faq->save();
        } catch (\Exception $e) {
            report($e);
        }
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
