<?php

namespace App\Actions\Promotions;

use App\Exceptions\MetaApiException;
use App\Models\BoostCampaign;
use App\Models\BoostPartner;
use App\Services\Promotions\BoostPartnerAdminNotifier;
use App\Services\Promotions\BoostPartnerService;
use App\Services\Promotions\MetaAdsService;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Client\ConnectionException;

/**
 * Read what Meta says about a partner's Page and ad account, and keep it. A login confirms itself;
 * a partner share waits for a platform admin. What waited only for the connection is launched.
 */
final class CheckPartnerConnection
{
    public function __construct(
        private readonly BoostPartnerService $boosts,
        private readonly BoostPartnerAdminNotifier $admins,
    ) {}

    public function handle(BoostPartner $partner): PartnerCheck|PartnerConnectionRefused
    {
        $shared = $partner->connection_method === BoostPartner::METHOD_PARTNER_SHARE;
        $checks = [];

        try {
            // Inside the try: a login whose token Meta withdrew (the deauthorize webhook clears
            // it) throws here, and is a failed check like any other, not an error page.
            $meta = MetaAdsService::forPartner($partner);

            if ($shared) {
                $business = (string) config('services.meta.business_id');
                $systemUser = (string) config('services.meta.system_user_id');
                if (! $business || ! $systemUser) {
                    return PartnerConnectionRefused::NotConfigured;
                }

                $checks = $this->sharing($meta, $business, $systemUser);
            }

            $checks += $this->read($partner, $meta);
        } catch (MetaApiException|ConnectionException|GuzzleException $e) {
            report($e);
            $checks['reachable'] = false;
        }

        $passed = ! in_array(false, $checks, true);
        $partner->forceFill([
            'connection_error' => $passed ? null : __('messages.boost_partner_check_failed'),
            'connection_checked_at' => now(),
        ]);
        // Only a check that passed ends a "needs attention" (and its 72-hour clock).
        if ($passed) {
            $partner->needs_attention_at = null;
        }
        if ($passed && $partner->connection_method === BoostPartner::METHOD_LOGIN) {
            $partner->confirmed_at = now();
        }
        $partner->save();

        if ($passed) {
            $this->boosts->refreshSnapshots($partner);
        }
        if ($passed && $partner->isUsable()) {
            $this->boosts->launchReady($partner);
        }
        if ($passed && $shared && ! $partner->confirmed_at) {
            $this->admins->awaitingConfirmation($partner);
        }

        return new PartnerCheck($passed, $checks);
    }

    /** Whether the partner shared both with the platform's Business, with the tasks a boost needs. */
    private function sharing(MetaAdsService $meta, string $business, string $systemUser): array
    {
        try {
            $meta->assignSharedAssets($business, $systemUser);
        } catch (MetaApiException $e) {
            // Already assigned answers an error too; the read below is the real test.
        }

        $tasks = $meta->sharedAssetTasks($business);
        $accountTasks = $tasks['ad_account']['permitted_tasks'] ?? [];
        $pageTasks = $tasks['page']['permitted_tasks'] ?? [];

        return [
            'ad_account_shared' => ! empty($tasks['ad_account']) && array_intersect(['MANAGE', 'ADVERTISE'], $accountTasks) !== [],
            'page_shared' => ! empty($tasks['page']) && array_intersect(['ADVERTISE', 'CREATE_CONTENT', 'MANAGE'], $pageTasks) !== [],
        ];
    }

    /** The names, the currency and the time zone, onto the partner; and whether the account can be used. */
    private function read(BoostPartner $partner, MetaAdsService $meta): array
    {
        $account = $meta->adAccountDetails();
        $page = $meta->pageDetails();
        $checks = ['ad_account_active' => (int) ($account['account_status'] ?? 0) === 1];

        $currency = strtoupper((string) ($account['currency'] ?? ''));
        $hasOpen = $partner->campaigns()->whereIn('status', BoostCampaign::PARTNER_OPEN_STATUSES)->exists();
        $otherCurrency = $hasOpen && $partner->ad_account_currency && $currency && $currency !== $partner->ad_account_currency;
        if ($otherCurrency) {
            $checks['currency_matches'] = false;
        }

        $partner->forceFill([
            'page_name' => $page['name'] ?? null,
            'ad_account_name' => $account['name'] ?? null,
            'ad_account_currency' => $otherCurrency ? $partner->ad_account_currency : ($currency ?: null),
            'ad_account_timezone' => $account['timezone_name'] ?? null,
            'ad_account_business_name' => $account['business']['name'] ?? null,
        ]);

        return $checks;
    }
}
