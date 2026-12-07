<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use App\Models\Setting;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Support\SiteScheme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * When the app's own links and assets are forced to https (AppServiceProvider::configureInstall()).
 *
 * The setup wizard writes APP_ENV=production whatever the site is served over, and every link was
 * then https: on a plain-http install (a NAS, a LAN address) the browser asked for each stylesheet
 * and script over a port nothing answers, and the app came up unstyled. It is APP_URL that says
 * what the site is. A visit that came in over https is still answered in https whatever APP_URL
 * says: the wizard writes http:// there behind a proxy the install does not trust, and those
 * installs have only ever worked because https was forced. What cron builds has no visit to go by:
 * it goes by what an admin was last seen on, and before that forces https as it always did
 * (App\Support\SiteScheme).
 */
class InstallSchemeTest extends TestCase
{
    use RefreshDatabase;

    private const HTTP_SITE = 'http://events.example.com';

    private const FROM_HTTPS = ['Sec-Fetch-Site' => 'none'];

    private function linkOn(string $env, ?string $appUrl, string $visit, array $headers = []): string
    {
        config(['app.env' => $env, 'app.url' => $appUrl, 'app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
        URL::forceScheme(null);

        $request = Request::create($visit);
        $request->headers->add($headers);
        $this->app->instance('request', $request);

        (new \ReflectionMethod(AppServiceProvider::class, 'configureInstall'))->invoke(new AppServiceProvider($this->app));

        return asset('build/app.css');
    }

    public function test_the_links_follow_the_address_the_site_is_served_at(): void
    {
        $this->assertSame([
            'production, https' => 'https://events.example.com/build/app.css',
            'production, https, upper case' => 'https://events.example.com/build/app.css',
            'production, http' => 'http://192.168.1.20:8080/build/app.css',
            'production, no address yet' => 'http://192.168.1.20:8080/build/app.css',
            'local, https' => 'http://localhost:8000/build/app.css',
            'http address, visited over https' => 'https://events.example.com/build/app.css',
        ], [
            // The proxy speaks http to the app, and APP_URL says what the visitor sees.
            'production, https' => $this->linkOn('production', 'https://events.example.com', 'http://events.example.com/'),
            'production, https, upper case' => $this->linkOn('production', 'HTTPS://events.example.com', 'http://events.example.com/'),
            'production, http' => $this->linkOn('production', 'http://192.168.1.20:8080', 'http://192.168.1.20:8080/'),
            'production, no address yet' => $this->linkOn('production', '', 'http://192.168.1.20:8080/'),
            'local, https' => $this->linkOn('local', 'https://localhost', 'http://localhost:8000/'),
            'http address, visited over https' => $this->linkOn('production', 'http://events.example.com', 'https://events.example.com/'),
        ]);
    }

    public function test_a_proxy_that_is_not_trusted_still_says_the_visit_is_https(): void
    {
        foreach ([['X-Forwarded-Proto' => 'https'], ['X-Forwarded-Proto' => 'HTTPS, http'], ['X-Forwarded-Ssl' => 'on'], ['CF-Visitor' => '{"scheme":"https"}']] as $headers) {
            $this->assertSame(
                'https://events.example.com/build/app.css',
                $this->linkOn('production', 'http://events.example.com', 'http://events.example.com/', $headers),
                json_encode($headers)
            );
        }

        foreach ([['X-Forwarded-Proto' => 'http'], ['CF-Visitor' => '{"scheme":"http"}']] as $headers) {
            $this->assertSame('http://events.example.com/build/app.css', $this->linkOn('production', 'http://events.example.com', 'http://events.example.com/', $headers), json_encode($headers));
        }
    }

    /** The policy that has the browser fetch every stylesheet over https would undo a plain link. */
    public function test_the_browser_is_told_to_upgrade_only_where_links_are_https(): void
    {
        $upgrades = function (string $appUrl): bool {
            $this->linkOn('production', $appUrl, 'http://events.example.com/');
            $response = (new SecurityHeaders)->handle(request(), fn () => new Response('ok'));

            return str_contains($response->headers->get('Content-Security-Policy'), 'upgrade-insecure-requests');
        };

        $this->assertSame([true, false], [$upgrades('https://events.example.com'), $upgrades('http://events.example.com')]);
    }

    /** The scheduler or a queue worker, where the app's environment is not 'testing'. */
    private function linkInConsole(string $appUrl): string
    {
        $this->app['env'] = 'production';

        try {
            return $this->linkOn('production', $appUrl, $appUrl);
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    private function adminVisits(string $host, array $headers = [], ?User $user = null): void
    {
        config(['app.env' => 'production', 'app.url' => self::HTTP_SITE]);
        $request = Request::create('http://'.$host.'/dashboard');
        $request->headers->add($headers);

        SiteScheme::remember($request, $user ?? User::factory()->make(['is_admin' => true]));
    }

    /** Mail links, one-click unsubscribes, calendar webhooks: an https site whose APP_URL says http. */
    public function test_what_cron_builds_is_https_until_an_admin_has_been_seen(): void
    {
        $this->assertSame([
            'console' => 'https://events.example.com/build/app.css',
            'the cron address' => 'https://events.example.com/build/app.css',
            'the other one' => 'https://events.example.com/build/app.css',
            'a gateway calling' => 'https://events.example.com/build/app.css',
            'a page' => 'http://events.example.com/build/app.css',
        ], [
            'console' => $this->linkInConsole(self::HTTP_SITE),
            'the cron address' => $this->linkOn('production', self::HTTP_SITE, self::HTTP_SITE.'/translate_data?secret=x'),
            'the other one' => $this->linkOn('production', self::HTTP_SITE, self::HTTP_SITE.'/release_tickets?secret=x'),
            'a gateway calling' => $this->linkOn('production', self::HTTP_SITE, self::HTTP_SITE.'/payments/paypal/webhook/abc'),
            'a page' => $this->linkOn('production', self::HTTP_SITE, self::HTTP_SITE.'/translate_data/x'),
        ]);

        $this->assertSame('http://events.example.com/build/app.css', $this->linkOn('local', self::HTTP_SITE, self::HTTP_SITE.'/translate_data'));
    }

    public function test_links_follow_what_an_admin_was_last_seen_on(): void
    {
        config(['session.secure' => false]);

        $this->adminVisits('events.example.com', ['X-Forwarded-Proto' => 'https']);
        $this->assertSame('https://events.example.com/build/app.css', $this->linkInConsole(self::HTTP_SITE));
        $this->assertSame('https://events.example.com/build/app.css', $this->linkOn('production', self::HTTP_SITE, self::HTTP_SITE.'/page'));

        $this->adminVisits('events.example.com:8080');
        $this->assertSame('http://events.example.com/build/app.css', $this->linkInConsole('http://EVENTS.example.com'));
        $this->assertSame('http://events.example.com/build/app.css', $this->linkOn('production', self::HTTP_SITE, self::HTTP_SITE.'/translate_data'));
        $this->assertSame('https://events.example.com/build/app.css', $this->linkOn('production', self::HTTP_SITE, 'https://events.example.com/page'));

        // APP_URL has moved since: what was seen at the old address says nothing about the new one.
        $this->assertSame('https://new.example.com/build/app.css', $this->linkInConsole('http://new.example.com'));
    }

    public function test_only_an_admin_at_the_sites_own_address_is_remembered(): void
    {
        $this->adminVisits('events.example.com', ['X-Forwarded-Proto' => 'https'], User::factory()->make(['is_admin' => false]));
        $this->adminVisits('localhost', ['X-Forwarded-Proto' => 'https']);
        $this->adminVisits('192.168.1.20', ['X-Forwarded-Proto' => 'https']);
        SiteScheme::remember(Request::create('https://events.example.com/'), null);

        // Nor where there is nothing to learn: an https APP_URL, and a local install.
        $admin = User::factory()->make(['is_admin' => true]);
        config(['app.url' => 'https://events.example.com']);
        SiteScheme::remember(Request::create('https://events.example.com/'), $admin);
        config(['app.url' => self::HTTP_SITE, 'app.env' => 'local']);
        SiteScheme::remember(Request::create('https://events.example.com/'), $admin);

        $this->assertNull(Setting::get('site_scheme'));
    }

    /** A browser sends a Secure cookie over https alone, so an admin it signed in came over https. */
    public function test_an_admin_signed_in_by_an_https_only_cookie_came_over_https(): void
    {
        config(['session.secure' => true]);
        $this->adminVisits('events.example.com');
        $this->assertSame('https://events.example.com', Setting::get('site_scheme'));

        config(['session.secure' => false]);
        $this->adminVisits('events.example.com');
        $this->assertSame('http://events.example.com', Setting::get('site_scheme'));

        // Except on the machine itself, where it sends one over http too.
        config(['session.secure' => true, 'app.url' => 'http://localhost:8080']);
        SiteScheme::remember(Request::create('http://localhost:8080/'), User::factory()->make(['is_admin' => true]));
        $this->assertSame('http://localhost', Setting::get('site_scheme'));
    }

    public function test_an_admins_page_remembers_and_writes_only_a_change(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        config(['app.env' => 'production', 'app.url' => 'http://eventschedule.test', 'session.secure' => false]);

        $writes = 0;
        DB::listen(function ($query) use (&$writes) {
            $writes += preg_match('/^insert into `settings`.*site_scheme/', $query->toRawSql());
        });

        $this->actingAs($admin)->get('http://eventschedule.test/following')->assertOk();
        $this->assertSame('http://eventschedule.test', Setting::get('site_scheme'));

        $this->actingAs($admin)->get('https://eventschedule.test/following')->assertOk();
        $this->assertSame('https://eventschedule.test', Setting::get('site_scheme'));

        $this->actingAs($admin)->get('https://eventschedule.test/following')->assertOk();
        $this->assertSame(2, $writes);
    }

    /** A proxy that answers in https and tells the app nothing: the visitor's browser still does. */
    public function test_a_browser_that_says_where_a_request_comes_from_is_on_https(): void
    {
        $this->assertSame('https://events.example.com/build/app.css', $this->linkOn('production', self::HTTP_SITE, self::HTTP_SITE.'/', self::FROM_HTTPS));
        $this->assertSame('https://192.168.1.20:8080/build/app.css', $this->linkOn('production', self::HTTP_SITE, 'http://192.168.1.20:8080/', self::FROM_HTTPS));

        // It says so over plain http too on the machine itself, and Tor Browser on an onion address.
        foreach (['localhost:8000', 'LOCALHOST', 'events.localhost', '127.0.0.1:8080', '127.1.2.3', '[::1]:8000', 'abc.onion'] as $host) {
            $this->assertStringStartsWith('http://', $this->linkOn('production', self::HTTP_SITE, 'http://'.$host.'/', self::FROM_HTTPS), $host);
        }

        $this->assertStringStartsWith('http://', $this->linkOn('production', self::HTTP_SITE, 'http://app/', self::FROM_HTTPS + ['X-Forwarded-Host' => 'localhost:8080']));

        // A name that only begins like one is not this machine, and a program that sends
        // Sec-Fetch-Mode alone (Node's fetch does, over anything) is not a browser.
        $this->assertStringStartsWith('https://', $this->linkOn('production', self::HTTP_SITE, 'http://127.0.0.1.example.com/', self::FROM_HTTPS));
        $this->assertStringStartsWith('http://', $this->linkOn('production', self::HTTP_SITE, self::HTTP_SITE.'/', ['Sec-Fetch-Mode' => 'cors']));
    }

    public function test_a_cache_or_a_database_that_fails_is_nothing_remembered(): void
    {
        Cache::shouldReceive('rememberForever')->times(3)->andThrow(new \RuntimeException('no cache'));
        Cache::shouldReceive('forget')->once()->andThrow(new \RuntimeException('no cache'));

        $this->assertSame('http://events.example.com/build/app.css', $this->linkOn('production', self::HTTP_SITE, self::HTTP_SITE.'/'));
        $this->assertSame('https://events.example.com/build/app.css', $this->linkInConsole(self::HTTP_SITE));
        $this->adminVisits('events.example.com');
    }

    /** Hosted, and every install with an https APP_URL; and the setup wizard, which has no database yet. */
    public function test_nothing_is_read_where_the_answer_is_known(): void
    {
        Cache::shouldReceive('rememberForever')->never();

        $this->linkOn('production', 'https://events.example.com', 'http://events.example.com/');
        $this->linkInConsole('https://events.example.com');
        $this->linkOn('production', '', 'http://events.example.com/sign_up');
        $this->linkOn('local', self::HTTP_SITE, self::HTTP_SITE.'/');
        $this->linkOn('production', self::HTTP_SITE, 'https://events.example.com/');
    }
}
