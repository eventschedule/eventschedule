<?php

namespace App\View\Events;

use App\Models\Event;
use App\Models\EventFaq;
use App\Models\Role;
use App\Models\User;
use App\Services\Events\Faq\FaqPropagation;
use App\Utils\UrlUtils;
use App\View\RefusedPost;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What the FAQ row of the event form starts from (event/partials/faq-editor, and its script,
 * resources/js/pages/event-faq-editor.js): the questions, what a refused save sent, where
 * "Copy questions" and "Suggest questions" lead, the starters in the schedule's language and the
 * words. One array for the page's data island; the owner's text in it reaches the page only
 * through Vue's bindings.
 */
final class FaqEditor
{
    /** Starters, in the order they are offered, with what each needs the form to say first. */
    private const STARTERS = [
        'parking' => 'venue',
        'refund' => 'tickets',
        'access' => 'venue',
        'transfer' => 'tickets',
        'age' => null,
    ];

    public function __construct(
        private User $user,
        private Role $role,
        private Event $event,
        private RefusedPost $refused,
        private bool $isFirstEventRun = false,
    ) {}

    /**
     * @param  list<array{question: ?string, answer: ?string}>|null  $copied  the questions a Duplicate or a template carried
     */
    public function state(?array $copied = null): array
    {
        $stored = $this->event->exists ? $this->event->faqs()->get() : collect();
        $byId = $stored->keyBy('id');
        $errors = $this->refused->errors();
        $refused = (bool) $this->refused->input('faqs_submitted');

        if ($refused) {
            $items = collect((array) $this->refused->input('faqs', []))->filter(fn ($row) => is_array($row))->values()->map(fn ($row, $i) => $this->item(
                $byId->get((int) ($row['id'] ?? 0)),
                is_scalar($row['question'] ?? null) ? (string) $row['question'] : '',
                is_scalar($row['answer'] ?? null) ? (string) $row['answer'] : '',
                (bool) ($row['also'] ?? false),
                $errors->first("faqs.{$i}.question") ?: $errors->first("faqs.{$i}.answer") ?: '',
            ));
        } elseif ($stored->isNotEmpty()) {
            $items = $stored->map(fn (EventFaq $faq) => $this->item($faq, $faq->question, (string) $faq->answer));
        } else {
            $items = collect($copied ?? [])->filter(fn ($row) => is_array($row))->map(fn ($row) => $this->item(null, (string) ($row['question'] ?? ''), (string) ($row['answer'] ?? '')));
        }

        $shared = (new FaqPropagation)->sharedWith($this->event, $this->user, $stored);

        return [
            'items' => $items->values()->all(),
            'savedIds' => $stored->pluck('id')->all(),
            'hasSaved' => $stored->isNotEmpty(),
            'hasAnswered' => $stored->contains(fn (EventFaq $faq) => $faq->isAnswered()),
            'open' => $refused && collect($errors->keys())->contains(fn ($key) => str_starts_with($key, 'faqs')),
            'alsoOn' => collect($shared)->map(fn (Collection $events) => $this->names($events))->all(),
            'source' => $this->latestSource(),
            'starters' => $this->starters(),
            'suggest' => $this->suggest(),
            'first' => $this->isFirstEventRun,
            'max' => EventFaq::MAX_PER_EVENT,
            'answerMax' => EventFaq::ANSWER_MAX,
            'pageUrl' => $this->event->exists ? $this->event->getGuestUrl($this->role->subdomain, null, true) : '',
            'urls' => [
                'sources' => route('event.faq_sources', ['subdomain' => $this->role->subdomain]),
                'faqs' => route('event.faqs', ['subdomain' => $this->role->subdomain, 'hash' => '__HASH__']),
                'suggest' => route('event.faq_suggestions', ['subdomain' => $this->role->subdomain]),
            ],
            'labels' => self::labels(),
        ];
    }

    private function item(?EventFaq $faq, string $question, string $answer, bool $also = false, string $error = ''): array
    {
        return [
            'id' => $faq?->id,
            'anchor' => $faq?->anchor,
            'q' => $question,
            'a' => $answer,
            'savedQ' => $faq?->question,
            'savedA' => $faq ? (string) $faq->answer : null,
            'also' => $also,
            'err' => $error,
        ];
    }

    /** "Spring Gala, May Meetup and 5 more", with a date beside a name two events share. */
    private function names(Collection $events): string
    {
        $tz = $this->role->timezone ?: config('app.timezone');
        $counts = $events->countBy('name');
        $named = $events->map(fn (Event $e) => $counts[$e->name] > 1 && $e->starts_at
            ? $e->name.' ('.Carbon::parse($e->starts_at, 'UTC')->setTimezone($tz)->translatedFormat('M j').')'
            : $e->name)->values();

        if ($named->count() <= 3) {
            return $named->count() === 1 ? $named[0] : __('messages.faq_names_and', ['names' => $named->slice(0, -1)->implode(', '), 'last' => $named->last()]);
        }

        return __('messages.faq_names_and_more', ['names' => $named->take(2)->implode(', '), 'count' => $named->count() - 2]);
    }

