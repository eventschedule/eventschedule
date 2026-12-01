<?php

namespace App\Actions\Events\Save;

use App\Models\EventFaq;
use App\Rules\FaqHasQuestion;
use Illuminate\Http\Request;

/**
 * The FAQ a door hands SaveEvent: the event's questions in order, or null for "leave them as they
 * are". Only two doors fill it, the event form and the API: the public submit form, the AI import,
 * the feeds and the calendar imports build their input without it, so nothing they post can write
 * an event's FAQ.
 *
 * The form says it sent the list with `faqs_submitted`, which its Vue app renders: a page whose
 * script never started posts no marker, and its empty list is not read as "remove every
 * question". The API sends the list or leaves it out; `[]` clears it.
 *
 * Each row: `id` (raw: the form posts raw ids, the API door decodes its encoded ones and refuses an
 * id that is not this event's), `question` and `answer` when sent (a key left out is kept as
 * stored), and `also` (the form's "Also change it on ...", never the API's). `anchor` is never
 * read: the address is the save's to decide (FaqAnchors).
 */
final readonly class FaqRows
{
    /**
     * @param  list<array{id: ?int, question?: ?string, answer?: ?string, also: bool}>  $rows
     */
    public function __construct(public array $rows) {}

    /** The rules both doors validate the list with. Keys are the request's. */
    public static function rules(): array
    {
        return [
            'faqs' => ['nullable', 'array', 'max:'.EventFaq::MAX_PER_EVENT],
            'faqs.*' => ['array'],
            'faqs.*.question' => [new FaqHasQuestion, 'nullable', 'string', 'max:'.EventFaq::QUESTION_MAX],
            'faqs.*.answer' => ['nullable', 'string', 'max:'.EventFaq::ANSWER_MAX],
            'faqs.*.also' => ['nullable', 'boolean'],
        ];
    }

    public static function messages(): array
    {
        return [
            'faqs.max' => __('messages.faq_limit', ['count' => EventFaq::MAX_PER_EVENT]),
        ];
    }

    public static function fromForm(Request $request): ?self
    {
        if (! $request->boolean('faqs_submitted')) {
            return null;
        }

        return new self(self::rowsFrom($request->input('faqs'), withAlso: true));
    }

    /** The API's list, its ids already decoded by the door. */
    public static function fromApi(Request $request): ?self
    {
        if (! is_array($request->input('faqs'))) {
            return null;
        }

        return new self(self::rowsFrom($request->input('faqs'), withAlso: false));
    }

    private static function rowsFrom(mixed $sent, bool $withAlso): array
    {
        $rows = [];

        foreach (is_array($sent) ? array_values($sent) : [] as $row) {
            if (! is_array($row)) {
                continue;
            }

            $clean = [
                'id' => isset($row['id']) && is_numeric($row['id']) ? (int) $row['id'] : null,
                'also' => $withAlso && filter_var($row['also'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];

            foreach (['question', 'answer'] as $key) {
                if (array_key_exists($key, $row)) {
                    $value = is_scalar($row[$key]) ? trim((string) $row[$key]) : '';
                    $clean[$key] = $value === '' ? null : $value;
                }
            }

            $rows[] = $clean;
        }

        return $rows;
    }
}
