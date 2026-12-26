<?php

namespace Tests\Feature;

use App\Services\Growth\SearchConsole;
use App\Services\Marketing\GitHubUtils;
use App\Services\Promotions\MetaAdsService;
use App\Services\Schedules\DigitalOceanService;
use App\Services\Venues\VenueMap;
use App\Services\Wallet\AppleWalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Depends;
use Tests\TestCase;

/**
 * Asserts the test harness itself, the way TestDatabaseSchemaTest does for the schema rules.
 *
 * The host a relative $this->get('/path') reaches and the base domain ResolveCustomDomain
 * compares it against come from two different reads of APP_URL: one at bootstrap
 * (SetRequestForConsole synthesizes the app's request from it, and
 * MakesHttpRequests::prepareUrlForRequest() is trim(url($uri), '/')) and one per request
 * (_base_domain()). .env.example ships APP_URL empty and CI copies it verbatim, so they were
 * 'localhost' and 'eventschedule.test' on the build while being identical on every developer's
 * machine - 18 tests that could only ever fail in CI, and that failed as an opaque 404 with an
 * empty CSRF meta rather than as anything resembling a URL problem.
 *
 * Nothing is pinned here on purpose: this asserts the DEFAULT every other test inherits, so
 * removing phpunit.xml's APP_URL entry or tests/bootstrap.php's $_SERVER mirror fails it. A test
 * that pins app.url for itself must use TestCase::pinAppUrl().
 */
class TestEnvironmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_test_client_reaches_a_host_this_install_answers_on(): void
    {
        $this->assertNotSame(
            '',
            (string) config('app.url'),
            'phpunit.xml must pin APP_URL: .env.example ships it empty and CI copies it verbatim.'
        );

        $host = parse_url(url('/'), PHP_URL_HOST);
        $base = _base_domain();

        // The rule ResolveCustomDomain actually applies, not a stricter one: _base_domain()
        // strips an app./www./blog./demo. prefix, so an APP_URL on one of those subdomains is
        // legitimate and must not fail here.
        $this->assertTrue(
            $host === $base || str_ends_with((string) $host, '.'.$base),
            "A relative \$this->get() reaches {$host}, which ResolveCustomDomain reads as an unknown "
            ."custom domain of {$base} and 404s before the web group runs."
        );

        // The end-to-end proof in one line: a marketing GET that nothing intercepts.
        $this->get('/pricing')->assertOk();
    }

    /**
     * No page render may reach the network.
     *
     * GitHubUtils::getStars() is called by two view composers - layouts.app-admin and
     * marketing.daylight.header - so it sat on the render path of nearly every admin and marketing
     * page. Its hour-long cache makes that one call an hour in production, but CACHE_STORE is
     * `array` here and the container is rebuilt per test method, so the cache never hit and the
     * suite made one live GET to api.github.com per rendered page. Unauthenticated GitHub allows
     * 60 an hour: the run exhausted that almost immediately and every render afterwards blocked
     * for the full timeout(5), turning a ~20s suite into minutes of a process sitting at 0% CPU
     * inside curl_exec - and making it fail outright without a network.
     *
     * The test above renders /pricing, so it was one of the callers.
     *
     * Http::fake() rather than preventStrayRequests(): a fake records what WOULD have been sent,
     * so this fails with the URL in the message instead of an exception from inside a composer.
     * It only sees the Http facade, so a raw curl_exec (GeminiClient and friends) would slip past.
     */
    public function test_no_page_render_reaches_the_network(): void
    {
        Http::fake();

        // The function itself, which is what both composers call.
        $this->assertNull(GitHubUtils::getStars());

        // End to end, on the marketing header composer's own path.
        $this->get('/pricing')->assertOk();

        Http::assertNothingSent();
    }

    /**
     * No fixture may reach Google's Geocoding API, which bills per request.
     *
     * Role's saving hook geocodes any schedule that has an address whenever a backend key is
     * configured, and the suite loads the developer's .env - where the operator's real key
     * lives. With nothing pinning it, every fixture that set a city or a street made a real,
     * billed request: a few hundred per run, on a machine that runs the suite all day, which
     * showed up as a Geocoding bill rather than as a failing test. CI never had a key, so it
     * could not see this either.
     *
     * Nothing is set here on purpose: this asserts the default every other test inherits, so
     * removing phpunit.xml's BACKEND_GOOGLE_KEY entry fails it on any machine that has one. A
     * test that needs the geocode branch sets its own key together with Http::fake().
     */
    public function test_no_fixture_can_reach_the_geocoding_api(): void
    {
        $this->assertSame(
            '',
            (string) config('services.google.backend'),
            'phpunit.xml must pin BACKEND_GOOGLE_KEY empty: with a real key in .env, every schedule '
            .'fixture that has an address is a billed request to Google.'
        );
    }

    /**
     * No test may reach the production app on DigitalOcean.
     *
     * The developer's .env on the machine that deploys the hosted install holds the real API token
     * and app id, and the suite loads that file. Unpinned, DigitalOceanService::isConfigured() was
     * true in every test: ApAdminInsightPagesTest rendered the admin Domains page, which asked
     * DigitalOcean for the production app on every run, and a test that saves a direct-mode
     * custom domain was one missing Http::fake() away from a PUT of that app's spec. CI has no
     * token, so nothing there could show it.
     *
     * Asserted on the default every test inherits, like the geocoding pin above: removing either
     * phpunit.xml entry fails this on any machine that has the real values. A test that needs the
     * service sets its own token together with Http::fake().
     */
    public function test_no_test_can_reach_the_production_app_on_digitalocean(): void
    {
        $this->assertSame('', (string) config('services.digitalocean.api_token'), 'phpunit.xml must pin DO_API_TOKEN empty.');
        $this->assertSame('', (string) config('services.digitalocean.app_id'), 'phpunit.xml must pin DO_APP_ID empty.');
        $this->assertFalse(app(DigitalOceanService::class)->isConfigured());
    }

    /**
     * The platform's real Meta token, ad account and Page live in the deploying machine's .env.
     * Pinned empty, every boost test runs on MetaAdsServiceFake unless it sets its own values
     * with Http::fake(); a boost partner's partner share runs on that same token.
     */
    public function test_no_test_can_reach_the_platforms_meta_ad_account(): void
    {
        foreach (['access_token', 'ad_account_id', 'page_id', 'business_id', 'system_user_id', 'login_config_id'] as $key) {
            $this->assertSame('', (string) config('services.meta.'.$key), 'phpunit.xml must pin META_'.strtoupper($key).' empty.');
        }
        $this->assertFalse(MetaAdsService::isBoostConfigured());
    }

    /**
     * Support chat for selfhost admins is off unless a test turns it on: a developer's .env that
     * switched it on to try it must not change what every page draws in the suite.
     */
    public function test_selfhost_support_chat_is_off_unless_a_test_turns_it_on(): void
    {
        $this->assertFalse((bool) config('app.selfhost_support_chat'), 'phpunit.xml must pin SELFHOST_SUPPORT_CHAT empty.');
    }

    /**
     * No test runs with the developer's real AI key.
     *
     * The suite loads the developer's .env, where GEMINI_API_KEY is a real, billed key, and CI
     * has none. A page that offers AI import draws its form only where a key is set, so
     * CustomFieldEventPageTest passed on a developer's machine and failed on CI for that alone;
     * and a test one Http::fake() short of the parser would have spent real requests on fixtures.
     * Asserted on the default every test inherits: removing the phpunit.xml entry fails this on
     * any machine that has a key. A test that needs the AI branch sets the config itself.
     */
    public function test_no_test_runs_with_the_developers_ai_key(): void
    {
        $this->assertSame('', (string) config('services.google.gemini_key'), 'phpunit.xml must pin GEMINI_API_KEY empty.');
    }

    /**
     * No test signs in to Search Console with the developer's service account, which reads the
     * real site's search data. Mutation: drop the phpunit.xml entry on a machine with a key.
     */
    public function test_no_test_reads_search_console_with_the_developers_key(): void
    {
        $this->assertSame('', (string) config('services.search_console.credentials'), 'phpunit.xml must pin SEARCH_CONSOLE_CREDENTIALS empty.');
        $this->assertFalse(app(SearchConsole::class)->configured());
    }

    /**
     * No ticket page here draws an Apple Wallet button from the developer's own Pass Type ID
     * certificate, which CI never has. Mutation: drop the phpunit.xml entries on a machine with one.
     */
    public function test_no_test_signs_apple_wallet_passes_with_the_developers_certificate(): void
    {
        $this->assertSame('', (string) config('services.apple.wallet_certificate'), 'phpunit.xml must pin APPLE_WALLET_CERTIFICATE empty.');
        $this->assertSame('', (string) config('services.apple.wallet_pass_type_id'), 'phpunit.xml must pin APPLE_WALLET_PASS_TYPE_ID empty.');
        $this->assertFalse(AppleWalletService::isConfigured());
    }

    /**
     * The other half of the harness that only CI can disprove.
     *
     * public/build is gitignored and .github/workflows/test.yml never builds assets, so the real
     * Vite throws ViteManifestNotFoundException on CI and every page rendering a layout 500s.
     * TestCase stubs Vite out for that reason - but withoutVite() swaps into the CURRENT container,
     * so an app rebuilt mid-test drops the stub. TestCase::refreshApplication() re-applies it; this
     * fails if that override is ever removed.
     *
     * Asserting on the rendered output rather than the bound class makes it a real guard on both
     * sides: with a manifest present the real Vite returns tags, and without one it throws.
     */
    public function test_the_vite_stub_survives_an_application_refresh(): void
    {
        $this->refreshApplication();

        $this->assertSame(
            '',
            (string) app(Vite::class)(['resources/js/app.js']),
            'refreshApplication() dropped the withoutVite() stub, so every @vite page 500s on CI.'
        );
    }

    /**
     * A time limit set while handling a request lasts for the rest of the test run.
     *
     * A web request gets a fresh max_execution_time each time. A test runs its requests inside the
     * PHPUnit process, so the limit a controller sets stays in force after the test ends. It also
     * starts a new timer. AppController::translateData() calls set_time_limit(900), and
     * CronEndpointSecurityTest calls that route with the real secret. CI ran for 900 more
     * seconds of CPU time with nothing resetting the limit, then died with "Maximum execution
     * time of 900 seconds exceeded" in a test that had nothing to do with it (at the time,
     * PaymentGatewayRegistryTest). The CLI runs with no limit, and TestCase::tearDown() goes
     * back to that after every test.
     *
     * The test that follows this one is the check. This one plays the controller.
     */
    public function test_a_request_sets_a_time_limit(): void
    {
        set_time_limit(900);

        $this->assertSame('900', (string) ini_get('max_execution_time'));
    }

    #[Depends('test_a_request_sets_a_time_limit')]
    public function test_a_time_limit_a_request_set_ends_with_its_test(): void
    {
        $this->assertSame(
            '0',
            (string) ini_get('max_execution_time'),
            'The time limit the previous test set is still in force. TestCase::tearDown() must call '
            .'set_time_limit(0), or the suite dies a fixed number of CPU seconds after the latest test '
            .'that reached a set_time_limit() call, in whatever test is running at that moment.'
        );
    }

    /**
     * As for Google's Geocoding API above, for the venue map's address search. It is free, and it blocks a client that
     * asks too often or repeats itself: with the operator's own MAP_GEOCODER_URL live, every test
     * that draws a venue map would send its fixtures' addresses there. Empty is also what an
     * install without a venue map looks like, so no other test meets the feature by accident.
     */
    public function test_no_fixture_can_reach_the_venue_maps_address_search(): void
    {
        $this->assertSame('', (string) config('services.map.geocoder_url'), 'phpunit.xml must pin MAP_GEOCODER_URL empty.');
        $this->assertSame('', (string) config('services.map.tile_url'), 'phpunit.xml must pin MAP_TILE_URL empty.');
        $this->assertFalse(VenueMap::available());
    }

    /**
     * The third harness split only CI could disprove, and the one that hid longest.
     *
     * preg_match() returns FALSE - not 0 - when PCRE runs out of JIT stack, and
     * `if (! preg_match(...))` at the call site reads that as "no match". So one unsound pattern
     * over a rendered page reports the PAGE as wrong, for every value the caller was checking at
     * once. assertMatchesRegularExpression() is equally blind.
     *
     * Which limit trips depends on pcre.jit - an ini setting neither this repo nor .env controls.
     * CI runs PHP's default of 1, whose JIT stack is 32KB; a developer machine may ship 0, which
     * tolerates a scan span roughly three times larger. FederationSettingsCardTest was green on
     * every local configuration anyone tried and red on every CI run for exactly that reason, twice.
     *
     * Pinned to CI's value, not to 0: 0 would turn the build green by hiding such a pattern rather
     * than failing it, and would leave the same cliff for the next page that grows. The full suite
     * passes with it on, so nothing else depends on the looser limit.
     */
    public function test_pcre_runs_with_the_build_machines_limits(): void
    {
        $this->assertSame(
            '1',
            (string) ini_get('pcre.jit'),
            'phpunit.xml must pin pcre.jit=1: without it a regex that exhausts PCRE passes here and '
            .'fails only on CI, reporting the page as wrong rather than the pattern. '
            .'See TestCase::pregMatchOrFail().'
        );
    }

    /**
     * The suite fits in memory_limit only because opcache is on for the CLI.
     *
     * Every test boots a fresh app, which re-requires routes/web.php. Without opcache PHP keeps
     * part of every closure it compiles for the rest of the process, so its ~450 route closures
     * leak ~130KB per test, even for a test with an empty body. Over ~5,000 tests that crossed 1G,
     * and the run died near the end with an OOM "in routes/web.php", which names where the last
     * allocation happened rather than anything that leaked. With opcache on, the leak is zero.
     *
     * opcache.enable_cli is PHP_INI_SYSTEM, so phpunit.xml cannot pin it the way it pins pcre.jit
     * above; it comes from setup-php's ini-values in .github/workflows/test.yml. Asserted only on
     * CI, where that is the one place it can come from - locally it is a php.ini setting (see
     * CLAUDE.md), and tests/bootstrap.php warns when it is off.
     */
    public function test_opcache_is_on_for_the_cli_on_ci(): void
    {
        if (getenv('GITHUB_ACTIONS') !== 'true') {
            $this->markTestSkipped('Asserted on CI only: locally opcache.enable_cli is a php.ini setting.');
        }

        $status = function_exists('opcache_get_status') ? opcache_get_status(false) : false;

        $this->assertTrue(
            filter_var(ini_get('opcache.enable_cli'), FILTER_VALIDATE_BOOLEAN)
                && is_array($status) && ! empty($status['opcache_enabled']),
            'The test job must run with opcache.enable_cli=1 (setup-php ini-values in '
            .'.github/workflows/test.yml). Without it every app boot leaks the compiled '
            .'routes/web.php closures and the full suite runs out of memory near the end.'
        );
    }

    /**
     * On is not enough: opcache needs room for the whole suite.
     *
     * Once it fills, it keeps what it holds and caches nothing more, without a word, and every
     * file first required after that is compiled again each time it is required: the leak the
     * test above is about, by a quieter road. PHPUnit loads every test file before it runs one,
     * and in 2026-10 those alone took 104 MB of the default 128. routes/web.php stopped fitting on
     * CI and the run died at about test 5,150, long before this file's turn, with an OOM "in
     * resources/lang/en/messages.php", which is why this cannot wait for the cache to be full: it
     * fails at three quarters, while there is still room, and that is the day to raise
     * opcache.memory_consumption in .github/workflows/test.yml. By this point in a run nearly
     * everything the suite loads has been loaded (209 of 512 MB when this was written).
     * tests/bootstrap.php prints a line at the end of any run whose cache did fill.
     */
    public function test_opcache_has_room_for_the_whole_suite_on_ci(): void
    {
        if (getenv('GITHUB_ACTIONS') !== 'true') {
            $this->markTestSkipped('Asserted on CI only: locally the sizes are php.ini settings, and tests/bootstrap.php says when they ran out.');
        }

        $status = function_exists('opcache_get_status') ? opcache_get_status(false) : false;
        $this->assertIsArray($status, 'opcache is not answering: see the test above.');

        $memory = $status['memory_usage'];
        $total = $memory['used_memory'] + $memory['free_memory'] + $memory['wasted_memory'];
        $taken = $memory['used_memory'] + $memory['wasted_memory'];
        $advice = 'Raise opcache.memory_consumption (and opcache.interned_strings_buffer with it) in '
            .'setup-php\'s ini-values in .github/workflows/test.yml. A full opcache stops caching, '
            .'every app boot then compiles its files again, and the suite runs out of memory.';

        $this->assertFalse($status['cache_full'], 'opcache has filled up. '.$advice);
        $this->assertLessThan(
            0.75,
            $taken / $total,
            sprintf('opcache is %d%% full (%d of %d MB). ', round(100 * $taken / $total), $taken / 1048576, $total / 1048576).$advice
        );
    }
}
