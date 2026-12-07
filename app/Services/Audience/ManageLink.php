<?php

namespace App\Services\Audience;

use App\Models\NewsletterRecipient;
use App\Models\RoleSubscriber;

/**
 * Whose mail a "Manage your account" link came in.
 */
final class ManageLink
{
    /**
     * Resolve a manage token to [email, role, source, locale].
     *
     * Two token namespaces reach this page and both mean the same thing here, so one route serves
     * both rather than duplicating the page's four-state copy:
     *
     * - role_subscribers.token, permanent, the one announcement footers carry.
     * - newsletter_recipients.token, minted per send. Rows survive - both delete paths are soft
     *   updates to status = 'cancelled' - but it is the weaker of the two, so it is tried second.
     *
     * The address is normalised here rather than at each call site. RoleSubscriber lowercases on
     * write but newsletter_recipients has no such mutator, so without this the GET could look the
     * account up under one spelling while StubAccountUtils::find() - which lowercases and trims -
     * found it under another, and the page would contradict its own button.
     */
    public static function resolve(string $token): array
    {
        $subscriber = RoleSubscriber::where('token', $token)->with('role')->first();

        if ($subscriber) {
            return [
                strtolower(trim($subscriber->email)),
                $subscriber->role,
                $subscriber->source,
                $subscriber->locale,
            ];
        }

        $recipient = NewsletterRecipient::where('token', $token)->with('newsletter.role')->first();

        if ($recipient) {
            // No locale on this row - a newsletter is composed in one language - so the schedule's
            // is the best available signal, which the page falls back to anyway.
            return [strtolower(trim((string) $recipient->email)), $recipient->newsletter?->role, 'newsletter', null];
        }

        return [null, null, null, null];
    }
}
