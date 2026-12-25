<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\BoostPartnerSettingsController;
use App\Http\Controllers\GoogleCalendarController;
use App\Http\Controllers\GoogleCalendarWebhookController;
use App\Http\Controllers\MicrosoftCalendarController;
use App\Http\Controllers\MicrosoftCalendarWebhookController;
use App\Http\Controllers\StripeController;
use App\Services\Admin\AdminAlertService;
use App\Services\AppUpdateService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\View\FileViewFinder;
use InvalidArgumentException;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\ForcesEnvironment;
use Tests\Feature\Concerns\SkipsCheckoutWalk;
use Tests\TestCase;

/**
 * The selfhost release zip leaves out what only eventschedule.com reads, by the list in
 * .github/release-trim.txt, which .github/workflows/build.yml applies after the asset build and
 * before zipping. Every update downloads the whole zip (493 MB for v1.0.152).
 *
 * What leaving a file out could break, and what holds each:
 *  - a page a selfhost install serves renders a view, or names a picture, that is not there: every
 *    selfhost GET route that needs no data is rendered (as a visitor and as an admin with a
 *    schedule), with a view finder that cannot see the views the zip leaves out and a public folder
 *    without the files it leaves out, and no answer may fail or name one of them;
 *  - a shipped view or class names a left-out view by a path no page above reaches (a mail, a
 *    schedule's own page, a partial behind a condition): no shipped file names one, read from the
 *    source, but the nexus-only files listed below;
 *  - the same for a picture or a folder, read as text.
 */
class ReleaseZipTrimTest extends TestCase
{
    use CreatesScheduleData;
    use ForcesEnvironment;
    use RefreshDatabase;

    private const LIST = '.github/release-trim.txt';

    /**
     * Files that ship and name a left-out view: each is reached on the nexus alone.
     */
    private const NEXUS_ONLY_VIEW_CALLERS = [
        // Its routes are registered inside `if (config('app.is_nexus'))` (routes/web/marketing.php).
        'app/Http/Controllers/ComparisonController.php',
        'app/Http/Controllers/DiscoveryController.php',
        'app/Http/Controllers/DocsController.php',
        'app/Http/Controllers/MarketingController.php',
        // The blog writer's guide excerpts: the blog, its admin pages and its two generators are
        // nexus only (BlogNexusOnlyTest).
        'app/Services/Blog/BlogGuide.php',
    ];

    /**
     * Files that ship and name a left-out file or folder as text, and why that is safe.
     */
    private const NAMES_ALLOWED = [
        // The tools that make the pictures; they run on a developer's machine.
        'app/Console/Commands/GenerateDocScreenshots.php' => 'a tool',
        'app/Console/Commands/GenerateExampleShots.php' => 'a tool',
        'app/Console/Commands/GenerateMarketingScreenshots.php' => 'a tool',
        'app/Console/Commands/GenerateSocialImages.php' => 'a tool',
        // The user guide's contents and pictures: read by the docs pages, nexus-only routes.
        'app/Services/Docs/DocsContents.php' => 'the user guide',
        'app/View/Components/DocsPage.php' => 'the user guide (and is_file() first)',
        'config/docs.php' => 'the user guide',
        'resources/views/components/doc-screenshot.blade.php' => 'the user guide',
        'resources/views/components/marketing/feature-banner.blade.php' => 'a marketing page',
        'resources/views/components/daylight/squares.blade.php' => 'a marketing page',
        'resources/views/components/marketing/example-link.blade.php' => 'a marketing page',
        // The daylight pages' pictures: their views are left out with them.
        'app/View/Marketing/DaylightHome.php' => 'the marketing homepage',
        'app/View/Marketing/UseCasesPage.php' => 'a marketing page',
        'app/View/Marketing/PosterRows.php' => 'a marketing page',
        // The /examples page (MarketingController::demos()).
        'app/Services/Marketing/ExampleSchedules.php' => 'the /examples page',
        // The blog's share pictures and the blog writer (nexus only).
        'app/Models/BlogPost.php' => 'the blog',
        'app/Services/Blog/BlogGuide.php' => 'the blog',
        'resources/views/blog/index.blade.php' => 'the blog',
        'resources/views/blog/show.blade.php' => 'the blog',
        'config/blog_facts.php' => 'the blog (a comment)',
        // A page's own share picture is asked with file_exists() and falls back to home.jpg.
        'resources/views/layouts/marketing.blade.php' => 'file_exists() first',
        // The sitemap's fallback date globs whatever marketing views there are.
        'app/Services/Sitemap/SitemapSections.php' => 'a glob of what exists',
    ];

