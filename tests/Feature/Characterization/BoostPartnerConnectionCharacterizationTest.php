<?php

namespace Tests\Feature\Characterization;

use App\Exceptions\MetaApiException;
use App\Models\BoostCampaign;
use App\Models\BoostPartner;
use App\Models\User;
use App\Services\Promotions\BoostPartnerService;
use App\Services\Promotions\MetaAdsServiceFake;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A boost partner's settings by every door (App\Actions\Promotions: SharePartnerAssets,
 * TakePartnerLogin, ChoosePartnerAssets, CheckPartnerConnection, DisconnectPartner,
 * ForgetMetaUser, SavePartnerCard): what each refuses, and the partner's row after it.
 * BoostPartnerPagesTest has the logins that keep running boosts, and the pairs that are taken.
 */
class BoostPartnerConnectionCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $user;

    private BoostPartner $partner;

    /** Every request made to Stripe, and what it answers by path. */
    public array $asked = [];

    public array $stripe = [];

    public ?\Closure $meanwhile = null;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Queue::fake();
        MetaAdsServiceFake::resetRecorder();
        config([
            'app.hosted' => true, 'services.meta.partners_enabled' => true, 'services.meta.access_token' => '',
            'services.meta.page_id' => 'PLATFORM_PAGE', 'services.meta.ad_account_id' => 'PLATFORM_ACCOUNT',
            'services.meta.business_id' => '4455667788', 'services.meta.system_user_id' => '99', 'services.meta.app_id' => '1234', 'services.meta.app_secret' => 'app-secret-xyz',
            'services.stripe_platform.secret' => 'sk_test_x', 'services.stripe_platform.key' => 'pk_test_x',
        ]);

        $this->user = $this->createOwner();
        $this->partner = new BoostPartner;
        $this->set([
            'user_id' => $this->user->id, 'enabled_at' => now(), 'connection_method' => BoostPartner::METHOD_PARTNER_SHARE,
            'page_id' => '111222333', 'page_name' => 'Harbor Events Page', 'ad_account_id' => '999888777', 'ad_account_name' => 'Network Ads',
            'ad_account_currency' => 'USD', 'ad_account_timezone' => 'America/New_York', 'ad_account_business_name' => 'Network Holdings LLC',
            'confirmed_at' => now(), 'confirmed_by' => $this->user->id,
        ]);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        MetaAdsServiceFake::resetRecorder();
        MetaAdsServiceFake::$accountDetails['currency'] = 'USD';
        MetaAdsServiceFake::$accountDetails['account_status'] = 1;

        parent::tearDown();
    }

    private function set(array $columns): void
    {
        $this->partner = $this->partner->exists ? $this->partner->fresh() : $this->partner;
        $this->partner->forceFill($columns)->save();
    }

    private function row(string ...$columns): array
    {
        return array_values(BoostPartner::find($this->partner->id)->only($columns));
    }

    private function door(string $name, array $data = []): TestResponse
    {
        return $this->actingAs($this->user)->post(route('boost.partner.settings.'.$name), $data);
    }

    private function campaign(string $status, array $columns = []): BoostCampaign
    {
        $role = $this->createRole($this->user);
        $campaign = new BoostCampaign;
        $campaign->forceFill($columns + [
            'event_id' => $this->createEvent($role)->id, 'role_id' => $role->id, 'user_id' => $this->user->id, 'boost_partner_id' => $this->partner->id,
            'name' => 'Boost', 'objective' => 'OUTCOME_AWARENESS', 'status' => $status, 'user_budget' => 50, 'currency_code' => 'USD', 'version' => 1,
        ])->save();

        return $campaign;
    }

    private function back(TestResponse $response): TestResponse
    {
        return $response->assertRedirect(route('profile.edit').'#section-boost-account');
    }

    private function audits(): array
    {
        return DB::table('audit_logs')->where('model_type', 'BoostPartner')->orderBy('id')->get()->map(fn ($r) => $r->action.' '.$r->user_id)->all();
    }

    public function test_every_door_is_the_partners_own(): void
    {
        $this->set(['enabled_at' => null]);
        foreach (['share', 'check', 'disconnect', 'select', 'instructions', 'card_intent', 'card'] as $door) {
            $this->door($door)->assertNotFound();
        }
        $this->actingAs($this->user)->get(route('boost.partner.settings.callback'))->assertNotFound();
        $this->assertSame(['999888777'], $this->row('ad_account_id'));
    }

    public function test_a_shared_pair_waits_for_an_admin(): void
    {
        $this->set(['connection_method' => 'login', 'meta_token' => 'T', 'meta_user_id' => '42', 'connection_error' => 'x', 'needs_attention_at' => now()]);

        $this->back($this->door('share', ['page_id' => 'https://facebook.com/profile.php?id=700700700', 'ad_account_id' => 'act_800800800']))
            ->assertSessionHas('message', __('messages.boost_partner_checks_passed'))
            ->assertSessionHas('boost_partner_checks', ['ad_account_shared' => true, 'page_shared' => true, 'ad_account_active' => true]);

        $this->assertSame(['partner_share', '700700700', '800800800', null, null, null, null], $this->row('connection_method', 'page_id', 'ad_account_id', 'meta_token', 'meta_user_id', 'confirmed_at', 'confirmed_by'));
        $this->assertSame(['Test Page', 'Test ad account', 'USD', 'Test Business', null, null], $this->row('page_name', 'ad_account_name', 'ad_account_currency', 'ad_account_business_name', 'connection_error', 'needs_attention_at'));
        $this->assertSame(['boost.partner.connect '.$this->user->id], $this->audits());
        $this->assertCount(1, Queue::pushed(CallQueuedClosure::class), 'the admins are told once');
    }

    public function test_the_same_pair_shared_again_stays_confirmed(): void
    {
        $this->door('share', ['page_id' => '111222333', 'ad_account_id' => '999888777'])->assertSessionHas('message');

        $this->assertNotNull($this->row('confirmed_at')[0]);
        $this->assertSame([$this->user->id], $this->row('confirmed_by'));
        $this->assertNotNull($this->row('connection_checked_at')[0]);
        Queue::assertNothingPushed();

        // The same two reached by a login until now were never confirmed as a share.
        $this->set(['connection_method' => 'login', 'meta_token' => 'T']);
        $this->door('share', ['page_id' => '111222333', 'ad_account_id' => '999888777'])->assertSessionHas('message');
        $this->assertSame([null, null], $this->row('confirmed_at', 'confirmed_by'));
    }

    public function test_a_share_with_no_id_in_it_is_refused(): void
    {
        $this->back($this->door('share', ['page_id' => 'my page', 'ad_account_id' => '999888777']))->assertSessionHasErrors(['page_id' => __('messages.boost_partner_ids_invalid')]);
        $this->assertSame(['111222333'], $this->row('page_id'));
    }

    /** Until 2026-12-29 the new IDs stood beside the old account's name and owner, which is what an admin confirms by. */
    public function test_a_new_pair_never_wears_the_old_ones_names(): void
    {
        MetaAdsServiceFake::$failWith = new MetaApiException('not shared', 100);
        MetaAdsServiceFake::$failForAccount = '800800800';

        $this->back($this->door('share', ['page_id' => '700700700', 'ad_account_id' => '800800800']))
            ->assertSessionHas('error', __('messages.boost_partner_check_failed'))->assertSessionHas('boost_partner_checks', ['reachable' => false]);

        $this->assertSame(['800800800', null, null, null, __('messages.boost_partner_check_failed'), 'USD'], $this->row('ad_account_id', 'page_name', 'ad_account_name', 'ad_account_business_name', 'connection_error', 'ad_account_currency'));
    }

    public function test_a_method_is_not_changed_under_a_running_boost(): void
    {
        $this->set(['connection_method' => 'login', 'meta_token' => 'T']);
        $campaign = $this->campaign('stopped', ['pause_pending_at' => now()]);

        $this->back($this->door('share', ['page_id' => '700700700', 'ad_account_id' => '800800800']))->assertSessionHas('error', __('messages.boost_partner_disconnect_blocked'));
        $this->assertSame(['login', '999888777'], $this->row('connection_method', 'ad_account_id'));

        $campaign->forceFill(['pause_pending_at' => null])->save();
        $this->door('share', ['page_id' => '700700700', 'ad_account_id' => '800800800'])->assertSessionHas('message');
    }

    public function test_an_account_in_another_currency_waits_for_the_open_requests(): void
    {
        $campaign = $this->campaign('pending_approval');
        MetaAdsServiceFake::$accountDetails['currency'] = 'EUR';

        $this->back($this->door('share', ['page_id' => '700700700', 'ad_account_id' => '800800800']))->assertSessionHas('error', __('messages.boost_partner_currency_locked'));
        $this->assertSame(['999888777', 'USD'], $this->row('ad_account_id', 'ad_account_currency'));

        // The account it has, changed at Meta: said, and the agreed currency kept.
        $this->door('share', ['page_id' => '111222333', 'ad_account_id' => '999888777'])->assertSessionHas('error', __('messages.boost_partner_check_failed'));
        $this->back($this->door('check'))->assertSessionHas('error', __('messages.boost_partner_check_failed'))
            ->assertSessionHas('boost_partner_checks', ['ad_account_shared' => true, 'page_shared' => true, 'ad_account_active' => true, 'currency_matches' => false]);
        $this->assertSame(['USD'], $this->row('ad_account_currency'));

        $campaign->forceFill(['status' => 'declined'])->save();
        $this->door('check')->assertSessionHas('message');
        $this->assertSame(['EUR'], $this->row('ad_account_currency'));
        $this->assertSame('EUR', $campaign->fresh()->currency_code, 'a request that has not run shows where it would go');

        $this->set(['ad_account_currency' => 'USD']);
        $this->door('share', ['page_id' => '700700700', 'ad_account_id' => '800800800'])->assertSessionHas('message');
    }

    public function test_a_check_that_passes_ends_the_trouble_and_launches_what_waited(): void
    {
        $waiting = $this->campaign('ready');
        $this->set(['connection_error' => 'x', 'needs_attention_at' => now()->subDay()]);
        $this->mock(BoostPartnerService::class, function ($mock) {
            $mock->shouldReceive('refreshSnapshots')->once();
            $mock->shouldReceive('launchReady')->once()->withArgs(fn ($partner) => $partner->isUsable());
        });

        $this->door('check')->assertSessionHas('message');

        $this->assertSame([null, null], $this->row('connection_error', 'needs_attention_at'));
        $this->assertSame('ready', $waiting->fresh()->status);
    }

    public function test_a_check_that_fails_leaves_the_trouble_and_launches_nothing(): void
    {
        $this->set(['needs_attention_at' => now()->subDay()]);
        MetaAdsServiceFake::$accountDetails['account_status'] = 2;
        $this->mock(BoostPartnerService::class, fn ($mock) => $mock->shouldNotReceive('launchReady', 'refreshSnapshots'));

        $this->door('check')->assertSessionHas('error', __('messages.boost_partner_check_failed'))->assertSessionHas('boost_partner_checks', ['ad_account_shared' => true, 'page_shared' => true, 'ad_account_active' => false]);

        $this->assertNotNull($this->row('needs_attention_at')[0]);
        $this->assertSame([__('messages.boost_partner_check_failed')], $this->row('connection_error'));
    }

    public function test_a_share_without_the_tasks_a_boost_needs_fails_its_check(): void
    {
        $assets = MetaAdsServiceFake::$sharedAssets;
        MetaAdsServiceFake::$sharedAssets = ['ad_account' => ['permitted_tasks' => ['ANALYZE']], 'page' => ['permitted_tasks' => ['ANALYZE']]];
        $response = $this->door('check');
        MetaAdsServiceFake::$sharedAssets = $assets;

        $response->assertSessionHas('boost_partner_checks', ['ad_account_shared' => false, 'page_shared' => false, 'ad_account_active' => true]);
    }

    public function test_a_share_cannot_be_checked_before_the_platform_is_set_up(): void
    {
        config(['services.meta.system_user_id' => '']);

        $this->back($this->door('check'))->assertSessionHas('error', __('messages.boost_partner_not_configured'))->assertSessionMissing('boost_partner_checks');
        $this->assertSame([null], $this->row('connection_checked_at'));
    }

    /** Until 2026-12-29 a connection that broke off in the middle of an answer was an error page. */
    public function test_a_check_broken_off_is_a_failed_check(): void
    {
        MetaAdsServiceFake::$failWith = new TransferException('cURL error 56: Connection reset by peer');

        $this->back($this->door('check'))->assertSessionHas('error', __('messages.boost_partner_check_failed'))->assertSessionHas('boost_partner_checks', ['reachable' => false]);
        $this->assertSame([__('messages.boost_partner_check_failed')], $this->row('connection_error'));
    }

    // ------------------------------------------------------------------------------- the login

    private function login(array $pages, array $accounts, bool $token = true, string $state = 'st8'): TestResponse
    {
        Http::fake(fn ($request) => match (true) {
            str_contains($request->url(), '/oauth/access_token') => $token ? Http::response(['access_token' => 'FRESH', 'expires_in' => 5184000]) : Http::response(['error' => []], 400),
            str_contains($request->url(), '/me/accounts') => Http::response(['data' => array_map(fn ($id) => ['id' => $id, 'name' => 'Page '.$id], $pages)]),
            str_contains($request->url(), '/me/adaccounts') => Http::response(['data' => array_map(fn ($id) => ['id' => 'act_'.$id, 'currency' => 'USD'], $accounts)]),
            str_contains($request->url(), '/me') => Http::response(['id' => '424242']),
            str_contains($request->url(), '/act_') => Http::response(['name' => 'Ads', 'currency' => 'USD', 'account_status' => str_contains($request->url(), '/act_666') ? 2 : 1]),
            default => Http::response(['name' => 'Its Page']),
        });

        return $this->actingAs($this->user)->withSession(['boost_partner_oauth_state' => 'st8'])->get(route('boost.partner.settings.callback', ['state' => $state, 'code' => 'c0de']));
    }

    public function test_a_first_login_offers_its_pages_and_accounts(): void
    {
        $this->back($this->login(['555000555'], ['777000777']))
            ->assertSessionHas('message', __('messages.boost_partner_pick_assets'))
            ->assertSessionHas('boost_partner_assets', ['pages' => [['id' => '555000555', 'name' => 'Page 555000555']], 'ad_accounts' => [['id' => '777000777', 'name' => 'act_777000777', 'currency' => 'USD']]])
            ->assertSessionMissing('boost_partner_oauth_state');

        $this->assertSame(['login', 'FRESH', '424242', null, null, null, null, null], $this->row('connection_method', 'meta_token', 'meta_user_id', 'page_id', 'page_name', 'ad_account_id', 'ad_account_name', 'confirmed_at'));
        $this->assertEqualsWithDelta(5184000, now()->diffInSeconds($this->partner->fresh()->meta_token_expires_at), 60);
        $this->assertSame(['boost.partner.connect '.$this->user->id], $this->audits());

        $this->back($this->door('select', ['page_id' => '555000555', 'ad_account_id' => '777000777']))
            ->assertSessionHas('message', __('messages.boost_partner_checks_passed'))->assertSessionMissing('boost_partner_assets');
        $this->assertSame(['555000555', '777000777', 'Its Page', 'Ads'], $this->row('page_id', 'ad_account_id', 'page_name', 'ad_account_name'));
        $this->assertTrue($this->partner->fresh()->isUsable(), 'a login confirms itself');
    }

    public function test_a_login_is_refused(): void
    {
        $this->back($this->login([], [], false))->assertSessionHas('error', __('messages.boost_partner_login_failed'));

        $this->assertSame(['partner_share', '999888777', null], $this->row('connection_method', 'ad_account_id', 'meta_token'));
    }

    public function test_a_login_this_browser_did_not_begin_is_refused(): void
    {
        $this->back($this->login(['555000555'], ['777000777'], state: 'other'))->assertSessionHas('error', __('messages.boost_partner_login_failed'));

        Http::assertNothingSent();
        $this->assertSame(['partner_share'], $this->row('connection_method'));
    }

    public function test_a_first_login_waits_for_a_running_boost(): void
    {
        $this->campaign('active');

        $this->back($this->login(['555000555'], ['777000777']))->assertSessionHas('error', __('messages.boost_partner_disconnect_blocked'))->assertSessionMissing('boost_partner_assets');
        $this->assertSame(['partner_share', '999888777'], $this->row('connection_method', 'ad_account_id'));
    }

    public function test_a_login_that_lost_the_page_is_a_new_connection(): void
    {
        $this->set(['connection_method' => 'login', 'meta_token' => 'T']);

        $this->back($this->login(['555000555'], ['999888777']))->assertSessionHas('message', __('messages.boost_partner_pick_assets'));
        $this->assertSame([null, null], $this->row('page_id', 'ad_account_id'));

        // A request waits, its budget agreed in euros.
        $this->campaign('pending_approval');
        $this->set(['ad_account_currency' => 'EUR']);
        $this->back($this->door('select', ['page_id' => '555000555', 'ad_account_id' => '999888777']))
            ->assertSessionHas('error', __('messages.boost_partner_currency_locked'))->assertSessionHas('boost_partner_assets');
        $this->assertSame([null, 'EUR'], $this->row('ad_account_id', 'ad_account_currency'));
    }

    public function test_only_a_login_picks_and_only_what_it_was_offered(): void
    {
        $offer = ['boost_partner_assets' => ['pages' => [['id' => '555000555']], 'ad_accounts' => [['id' => '666000666']]]];

        $this->withSession($offer)->door('select', ['page_id' => '555000555', 'ad_account_id' => '1'])->assertSessionHasErrors('ad_account_id');
        $this->back($this->withSession($offer)->door('select', ['page_id' => '555000555', 'ad_account_id' => '666000666']))->assertSessionHas('error', __('messages.boost_partner_login_failed'));
        $this->assertSame(['999888777'], $this->row('ad_account_id'));
    }

    /** Until 2026-12-29 the old pair's passed check stood for the new one, and its names beside it. */
    public function test_a_picked_pair_is_not_confirmed_until_its_own_check_passes(): void
    {
        $this->login(['111222333', '555000555'], ['999888777', '666000666']);
        $this->set(['connection_method' => 'login', 'page_id' => '111222333', 'ad_account_id' => '999888777', 'page_name' => 'Old', 'ad_account_business_name' => 'Old', 'confirmed_at' => now()]);

        $this->back($this->door('select', ['page_id' => '555000555', 'ad_account_id' => '666000666']))->assertSessionHas('error', __('messages.boost_partner_check_failed'));

        $this->assertSame(['666000666', null, 'Its Page', null], $this->row('ad_account_id', 'confirmed_at', 'page_name', 'ad_account_business_name'));
    }

    // -------------------------------------------------------------- leaving, and Meta's callbacks

    public function test_disconnecting_forgets_the_connection_and_keeps_the_agreed_currency(): void
    {
        $this->set(['connection_method' => 'login', 'meta_token' => 'T', 'meta_user_id' => '42', 'connection_error' => 'x', 'needs_attention_at' => now(), 'payment_instructions' => 'Pay by card', 'pm_last_four' => '4242']);

        $this->back($this->door('disconnect'))->assertSessionHas('message', __('messages.boost_partner_disconnected'));

        $gone = ['connection_method', 'meta_token', 'meta_user_id', 'page_id', 'page_name', 'ad_account_id', 'ad_account_name', 'ad_account_business_name', 'confirmed_at', 'confirmed_by', 'connection_error', 'needs_attention_at'];
        $this->assertSame(array_fill(0, count($gone), null), $this->row(...$gone));
        $this->assertSame(['USD', 'Pay by card', '4242'], $this->row('ad_account_currency', 'payment_instructions', 'pm_last_four'));
        $this->assertSame(['boost.partner.disconnect '.$this->user->id], $this->audits());
    }

    public function test_a_boost_meta_could_not_pause_keeps_the_connection(): void
    {
        $campaign = $this->campaign('active', ['meta_campaign_id' => 'm1', 'meta_ad_account_id' => '999888777', 'meta_page_id' => '111222333']);
        MetaAdsServiceFake::$failWith = new MetaApiException('down', 1);

        $this->back($this->door('disconnect'))->assertSessionHas('error', __('messages.boost_partner_disconnect_blocked'));

        $this->assertSame('stopped', $campaign->fresh()->status);
        $this->assertSame(BoostPartnerService::STOP_BY_PARTNER, $campaign->fresh()->stop_code);
        $this->assertSame(['999888777'], $this->row('ad_account_id'));
    }

    /** Until 2026-12-29 the connection was cleared and the boost ran on, with nothing left to stop it with. */
    public function test_a_boost_that_could_not_be_stopped_keeps_the_connection(): void
    {
        $campaign = $this->campaign('active');
        $this->partialMock(BoostPartnerService::class, fn ($mock) => $mock->shouldReceive('stop')->andThrow(new \RuntimeException('Deadlock found')));

        $this->back($this->door('disconnect'))->assertSessionHas('error', __('messages.boost_partner_disconnect_blocked'));

        $this->assertSame('active', $campaign->fresh()->status);
        $this->assertSame(['999888777'], $this->row('ad_account_id'));
    }

    private function signed(string $userId, string $secret = 'app-secret-xyz'): array
    {
        $encode = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $payload = $encode(json_encode(['user_id' => $userId]));

        return ['signed_request' => $encode(hash_hmac('sha256', $payload, $secret, true)).'.'.$payload];
    }

    public static function callbacks(): array
    {
        return ['deauthorize' => ['deauthorize', '42'], 'data deletion' => ['data_deletion', null]];
    }

    /** Until 2026-12-29 a deletion answered as done kept the person's Facebook id. */
    #[DataProvider('callbacks')]
    public function test_whoever_meta_names_is_forgotten(string $door, ?string $idLeft): void
    {
        $this->set(['connection_method' => 'login', 'meta_token' => 'T', 'meta_user_id' => '42']);
        $url = route('meta.webhook.'.$door);

        $this->post($url, $this->signed('42', 'forged'))->assertStatus(400);
        $this->post($url, ['signed_request' => 'x'])->assertStatus(400);
        $this->post($url, $this->signed('43'))->assertOk();
        $this->post($url, $this->signed(''))->assertOk();
        $this->assertSame(['T'], $this->row('meta_token'));

        $response = $this->post($url, $this->signed('42'))->assertOk();
        $response->assertExactJson($door === 'deauthorize' ? ['ok' => true] : ['url' => route('profile.edit').'#section-boost-account', 'confirmation_code' => substr(hash('sha256', '42'.config('app.key')), 0, 16)]);

        $this->assertSame([null, $idLeft, '999888777', __('messages.boost_partner_access_lost')], $this->row('meta_token', 'meta_user_id', 'ad_account_id', 'connection_error'));
        $this->assertNotNull($this->row('needs_attention_at')[0]);
        $this->assertSame('needs_attention', $this->partner->fresh()->connectionState());
    }

    // ------------------------------------------------------------------- how it is paid, and pays

    public function test_payment_instructions_are_kept_and_cleared(): void
    {
        $this->back($this->door('instructions', ['payment_instructions' => 'Card at the desk']))->assertSessionHas('message', __('messages.boost_partner_instructions_saved'));
        $this->assertSame(['Card at the desk'], $this->row('payment_instructions'));
        $this->door('instructions', ['payment_instructions' => '']);
        $this->assertSame([null], $this->row('payment_instructions'));
    }

    private function fakeStripe(array $answers): void
    {
        $this->stripe = $answers;
        ApiRequestor::setHttpClient(new class($this) implements ClientInterface
        {
            public function __construct(private BoostPartnerConnectionCharacterizationTest $test) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1')
            {
                $path = parse_url($absUrl, PHP_URL_PATH);
                $this->test->asked[] = [$method.' '.$path, $params];
                $this->test->meanwhile && ($this->test->meanwhile)($path);
                [$status, $body] = $this->test->stripe[$path] ?? [404, ['error' => ['message' => 'No such object', 'type' => 'invalid_request_error']]];

                return [json_encode($body), $status, []];
            }
        });
    }

    public function test_the_card_form_opens_on_the_partners_one_customer(): void
    {
        $this->fakeStripe(['/v1/customers' => [200, ['id' => 'cus_1', 'object' => 'customer']], '/v1/setup_intents' => [200, ['id' => 'seti_1', 'object' => 'setup_intent', 'client_secret' => 'secret_1']]]);

        foreach ([1, 2] as $press) {
            $this->door('card_intent')->assertOk()->assertExactJson(['client_secret' => 'secret_1', 'key' => 'pk_test_x']);
        }

        $this->assertSame(['post /v1/customers', 'post /v1/setup_intents', 'post /v1/setup_intents'], array_column($this->asked, 0));
        $this->assertSame(['email' => $this->user->email, 'name' => $this->user->name, 'metadata' => ['boost_partner_id' => (string) $this->partner->id]], $this->asked[0][1]);
        $this->assertSame(['customer' => 'cus_1', 'usage' => 'off_session', 'payment_method_types' => ['card']], $this->asked[2][1]);
        $this->assertSame(['cus_1'], $this->row('stripe_customer_id'));

        $this->stripe = [];
        $this->door('card_intent')->assertStatus(422)->assertExactJson(['error' => __('messages.boost_partner_card_unavailable')]);
        config(['services.stripe_platform.secret' => null]);
        $this->door('card_intent')->assertStatus(422)->assertExactJson(['error' => __('messages.boost_partner_card_unavailable')]);
    }

    /** Until 2026-12-29 the second customer replaced the first, and the first form's card was refused. */
    public function test_two_card_forms_opened_at_once_share_the_customer(): void
    {
        $this->fakeStripe(['/v1/customers' => [200, ['id' => 'cus_2', 'object' => 'customer']], '/v1/setup_intents' => [200, ['id' => 'seti_1', 'object' => 'setup_intent', 'client_secret' => 'secret_1']]]);
        $this->meanwhile = fn ($path) => $path === '/v1/customers' && DB::table('boost_partners')->update(['stripe_customer_id' => 'cus_1']);

        $this->door('card_intent')->assertOk();

        $this->assertSame(['cus_1'], $this->row('stripe_customer_id'));
        $this->assertSame('cus_1', $this->asked[1][1]['customer']);
    }

    public function test_a_new_card_is_kept_and_the_statements_that_failed_are_tried_on_it(): void
    {
        $this->set(['stripe_customer_id' => 'cus_1']);
        foreach (['failed', 'action_required', 'paid'] as $i => $status) {
            DB::table('boost_statements')->insert(['boost_partner_id' => $this->partner->id, 'period' => '2026-0'.($i + 1), 'currency' => 'USD', 'status' => $status, 'attempts' => 2, 'last_attempt_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }
        $intent = fn (array $with = []) => [200, $with + ['id' => 'seti_1', 'object' => 'setup_intent', 'status' => 'succeeded', 'customer' => 'cus_1', 'payment_method' => 'pm_9']];
        $this->fakeStripe(['/v1/payment_methods/pm_9' => [200, ['id' => 'pm_9', 'object' => 'payment_method', 'card' => ['brand' => 'visa', 'last4' => '4242']]], '/v1/customers/cus_1' => [200, ['id' => 'cus_1', 'object' => 'customer']]]);

        foreach ([['status' => 'requires_action'], ['customer' => 'cus_other'], ['payment_method' => null]] as $wrong) {
            $this->stripe['/v1/setup_intents/seti_1'] = $intent($wrong);
            $this->door('card', ['setup_intent' => 'seti_1'])->assertStatus(422)->assertExactJson(['error' => __('messages.boost_partner_card_failed')]);
        }
        $this->door('card', ['setup_intent' => 'seti_none'])->assertStatus(422);
        $this->assertSame([null], $this->row('stripe_payment_method_id'));

        $this->stripe['/v1/setup_intents/seti_1'] = $intent();
        $this->door('card', ['setup_intent' => 'seti_1'])->assertOk()->assertExactJson(['ok' => true]);

        $this->assertSame(['post /v1/customers/cus_1', ['invoice_settings' => ['default_payment_method' => 'pm_9']]], end($this->asked));
        $this->assertSame(['pm_9', 'visa', '4242'], $this->row('stripe_payment_method_id', 'pm_brand', 'pm_last_four'));
        $rows = DB::table('boost_statements')->orderBy('period')->get();
        $this->assertSame(['pending', 'pending', 'paid'], $rows->pluck('status')->all());
        $this->assertSame([2, 2, 2], $rows->pluck('attempts')->all(), 'part of each charge\'s idempotency key');
        $this->assertSame([null, null], $rows->take(2)->pluck('last_attempt_at')->all());
        $this->assertNotNull($rows[2]->last_attempt_at);
    }
}
