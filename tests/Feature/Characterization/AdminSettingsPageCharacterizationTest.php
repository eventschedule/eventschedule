<?php

namespace Tests\Feature\Characterization;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Demo\DemoService;
use App\Services\Marketing\HomeQuotes;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Characterization\Concerns\AdminReportGolden;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The platform admin's site settings (/admin/settings), held before the page's reads move to a
 * page view-model and its save is shaped (lane 14h).
 *
 * The page: every value the cards are drawn from, on the nexus, on an install that shares with the
 * network and on a plain selfhost, and the ?card= addresses that turn into an anchor (one of them
 * marking the network card as reached from the dashboard's invitation).
 *
 * The save: what each submission stores, logs, sends to the network and says, for the header and
 * footer card and for the network card (switched on to each answer the network can give, kept on
 * with a new address, switched off, with schedules ticked, and the demo account, refused).
 * A golden master: see AdminReportGolden.
 *
 * Four changes to the save it cannot see, because they change nothing: trimming the contact
 * address (the TrimStrings middleware has trimmed it; SaveNetworkSharingTest, which hands the
 * Action an untrimmed one, holds it), `$nowEnabled` before sending a stale
 * registration again and before listing the ticked schedules (register() and listSchedulesFor()
 * each stop while sharing is off, which the save has already stored), and naming the first listed
 * schedule rather than the last (the message names one only when one was listed).
 */
class AdminSettingsPageCharacterizationTest extends TestCase
{
    use AdminReportGolden;
    use CreatesScheduleData;
    use RefreshDatabase;

    private ?string $networkStatus = 'pending';

    private bool $networkUp = true;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true, 'app.is_nexus' => false, 'app.nexus_url' => 'https://network.example.org']);
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));
        $this->goldenVolatile[] = 'referral_code';
        Http::fake(function (HttpRequest $request) {
            if (! $this->networkUp) {
                return Http::response(['error' => 'down'], 500);
            }

            return Http::response(array_filter(['ok' => true, 'status' => $this->networkStatus]), 200);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_settings_page_shows_what_it_did(): void
    {
        $admin = $this->goldenAdmin();
        $owner = $this->createOwner();
        $alpha = $this->createRole($admin, 'venue', ['subdomain' => 'alpha', 'name' => 'Alpha']);
        $beta = $this->createRole($admin, 'talent', ['subdomain' => 'beta', 'name' => 'Beta']);
        $shared = $this->createRole($owner, 'venue', ['subdomain' => 'shared', 'name' => 'Shared']);
        Setting::set('federation_enabled', '1');
        DB::table('roles')->where('id', $shared->id)->update(['federation_enabled' => true]);
        $this->createEvent($shared, ['name' => 'Listed', 'slug' => 'listed', 'flyer_image_url' => 'f.jpg', 'creator_role_id' => $shared->id]);
        $this->createEvent($alpha, ['name' => 'Alpha Night', 'slug' => 'alpha-night', 'creator_role_id' => $alpha->id]);
        Setting::set('custom_header_code', '<!-- head -->');
        Setting::set('federation_visits_30d', '42');
        Setting::set('federation_instance_id', 'inst-1');
        Setting::set('federation_status', 'approved');
        Setting::set('plan_price_pro_monthly', '9');
        Setting::set('platform_currency', 'EUR');
        // The operator's own schedule that is not verified yet (held back from the checklist), and
        // somebody's shared schedule that is not verified (counted under the preview).
        $this->createRole($admin, 'venue', ['subdomain' => 'gamma', 'name' => 'Gamma', 'email_verified_at' => null]);
        DB::table('roles')->where('subdomain', 'gamma')->update(['email_verified_at' => null]);
        $waiting = $this->createRole($owner, 'venue', ['subdomain' => 'waiting', 'name' => 'Waiting']);
        DB::table('roles')->where('id', $waiting->id)->update(['email_verified_at' => null, 'federation_enabled' => true]);
        $gone = $this->createRole($owner, 'venue', ['subdomain' => 'gone', 'name' => 'Gone']);
        DB::table('roles')->where('id', $gone->id)->update(['is_deleted' => true]);
        Setting::set(HomeQuotes::SETTING, json_encode([
            ['role_id' => $beta->id, 'quote' => 'Loved it', 'title' => 'Organizer', 'name' => 'Bea'],
            ['role_id' => $gone->id, 'quote' => 'Was here', 'title' => '', 'name' => 'Gil'],
        ]));
        config(['ads.enabled' => true, 'stay22.enabled' => true]);
        Setting::set('stay22_aid', 'aid-7');
        Setting::set('ads_native_cpm', '2.5');
        Setting::set('ads_native_cpc', '0.4');
        Setting::set('ads_adsense_client_id', 'ca-pub-1');
        Setting::set('realtime_enabled', '1');
        $this->goldenLabel(['users', 'roles', 'events']);

        $keyed = ['federationPreviewStates' => 'events', 'federationMyCounts' => 'roles', 'federationMyHeldBack' => 'roles'];
        $this->goldenRecordResponse('install', $this->goldenGet($admin, '/admin/settings'), [], [], $keyed);
        foreach (['federation', 'federation&from=invite', 'home-schedule', 'site-address', 'ads'] as $card) {
            $this->goldenRecordResponse('card='.$card, $this->goldenGet($admin, '/admin/settings?card='.$card), [], [], $keyed);
        }
        $this->goldenRecordResponse('from the invite', $this->withSession(['federation_from_invite' => true])->goldenGet($admin, '/admin/settings'), [], [], $keyed);

        config(['app.is_nexus' => true]);
        $this->goldenRecordResponse('nexus', $this->goldenGet($admin, '/admin/settings'), [], [], $keyed);

        config(['app.hosted' => false]);
        $this->goldenRecordResponse('nexus, not hosted', $this->goldenGet($admin, '/admin/settings'), [], [], $keyed);

        config(['app.hosted' => true, 'app.is_nexus' => false]);
        $demo = User::factory()->create(['name' => 'Demo', 'email' => DemoService::DEMO_EMAIL, 'is_admin' => true]);
        $this->createRole($demo, 'venue', ['subdomain' => 'dvenue', 'name' => 'Demo Venue']);
        $this->goldenLabel(['users', 'roles']);
        $this->goldenRecordResponse('demo account', $this->goldenGet($demo, '/admin/settings'), [], [], $keyed);

        config(['app.is_nexus' => false, 'app.hosted' => false]);
        $this->goldenRecordResponse('selfhost', $this->goldenGet($admin, '/admin/settings'), [], [], $keyed);
        $this->goldenRecordResponse('as a member', $this->goldenGet($owner, '/admin/settings'));

        $this->goldenAssert('admin_settings_page.json');
    }

    public function test_the_settings_save_does_what_it_did(): void
    {
        config(['app.hosted' => false]);
        $admin = $this->goldenAdmin();
        $owner = $this->createOwner();
        $alpha = $this->createRole($admin, 'venue', ['subdomain' => 'alpha', 'name' => 'Alpha']);
        $beta = $this->createRole($admin, 'talent', ['subdomain' => 'beta', 'name' => 'Beta']);
        $theirs = $this->createRole($owner, 'venue', ['subdomain' => 'theirs', 'name' => 'Theirs']);
        $this->goldenLabel(['users', 'roles']);
        $baseline = DB::table('settings')->pluck('value', 'key')->all();
        $roles = [$alpha->id, $beta->id, $theirs->id];

        $run = function (string $case, array $settings, array $post, ?User $as = null, string $status = 'pending', bool $up = true) use ($admin, $baseline, $roles) {
            DB::table('settings')->whereNotIn('key', array_keys($baseline))->delete();
            DB::table('roles')->whereIn('id', $roles)->update(['federation_enabled' => null]);
            AuditLog::query()->delete();
            Cache::flush();
            foreach ($settings as $key => $value) {
                Setting::set($key, $value);
            }
            $this->networkStatus = $status;
            $this->networkUp = $up;
            $sentBefore = count(Http::recorded());

            $response = $this->withSession(['admin_password_confirmed_at' => now()->timestamp])
                ->actingAs($as ?? $admin)
                ->post('/admin/settings', $post);

            $this->recordSave($case, $response, Http::recorded()->slice($sentBefore)->values()->all(), $roles);
        };

        $run('header and footer', ['federation_enabled' => '1', 'federation_contact_email' => 'ops@example.org'], ['custom_header_code' => '<script>h()</script>', 'custom_footer_code' => '<p>foot</p>']);
        $run('header and footer emptied', ['custom_header_code' => 'old', 'custom_footer_code' => 'old'], []);
        $run('header too long', [], ['custom_header_code' => str_repeat('x', 65536)]);
        $run('bad email', [], ['federation_settings_submitted' => '1', 'federation_enabled' => '1', 'federation_contact_email' => 'not-an-email']);
        $run('switched on, network pending', [], ['federation_settings_submitted' => '1', 'federation_enabled' => '1', 'federation_contact_email' => 'ops@example.org', 'custom_header_code' => 'ignored']);
        $run('switched on, no email', [], ['federation_settings_submitted' => '1', 'federation_enabled' => '1', 'federation_contact_email' => '  ']);
        $run('switched on, approved', ['federation_withdraw_pending' => '1'], ['federation_settings_submitted' => '1', 'federation_enabled' => '1', 'federation_contact_email' => 'ops@example.org'], null, 'approved');
        $run('switched on, suspended', [], ['federation_settings_submitted' => '1', 'federation_enabled' => '1', 'federation_contact_email' => 'ops@example.org'], null, 'suspended');
        $run('switched on, network down', [], ['federation_settings_submitted' => '1', 'federation_enabled' => '1', 'federation_contact_email' => 'ops@example.org'], null, 'pending', false);
        $run('switched on with schedules', [], ['federation_settings_submitted' => '1', 'federation_enabled' => '1', 'federation_contact_email' => 'ops@example.org',
            'list_schedules' => [UrlUtils::encodeId($alpha->id), UrlUtils::encodeId($theirs->id), 'garbage']]);
        $run('switched on with both schedules', [], ['federation_settings_submitted' => '1', 'federation_enabled' => '1', 'federation_contact_email' => 'ops@example.org',
            'list_schedules' => [UrlUtils::encodeId($alpha->id), UrlUtils::encodeId($beta->id)]]);
        $run('kept on, same address', ['federation_enabled' => '1', 'federation_contact_email' => 'ops@example.org', 'federation_registered_email' => 'ops@example.org', 'federation_status' => 'approved', 'federation_instance_id' => 'inst-1'],
            ['federation_settings_submitted' => '1', 'federation_enabled' => '1', 'federation_contact_email' => 'ops@example.org']);
        $run('kept on, new address', ['federation_enabled' => '1', 'federation_contact_email' => 'ops@example.org', 'federation_registered_email' => 'ops@example.org', 'federation_status' => 'approved', 'federation_instance_id' => 'inst-1'],
            ['federation_settings_submitted' => '1', 'federation_enabled' => '1', 'federation_contact_email' => 'new@example.org'], null, 'approved');
        $run('kept on, new address, back to review', ['federation_enabled' => '1', 'federation_contact_email' => 'ops@example.org', 'federation_registered_email' => 'ops@example.org', 'federation_status' => 'approved', 'federation_instance_id' => 'inst-1'],
            ['federation_settings_submitted' => '1', 'federation_enabled' => '1', 'federation_contact_email' => 'new@example.org', 'list_schedules' => [UrlUtils::encodeId($beta->id)]], null, 'pending');
        $run('switched off', ['federation_enabled' => '1', 'federation_contact_email' => 'ops@example.org', 'federation_instance_id' => 'inst-1', 'federation_status' => 'approved'],
            ['federation_settings_submitted' => '1', 'federation_enabled' => '0', 'list_schedules' => [UrlUtils::encodeId($alpha->id)]]);
        $run('switched off, network down', ['federation_enabled' => '1', 'federation_instance_id' => 'inst-1', 'federation_status' => 'approved'],
            ['federation_settings_submitted' => '1'], null, 'pending', false);
        $run('stays off', [], ['federation_settings_submitted' => '1', 'federation_enabled' => '0', 'federation_contact_email' => 'ops@example.org']);
        $run('marker false', ['federation_enabled' => '1'], ['federation_settings_submitted' => '0', 'custom_header_code' => 'h']);

        config(['app.is_nexus' => true]);
        $run('nexus ignores the network card', ['federation_enabled' => '1'], ['federation_settings_submitted' => '1', 'federation_enabled' => '0', 'custom_header_code' => 'nexus head']);
        config(['app.is_nexus' => false]);

        config(['app.hosted' => true]);
        $demo = User::factory()->create(['name' => 'Demo', 'email' => DemoService::DEMO_EMAIL, 'is_admin' => true]);
        $this->goldenLabel(['users']);
        $run('demo account', [], ['custom_header_code' => 'demo'], $demo);
        $run('member', [], ['custom_header_code' => 'member'], $owner);

        $this->goldenAssert('admin_settings_save.json');
    }

    private function recordSave(string $case, TestResponse $response, array $sent, array $roles): void
    {
        $session = $response->baseResponse->getSession() ?? session();
        $flash = [];
        foreach (['message', 'warning', 'success', 'error'] as $key) {
            if ($session->has($key)) {
                $flash[$key] = $session->get($key);
            }
        }
        $this->goldenRecord[$case] = [
            'status' => $response->getStatusCode(),
            'location' => $response->headers->get('Location'),
            'flash' => $flash,
            'errors' => $session->has('errors') ? $session->get('errors')->getBag('default')->toArray() : [],
            'settings' => DB::table('settings')->whereIn('key', ['custom_header_code', 'custom_footer_code', 'federation_enabled', 'federation_contact_email',
                'federation_withdraw_pending', 'federation_status', 'federation_registered_email'])->orderBy('key')->pluck('value', 'key')->all(),
            'listed' => Role::whereIn('id', $roles)->orderBy('id')->get(['id', 'federation_enabled'])->map(fn ($r) => [$this->goldenId($r->id, 'roles'), $r->federation_enabled])->all(),
            'audit' => AuditLog::query()->orderBy('id')->get()->map(fn ($log) => [
                'action' => $log->action, 'user' => $this->goldenId($log->user_id, 'users'), 'model_type' => $log->model_type, 'model_id' => $log->model_id === null ? null : $this->goldenId($log->model_id, str_contains((string) $log->model_type, 'Role') ? 'roles' : 'unknown'),
                'old' => $log->old_values, 'new' => $log->new_values, 'metadata' => $log->metadata,
            ])->all(),
            'sent' => array_map(fn ($pair) => $pair[0]->method().' '.parse_url($pair[0]->url(), PHP_URL_PATH), $sent),
        ];
    }
}
