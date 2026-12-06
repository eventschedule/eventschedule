<?php

namespace App\Services\Promotions;

use App\Models\BoostAd;
use App\Models\BoostCampaign;
use App\Models\BoostPartner;
use App\Models\Event;
use App\Services\Outbound\SafeFetch;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MetaAdsService
{
    protected string $baseUrl;

    protected string $accessToken;

    protected string $adAccountId;

    protected string $apiVersion;

    protected string $pageId;

    /**
     * With no arguments the platform's own token, ad account and Page from .env. A boost
     * partner's campaign is sent with its partner's account instead: build it with
     * forCampaign() or forPartner(), never with `new`.
     */
    public function __construct(?string $accessToken = null, ?string $adAccountId = null, ?string $pageId = null)
    {
        // META_ACCESS_TOKEN and META_AD_ACCOUNT_ID have no env() default, so an install that
        // never set them holds the key with a null value and config()'s fallback never applies.
        // These properties are typed, so the cast is what keeps an unconfigured install (and
        // MetaAdsServiceFake, which inherits this constructor) from fataling on construction.
        $this->apiVersion = (string) config('services.meta.api_version', 'v21.0');
        $this->baseUrl = "https://graph.facebook.com/{$this->apiVersion}";
        $this->accessToken = (string) ($accessToken ?? config('services.meta.access_token'));
        $this->adAccountId = self::bareAccountId((string) ($adAccountId ?? config('services.meta.ad_account_id')));
        $this->pageId = (string) ($pageId ?? config('services.meta.page_id'));
    }

    /**
     * The service a campaign must be sent with: its partner's token and the ad account and Page
     * it was submitted under (a snapshot, so a partner that reconnects to another account does
     * not move a running campaign), or the platform's own for every other campaign.
     */
    public static function forCampaign(BoostCampaign $campaign): self
    {
        if (! $campaign->isPartner()) {
            return static::make();
        }

        $partner = $campaign->partner;

        return static::make(static::partnerToken($partner), $campaign->meta_ad_account_id ?: $partner?->ad_account_id, $campaign->meta_page_id ?: $partner?->page_id);
    }

    public static function forPartner(BoostPartner $partner): self
    {
        return static::make(static::partnerToken($partner), $partner->ad_account_id, $partner->page_id);
    }

    /**
     * A login partner whose token Meta withdrew (or never gave) has no access: answer as Meta
     * would (190), so every caller takes its "access lost" path. Never fall through to the fake
     * or to the platform's token.
     */
    protected static function partnerToken(?BoostPartner $partner): ?string
    {
        $token = $partner?->accessToken();

        if ($partner && $partner->connection_method === BoostPartner::METHOD_LOGIN && (string) $token === '') {
            throw new \App\Exceptions\MetaApiException('The partner has no Meta token', 190);
        }

        return $token;
    }

    /**
     * The fake stands in whenever the platform has no token of its own (tests, local dev),
     * exactly as BoostController::getMetaService() always chose it; it records the account and
     * Page it was handed so a test can assert where a campaign would have gone.
     */
    protected static function make(?string $token = null, ?string $adAccountId = null, ?string $pageId = null): self
    {
        // The fake only when no token was handed in (the platform's own is meant) and the
        // platform has none (tests, local dev). A login partner's own token always gets the real
        // service, and a missing one never reaches here (partnerToken()).
        if ($token === null && (string) config('services.meta.access_token') === '') {
            return new MetaAdsServiceFake($token, $adAccountId, $pageId);
        }

        return new static($token, $adAccountId, $pageId);
    }

    public static function bareAccountId(string $id): string
    {
        return str_starts_with($id, 'act_') ? substr($id, 4) : $id;
    }

    public function adAccountId(): string
    {
        return $this->adAccountId;
    }

    public function pageId(): string
    {
        return $this->pageId;
    }

    public static function isBoostConfigured(): bool
    {
        return ! empty(config('services.meta.access_token'));
    }

    /**
     * Whether boost:sync has anything to follow: the platform's own Meta setup, or a boost
     * partner (whose campaigns run in the partner's ad account, with the partner's token after a
     * login). Both cron rails gate boost:sync on this.
     */
    public static function shouldSync(): bool
    {
        if (static::isBoostConfigured()) {
            return true;
        }

        try {
            return BoostPartner::whereNotNull('enabled_at')->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    public function isConfigured(): bool
    {
        return ! empty($this->accessToken) && ! empty($this->adAccountId);
    }

    /**
     * Create a full campaign (Campaign + AdSet + Ad) on Meta
     */
    public function createCampaign(BoostCampaign $campaign): array
    {
        $metaCampaignId = null;

        try {
            // 1. Create Campaign
            $campaignResponse = $this->apiPost("act_{$this->adAccountId}/campaigns", [
                'name' => $campaign->name,
                'objective' => $campaign->objective,
                'status' => 'PAUSED',
                'special_ad_categories' => [],
            ]);

            $metaCampaignId = $campaignResponse['id'];

            // 2. Create Ad Set
            $adSetData = [
                'name' => $campaign->name.' - Ad Set',
                'campaign_id' => $metaCampaignId,
                'billing_event' => 'IMPRESSIONS',
                'optimization_goal' => $this->getOptimizationGoal($campaign->objective),
                'targeting' => json_encode($campaign->targeting ?? $this->getDefaultTargeting()),
                'status' => 'PAUSED',
            ];

            if ($campaign->budget_type === 'daily') {
                $adSetData['daily_budget'] = (int) round($campaign->daily_budget * 100);
            } else {
                $adSetData['lifetime_budget'] = (int) round($campaign->lifetime_budget * 100);
            }

            if ($campaign->scheduled_start) {
                $adSetData['start_time'] = $campaign->scheduled_start->toIso8601String();
            }
            if ($campaign->scheduled_end) {
                $adSetData['end_time'] = $campaign->scheduled_end->toIso8601String();
            }

            if ($campaign->placements) {
                $existing = json_decode($adSetData['targeting'], true);
                $existing['publisher_platforms'] = $campaign->placements;
                $adSetData['targeting'] = json_encode($existing);
            }

            $adSetResponse = $this->apiPost("act_{$this->adAccountId}/adsets", $adSetData);
            $metaAdSetId = $adSetResponse['id'];

            // 3. Create Ad(s)
            $adIds = [];
            foreach ($campaign->ads as $ad) {
                $adId = $this->createAd($ad, $metaAdSetId);
                $adIds[] = $adId;
            }

            // 4. Activate campaign
            $this->apiPost($metaCampaignId, [
                'status' => 'ACTIVE',
            ]);

            // Also activate the ad set
            $this->apiPost($metaAdSetId, [
                'status' => 'ACTIVE',
            ]);

            return [
                'meta_campaign_id' => $metaCampaignId,
                'meta_adset_id' => $metaAdSetId,
                'ad_ids' => $adIds,
            ];
        } catch (\Exception $e) {
            // Clean up the orphaned Meta campaign (cascades to adsets/ads)
            if ($metaCampaignId) {
                try {
                    $this->apiDelete($metaCampaignId);
                } catch (\Exception $cleanupError) {
                    Log::warning('Meta Ads: Failed to clean up orphaned campaign', [
                        'campaign_id' => $campaign->id,
                        'meta_campaign_id' => $metaCampaignId,
                        'error' => $cleanupError->getMessage(),
                    ]);
                }
            }

            Log::error('Meta Ads: Failed to create campaign', [
                'campaign_id' => $campaign->id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Create a single ad within an ad set
     */
    protected function createAd(BoostAd $ad, string $adSetId): string
    {
        // Upload image if needed
        $imageHash = $ad->image_hash;
        if (! $imageHash && $ad->image_url) {
            $imageHash = $this->uploadImage($ad->image_url);
            if (! $imageHash) {
                throw new \Exception('Failed to upload ad image');
            }
            $ad->update(['image_hash' => $imageHash]);
        }

        if (! $imageHash) {
            throw new \Exception('Ad has no image: neither image_hash nor image_url is set');
        }

        // Create creative
        $creativeData = [
            'name' => $ad->headline.' - Creative',
            'object_story_spec' => json_encode([
                'page_id' => $this->pageId,
                'link_data' => [
                    'message' => $ad->primary_text,
                    'link' => $ad->destination_url,
                    'name' => $ad->headline,
                    'description' => $ad->description,
                    'call_to_action' => [
                        'type' => $ad->call_to_action,
                    ],
                    'image_hash' => $imageHash,
                ],
            ]),
        ];

        $creativeResponse = $this->apiPost("act_{$this->adAccountId}/adcreatives", $creativeData);
        $metaCreativeId = $creativeResponse['id'];

        // Create ad
        $adResponse = $this->apiPost("act_{$this->adAccountId}/ads", [
            'name' => $ad->headline,
            'adset_id' => $adSetId,
            'creative' => json_encode(['creative_id' => $metaCreativeId]),
            'status' => 'ACTIVE',
        ]);

        $ad->update([
            'meta_ad_id' => $adResponse['id'],
            'meta_creative_id' => $metaCreativeId,
            'status' => 'active',
        ]);

        return $adResponse['id'];
    }

    /**
     * Upload an image to Meta's ad image library
     */
    public function uploadImage(string $imageUrl): ?string
    {
        try {
            // SSRF-safe download: validates the URL, pins the connection to the
            // vetted IP (defeats DNS rebinding), and re-validates every redirect hop.
            $imageContents = SafeFetch::safeFetch($imageUrl, 30);
            if ($imageContents === null) {
                Log::error('Meta Ads: Failed to download image', [
                    'image_url' => $imageUrl,
                ]);

                return null;
            }
            $tempPath = storage_path('app/temp/boost_'.uniqid().'.jpg');

            $tempDir = dirname($tempPath);
            if (! is_dir($tempDir)) {
                mkdir($tempDir, 0700, true);
            }

            file_put_contents($tempPath, $imageContents);

            // Resize to 1080px wide, preserving aspect ratio within Meta's allowed range
            $this->resizeImage($tempPath, 1080);

            // Upload to Meta
            $response = Http::withToken($this->accessToken)
                ->attach('filename', file_get_contents($tempPath), 'boost_image.jpg')
                ->post("{$this->baseUrl}/act_{$this->adAccountId}/adimages");

            // Clean up temp file
            @unlink($tempPath);

            $data = $response->json();
            if (isset($data['images'])) {
                $imageData = reset($data['images']);

                return $imageData['hash'] ?? null;
            }

            return null;
        } catch (\Exception $e) {
            if (isset($tempPath) && file_exists($tempPath)) {
                @unlink($tempPath);
            }
            Log::error('Meta Ads: Failed to upload image', [
                'image_url' => $imageUrl,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Resize an image to fit Meta ad specs, preserving aspect ratio.
     * Meta feed ads allow ratios from 1.91:1 (landscape) to 4:5 (portrait).
     * Only crops if the source ratio exceeds these bounds.
     */
    protected function resizeImage(string $path, int $width, int $height = 0): void
    {
        $info = getimagesize($path);
        if (! $info) {
            return;
        }

        $sourceWidth = $info[0];
        $sourceHeight = $info[1];
        $mime = $info['mime'];

        $source = match ($mime) {
            'image/jpeg' => imagecreatefromjpeg($path),
            'image/png' => imagecreatefrompng($path),
            'image/webp' => imagecreatefromwebp($path),
            default => null,
        };

        if (! $source) {
            return;
        }

        $sourceRatio = $sourceWidth / $sourceHeight;

        // Meta allowed range: 1.91:1 (landscape) to 4:5 (portrait)
        $maxRatio = 1.91;
        $minRatio = 4 / 5;

        $cropX = 0;
        $cropY = 0;
        $cropWidth = $sourceWidth;
        $cropHeight = $sourceHeight;

        if ($sourceRatio > $maxRatio) {
            // Too wide - crop sides
            $cropWidth = (int) ($sourceHeight * $maxRatio);
            $cropX = ($sourceWidth - $cropWidth) / 2;
            $sourceRatio = $maxRatio;
        } elseif ($sourceRatio < $minRatio) {
            // Too tall - crop top and bottom
            $cropHeight = (int) ($sourceWidth / $minRatio);
            $cropY = ($sourceHeight - $cropHeight) / 2;
            $sourceRatio = $minRatio;
        }

        if ($height <= 0) {
            $height = (int) round($width / $sourceRatio);
        }

        $dest = imagecreatetruecolor($width, $height);
        imagecopyresampled($dest, $source, 0, 0, (int) $cropX, (int) $cropY, $width, $height, (int) $cropWidth, (int) $cropHeight);
        imagejpeg($dest, $path, 90);

        imagedestroy($source);
        imagedestroy($dest);
    }

    /**
     * Pause a campaign on Meta
     */
    public function pauseCampaign(BoostCampaign $campaign): bool
    {
        try {
            $this->apiPost($campaign->meta_campaign_id, ['status' => 'PAUSED']);

            return true;
        } catch (\Exception $e) {
            Log::error('Meta Ads: Failed to pause campaign', [
                'campaign_id' => $campaign->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Resume a paused campaign on Meta
     */
    public function resumeCampaign(BoostCampaign $campaign): bool
    {
        try {
            $this->apiPost($campaign->meta_campaign_id, ['status' => 'ACTIVE']);

            return true;
        } catch (\Exception $e) {
            Log::error('Meta Ads: Failed to resume campaign', [
                'campaign_id' => $campaign->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Delete a campaign on Meta
     */
    public function deleteCampaign(BoostCampaign $campaign): bool
    {
        try {
            $this->apiDelete($campaign->meta_campaign_id);

            return true;
        } catch (\Exception $e) {
            Log::error('Meta Ads: Failed to delete campaign', [
                'campaign_id' => $campaign->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Fetch campaign-level insights
     */
    public function fetchCampaignInsights(BoostCampaign $campaign): ?array
    {
        try {
            $response = $this->apiGet("{$campaign->meta_campaign_id}/insights", [
                'fields' => 'impressions,reach,clicks,ctr,cpc,cpm,spend,actions',
                'date_preset' => 'maximum',
            ]);

            return $response['data'][0] ?? null;
        } catch (\Exception $e) {
            Log::error('Meta Ads: Failed to fetch campaign insights', [
                'campaign_id' => $campaign->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Fetch per-ad insights
     */
    public function fetchAdInsights(BoostAd $ad): ?array
    {
        try {
            $response = $this->apiGet("{$ad->meta_ad_id}/insights", [
                'fields' => 'impressions,reach,clicks,ctr,spend',
            ]);

            return $response['data'][0] ?? null;
        } catch (\Exception $e) {
            Log::error('Meta Ads: Failed to fetch ad insights', [
                'ad_id' => $ad->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Check the status of a campaign on Meta (detect rejections)
     */
    public function checkAdStatus(BoostCampaign $campaign): array
    {
        try {
            $response = $this->apiGet($campaign->meta_campaign_id, [
                'fields' => 'status,effective_status',
            ]);

            $statuses = [];
            foreach ($campaign->ads as $ad) {
                if (! $ad->meta_ad_id) {
                    continue;
                }
                $adResponse = $this->apiGet($ad->meta_ad_id, [
                    'fields' => 'status,effective_status,ad_review_feedback',
                ]);
                $statuses[] = [
                    'id' => $ad->meta_ad_id,
                    'status' => $adResponse['effective_status'] ?? $adResponse['status'] ?? null,
                    'rejection_reason' => $adResponse['ad_review_feedback']['global']['review_feedback'] ?? null,
                ];
            }

            return [
                'campaign_status' => $response['effective_status'] ?? $response['status'] ?? null,
                'ad_statuses' => $statuses,
            ];
        } catch (\Exception $e) {
            Log::error('Meta Ads: Failed to check ad status', [
                'campaign_id' => $campaign->id,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Generate Quick Boost defaults based on event data
     */
    public function generateQuickBoostDefaults(Event $event): array
    {
        $event->loadMissing(['roles', 'tickets']);
        $venue = $event->venue;
        $hasEventUrl = ! empty($event->event_url);
        $hasVenue = $venue !== null;

        // Determine event type
        if ($hasVenue && $hasEventUrl) {
            $eventType = 'hybrid';
        } elseif ($hasEventUrl) {
            $eventType = 'online';
        } else {
            $eventType = 'in_person';
        }

        // Targeting
        $targeting = $this->buildTargeting($event, $eventType, $venue);

        // Creative
        $creative = $this->buildCreative($event, $eventType, $venue);

        // Budget suggestion
        $budget = $this->suggestBudget($event, $eventType);

        // Duration
        $duration = $this->calculateDuration($event);

        // CTA
        $cta = $this->suggestCta($event);

        // Destination URL
        $destinationUrl = $event->getGuestUrl(false, null, true);

        return [
            'event_type' => $eventType,
            'targeting' => $targeting,
            'headline' => $creative['headline'],
            'primary_text' => $creative['primary_text'],
            'description' => $creative['description'],
            'call_to_action' => $cta,
            'budget' => $budget,
            'duration_days' => $duration['days'],
            'scheduled_start' => $duration['start'],
            'scheduled_end' => $duration['end'],
            'destination_url' => $destinationUrl,
            'image_url' => $event->getImageUrl(),
            'warnings' => $this->getWarnings($event, $eventType, $duration),
        ];
    }

    protected function buildTargeting(Event $event, string $eventType, $venue): array
    {
        $targeting = [
            'age_min' => 18,
            'age_max' => 65,
        ];

        if ($eventType === 'in_person' || $eventType === 'hybrid') {
            if ($venue && $venue->geo_lat && $venue->geo_lon) {
                $targeting['geo_locations'] = [
                    'custom_locations' => [
                        [
                            'latitude' => (float) $venue->geo_lat,
                            'longitude' => (float) $venue->geo_lon,
                            'radius' => 25,
                            'distance_unit' => 'mile',
                        ],
                    ],
                ];
            } elseif ($venue && $venue->country_code) {
                $targeting['geo_locations'] = [
                    'countries' => [strtoupper($venue->country_code)],
                ];
            }
        } else {
            // Online event: country-level or worldwide
            $role = $event->roles->first();
            if ($role && $role->country_code) {
                $targeting['geo_locations'] = [
                    'countries' => [strtoupper($role->country_code)],
                ];
            } elseif ($role && $role->language_code === 'en') {
                $targeting['geo_locations'] = [
                    'countries' => ['US', 'GB', 'CA', 'AU'],
                ];
            }
        }

        // Fallback: Meta requires geo_locations in targeting
        if (empty($targeting['geo_locations'])) {
            $targeting['geo_locations'] = [
                'location_types' => ['home'],
                'countries' => ['US', 'GB', 'CA', 'AU'],
            ];
        }

        // Infer interests from event category
        $interests = $this->inferInterests($event);
        if (! empty($interests)) {
            $targeting['interests'] = $interests;
        }

        return $targeting;
    }

    protected function buildCreative(Event $event, string $eventType, $venue): array
    {
        $eventName = $event->translatedName();
        $venueName = $venue ? ($venue->translatedName() ?: $venue->translatedAddress1()) : '';
        $city = $venue ? $venue->translatedCity() : '';

        switch ($eventType) {
            case 'online':
                $platformHint = '';
                if ($event->event_url) {
                    $domain = $event->getEventUrlDomain();
                    if (str_contains($domain, 'youtube')) {
                        $platformHint = ' on YouTube';
                    } elseif (str_contains($domain, 'zoom')) {
                        $platformHint = ' on Zoom';
                    }
                }

                return [
                    'headline' => mb_substr(__('messages.boost_headline_online', ['name' => $eventName]), 0, 40),
                    'primary_text' => mb_substr(__('messages.boost_text_online', ['name' => $eventName, 'platform' => $platformHint]), 0, 125),
                    'description' => mb_substr(__('messages.boost_desc_online'), 0, 30),
                ];

            case 'hybrid':
                return [
                    'headline' => mb_substr($eventName, 0, 40),
                    'primary_text' => mb_substr(__('messages.boost_text_hybrid', ['name' => $eventName, 'venue' => $venueName]), 0, 125),
                    'description' => mb_substr($city ?: $venueName, 0, 30),
                ];

            default: // in_person
                $location = $city ? "{$venueName}, {$city}" : $venueName;

                return [
                    'headline' => mb_substr(__('messages.boost_headline_in_person', ['name' => $eventName, 'location' => $location]), 0, 40),
                    'primary_text' => mb_substr(__('messages.boost_text_in_person', ['name' => $eventName, 'venue' => $venueName]), 0, 125),
                    'description' => mb_substr($location ?: __('messages.boost_desc_live_event'), 0, 30),
                ];
        }
    }

    protected function suggestBudget(Event $event, string $eventType): float
    {
        $isTicketed = $event->tickets_enabled && $event->tickets->isNotEmpty();
        $ticketPrice = $isTicketed ? $event->tickets->min('price') : 0;

        if ($eventType === 'online') {
            $base = $isTicketed ? min(35, $ticketPrice * 1.5) : 15;

            return max(config('services.meta.min_budget'), min($base, 300));
        }

        $base = $isTicketed ? min(50, $ticketPrice * 2) : 25;

        return max(config('services.meta.min_budget'), min($base, 500));
    }

    protected function calculateDuration(Event $event): array
    {
        $now = now();
        $start = $now->copy();

        if ($event->starts_at) {
            $eventEndDate = $event->is_multi_day
                ? $event->getEndDateTime(null, true)
                : \Carbon\Carbon::parse($event->starts_at);
            $daysUntilEnd = $now->diffInDays($eventEndDate, false);

            if ($daysUntilEnd <= 0) {
                // Event fully ended
                $end = $now->copy()->addDays(3);
            } else {
                $end = $eventEndDate->copy();
            }

            $days = (int) max(3, min(14, $start->diffInDays($end)));
            $end = $start->copy()->addDays($days);
        } else {
            $days = 7;
            $end = $start->copy()->addDays($days);
        }

        return [
            'days' => $days,
            'start' => $start,
            'end' => $end,
        ];
    }

    protected function suggestCta(Event $event): string
    {
        $isTicketed = $event->tickets_enabled && $event->tickets->isNotEmpty();
        $isOnline = ! empty($event->event_url) && ! $event->venue;

        if ($isTicketed) {
            return $isOnline ? 'SIGN_UP' : 'GET_TICKETS';
        }

        return 'LEARN_MORE';
    }

    protected function getWarnings(Event $event, string $eventType, array $duration): array
    {
        $warnings = [];

        if (! $event->venue && ! $event->event_url) {
            $warnings[] = __('messages.boost_warning_no_location');
        }

        if (! $event->getImageUrl()) {
            $warnings[] = __('messages.boost_warning_no_image');
        }

        if (! $event->description) {
            $warnings[] = __('messages.boost_warning_no_description');
        }

        if ($event->starts_at) {
            $hoursUntil = now()->diffInHours(\Carbon\Carbon::parse($event->starts_at), false);
            if ($hoursUntil > 0 && $hoursUntil < 24 && ! $event->is_multi_day) {
                $warnings[] = __('messages.boost_warning_too_soon');
            } elseif ($hoursUntil > 90 * 24) {
                $warnings[] = __('messages.boost_warning_too_far');
            }
        }

        if ($eventType === 'online' && ! $event->tickets_enabled) {
            $warnings[] = __('messages.boost_warning_no_tickets_online');
        }

        return $warnings;
    }

    protected function inferInterests(Event $event): array
    {
        $categoryMap = [
            1 => [['id' => '6003139266461', 'name' => 'Music']],
            2 => [['id' => '6003384593206', 'name' => 'Comedy']],
            3 => [['id' => '6003316788671', 'name' => 'Theater']],
            4 => [['id' => '6003397425735', 'name' => 'Dance']],
            5 => [['id' => '6003020834693', 'name' => 'Art']],
            6 => [['id' => '6003107902433', 'name' => 'Food and drink']],
            7 => [['id' => '6003013517882', 'name' => 'Nightlife']],
            8 => [['id' => '6003659420716', 'name' => 'Fitness and wellness']],
            9 => [['id' => '6003348604030', 'name' => 'Education']],
            10 => [['id' => '6003012621273', 'name' => 'Technology']],
        ];

        return $categoryMap[$event->category_id] ?? [];
    }

    /**
     * Search Meta interests (for advanced targeting)
     */
    public function searchInterests(string $query): array
    {
        try {
            $response = $this->apiGet('search', [
                'type' => 'adinterest',
                'q' => $query,
            ]);

            return $response['data'] ?? [];
        } catch (\Exception $e) {
            Log::error('Meta Ads: Interest search failed', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Estimate reach for given targeting
     */
    public function estimateReach(array $targeting): ?array
    {
        try {
            $response = $this->apiGet("act_{$this->adAccountId}/reachestimate", [
                'targeting_spec' => json_encode($targeting),
            ]);

            return $response['data'] ?? null;
        } catch (\Exception $e) {
            Log::error('Meta Ads: Reach estimation failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Report one paid sale leg as a Purchase conversion.
     *
     * The single implementation, because a sale reaches `paid` two ways: SaleSettlementService::settle(),
     * which every payment method settles through (Stripe, PayPal, Payfast, Invoice Ninja, payment
     * links, free checkouts), and InstallmentService::settle() when the first installment lands.
     * The installment path used to have no conversion call at all, so an event running a boost
     * campaign silently lost attribution for every payment-plan purchase.
     *
     * Best effort by construction: the money is already collected by the time this runs, so a Meta
     * outage must never unwind it. Everything is inside the try, and a sale on an event with no
     * active campaign is a cheap no-op.
     *
     * Only for a buyer who granted the marketing cookie category at checkout (sales.ad_consent,
     * stamped by the CheckOut Action). The event carries a hash of their email address to Meta for
     * advertising measurement, so without that consent nothing is sent at all: an event stripped
     * of user_data would still tell Meta that someone bought a ticket to this event.
     *
     * @param  float  $amount  The LEG total, not the order total - conversions are attributed per
     *                         event, the same way AnalyticsEventsDaily::incrementSale() is.
     */
    public function sendSaleConversion(\App\Models\Sale $sale, float $amount): void
    {
        try {
            if (! $sale->ad_consent) {
                return;
            }

            $event = $sale->event;

            if (! $event || ! $event->activeBoostCampaign) {
                return;
            }

            $this->sendConversionEvent('Purchase', [
                // Stable per sale row, so Meta deduplicates a replayed webhook against the
                // browser-side Pixel event rather than counting the purchase twice.
                'event_id' => 'es_sale_'.$sale->id,
                'user_data' => [
                    'em' => [hash('sha256', strtolower(trim((string) $sale->email)))],
                ],
                'custom_data' => [
                    'value' => $amount,
                    'currency' => $event->ticket_currency_code ?? config('services.meta.default_currency', 'USD'),
                    'content_name' => $event->name,
                ],
            ]);
        } catch (\Exception $e) {
            Log::warning('Failed to send Meta conversion event', [
                'sale_id' => $sale->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Send a Conversions API event to Meta
     */
    public function sendConversionEvent(string $eventName, array $eventData, ?string $pixelId = null): bool
    {
        $pixelId = $pixelId ?? config('services.meta.pixel_id');
        if (! $pixelId || ! $this->accessToken) {
            return false;
        }

        try {
            $response = Http::timeout(30)->withToken($this->accessToken)
                ->post("{$this->baseUrl}/{$pixelId}/events", [
                    'data' => [
                        [
                            'event_name' => $eventName,
                            'event_time' => time(),
                            'action_source' => 'website',
                            'event_id' => $eventData['event_id'] ?? uniqid('es_'),
                            'user_data' => $eventData['user_data'] ?? [],
                            'custom_data' => $eventData['custom_data'] ?? [],
                        ],
                    ],
                ]);

            return $response->successful();
        } catch (\Exception $e) {
            Log::error('Meta CAPI: Failed to send event', [
                'event_name' => $eventName,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    protected function getOptimizationGoal(string $objective): string
    {
        return match ($objective) {
            'OUTCOME_TRAFFIC' => 'LINK_CLICKS',
            'OUTCOME_ENGAGEMENT' => 'POST_ENGAGEMENT',
            default => 'REACH',
        };
    }

    protected function getDefaultTargeting(): array
    {
        return [
            'age_min' => 18,
            'age_max' => 65,
            'geo_locations' => [
                'countries' => ['US'],
            ],
        ];
    }

    /**
     * API GET request
     */
    protected function apiGet(string $endpoint, array $params = []): array
    {
        $response = Http::withToken($this->accessToken)->timeout(30)->get("{$this->baseUrl}/{$endpoint}", $params);

        return $this->decode($response);
    }

    /**
     * API POST request
     */
    protected function apiPost(string $endpoint, array $data = []): array
    {
        $response = Http::withToken($this->accessToken)->timeout(30)->post("{$this->baseUrl}/{$endpoint}", $data);

        return $this->decode($response);
    }

    /**
     * API DELETE request
     */
    protected function apiDelete(string $endpoint): array
    {
        $response = Http::withToken($this->accessToken)->timeout(30)->delete("{$this->baseUrl}/{$endpoint}");

        return $this->decode($response);
    }

    /**
     * A failure throws MetaApiException, which extends \Exception, so every existing catch
     * still catches it; the partner paths read its code to tell withdrawn access from a hiccup.
     */
    protected function decode(\Illuminate\Http\Client\Response $response): array
    {
        if (! $response->successful()) {
            $error = $response->json('error.message', 'Unknown error');

            throw new \App\Exceptions\MetaApiException(
                "Meta API error: {$error}",
                $response->json('error.code') !== null ? (int) $response->json('error.code') : null,
                $response->json('error.error_subcode') !== null ? (int) $response->json('error.error_subcode') : null,
                $response->status(),
                $response->json('error.error_user_msg'),
            );
        }

        return $response->json() ?? [];
    }

    // ---------------------------------------------------------------------------------------
    // Boost partners. These throw MetaApiException rather than answering false or null: a
    // partner's campaign is in someone else's ad account, and "we could not reach it" must
    // never read as "it is paused" or "it spent nothing".
    // ---------------------------------------------------------------------------------------

    /**
     * Create the campaign, ad set and ad for a partner boost from its approved version. The
     * Meta campaign id is handed to $onCampaignCreated straight after the first call, so a
     * retried job after a killed worker resumes from it instead of creating a second live
     * campaign in the partner's account.
     */
    public function createPartnerCampaign(BoostCampaign $campaign, \App\Models\BoostAdVersion $version, ?callable $onCampaignCreated = null): array
    {
        $metaCampaignId = $campaign->meta_campaign_id;

        if (! $metaCampaignId) {
            $response = $this->apiPost("act_{$this->adAccountId}/campaigns", [
                'name' => $campaign->name,
                'objective' => $campaign->objective,
                'status' => 'PAUSED',
                'special_ad_categories' => [],
            ]);
            $metaCampaignId = $response['id'];
            if ($onCampaignCreated) {
                $onCampaignCreated($metaCampaignId);
            }
        }

        $metaAdSetId = $campaign->meta_adset_id;
        if (! $metaAdSetId) {
            $targeting = $version->targeting ?? $campaign->targeting ?? $this->getDefaultTargeting();
            if ($campaign->placements) {
                $targeting['publisher_platforms'] = $campaign->placements;
            }

            $adSetData = [
                'name' => $campaign->name.' - Ad Set',
                'campaign_id' => $metaCampaignId,
                'billing_event' => 'IMPRESSIONS',
                'optimization_goal' => $this->getOptimizationGoal($campaign->objective),
                'targeting' => json_encode($targeting),
                'lifetime_budget' => static::minorUnits((float) $version->budget, $campaign->currency_code),
                'status' => 'PAUSED',
            ];
            if ($campaign->scheduled_start) {
                $adSetData['start_time'] = $campaign->scheduled_start->toIso8601String();
            }
            if ($version->end_date ?? $campaign->scheduled_end) {
                $adSetData['end_time'] = ($version->end_date ?? $campaign->scheduled_end)->toIso8601String();
            }

            $metaAdSetId = $this->apiPost("act_{$this->adAccountId}/adsets", $adSetData)['id'];
            $campaign->forceFill(['meta_adset_id' => $metaAdSetId])->save();
        }

        $ad = $campaign->ads()->first();
        if ($ad && ! $ad->meta_ad_id) {
            $this->createAd($ad, $metaAdSetId);
        }

        $this->apiPost($metaCampaignId, ['status' => 'ACTIVE']);
        $this->apiPost($metaAdSetId, ['status' => 'ACTIVE']);

        return ['meta_campaign_id' => $metaCampaignId, 'meta_adset_id' => $metaAdSetId];
    }

    /**
     * Swap a running ad to a newly approved creative. Meta cannot edit a creative in place: a
     * new one is created and the ad is pointed at it, and Meta reviews the ad again.
     */
    public function updateCreative(BoostAd $ad): void
    {
        $imageHash = $ad->image_hash;
        if (! $imageHash && $ad->image_url) {
            $imageHash = $this->uploadImage($ad->image_url);
            if (! $imageHash) {
                throw new \App\Exceptions\MetaApiException('Failed to upload ad image');
            }
        }

        $creativeId = $this->apiPost("act_{$this->adAccountId}/adcreatives", [
            'name' => $ad->headline.' - Creative',
            'object_story_spec' => json_encode([
                'page_id' => $this->pageId,
                'link_data' => [
                    'message' => $ad->primary_text,
                    'link' => $ad->destination_url,
                    'name' => $ad->headline,
                    'description' => $ad->description,
                    'call_to_action' => ['type' => $ad->call_to_action],
                    'image_hash' => $imageHash,
                ],
            ]),
        ])['id'];

        $this->apiPost($ad->meta_ad_id, ['creative' => json_encode(['creative_id' => $creativeId])]);

        $ad->update(['image_hash' => $imageHash, 'meta_creative_id' => $creativeId]);
    }

    /**
     * Change a running ad set's lifetime budget, end time or audience.
     */
    public function updateAdSet(string $adSetId, ?float $lifetimeBudget = null, ?\Carbon\CarbonInterface $endTime = null, ?array $targeting = null, ?string $currency = null): void
    {
        $data = [];
        if ($lifetimeBudget !== null) {
            $data['lifetime_budget'] = static::minorUnits($lifetimeBudget, $currency);
        }
        if ($endTime !== null) {
            $data['end_time'] = $endTime->toIso8601String();
        }
        if ($targeting !== null) {
            $data['targeting'] = json_encode($targeting);
        }

        if ($data) {
            $this->apiPost($adSetId, $data);
        }
    }

    /**
     * A budget in the units Meta's API counts in for that currency: hundredths for most, whole
     * units for those Meta lists with an offset of 1 (its own currency table, not Stripe's).
     * A partner's ad account can be in any of them; the platform's own was always USD.
     */
    public static function minorUnits(float $amount, ?string $currency): int
    {
        $wholeUnits = ['CLP', 'COP', 'CRC', 'HUF', 'ISK', 'IDR', 'JPY', 'KRW', 'PYG', 'TWD', 'VND'];

        return in_array(strtoupper((string) $currency), $wholeUnits, true)
            ? (int) round($amount)
            : (int) round($amount * 100);
    }

    public function setStatus(string $objectId, string $status): void
    {
        $this->apiPost($objectId, ['status' => $status]);
    }

    /**
     * The ad's effective_status and Meta's review feedback, throwing on failure.
     */
    public function adState(string $metaAdId): array
    {
        $response = $this->apiGet($metaAdId, ['fields' => 'status,effective_status,ad_review_feedback']);

        return [
            'status' => $response['effective_status'] ?? $response['status'] ?? null,
            'rejection_reason' => $response['ad_review_feedback']['global']['review_feedback']
                ?? (is_array($response['ad_review_feedback']['global'] ?? null) ? implode(' ', $response['ad_review_feedback']['global']) : null),
        ];
    }

    /**
     * Lifetime totals for a campaign, throwing on failure.
     */
    public function campaignTotals(BoostCampaign $campaign): ?array
    {
        $response = $this->apiGet("{$campaign->meta_campaign_id}/insights", [
            'fields' => 'impressions,reach,clicks,ctr,cpc,cpm,spend,actions',
            'date_preset' => 'maximum',
        ]);

        return $response['data'][0] ?? null;
    }

    /**
     * Spend per day, in the ad account's timezone (Meta's insights are always reported in it).
     *
     * @return array<string, float> Y-m-d => spend
     */
    public function dailySpend(BoostCampaign $campaign, \Carbon\CarbonInterface $since, \Carbon\CarbonInterface $until): array
    {
        $days = [];
        $params = [
            'fields' => 'spend',
            'time_increment' => 1,
            'time_range' => json_encode(['since' => $since->format('Y-m-d'), 'until' => $until->format('Y-m-d')]),
            'limit' => 100,
        ];

        $endpoint = "{$campaign->meta_campaign_id}/insights";
        for ($page = 0; $page < 20 && $endpoint; $page++) {
            $response = $this->apiGet($endpoint, $params);
            foreach ($response['data'] ?? [] as $row) {
                if (! empty($row['date_start'])) {
                    $days[$row['date_start']] = round((float) ($row['spend'] ?? 0), 2);
                }
            }
            $after = $response['paging']['cursors']['after'] ?? null;
            if (! $after || empty($response['paging']['next'])) {
                break;
            }
            $params['after'] = $after;
        }

        return $days;
    }

    /**
     * Read the partner's ad account: name, currency, timezone, status and owning Business.
     */
    public function adAccountDetails(): array
    {
        return $this->apiGet("act_{$this->adAccountId}", [
            'fields' => 'name,currency,timezone_name,account_status,disable_reason,business{name},spend_cap,amount_spent',
        ]);
    }

    public function pageDetails(): array
    {
        return $this->apiGet($this->pageId, ['fields' => 'name']);
    }

    /**
     * For a partner share: give our system user the tasks it needs on the assets the partner
     * shared with our Business. Meta answers an error when the share has not been made.
     */
    public function assignSharedAssets(string $businessId, string $systemUserId): void
    {
        $this->apiPost("act_{$this->adAccountId}/assigned_users", [
            'user' => $systemUserId,
            'tasks' => json_encode(['MANAGE', 'ADVERTISE', 'ANALYZE']),
            'business' => $businessId,
        ]);

        $this->apiPost("{$this->pageId}/assigned_users", [
            'user' => $systemUserId,
            'tasks' => json_encode(['ADVERTISE', 'ANALYZE']),
            'business' => $businessId,
        ]);
    }

    /**
     * Whether our Business holds the shared ad account and Page with the tasks a boost needs.
     *
     * @return array{ad_account: ?array, page: ?array}
     */
    public function sharedAssetTasks(string $businessId): array
    {
        $accounts = $this->apiGet("{$businessId}/client_ad_accounts", ['fields' => 'id,name,permitted_tasks', 'limit' => 200]);
        $pages = $this->apiGet("{$businessId}/client_pages", ['fields' => 'id,name,permitted_tasks', 'limit' => 200]);

        $account = collect($accounts['data'] ?? [])->first(fn ($a) => self::bareAccountId((string) ($a['id'] ?? '')) === $this->adAccountId);
        $page = collect($pages['data'] ?? [])->first(fn ($p) => (string) ($p['id'] ?? '') === $this->pageId);

        return ['ad_account' => $account, 'page' => $page];
    }

    /**
     * After Facebook Login for Business: the Pages and ad accounts the person can choose from.
     */
    public function listOwnAssets(): array
    {
        $pages = $this->apiGet('me/accounts', ['fields' => 'id,name,tasks', 'limit' => 200]);
        $accounts = $this->apiGet('me/adaccounts', ['fields' => 'id,name,currency,timezone_name,account_status', 'limit' => 200]);

        return [
            'pages' => $pages['data'] ?? [],
            'ad_accounts' => $accounts['data'] ?? [],
        ];
    }
}
