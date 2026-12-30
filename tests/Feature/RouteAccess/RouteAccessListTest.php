<?php

namespace Tests\Feature\RouteAccess;

use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Support\Facades\Process;
use Tests\Support\RouteAccess\RouteTable;
use Tests\TestCase;

/**
 * Every route that changes something, every page behind a sign-in and every page opened by a secret in
 * its address stands in tests/route-access.php with who may use it, on every kind of install; and
 * whoever is not "anyone" is walked by one of the classes beside this one (RouteAccessTestCase).
 */
class RouteAccessListTest extends TestCase
{
    /** Routes of packages, and of the tests themselves. */
    private const NOT_OURS = '~^(_|livewire|sanctum|telescope|storage/)~';

    /** The three installs whose route tables differ. The tests' own is the one the walk asks. */
    private const INSTALLS = [
        'tests' => [],
        'hosted' => ['IS_HOSTED' => 'true', 'IS_NEXUS' => 'true', 'APP_TESTING' => 'false'],
        'selfhost' => ['IS_HOSTED' => 'false', 'IS_NEXUS' => 'false', 'APP_TESTING' => 'false'],
    ];

    /** @var array<string, list<array{method: string, uri: string, domain: ?string, middleware: list<string>}>> */
    private static array $tables = [];

    public function test_every_route_that_wants_a_word_has_one(): void
    {
        // A POST that only asks (a preview, a check) stands among the reads.
        $listed = RouteTable::listed();
        $listed = $listed['reads'] + $listed['writes'];
        $missing = [];

        foreach (self::INSTALLS as $install => $env) {
            foreach ($this->table($install) as $route) {
                $key = $this->key($route);

                if ($this->wantsAWord($route) && ! isset($listed[$key])) {
                    $missing[$key][] = $install;
                }
            }
        }

        $this->assertSame([], $missing, "Not in tests/route-access.php. Say there in one word who may use each, and ask it in the area it belongs to (tests/Feature/RouteAccess).\n".print_r($missing, true));
    }

    public function test_every_route_of_the_list_is_still_there(): void
    {
        $there = [];
        foreach (array_keys(self::INSTALLS) as $install) {
            $there += array_flip(array_map($this->key(...), $this->table($install)));
        }

        $listed = RouteTable::listed();
        $this->assertSame([], array_values(array_diff(array_keys($listed['writes'] + $listed['reads']), array_keys($there))), 'Listed, and no route any more: take these out.');
        $this->assertSame([], array_keys(array_intersect_key($listed['writes'], $listed['reads'])), 'Listed twice.');
    }

    /** Behind /admin there is one rule, and it is the middleware's: only who runs the install. */
    public function test_every_admin_route_is_the_operators(): void
    {
        $open = $seen = [];

        foreach (array_keys(self::INSTALLS) as $install) {
            foreach ($this->table($install) as $route) {
                if (! $this->isAdmins($route)) {
                    continue;
                }

                $seen[$install] = ($seen[$install] ?? 0) + 1;
                $key = $this->key($route);

                if (! in_array(EnsureUserIsAdmin::class, $route['middleware'], true) && RouteTable::word($key, orElse: '') !== 'operator') {
                    $open[$key] = $install;
                }
            }
        }

        $this->assertSame([], $open, 'Under /admin and not held to the operator.');
        $this->assertGreaterThan(50, min($seen), 'The admin pages were not found, so nothing was checked.');
    }

    public function test_whoever_is_not_anyone_is_walked(): void
    {
        $listed = RouteTable::listed();
        $asked = [];

        foreach (glob(__DIR__.'/*RoutesTest.php') as $file) {
            $class = __NAMESPACE__.'\\'.basename($file, '.php');
            foreach (array_keys($class::asks()) as $key) {
                $asked[explode(' #', $key)[0]][basename($file, '.php')] = true;
            }
        }

        $wanted = array_filter($listed['writes'] + $listed['reads'], fn (string $says): bool => ! str_starts_with($says, 'anyone'));
        $this->assertSame([], array_values(array_diff(array_keys($wanted), array_keys($asked))), 'Listed with who may use it, and asked by no class: add an ask.');
        $this->assertSame([], array_values(array_diff(array_keys($asked), array_keys($wanted))), 'Asked, and not in the list (or there as "anyone").');
        $this->assertSame([], array_filter($asked, fn (array $by): bool => count($by) > 1), 'Asked in two areas.');
    }

    public function test_an_open_door_says_why(): void
    {
        foreach (RouteTable::listed()['writes'] + RouteTable::listed()['reads'] as $key => $says) {
            [$word, $why] = explode(':', $says, 2) + [1 => ''];
            $this->assertContains($word, ['owner', 'editor', 'member', 'self', 'link', 'operator', 'anyone'], $key);

            if ($word === 'anyone') {
                $this->assertNotSame('', trim($why), "{$key} is open to anyone: say what it does for somebody who is nobody here.");
            }

            preg_match_all('/\b[A-Z]\w+Test\b/', $why, $tests);
            foreach ($tests[0] as $test) {
                $this->assertNotEmpty(array_merge(glob(__DIR__."/../{$test}.php"), glob(__DIR__."/../*/{$test}.php")), "{$key} names {$test}, which is no test.");
            }
        }
    }

    private function wantsAWord(array $route): bool
    {
        if (preg_match(self::NOT_OURS, $route['uri']) || ($this->isAdmins($route) && in_array(EnsureUserIsAdmin::class, $route['middleware'], true))) {
            return false;
        }

        return ! str_starts_with($this->key($route), 'GET ')
            || in_array(Authenticate::class, $route['middleware'], true)
            || preg_match('~\{(secret|token|signature)\??\}~', $route['uri']) === 1;
    }

    private function isAdmins(array $route): bool
    {
        return preg_match('~^admin(/|$)~', $route['uri']) === 1;
    }

    /** On hosted a schedule's pages are on its own host, and named here as everywhere else. */
    private function key(array $route): string
    {
        return RouteTable::key($route['method'], (str_contains((string) $route['domain'], '{subdomain}') ? '{subdomain}/' : '').ltrim($route['uri'], '/'));
    }

    /** A route table is fixed when the app boots, so another install's is read from another process. */
    private function table(string $install): array
    {
        if (isset(self::$tables[$install])) {
            return self::$tables[$install];
        }

        if ($install === 'tests') {
            $routes = array_map(fn ($route): array => [
                'method' => implode('|', $route->methods()), 'uri' => $route->uri(), 'domain' => $route->getDomain(),
                'middleware' => app('router')->gatherRouteMiddleware($route),
            ], app('router')->getRoutes()->getRoutes());
        } else {
            $result = Process::path(base_path())->env(self::INSTALLS[$install])->run([PHP_BINARY, 'artisan', 'route:list', '--json']);
            $this->assertTrue($result->successful(), "route:list failed for {$install}: ".$result->errorOutput());
            $routes = json_decode($result->output(), true) ?: [];
        }

        foreach ($routes as &$route) {
            // "Illuminate\Routing\Middleware\ThrottleRequests:5,1" is that middleware.
            $route['middleware'] = array_map(fn ($name): string => explode(':', is_string($name) ? $name : 'closure', 2)[0], $route['middleware']);
        }

        $this->assertGreaterThan(500, count($routes), "The route table of {$install} was not read.");

        return self::$tables[$install] = $routes;
    }
}
