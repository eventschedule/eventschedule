<?php

namespace Tests;

use App\Models\CustomDomainSetting;
use App\Models\LegalDocument;
use App\Services\Admin\AdminAlertService;
use App\Services\Growth\ActiveDays;
use App\Services\Plans\PlatformCurrency;
use App\Services\Plans\PlatformPricing;
use App\Services\Scheduler\ScheduledTaskRecorder;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\QueryGuard;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        // Must run BEFORE parent::setUp(): booting the app fires RefreshDatabase
        // (migrate:fresh), which would wipe whatever database is configured.
        // Accepts the per-session schema tests/bootstrap.php hands out
        // (eventschedule_test_<token>); the dev database still fails. The predicate
        // lives in TestDatabase so TestDatabaseSchemaTest can pin it.
        if (! TestDatabase::isDedicatedTestSchema((string) getenv('DB_DATABASE'))) {
            self::fail('Refusing to run: DB_DATABASE must be a dedicated *_test database (see phpunit.xml and tests/bootstrap.php). Got: '.getenv('DB_DATABASE'));
        }

        parent::setUp();

        // RefreshDatabase makes a manager of its own for the test and tells only the connections it
        // opens a transaction on. A test that commits for real (connectionsToTransact is empty) and ran
        // first in its process was left on the one its migrations had used, and what had waited for the
        // commit of a transaction MySQL ended was then done as well as what the second try asked for.
        if (method_exists($this, 'connectionsToTransact') && $this->connectionsToTransact() === []) {
            DB::connection()->setTransactionManager($this->app->make('db.transactions'));
        }

        // Its counts are memoized for the request; tests share a process, so a
        // previous test's totals would otherwise carry over.
        AdminAlertService::flush();

        // Whether its tables exist is memoized per process, and a test may drop one to prove the
        // app survives without it.
        ActiveDays::flush();

        // Same reasoning, and the same trap: these two resolve once per process and are NOT
        // reset by RefreshDatabase. A test that config()s an amount or a currency and then
        // asserts on rendered output would silently read whatever an earlier test warmed - so
        // the failure lands in an innocent file and only shows up in some orderings.
        PlatformCurrency::flush();
        PlatformPricing::flush();

        // And this one: which legal documents the operator has written, memoized per process. A
        // test that writes one and removes it with a query (no model event, so no flush) left
        // every later test in the run believing /privacy was an operator document, which then
        // rendered as an empty page instead of the built-in policy.
        LegalDocument::flush();

        // Memoizes whether scheduled_task_runs exists; RefreshDatabase rebuilds the schema under it.
        ScheduledTaskRecorder::flush();

        // Which schedules made their subdomain the main address, read once per request.
        CustomDomainSetting::flush();

        // N+1 queries, counted in everything this test runs (tests/Support/QueryGuard.php). The
        // handler only records: its return value is ignored and the relation still loads
        // (HasAttributes::getRelationValue), so the app behaves exactly as it does without it.
        Model::preventLazyLoading();
        Model::handleLazyLoadingViolationUsing(static fn (Model $model, string $relation) => QueryGuard::lazyLoad($model, $relation));
        QueryGuard::beginTest(static::class.'::'.$this->name());
    }

    protected function tearDown(): void
    {
        // What the test body, a command or a job found outside a request. A request's findings
        // fail at the request itself (call() below).
        $found = QueryGuard::endTest();

        // A controller's set_time_limit() is meant for one web request, but here it lasts as long as
        // the PHPUnit process and starts a new timer. /translate_data sets 900 seconds, and CI died
        // that many CPU seconds later in an unrelated test. Go back to the CLI's default of no limit.
        // TestEnvironmentTest fails if this is removed.
        set_time_limit(0);

        parent::tearDown();

        if ($found && QueryGuard::enforcing() && $this->status()->isSuccess()) {
            $this->fail(QueryGuard::describe($found));
        }
    }

    /**
     * Every HTTP request a test makes, measured on its own by QueryGuard.
     *
     * A stack, not one recorder: followingRedirects() calls get() from inside parent::call(), and a
     * test without exception handling throws out of it, so the scope is closed in `finally` or the
     * test's own assertions would be counted as the request's. A streamed response does its work
     * when its content is read, which a test does after this returns, so it is read here, inside
     * the request (TestResponse keeps the content for the test's own read).
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $from = count(QueryGuard::pending());
        $id = QueryGuard::push('request', $method.' '.$uri);

        try {
            $response = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);

            $route = $response->baseRequest?->route();
            if ($route instanceof Route) {
                QueryGuard::requested($route->getName(), $route);
                QueryGuard::relabel($id, $method.' '.($route->getName() ?: '/'.ltrim($route->uri(), '/')));
            }

            if ($response->baseResponse instanceof StreamedResponse) {
                $this->readStreamInsideRequest($response);
            }
        } finally {
            QueryGuard::pop($id);
        }

        if (QueryGuard::enforcing() && ($found = QueryGuard::takePendingSince($from))) {
            $this->fail(QueryGuard::describe($found));
        }

        return $response;
    }

    /**
     * Assert a request asks the database no more as the data behind it grows: the N+1 check.
     *
     * $grow(int $n) brings the fixture up to $n of everything the page lists; $request() makes the
     * request (and asserts what it must). Each measured request is cold: the userRoles singleton,
     * the cache and the signed-in user are dropped first, because a warm request inherits
     * relations and cached values that hide exactly the growth this measures. One unmeasured
     * request first warms what lives for the whole process, so both sizes start equal.
     *
     * @param  array{0: int, 1: int}  $sizes  both below any cap the page puts on a list
     * @return array{0: int, 1: int} the two counts
     */
    protected function assertQueriesDoNotGrow(callable $grow, callable $request, array $sizes = [2, 5], int $slack = 0, ?int $budget = null, string $label = ''): array
    {
        [$small, $large] = $sizes;

        $grow($small);
        $request();
        [$smallCount, $smallSql] = $this->countQueries($request, $label);

        $grow($large);
        [$largeCount, $largeSql] = $this->countQueries($request, $label);

        $grew = [];
        foreach ($largeSql as $sql => $count) {
            $more = $count - ($smallSql[$sql] ?? 0);
            if ($more > 0) {
                $grew[$sql] = $more;
            }
        }
        arsort($grew);
        $why = '';
        foreach (array_slice($grew, 0, 5, true) as $sql => $more) {
            $why .= "\n  +{$more}  ".mb_strimwidth($sql, 0, 240, '...');
        }

        $this->assertLessThanOrEqual(
            $smallCount + $slack,
            $largeCount,
            trim("{$label} asks more as the data grows: {$smallCount} queries for {$small} of everything, {$largeCount} for {$large}.")
                ."\nThe queries that grew:{$why}"
                ."\nEager load what the page reads per row, or count it in one query.",
        );

        if ($budget !== null) {
            $this->assertLessThanOrEqual($budget, $largeCount, trim("{$label} ran {$largeCount} queries, over its budget of {$budget}.")
                .' If the new ones are needed, raise the budget beside the page in the same change and say why in the commit.');
        }

        return [$smallCount, $largeCount];
    }

    /** @return array{0: int, 1: array<string, int>} */
    private static function isSetupCommand(string $command): bool
    {
        return (bool) preg_match('/^(migrate|db:|schema:)/', $command);
    }

    /**
     * Artisan command name => class, read once per process.
     *
     * @return array<string, class-string>
     */
    private static function commandClasses(Application $app): array
    {
        static $classes = null;

        return $classes ??= array_map(fn (object $command): string => $command::class, $app[ConsoleKernel::class]->all());
    }

    /**
     * One cold run, counted, inside a QueryGuard `measure` scope: what the test calls directly
     * (an Action, a job, a command) is held to the guard's rules too.
     */
    private function countQueries(callable $request, string $label = ''): array
    {
        $this->app->forgetInstance('userRoles');
        Cache::flush();
        Auth::forgetGuards();

        $sql = [];
        $total = 0;
        $listening = true;
        DB::listen(function ($query) use (&$sql, &$total, &$listening) {
            if ($listening) {
                $total++;
                $key = QueryGuard::normalize($query->sql);
                $sql[$key] = ($sql[$key] ?? 0) + 1;
            }
        });

        $id = QueryGuard::push('measure', 'measure '.($label !== '' ? $label : static::class));

        try {
            $request();
        } finally {
            $listening = false;
            QueryGuard::pop($id);
        }

        return [$total, $sql];
    }

    private function readStreamInsideRequest(TestResponse $response): void
    {
        $level = ob_get_level();

        try {
            $response->streamedContent();
        } catch (\Throwable) {
            // Leave a stream that throws to the test that reads it.
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            \Closure::bind(fn () => $this->streamedContent = null, $response, TestResponse::class)();
        }
    }

    /**
     * Rebuild the application, keeping the Vite stub in place.
     *
     * withoutVite() swaps its stub into the CURRENT container, and refreshApplication() builds a
     * brand new one, so a test that rebuilds the app mid-body silently gets the real Vite back.
     * That is invisible locally, where public/build/manifest.json exists, and a bare 500 on CI,
     * where public/build is gitignored and the workflow never builds assets - which is the whole
     * reason withoutVite() is here at all. RouteLoadTest rebuilds the app to register the hosted
     * subdomain routes, and the guest page it then requests renders @vite through
     * layouts/app.blade.php.
     *
     * Applying it here rather than in setUp() covers both: Laravel's setUpTheTestEnvironment()
     * calls this whenever $this->app is unset, which is every fresh test.
     */
    /**
     * How many times this process has rebuilt the schema (RefreshDatabase's migrate:fresh). Once
     * per run is the cost of a run; each one after that is about 36 seconds on CI, which is what
     * ForcedEnvironmentKeepsTheSchemaTest holds the forced-environment tests to.
     */
    public static int $schemaBuilds = 0;

    public static function strictHttp(): bool
    {
        return (string) ($_SERVER['TEST_STRICT_HTTP'] ?? $_ENV['TEST_STRICT_HTTP'] ?? getenv('TEST_STRICT_HTTP') ?: '') === '1';
    }

    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        $this->withoutVite();

        // With TEST_STRICT_HTTP=1 every outgoing request a test has not faked fails it, the way the
        // Ap*PagesTest files already ask for (docs/REFACTOR_PLAN.md, S0.8). Here and not in setUp()
        // because the Http factory belongs to one container. Off by default until a whole run with
        // it on has shown which tests still reach out; StrictHttpTest holds the switch.
        if (self::strictHttp()) {
            Http::preventStrayRequests();
        }

        // Here and not in setUp(): a test that rebuilds the app mid-body (ForcesEnvironment) gets a
        // new event dispatcher, and a listener on the old one would hear nothing after that.
        // Laravel raises CommandStarting and CommandFinished in tests only when asked to; without
        // them every command would run in the test's own scope, where no rule applies.
        $this->app[ConsoleKernel::class]->rerouteSymfonyCommandEvents();

        // Each scope knows what it runs (its controller, job or command), so a finding keeps it
        // even when the stack no longer shows it: a returned view renders after the controller.
        $events = $this->app['events'];
        $events->listen(QueryExecuted::class, [QueryGuard::class, 'query']);
        $events->listen(RouteMatched::class, fn (RouteMatched $e) => QueryGuard::routeMatched($e->route));
        $events->listen(JobProcessing::class, function (JobProcessing $e): void {
            $name = $e->job->resolveName();
            $class = Str::before($name, '@');
            QueryGuard::push('job', 'job '.$name, class_exists($class) ? QueryGuard::fileOf($class) : null);
        });
        $events->listen(JobProcessed::class, fn () => QueryGuard::popKind('job'));
        $events->listen(JobExceptionOccurred::class, fn () => QueryGuard::popKind('job'));
        // The database's own commands (RefreshDatabase's migrate:fresh) are the test's setup, not
        // the app at work: their scope is held to no rule.
        $events->listen(CommandStarting::class, function (CommandStarting $e): void {
            $command = (string) $e->command;
            if ($command === 'migrate:fresh') {
                self::$schemaBuilds++;
            }
            $class = self::commandClasses($this->app)[$command] ?? null;
            QueryGuard::push(self::isSetupCommand($command) ? 'setup' : 'command', 'artisan '.$command, $class !== null ? QueryGuard::fileOf($class) : null);
        });
        $events->listen(CommandFinished::class, fn (CommandFinished $e) => QueryGuard::popKind(self::isSetupCommand((string) $e->command) ? 'setup' : 'command'));
        QueryGuard::rememberRoutes($this->app['router']->getRoutes());
        QueryGuard::compiledViewsAt((string) config('view.compiled'));
    }

    /**
     * Point the app at a URL, for a test that needs a specific base domain.
     *
     * config(['app.url' => ...]) on its own is a trap. Laravel's SetRequestForConsole synthesized
     * the app's request from APP_URL when the app booted, and MakesHttpRequests::prepareUrlForRequest()
     * is trim(url($uri), '/'), so the host a relative $this->get('/path') reaches was fixed before
     * the test body ran. Moving app.url alone therefore moves _base_domain() and leaves that host
     * behind, and with IS_HOSTED=true ResolveCustomDomain reads the mismatch as an unknown custom
     * domain and aborts 404 before the session middleware ever runs. Locally the pin is usually a
     * no-op (it matches .env) so the split only ever showed up on CI.
     *
     * Forcing the root as well keeps the two halves in step. The alternative is to drive absolute
     * URLs ($this->get('https://host/path')), which is what SitemapTest and HostedLoginRedirectTest do.
     *
     * This moves the HOST only. AppServiceProvider forces the https scheme whenever app.env is not
     * 'local', and phpunit pins it to 'testing', so passing an http:// URL here still generates
     * https:// links - pass one to config() directly if the scheme is what a test is pinning.
     */
    protected function pinAppUrl(string $url): void
    {
        config(['app.url' => $url]);
        URL::forceRootUrl($url);
    }

    /**
     * preg_match(), with a PCRE error reported as a PCRE error.
     *
     * preg_match() returns FALSE - not 0 - when it runs out of JIT stack, backtracks or recursion,
     * and `if (! preg_match(...))` at the call site cannot tell the two apart. So an unsound
     * pattern over a rendered page does not report itself: it reports the PAGE as wrong, for every
     * value the caller was checking at once.
     *
     * That is not hypothetical here. FederationSettingsCardTest matched `<li[^>]*>` against a whole
     * admin page; `<li[^>]*>` also matches `<link ...>`, of which layouts/app.blade.php alone
     * renders five in <head>, and the first real `</li>` is in the nav on the far side of tens of
     * KB of inline <style>. The scan blew the limit, preg_match() returned false, and all three
     * reported as carrying the wrong badge - including one whose state is a single
     * `if ($event->federated_at)` and could not have been wrong.
     *
     * It survived two rounds of debugging because the limit that trips is pcre.jit's 32KB stack,
     * and pcre.jit is an ini setting, not anything the repo or .env controls: CI runs PHP's default
     * of 1, a dev machine may ship 0, and 0 tolerates a span roughly three times larger. phpunit.xml
     * now pins it so both agree - but prefer parsing over a big regex, and use this when a regex is
     * genuinely the right tool.
     */
    protected function pregMatchOrFail(string $pattern, string $subject, string $context = ''): bool
    {
        $result = preg_match($pattern, $subject);

        $this->assertNotFalse($result, trim($context.' PCRE error: '.preg_last_error_msg()
            .' - the pattern is unsound for a subject this size ('.strlen($subject)
            .' bytes). The subject is not necessarily wrong.'));

        return (bool) $result;
    }
}
