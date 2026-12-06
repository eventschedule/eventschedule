<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use App\Providers\AppServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
 * installs have only ever worked because https was forced.
 */
class InstallSchemeTest extends TestCase
{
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
}
