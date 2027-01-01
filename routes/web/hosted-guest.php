<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\BookingRequestController;
use App\Http\Controllers\CarpoolController;
use App\Http\Controllers\EventFanContentController;
use App\Http\Controllers\EventInterestController;
use App\Http\Controllers\EventListingController;
use App\Http\Controllers\EventPollController;
use App\Http\Controllers\EventSubmissionController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\GiftCardController;
use App\Http\Controllers\ImageProxyController;
use App\Http\Controllers\PromoCodeController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\RoleCalendarController;
use App\Http\Controllers\RoleClaimController;
use App\Http\Controllers\RoleFollowController;
use App\Http\Controllers\RoleGuestController;
use App\Http\Controllers\RoleSubscriberController;
use App\Http\Controllers\RoleVideoController;
use App\Http\Controllers\SeatingPickerController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\SiteFileController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\TicketCheckoutController;
use App\Http\Controllers\VendorMapPublicController;
use App\Http\Controllers\VendorSpotController;
use App\Http\Controllers\VenueMapController;
use App\Http\Controllers\WaitlistController;
use Illuminate\Support\Facades\Route;

// Hosted only: the blog host on the nexus and every schedule's own subdomain (its guest pages).
// Off hosted, the setup wizard's database check.
// Required by routes/web.php in its place in the route table: see the note there.

