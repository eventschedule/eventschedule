<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NewsletterUnsubscribe extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'role_id',
        'email',
        'unsubscribed_at',
        'newsletter_id',
    ];

    protected $casts = [
        'unsubscribed_at' => 'datetime',
    ];

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
