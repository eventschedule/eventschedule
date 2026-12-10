<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NewsletterRecipient extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'newsletter_id',
        'user_id',
        'email',
        'name',
        'token',
        'status',
        'sent_at',
        'error_message',
        'opened_at',
        'open_count',
        'clicked_at',
        'click_count',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'opened_at' => 'datetime',
        'clicked_at' => 'datetime',
    ];

    /** @return BelongsTo<Newsletter, $this> */
    public function newsletter(): BelongsTo
    {
        return $this->belongsTo(Newsletter::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<NewsletterClick, $this> */
    public function clicks(): HasMany
    {
        return $this->hasMany(NewsletterClick::class);
    }

    public function recordOpen(): bool
    {
        $this->increment('open_count');

        $updated = self::where('id', $this->id)
            ->whereNull('opened_at')
            ->update(['opened_at' => now()]);

        return $updated > 0;
    }

    /**
     * Which link, and when: what the newsletter stats show. Not the IP address or browser, which
     * nothing ever read and which identified the reader beyond what the owner already sees.
     */
    public function recordClick(string $url): bool
    {
        $this->increment('click_count');

        $updated = self::where('id', $this->id)
            ->whereNull('clicked_at')
            ->update(['clicked_at' => now()]);

        $this->clicks()->create([
            'url' => $url,
            'clicked_at' => now(),
        ]);

        return $updated > 0;
    }
}
