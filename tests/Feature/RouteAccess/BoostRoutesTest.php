<?php

namespace Tests\Feature\RouteAccess;

use App\Models\BoostCampaign;
use App\Models\Setting;
use Tests\Support\RouteAccess\World;

/** Buying advertising for an event, and who sees, stops and pays for it. */
class BoostRoutesTest extends RouteAccessTestCase
{
    protected function settings(): void
    {
        config([
            'services.meta.access_token' => '', 'services.stripe_platform.secret' => 'sk_test_walk', 'services.stripe_platform.key' => 'pk_test_walk',
            // On-network promotions are for an operator's own hosted install, not for eventschedule.com.
            'app.is_nexus' => false, 'ads.enabled' => true,
        ]);
        Setting::set('ads_native_enabled', '1');
    }

    protected function furnish(World $world): void
    {
        // A night that is over: the page also lists the coming ones, to boost.
        $world->boosted = $this->createEvent($world->role, ['name' => $world->secret('boosted'), 'creator_role_id' => $world->role->id, 'user_id' => $world->removed->id, 'starts_at' => now()->subDays(3)->format('Y-m-d H:i:s')]);
        $world->boost = BoostCampaign::create([
            'event_id' => $world->boosted->id, 'role_id' => $world->role->id, 'user_id' => $world->owner->id, 'channel' => 'meta', 'name' => $world->secret('boost'),
            'status' => 'active', 'billing_status' => 'charged', 'user_budget' => 100, 'total_charged' => 100, 'meta_campaign_id' => 'meta-'.$world->name, 'currency_code' => 'USD',
        ]);
    }

    public static function asks(): array
    {
        // Somebody else's event under a schedule of one's own.
        $event = fn (array $more = [], array $with = []) => fn (World $at, World $its) => ['with' => ['event_id' => $its->hash('event'), 'role_id' => $at->hash('role')] + $with] + $more;
        $boost = fn (array $more = []) => fn (World $at, World $its) => ['to' => ['hash' => $its->hash('boost')]] + $more;
        $names = fn (World $at, World $its) => ['with' => ['event_id' => $its->hash('event'), 'role_id' => $at->hash('role')], 'gives' => ucfirst($its->name).' night'];
        // A schedule boosts one event at a time to begin with.
        $free = ['first' => fn () => BoostCampaign::query()->update(['status' => 'completed'])];
        $bought = ['budget' => 10, 'budget_type' => 'lifetime', 'headline' => 'Come'];

        return [
            'GET /boost' => fn (World $at, World $its) => ['mine' => true, 'gives' => $its->secret('boosted'), 'may' => ['owner'], 'not' => ['guest', 'stranger', 'follower', 'viewer', 'removed', 'admin', 'rival']],
            'GET /boost/create' => fn (World $at, World $its) => $names($at, $its) + $free,
            'POST /boost' => $event($free, $bought),
            'POST /boost/payment-intent' => $event(['gives' => 'client_secret'], ['budget' => 10]),
            'POST /boost/generate-content' => $event(['gives' => 'primary_text']),
            'POST /boost/translate-defaults' => $event(['gives' => 'primary_text']),
            'GET /boost/search-interests' => fn () => ['with' => ['q' => 'music'], 'gives' => 'Live events'],
            'GET /boost/estimate-reach' => fn () => ['with' => ['targeting' => '{}'], 'gives' => 'estimate_ready'],
            'GET /boost/{hash}' => fn (World $at, World $its) => ['to' => ['hash' => $its->hash('boost')], 'gives' => $its->secret('boosted')],
            'POST /boost/{hash}/toggle-pause' => $boost(),
            'POST /boost/{hash}/cancel' => $boost(),

            'GET /promotions/create' => fn (World $at, World $its) => $names($at, $its) + ['on' => 'hosted'],
            'POST /promotions/payment-intent' => $event(['gives' => 'client_secret', 'on' => 'hosted'], ['budget' => 10]),
            'POST /promotions' => $event(['on' => 'hosted'], ['budget' => 10, 'pricing_model' => 'cpm']),
        ];
    }
}
