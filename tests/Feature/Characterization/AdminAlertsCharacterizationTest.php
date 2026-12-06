<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\EventFeed;
use App\Models\FederatedInstance;
use App\Models\LegalDocument;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Admin\AdminAlertService;
use App\Services\Calendars\CalendarExposureWatch;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Feature\Characterization\Concerns\AdminReportGolden;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * AdminAlertService::items() and badges(), held before items() is cut into steps (lane 14h): every
 * row's count, colour, link and place in the order, on the nexus, on a hosted install and on a plain
 * selfhost, over a fixture with something just inside and just outside each row's rule (a payment
 * stuck past its 30 minutes and one not, a failure inside the 30-day window and one before it, a
 * refund past its grace and one in flight, a paused feed among many failing, an add-on subscription
 * on a retired price, a partner who has confirmed and one who has not, a message the admin wrote,
 * a calendar that published a dial-in code and one that published nothing private),
 * and the scheduler and queue rows with the test switch off (a job long due, one queued long ago
 * but due only now, a stale heartbeat). The memo for the request is held too. A golden master: see
 * AdminReportGolden.
 *
 * A row whose destination route is registered only on a hosted install is given a stand-in route
 * of the same name, so its count shows on an install of any kind. The PHP row is left out of the
 * record: it reads the PHP the tests run on, and where that is a fixed release its test switch
 * makes no difference (AdminAlertsTest holds which releases count, and the row).
 */
class AdminAlertsCharacterizationTest extends TestCase
{
    use AdminReportGolden;
    use CreatesScheduleData;
    use RefreshDatabase;

