<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NewsletterClick extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'newsletter_recipient_id',
        'url',
        'clicked_at',
    ];

    protected $casts = [
        'clicked_at' => 'datetime',
    ];

    /** @return BelongsTo<NewsletterRecipient, $this> */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(NewsletterRecipient::class, 'newsletter_recipient_id');
    }
}
