<?php

namespace App\Actions\Newsletters;

use App\Models\Newsletter;
use App\Models\NewsletterAbTest;
use App\Models\Role;
use App\Models\User;
use App\Services\Audience\AudienceMailGuard;
use App\Services\Newsletters\NewsletterSendGates;
use App\Services\Newsletters\NewsletterService;
use App\Services\Schedules\ScheduleLimits;
use Illuminate\Support\Collection;

/**
 * A test goes out: each variant to half of a sample, and hours later the better one to everyone else
 * (NewsletterService::sendAbTestSample()). Asked from either variant.
 */
final class SendAbTest
{
    private NewsletterSendGates $gates;

    /** One NewsletterService for the gates and the send, so the recipients are resolved once. */
    public function __construct(private NewsletterService $service)
    {
        $this->gates = new NewsletterSendGates($service);
    }

    /** @return ?NewsletterRefused null when it is on its way */
    public function handle(Newsletter $newsletter, Role $role, User $user): ?NewsletterRefused
    {
        if ($refused = $this->gates->refusal([NewsletterSendGates::PLAN_LIMIT, NewsletterSendGates::STATUS], $newsletter, $role, $user)) {
            return $refused;
        }

        $test = $newsletter->abTest;
        if (! $test) {
            return new NewsletterRefused(NewsletterRefused::NO_AB_TEST);
        }

        if ($refused = $this->gates->refusal([NewsletterSendGates::MAIL_PAUSED], $newsletter, $role, $user)) {
            return $refused;
        }

        // EvaluateAbTestWinner waits hours for opens and clicks; the sync driver ignores the delay
        // and would pick a winner from a sample nobody has had time to open.
        if (config('queue.default') === 'sync') {
            return new NewsletterRefused(NewsletterRefused::AB_TEST_NEEDS_QUEUE);
        }

        // Claimed by one press of the button.
        if (NewsletterAbTest::whereKey($test->id)->where('status', 'pending')->update(['status' => 'sending']) === 0) {
            return new NewsletterRefused(NewsletterRefused::AB_TEST_SENT);
        }

        $test->refresh();

        // Whatever stops it from here on gives the test back, or it stayed "sending" with nothing
        // sent and could never be sent again.
        try {
            $refused = $this->sendClaimed($test, $newsletter, $role, $user);
        } catch (\Throwable $e) {
            // Unless a variant is on its way already: it is sent then, whatever failed after that.
            if (! $test->newsletters()->where('status', 'sending')->exists()) {
                $test->update(['status' => 'pending']);
            }

            throw $e;
        }

        if ($refused) {
            $test->update(['status' => 'pending']);
        }

        return $refused;
    }

    private function sendClaimed(NewsletterAbTest $test, Newsletter $newsletter, Role $role, User $user): ?NewsletterRefused
    {
        // A variant that was deleted is not one of the two any more.
        $variants = $test->newsletters->where('status', '!=', 'cancelled')->values();
        if ($variants->whereIn('ab_variant', ['A', 'B'])->count() < 2) {
            return new NewsletterRefused(NewsletterRefused::AB_TEST_NEEDS_VARIANTS);
        }

        // Variant A's audience, whichever variant the test was sent from. Variant B's builder does
        // not offer its own (a copy of A's from when it was made).
        $variantA = $variants->firstWhere('ab_variant', 'A') ?? $newsletter;
        $recipients = $this->service->resolveRecipients($role, $variantA->segment_ids ?? []);

        if ($refused = $this->audienceRefusal($variants, $variantA, $recipients, $role, $user)) {
            return $refused;
        }

        return $this->service->sendAbTestSample($test, $variants, $recipients)
            ? null
            : new NewsletterRefused(NewsletterRefused::SEND_FAILED);
    }

    /** What stands in the way of these recipients, in the order it is told. */
    private function audienceRefusal(Collection $variants, Newsletter $variantA, Collection $recipients, Role $role, User $user): ?NewsletterRefused
    {
        if ($this->service->onlyUnsolicited($role, $variantA->segment_ids ?? [])) {
            return new NewsletterRefused(NewsletterRefused::ONLY_UNSOLICITED);
        }

        if ($recipients->isEmpty()) {
            return new NewsletterRefused(NewsletterRefused::NO_RECIPIENTS);
        }

        // A test is two newsletters and a winner sent hours later, which a review cannot hold in one
        // piece: while either variant would be held (AudienceMailGuard, rule B), it is refused, and
        // the first newsletter goes as a plain one.
        foreach ($variants->whereIn('ab_variant', ['A', 'B']) as $variant) {
            $variant->setRelation('role', $role);
            if (AudienceMailGuard::reviewReason($variant, $recipients->count(), $user)) {
                return new NewsletterRefused(NewsletterRefused::AB_TEST_NEEDS_REVIEW);
            }
        }

        // Scaled to the audience, exactly like a plain send. Asked here rather than up front because
        // the recipient count is what decides it - on the strict gate an unverified schedule with
        // eight subscribers could send a normal newsletter but was refused a test.
        $limits = new ScheduleLimits($role);
        if (! $limits->canSendAudienceMail($recipients->count(), $user)) {
            return new NewsletterRefused(NewsletterRefused::NEEDS_VERIFICATION);
        }

        $limit = $limits->newsletterLimit();
        $left = $limit === null ? null : max(0, $limit - $limits->newslettersSentThisMonth());

        return $left !== null && $recipients->count() > $left
            ? new NewsletterRefused(NewsletterRefused::OVER_LIMIT, ['count' => $recipients->count(), 'remaining' => $left])
            : null;
    }
}
