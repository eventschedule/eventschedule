<?php

use App\Http\Controllers\AppUpdateController;
use App\Http\Controllers\SiteFileController;
use Illuminate\Support\Facades\Route;

// The platform's own web app manifest and the self-update endpoint.
// Required by routes/web.php in its place in the route table: see the note there.

// The platform's own web app manifest, for the admin portal and the apex. Deliberately below the
// tenant group above rather than beside /robots.txt at the top of this file: a domain-less route
// registered first matches on tenant subdomains too, and would hand every schedule the Event
// Schedule identity - which is the thing SiteFileController::manifest() exists to stop.
// withoutMiddleware('web') on all three registrations for the same reason the sitemap routes use
// it, plus one this file did not have before: until now /manifest.webmanifest was a static file
// that never reached Laravel, so putting it in the web group would start counting a browser's
// manifest fetch as a marketing visit (TrackMarketingVisit) and attach a session cookie that stops
// the CDN caching it.
Route::get('/manifest.webmanifest', [SiteFileController::class, 'manifest'])
    ->name('app.manifest')
    ->withoutMiddleware('web');

// Self-update is available on any non-nexus install (selfhosted or a self-hosted SaaS).
// On a multi-tenant self-hosted SaaS it is operator-only (the 'admin' middleware,
// EnsureUserIsAdmin, so a tenant cannot trigger a global update); on a plain selfhost the
// install's admins may trigger it, or any authenticated user while it has no admin at all.
//
// Registered on every install and gated at runtime by can_self_update() inside
// AppUpdateController, rather than wrapped in a registration-time if. Two reasons:
// a route-cached install freezes whatever the condition evaluated to when the cache was
// written, and phpunit pins IS_NEXUS=true, so a conditional registration made
// route('app.update') throw while rendering the Settings section - which is why issue #106
// was never covered by a test.
//
// Safe to register domain-less: the tenant group Route::domain('{subdomain}...') above is
// registered first, so a schedule's own /update slug still wins on its own host. Same
// ordering rule this file relies on for /manifest.webmanifest.
$updateMiddleware = ['auth', 'verified'];
if (config('app.hosted')) {
    $updateMiddleware[] = 'admin';
}
// POST only. AppUpdateController::run() downloads a release, overwrites application files and runs
// migrate --force, so a GET made it reachable by an <img src="/update">, a link prefetch or a
// crawler riding an authenticated session, with CSRF not applying to GET at all. Nothing links to
// route('app.update'), and the in-gate counterpart admin.app_update.run is already POST-only.
Route::post('/update', [AppUpdateController::class, 'run'])
    ->name('app.update')
    ->middleware($updateMiddleware);
// Check again: both App Update pages keep their walk of the files for a few minutes
// (AppUpdateService::pageFilesCheck()); this forgets it. POST, as it changes what they show.
Route::post('/update/check-files', [AppUpdateController::class, 'checkFiles'])
    ->name('app.update.check_files')
    ->middleware($updateMiddleware);
// Check for updates, from Settings; /admin has its own (admin.app_update.check), as throttled.
Route::post('/update/check', [AppUpdateController::class, 'check'])
    ->name('app.update.check')
    ->middleware([...$updateMiddleware, 'throttle:5,1']);
// Email me when an update is available (App\Services\Updates\UpdateMail), from either page.
Route::post('/update/mail', [AppUpdateController::class, 'mail'])
    ->name('app.update.mail')
    ->middleware($updateMiddleware);
// Install updates automatically (App\Services\Updates\AutomaticUpdates), from either page.
Route::post('/update/automatic', [AppUpdateController::class, 'automatic'])
    ->name('app.update.automatic')
    ->middleware($updateMiddleware);
