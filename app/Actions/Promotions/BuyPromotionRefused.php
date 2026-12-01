<?php

namespace App\Actions\Promotions;

/**
 * Why BuyPromotion opened no campaign, or marked the one it opened failed. The form words it
 * (PromotionController::store()), and releases the payment first where none was taken.
 */
final readonly class BuyPromotionRefused
{
    /** This payment opened somebody else's campaign. */
    public const NOT_YOURS = 'not_yours';

    /** The operator has set no usable price for this pricing model. Nothing was opened. */
    public const RATE_NOT_CONFIGURED = 'rate_not_configured';

    /** The schedule already runs as many network promotions as it may at once. Nothing was opened. */
    public const MAX_CONCURRENT = 'max_concurrent';

    /** The ad could not be made or the payment could not be taken; the campaign is marked failed. */
    public const PAYMENT_FAILED = 'payment_failed';

    public function __construct(public string $code) {}
}
