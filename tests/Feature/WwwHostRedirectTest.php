<?php

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\LegalDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\ForcesEnvironment;
use Tests\TestCase;

/**
 * The marketing site moved from www.{domain} to the bare domain in February 2026. Every www
 * address must reach the page that replaced it in ONE 301 (App\Http\Middleware\RedirectWwwHost):
 * a trailing slash used to cost a second hop, a page added since the move fell through to the
 * app, and www/tickets/ went through two redirects to a login page robots.txt disallows.
 *
 * The www host is registered only for `hosted && is_nexus && ! is_testing`, so the app is booted
 * as the hosted install, the RouteLoadTest::test_hosted_gp_routes_load() way.
 */
class WwwHostRedirectTest extends TestCase
{
    use ForcesEnvironment;
    use RefreshDatabase;

    private string $www;

    private string $apex;

    public function test_every_www_address_reaches_its_page_in_one_301(): void
    {
        $this->bootHosted(function () {
            // Every marketing route the www host lists, with and without a trailing slash.
            $paths = collect(app('router')->getRoutes()->getRoutes())
                ->filter(fn (Route $route) => $route->getDomain() === 'www.'._base_domain()
                    && in_array('GET', $route->methods(), true)
                    && ! str_contains($route->uri(), '{')
                    && ! str_contains($route->uri(), 'sitemap'))
                ->map(fn (Route $route) => '/'.ltrim($route->uri(), '/'))
                ->unique()
                ->values();

            $this->assertGreaterThan(150, $paths->count(), 'fixture: the www routes are registered');

            $checked = [];
            foreach ($paths as $path) {
                $target = $this->oneHop($this->www.$path);

                if ($path !== '/') {
                    $this->assertSame($target, $this->oneHop($this->www.$path.'/'), "{$path}/ is not sent where {$path} is");
                }

                $this->assertStringStartsWith($this->apex.'/', $target.'/', "{$path} leaves the bare domain");
                $checked[strtok($target, '#')] = $path;
            }

            // And each page it is sent to is the page itself, not one more redirect. /outlook-calendar
            // is a page only where an Azure app is set, and /cookie-policy only where an operator
            // wrote one, as SitemapCoverageTest sets them up.
            config(['services.microsoft.client_id' => 'test-client', 'services.microsoft.client_secret' => 'test-secret']);
            LegalDocument::create(['type' => LegalDocument::COOKIES, 'content' => 'We use cookies to keep you signed in.']);

            $wrong = [];
            foreach ($checked as $target => $path) {
                $status = $this->get($target)->getStatusCode();
                if ($status !== 200) {
                    $wrong[] = "www{$path} is sent to {$target}, which answers {$status}";
                }
            }
            $this->assertSame([], $wrong);
        });
    }

    public function test_tickets_goes_to_the_ticketing_page(): void
    {
        $this->bootHosted(function () {
            foreach (['/tickets', '/tickets/', '/tickets?ref=old'] as $path) {
                $this->assertSame($this->apex.'/features/ticketing', $this->oneHop($this->www.$path), $path);
            }

            // The bare domain's /tickets is still a signed-in person's tickets.
            $this->assertNotSame($this->apex.'/features/ticketing', $this->get($this->apex.'/tickets')->headers->get('Location'));
        });
    }

    public function test_an_address_the_www_list_never_named_goes_to_the_same_page(): void
    {
        $this->bootHosted(function () {
            $this->assertSame($this->apex.'/features/waitlist', $this->oneHop($this->www.'/features/waitlist/'));
            $this->assertSame($this->apex.'/features/waitlist?utm_source=x', $this->oneHop($this->www.'/features/waitlist?utm_source=x'));
            $this->get($this->apex.'/features/waitlist')->assertOk();

            // An old WordPress word goes straight to the page that replaced it.
            $this->assertSame(marketing_url('/use-cases'), $this->oneHop($this->www.'/who-we-help/'));

            // A blog post from before the blog moved goes straight to the blog host.
            BlogPost::create([
                'title' => 'Moved Post',
                'slug' => 'a-moved-post',
                'content' => 'Body copy.',
                'is_published' => true,
                'published_at' => now()->subDay(),
            ]);
            $this->assertSame('https://blog.'._base_domain().'/a-moved-post', $this->oneHop($this->www.'/a-moved-post/'));
        });
    }

    public function test_the_sitemap_and_robots_txt_keep_their_own_answers_and_a_post_is_left_alone(): void
    {
        $this->bootHosted(function () {
            $this->assertSame($this->apex.'/sitemap.xml', $this->oneHop($this->www.'/sitemap.xml'));

            // robots.txt is read per host, so www answers its own.
            $this->get($this->www.'/robots.txt')->assertOk();

            $this->assertNotSame(301, $this->post($this->www.'/features')->getStatusCode());
        });
    }

    /** The one 301 an address answers with, after asserting that it is one. */
    private function oneHop(string $url): string
    {
        /** @var TestResponse $response */
        $response = $this->get($url);
        $this->assertSame(301, $response->getStatusCode(), "{$url} answered {$response->getStatusCode()}");

        return (string) $response->headers->get('Location');
    }

    private function bootHosted(\Closure $test): void
    {
        // Step out of RefreshDatabase's transaction to release its locks before the app is rebuilt.
        $this->leaveTestTransaction();

        $this->forceEnv('IS_HOSTED', 'true');
        $this->forceEnv('APP_TESTING', 'false');
        $this->refreshApplication();
        $this->app['db']->connection()->beginTransaction();

        try {
            $this->assertTrue(config('app.hosted'));
            $this->assertTrue(config('app.is_nexus'), 'fixture: the www routes are the nexus\'s');
            $this->assertFalse(config('app.is_testing'), 'fixture: the www host is registered only when not testing');

            $this->www = 'https://www.'._base_domain();
            $this->apex = 'https://'._base_domain();

            $test();
        } finally {
            // refreshApplication() swapped the database manager, so RefreshDatabase's teardown cannot
            // see the transaction opened above. Left open it holds metadata locks and the next test
            // class's migrate:fresh hangs - see RouteLoadTest::test_hosted_gp_routes_load().
            $connection = $this->app['db']->connection();

            if ($connection->getPdo() && $connection->getPdo()->inTransaction()) {
                $connection->rollBack();
            }

            $connection->disconnect();
        }
    }
}
