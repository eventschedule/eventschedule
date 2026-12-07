<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\SiteFileController;
use Illuminate\Support\Facades\Route;

/*
 * The web route table, in registration order. ORDER IS BEHAVIOUR (docs/REFACTOR_PLAN.md, Landmine
 * L8): a domain-less route registered first matches on every host, /dashboard beats /{subdomain}
 * only by coming first, and the /{slug?} catch-all must stay last. So every require below is
 * unconditional and in this sequence: a condition lives inside its file, whole (an if/else is never
 * split across two files), and no require is wrapped in a Route::group(). Where a comment in one of
 * these files says "above", "below" or "this file", it means this table read in this order.
 */

// Outside 'web' for the reason the sitemap routes are: crawler traffic never needs a session, and
// the group's StartSession set a cookie on every fetch, which also stops the CDN caching the body.
// ResolveCustomDomain is global middleware, so a custom domain still gets its own Sitemap line.
Route::get('/robots.txt', [SiteFileController::class, 'robots'])->withoutMiddleware('web');

require __DIR__.'/web/hosted-guest.php';
require __DIR__.'/web/platform.php';
require __DIR__.'/auth.php';
require __DIR__.'/web/sitemap.php';
require __DIR__.'/web/mail-links.php';
require __DIR__.'/web/webhooks.php';
require __DIR__.'/web/ticket-links.php';
require __DIR__.'/web/app.php';
require __DIR__.'/web/images.php';
require __DIR__.'/web/marketing.php';
require __DIR__.'/web/support-chat.php';
require __DIR__.'/web/blog.php';
require __DIR__.'/web/selfhosted-guest.php';

Route::get('/{slug?}', [HomeController::class, 'landing'])->name('landing');
