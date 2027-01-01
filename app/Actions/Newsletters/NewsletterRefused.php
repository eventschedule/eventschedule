<?php

namespace App\Actions\Newsletters;

/**
 * Why a newsletter Action did nothing, as a code each door words (docs/REFACTOR_PLAN.md 6.2),
 * with the figures a message names in $params. The doors word them through
 * Traits\WordsNewsletterRefusals.
 */
final readonly class NewsletterRefused
{
    /** Cancel: the newsletter is not scheduled. */
    public const NOT_SCHEDULED = 'not_scheduled';

    /** This install sends no mail (InstallMail::sends()). */
    public const NO_MAIL = 'no_mail';

    /** Sending is paused on the owner's account or the sender's (AudienceMailGuard, rule C). */
    public const MAIL_PAUSED = 'mail_paused';

    /** Rule A took everyone: they came from an import or were typed in, and the owner has not paid. */
    public const ONLY_UNSOLICITED = 'only_unsolicited';

    /** The send is past what an unverified schedule may send (ScheduleLimits::canSendAudienceMail()). */
    public const NEEDS_VERIFICATION = 'needs_verification';

    /** The newsletter is not a draft or scheduled any more. */
    public const ALREADY_SENT = 'already_sent';

    /** A variant of an A/B test that has not gone out: it is sent as a test, never on its own. */
    public const AB_VARIANT = 'ab_variant';

    /** The plan's monthly newsletters are used up. $params: used, limit. */
    public const PLAN_LIMIT = 'plan_limit';

    /** The time typed is not in the future. */
    public const IN_PAST = 'in_past';

    /** A repeat was asked of an A/B test. */
    public const REPEAT_AB_TEST = 'repeat_ab_test';

    /** A repeat to this many people could never go out on this plan. $params: count, limit. */
    public const REPEAT_TOO_BIG = 'repeat_too_big';

    /** Too large to send inside the request on the sync queue. */
    public const SYNC_QUEUE_LIMIT = 'sync_queue_limit';

    /** A test send has no address to go to. */
    public const NO_ADDRESS = 'no_address';

    /** Three test sends inside a minute. */
    public const TOO_MANY_TESTS = 'too_many_tests';

    /** The test send did not leave. */
    public const TEST_FAILED = 'test_failed';

    /** The newsletter is one half of a test already. */
    public const AB_TEST_EXISTS = 'ab_test_exists';

    /** The newsletter is in no test. */
    public const NO_AB_TEST = 'no_ab_test';

    /** The sync queue cannot wait the hours a winner takes. */
    public const AB_TEST_NEEDS_QUEUE = 'ab_test_needs_queue';

    /** The test has gone out, or is on its way. */
    public const AB_TEST_SENT = 'ab_test_sent';

    /** One of the two variants was deleted. */
    public const AB_TEST_NEEDS_VARIANTS = 'ab_test_needs_variants';

    /** A variant would be held for an operator's review (AudienceMailGuard, rule B). */
    public const AB_TEST_NEEDS_REVIEW = 'ab_test_needs_review';

    /** Nobody is on the lists it is for. */
    public const NO_RECIPIENTS = 'no_recipients';

    /** More people than the month's allowance has left. $params: count, remaining. */
    public const OVER_LIMIT = 'over_limit';

    /** It could not be queued. */
    public const SEND_FAILED = 'send_failed';

    /** @param  self::*  $code */
    public function __construct(public string $code, public array $params = []) {}
}
