<?php

namespace App\Services\Newsletters;

use App\Actions\Newsletters\NewsletterRefused;
use App\Models\Newsletter;
use App\Models\Role;
use App\Models\User;
use App\Services\Audience\AudienceMailGuard;
use App\Services\Mail\InstallMail;
use App\Services\Schedules\ScheduleLimits;

/**
 * The checks a newsletter is put to before it is sent or scheduled, asked in the order a door
 * names (docs/REFACTOR_PLAN.md, newsletters). The owner's Schedule and Send now ask the
 * newsletter's status first and the audience gates after it (SEND_ORDER: the owner's decision of
 * 2026-11-30, before which Schedule asked the gates first), which decides only which message
 * shows when two apply; the platform admin's doors ask the status alone. Each gate is the shared one (AudienceMailGuard, ScheduleLimits::canSendAudienceMail(),
 * NewsletterService::onlyUnsolicited()), so this and NewsletterService::send() cannot drift.
 */
final class NewsletterSendGates
{
    public const STATUS = 'status';

    public const AB_VARIANT = 'ab_variant';

    public const MAIL_PAUSED = 'mail_paused';

    public const PLAN_LIMIT = 'plan_limit';

    public const ONLY_UNSOLICITED = 'only_unsolicited';

    public const VERIFICATION = 'verification';

    /** The owner's Send now and Schedule (NewsletterSendController::send() and schedule()). */
    public const SEND_ORDER = [self::STATUS, self::AB_VARIANT, self::MAIL_PAUSED, self::PLAN_LIMIT, self::ONLY_UNSOLICITED, self::VERIFICATION];

    /** The platform admin's doors: a platform newsletter has no schedule to ask the rest of. */
    public const PLATFORM_ORDER = [self::STATUS];

    public function __construct(private NewsletterService $service) {}

    /**
     * The first check of $order that refuses, or null. The recipients are counted only when a
     * check needs them, as the doors did.
     *
     * @param  list<self::STATUS|self::AB_VARIANT|self::MAIL_PAUSED|self::PLAN_LIMIT|self::ONLY_UNSOLICITED|self::VERIFICATION>  $order
     */
    public function refusal(array $order, Newsletter $newsletter, ?Role $role, User $user): ?NewsletterRefused
    {
        // Ahead of every order: where no mail leaves, nobody would get it and it would read as sent.
        if (! InstallMail::sends()) {
            return new NewsletterRefused(NewsletterRefused::NO_MAIL);
        }

        foreach ($order as $check) {
            $refused = match ($check) {
                self::STATUS => in_array($newsletter->status, ['draft', 'scheduled'])
                    ? null : new NewsletterRefused(NewsletterRefused::ALREADY_SENT),
                self::AB_VARIANT => $newsletter->ab_test_id && $newsletter->abTest?->status === 'pending'
                    ? new NewsletterRefused(NewsletterRefused::AB_VARIANT) : null,
                self::MAIL_PAUSED => AudienceMailGuard::mailPaused($role, $user)
                    ? new NewsletterRefused(NewsletterRefused::MAIL_PAUSED) : null,
                self::PLAN_LIMIT => (new ScheduleLimits($role))->canSendNewsletter()
                    ? null
                    : new NewsletterRefused(NewsletterRefused::PLAN_LIMIT, ['used' => (new ScheduleLimits($role))->newslettersSentThisMonth(), 'limit' => (new ScheduleLimits($role))->newsletterLimit()]),
                self::ONLY_UNSOLICITED => $this->countAndAskRuleA($newsletter, $role)
                    ? new NewsletterRefused(NewsletterRefused::ONLY_UNSOLICITED) : null,
                self::VERIFICATION => (new ScheduleLimits($role))->canSendAudienceMail($this->recipientCount($newsletter, $role), $user)
                    ? null : new NewsletterRefused(NewsletterRefused::NEEDS_VERIFICATION),
            };

            if ($refused) {
                return $refused;
            }
        }

        return null;
    }

    /** Everyone the newsletter would go to now: the schedule's audience, or the platform's. */
    public function recipientCount(Newsletter $newsletter, ?Role $role): int
    {
        return $role
            ? $this->service->resolveRecipients($role, $newsletter->segment_ids ?? [])->count()
            : $this->service->resolveAdminRecipients($newsletter->segment_ids ?? [])->count();
    }

    /**
     * The figures for "a repeat at $every to $count people could never go out on this plan", or
     * null. A month holds up to five weekly runs. Only where there is a limit at all:
     * newsletterLimit() is null on selfhost and with the schedule's own email settings.
     *
     * @return array{count: string, limit: string}|null
     */
    public function repeatOverLimit(Role $role, int $count, string $every): ?array
    {
        $limit = (new ScheduleLimits($role))->newsletterLimit();
        if ($limit === null) {
            return null;
        }

        $perMonth = $count * ($every === 'week' ? 5 : 1);

        return $perMonth > $limit
            ? ['count' => number_format($perMonth), 'limit' => number_format($limit)]
            : null;
    }

    /** Rule A, asked once the recipients are counted, as the doors did. */
    private function countAndAskRuleA(Newsletter $newsletter, Role $role): bool
    {
        $this->recipientCount($newsletter, $role);

        return $this->service->onlyUnsolicited($role, $newsletter->segment_ids ?? []);
    }
}
