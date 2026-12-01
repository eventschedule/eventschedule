<?php

namespace App\Services\Ai;

use App\Models\EventFaq;

/**
 * "Suggest questions" on the event form's FAQ row: questions a guest would ask, answered only from
 * what the event's own text says. A question about the organizer's own rules (refunds, an age
 * limit, giving a ticket away) comes back with no answer, for the organizer to write: an invented
 * refund policy is worse than none. Nothing here is saved; the form shows the list to tick.
 */
final class FaqWriter
{
    public const MAX_SUGGESTIONS = 8;

    /**
     * @param  array{name: string, short_description?: ?string, description?: ?string, venue?: ?string, online?: bool, tickets?: bool, existing?: list<string>}  $event
     * @return list<array{question: string, answer: string}>|null
     */
    public static function suggest(array $event, string $language): ?array
    {
        $config = config('ai_prompts.event_faqs');

        $prompt = str_replace(
            [':event_name', ':short_description', ':description', ':venue', ':format', ':tickets', ':existing', ':language'],
            [
                $event['name'],
                $event['short_description'] ?: 'none',
                $event['description'] ?: 'none',
                $event['venue'] ?: 'none',
                ! empty($event['online']) ? 'online' : 'in person',
                ! empty($event['tickets']) ? 'yes' : 'no',
                $event['existing'] ? implode(' | ', $event['existing']) : 'none',
                $language,
            ],
            $config['base']
        );

        $data = GeminiClient::sendRequest($prompt);

        if (! is_array($data)) {
            return null;
        }

        $rows = $data['faqs'] ?? (isset($data[0]['faqs']) ? $data[0]['faqs'] : $data);
        if (! is_array($rows)) {
            return null;
        }

        $out = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['question'] ?? null) || trim($row['question']) === '') {
                continue;
            }

            $out[] = [
                'question' => mb_substr(self::plain($row['question']), 0, EventFaq::QUESTION_MAX),
                'answer' => mb_substr(self::plain(is_string($row['answer'] ?? null) ? $row['answer'] : ''), 0, EventFaq::ANSWER_MAX),
            ];

            if (count($out) >= self::MAX_SUGGESTIONS) {
                break;
            }
        }

        return $out ?: null;
    }

    /** The house rule on dashes holds for generated text too. */
    private static function plain(string $text): string
    {
        return trim(str_replace(["\u{2014}", "\u{2013}"], '-', $text));
    }
}
