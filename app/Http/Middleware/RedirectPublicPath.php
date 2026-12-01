<?php

namespace App\Http\Middleware;

use App\Support\HomeSchedule;
use App\Support\SiteAddress;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a person who follows an old "/public" link to the same page without it, once the install
 * uses its short address (App\Support\SiteAddress).
 *
 * Only a browser loading a page is sent on: GET or HEAD asking for HTML. Everything else is served
 * where it arrived, because whatever sent it may not follow a redirect or may sign the address it
 * called: forms and webhooks (POST), the dashboard, sign-in and the admin pages (the way back if the
 * short address stops answering), signed links (the signature covers the whole address), sign-in
 * and calendar returns (callback, code=, state=), the API, the HTTP cron, feeds and the health check.
 *
 * A 302 and not a 301, so an install that goes back to "/public" is not held by browsers that
 * cached the move. The Location is relative: this runs before the proxy headers are trusted, and
 * the page's own scheme and host are the right ones anyway. Prepended so it runs before
 * ServeHomeSchedule, which would otherwise have turned the old root into the schedule's path.
 */
class RedirectPublicPath
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true) || ! HomeSchedule::available()) {
            return $next($request);
        }

        try {
            $short = SiteAddress::redirectsOldLinks();
        } catch (\Throwable) {
            return $next($request);
        }

        if ($short === null) {
            return $next($request);
        }

        $base = $request->getBaseUrl();
        $shortPath = rtrim(rawurldecode((string) parse_url($short, PHP_URL_PATH)), '/');

        if (rawurldecode($base) !== $shortPath.'/public' || ! str_contains((string) $request->header('Accept'), 'text/html')) {
            return $next($request);
        }

        if ($this->servedInPlace($request)) {
            return $next($request);
        }

        $uri = $request->getRequestUri();

        if (! str_starts_with($uri, $base)) {
            return $next($request);
        }

        $rest = substr($uri, strlen($base));
        $prefix = substr($base, 0, -strlen('/public'));

        // The old root was the sign-in page. Where the home schedule took it over automatically, the
        // people who bookmarked it are the team, and they came to sign in.
        if ($request->getPathInfo() === '/' && HomeSchedule::adopted() !== null) {
            $rest = '/login';
        }

        // One leading slash, whatever was sent: "/public//evil.example" must not become "//evil.example".
        return new RedirectResponse($prefix.'/'.ltrim($rest, '/'), 302);
    }

    private function servedInPlace(Request $request): bool
    {
        $path = ltrim($request->getPathInfo(), '/');

        // The admin's own way back: a short address that stopped answering must never take the
        // dashboard and settings (where its check and its switch are) down with it.
        if (in_array($path, ['up', 'translate_data', 'release_tickets', 'dashboard', 'login', 'logout'], true)) {
            return true;
        }

        foreach (['api/', '_es/', 'feed/', 'dashboard/', 'admin/'] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        foreach (['webhook', 'callback', '/feed/'] as $part) {
            if (str_contains($path, $part)) {
                return true;
            }
        }

        if (str_ends_with($path, '.ics') || str_ends_with($path, '/ical')) {
            return true;
        }

        foreach (['signature', 'code', 'state', 'secret'] as $key) {
            if ($request->query->has($key)) {
                return true;
            }
        }

        return false;
    }
}
