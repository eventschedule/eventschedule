<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing one request asked for that the app does not do (App\Services\Setups\SetupTopics). `topic`
 * is a key of SetupKeys::TOPICS. It stays when the request is emptied or gone: no words, and a
 * `user_id` only while somebody waits for the mail they ticked.
 */
class SetupTopic extends Model
{
    protected $fillable = ['setup_request_id', 'topic', 'wants_mail', 'user_id', 'told_at', 'created_at'];

    protected $casts = ['wants_mail' => 'boolean', 'told_at' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
