<?php

namespace App\Actions\Promotions;

/**
 * Why BuyBoost opened no campaign, or marked the one it opened failed. The form words it
 * (BoostController::store()).
 */
final readonly class BuyBoostRefused
{
    /** The schedule already runs as many Meta campaigns as it may at once. */
    public const MAX_CONCURRENT = 'max_concurrent';

    /** The payment was somebody else's, could not be taken, or the ad could not be made. */
    public const PAYMENT_FAILED = 'payment_failed';

    public function __construct(public string $code) {}
}
