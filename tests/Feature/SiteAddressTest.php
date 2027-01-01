<?php

namespace Tests\Feature;

use App\Http\Middleware\RedirectPublicPath;
use App\Models\FederatedInstance;
use App\Models\Setting;
use App\Providers\SiteAddressServiceProvider;
use App\Services\Federation\FederationAddressService;
use App\Services\Federation\FederationService;
use App\Support\HomeSchedule;
use App\Support\SiteAddress;
use App\Support\SiteDefaults;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A selfhost install whose APP_URL ends in "/public" using the address without it, once proved
 * (App\Support\SiteAddress): the proof, the state, what the app hands out, the redirect for old
 * links, the admin's browser check and switch, the callbacks registered elsewhere, and the network.
 */
class SiteAddressTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const LONG = 'https://example.test/events/public';

    private const SHORT = 'https://example.test/events';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['app.hosted' => false, 'app.is_nexus' => false, 'app.configured_url' => self::LONG, 'session.path' => '/']);
    }

    /** What an install answers at $base: whoami signed for that base path, its static file, its home page. */
    private static function installAnswers(ClientRequest $request, string $basePath): PromiseInterface
    {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        if (str_ends_with($path, SiteAddress::WHOAMI_PATH)) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return Http::response(['sig' => SiteAddress::signature($query['n'], $basePath)]);
        }

        if (str_ends_with($path, SiteAddress::STATIC_PATH)) {
            return Http::response(SiteAddress::staticBody(), 200, ['Content-Type' => 'text/plain']);
        }

        return Http::response('<html>home</html>', 200);
    }

    /** The install answering whoami at the short address, as itself. */
    private function fakeInstallAnswers(): void
    {
        Http::fake([self::SHORT.'/*' => fn (ClientRequest $request) => self::installAnswers($request, '/events')]);
    }

    private function useShortAddress(string $via = 'server'): void
    {
        $this->fakeInstallAnswers();
        SiteAddress::record(SiteAddress::check(), $via);
        $this->assertSame(self::SHORT, SiteAddress::inUse());
    }

    // ------------------------------------------------------------------ which installs

    public function test_only_an_absolute_address_ending_in_public_has_a_short_one(): void
    {
        $this->assertSame(self::SHORT, SiteAddress::shortOf(self::LONG));
        $this->assertSame(self::SHORT, SiteAddress::shortOf(self::LONG.'/'));
        $this->assertSame('https://example.test', SiteAddress::shortOf('https://example.test/public'));
        $this->assertNull(SiteAddress::shortOf('https://example.test/events'));
        $this->assertNull(SiteAddress::shortOf('https://example.test/publications'));
        $this->assertNull(SiteAddress::shortOf('example.test/public'));
        $this->assertNull(SiteAddress::shortOf('ftp://example.test/public'));
        $this->assertNull(SiteAddress::shortOf(''));
    }

    public function test_hosted_and_the_nexus_never_take_part(): void
    {
        $this->assertTrue(SiteAddress::eligible());

        config(['app.hosted' => true]);
        $this->assertFalse(SiteAddress::eligible());

        config(['app.hosted' => false, 'app.is_nexus' => true]);
        $this->assertFalse(SiteAddress::eligible());
    }

    // ------------------------------------------------------------------ the proof

    public function test_whoami_signs_with_a_key_used_for_nothing_else(): void
    {
        $nonce = str_repeat('a1', 16);

        $response = $this->get('/api/site-address/whoami?n='.$nonce)->assertOk();

        $this->assertSame(SiteAddress::signature($nonce, ''), $response->json('sig'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        // Never the app key itself, which signs this app's URLs and mail links.
        $this->assertNotSame(hash_hmac('sha256', $nonce.'|', (string) config('app.key')), $response->json('sig'));
        $this->assertNotSame(hash_hmac('sha256', $nonce, (string) config('app.key')), $response->json('sig'));
    }

    public function test_whoami_answers_only_a_well_formed_nonce_and_only_on_selfhost(): void
    {
        $this->get('/api/site-address/whoami')->assertNotFound();
        $this->get('/api/site-address/whoami?n=https://evil.example')->assertNotFound();
        $this->get('/api/site-address/whoami?n='.str_repeat('A', 32))->assertNotFound();

        config(['app.hosted' => true]);
        $this->get('/api/site-address/whoami?n='.str_repeat('a', 32))->assertNotFound();
    }

    public function test_a_proof_turns_the_short_address_on(): void
    {
        $this->fakeInstallAnswers();

        $this->assertSame(SiteAddress::OK, SiteAddress::check());
        SiteAddress::record(SiteAddress::OK, 'server');

        $this->assertSame(self::SHORT, SiteAddress::inUse());
        $this->assertSame(self::SHORT, SiteAddress::current());
        $this->assertSame(SiteAddress::ON, SiteAddress::state()['status']);
    }

    public function test_another_site_a_missing_page_and_a_slow_one_prove_nothing(): void
    {
        // Http::fake() keeps the first stub that matches, so one stub answers each case in turn.
        $answer = null;
        Http::fake([self::SHORT.'/*' => function () use (&$answer) {
            return $answer();
        }]);

        $answer = fn () => Http::response(['sig' => str_repeat('0', 64)]);
        $this->assertSame(SiteAddress::OTHER_SITE, SiteAddress::check());

        $answer = fn () => Http::response('Not found', 404);
        $this->assertSame(SiteAddress::NO_ANSWER, SiteAddress::check());

        $answer = fn () => throw new ConnectionException('cURL error 28: Operation timed out');
        $this->assertSame(SiteAddress::TIMEOUT, SiteAddress::check());

        SiteAddress::record(SiteAddress::TIMEOUT, 'server');
        $this->assertNull(SiteAddress::inUse());
        $this->assertSame(self::LONG, SiteAddress::current());
    }

    public function test_only_a_same_address_move_to_https_is_followed(): void
    {
        config(['app.configured_url' => 'http://example.test/events/public']);
        $back = true;

        Http::fake(['*' => function (ClientRequest $request) use (&$back) {
            if (str_starts_with($request->url(), 'http://')) {
                // Back to the old address: never followed, or the check would prove that one.
                return $back
                    ? Http::response('', 302, ['Location' => 'http://example.test/events/public/api/site-address/whoami'])
                    : Http::response('', 301, ['Location' => 'https://'.substr($request->url(), strlen('http://'))]);
            }

            return self::installAnswers($request, '/events');
        }]);

        $this->assertSame(SiteAddress::NO_ANSWER, SiteAddress::check());

        $back = false;
        $this->assertSame(SiteAddress::OK, SiteAddress::check());
    }

    public function test_a_failed_recheck_switches_back_but_only_on_the_route_that_proved_it(): void
    {
        $this->useShortAddress('server');

        // Two answers in a row that are not this site; one is not enough, and a timeout is no answer.
        SiteAddress::record(SiteAddress::NO_ANSWER, 'server');
        SiteAddress::record(SiteAddress::TIMEOUT, 'server');
        $this->assertSame(self::SHORT, SiteAddress::inUse());
        SiteAddress::record(SiteAddress::NO_ANSWER, 'server');
        $this->assertNull(SiteAddress::inUse());
        $this->assertSame(SiteAddress::FAILED, SiteAddress::state()['status']);
        $this->assertNotNull(SiteAddress::state()['switched_back_at'] ?? null);
        $this->assertFalse(SiteAddress::proved());

        // Proved by the admin's browser (a server that cannot reach its own public address): the
        // scheduler's failing check never switches it back.
        SiteAddress::record(SiteAddress::OK, 'browser');
        $this->assertSame(self::SHORT, SiteAddress::inUse());
        foreach (range(1, 5) as $day) {
            SiteAddress::record(SiteAddress::NO_ANSWER, 'server');
        }
        $this->assertSame(self::SHORT, SiteAddress::inUse());
        $this->assertTrue(SiteAddress::proved());

        SiteAddress::record(SiteAddress::TIMEOUT, 'browser');
        SiteAddress::record(SiteAddress::NO_ANSWER, 'browser');
        $this->assertSame(self::SHORT, SiteAddress::inUse());
        SiteAddress::record(SiteAddress::OTHER_SITE, 'browser');
        $this->assertNull(SiteAddress::inUse());
    }

    public function test_a_switch_drawn_disabled_posts_nothing_and_changes_nothing(): void
    {
        $admin = $this->createOwner(true);
        $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($admin);
        $this->useShortAddress('browser');
        SiteAddress::record(SiteAddress::NO_ANSWER, 'server');

        $this->post(route('admin.settings.update_site_address'), [])->assertRedirect();

        $this->assertSame(self::SHORT, SiteAddress::inUse());
        $this->assertSame(SiteAddress::ON, SiteAddress::state()['status']);
    }

    public function test_an_admin_who_turns_it_off_is_never_overruled(): void
    {
        $this->useShortAddress();

        $this->assertTrue(SiteAddress::switchTo(false));
        $this->assertNull(SiteAddress::inUse());

        SiteAddress::record(SiteAddress::OK, 'server');
        $this->assertNull(SiteAddress::inUse());
        $this->assertFalse(SiteAddress::browserCheckDue());

        // And on again by hand, since it was proved.
        $this->assertTrue(SiteAddress::switchTo(true));
        $this->assertSame(self::SHORT, SiteAddress::inUse());
    }

    public function test_it_cannot_be_turned_on_by_hand_before_it_is_proved(): void
    {
        $this->assertFalse(SiteAddress::switchTo(true));
        $this->assertNull(SiteAddress::inUse());
    }

    public function test_a_different_app_url_or_the_kill_switch_or_a_narrow_session_cookie_stops_it(): void
    {
        $this->useShortAddress();

        config(['app.configured_url' => 'https://example.test/other/public']);
        $this->assertNull(SiteAddress::inUse());
        config(['app.configured_url' => self::LONG]);

        config(['session.path' => '/events/public']);
        $this->assertNull(SiteAddress::inUse());
        config(['session.path' => '/events']);
        $this->assertSame(self::SHORT, SiteAddress::inUse());
        config(['session.path' => '/']);

        $off = base_path('storage/framework/no-folder-fix');
        touch($off);
        try {
            $this->assertNull(SiteAddress::inUse());
        } finally {
            unlink($off);
        }
        $this->assertSame(self::SHORT, SiteAddress::inUse());
    }

    public function test_the_scheduler_checks_once_a_day(): void
    {
        $calls = 0;
        Http::fake([self::SHORT.'/*' => function (ClientRequest $request) use (&$calls) {
            $calls += str_contains($request->url(), SiteAddress::WHOAMI_PATH) ? 1 : 0;

            return self::installAnswers($request, '/events');
        }]);

        SiteAddress::tick();
        SiteAddress::tick();

        $this->assertSame(1, $calls);
        $this->assertSame(self::SHORT, SiteAddress::inUse());
    }

    public function test_an_install_without_public_never_asks_anything(): void
    {
        config(['app.configured_url' => 'https://example.test/events']);

        SiteDefaults::tick();

        Http::assertNothingSent();
        $this->assertSame([], SiteAddress::state());
    }

    // ------------------------------------------------------------------ what the app hands out

    public function test_every_boot_writes_the_address_in_use_so_a_cached_config_is_corrected(): void
    {
        config(['filesystems.disks.public.url' => self::LONG.'/storage']);
        $this->useShortAddress();

        (new SiteAddressServiceProvider($this->app))->boot();
        $this->assertSame(self::SHORT, config('app.url'));
        $this->assertSame(self::SHORT.'/storage', config('filesystems.disks.public.url'));
        $this->assertSame(self::LONG, config('app.configured_url'));
        $this->assertSame(self::SHORT.'/laura', url('/laura'));

        SiteAddress::switchTo(false);
        (new SiteAddressServiceProvider($this->app))->boot();
        $this->assertSame(self::LONG, config('app.url'));
        $this->assertSame(self::LONG.'/storage', config('filesystems.disks.public.url'));
        $this->assertSame(self::LONG.'/laura', url('/laura'));
    }

    // ------------------------------------------------------------------ old links

    /** A request the way public/index.php hands it over: SCRIPT_NAME and REQUEST_URI. */
    private function requestAt(string $uri, string $method = 'GET', string $accept = 'text/html,application/xhtml+xml', string $script = '/events/public/index.php'): Request
    {
        return Request::create('https://example.test'.$uri, $method, [], [], [], [
            'SCRIPT_NAME' => $script,
            'PHP_SELF' => $script,
            'SCRIPT_FILENAME' => '/var/www'.$script,
            'REQUEST_URI' => $uri,
            'HTTP_ACCEPT' => $accept,
        ]);
    }

    private function redirectFor(Request $request): ?string
    {
        $response = (new RedirectPublicPath)->handle($request, fn () => response('served'));

        return $response->isRedirect() ? $response->headers->get('Location') : null;
    }

    public function test_a_browser_following_an_old_link_is_sent_to_the_same_page_without_public(): void
    {
        $this->useShortAddress();

        $response = (new RedirectPublicPath)->handle($this->requestAt('/events/public/laura?month=5'), fn () => response('served'));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/events/laura?month=5', $response->headers->get('Location'));
        $this->assertSame('/events/', $this->redirectFor($this->requestAt('/events/public/')));
        $this->assertSame('/events/', $this->redirectFor($this->requestAt('/events/public/', 'HEAD')));
    }

    public function test_nothing_a_redirect_could_break_is_redirected(): void
    {
        $this->useShortAddress();

        $this->assertNull($this->redirectFor($this->requestAt('/events/public/laura', 'POST')));
        $this->assertNull($this->redirectFor($this->requestAt('/events/public/laura', 'GET', 'application/json')));
        $this->assertNull($this->redirectFor($this->requestAt('/events/public/laura', 'GET', '*/*')));

        foreach ([
            '/events/public/backup/download/1?expires=1&signature=abc',
            '/events/public/auth/google/callback',
            '/events/public/google-calendar/callback?code=x&state=y',
            '/events/public/api/events',
            '/events/public/up',
            '/events/public/translate_data?secret=x',
            '/events/public/release_tickets',
            '/events/public/webhooks/meta?hub_challenge=1',
            '/events/public/laura/feed/ical',
            '/events/public/laura/show/abc/ical',
            '/events/public/laura/event.ics',
            '/events/public/api/site-address/whoami?n=x',
            '/events/public/dashboard',
            '/events/public/admin/settings',
            '/events/public/login',
        ] as $uri) {
            $this->assertNull($this->redirectFor($this->requestAt($uri)), $uri);
        }
    }

    public function test_a_doubled_slash_never_becomes_an_address_on_another_site(): void
    {
        $this->useShortAddress();

        $this->assertSame('/events/evil.example/x', $this->redirectFor($this->requestAt('/events/public//evil.example/x')));
    }

    public function test_a_root_install_drops_public_too(): void
    {
        config(['app.configured_url' => 'https://example.test/public']);
        Http::fake(['https://example.test/*' => fn (ClientRequest $request) => self::installAnswers($request, '')]);
        SiteAddress::record(SiteAddress::check(), 'server');

        $this->assertSame('/laura', $this->redirectFor($this->requestAt('/public/laura', 'GET', 'text/html', '/public/index.php')));
        $this->assertSame('/evil.example', $this->redirectFor($this->requestAt('/public//evil.example', 'GET', 'text/html', '/public/index.php')));
    }

    public function test_nothing_is_redirected_while_the_short_address_is_not_in_use(): void
    {
        $this->assertNull($this->redirectFor($this->requestAt('/events/public/laura')));

        $this->useShortAddress();
        SiteAddress::switchTo(false);
        $this->assertNull($this->redirectFor($this->requestAt('/events/public/laura')));
    }

    public function test_the_old_front_page_goes_to_sign_in_once_a_home_schedule_was_adopted(): void
    {
        $this->useShortAddress();
        $this->assertSame('/events/', $this->redirectFor($this->requestAt('/events/public/')));

        $this->createRole($this->createOwner(true), 'venue', ['name' => 'Example Hall']);
        $this->assertNotNull(HomeSchedule::adoptIfAlone());

        $this->assertSame('/events/login', $this->redirectFor($this->requestAt('/events/public/')));
        $this->assertSame('/events/login', $this->redirectFor($this->requestAt('/events/public/?x=1')));
        $this->assertSame('/events/laura', $this->redirectFor($this->requestAt('/events/public/laura')));
    }

    // ------------------------------------------------------------------ callbacks registered elsewhere

    public function test_a_sign_in_callback_keeps_the_address_registered_with_the_provider(): void
    {
        $short = $this->requestAt('/events/login', 'GET', 'text/html', '/events/index.php');
        $this->assertSame('/events', $short->getBaseUrl());
        $this->assertSame(
            'https://example.test/events/public/auth/google/callback',
            SiteAddress::registeredUrl('https://example.test/events/auth/google/callback', $short)
        );

        // At the old address, and on an install set up without "/public": as route() built it.
        $long = $this->requestAt('/events/public/login');
        $this->assertSame(
            'https://example.test/events/public/auth/google/callback',
            SiteAddress::registeredUrl('https://example.test/events/public/auth/google/callback', $long)
        );

        config(['app.configured_url' => 'https://example.test/events']);
        $this->assertSame(
            'https://example.test/events/auth/google/callback',
            SiteAddress::registeredUrl('https://example.test/events/auth/google/callback', $short)
        );
    }

    public function test_a_webhook_this_install_registered_is_found_under_either_address(): void
    {
        $this->assertTrue(SiteAddress::samePath('https://example.test/events/public/invoiceninja/webhook/s3cret', '/invoiceninja/webhook/s3cret'));
        $this->assertTrue(SiteAddress::samePath('https://example.test/events/invoiceninja/webhook/s3cret', '/invoiceninja/webhook/s3cret'));
        $this->assertFalse(SiteAddress::samePath('https://example.test/events/invoiceninja/webhook/other', '/invoiceninja/webhook/s3cret'));
        $this->assertFalse(SiteAddress::samePath('', '/invoiceninja/webhook/s3cret'));
    }

    // ------------------------------------------------------------------ the network

    public function test_the_network_is_told_the_address_it_knows_until_it_takes_the_move(): void
    {
        $this->useShortAddress();
        (new SiteAddressServiceProvider($this->app))->boot();
        $federation = app(FederationService::class);

        $this->assertSame(self::LONG, $federation->ownUrl());

        Setting::set(FederationService::ACCEPTS_PUBLIC_MOVE, '1');
        $this->assertSame(self::SHORT, $federation->ownUrl());
    }

    public function test_the_network_adopts_an_address_that_only_dropped_public(): void
    {
        $this->assertTrue(FederationAddressService::droppedPublic('https://example.test/events/public', 'https://example.test/events'));
        $this->assertTrue(FederationAddressService::droppedPublic('https://example.test/public/', 'https://example.test'));
        $this->assertFalse(FederationAddressService::droppedPublic('https://example.test/events/public', 'https://example.test/other'));
        $this->assertFalse(FederationAddressService::droppedPublic('https://example.test/events/public', 'https://evil.example/events'));
        $this->assertFalse(FederationAddressService::droppedPublic('https://example.test/events/public', 'http://example.test/events'));
        $this->assertFalse(FederationAddressService::droppedPublic('https://example.test/events', 'https://example.test'));
    }

    public function test_the_network_takes_the_move_back_to_public_too(): void
    {
        $instance = FederatedInstance::create([
            'instance_id' => (string) Str::uuid(),
            'site_url' => self::SHORT,
            'name' => 'Example',
            'secret' => str_repeat('a', 64),
            'status' => FederatedInstance::STATUS_APPROVED,
        ]);

        app(FederationAddressService::class)->note($instance, self::LONG);

        $this->assertSame(self::LONG, $instance->site_url);
        $this->assertNull($instance->reported_site_url);
    }

    // ------------------------------------------------------------------ the files, not only the app

    public function test_an_address_that_runs_the_app_but_serves_no_files_is_never_used(): void
    {
        // nginx or Caddy with its root on the project folder: every unknown path goes to the app,
        // so whoami proves, but the styles, scripts and pictures are not there.
        $file = fn () => Http::response('<html>Not found</html>', 404);
        $home = fn () => Http::response('<html>home</html>', 200);
        Http::fake([self::SHORT.'/*' => function (ClientRequest $request) use (&$file, &$home) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                str_ends_with($path, SiteAddress::WHOAMI_PATH) => self::installAnswers($request, '/events'),
                str_ends_with($path, SiteAddress::STATIC_PATH) => $file(),
                default => $home(),
            };
        }]);

        $this->assertSame(SiteAddress::NO_FILES, SiteAddress::check());

        // A page the app answers in place of the file is not the file.
        $file = fn () => Http::response('<html>a page</html>', 200);
        $this->assertSame(SiteAddress::NO_FILES, SiteAddress::check());

        // The file served, but the home page refused (a directory with no index file).
        $file = fn () => Http::response(SiteAddress::staticBody(), 200);
        $home = fn () => Http::response('Forbidden', 403);
        $this->assertSame(SiteAddress::NO_FILES, SiteAddress::check());

        $home = fn () => Http::response('', 302, ['Location' => '/events/login']);
        $this->assertSame(SiteAddress::OK, SiteAddress::check());

        SiteAddress::record(SiteAddress::NO_FILES, 'server');
        $this->assertNull(SiteAddress::inUse());
        $this->assertFalse(SiteAddress::proved());
    }

    /**
     * A site's own rule can send "/events/" to "/events/public". Old links are sent the other way
     * once the short address is in use, so the two together were a loop no browser got out of.
     */
    public function test_a_front_page_that_leads_back_to_public_is_never_used(): void
    {
        $to = null;
        Http::fake([self::SHORT.'/*' => function (ClientRequest $request) use (&$to) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            return $to !== null && $path === '/events/'
                ? Http::response('', 301, ['Location' => $to])
                : self::installAnswers($request, '/events');
        }]);

        foreach (['https://example.test/events/public', 'https://example.test/events/public/', '/events/public', '/events/public/?x=1', 'public', './public/'] as $to) {
            $this->assertSame(SiteAddress::NO_FILES, SiteAddress::check(), $to);
        }

        // Sent on to a page of its own, under either address, is an install with no home schedule.
        foreach (['/events/login', 'https://example.test/events/login', '/events/public/login', 'login'] as $to) {
            $this->assertSame(SiteAddress::OK, SiteAddress::check(), $to);
        }

        // An install already caught in the loop is let out by its next check.
        $to = null;
        SiteAddress::record(SiteAddress::check(), 'server');
        $this->assertSame('/events/', $this->redirectFor($this->requestAt('/events/public/')));
        $to = 'https://example.test/events/public';
        SiteAddress::record(SiteAddress::check(), 'server');
        $this->assertNull($this->redirectFor($this->requestAt('/events/public/')));
    }

    public function test_the_admins_browser_must_bring_the_file_back_too(): void
    {
        $this->actingAs($this->createOwner(true));
        $nonce = str_repeat('f6', 16);

        $this->withSession([SiteDefaults::NONCE => $nonce])
            ->postJson(route('site_address.browser_check'), ['sig' => SiteAddress::signature($nonce, '/events'), 'file' => '<html>page</html>', 'home' => 200])
            ->assertOk()->assertJsonPath('result', SiteAddress::NO_FILES)->assertJsonPath('in_use', false);
        $this->assertNull(SiteAddress::inUse());
    }

    public function test_a_schedule_whose_address_is_public_keeps_the_install_on_public(): void
    {
        $this->createRole($this->createOwner(true), 'venue', ['subdomain' => 'public']);
        $this->fakeInstallAnswers();

        SiteAddress::record(SiteAddress::check(), 'server');

        $this->assertNull(SiteAddress::inUse());
        $this->assertSame(SiteAddress::BLOCKED, SiteAddress::state()['result']);
    }

    public function test_old_links_stop_being_sent_on_at_the_first_failed_check(): void
    {
        $this->useShortAddress('server');
        $this->assertSame(self::SHORT, SiteAddress::redirectsOldLinks());

        SiteAddress::record(SiteAddress::TIMEOUT, 'server');
        $this->assertSame(self::SHORT, SiteAddress::inUse());
        $this->assertNull(SiteAddress::redirectsOldLinks());
        $this->assertNull($this->redirectFor($this->requestAt('/events/public/laura')));

        SiteAddress::record(SiteAddress::OK, 'server');
        $this->assertSame(self::SHORT, SiteAddress::redirectsOldLinks());

        // Three timeouts in a row take the proof back, as two wrong answers do.
        foreach (range(1, 3) as $i) {
            SiteAddress::record(SiteAddress::TIMEOUT, 'server');
        }
        $this->assertNull(SiteAddress::inUse());
    }

    public function test_a_callback_behind_an_untrusted_tls_proxy_keeps_its_registered_address(): void
    {
        // The request reads http (a proxy that ends TLS and is not trusted); route() gave https.
        $request = Request::create('http://example.test/events/login', 'GET', [], [], [], [
            'SCRIPT_NAME' => '/events/index.php', 'PHP_SELF' => '/events/index.php',
            'SCRIPT_FILENAME' => '/var/www/events/index.php', 'REQUEST_URI' => '/events/login',
        ]);

        $this->assertSame(
            'https://example.test/events/public/auth/google/callback?x=1',
            SiteAddress::registeredUrl('https://example.test/events/auth/google/callback?x=1', $request)
        );
    }

    // ------------------------------------------------------------------ the admin's browser and switch

    public function test_the_admins_browser_check_proves_it_and_brings_the_card(): void
    {
        $admin = $this->createOwner(true);
        $this->actingAs($admin);
        $nonce = str_repeat('b2', 16);

        $response = $this->withSession([SiteDefaults::NONCE => $nonce])
            ->postJson(route('site_address.browser_check'), ['sig' => SiteAddress::signature($nonce, '/events'), 'file' => SiteAddress::staticBody(), 'home' => 200])
            ->assertOk();

        $this->assertSame(SiteAddress::OK, $response->json('result'));
        $this->assertSame(self::SHORT, SiteAddress::inUse());
        $this->assertStringContainsString(e(__('messages.site_defaults_title_address')), $response->json('card'));
        $this->assertSame('browser', SiteAddress::state()['ok_via']);

        // A right-to-left sentence keeps the address it names in one piece.
        $admin->forceFill(['language_code' => 'he'])->save();
        $nonce = str_repeat('c2', 16);
        $this->assertStringContainsString("\u{2066}example.test/events\u{2069}", $this->withSession([SiteDefaults::NONCE => $nonce])
            ->postJson(route('site_address.browser_check'), ['sig' => SiteAddress::signature($nonce, '/events'), 'file' => SiteAddress::staticBody(), 'home' => 200])
            ->assertOk()->json('message'));
    }

    public function test_the_browser_check_needs_the_nonce_this_session_was_given_once(): void
    {
        $admin = $this->createOwner(true);
        $this->actingAs($admin);
        $nonce = str_repeat('c3', 16);

        $this->postJson(route('site_address.browser_check'), ['sig' => SiteAddress::signature($nonce, '/events')])->assertStatus(422);

        // A signature for another nonce proves nothing.
        $this->withSession([SiteDefaults::NONCE => $nonce])
            ->postJson(route('site_address.browser_check'), ['sig' => SiteAddress::signature(str_repeat('d4', 16), '/events')])
            ->assertOk()->assertJsonPath('result', SiteAddress::OTHER_SITE);
        $this->assertNull(SiteAddress::inUse());

        // Single use: an answer to that nonce again proves nothing (the session holds a new one).
        $this->postJson(route('site_address.browser_check'), ['sig' => SiteAddress::signature($nonce, '/events')])
            ->assertOk()->assertJsonPath('result', SiteAddress::OTHER_SITE);
        $this->assertNull(SiteAddress::inUse());
    }

    public function test_only_an_admin_can_answer_the_check(): void
    {
        $this->actingAs($this->createOwner());
        $nonce = str_repeat('e5', 16);

        $this->withSession([SiteDefaults::NONCE => $nonce])
            ->postJson(route('site_address.browser_check'), ['sig' => SiteAddress::signature($nonce, '/events')])
            ->assertForbidden();
        $this->assertNull(SiteAddress::inUse());
    }

    public function test_the_dashboard_has_the_browser_check_first_and_the_card_after(): void
    {
        $admin = $this->createOwner(true);
        $this->createRole($admin, 'venue', ['name' => 'Example Hall']);
        $this->actingAs($admin);

        // The only schedule is adopted at once, but the card waits for the address to settle.
        $this->get(route('home'))->assertOk()
            ->assertSee('id="site-defaults-slot"', false)
            ->assertSee('/events/api/site-address/whoami', false)
            ->assertDontSee(e(__('messages.site_defaults_title_address')), false)
            ->assertDontSee(e(__('messages.home_schedule_prompt_title', ['name' => 'Example Hall'])), false);
        $this->assertNotNull(HomeSchedule::adopted());

        $this->useShortAddress('server');

        $this->get(route('home'))->assertOk()
            ->assertDontSee('id="site-defaults-slot"', false)
            ->assertSee(e(__('messages.site_defaults_title_address')), false)
            ->assertSee(e(__('messages.site_defaults_both_body', ['short' => 'example.test/events', 'name' => 'Example Hall'])), false)
            ->assertSee(e(__('messages.site_defaults_login', ['login' => 'example.test/events/login'])), false);

        // Got it: gone for this admin, still there for another.
        $this->post(route('site_address.dismiss'))->assertRedirect();
        $this->get(route('home'))->assertOk()->assertDontSee(e(__('messages.site_defaults_title_address')), false);
        $this->assertNotNull(SiteDefaults::card($this->createOwner(true)));
    }

    public function test_the_settings_switch_and_its_card(): void
    {
        $admin = $this->createOwner(true);
        $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($admin);

        $this->useShortAddress();

        $this->post(route('admin.settings.update_site_address'), ['use_short_address' => '0'])->assertRedirect();
        $this->assertNull(SiteAddress::inUse());
        $this->assertSame(SiteAddress::OFF, SiteAddress::state()['status']);

        $this->post(route('admin.settings.update_site_address'), ['use_short_address' => '1'])->assertRedirect();
        $this->assertSame(self::SHORT, SiteAddress::inUse());
    }
}
