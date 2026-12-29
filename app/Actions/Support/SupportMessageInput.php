<?php

namespace App\Actions\Support;

use App\Models\SupportConversation;
use App\Models\User;

/** A question written to support (ReceiveSupportMessage). */
final readonly class SupportMessageInput
{
    public function __construct(
        public SupportConversation $conversation,
        /** As typed: every place a message is shown escapes it. */
        public string $body,
        /** Who wrote it, where they have an account here. */
        public ?User $from = null,
        /** What somebody without an account says to call them, and where to answer them; null keeps what they said before. */
        public ?string $name = null,
        public ?string $email = null,
        /** The error excerpt a selfhosted install's admin chose to attach. */
        public ?string $logs = null,
        /** The install's own id for the message, unique in its conversation. */
        public ?string $clientId = null,
        /** One push for a burst of messages this many minutes long; null pushes each. */
        public ?int $pushBurstMinutes = null,
    ) {}
}
