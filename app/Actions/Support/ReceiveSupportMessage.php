<?php

namespace App\Actions\Support;

use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Services\Messaging\OneSignalService;
use App\Services\Support\SupportAdminMail;
use App\Services\Support\SupportPresence;
use App\Utils\UrlUtils;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

/**
 * A question to support is kept in its conversation, which is open again if it was closed, and the
 * admin is told. Called by the three doors one comes in through: a signed-in person's chat
 * (SupportChatController), a visitor's on the marketing site (SupportChatGuestController) and a
 * selfhosted install's (Api\SelfhostSupportController). Each finds or opens the conversation itself,
 * since how it knows the person, and how many conversations it lets them open, is its own.
 *
 * The answer to one is App\Services\Support\SupportReplies.
 */
final class ReceiveSupportMessage
{
    /** @throws QueryException where an install's message with this client id is there already */
    public function handle(SupportMessageInput $input): SupportMessage
    {
        $conversation = $input->conversation;

        $conversation->fill(array_filter(['guest_name' => $input->name, 'guest_email' => $input->email]));
        $conversation->status = 'open';
        $conversation->last_message_at = now();
        $conversation->save();

        $message = SupportMessage::create([
            'support_conversation_id' => $conversation->id,
            'user_id' => $input->from?->id,
            'body' => $input->body,
            'is_from_admin' => false,
            'logs' => $input->logs,
            'client_id' => $input->clientId,
        ]);

        // The message is saved, so a failure past this point is reported and never thrown: it would
        // make them send it again.
        try {
            $this->tellTheAdmin($conversation, $input);
        } catch (\Exception $e) {
            report($e);
        }

        return $message;
    }

    /**
     * The primary admin is emailed online or not (once per burst); while available the
     * support-presence alert (toast, chime, tab title) fires in the AP too.
     */
    private function tellTheAdmin(SupportConversation $conversation, SupportMessageInput $input): void
    {
        SupportAdminMail::send($conversation, $input->body);

        $admin = SupportPresence::agentUser();

        if (! $admin || ($input->pushBurstMinutes && ! Cache::add("support_guest_push_{$conversation->id}", true, now()->addMinutes($input->pushBurstMinutes)))) {
            return;
        }

        OneSignalService::pushToUser($admin, [
            'title_key' => 'messages.push_support_message_title',
            'body_key' => 'messages.push_support_message_body',
            'url' => app_url('/admin/support?c='.UrlUtils::encodeId($conversation->id)),
        ], null);
    }
}
