<?php

namespace App\Http\Middleware;

use App\Models\CustomDomainSetting;
use App\Models\Role;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class ResolveCustomDomain
{
    /**
     * What names the page for search engines: the canonical, the hreflang alternates, og:url and
     * the structured data. Spared the body rewrite when the schedule's main address is its
     * subdomain, so they keep naming it while every link a visitor follows stays on this host.
     * Lookaheads, because the attributes come in any order and a JSON-LD script carries a nonce.
     */
    private const SEO_PARTS = '#<link\b(?=[^>]*\brel="canonical")[^>]*>'
        .'|<link\b(?=[^>]*\bhreflang=)[^>]*>'
        .'|<meta\b(?=[^>]*\bproperty="og:url")[^>]*>'
        .'|<script\b(?=[^>]*\btype="application/ld\+json")[^>]*>.*?</script>#si';

    public function handle(Request $request, Closure $next): Response
    {
        // Only applies in hosted mode
        if (! config('app.hosted')) {
            return $next($request);
        }

        $host = $request->getHost();
        $baseDomain = _base_domain();

        // Skip if this is a normal eventschedule.com request
        if ($host === $baseDomain || str_ends_with($host, '.'.$baseDomain)) {
            return $next($request);
        }

        // Look up the custom domain. Guard against a partially-migrated database
        // (missing custom_domain_* columns) so a schema gap degrades gracefully
        // instead of throwing a QueryException on every request to an unrecognized
        // host, which would take the whole hosted site down.
        try {
            $role = Cache::remember("custom_domain:{$host}", 600, function () use ($host) {
                return Role::where('custom_domain_host', $host)
                    ->where('custom_domain_mode', 'direct')
                    ->where('custom_domain_status', 'active')
                    // A deleted schedule must not resolve here. This rewrites HOST to
                    // {$role->subdomain}.{$baseDomain}, and an admin releasing a squatted
                    // subdomain renames the row - so without this filter, a request on the old
                    // custom domain would be routed to whichever schedule has since CLAIMED that
                    // name. The release forgets this cache key for the same reason.
                    ->where('is_deleted', false)
                    ->first(['id', 'subdomain', 'custom_domain_host']);
            });
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);

            return $next($request);
        }

        if (! $role) {
            abort(404);
        }

        // Store the original custom domain host for URL replacement later
        $request->attributes->set('custom_domain_host', $host);
        $request->attributes->set('custom_domain_subdomain', $role->subdomain);

        // Whether the owner made the subdomain the main address (ScheduleUrls::mainAddressIsCustomDomain()).
        // Asked here rather than kept in the cached lookup above, so a change shows on the next
        // request. sitemap_url() reads it to point this host's crawlers at the global sitemap.
        $subdomainIsMain = CustomDomainSetting::mainAddressOf($role) === CustomDomainSetting::SUBDOMAIN;
        $request->attributes->set('custom_domain_subdomain_is_main', $subdomainIsMain);

        // Rewrite the host headers so Laravel's subdomain routing matches
        $newHost = $role->subdomain.'.'.$baseDomain;
        $request->headers->set('HOST', $newHost);
        $request->server->set('HTTP_HOST', $newHost);
        $request->server->set('SERVER_NAME', $newHost);

        // Also rewrite X-Forwarded-Host so getHost() returns the rewritten host
        // even after TrustProxies middleware marks the request as from a trusted proxy
        $request->headers->set('X-Forwarded-Host', $newHost);
        $request->server->set('HTTP_X_FORWARDED_HOST', $newHost);

        // Clear session domain so the cookie is scoped to the custom domain origin
        // (otherwise it would be scoped to .eventschedule.com which the browser rejects)
        config(['session.domain' => null]);

        $response = $next($request);

        $subdomainUrl = "https://{$role->subdomain}.{$baseDomain}";
        $customDomainUrl = "https://{$host}";

        // Replace subdomain URLs with custom domain URLs in HTML responses
        // Note: only replace the schedule's subdomain URL, not app URLs (login, admin, follow)
        //
        // A controller can set skip_body_rewrite to opt out, the same way skip_location_rewrite works
        // below. Needed by any response whose body is CRYPTOGRAPHICALLY SIGNED: a gateway checkout
        // form signs its field values, and rewriting one of them afterwards desyncs the signature
        // from what the browser posts, which the gateway then rejects with no server-side trace.
        if ($this->isHtmlResponse($response) && ! $request->attributes->get('skip_body_rewrite')) {
            $content = $response->getContent();
            if ($content) {
                $kept = [];
                if ($subdomainIsMain) {
                    $masked = preg_replace_callback(self::SEO_PARTS, function ($m) use (&$kept) {
                        $kept[] = $m[0];

                        return "\0es-seo-".(count($kept) - 1)."\0";
                    }, $content);

                    if ($masked === null) {
                        // A PCRE limit on an unusual page: rewrite it whole, as for any schedule.
                        report(new \RuntimeException('ResolveCustomDomain could not mask the SEO tags: '.preg_last_error_msg()));
                        $kept = [];
                    } else {
                        $content = $masked;
                    }
                }

                $content = str_replace($subdomainUrl, $customDomainUrl, $content);

                // Also replace protocol-relative and http variants
                $content = str_replace("http://{$role->subdomain}.{$baseDomain}", $customDomainUrl, $content);
                $content = str_replace("//{$role->subdomain}.{$baseDomain}", "//{$host}", $content);

                // The canonical, og:url, hreflang and structured data: when the domain is the main
                // address they name it already (Role::getCanonicalUrl()) or are pointed at it by the
                // rewrite above; when the subdomain is, they were masked and name the subdomain.
                if ($kept) {
                    $content = preg_replace_callback('/\0es-seo-(\d+)\0/', fn ($m) => $kept[(int) $m[1]], $content);
                }

                $response->setContent($content);
            }
        }

        // Replace subdomain URLs in JSON responses (e.g. calendar data)
        if ($this->isJsonResponse($response)) {
            $content = $response->getContent();
            if ($content) {
                // JSON encodes forward slashes as \/, so replace the escaped versions
                $escapedSubdomainUrl = str_replace('/', '\\/', $subdomainUrl);
                $escapedCustomDomainUrl = str_replace('/', '\\/', $customDomainUrl);
                $content = str_replace($escapedSubdomainUrl, $escapedCustomDomainUrl, $content);

                $escapedHttpSubdomain = str_replace('/', '\\/', "http://{$role->subdomain}.{$baseDomain}");
                $escapedHttpCustom = str_replace('/', '\\/', $customDomainUrl);
                $content = str_replace($escapedHttpSubdomain, $escapedHttpCustom, $content);

                $response->setContent($content);
            }
        }

        // Rewrite Location header on redirect responses. A controller can set the
        // skip_location_rewrite request attribute to opt out - used to redirect off the custom
        // domain onto the canonical {subdomain}.eventschedule.com page (e.g. the structured
        // guest-submit flow, which needs the .eventschedule.com session cookie).
        if ($response->isRedirection() && $response->headers->has('Location')
            && ! $request->attributes->get('skip_location_rewrite')) {
            $location = $response->headers->get('Location');
            $location = str_replace($subdomainUrl, $customDomainUrl, $location);
            $location = str_replace("http://{$role->subdomain}.{$baseDomain}", $customDomainUrl, $location);
            $response->headers->set('Location', $location);
        }

        return $response;
    }

    protected function isHtmlResponse(Response $response): bool
    {
        $contentType = $response->headers->get('Content-Type', '');

        // 404 is included on purpose. The tenant not-found page (role/not-found.blade.php) links
        // back to the schedule, and that link is built from the subdomain route, so without the
        // rewrite a visitor on a custom domain is thrown onto {subdomain}.eventschedule.com by the
        // one control the page offers. Other 4xx/5xx bodies are the platform's own error pages and
        // are left alone.
        return str_contains($contentType, 'text/html')
            && ($response->getStatusCode() < 400 || $response->getStatusCode() === 404);
    }

    protected function isJsonResponse(Response $response): bool
    {
        $contentType = $response->headers->get('Content-Type', '');

        return str_contains($contentType, 'application/json') && $response->getStatusCode() < 400;
    }
}
