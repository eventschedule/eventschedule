<?php

namespace App\Services\Marketing;

use App\Models\BlogPost;

/**
 * Single-segment marketing URLs from the old WordPress site that still rank but no longer resolve.
 *
 * They were dead-ending: nothing matched them, so the catch-all at the bottom of routes/web.php
 * handed them to HomeController::landing(), which redirected to /dashboard -> /login - a URL
 * robots.txt disallows. All three were still holding positions 5-7 in Google while sending every
 * visitor to a login screen.
 *
 * Consumed only by HomeController::landing(). A legacy path that collides with a real route never
 * reaches the catch-all and so cannot be listed here - see the '/tickets' note below.
 *
 * Targets are marketing paths and were each verified to return 200.
 */
class LegacyRedirects
{
    private const MAP = [
        // "roles" was the old word for schedules; /features is the closest live equivalent.
        'events-roles' => '/features',
        'who-we-help' => '/use-cases',
        'help-center' => '/docs',
        // NOTE: '/tickets' is a legacy URL too, but it is intentionally absent - it collides with
        // the authenticated "my tickets" route, which is registered first and wins. Its www
        // address is sent on by WWW_ONLY below, on the www host alone. See the note
        // above that route group in routes/web/app.php.
    ];

    /** The marketing path a legacy slug should 301 to, or null if it is not a legacy URL. */
    public static function targetFor(?string $slug): ?string
    {
        if ($slug === null) {
            return null;
        }

        return self::MAP[trim($slug, '/')] ?? null;
    }

    /**
     * www-era addresses whose path the bare domain answers with something else, so the www host
     * sends them on itself (App\Http\Middleware\RedirectWwwHost). /tickets was the WordPress
     * page "Event Ticketing"; on the bare domain the same path is a signed-in person's tickets.
     */
    private const WWW_ONLY = [
        '/tickets' => '/features/ticketing',
    ];

    /** The marketing path a www address should 301 to, when it is not the same path. */
    public static function wwwTargetFor(string $path): ?string
    {
        return self::WWW_ONLY['/'.trim($path, '/')] ?? null;
    }

    /**
     * Where the bare domain's catch-all sends a single-segment path that names no schedule: a
     * published blog post or the blog itself to the blog host, an old WordPress page to the page
     * that replaced it. Null when it sends it nowhere (a 404). The nexus's alone: the caller
     * asks config('app.is_nexus') first.
     */
    public static function urlFor(?string $slug): ?string
    {
        if ($slug === null || $slug === '') {
            return null;
        }

        // Matched against the same published() scope the sitemap uses, so the set that
        // redirects is exactly the set that is advertised.
        if (BlogPost::published()->where('slug', $slug)->exists()) {
            return blog_url('/'.$slug);
        }

        if (trim($slug, '/') === 'blog') {
            return blog_url();
        }

        $target = self::targetFor($slug);

        return $target !== null ? marketing_url($target) : null;
    }
}
