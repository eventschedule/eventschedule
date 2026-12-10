<?php

namespace App\Models;

use App\Services\Events\Faq\FaqMarkdown;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One question of an event's FAQ. `anchor` is the answer's address on the event page
 * (`#faq-<anchor>`), set by App\Services\Events\Faq\FaqAnchors at the first save and never changed
 * afterwards, because organizers send those links. A question with no answer is kept for its owner
 * and never shown to a guest (`scopeAnswered()`).
 *
 * The `_en` columns hold the EVENT's target language, as on EventPart: the caller passes the
 * event's target in.
 */
class EventFaq extends Model
{
    public const MAX_PER_EVENT = 30;

    public const QUESTION_MAX = 255;

    public const ANSWER_MAX = 5000;

    protected $fillable = [
        'event_id',
        'question',
        'question_en',
        'answer',
        'answer_en',
        'sort_order',
        'translation_attempts',
        'last_translated_at',
    ];

    protected $casts = [
        'last_translated_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::saving(function (EventFaq $faq) {
            if ($faq->exists && $faq->isDirty('question')) {
                $faq->question_en = null;
                $faq->translation_attempts = 0;
            }

            if ($faq->exists && $faq->isDirty('answer')) {
                $faq->answer_en = null;
                $faq->translation_attempts = 0;
            }

            // A narrow renderer, not MarkdownUtils::convertToHtml(): an answer is a few lines,
            // and headings, images and ids have no place in it.
            $faq->answer_html = FaqMarkdown::toHtml($faq->answer);
            $faq->answer_html_en = FaqMarkdown::toHtml($faq->answer_en);
        });
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** What a guest may see: a question somebody has answered. */
    public function scopeAnswered($query)
    {
        return $query->whereNotNull('answer')->where('answer', '!=', '');
    }

    public function isAnswered(): bool
    {
        return trim((string) $this->answer) !== '';
    }

    /** The id the answer has on the event page. */
    public function elementId(): string
    {
        return 'faq-'.$this->anchor;
    }

    public function questionInLanguage(string $want, ?string $eventTargetLang): string
    {
        return (string) (($this->question_en && $eventTargetLang === $want) ? $this->question_en : $this->question);
    }

    public function answerHtmlInLanguage(string $want, ?string $eventTargetLang): ?string
    {
        return ($this->answer_html_en && $eventTargetLang === $want) ? $this->answer_html_en : $this->answer_html;
    }
}
