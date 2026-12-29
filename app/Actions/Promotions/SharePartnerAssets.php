<?php

namespace App\Actions\Promotions;

use App\Models\BoostPartner;
use App\Services\Admin\AuditService;
use App\Services\Promotions\PartnerConnection;

/** A partner names the Page and ad account it shared with the platform's Meta Business. */
final class SharePartnerAssets
{
    public function __construct(private readonly CheckPartnerConnection $check) {}

    public function handle(BoostPartner $partner, string $adAccountId, string $pageId, int $userId): PartnerCheck|PartnerConnectionRefused
    {
        // A share is read with the PLATFORM's token (accessToken() is null for one), so any IDs
        // already shared with our Business would pass every check, show their account's, Business's
        // and Page's names here, and leave only an admin's eye between this account and boosts run
        // and billed on them. Another partner's, or the platform's own, are refused outright.
        if (PartnerConnection::heldElsewhere($partner, $adAccountId, $pageId)) {
            return PartnerConnectionRefused::HeldElsewhere;
        }

        // A live campaign runs on the token of the method it was launched by.
        $otherMethod = $partner->connection_method !== BoostPartner::METHOD_PARTNER_SHARE;
        if ($partner->connection_method && $otherMethod && PartnerConnection::hasLiveWork($partner)) {
            return PartnerConnectionRefused::BoostsRunning;
        }
        if (PartnerConnection::changesTheirCurrency($partner, BoostPartner::METHOD_PARTNER_SHARE, $adAccountId, $pageId)) {
            return PartnerConnectionRefused::OtherCurrency;
        }

        $changed = $otherMethod || $pageId !== $partner->page_id || $adAccountId !== $partner->ad_account_id;
        $partner->forceFill([
            'connection_method' => BoostPartner::METHOD_PARTNER_SHARE,
            'page_id' => $pageId,
            'ad_account_id' => $adAccountId,
            'meta_token' => null,
            'meta_user_id' => null,
        ] + ($changed ? PartnerConnection::UNREAD : []))->save();

        AuditService::log(AuditService::BOOST_PARTNER_CONNECT, $userId, 'BoostPartner', $partner->id, null, ['method' => 'partner_share']);

        return $this->check->handle($partner);
    }
}