    private const STAND_INS = ['admin.domains', 'admin.support', 'admin.private_calendars', 'admin.copies', 'admin.blocked', 'admin.mail_review',
        'blog.admin.index', 'admin.feeds', 'admin.legal', 'admin.app_update', 'admin.translations.suggestions', 'admin.translations', 'admin.federation',
        'admin.boost', 'admin.revenue', 'admin.queue'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));
        foreach (self::STAND_INS as $name) {
            if (! Route::has($name)) {
                Route::get('/__alert-stand-in/'.$name, fn () => '')->name($name);
            }
        }
        app('router')->getRoutes()->refreshNameLookups();
        config([
            'services.stripe_platform.price_monthly' => 'price_current_pro_monthly',
            'services.stripe_platform.price_yearly' => 'price_current_pro_yearly',
            'services.stripe_platform.enterprise_price_monthly' => 'price_current_ent_monthly',
            'services.stripe_platform.enterprise_price_yearly' => 'price_current_ent_yearly',
            'ads.enabled' => false, 'stay22.enabled' => false, 'services.meta.pixel_id' => null, 'app.cookie_consent_banner' => false,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        AdminAlertService::flush();
        parent::tearDown();
    }

    /** One install kind, its rows and badges as plain data. */
    private function record(string $case, array $config = []): void
    {
        config($config);
        AdminAlertService::flush();
        $this->recordNow($case);
    }

    private function recordNow(string $case): void
    {
        $rows = AdminAlertService::items();
        $items = $rows->reject(fn ($row) => $row['type'] === 'php_vulnerable')->values();

        // The badges count the rows items() memoized, so on an older PHP its row leaves them too.
        if ($items->count() < $rows->count()) {
            (new \ReflectionProperty(AdminAlertService::class, 'cache'))->setValue(null, $items);
        }

        $this->goldenRecord[$case] = ['items' => $items->all(), 'badges' => AdminAlertService::badges()];
    }

    private function campaign(string $name, array $attrs, Role $role, User $owner): int
    {
        $event = $this->createEvent($role, ['name' => $name, 'slug' => $name]);

        return DB::table('boost_campaigns')->insertGetId($attrs + ['name' => $name, 'event_id' => $event->id, 'role_id' => $role->id, 'user_id' => $owner->id,
            'user_budget' => 50, 'currency_code' => 'USD', 'created_at' => '2026-11-20 10:00:00', 'updated_at' => '2026-11-20 10:00:00']);
    }

    private function feed(Role $role, string $host, array $attrs = []): void
    {
        $url = 'https://'.$host.'/'.Str::random(8).'.ics';
        EventFeed::create($attrs + [
            'role_id' => $role->id, 'name' => $host, 'url' => $url, 'url_hash' => EventFeed::hashOf($url), 'host' => $host,
            'kind' => EventFeed::KIND_CALENDAR, 'source_timezone' => 'Europe/Vienna', 'baseline_done_at' => now(), 'failure_count' => 2,
            'last_checked_at' => now()->subHour(), 'last_success_at' => now()->subDays(2), 'next_check_at' => now()->addMinutes(40),
        ]);
    }

    private function job(string $createdAt, string $availableAt): void
    {
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{"displayName":"App\\\\Jobs\\\\Example"}', 'attempts' => 0,
            'reserved_at' => null, 'available_at' => Carbon::parse($availableAt)->timestamp, 'created_at' => Carbon::parse($createdAt)->timestamp]);
    }

    public function test_the_rows_and_badges_are_what_they_were(): void
    {
        $admin = User::factory()->create(['name' => 'Pat Platform', 'email' => 'pat.platform@gmail.com', 'is_admin' => true, 'email_verified_at' => now()]);
        $owner = $this->createOwner();

        // Before anything is sold: a selfhost install with open registration still owes its notice.
        $this->record('selfhost, registration open, nothing sold', ['app.is_nexus' => false, 'app.hosted' => false, 'app.allow_registration' => true]);
        config(['app.allow_registration' => false, 'app.is_nexus' => true]);

        $role = $this->createRole($owner, 'venue', ['subdomain' => 'shop', 'name' => 'Shop']);

        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'boom', 'failed_at' => now()]);
        // Queued two hours ago, due five minutes ago: not a stalled queue.
        $this->job('2026-12-02 13:00:00', '2026-12-02 14:55:00');

        // Many feeds failing at once, and one more failing that its team paused.
        foreach (range(1, 5) as $n) {
            $this->feed($role, "site{$n}.example");
        }
        $this->feed($role, 'paused.example', ['paused_at' => now()->subDay()]);

        // Subscriptions: one live on a retired price, an add-on on one, and one on a current price.
        $sub = fn (string $type, string $price) => DB::table('subscriptions')->insert(['role_id' => $role->id, 'type' => $type, 'stripe_id' => 'sub_'.Str::random(10),
            'stripe_status' => 'active', 'stripe_price' => $price, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $sub('default', 'price_retired_2024');
        $sub('addon', 'price_retired_addon');
        $sub('default', 'price_current_pro_monthly');

        // Custom domains.
        foreach (['failed' => 'failed.example', 'pending' => 'pending.example', 'active' => 'fine.example'] as $status => $domain) {
            $this->createRole($owner, 'venue', ['subdomain' => 'domain-'.$status])->forceFill(['custom_domain' => $domain, 'custom_domain_status' => $status])->saveQuietly();
        }
        $this->createRole($owner, 'venue', ['subdomain' => 'domain-failed-two'])->forceFill(['custom_domain' => 'failed3.example', 'custom_domain_status' => 'failed'])->saveQuietly();

        // Boosts: stuck and not yet, failed inside the window and before it, a billing mismatch, a
        // disapproval, a network promotion waiting, partner launches stuck and not yet.
        $this->campaign('stuck', ['status' => 'pending_payment', 'created_at' => '2026-12-02 14:00:00'], $role, $owner);
        $this->campaign('paying', ['status' => 'pending_payment', 'created_at' => '2026-12-02 14:50:00'], $role, $owner);
        $this->campaign('failed-new', ['status' => 'failed', 'created_at' => '2026-11-25 10:00:00'], $role, $owner);
        $this->campaign('failed-old', ['status' => 'failed', 'created_at' => '2026-10-01 10:00:00'], $role, $owner);
        $this->campaign('mismatch', ['status' => 'active', 'billing_status' => 'amount_mismatch'], $role, $owner);
        $disapproved = $this->campaign('disapproved', ['status' => 'active', 'created_at' => '2026-11-24 10:00:00'], $role, $owner);
        // Two whose app status says DISAPPROVED while Meta's does not: Meta's verdict is the one counted.
        $appStatus = [$this->campaign('app-status', ['status' => 'active', 'created_at' => '2026-11-24 11:00:00'], $role, $owner),
            $this->campaign('app-status-two', ['status' => 'active', 'created_at' => '2026-11-24 12:00:00'], $role, $owner)];
        DB::table('boost_ads')->insert([
            ['boost_campaign_id' => $disapproved, 'destination_url' => 'https://example.org', 'status' => 'active', 'meta_status' => 'DISAPPROVED', 'created_at' => now(), 'updated_at' => now()],
            ['boost_campaign_id' => $appStatus[0], 'destination_url' => 'https://example.org', 'status' => 'DISAPPROVED', 'meta_status' => 'ACTIVE', 'created_at' => now(), 'updated_at' => now()],
            ['boost_campaign_id' => $appStatus[1], 'destination_url' => 'https://example.org', 'status' => 'DISAPPROVED', 'meta_status' => 'ACTIVE', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->campaign('network-waiting', ['status' => 'active', 'channel' => 'network', 'moderation_status' => 'pending'], $role, $owner);
        $partnerUser = $this->createOwner();
        $partner = DB::table('boost_partners')->insertGetId(['user_id' => $partnerUser->id, 'enabled_at' => now(), 'connection_method' => 'partner_share',
            'ad_account_id' => 'act_1', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('boost_partners')->insert(['user_id' => $this->createOwner()->id, 'enabled_at' => now(), 'connection_method' => 'partner_share',
            'ad_account_id' => 'act_2', 'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->campaign('launch-stuck', ['status' => 'in_review', 'boost_partner_id' => $partner, 'updated_at' => '2026-12-02 14:00:00'], $role, $owner);
        $this->campaign('launch-new', ['status' => 'in_review', 'boost_partner_id' => $partner, 'updated_at' => '2026-12-02 14:50:00'], $role, $owner);
        foreach (['failed' => '2026-09', 'action_required' => '2026-10', 'pending' => '2026-11'] as $status => $period) {
            DB::table('boost_statements')->insert(['boost_partner_id' => $partner, 'period' => $period, 'currency' => 'USD', 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }

        // Sales: one whose amount did not match, two paid; refunds past their grace and in flight.
        $event = $this->createEvent($role, ['name' => 'Show', 'slug' => 'show']);
        $mismatch = $this->createSale($event, $role, ['status' => 'amount_mismatch']);
        $this->createSale($event, $role, ['status' => 'paid']);
        $this->createSale($event, $role, ['status' => 'paid']);
        foreach ([['pending', '2026-12-02 14:00:00'], ['awaiting_reconciliation', '2026-12-02 13:00:00'], ['pending', '2026-12-02 14:55:00'], ['succeeded', '2026-12-01 10:00:00']] as $i => [$status, $at]) {
            DB::table('sale_refunds')->insert(['sale_id' => $mismatch->id, 'amount' => 1, 'currency_code' => 'USD', 'gateway' => 'stripe', 'status' => $status,
                'idempotency_key' => 'k'.$i, 'user_id' => $admin->id, 'created_at' => $at, 'updated_at' => $at]);
        }

        // The network: a flagged approved instance, a flagged suspended one, two pending.
        $instance = fn (array $attrs) => FederatedInstance::create($attrs + ['instance_id' => (string) Str::uuid(), 'site_url' => 'https://'.Str::random(6).'.test',
            'name' => 'Operator', 'contact_email' => 'ops@operator.test', 'secret' => str_repeat('a', 40), 'status' => FederatedInstance::STATUS_PENDING]);
        $instance(['status' => FederatedInstance::STATUS_APPROVED, 'flagged_at' => now()]);
        $instance(['status' => FederatedInstance::STATUS_SUSPENDED, 'flagged_at' => now()]);
        $instance([]);
        $instance([]);

        // A held newsletter, a support conversation with an unread message each way.
        DB::table('newsletters')->insert(['role_id' => $role->id, 'user_id' => $owner->id, 'subject' => 'Held', 'status' => 'review', 'created_at' => now(), 'updated_at' => now()]);
        $conversation = DB::table('support_conversations')->insertGetId(['user_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([false, true, false] as $fromAdmin) {
            DB::table('support_messages')->insert(['support_conversation_id' => $conversation, 'user_id' => $owner->id, 'body' => 'Hello', 'is_from_admin' => $fromAdmin, 'created_at' => now(), 'updated_at' => now()]);
        }

        // Two schedules a calendar sync filled: one entry carries a dial-in code, the other nothing.
        foreach (['Conference call: (555)-010-0199 / Code: 583920174#', 'Doors at eight.'] as $i => $description) {
            $synced = $this->createRole($owner, 'talent', ['subdomain' => 'synced-'.$i]);
            $this->createEvent($synced, ['name' => 'Synced '.$i, 'slug' => 'synced-'.$i, 'description' => $description,
                'import_source' => Event::IMPORT_GOOGLE, 'creator_role_id' => $synced->id]);
        }
        CalendarExposureWatch::sweep();

        // Translation fixes not shared yet, and one that was.
        foreach ([null, null, now()] as $i => $sharedAt) {
            DB::table('translation_overrides')->insert(['locale' => 'fr', 'group' => 'messages', 'key' => 'k'.$i, 'value' => 'v', 'shared_at' => $sharedAt, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->record('nexus', ['app.is_nexus' => true, 'app.hosted' => false]);

        config(['ads.enabled' => true]);
        Setting::set('ads_native_enabled', '1');
        $this->record('hosted install', ['app.is_nexus' => false, 'app.hosted' => true]);
        config(['ads.enabled' => false]);

        $this->record('selfhost', ['app.is_nexus' => false, 'app.hosted' => false]);

        LegalDocument::create(['type' => 'privacy', 'url' => 'https://operator.test/privacy']);
        $this->record('selfhost, its policy linked', ['app.is_nexus' => false, 'app.hosted' => false]);

        // Asked twice in one request, the answer is the first one.
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'boom', 'failed_at' => now()]);
        $this->recordNow('selfhost, asked again in the same request');

        // The scheduler and the queue, with the test switch off: the heartbeat fresh and only a job
        // that is due just now; then one long due; then the heartbeat stale.
        config(['app.is_testing' => false, 'app.scheduler_stale_minutes' => 15]);
        Cache::put('scheduler.last_run_at', now()->subMinutes(2)->timestamp, now()->addDay());
        $this->record('heartbeat fresh, nothing long due');
        $this->job('2026-12-02 12:00:00', '2026-12-02 13:00:00');
        $this->record('heartbeat fresh, a job long due');
        Cache::put('scheduler.last_run_at', now()->subMinutes(30)->timestamp, now()->addDay());
        $this->record('heartbeat stale, a job long due');

        $this->goldenAssert('admin_alerts.json');
    }
}
