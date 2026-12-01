<?php

use App\Http\Controllers\SupportChatGuestController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Support chat for signed-out visitors on the nexus.
// Required by routes/web.php in its place in the route table: see the note there.

// Support chat for signed-out visitors on the marketing site (SupportChatGuestController).
//
// Named support-chat.guest.*, NOT marketing.*: CacheableMarketingResponse only ever marks a
// marketing.* route public, and a shared cache keys on the URL alone, so a token-bearing GET that
// slipped into that set would serve one visitor's transcript to everyone. They are in its
// STATELESS_ROUTES instead (and TrackMarketingVisit::NON_PAGE_ROUTES), so they never hand the
// visitor a laravel_session cookie and take them off the edge. CSRF is off on the POSTs because a
// cached page's token is useless and the credential is a header, not a cookie - see the controller.
if (config('app.hosted') && config('app.is_nexus')) {
    $supportChatGuestRoutes = function () {
        Route::get('/support-chat/guest/status', [SupportChatGuestController::class, 'status'])
            ->name('support-chat.guest.status')
            ->middleware('throttle:120,1,support_guest_status');
        Route::get('/support-chat/guest/messages', [SupportChatGuestController::class, 'messages'])
            ->name('support-chat.guest.messages')
            ->middleware('throttle:120,1,support_guest_messages');
        Route::post('/support-chat/guest/messages', [SupportChatGuestController::class, 'send'])
            ->name('support-chat.guest.send')
            ->middleware('throttle:20,1,support_guest_send')
            ->withoutMiddleware(ValidateCsrfToken::class);
        Route::post('/support-chat/guest/contact', [SupportChatGuestController::class, 'contact'])
            ->name('support-chat.guest.contact')
            ->middleware('throttle:10,1,support_guest_contact')
            ->withoutMiddleware(ValidateCsrfToken::class);
        Route::post('/support-chat/guest/read', [SupportChatGuestController::class, 'read'])
            ->name('support-chat.guest.read')
            ->middleware('throttle:60,1,support_guest_read')
            ->withoutMiddleware(ValidateCsrfToken::class);
    };

    if (config('app.is_testing')) {
        Route::group([], $supportChatGuestRoutes);
    } else {
        Route::domain(_base_domain())->group($supportChatGuestRoutes);
    }
}