    /**
     * Controllers whose GET addresses hand the browser to an outside service, or answer one (a
     * sign-in with Google, Stripe Connect, a calendar's consent screen and webhook): they draw no
     * page of ours and ask a vendor SDK with this machine's keys.
     */
    private const OUTSIDE_SERVICES = [
        SocialAuthController::class,
        GoogleCalendarController::class,
        GoogleCalendarWebhookController::class,
        MicrosoftCalendarController::class,
        MicrosoftCalendarWebhookController::class,
        StripeController::class,
        BoostPartnerSettingsController::class,
    ];

    /** @return array{out: list<string>, keep: list<string>} */
    private function trimList(): array
    {
        $list = ['out' => [], 'keep' => []];

        foreach (file(base_path(self::LIST), FILE_IGNORE_NEW_LINES) as $line) {
            if (preg_match('/^([+-]) (\S+)$/', $line, $m)) {
                $list[$m[1] === '-' ? 'out' : 'keep'][] = $m[2];
            } else {
                $this->assertTrue($line === '' || str_starts_with($line, '#'), "a line the build cannot read: [{$line}]");
            }
        }

        return $list;
    }

    /** Whether the zip carries this path (from the repository root): the nearest rule above it decides. */
    private function ships(string $path, ?array $list = null): bool
    {
        $list ??= $this->trimList();
        $best = null;

        foreach (['out' => false, 'keep' => true] as $kind => $ships) {
            foreach ($list[$kind] as $rule) {
                if (($path === $rule || str_starts_with($path, $rule.'/')) && ($best === null || strlen($rule) > strlen($best[0]))) {
                    $best = [$rule, $ships];
                }
            }
        }

        return $best === null ? true : $best[1];
    }

    public function test_the_list_is_one_the_build_can_apply(): void
    {
        $list = $this->trimList();

        // node_modules is not in the checkout the feature tests run in; it is in the build's.
        foreach (array_diff($list['out'], ['node_modules']) as $path) {
            $this->assertFileExists(base_path($path), "{$path} is left out but is not in the repository: a stale line");
        }

        foreach ($list['keep'] as $path) {
            // The build moves each kept path aside with mv, which fails the build if it is missing.
            $this->assertFileExists(base_path($path), "{$path} is kept but is not in the repository");
            $this->assertFalse($this->ships(dirname($path), $list), "{$path} is kept, but nothing above it is left out");
        }

        // What the app cannot run without is never on it.
        foreach (['app', 'bootstrap', 'config', 'database', 'public/build', 'public/index.php', 'resources/lang', 'resources/views/layouts', 'resources/views/errors', 'routes', 'vendor', 'artisan'] as $path) {
            $this->assertTrue($this->ships($path, $list), "{$path} must ship");
        }
    }

    /**
     * The build applies the list after the assets are built (vite reads resources/ and
     * node_modules) and before .github is removed and the zip made, and the zip keeps its name:
     * the updater of every install looks for it (CLAUDE.md, "Raising the PHP minimum").
     */
    public function test_the_build_applies_the_list_before_zipping(): void
    {
        $workflow = (string) file_get_contents(base_path('.github/workflows/build.yml'));

        $keep = strpos($workflow, "sed -n 's/^+ //p' .github/release-trim.txt");
        $out = strpos($workflow, "sed -n 's/^- //p' .github/release-trim.txt | xargs rm -rf");
        $back = strpos($workflow, 'cp -R "$keep/." .');

        $this->assertNotFalse($keep, 'build.yml moves the kept paths aside');
        $this->assertNotFalse($out, 'build.yml removes the paths left out');
        $this->assertNotFalse($back, 'build.yml puts the kept paths back');
        $this->assertTrue($keep < $out && $out < $back, 'aside, remove, back, in that order');
        $this->assertGreaterThan(strpos($workflow, 'npm run build'), $keep, 'after the assets are built');
        $this->assertLessThan(strpos($workflow, 'rm -rf .git .github tests'), $back, 'before the list itself is removed');
        $this->assertLessThan(strpos($workflow, 'zip -r eventschedule.zip .'), $back, 'before the zip');
        $this->assertMatchesRegularExpression('#files: \|\s+eventschedule\.zip\s#', $workflow, 'the zip keeps its name');
    }

