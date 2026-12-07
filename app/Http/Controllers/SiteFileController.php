<?php

namespace App\Http\Controllers;

use App\View\RobotsTxt;
use App\View\WebManifest;
use Illuminate\Http\Request;

/**
 * The small files a crawler or a browser asks every host for, which cannot be files because each
 * host has its own: robots.txt and the web app manifest.
 */
class SiteFileController extends Controller
{
    /** robots.txt, which differs by host: see RobotsTxt. */
    public function robots(Request $request)
    {
        $content = RobotsTxt::body($request->getHost(), (bool) $request->attributes->get('custom_domain_host'), sitemap_url());

        return response($content, 200)
            ->header('Content-Type', 'text/plain')
            // Outside the web group (routes/web.php), so no session cookie stops the CDN caching it.
            ->header('Cache-Control', 'public, max-age=3600');
    }

    /**
     * The web app manifest, which is per host rather than per install.
     *
     * Served from a route rather than as public/manifest.webmanifest because it cannot be one
     * file: layouts/app.blade.php is the shell for the guest portal as well as the admin portal,
     * so a single static manifest naming "Event Schedule" with our logo turned every schedule's
     * site into an installable app branded as OURS. Android honours that - once a visitor adds
     * the schedule to their home screen, every link they open on that host is handed to the
     * installed app, which shows its launch splash first: our 512px logo on white, for a couple
     * of seconds, every time. A schedule owner's audience has no idea who we are.
     *
     * The historic /manifest.webmanifest path is kept on purpose. Home-screen apps installed
     * while the static file was live keep polling that URL, so they re-brand themselves to the
     * schedule on their next update check instead of carrying our logo indefinitely. A new path
     * would leave every existing install exactly as it is today.
     *
     * $subdomain is bound by the guest routes only. A custom domain reaches them too, because
     * ResolveCustomDomain rewrites the host to {subdomain}.{base} before routing.
     */
    public function manifest(?string $subdomain = null)
    {
        $manifest = $subdomain
            ? WebManifest::forSchedule($subdomain)
            : WebManifest::forPlatform();

        if ($manifest === null) {
            abort(404);
        }

        return response()->json($manifest, 200, [
            // Set before JsonResponse would apply its own, so this wins.
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=3600',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