if (config('app.hosted') && ! config('app.is_testing')) {
    // The blog is the marketing site's (eventschedule.com's), so it exists on the nexus only. A
    // selfhosted SaaS is hosted too, and used to get a blog.{its domain} serving whatever the
    // daily generator wrote there: Event Schedule's own SEO posts, on the operator's AI key.
    if (config('app.env') != 'local' && config('app.is_nexus')) {
        Route::domain('blog.'._base_domain())->group(function () {
            Route::get('/', [BlogController::class, 'index'])->name('blog.index');
            Route::get('/feed', [BlogController::class, 'feed'])->name('blog.feed');
            Route::get('/topics/{category}', [BlogController::class, 'index'])->name('blog.category');
            Route::get('/{slug}', [BlogController::class, 'show'])->name('blog.show');
        });
    }

    // Excludes exactly the www and app HOSTS. It used to read '^(?!www|app).*', and a lookahead with
    // nothing after the alternation only tests a prefix, so it refused every subdomain that merely
    // STARTS with those letters: apple-fest, www-fans and application fell through to the app
    // routes, and a schedule holding one had no public page. The \. ends the test at the end of the
    // first host label. Symfony strips a leading ^ from a requirement and anchors the host itself,
    // case-insensitively, so WWW and App stay excluded too. Pinned by RouteLoadTest.
    Route::domain('{subdomain}.'._base_domain())->where(['subdomain' => '(?!(?:www|app)\.).+'])->group(function () {
        // Must be registered here, ahead of the domain-less marketing "/" routes below,
        // otherwise those match first on every host and send schedule home pages to login.
        Route::get('/', [RoleGuestController::class, 'viewGuest'])->name('role.view_guest');
        // This schedule's own sitemap. It exists for custom domains, whose URLs the global sitemap
        // is not allowed to carry - see SitemapController::schedule(). withoutMiddleware('web') for
        // the same reason the global sitemap routes use it: a Set-Cookie stops Cloudflare caching.
        Route::get('/sitemap.xml', [SitemapController::class, 'schedule'])
            ->name('sitemap.schedule')
            ->withoutMiddleware('web');
        // This schedule's own web app manifest. It has to be registered per tenant host, ahead of
        // the domain-less platform manifest below, or every schedule's site is installable as an
        // app called "Event Schedule" showing our logo as its splash - see SiteFileController::manifest().
        Route::get('/manifest.webmanifest', [SiteFileController::class, 'manifest'])
            ->name('role.manifest')
            ->withoutMiddleware('web');
        Route::get('/api/past-events', [RoleCalendarController::class, 'listPastEvents'])->name('role.list_past_events');
        Route::get('/api/calendar-events', [RoleCalendarController::class, 'calendarEvents'])->name('role.calendar_events');
        // The venue map's venues (App\Services\Venues\VenueMap). Its own named bucket: an unnamed throttle
        // shares one with every other throttled route on the host.
        Route::get('/api/venue-map', [VenueMapController::class, 'show'])->name('role.venue_map')->middleware('throttle:60,1,venue_map');
        // The vendor map (App\Services\VendorMaps): the visitors' map, the vendor link and the
        // "Not coming" link from a vendor's mail. Ahead of the /{slug} catch-alls, so `spot` and
        // `vendor-away` are in Event::SHADOWED_SLUGS; `map` hands a schedule with no market map to
        // the event page (an event slugged "map" keeps its short link). The map page is not throttled: a market's shoppers
        // share one mobile network, and the page carries its own data.
        Route::get('/map', [VendorMapPublicController::class, 'show'])->name('vendor_map.public');
        Route::get('/map/picture', [VendorMapPublicController::class, 'picture'])->name('vendor_map.public_picture');
        Route::get('/spot/{token}', [VendorSpotController::class, 'show'])->name('vendor_map.claim')->middleware('throttle:60,1,vendor_spot');
        Route::post('/spot/{token}', [VendorSpotController::class, 'submit'])->name('vendor_map.claim.submit')->middleware('throttle:10,1,vendor_spot_submit');
        Route::post('/spot/{token}/photo', [VendorSpotController::class, 'photo'])->name('vendor_map.claim.photo')->middleware('throttle:20,1,vendor_spot_photo');
        Route::post('/spot/{token}/home', [VendorSpotController::class, 'home'])->name('vendor_map.claim.home')->middleware('throttle:30,1,vendor_spot_home');
        Route::get('/vendor-away/{occupant}/{hash}', [VendorSpotController::class, 'awayForm'])->name('vendor_map.away')->middleware('throttle:30,1,vendor_spot_home');
        Route::post('/vendor-away/{occupant}/{hash}', [VendorSpotController::class, 'away'])->name('vendor_map.away.submit')->middleware('throttle:30,1,vendor_spot_home');
        Route::get('/request', [RoleGuestController::class, 'request'])->name('role.request');
        Route::post('/follow', [RoleFollowController::class, 'follow'])->name('role.follow')->middleware('page_language');
        Route::get('/follow', [RoleFollowController::class, 'followLanding']);
        // Claiming a schedule the app created while somebody entered an event, and the other
        // answer to the same page: this is not me. Registered ahead of the /{slug} catch-alls, and
        // throttled because both send a signed-out visitor into sign-up. The limiters are NAMED for
        // the reason spelled out above /audience/join: an unprefixed throttle shares one bucket
        // with every other throttled route on the host, so a visitor who had just used the seat
        // picker would arrive here pre-blocked.
        Route::get('/claim', [RoleClaimController::class, 'claimStart'])->name('role.claim.start')->middleware('throttle:20,1,schedule_claim');
        Route::post('/claim', [RoleClaimController::class, 'claimConfirm'])->name('role.claim.confirm')->middleware('throttle:5,1,schedule_claim');
        Route::get('/not-me', [RoleClaimController::class, 'claimNotMe'])->name('role.claim.not_me')->middleware('throttle:20,1,schedule_claim');
        Route::post('/not-me', [RoleClaimController::class, 'claimNotMeSubmit'])->name('role.claim.not_me.submit')->middleware('throttle:5,1,schedule_takedown');
        // Account-less audience capture. The path segment is NOT "subscribe": that URI is
        // already taken by the authenticated plan checkout (SubscriptionController@store, below),
        // whose group is registered first and would shadow this on selfhost.
        //
        // The throttle carries a prefix because an unprefixed one shares its bucket with every
        // other throttled route in this group - a visitor who just used the cart would arrive
        // pre-blocked. The real limit is the per-email one in the controller.
        Route::post('/audience/join', [RoleSubscriberController::class, 'store'])
            ->name('role.audience.join')->middleware(['throttle:5,1,audience_join', 'page_language']);
        // The same join, posted from the signup form a schedule embeds on its OWN website
        // (?embed=true&form=subscribe, issue #125). A route of its own because it is CSRF-exempt
        // (bootstrap/app.php): inside a cross-site iframe the SameSite=lax session cookie is never
        // sent, so every token check would 419. Nothing here reads the session or the signed-in
        // user, and the only effect is an unconfirmed row plus a double opt-in email, so the
        // exemption costs nothing the public form does not already allow. Same limiter bucket.
        Route::post('/audience/embed', [RoleSubscriberController::class, 'storeEmbed'])
            ->name('role.audience.join_embed')->middleware('throttle:5,1,audience_join');
        // Per-EVENT interest capture: "tell me when tickets go on sale, and if anything changes".
        // Separate from /audience/join above because the two consents are different asks - one
        // event versus a standing subscription - and the rows live in different tables.
        //
        // Prefixed throttle for the same reason as its neighbour: an unprefixed one shares a bucket
        // with every other throttled route on this host, so a visitor who had just used the cart
        // would arrive pre-blocked. The real limits are the per-email and per-event ones in the
        // controller, which an IP throttle cannot see.
        Route::post('/interest/join', [EventInterestController::class, 'store'])
            ->name('event.interest.join')->middleware(['throttle:5,1,event_interest_join', 'page_language']);
        // Promotion click-through. Counted and billed here, then redirected, so the
        // advertiser only pays for clicks that actually left this page.
        //
        // {hash} is constrained to the encodeId charset, matching the event routes below. Two
        // segments means this pattern sits in front of /{slug}/{id}, so an event slugged
        // "promo" would otherwise hand every one of its URLs to this controller; the
        // constraint at least keeps non-hash paths (/promo/photos and friends) on the event
        // routes where they belong.
        Route::get('/promo/{hash}', [PromotionController::class, 'click'])
            ->where(['hash' => '[A-Za-z0-9+=]+'])
            ->name('promo.click')->middleware('throttle:60,1');
        Route::get('/guest-add', [EventSubmissionController::class, 'showGuestImport'])->name('event.guest_import');
        Route::get('/guest-submit', [EventSubmissionController::class, 'showGuestSubmit'])->name('event.guest_submit');
        Route::get('/guest-submit/google', [EventSubmissionController::class, 'guestSubmitGoogle'])->name('event.guest_submit.google');
        Route::post('/guest-add', [EventSubmissionController::class, 'guestImport'])->name('event.guest_import.store')->middleware(['throttle:10,1,guest_add', 'page_language']);
        Route::post('/guest-add/check-email', [EventSubmissionController::class, 'checkEmail'])->name('event.check_email')->middleware(['throttle:10,1,guest_add_email', 'page_language']);
        // Named for the same reason the /claim routes are, and doubly so here: this is the SAME
        // controller method as sign_up.send_code, mailing the same code, and it was the one copy
        // left sharing the unprefixed per-IP bucket with every other throttled guest route on the
        // host. That pool mixes decay windows - /submit-comment is 20,60 - so one comment could
        // set an hour-long timer that then locked this out after five hits.
        Route::post('/guest-add/send-code', [RegisteredUserController::class, 'sendVerificationCode'])->name('event.guest_send_code')->middleware(['throttle:5,1,guest_add_code', 'page_language']);
        Route::get('/booking-request', [BookingRequestController::class, 'showBookingRequest'])->name('event.booking_request');
        Route::post('/booking-request', [BookingRequestController::class, 'bookingRequest'])->name('event.booking_request.store')->middleware(['throttle:10,1,booking_request', 'page_language']);
        // Appointments (Calendly-style booking). Registered before the /{slug} catch-alls below.
        Route::get('/book', [AppointmentController::class, 'showBook'])->name('appointments.book');
        Route::get('/book/{typeSlug}', [AppointmentController::class, 'showBookType'])->name('appointments.book_type');
        Route::get('/book/{typeSlug}/slots', [AppointmentController::class, 'slots'])->name('appointments.slots')->middleware(['throttle:60,1', 'page_language']);
        Route::post('/book/{typeSlug}', [AppointmentController::class, 'book'])->name('appointments.book.store')->middleware(['throttle:10,1', 'page_language']);
        Route::post('/guest-parse', [EventSubmissionController::class, 'guestParse'])->name('event.guest_parse')->middleware(['throttle:10,1', 'page_language']);
        Route::post('/guest-upload-image', [EventSubmissionController::class, 'guestUploadImage'])->name('event.guest_upload_image')->middleware(['throttle:20,1', 'page_language']);
        Route::get('/guest-search-youtube', [RoleVideoController::class, 'guestSearchYouTube'])->name('role.guest_search_youtube')->middleware('throttle:20,1');
        Route::post('/curate-event/{hash}', [EventListingController::class, 'curate'])->name('event.curate');
        Route::post('/submit-video/{event_hash}', [EventFanContentController::class, 'submitVideo'])->name('event.submit_video')->middleware(['throttle:10,60', 'page_language']);
        Route::post('/submit-comment/{event_hash}', [EventFanContentController::class, 'submitComment'])->name('event.submit_comment')->middleware(['throttle:20,60,submit_comment', 'page_language']);
        Route::post('/submit-photo/{event_hash}', [EventFanContentController::class, 'submitPhoto'])->name('event.submit_photo')->middleware(['throttle:10,60,submit_photo', 'page_language']);
        Route::post('/vote-poll/{event_hash}/{poll_hash}', [EventPollController::class, 'votePoll'])->name('event.vote_poll')->middleware(['throttle:30,60', 'page_language']);
        Route::post('/suggest-poll-option/{event_hash}/{poll_hash}', [EventPollController::class, 'suggestPollOption'])->name('event.suggest_poll_option')->middleware(['throttle:20,60', 'page_language']);
        Route::post('/event-password', [RoleGuestController::class, 'checkEventPassword'])->name('event.check_password')->middleware(['throttle:10,5', 'page_language']);
        Route::post('/promo-code/validate', [PromoCodeController::class, 'validate'])->name('promo_code.validate')->middleware(['throttle:20,1', 'page_language']);
        // Allocated seating, guest side. The hold token lives in the SESSION, never in the
        // payload, so one visitor cannot claim another's held seats by replaying a token.
        Route::get('/seating/state', [SeatingPickerController::class, 'state'])->name('seating.state')->middleware('throttle:120,1');
        Route::post('/seating/hold', [SeatingPickerController::class, 'hold'])->name('seating.hold')->middleware('throttle:60,1');
        Route::post('/checkout', [TicketCheckoutController::class, 'checkout'])->name('event.checkout')->middleware(['throttle:10,1,checkout', 'page_language']);
        Route::post('/rsvp', [TicketCheckoutController::class, 'rsvp'])->name('event.rsvp')->middleware(['throttle:10,1,rsvp', 'page_language']);
        Route::post('/waitlist/join', [WaitlistController::class, 'join'])->name('waitlist.join')->middleware(['throttle:10,1', 'page_language']);
        // The four sale-return routes below look a sale up by its encoded id, which is not secret
        // (and a legacy id is enumerable), so each is throttled. Prefixed: an unprefixed throttle
        // shares one per-IP bucket with every other guest route. GHSA-fc2p-5626-5rf4.
        Route::get('/checkout/success/{sale_id}/{date}', [TicketCheckoutController::class, 'success'])->name('checkout.success')->middleware(['throttle:100,1,checkout_return', 'page_language']);
        Route::get('/checkout/cancel/{sale_id}/{date}', [TicketCheckoutController::class, 'cancel'])->name('checkout.cancel')->middleware('throttle:100,1,checkout_return');
        Route::get('/payment/success/{sale_id}', [TicketCheckoutController::class, 'paymentUrlSuccess'])->name('payment_url.success')->middleware('throttle:30,1,payment_url');
        Route::get('/payment/cancel/{sale_id}', [TicketCheckoutController::class, 'paymentUrlCancel'])->name('payment_url.cancel')->middleware('throttle:30,1,payment_url');
        Route::get('/gift-cards', [GiftCardController::class, 'showPurchase'])->name('gift_card.purchase')->middleware('page_language');
        Route::post('/gift-cards', [GiftCardController::class, 'purchase'])->name('gift_card.purchase.store')->middleware(['throttle:10,1', 'page_language']);
        Route::get('/gift-cards/success/{gift_card_id}', [GiftCardController::class, 'success'])->name('gift_card.success')->middleware(['throttle:100,1', 'page_language']);
        Route::get('/gift-cards/cancel/{gift_card_id}', [GiftCardController::class, 'cancel'])->name('gift_card.cancel')->middleware(['throttle:100,1', 'page_language']);
        Route::get('/gift-cards/payment/success/{gift_card_id}', [GiftCardController::class, 'paymentUrlSuccess'])->name('gift_card.payment_url.success')->middleware('throttle:100,1');
        Route::get('/gift-cards/payment/cancel/{gift_card_id}', [GiftCardController::class, 'paymentUrlCancel'])->name('gift_card.payment_url.cancel')->middleware(['throttle:100,1', 'page_language']);
        Route::post('/gift-card/validate', [GiftCardController::class, 'validateCode'])->name('gift_card.validate')->middleware(['throttle:20,1', 'page_language']);
        // iCal download for Apple Calendar
        Route::get('/{slug}/{id}/ical', [FeedController::class, 'downloadIcal'])->where(['id' => '[A-Za-z0-9+=]+']);
        Route::get('/{slug}/{id}/{date}/ical', [FeedController::class, 'downloadIcal'])->where(['date' => '\d{4}-\d{2}-\d{2}', 'id' => '[A-Za-z0-9+=]+']);
        // Feed subscription endpoints
        Route::get('/feed/ical', [FeedController::class, 'icalFeed'])->name('feed.ical');
        Route::get('/feed/rss', [FeedController::class, 'rssFeed'])->name('feed.rss');
        // Carpool
        Route::get('/carpool/{event_hash}', [CarpoolController::class, 'index'])->name('carpool.index')->middleware('page_language:signed_out');
        Route::get('/carpool/{event_hash}/{date}', [CarpoolController::class, 'index'])->name('carpool.index_date')->middleware('page_language:signed_out')->where(['date' => '\d{4}-\d{2}-\d{2}']);
        Route::post('/carpool/{event_hash}/agree', [CarpoolController::class, 'agreeDisclaimer'])->name('carpool.agree_disclaimer')->middleware('throttle:5,1');
        Route::post('/carpool/{event_hash}/offer', [CarpoolController::class, 'storeOffer'])->name('carpool.store_offer')->middleware('throttle:10,60');
        Route::post('/carpool/{event_hash}/offer/{offer_hash}/cancel', [CarpoolController::class, 'cancelOffer'])->name('carpool.cancel_offer')->middleware('throttle:10,1');
        Route::post('/carpool/{event_hash}/offer/{offer_hash}/spots', [CarpoolController::class, 'updateSpots'])->name('carpool.update_spots')->middleware('throttle:10,1');
        Route::post('/carpool/{event_hash}/offer/{offer_hash}/request', [CarpoolController::class, 'requestRide'])->name('carpool.request_ride')->middleware('throttle:10,60');
        Route::post('/carpool/{event_hash}/request/{request_hash}/cancel', [CarpoolController::class, 'cancelRequest'])->name('carpool.cancel_request')->middleware('throttle:10,1');
        Route::post('/carpool/{event_hash}/offer/{offer_hash}/approve/{request_hash}', [CarpoolController::class, 'approveRequest'])->name('carpool.approve')->middleware('throttle:10,1');
        Route::post('/carpool/{event_hash}/offer/{offer_hash}/decline/{request_hash}', [CarpoolController::class, 'declineRequest'])->name('carpool.decline')->middleware('throttle:10,1');
        Route::post('/carpool/{event_hash}/offer/{offer_hash}/review', [CarpoolController::class, 'storeReview'])->name('carpool.store_review')->middleware('throttle:5,60');
        Route::post('/carpool/{event_hash}/offer/{offer_hash}/report/{user_hash}', [CarpoolController::class, 'report'])->name('carpool.report')->middleware('throttle:5,60');
        // Static map image (must be before catch-all /{slug}/{id} routes)
        Route::get('/map-image/{id}', [ImageProxyController::class, 'mapImage']);
        Route::get('/yt-thumb/{id}', [ImageProxyController::class, 'youtubeThumbnail'])->where('id', '[A-Za-z0-9_-]{11}')->middleware('throttle:300,1');

        // Photo gallery
        Route::get('/{slug}/{id}/{date}/photos', [EventFanContentController::class, 'photoGallery'])->where(['date' => '\d{4}-\d{2}-\d{2}', 'id' => '[A-Za-z0-9+=]+']);
        Route::get('/{slug}/{id}/photos', [EventFanContentController::class, 'photoGallery'])->where(['id' => '[A-Za-z0-9+=]+']);
        Route::get('/{slug}/photos', [EventFanContentController::class, 'photoGallery']);

        // Event with ID and date (recurring)
        Route::get('/{slug}/{id}/{date}', [RoleGuestController::class, 'viewGuest'])
            ->name('event.view_guest_full')
            ->where(['date' => '\d{4}-\d{2}-\d{2}', 'id' => '[A-Za-z0-9+=]+']);

        // Event with ID only
        Route::get('/{slug}/{id}', [RoleGuestController::class, 'viewGuest'])
            ->name('event.view_guest_with_id')
            ->where(['id' => '[A-Za-z0-9+=]+']);

        // Existing catch-all remains last
        Route::get('/{slug}', [RoleGuestController::class, 'viewGuest'])->name('event.view_guest');
    });
} else {
    Route::post('/test_database', [SetupController::class, 'testDatabase'])->name('app.test_database');
}
