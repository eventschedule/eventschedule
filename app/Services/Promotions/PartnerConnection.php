<?php

namespace App\Services\Promotions;

use App\Models\BoostCampaign;
use App\Models\BoostPartner;

/** What stands in the way of a boost partner's Page and ad account being changed. */
class PartnerConnection
{
    /**
     * What was read about a Page and ad account, and the confirmation given for them. It goes when
     * either is changed: an admin confirms a pair by the names and the owner shown beside it.
     */
    public const UNREAD = [
        'page_name' => null,
        'ad_account_name' => null,
        'ad_account_business_name' => null,
        'confirmed_at' => null,
        'confirmed_by' => null,
    ];

    /** A campaign running, in review at Meta, or still being paused there. */
    public static function hasLiveWork(BoostPartner $partner): bool
    {
        return $partner->campaigns()->where(fn ($q) => $q->whereIn('status', BoostCampaign::PARTNER_LIVE_STATUSES)
            ->orWhereNotNull('pause_pending_at'))->exists();
    }

    /** Whether another partner holds this ad account or Page, or they are the platform's own. */
    public static function heldElsewhere(BoostPartner $partner, string $adAccountId, string $pageId): bool
    {
        $platformAccount = MetaAdsService::bareAccountId((string) config('services.meta.ad_account_id'));
        $platformPage = (string) config('services.meta.page_id');

        if (($platformAccount !== '' && $adAccountId === $platformAccount) || ($platformPage !== '' && $pageId === $platformPage)) {
            return true;
        }

        return BoostPartner::where('id', '!=', $partner->id)
            ->where(fn ($q) => $q->where('ad_account_id', $adAccountId)->orWhere('page_id', $pageId))
            ->exists();
    }

    /** Whether this ad account is in another currency than the one the open requests' budgets were agreed in. */
    public static function changesTheirCurrency(BoostPartner $partner, string $method, string $adAccountId, string $pageId): bool
    {
        $hasOpen = $partner->campaigns()->whereIn('status', BoostCampaign::PARTNER_OPEN_STATUSES)->exists();
        if (! $hasOpen || ! $partner->ad_account_currency || $adAccountId === $partner->ad_account_id) {
            return false;
        }

        try {
            $probe = $partner->replicate()->forceFill(['connection_method' => $method, 'ad_account_id' => $adAccountId, 'page_id' => $pageId]);
            $currency = strtoupper((string) (MetaAdsService::forPartner($probe)->adAccountDetails()['currency'] ?? ''));
        } catch (\Exception $e) {
            return false; // The check that follows the save reports an unreachable account.
        }

        return $currency !== '' && $currency !== strtoupper($partner->ad_account_currency);
    }
}
