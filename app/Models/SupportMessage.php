<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportMessage extends Model
{
    protected $fillable = [
        'support_conversation_id',
        'user_id',
        'body',
        'is_from_admin',
        'read_at',
        // Support chat for selfhost admins: the error excerpt the admin chose to attach, and the
        // install's own id for the message, which makes a retried send add nothing.
        'logs',
        'client_id',
    ];

    protected function casts(): array
    {
        return [
            'is_from_admin' => 'boolean',
            'read_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<SupportConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(SupportConversation::class, 'support_conversation_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
