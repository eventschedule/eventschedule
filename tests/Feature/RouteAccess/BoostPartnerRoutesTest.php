<?php

namespace Tests\Feature\RouteAccess;

use App\Models\BoostPartner;
use App\Models\BoostStatement;
use App\Services\Promotions\BoostPartnerService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\RouteAccess\World;

/**
 * Boost partners: the owner's account advertises for all of its schedules, so the owner here is the
 * partner, and the schedule's admin is the business that asks for a boost.
 */
class BoostPartnerRoutesTest extends RouteAccessTestCase
{
    protected function settings(): void
    {
        config([
            'services.meta.access_token' => '', 'services.meta.partners_enabled' => true, 'services.meta.business_id' => '4455667788', 'services.meta.system_user_id' => '5566778899',
            'services.meta.login_config_id' => 'cfg_1', 'services.meta.app_id' => '1234', 'services.meta.app_secret' => 'app-secret', 'services.stripe_platform.secret' => 'sk_test_walk',
        ]);
    }

    protected function furnish(World $world): void
    {
        $number = $world->name === 'alder' ? '1' : '2';
        ($world->partner = new BoostPartner)->forceFill([
            'user_id' => $world->owner->id, 'enabled_at' => now(), 'connection_method' => BoostPartner::METHOD_LOGIN, 'meta_token' => 'token', 'meta_token_expires_at' => now()->addMonth(),
            'page_id' => str_repeat($number, 9), 'page_name' => $world->secret('page'), 'ad_account_id' => str_repeat($number, 10), 'ad_account_name' => 'Ads', 'ad_account_currency' => 'USD', 'ad_account_timezone' => 'UTC', 'confirmed_at' => now(),
            'stripe_customer_id' => 'cus_'.$world->name, 'stripe_payment_method_id' => 'pm_'.$world->name, 'pm_brand' => 'visa', 'pm_last_four' => '4242',
        ])->save();

        $send = function (string $what) use ($world) {
            $event = $this->createEvent($world->role, ['name' => $world->secret($what), 'creator_role_id' => $world->role->id, 'starts_at' => now()->addDays(10)->format('Y-m-d H:i:s')]);

            return app(BoostPartnerService::class)->submit($world->partner, $event, $world->role, $world->admin, ['image' => UploadedFile::fake()->image('ad.jpg', 1200, 1200), 'budget' => 50, 'headline' => 'Come', 'primary_text' => 'All', 'description' => 'Free', 'call_to_action' => 'LEARN_MORE', 'scheduled_end' => now()->addDays(7)->toDateTimeString()],
                ['scheduled_start' => now(), 'scheduled_end' => now()->addDays(7), 'targeting' => ['geo_locations' => ['countries' => ['US']], 'age_min' => 18, 'age_max' => 65], 'headline' => 'x', 'primary_text' => 'x', 'description' => 'x', 'call_to_action' => 'LEARN_MORE']);
        };
        $world->asked = $send('asked');
        $world->paid = $send('paid');
        app(BoostPartnerService::class)->confirmPayment($world->paid, ['reference' => 'R1', 'amount' => 50, 'currency' => 'USD', 'budget' => 50], $world->owner);
        $world->running = $send('running');
        $world->running->forceFill(['status' => 'active', 'launched_at' => now(), 'meta_campaign_id' => 'meta-'.$world->name])->save();

        $world->statement = (new BoostStatement)->forceFill(['boost_partner_id' => $world->partner->id, 'period' => '2026-10', 'currency' => 'USD', 'total_spend' => 100, 'total_fee' => 17.53, 'status' => 'pending', 'stripe_payment_intent_id' => 'pi_1']);
        $world->statement->save();
    }