    /**
     * No shipped view or class names a view the zip leaves out, by a Blade directive or a call:
     * an @include of one would fail only on the page, the mail or the branch that reaches it.
     */
    public function test_no_shipped_file_names_a_view_the_zip_leaves_out(): void
    {
        $list = $this->trimList();
        $found = [];

        foreach ($this->shippedSources($list) as $relative => $contents) {
            if (in_array($relative, self::NEXUS_ONLY_VIEW_CALLERS, true)) {
                continue;
            }

            // A composer names the view it is for and never loads it.
            if ($relative === 'app/Providers/AppServiceProvider.php') {
                $contents = str_replace("View::composer(['marketing.partials.header', 'marketing.daylight.header']", '', $contents);
            }

            // The marketing layout's other look, head, header and footer, which only the left-out
            // daylight pages ask for: no view that ships may.
            if ($relative === 'resources/views/layouts/marketing.blade.php') {
                $this->assertSame(2, substr_count($contents, "@if (\$look === 'daylight')"));
                $contents = preg_replace("~@include\('marketing\.daylight\.(head|header|footer)'~", '', $contents);
            } elseif (str_starts_with($relative, 'resources/views/')) {
                $this->assertStringNotContainsString('look="daylight"', $contents, $relative);
            }

            foreach ($this->viewsNamedIn($contents) as [$name, $isPrefix]) {
                foreach ($this->leftOutViews($name, $isPrefix, $list) as $path) {
                    $found[] = "{$relative} names {$name} ({$path})";
                }
            }
        }

        $this->assertSame([], $found);
    }

    /** And the parser finds what it looks for, so the test above cannot pass by finding nothing. */
    public function test_the_view_names_are_read_from_every_kind_of_call(): void
    {
        $source = <<<'BLADE'
            @include('marketing.partials.browse-wall', ['a' => 1])
            @includeWhen($x, 'marketing.partials.icon')
            @extends('marketing.compare')
            @includeFirst(['marketing.partials.hero', 'partials.x'])
            {{ view('marketing.pricing')->render() }}
            View::make("marketing.faq");
            $mail->markdown('marketing.docs.' . $page);
            @include('profile.partials.heading', Route::has('marketing.docs.developer.api'))
            BLADE;

        $names = array_map(fn ($found) => $found[0].($found[1] ? '*' : ''), $this->viewsNamedIn($source));

        $this->assertSame([
            'marketing.partials.browse-wall', 'marketing.partials.icon', 'marketing.compare', 'marketing.partials.hero',
            'partials.x', 'marketing.pricing', 'marketing.faq', 'marketing.docs.*', 'profile.partials.heading',
        ], $names);
        $this->assertNotSame([], $this->leftOutViews('marketing.docs.', true, $this->trimList()));
        $this->assertSame([], $this->leftOutViews('marketing.privacy', false, $this->trimList()));
    }

    /**
     * No shipped file names a left-out file or folder as text (a picture's address, a file read
     * from disk), but the nexus-only and tool files above; a stylesheet never loads one either.
     */
    public function test_no_shipped_file_names_a_file_the_zip_leaves_out(): void
    {
        $list = $this->trimList();
        $patterns = [];

        foreach ($list['out'] as $path) {
            if ($path === 'resources/views/marketing') {
                // As text, the folder is read from disk by name (the view names are the test above).
                $patterns[$path] = '#views/marketing\b#';

                continue;
            }

            $name = str_starts_with($path, 'public/') ? substr($path, strlen('public/')) : $path;
            $kept = array_map(
                fn ($keep) => preg_quote(substr($keep, strlen($path) + 1), '#'),
                array_filter($list['keep'], fn ($keep) => str_starts_with($keep, $path.'/'))
            );

            // A one-word folder (videos, node_modules) only as a path, or every "videos" in a
            // sentence would count.
            $end = str_contains($name, '/') ? '(?![\w-])' : '/';
            $patterns[$path] = '#(?<![\w-])'.preg_quote($name, '#').$end.($kept ? '(?!/(?:'.implode('|', $kept).'))' : '').'#';
        }

        $found = [];

        foreach ($this->shippedSources($list, withAssets: true) as $relative => $contents) {
            if (isset(self::NAMES_ALLOWED[$relative])) {
                continue;
            }

            foreach ($patterns as $path => $pattern) {
                if (preg_match($pattern, $contents)) {
                    $found[] = "{$relative} names {$path}";
                }
            }
        }

        // resources/css/app.css names node_modules in a comment about where a rule came from.
        $this->assertSame(['resources/css/app.css names node_modules'], $found);
        $this->assertStringNotContainsString("url('node_modules", (string) file_get_contents(resource_path('css/app.css')));
    }

