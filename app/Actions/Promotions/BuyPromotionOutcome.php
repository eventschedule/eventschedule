<?php

namespace App\Actions\Promotions;

use App\Models\BoostCampaign;

/**
 * The campaign the buyer lands on: the one BuyPromotion opened and paid for, or (`$again`) the
 * buyer's own campaign that this payment already opened, a form sent twice.
 */
final readonly class BuyPromotionOutcome
{
    public function __construct(public BoostCampaign $campaign, public bool $again = false) {}
}
