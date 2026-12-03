<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Characterization\Concerns\AdminReportGolden;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The platform admin's boost page (/admin/boost), held before its reads move to a page view-model
 * (lane 14h): the campaign counts, the markup net of refunds and its currency, the Meta spend, the
 * averages and the rejection rate over the window, the alerts (stuck, failed, disapproved), the
 * status counts, the spend and markup series (daily, weekly, monthly), the top boosters, credit
 * and limits, the campaigns pager and its status filter, the billing records and the promotions
 * waiting for review. A golden master: see AdminReportGolden.
 *
 * Four changes it cannot see, because they change nothing: the click rate's `impressions > 0`
 * (MySQL answers NULL to a division by zero and AVG() skips it), the markup series' days merged
 * into the chart's (both series read the same charges, so they have the same days), sorting those
 * days (both arrive ordered and unique() keeps the first), and the label's fallback to the bare
 * period (Carbon parses every daily and monthly period, and a weekly one is labelled before it).
 */
class AdminBoostPageCharacterizationTest extends TestCase
{
    use AdminReportGolden;
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['app.hosted' => true, 'app.is_nexus' => false, 'services.meta.default_currency' => 'USD']);
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));
        $this->goldenVolatile[] = 'referral_code';
        $this->goldenKeyTables['campaign_id'] = 'boost_campaigns';
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_boost_page_shows_what_it_did(): void
    {
        $admin = $this->goldenAdmin();
        $owner = $this->createOwner();
        DB::table('users')->where('id', $owner->id)->update(['name' => 'Olive Owner', 'email' => 'olive.owner@gmail.com']);
        $owner = $owner->fresh();

        $role = fn (string $subdomain, array $attrs = []): Role => $this->createRole($owner, 'venue', ['subdomain' => $subdomain, 'name' => ucfirst($subdomain)] + $attrs);
        $shop = $role('shop', ['boost_credit' => 25, 'boost_max_budget' => 300]);
        $club = $role('club', ['boost_credit' => 80]);
        $hall = $role('hall', ['boost_max_budget' => 900]);
        $show = $this->createEvent($shop, ['name' => 'Show', 'slug' => 'show']);
        $gig = $this->createEvent($club, ['name' => 'Gig', 'slug' => 'gig']);

        $partner = DB::table('boost_partners')->insertGetId(['user_id' => $owner->id, 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00']);
        $campaign = function (string $name, array $attrs) use ($show, $shop, $owner): int {
            return DB::table('boost_campaigns')->insertGetId($attrs + ['name' => $name, 'event_id' => $show->id, 'role_id' => $shop->id, 'user_id' => $owner->id,
                'user_budget' => 50, 'currency_code' => 'USD', 'created_at' => '2026-11-20 10:00:00', 'updated_at' => '2026-11-20 10:00:00']);
        };
        $active = $campaign('active', ['status' => 'active', 'impressions' => 1000, 'clicks' => 50, 'actual_spend' => 20]);
        $campaign('paused', ['status' => 'paused', 'impressions' => 400, 'clicks' => 0, 'actual_spend' => 8, 'created_at' => '2026-11-28 10:00:00']);
        $campaign('completed', ['status' => 'completed', 'impressions' => 0, 'clicks' => 0, 'actual_spend' => 0, 'user_budget' => 120, 'created_at' => '2026-11-29 10:00:00']);
        $campaign('completed-old', ['status' => 'completed', 'impressions' => 5000, 'clicks' => 500, 'actual_spend' => 300, 'created_at' => '2026-08-01 10:00:00']);
        $campaign('rejected', ['status' => 'rejected', 'created_at' => '2026-11-21 10:00:00']);
        $campaign('rejected-old', ['status' => 'rejected', 'created_at' => '2026-07-21 10:00:00']);
        $campaign('failed-new', ['status' => 'failed', 'created_at' => '2026-11-25 10:00:00']);
        $campaign('failed-newer', ['status' => 'failed', 'created_at' => '2026-11-26 09:00:00']);
        $campaign('failed-old', ['status' => 'failed', 'created_at' => '2026-10-01 10:00:00']);
        $campaign('stuck', ['status' => 'pending_payment', 'created_at' => '2026-12-02 14:00:00']);
        $campaign('not-stuck', ['status' => 'pending_payment', 'created_at' => '2026-12-02 14:45:00']);
        $campaign('network', ['status' => 'active', 'channel' => 'network', 'actual_spend' => 500, 'moderation_status' => 'pending', 'role_id' => $club->id, 'event_id' => $gig->id, 'created_at' => '2026-11-26 10:00:00']);
        $campaign('network-decided', ['status' => 'active', 'channel' => 'network', 'moderation_status' => 'approved', 'created_at' => '2026-11-26 11:00:00']);
        $campaign('partner', ['status' => 'active', 'actual_spend' => 700, 'boost_partner_id' => $partner, 'created_at' => '2026-11-27 10:00:00']);
        $campaign('club-big', ['status' => 'draft', 'user_budget' => 4000, 'role_id' => $club->id, 'event_id' => $gig->id, 'impressions' => 10, 'clicks' => 1, 'actual_spend' => 1, 'created_at' => '2026-11-27 11:00:00']);
        $campaign('hall-one', ['status' => 'draft', 'user_budget' => 10, 'role_id' => $hall->id, 'currency_code' => 'EUR', 'created_at' => '2026-11-27 12:00:00']);
        $disapproved = $campaign('disapproved', ['status' => 'active', 'created_at' => '2026-11-24 10:00:00']);
        $disapprovedOld = $campaign('disapproved-old', ['status' => 'active', 'created_at' => '2026-09-24 10:00:00']);
        foreach ([[$disapproved, 'DISAPPROVED'], [$disapprovedOld, 'DISAPPROVED'], [$active, 'ACTIVE']] as [$id, $metaStatus]) {
            DB::table('boost_ads')->insert(['boost_campaign_id' => $id, 'destination_url' => 'https://example.org', 'status' => 'active', 'meta_status' => $metaStatus, 'created_at' => '2026-11-24 10:00:00', 'updated_at' => '2026-11-24 10:00:00']);
        }
        for ($i = 1; $i <= 21; $i++) {
            $campaign(sprintf('filler-%02d', $i), ['status' => 'draft', 'user_budget' => 1, 'created_at' => Carbon::parse('2026-11-01 00:00:00')->addHours($i)->format('Y-m-d H:i:s')]);
        }

        $bill = fn (int $on, string $type, string $status, $amount, $spend, $markup, string $at) => DB::table('boost_billing_records')->insert(['boost_campaign_id' => $on, 'type' => $type,
            'amount' => $amount, 'meta_spend' => $spend, 'markup_amount' => $markup, 'status' => $status, 'created_at' => $at, 'updated_at' => '2026-12-02 14:00:00']);
        $bill($active, 'charge', 'completed', 60, 50, 10, '2026-11-21 10:00:00');
        $bill($active, 'charge', 'completed', 24, 20, 4, '2026-11-22 10:00:00');
        $bill($active, 'charge', 'completed', 12, 10, 2, '2026-10-15 10:00:00');
        $bill($active, 'charge', 'completed', 600, 500, 100, '2026-06-15 10:00:00');
        $bill($active, 'charge', 'pending', 99, 90, 9, '2026-11-23 10:00:00');
        $bill($active, 'refund', 'completed', 30, null, 1.5, '2026-11-24 10:00:00');
        $bill($active, 'refund', 'failed', 31, null, 7, '2026-11-24 11:00:00');
        $bill($active, 'refund', 'completed', 5, null, 0, '2026-08-24 11:00:00');
        // Most of all the markup ever kept was in euros, long ago (200 against 116 in dollars); the
        // window's is in dollars.
        $euros = $campaign('euro-old', ['status' => 'completed', 'currency_code' => 'EUR', 'created_at' => '2026-03-01 10:00:00']);
        $bill($euros, 'charge', 'completed', 900, 700, 200, '2026-03-01 10:00:00');

        // The promotions network on, so its review queue is read: one waiting, one already decided.
        config(['ads.enabled' => true]);
        Setting::set('ads_native_enabled', '1');

        $this->goldenLabel(['users', 'roles', 'events', 'boost_campaigns', 'boost_billing_records', 'boost_ads']);

        foreach (['', '?range=last_7_days', '?range=last_90_days', '?range=all', '?status=failed', '?page=2'] as $query) {
            $url = '/admin/boost'.$query;
            $this->goldenRecordResponse($url, $this->goldenGet($admin, $url), [], [], ['topBoosterRoles' => 'roles']);
        }
        $this->goldenRecordResponse('/admin/boost as a member', $this->goldenGet($owner, '/admin/boost'));

        // The promotions network off: no review queue.
        config(['ads.enabled' => false]);
        $this->goldenRecordResponse('/admin/boost promotions off', $this->goldenGet($admin, '/admin/boost'), [], [], ['topBoosterRoles' => 'roles']);

        $this->goldenAssert('admin_boost_page.json');
    }
}
