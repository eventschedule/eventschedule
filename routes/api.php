<?php

use App\Http\Controllers\Api\ApiAppointmentController;
use App\Http\Controllers\Api\ApiAuthController;
use App\Http\Controllers\Api\ApiBoostController;
use App\Http\Controllers\Api\ApiEventController;
use App\Http\Controllers\Api\ApiFederationController;
use App\Http\Controllers\Api\ApiFeedbackController;
use App\Http\Controllers\Api\ApiGroupController;
use App\Http\Controllers\Api\ApiSaleController;
use App\Http\Controllers\Api\ApiScheduleController;
use App\Http\Controllers\Api\ApiTranslationSuggestionController;
use App\Http\Controllers\Api\ApiWebhookController;
use App\Http\Controllers\Api\SelfhostSupportController;
use App\Http\Controllers\GrowthDataController;
use App\Http\Controllers\GuestFunnelBeaconController;
use App\Http\Controllers\GuestViewBeaconController;
use App\Http\Controllers\MarketingPageStatController;
use App\Http\Controllers\OneSecondViewController;
use App\Http\Controllers\RealtimeBeaconController;
use App\Http\Controllers\SiteAddressController;
use App\Http\Middleware\ApiAuthentication;
use Illuminate\Support\Facades\Route;

// Unauthenticated routes
Route::post('/register/send-code', [ApiAuthController::class, 'sendCode']);
Route::post('/register', [ApiAuthController::class, 'register']);
Route::post('/login', [ApiAuthController::class, 'login']);

// The /admin/realtime beacon, sent by every page's inline script (partials/realtime-beacon).
// Here rather than in web.php because this group has no session, cookies or CSRF: a beacon must
// never create or slide a session, and API routes register before web routes with no domain, so it
// answers same-origin on the apex, app., tenant subdomains and custom domains alike. Not part of the
// public API: it is not in public/api/openapi.json or on /for-ai-agents.
Route::post('/realtime', [RealtimeBeaconController::class, 'store'])
    ->name('realtime.beacon')
    ->middleware('throttle:realtime');

// The guest pages' three browser-side counts (App\Services\Analytics\GuestFunnel), sent by partials/guest-funnel.
// Here for the Realtime beacon's reasons, and with a named limiter for them too: a positional
// `throttle:N,M` keys on $request->ip() with no route in the key, so this would have shared one
// budget with every other unprefixed route (the unsubscribe form, ticket pages, QR images at the
// door), and on hosted that address is Cloudflare's, the same for every visitor in the world.
// A page sends at most three posts per load.
Route::post('/guest-count', [GuestFunnelBeaconController::class, 'store'])
    ->name('guest_funnel.beacon')
    ->middleware('throttle:guest_count');

// A guest page's own view (App\Services\Analytics\GuestViewBeacon), sent by partials/guest-view
// once somebody has the page open. Here, and with a limiter of its own, for the same reasons. Not
// part of the public API.
Route::post('/guest-view', [GuestViewBeaconController::class, 'store'])
    ->name('guest_view.beacon')
    ->middleware('throttle:guest_view');

// A measurement beside it, which goes with App\Services\Analytics\OneSecondViews.
Route::post('/guest-view-one-second', OneSecondViewController::class)
    ->name('guest_view.one_second')
    ->middleware('throttle:one_second_view');

// The marketing site's per-page counters (App\Models\MarketingPageDaily), sent by
// partials/marketing-page-stats: a view, reaching the end, a sign-up click. Here for the reasons
// above, and because the blog is on its own host and posts here same-origin. Not part of the
// public API.
Route::post('/marketing-page', MarketingPageStatController::class)
    ->name('marketing_page.beacon')
    ->middleware('throttle:marketing_page');

// The growth payload, for `php artisan app:pull-growth` on the operator's machine. Bearer-token
// auth, hosted only; see GrowthDataController. Here for the same reasons as the beacon: no session,
// cookie or CSRF, and Cloudflare's cache rule already excludes /api. Not part of the public API:
// not in public/api/openapi.json or on /for-ai-agents. Above the ApiAuthentication group, because
// MarketingCountedClaimsTest counts the public endpoints from that marker down.
Route::get('/internal/growth', [GrowthDataController::class, 'show'])
    ->name('api.growth_data')
    ->middleware('throttle:growth_data');

// Nexus only: receives translation suggestions shared by other installs.
// The api group carries no default throttle, so the route sets its own.
if (config('app.is_nexus')) {
    Route::post('/translations/suggestions', [ApiTranslationSuggestionController::class, 'store'])
        ->middleware('throttle:30,1');

    // Federation intake. Signed with the instance's shared secret rather than an
    // API key, since these publish third-party content and links on this domain.
    // Each route carries its own throttle for the same reason as above.
    Route::post('/federation/register', [ApiFederationController::class, 'register'])
        ->middleware('throttle:10,1');
    Route::post('/federation/events', [ApiFederationController::class, 'store'])
        ->middleware('throttle:60,1');
    Route::post('/federation/reconcile', [ApiFederationController::class, 'reconcile'])
        ->middleware('throttle:30,1');

    // Support chat for selfhost admins: a selfhosted install's SERVER asks here on its admin's
    // behalf. Signed with the install's own support key (not federation's); see the controller.
    // Named limiters keyed on the real client address, because on hosted $request->ip() is a
    // Cloudflare edge every caller shares.
    Route::get('/selfhost-support/status', [SelfhostSupportController::class, 'status'])
        ->middleware('throttle:selfhost_support');
    Route::post('/selfhost-support/register', [SelfhostSupportController::class, 'register'])
        ->middleware('throttle:selfhost_support_register');
    Route::post('/selfhost-support/thread', [SelfhostSupportController::class, 'thread'])
        ->middleware('throttle:selfhost_support');
    Route::post('/selfhost-support/messages', [SelfhostSupportController::class, 'send'])
        ->middleware('throttle:selfhost_support');
}

