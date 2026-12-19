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

    /**
     * How many emoji a message is, when it is nothing else (one to three), or 0.
     *
     * A reply of just "👍" is drawn large and without a bubble on both sides of the chat, and is
     * never the whole of a "new reply" email (SendSupportReplyEmail). One emoji is a keycap, a
     * flag, or a pictograph with its skin tone, tags and ZWJ partners: a plain digit, "#" or a
     * text-style © is not one. resources/js/components/SupportChatWidget.vue has the same rule.
     *
     * An older PCRE that does not know these properties answers false with a warning; that reads
     * as "not emoji", which only costs the large drawing.
     */
    public static function emojiCount(?string $body): int
    {
        $body = trim((string) $body);

        if ($body === '' || mb_strlen($body) > 64) {
            return 0;
        }

        $pictograph = '(?:\p{Emoji_Presentation}\x{FE0F}?|\p{Extended_Pictographic}\x{FE0F})[\x{1F3FB}-\x{1F3FF}]?';
        $unit = '(?:[#*0-9]\x{FE0F}?\x{20E3}|\p{Regional_Indicator}{2}|'.$pictograph
            .'[\x{E0020}-\x{E007F}]*(?:\x{200D}\p{Extended_Pictographic}\x{FE0F}?[\x{1F3FB}-\x{1F3FF}]?)*)';

        if (@preg_match('/^(?:'.$unit.'\s*){1,3}$/u', $body) !== 1) {
            return 0;
        }

        return (int) @preg_match_all('/'.$unit.'/u', $body);
    }
}