    /** The latest other event of this schedule with questions: named on the button while it is recent. */
    private function latestSource(): ?array
    {
        $latest = self::sourceQuery($this->role, $this->event)->first(['events.id', 'events.name', 'events.starts_at']);

        if (! $latest) {
            return null;
        }

        return [
            'name' => $latest->name,
            'hash' => UrlUtils::encodeId($latest->id),
            'recent' => $latest->starts_at && Carbon::parse($latest->starts_at, 'UTC')->gt(now()->subYear()),
        ];
    }

    /** The schedule's own events with questions, newest first, other than $except, never a booking. */
    public static function sourceQuery(Role $role, ?Event $except = null)
    {
        return $role->ownEvents()
            ->whereNull('events.appointment_type_id')
            ->when($except?->exists, fn ($q) => $q->where('events.id', '!=', $except->id))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('event_faqs')->whereColumn('event_faqs.event_id', 'events.id'))
            ->reorder()->orderByDesc('events.starts_at')->orderByDesc('events.id');
    }

    private function starters(): array
    {
        $lang = $this->role->language_code ?: 'en';

        return collect(self::STARTERS)->map(fn ($needs, $key) => [
            'key' => $key,
            'q' => __('messages.faq_starter_'.$key, [], $lang),
            'needs' => $needs,
        ])->values()->all();
    }

    /** Suggest questions: on, behind the Enterprise lock (hosted, not on a first event), or not offered. */
    private function suggest(): string
    {
        $ai = (config('services.google.gemini_key') || config('services.openai.api_key')) && ! is_demo_mode();

        if ($ai && $this->role->isEnterprise()) {
            return 'on';
        }

        return $ai && config('app.hosted') && ! $this->isFirstEventRun ? 'locked' : 'hidden';
    }

    public static function labels(): array
    {
        return [
            'title' => __('messages.faq'),
            'prompt' => __('messages.faq_prompt'),
            'no_answer_named' => __('messages.faq_no_answer_named'),
            'help' => __('messages.faq_help'),
            'question' => __('messages.faq_question'),
            'answer' => __('messages.faq_answer'),
            'new_question' => __('messages.faq_new_question'),
            'no_answer_hidden' => __('messages.faq_no_answer_hidden'),
            'markdown' => __('messages.faq_markdown_hint'),
            'add' => __('messages.faq_add_question'),
            'copy_from' => __('messages.faq_copy_from'),
            'copy_from_another' => __('messages.faq_copy_from_another'),
            'suggest' => __('messages.faq_suggest'),
            'see_on_page' => __('messages.faq_see_on_page'),
            'limit' => __('messages.faq_limit', ['count' => EventFaq::MAX_PER_EVENT]),
            'copy_from_label' => __('messages.faq_copy_from_label'),
            'find_event' => __('messages.faq_find_event'),
            'suggested_title' => __('messages.faq_suggested_title'),
            'suggested_note' => __('messages.faq_suggested_note'),
            'already_here' => __('messages.faq_already_here'),
            'no_answer' => __('messages.faq_no_answer'),
            // "Add 3 questions" for every count the tick list can show, so a language with more
            // than two plural forms says each one right.
            'add_counts' => array_map(fn ($n) => trans_choice('messages.faq_add_count', $n, ['count' => $n]), range(0, EventFaq::MAX_PER_EVENT)),
            'over' => __('messages.faq_over_limit', ['count' => EventFaq::MAX_PER_EVENT]),
            'writing' => __('messages.faq_writing'),
            'ready' => __('messages.faq_ready'),
            'failed' => __('messages.faq_failed'),
            'removed' => __('messages.faq_removed'),
            'undo' => __('messages.undo'),
            'question_needed' => __('messages.faq_question_needed'),
            'also' => __('messages.faq_also_change'),
            'also_saving' => __('messages.faq_also_saving'),
            'saving_removes' => __('messages.faq_saving_removes'),
            'copy_link' => __('messages.copy_link'),
            'share' => __('messages.share'),
            'copied' => __('messages.faq_link_copied'),
            'move_up' => __('messages.move_up'),
            'move_down' => __('messages.move_down'),
            'remove' => __('messages.remove'),
            'open' => __('messages.faq_open'),
            'close' => __('messages.close'),
            'drag' => __('messages.drag_to_reorder'),
            'cancel' => __('messages.cancel'),
            'common' => __('messages.faq_common_questions'),
            'to_add' => __('messages.faq_questions_to_add'),
            'enterprise' => __('messages.enterprise'),
        ];
    }
}