    /**
     * Every GET page a selfhost install registers that needs no data, as a visitor and as an admin
     * who runs a schedule, rendered with a view finder that cannot see the views the zip leaves
     * out and a public folder without its left-out files, plus the schedule's own page, the
     * bundled legal pages and the 404 page (drawn in the marketing layout).
     */
    public function test_every_selfhost_page_renders_without_what_the_zip_leaves_out(): void
    {
        $this->bootSelfhost();

        try {
            $list = $this->trimList();
            $this->hideLeftOutViews($list);
            $public = $this->publicWithoutLeftOutFiles($list);
            $this->app->usePublicPath($public);

            Http::preventStrayRequests();
            Cache::put(AppUpdateService::CACHE_KEY, (string) config('self-update.version_installed'), 600);
            $this->app->instance(AppUpdateService::class, new class extends AppUpdateService
            {
                use SkipsCheckoutWalk;
            });
            AdminAlertService::flush();

            $this->assertFalse(View::exists('marketing.pricing'), 'the finder hides a left-out view');
            $this->assertTrue(View::exists('marketing.privacy'), 'and finds a kept one');

            $admin = $this->createOwner(true);
            $role = $this->createRole($admin, 'venue', ['subdomain' => 'trimvenue']);
            $this->createEvent($role, ['name' => 'Trim night']);

            $uris = $this->selfhostPageUris();
            $this->assertGreaterThan(150, count($uris), 'the selfhost routes were found');

            $problems = [];
            $drawn = [];
            $check = function (string $uri, string $who) use (&$problems, &$drawn, $list) {
                $response = $this->get($uri);
                $status = $response->getStatusCode();

                if ($status === 200) {
                    $drawn[] = "{$who} {$uri}";
                }

                if ($status >= 500) {
                    $problems[] = "{$who} {$uri}: {$status} ".($response->exception ? $response->exception->getMessage() : '');

                    return;
                }

                foreach ($this->leftOutAddressesIn((string) $response->getContent(), $list) as $address) {
                    $problems[] = "{$who} {$uri}: names {$address}";
                }
            };

            foreach ($uris as $uri) {
                $check($uri, 'visitor');
            }

            $this->get('/privacy')->assertOk()->assertSee('Privacy Policy');
            $this->get('/terms-of-service')->assertOk()->assertSee('Terms of Service');
            $this->get('/this-page-is-not-here/at-all')->assertNotFound()->assertSee('Page not found');
            $check('/trimvenue', 'visitor');

            $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($admin);

            foreach ($uris as $uri) {
                $check($uri, 'admin');
            }

            $check('/trimvenue', 'admin');

            $this->assertSame([], $problems);

            // The admin's pages were drawn, not turned away to a sign-in or a password check.
            foreach (['admin /dashboard', 'admin /admin/dashboard', 'admin /admin/app-update', 'admin /settings', 'admin /trimvenue', 'visitor /trimvenue', 'visitor /login'] as $page) {
                $this->assertContains($page, $drawn);
            }
            $this->assertGreaterThan(60, count($drawn));
        } finally {
            $this->closeTransaction();
        }
    }

    /**
     * The bundled privacy policy and terms are drawn in the marketing layout, whose page-view
     * beacon posts to marketing.visit. That route is the nexus's alone, so on a selfhost install
     * every view of either page posted to an address that answers 405, an error in the visitor's
     * console (found by the v1.0.153 update rehearsal). The layout prints the beacon only where
     * the route it posts to exists.
     */
    public function test_a_bundled_legal_page_posts_nothing_to_a_route_the_install_lacks(): void
    {
        $this->bootSelfhost();

        try {
            $this->assertFalse(Route::has('marketing.visit'), 'a selfhost install has no visit beacon route');

            foreach (['/privacy', '/terms-of-service'] as $uri) {
                $html = (string) $this->get($uri)->assertOk()->getContent();
                // As the layout prints it: @json escapes the slashes.
                $this->assertStringNotContainsString('marketing\\/visit', $html, $uri);
                $this->assertStringNotContainsString('marketing/visit', $html, $uri);
            }
        } finally {
            $this->closeTransaction();
        }
    }

