<?php

namespace App\Http\Controllers\Traits;

use App\Actions\Newsletters\NewsletterRefused;

/** The words both newsletter doors give an Action's refusal (Actions\Newsletters\NewsletterRefused). */
trait WordsNewsletterRefusals
{
    protected function newsletterRefusal(NewsletterRefused $refused): string
    {
        return match ($refused->code) {
            NewsletterRefused::NO_MAIL => __('messages.no_mail_newsletter'),
            NewsletterRefused::MAIL_PAUSED => __('messages.mail_paused_send'),
            NewsletterRefused::ONLY_UNSOLICITED => __('messages.newsletter_imported_unpaid'),
            NewsletterRefused::NEEDS_VERIFICATION => __('messages.newsletter_requires_verification', ['limit' => (int) config('usage.audience_mail_unverified_max_recipients', 50)]),
            NewsletterRefused::ALREADY_SENT => __('messages.newsletter_already_sent'),
            NewsletterRefused::AB_VARIANT => __('messages.ab_test_send_as_test'),
            NewsletterRefused::PLAN_LIMIT => __('messages.newsletter_limit_reached', $refused->params),
            NewsletterRefused::IN_PAST => __('messages.newsletter_schedule_in_past'),
            NewsletterRefused::REPEAT_AB_TEST => __('messages.newsletter_repeat_no_ab_test'),
            NewsletterRefused::REPEAT_TOO_BIG => __('messages.newsletter_repeat_too_big', $refused->params),
            NewsletterRefused::SYNC_QUEUE_LIMIT => __('messages.newsletter_sync_queue_limit'),
            NewsletterRefused::NO_ADDRESS => __('messages.email_required'),
            NewsletterRefused::TOO_MANY_TESTS => __('messages.please_wait').'...',
            NewsletterRefused::TEST_FAILED => __('messages.test_email_failed'),
            NewsletterRefused::NOT_SCHEDULED => __('messages.newsletter_not_scheduled'),
            NewsletterRefused::AB_TEST_EXISTS => __('messages.ab_test_already_exists'),
            NewsletterRefused::NO_AB_TEST => __('messages.no_ab_test'),
            NewsletterRefused::AB_TEST_NEEDS_QUEUE => __('messages.ab_test_needs_queue'),
            NewsletterRefused::AB_TEST_SENT => __('messages.ab_test_already_sent'),
            NewsletterRefused::AB_TEST_NEEDS_VARIANTS => __('messages.ab_test_needs_variants'),
            NewsletterRefused::AB_TEST_NEEDS_REVIEW => __('messages.ab_test_needs_review'),
            NewsletterRefused::NO_RECIPIENTS => __('messages.newsletter_no_recipients'),
            NewsletterRefused::OVER_LIMIT => __('messages.newsletter_email_limit_exceeded', $refused->params),
            NewsletterRefused::SEND_FAILED => __('messages.newsletter_send_failed'),
        };
    }

    /** The status a test send's refusal answers the builder's fetch with. */
    protected function testRefusalStatus(NewsletterRefused $refused): int
    {
        return $refused->code === NewsletterRefused::TOO_MANY_TESTS ? 429 : 422;
    }
}
