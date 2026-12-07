<?php

namespace App\Actions\Promotions;

use App\Models\BoostCampaign;
use App\Services\Admin\AuditService;
use App\Services\Promotions\MetaAdsService;
use App\Services\Promotions\PromotionService;
use Illuminate\Support\Facades\DB;

/**
 * Pausing a boost that runs, or resuming one that is paused. The door
 * (BoostController::togglePause()) has decided that this person may, and that it is not a partner's,
 * which has no pause.
 *
 * The Meta service is the door's choice (the fake one when boosting is not configured).
 */
final class PauseOrResumeBoost
{
    public const PAUSED = 'paused';

    public const PAUSE_FAILED = 'pause_failed';

    public const RESUMED = 'resumed';

    public const RESUME_FAILED = 'resume_failed';

    /** Neither running nor paused. */
    public const NOT_RUNNING = 'not_running';

    /** Meta has not been given the campaign yet. */
    public const NOT_READY = 'not_ready';

    public function __construct(private readonly MetaAdsService $metaService) {}

    public function handle(BoostCampaign $campaign, int $userId): string
    {
        // A network promotion is served by this platform, so pausing is purely local -
        // there is nothing to tell Meta, and no meta_campaign_id will ever exist. Without
        // this branch the guard below would reject every pause/resume on the channel.
        if ($campaign->isNetwork()) {
            return $this->toggleNetwork($campaign, $userId);
        }

        if (! $campaign->meta_campaign_id) {
            return self::NOT_READY;
        }

        if ($campaign->isActive()) {
            $success = $this->metaService->pauseCampaign($campaign);
            if ($success) {
                DB::transaction(function () use ($campaign) {
                    $campaign = BoostCampaign::lockForUpdate()->find($campaign->id);
                    if ($campaign->isActive()) {
                        $campaign->update(['status' => 'paused', 'meta_status' => 'PAUSED']);
                    }
                });

                AuditService::log(AuditService::BOOST_PAUSE, $userId, 'BoostCampaign', $campaign->id, null, null, 'role_id:'.$campaign->role_id);
            }

            return $success ? self::PAUSED : self::PAUSE_FAILED;
        }

        if ($campaign->isPaused()) {
            $success = $this->metaService->resumeCampaign($campaign);
            if ($success) {
                DB::transaction(function () use ($campaign) {
                    $campaign = BoostCampaign::lockForUpdate()->find($campaign->id);
                    if ($campaign->isPaused()) {
                        $campaign->update(['status' => 'active', 'meta_status' => 'ACTIVE', 'budget_alert_sent_at' => null]);
                    }
                });

                AuditService::log(AuditService::BOOST_RESUME, $userId, 'BoostCampaign', $campaign->id, null, null, 'role_id:'.$campaign->role_id);
            }

            return $success ? self::RESUMED : self::RESUME_FAILED;
        }

        return self::NOT_RUNNING;
    }

    /**
     * Pause or resume an on-network promotion.
     *
     * Purely a local status flip: delivery is decided by PromotionService's candidate
     * query, which only considers active campaigns. The snapshot is dropped so the change
     * takes effect immediately rather than after the cache TTL.
     */
    private function toggleNetwork(BoostCampaign $campaign, int $userId): string
    {
        if (! $campaign->isActive() && ! $campaign->isPaused()) {
            return self::NOT_RUNNING;
        }

        $paused = $campaign->isActive();

        DB::transaction(function () use ($campaign, $paused) {
            $locked = BoostCampaign::lockForUpdate()->find($campaign->id);

            if ($paused && $locked->isActive()) {
                $locked->update(['status' => 'paused']);
            } elseif (! $paused && $locked->isPaused()) {
                // Clearing the alert flag lets the 75% budget warning fire again for the
                // remainder of the run, as it does on the Meta side.
                $locked->update(['status' => 'active', 'budget_alert_sent_at' => null]);
            }
        });

        app(PromotionService::class)->forgetCandidates();

        AuditService::log(
            $paused ? AuditService::BOOST_PAUSE : AuditService::BOOST_RESUME,
            $userId, 'BoostCampaign', $campaign->id, null, null, 'role_id:'.$campaign->role_id
        );

        return $paused ? self::PAUSED : self::RESUMED;
    }
}