    /** @return list<string> */
    private function selfhostPageUris(): array
    {
        $uris = [];

        foreach (app('router')->getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || $route->getDomain() || str_contains($route->uri(), '{')) {
                continue;
            }

            if (in_array(Str::before($route->getActionName(), '@'), self::OUTSIDE_SERVICES, true)) {
                continue;
            }

            $uris[] = '/'.ltrim($route->uri(), '/');
        }

        return array_values(array_unique($uris));
    }

    /** Set by bootSelfhost(): the next application is built as a plain selfhost install. */
    private bool $asSelfhost = false;

    /**
     * As the framework builds it, but a plain selfhost's two switches are set the moment the
     * configuration is loaded, before a route is registered: forceEnv() alone does not win over
     * a developer's .env holding IS_HOSTED=true (RouteLoadTest's note on the selfhost takedown).
     */
    public function createApplication()
    {
        if (! $this->asSelfhost) {
            return parent::createApplication();
        }

        $app = require Application::inferBasePath().'/bootstrap/app.php';
        $this->traitsUsedByTest = array_flip(class_uses_recursive(static::class));
        $app->afterBootstrapping(LoadConfiguration::class, fn ($app) => $app['config']->set([
            'app.hosted' => false,
            'app.is_nexus' => false,
            // On: the bundled legal pages render here instead of redirecting to eventschedule.com
            // (marketing_url() answers the install's own address in tests), which is what an
            // install whose APP_MARKETING_URL is itself serves.
            'app.is_testing' => true,
        ]));
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    private function bootSelfhost(): void
    {
        $this->leaveTestTransaction();

        $this->forceEnv('IS_HOSTED', 'false');
        $this->forceEnv('IS_NEXUS', 'false');
        $this->asSelfhost = true;
        $this->refreshApplication();
        $this->app['db']->connection()->beginTransaction();

        $this->assertFalse(config('app.hosted'));
        $this->assertFalse(config('app.is_nexus'));
    }

    /** refreshApplication() swapped the database manager: see BlogNexusOnlyTest::closeTransaction(). */
    private function closeTransaction(): void
    {
        $connection = $this->app['db']->connection();

        if ($connection->getPdo() && $connection->getPdo()->inTransaction()) {
            $connection->rollBack();
        }

        $connection->disconnect();
    }

    /** A view finder that answers "not found" for every view file the zip leaves out. */
    private function hideLeftOutViews(array $list): void
    {
        $old = View::getFinder();
        $ships = fn (string $path) => $this->ships(ltrim(str_replace(base_path(), '', $path), '/'), $list);

        $finder = new class(new Filesystem, $old->getPaths(), $old->getExtensions()) extends FileViewFinder
        {
            /** @var \Closure(string): bool */
            public $ships;

            protected function findInPaths($name, $paths)
            {
                $path = parent::findInPaths($name, $paths);

                if (! ($this->ships)($path)) {
                    throw new InvalidArgumentException("View [{$name}] not found.");
                }

                return $path;
            }
        };
        $finder->ships = $ships;

        foreach ($old->getHints() as $namespace => $paths) {
            $finder->replaceNamespace($namespace, $paths);
        }

        View::setFinder($finder);
    }

    /** A public folder of links to the real one's files, without the files the zip leaves out. */
    private function publicWithoutLeftOutFiles(array $list): string
    {
        $root = sys_get_temp_dir().'/release-trim-public-'.getmypid();
        File::deleteDirectory($root);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($root));

        $mirror = function (string $from, string $to) use (&$mirror, $list): void {
            File::ensureDirectoryExists($to);

            foreach (scandir($from) as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }

                $relative = ltrim(str_replace(base_path(), '', $from.'/'.$entry), '/');
                $below = array_filter([...$list['out'], ...$list['keep']], fn ($rule) => str_starts_with($rule, $relative.'/'));

                if (is_dir($from.'/'.$entry) && $below) {
                    $mirror($from.'/'.$entry, $to.'/'.$entry);
                } elseif ($this->ships($relative, $list)) {
                    symlink($from.'/'.$entry, $to.'/'.$entry);
                }
            }
        };
        $mirror(base_path('public'), $root);

        $this->assertFileDoesNotExist($root.'/images/examples');
        $this->assertFileExists($root.'/images/social/home.jpg');
        $this->assertFileDoesNotExist($root.'/images/social/privacy.jpg');

        return $root;
    }

    /** @return list<string> the left-out public paths a page's HTML names */
    private function leftOutAddressesIn(string $html, array $list): array
    {
        $found = [];

        if (preg_match_all('#/(images/[\w./-]+|videos/[\w./-]+)#', $html, $m)) {
            foreach (array_unique($m[1]) as $address) {
                if (! $this->ships('public/'.$address, $list)) {
                    $found[] = $address;
                }
            }
        }

        return $found;
    }

    /**
     * The view names a source passes to a Blade directive or a view call: [name, whether it is
     * only the start of a name, built by concatenation].
     *
     * @return list<array{0: string, 1: bool}>
     */
    private function viewsNamedIn(string $source): array
    {
        $found = [];
        $call = '/(@(?:include(?:If|When|Unless|First)?|extends|each|component)\s*\(|(?<![\w>$:])view\(\s*|View::make\(\s*|->(?:view|markdown|text)\(\s*|View::composer\(\s*|View::exists\(\s*|view\(\)->exists\(\s*)/';

        preg_match_all($call, $source, $calls, PREG_OFFSET_CAPTURE);

        foreach ($calls[0] as [$text, $offset]) {
            $args = substr($source, $offset + strlen($text), 400);

            // includeWhen / includeUnless: the view is the second argument.
            if (preg_match('/^@include(When|Unless)/', $text)) {
                $args = preg_replace('/^[^,]*,\s*/', '', $args);
            }

            if (preg_match('/^\[([^\]]*)\]/', $args, $array)) {
                preg_match_all('/([\'"])([\w.:\/-]+)\1(\s*\.)?/', $array[1], $names, PREG_SET_ORDER);
            } elseif (preg_match('/^([\'"])([\w.:\/-]*)\1(\s*\.)?/', $args, $one)) {
                $names = [$one];
            } else {
                continue;
            }

            foreach ($names as $name) {
                if ($name[2] !== '' && ! str_contains($name[2], '::')) {
                    $found[] = [$name[2], ! empty($name[3])];
                }
            }
        }

        return $found;
    }

    /** @return list<string> the left-out view files a name (or the start of one) stands for */
    private function leftOutViews(string $name, bool $isPrefix, array $list): array
    {
        $views = resource_path('views');
        $relative = 'resources/views/'.str_replace('.', '/', $name);

        if (! $isPrefix) {
            foreach (['.blade.php', '.php'] as $extension) {
                if (is_file(base_path($relative.$extension))) {
                    return $this->ships($relative.$extension, $list) ? [] : [$relative.$extension];
                }
            }

            return [];
        }

        $left = [];
        $folder = dirname(base_path($relative.'x'));

        if (is_dir($folder)) {
            foreach (File::allFiles($folder) as $file) {
                $path = 'resources/views/'.str_replace('\\', '/', substr($file->getPathname(), strlen($views) + 1));

                if (str_starts_with($path, $relative) && ! $this->ships($path, $list)) {
                    $left[] = $path;
                }
            }
        }

        return $left;
    }

    /**
     * The shipped PHP and Blade sources (and, with $withAssets, the scripts and stylesheets the
     * asset build reads), keyed by path from the repository root.
     *
     * @return array<string, string>
     */
    private function shippedSources(array $list, bool $withAssets = false): array
    {
        $sources = [];
        $folders = ['app', 'bootstrap/app.php', 'config', 'routes', 'resources/views'];

        if ($withAssets) {
            array_push($folders, 'resources/js', 'resources/css');
        }

        foreach ($folders as $folder) {
            $files = is_file(base_path($folder)) ? [new \SplFileInfo(base_path($folder))] : File::allFiles(base_path($folder));

            foreach ($files as $file) {
                $relative = ltrim(str_replace(base_path(), '', $file->getPathname()), '/');

                if ($this->ships($relative, $list)) {
                    $sources[$relative] = (string) file_get_contents($file->getPathname());
                }
            }
        }

        return $sources;
    }
}