// Authenticated routes
// A selfhost install asking itself, at the address without "/public", for a signature only it can
// make (App\Support\SiteAddress). Read by the install's own scheduler and its admin's browser.
// It takes no API key, so it sits above the key group (MarketingCountedClaimsTest counts what is below).
Route::get('/site-address/whoami', [SiteAddressController::class, 'whoami'])->middleware('throttle:30,1,site_address_whoami');

Route::middleware([ApiAuthentication::class])->group(function () {
    // Schedules
    Route::get('/schedules', [ApiScheduleController::class, 'index']);
    Route::get('/schedules/{subdomain}', [ApiScheduleController::class, 'show']);
    Route::post('/schedules', [ApiScheduleController::class, 'store']);
    Route::put('/schedules/{subdomain}', [ApiScheduleController::class, 'update']);
    Route::delete('/schedules/{subdomain}', [ApiScheduleController::class, 'destroy']);

    // Sub-schedules (groups)
    Route::get('/schedules/{subdomain}/groups', [ApiGroupController::class, 'index']);
    Route::post('/schedules/{subdomain}/groups', [ApiGroupController::class, 'store']);
    Route::put('/schedules/{subdomain}/groups/{group_id}', [ApiGroupController::class, 'update']);
    Route::delete('/schedules/{subdomain}/groups/{group_id}', [ApiGroupController::class, 'destroy']);

    // Events
    Route::get('/events', [ApiEventController::class, 'index']);
    Route::post('/events/flyer/{event_id}', [ApiEventController::class, 'flyer']);
    Route::post('/events/{id}/cancel', [ApiEventController::class, 'cancel']);
    Route::post('/events/{id}/restore', [ApiEventController::class, 'restore']);
    Route::post('/events/{subdomain}', [ApiEventController::class, 'store'])->middleware('throttle:30,1');
    Route::get('/events/{id}', [ApiEventController::class, 'show']);
    Route::put('/events/{id}', [ApiEventController::class, 'update']);
    Route::delete('/events/{id}', [ApiEventController::class, 'destroy']);

    // Categories (global system defaults, and per-schedule effective list)
    Route::get('/categories', [ApiEventController::class, 'categories']);
    Route::get('/categories/{subdomain}', [ApiEventController::class, 'categories']);

    // Feedback and fan content (read only)
    Route::get('/feedback', [ApiFeedbackController::class, 'index']);
    Route::get('/fan-content', [ApiFeedbackController::class, 'fanContent']);

    // Sales
    Route::get('/sales', [ApiSaleController::class, 'index']);
    Route::post('/sales', [ApiSaleController::class, 'store']);
    Route::get('/sales/{id}', [ApiSaleController::class, 'show']);
    Route::put('/sales/{id}', [ApiSaleController::class, 'update']);
    Route::delete('/sales/{id}', [ApiSaleController::class, 'destroy']);

    // Appointments: the bookable types, their open times, and a booking
    Route::get('/schedules/{subdomain}/appointment-types', [ApiAppointmentController::class, 'types']);
    Route::get('/appointment-types/{id}/slots', [ApiAppointmentController::class, 'slots']);
    Route::post('/appointment-types/{id}/bookings', [ApiAppointmentController::class, 'book']);

    // Webhooks: an integration subscribes when its workflow is turned on, and unsubscribes after
    Route::get('/webhooks', [ApiWebhookController::class, 'index']);
    Route::post('/webhooks', [ApiWebhookController::class, 'store']);
    Route::delete('/webhooks/{id}', [ApiWebhookController::class, 'destroy']);

    // Boost partners: the requests on a partner's schedules, its decisions, and its statements
    Route::get('/boosts', [ApiBoostController::class, 'index']);
    Route::get('/boosts/{id}', [ApiBoostController::class, 'show']);
    Route::post('/boosts/{id}/approve', [ApiBoostController::class, 'approve']);
    Route::post('/boosts/{id}/decline', [ApiBoostController::class, 'decline']);
    Route::post('/boosts/{id}/confirm-payment', [ApiBoostController::class, 'confirmPayment']);
    Route::delete('/boosts/{id}/confirm-payment', [ApiBoostController::class, 'withdrawPayment']);
    Route::post('/boosts/{id}/stop', [ApiBoostController::class, 'stop']);
    Route::get('/boost-statements', [ApiBoostController::class, 'statements']);
    Route::get('/boost-statements/{period}', [ApiBoostController::class, 'statement']);
});
