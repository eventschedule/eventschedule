<?php

namespace App\Models;

use App\Utils\MarkdownUtils;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventPart extends Model
{
    protected $fillable = [
        'event_id',
        'name',
        'name_en',
        'description',
        'description_en',
        'description_html',
        'description_html_en',
        'start_time',
        'end_time',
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

        static::saving(function ($model) {
            if ($model->isDirty('name') && $model->exists) {
                $model->name_en = null;
                $model->translation_attempts = 0;
            }

            if ($model->isDirty('description') && $model->exists) {
                $model->description_en = null;
                $model->translation_attempts = 0;
            }

            // Convert markdown to HTML
            $model->description_html = MarkdownUtils::convertToHtml($model->description);
            $model->description_html_en = MarkdownUtils::convertToHtml($model->description_en);
        });
    }

    public function translatedName()
    {
        $value = $this->name;

        if ($this->name_en && (showing_translation($this))) {
            $value = $this->name_en;
        }

        $value = str_ireplace('fuck', 'F@#%', $value);

        return $value;
    }

    public function translatedDescription()
    {
        $value = $this->description_html;

        if ($this->description_html_en && (showing_translation($this))) {
            $value = $this->description_html_en;
        }

        return $value;
    }

    /**
     * A part's `_en` value is in the parent EVENT's target language - EventPart has no language
     * columns of its own - so the caller passes that target in. Selecting by language rather than
     * by a "showing translation" boolean keeps agenda rows in step with the event name above them
     * on a curator page; see Event::textInLanguage() for why the boolean inverts there.
     */
    public function nameInLanguage(string $want, ?string $eventTargetLang): string
    {
        $value = ($this->name_en && $eventTargetLang === $want) ? $this->name_en : $this->name;

        return str_ireplace('fuck', 'F@#%', (string) $value);
    }

    public function descriptionHtmlInLanguage(string $want, ?string $eventTargetLang): ?string
    {
        return ($this->description_html_en && $eventTargetLang === $want)
            ? $this->description_html_en
            : $this->description_html;
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return HasMany<EventVideo, $this> */
    public function videos(): HasMany
    {
        return $this->hasMany(EventVideo::class);
    }

    /** @return HasMany<EventVideo, $this> */
    public function approvedVideos(): HasMany
    {
        return $this->hasMany(EventVideo::class)->where('is_approved', true);
    }

    /** @return HasMany<EventComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(EventComment::class);
    }

    /** @return HasMany<EventComment, $this> */
    public function approvedComments(): HasMany
    {
        return $this->hasMany(EventComment::class)->where('is_approved', true);
    }

    /** @return HasMany<EventPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(EventPhoto::class);
    }

    /** @return HasMany<EventPhoto, $this> */
    public function approvedPhotos(): HasMany
    {
        return $this->hasMany(EventPhoto::class)->where('is_approved', true);
    }
}
