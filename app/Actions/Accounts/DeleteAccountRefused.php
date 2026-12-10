<?php

namespace App\Actions\Accounts;

/**
 * Why DeleteAccount deleted nothing. The door words it as an error on the settings page's
 * Delete section.
 */
final readonly class DeleteAccountRefused
{
    /** Stripe would not cancel an owned schedule's subscription. */
    public const BILLING_NOT_CANCELLED = 'billing_not_cancelled';

    /** What the person made for other people's schedules could not be handed to their owners. */
    public const NOT_HANDED_OVER = 'not_handed_over';

    /** @param  self::*  $code */
    public function __construct(public string $code) {}
}
