<?php

namespace App\Actions\Promotions;

use App\Models\BoostCampaign;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Which boosts StopBoosts stops, and what a failure is logged as. The caller chooses the boosts
 * (a schedule's, a person's, an event's); StopBoosts takes the unsettled ones among them.
 */
final readonly class StopBoostsInput
{
    public function __construct(
        /** @var Builder<BoostCampaign>|HasMany<BoostCampaign, Model> */
        public Builder|HasMany $boosts,
        /** the warning a boost that could not be stopped is logged under */
        public string $failure,
        /** what the warning names besides the campaign, e.g. ['role_id' => 5] */
        public array $context,
    ) {}
}
