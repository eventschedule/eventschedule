<?php

namespace App\Actions\Promotions;

use App\Models\BoostCampaign;
use App\Models\BoostPartner;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Promotions\BoostPartnerService;
use App\Services\Promotions\PartnerConnection;

/**
 * A partner takes its Page and ad account away. Requests still waiting for approval or payment are
 * left as they are, in the currency they were agreed in: nothing launches until it connects again.
 */
final class DisconnectPartner
{
    public function __construct(private readonly BoostPartnerService $boosts) {}

    public function handle(BoostPartner $partner, User $user): ?PartnerConnectionRefused
    {
        // Running boosts are stopped first, while this connection can still reach them (the
        // confirm says so).
        $partner->campaigns()->whereIn('status', BoostCampaign::PARTNER_LIVE_STATUSES)->each(function (BoostCampaign $campaign) use ($user) {
            try {
                $this->boosts->stop($campaign, $user, BoostPartnerService::STOP_BY_PARTNER, __('messages.boost_partner_disconnected_reason'));
            } catch (\Exception $e) {
                report($e);
            }
        });

        // One that could not be stopped, or whose pause did not reach Facebook, keeps the
        // connection: it is needed to try again.
        if (PartnerConnection::hasLiveWork($partner)) {
            return PartnerConnectionRefused::BoostsRunning;
        }

        $partner->forceFill([
            'connection_method' => null,
            'meta_token' => null,
            'meta_user_id' => null,
            'page_id' => null,
            'ad_account_id' => null,
            'connection_error' => null,
            'needs_attention_at' => null,
        ] + PartnerConnection::UNREAD)->save();

        AuditService::log(AuditService::BOOST_PARTNER_DISCONNECT, $user->id, 'BoostPartner', $partner->id);

        return null;
    }
}
