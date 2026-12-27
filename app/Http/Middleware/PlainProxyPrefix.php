<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * X-Forwarded-Prefix is the folder a reverse proxy serves the app under ("/calendar"), and every
 * address the app builds starts with it, once a proxy is trusted. It is read only where it can be
 * that: never on hosted, which stands at the root of its host, and elsewhere only as a plain path.
 * A proxy that does not set the header passes on whatever a visitor sent. Runs before Laravel's
 * TrustProxies, on both rails of the app (web and api).
 */
class PlainProxyPrefix
{
    /** One or more folders: "/calendar", "/apps/calendar/". No host, no "..", nothing encoded. */
    private const FOLDERS = '~\A(?:/(?!\.{1,2}(?:/|\z))[A-Za-z0-9._-]+)+/?\z~';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->headers->has('X-Forwarded-Prefix')) {
            $sent = $request->headers->all('X-Forwarded-Prefix');

            if (config('app.hosted') || count($sent) !== 1 || ! preg_match(self::FOLDERS, (string) $sent[0])) {
                $request->headers->remove('X-Forwarded-Prefix');
            }
        }

        return $next($request);
    }
}
