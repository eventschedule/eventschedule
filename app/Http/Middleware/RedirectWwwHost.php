<?php

namespace App\Http\Middleware;

use App\Services\Marketing\LegacyRedirects;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every address on www.{domain} reaches the page that replaced it in ONE 301.
 *
 * The marketing site moved from www to the bare domain in February 2026, and the www host was
 * left with a hand-kept list of routes, each a 301 to the bare domain. Around that list:
 *  - a trailing slash cost a hop of its own: DetectTrailingSlash answered www/features/ with
 *    www/features, and only that answered with the bare domain;
 *  - a page added since the move was on no list, and fell through to the app's own routes;
 *  - /tickets, the old WordPress page about selling tickets, reached the signed-in "my tickets"
 *    route, which sent a crawler on through the app host to a login page robots.txt disallows.
 *    LegacyRedirects cannot claim /tickets on the bare domain (see its note); on www nobody's
 *    own tickets ever lived, so the www host can.
 *
 * So, on the www host only: a path in LegacyRedirects' www list goes to its page; a path one of
 * the www routes answers (the marketing list, where an old name maps to a new one, and the
 * sitemaps) is answered by that route, without its trailing slash, so its 301 is the only one; and
 * anything else goes to the same path on the bare domain, or for a single word that the bare
 * domain's catch-all would send on again (a blog post, an old WordPress page), straight there.
 *
 * GET and HEAD only, and never robots.txt or /.well-known: anything else is left to answer as it
 * always has. Like the www routes, it is off in the test suite's routing (app.is_testing) unless a
 * test boots the hosted install. Prepended last in bootstrap/app.php, so it runs before
 * DetectTrailingSlash.
 */
class RedirectWwwHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('app.hosted') || ! config('app.is_nexus') || config('app.is_testing') || ! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }

        $base = strtolower(_base_domain());
        $www = 'www.'.$base;

        if (strtolower($request->getHost()) !== $www) {
            return $next($request);
        }

        $path = '/'.trim($request->getPathInfo(), '/');
        $query = $request->getQueryString();

        // A crawler reads robots.txt per host, and www's names the bare domain's sitemap
        // (AppController::robots()); /.well-known is for whoever proves the host is ours.
        if ($path === '/robots.txt' || str_starts_with($path, '/.well-known/')) {
            return $next($request);
        }

        if ($target = LegacyRedirects::wwwTargetFor($path)) {
            return redirect()->away('https://'.$base.$target, 301);
        }

        if ($path !== $request->getPathInfo()) {
            $request = $request->duplicate(server: array_merge($request->server->all(), [
                'REQUEST_URI' => $path.($query !== null ? '?'.$query : ''),
            ]));
        }

        // Run here, not handed on: the router tries routes in the order they were registered,
        // and the app's own /analytics or /newsletters, which have no host, come first.
        if ($route = $this->wwwRoute($request, $www)) {
            return Router::toResponse($request, $route->bind($request)->run());
        }

        // A page of the app (sign in, sign up, the signed-in pages) would be sent on again by the
        // bare domain's RedirectToAppSubdomain, so it goes to the app host now, with its query
        // (a sign-in link carries ?pa=, the action waiting for it).
        if ($this->belongsToTheApp($request, $base)) {
            return redirect()->away(app_url($path.($query !== null ? '?'.$query : '')), 302);
        }

        $target = preg_match('~^/([^/]+)$~', $path, $m) ? LegacyRedirects::urlFor($m[1]) : null;

        return redirect()->away($target ?? 'https://'.$base.($path === '/' ? '/' : $path).($query !== null ? '?'.$query : ''), 301);
    }

    /** Whether the bare domain's route for this path sends it on to the app host. */
    private function belongsToTheApp(Request $request, string $base): bool
    {
        $bare = $request->duplicate(server: array_merge($request->server->all(), ['HTTP_HOST' => $base]));

        try {
            $route = app('router')->getRoutes()->match($bare);
        } catch (\Throwable) {
            return false;
        }

        return in_array('app_subdomain', $route->gatherMiddleware(), true);
    }

    /** The route registered on the www host itself that answers this request, if one does. */
    private function wwwRoute(Request $request, string $www): ?Route
    {
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            if (strtolower((string) $route->getDomain()) === $www && $route->matches($request)) {
                return $route;
            }
        }

        return null;
    }
}
