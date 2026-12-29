<?php

namespace App\Actions\Promotions;

use App\Models\BoostPartner;
use App\Services\Promotions\PartnerConnection;

/** A partner that logged in with Facebook picks its Page and ad account from its own. */
final class ChoosePartnerAssets
{
    public function __construct(private readonly CheckPartnerConnection $check) {}

    public function handle(BoostPartner $partner, string $adAccountId, string $pageId): PartnerCheck|PartnerConnectionRefused
    {
        if ($partner->connection_method !== BoostPartner::METHOD_LOGIN || ! $partner->meta_token) {
            return PartnerConnectionRefused::NoLogin;
        }

        if (PartnerConnection::changesTheirCurrency($partner, BoostPartner::METHOD_LOGIN, $adAccountId, $pageId)) {
            return PartnerConnectionRefused::OtherCurrency;
        }

        // Another Page or ad account while a boost runs on the current ones: the sync would read
        // it with an account it no longer uses and, once another is in place, abandon it while it
        // still runs at Meta.
        $moves = $adAccountId !== (string) $partner->ad_account_id || $pageId !== (string) $partner->page_id;
        if ($moves && $partner->ad_account_id && PartnerConnection::hasLiveWork($partner)) {
            return PartnerConnectionRefused::BoostsRunning;
        }

        $partner->forceFill(['page_id' => $pageId, 'ad_account_id' => $adAccountId] + ($moves ? PartnerConnection::UNREAD : []))->save();

        return $this->check->handle($partner);
    }
}
