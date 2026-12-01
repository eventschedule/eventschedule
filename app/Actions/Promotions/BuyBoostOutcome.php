<?php

namespace App\Actions\Promotions;

use App\Models\BoostCampaign;

/**
 * The campaign the buyer lands on: the one BuyBoost opened and paid for, or the buyer's own
 * campaign that this payment already opened (a form sent twice).
 */
final readonly class BuyBoostOutcome
{
    public function __construct(public BoostCampaign $campaign) {}
}