    public static function asks(): array
    {
        $here = ['on' => 'hosted'];
        // The partner's own pages: somebody who is no partner is told there is no such page.
        $partner = ['may' => ['owner'], 'not' => ['guest', 'stranger', 'follower', 'viewer', 'removed', 'admin', 'rival']] + $here;
        $graph = ['http' => [
            '*oauth/access_token*' => Http::response(['access_token' => 'fresh', 'expires_in' => 5184000]),
            '*me/accounts*' => Http::response(['data' => [['id' => '31', 'name' => 'Page']]]),
            '*me/adaccounts*' => Http::response(['data' => [['id' => 'act_32', 'name' => 'Ads', 'currency' => 'USD']]]),
            '*/me?*' => Http::response(['id' => '99']),
            '*' => Http::response(['account_status' => 1, 'currency' => 'USD', 'name' => 'Ads']),
        ]];
        $over = ['first' => fn () => DB::table('boost_campaigns')->update(['status' => 'completed'])];
        $own = fn (string $secret, array $more = []) => fn (World $at, World $its) => $here + ['mine' => true, 'gives' => $its->secret($secret)] + $more + $partner;
        $setting = fn (array $more = []) => fn () => ['mine' => true] + $more + $partner;
        $boost = fn (string $what, string $key = 'hash', array $more = []) => fn (World $at, World $its) => ['to' => [$key => $its->hash($what)]] + $more + $partner;
        // The business and the partner both.
        $both = fn (string $what, array $more = []) => fn (World $at, World $its) => ['to' => ['hash' => $its->hash($what)]] + $more + $here;
        $yes = ['with' => ['version' => 1]];
        $no = ['with' => ['note' => 'Not this one']];
        $money = ['with' => ['reference' => 'R2', 'amount' => 50]];

        return [
            'GET /boost/requests' => $own('asked'),
            'GET /boost/campaigns' => $own('running'),
            'GET /boost/campaigns/export' => $own('running'),
            'GET /boost/statements' => fn () => ['mine' => true, 'gives' => 'boost/statements/2026-10'] + $partner,
            'GET /boost/statements/{period}' => fn () => ['to' => ['period' => '2026-10'], 'mine' => true, 'gives' => '17.53'] + $partner,
            'POST /boost/statements/{period}/pay' => fn () => ['to' => ['period' => '2026-10'], 'mine' => true] + $partner,
            'GET /boost/statements/{period}/return' => fn () => ['to' => ['period' => '2026-10'], 'mine' => true] + $partner,

            'POST /boost/{hash}/approve' => $boost('asked', more: $yes),
            'POST /boost/{hash}/decline' => $boost('asked', more: $no),
            'POST /boost/{hash}/payment' => $boost('asked', more: $money),
            'POST /boost/{hash}/payment/withdraw' => $boost('paid'),
            'POST /boost/{hash}/stop' => $both('running'),
            'GET /boost/{hash}/edit' => $both('asked', ['gives' => 'Come']),
            'POST /boost/{hash}/edit' => $both('asked', ['with' => ['headline' => 'Come along']]),

            'POST /settings/boost-partner/share' => $setting($over + $graph + ['with' => ['page_id' => '333333333', 'ad_account_id' => '3333333333']]),
            'POST /settings/boost-partner/check' => $setting($graph),
            'POST /settings/boost-partner/disconnect' => $setting(),
            'GET /settings/boost-partner/login' => fn () => ['gives' => 'dialog/oauth', 'mine' => true] + $partner,
            'GET /settings/boost-partner/callback' => $setting($over + $graph + ['with' => ['state' => 'st8', 'code' => 'c0de'], 'session' => ['boost_partner_oauth_state' => 'st8']]),
            'POST /settings/boost-partner/select' => $setting($over + $graph + ['with' => ['page_id' => '31', 'ad_account_id' => '32'], 'session' => ['boost_partner_assets' => ['pages' => [['id' => '31']], 'ad_accounts' => [['id' => '32']]]]]),
            'POST /settings/boost-partner/instructions' => $setting(['with' => ['payment_instructions' => 'By transfer']]),
            'POST /settings/boost-partner/card/intent' => $setting(),
            'POST /settings/boost-partner/card' => fn (World $at, World $its) => ['mine' => true, 'with' => ['setup_intent' => 'seti_1'], 'stripe' => ['setup_intent' => ['customer' => 'cus_'.$its->name, 'payment_method' => 'pm_2'], 'payment_method' => ['card' => ['brand' => 'visa', 'last4' => '1111']]]] + $partner,

            'GET /api/boosts' => $own('asked'),
            'GET /api/boosts/{id}' => fn (World $at, World $its) => ['to' => ['id' => $its->hash('asked')], 'gives' => $its->secret('asked')] + $partner,
            'POST /api/boosts/{id}/approve' => $boost('asked', 'id', $yes),
            'POST /api/boosts/{id}/decline' => $boost('asked', 'id', $no),
            'POST /api/boosts/{id}/confirm-payment' => $boost('asked', 'id', $money),
            'DELETE /api/boosts/{id}/confirm-payment' => $boost('paid', 'id'),
            'POST /api/boosts/{id}/stop' => $boost('running', 'id'),
            'GET /api/boost-statements' => fn () => ['mine' => true, 'gives' => '2026-10'] + $partner,
            'GET /api/boost-statements/{period}' => fn () => ['to' => ['period' => '2026-10'], 'mine' => true, 'gives' => '17.53'] + $partner,
        ];
    }
}
