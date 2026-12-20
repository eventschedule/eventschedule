<?php

namespace App\Services\Support;

use App\Mail\SupportMessageNotification;
use App\Models\SupportConversation;
use App\Utils\UrlUtils;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * The primary admin's email about a new support message, sent by each door a message comes in
 * through (the guest chat, a signed-in customer's chat, a selfhost install's chat), moved from
 * SupportConversation::emailPrimaryAdmin() (docs/REFACTOR_PLAN.md, A7: a side effect is sent by
 * the code that caused it, never from a model).
 */
class SupportAdminMail
{
    /**
     * Emails the primary admin about a new message, whether or not anyone is online in the AP,
     * so every conversation reaches one inbox. One email per burst: someone typing line by line
     * would otherwise send one per line.
     */
    public static function send(SupportConversation $conversation, string $body): void
    {
        $admin = SupportPresence::primaryAdmin();

        if (! $admin || ! Cache::add($conversation->adminMailKey(), true, now()->addMinutes(SupportConversation::ADMIN_EMAIL_DEBOUNCE_MINUTES))) {
            return;
        }

        try {
            // In the admin's own language, like every other mail to an account holder.
            Mail::to($admin->email)->locale(is_valid_language_code($admin->language_code) ? $admin->language_code : 'en')->queue(new SupportMessageNotification(
                $body,
                $conversation->isGuest() ? $conversation->visitorLabel() : $conversation->displayName(),
                false,
                app_url('/admin/support?c='.UrlUtils::encodeId($conversation->id)),
                $conversation->isGuest()
            ));
        } catch (\Throwable $e) {
            // Nothing went out, so the next message must not be held back as if it had.
            Cache::forget($conversation->adminMailKey());

            throw $e;
        }
    }
}
