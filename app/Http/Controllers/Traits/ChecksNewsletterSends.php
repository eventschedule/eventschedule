<?php

namespace App\Http\Controllers\Traits;

use App\Models\Newsletter;
use App\Models\Role;
use App\Services\AudienceMailGuard;
use App\Services\NewsletterService;

/**
 * The checks a schedule's newsletter is put to before it is sent, scheduled or saved as a repeat
 * (AudienceMailGuard, verification, imported addresses, the plan's monthly limit, an A/B variant)
 * and the clock a scheduled time is typed in. Shared by the owner's newsletter controllers, which
 * were one NewsletterController until docs/REFACTOR_PLAN.md's newsletter split. Moved verbatim.
 */
trait ChecksNewsletterSends
{
    /**
     * Delegates to the one shared gate so this and NewsletterService::send() cannot drift.
     *
     * $recipients scales it: a small audience goes out without SMTP or an SMS-verified phone.
     * Callers that have not resolved recipients yet pass 0, which is the strict answer and
     * preserves the pre-existing behaviour of the compose-time warning.
     */
    protected function requiresNewsletterVerification($role, int $recipients = 0): bool
    {
        return ! $role->canSendAudienceMail($recipients, auth()->user());
    }

    /**
     * Email sending paused on the owner's account or this person's (AudienceMailGuard, rule C).
     * Asked before anything else on every send, because it holds whatever the audience is.
     */
    protected function mailPaused($role): bool
    {
        return AudienceMailGuard::mailPaused($role, auth()->user());
    }

    /**
     * Why a send to these segments has nobody left to go to under rule A (everyone came from an
     * import or was typed in by hand, and the owner has not paid), or null.
     */
    protected function onlyUnsolicited($role, array $segmentIds, int $count, NewsletterService $service): ?string
    {
        return $service->onlyUnsolicited($role, $segmentIds)
            ? __('messages.newsletter_imported_unpaid')
            : null;
    }

    /**
     * The clock a scheduled time is typed in: the person's own, else the schedule's. The builder
     * names it beside the field, so the two must be asked in one place.
     */
    public static function scheduleTimezone(?Role $role): string
    {
        return auth()->user()->timezone ?: ($role?->timezone ?: 'UTC');
    }

    /**
     * Why a repeat at $every to $count people could never go out on this plan, or null. A month
     * holds up to five weekly runs. Only where there is a limit at all: newsletterLimit() is null
     * on selfhost and with the schedule's own email settings.
     */
    protected function repeatTooBig(Role $role, int $count, string $every): ?string
    {
        $limit = $role->newsletterLimit();
        if ($limit === null) {
            return null;
        }

        $perMonth = $count * ($every === 'week' ? 5 : 1);

        return $perMonth > $limit
            ? __('messages.newsletter_repeat_too_big', ['count' => number_format($perMonth), 'limit' => number_format($limit)])
            : null;
    }

    /** A variant of an A/B test that has not gone out yet. It is sent as a test, never on its own. */
    protected function isPendingAbVariant(Newsletter $newsletter): bool
    {
        return $newsletter->ab_test_id && $newsletter->abTest?->status === 'pending';
    }
}
