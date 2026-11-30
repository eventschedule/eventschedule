<?php

use App\Http\Controllers\AdminAnalyticsController;
use App\Http\Controllers\AdminAppUpdateController;
use App\Http\Controllers\AdminBlockController;
use App\Http\Controllers\AdminBoostController;
use App\Http\Controllers\AdminCalendarPrivacyController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminCopyController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminDomainController;
use App\Http\Controllers\AdminFederationController;
use App\Http\Controllers\AdminFeedController;
use App\Http\Controllers\AdminGrowthController;
use App\Http\Controllers\AdminLegalController;
use App\Http\Controllers\AdminLogController;
use App\Http\Controllers\AdminMailReviewController;
use App\Http\Controllers\AdminNewsletterController;
use App\Http\Controllers\AdminNewsletterSegmentController;
use App\Http\Controllers\AdminNewsletterSendController;
use App\Http\Controllers\AdminNewsletterTemplateController;
use App\Http\Controllers\AdminQueueController;
use App\Http\Controllers\AdminRealtimeController;
use App\Http\Controllers\AdminReferralController;
use App\Http\Controllers\AdminRevenueController;
use App\Http\Controllers\AdminSaleController;
use App\Http\Controllers\AdminScheduleController;
use App\Http\Controllers\AdminSettingsController;
use App\Http\Controllers\AdminTranslationController;
use App\Http\Controllers\AdminUsageController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\Api\ApiSettingsController;
use App\Http\Controllers\AppController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AppointmentTypeController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\BoostController;
use App\Http\Controllers\BoostPartnerAdminController;
use App\Http\Controllers\BoostPartnerController;
use App\Http\Controllers\BoostPartnerSettingsController;
use App\Http\Controllers\BoxOfficeController;
use App\Http\Controllers\CalDAVController;
use App\Http\Controllers\CalendarReviewController;
use App\Http\Controllers\CarpoolController;
use App\Http\Controllers\CheckInController;
use App\Http\Controllers\EmbedScriptController;
use App\Http\Controllers\EventbriteController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventFanContentController;
use App\Http\Controllers\EventFeedController;
use App\Http\Controllers\EventImportController;
use App\Http\Controllers\EventInterestController;
use App\Http\Controllers\EventPollController;
use App\Http\Controllers\EventSubmissionController;
use App\Http\Controllers\EventTemplateController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\GiftCardController;
use App\Http\Controllers\GoogleCalendarController;
use App\Http\Controllers\GoogleCalendarWebhookController;
use App\Http\Controllers\GraphicController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InstallmentController;
use App\Http\Controllers\InvoiceNinjaController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\MetaAdsWebhookController;
use App\Http\Controllers\MicrosoftCalendarController;
use App\Http\Controllers\MicrosoftCalendarWebhookController;
use App\Http\Controllers\NewsletterAbTestController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\NewsletterSegmentController;
use App\Http\Controllers\NewsletterSendController;
use App\Http\Controllers\NewsletterTemplateController;
use App\Http\Controllers\NewsletterTrackingController;
use App\Http\Controllers\NotificationEmailController;
use App\Http\Controllers\ParticipantBookingController;
use App\Http\Controllers\PaymentGatewayController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PromoCodeController;
use App\Http\Controllers\PromoterLinkController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\RealtimeController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\RoleAdminController;
use App\Http\Controllers\RoleAiController;
use App\Http\Controllers\RoleCalendarController;
use App\Http\Controllers\RoleClaimController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RoleFollowController;
use App\Http\Controllers\RoleGuestController;
use App\Http\Controllers\RoleMailTestController;
use App\Http\Controllers\RoleMergeController;
use App\Http\Controllers\RoleSearchController;
use App\Http\Controllers\RoleSubscriberController;
use App\Http\Controllers\RoleTeamController;
use App\Http\Controllers\RoleTransferController;
use App\Http\Controllers\RoleUnsubscribeController;
use App\Http\Controllers\RoleVerificationController;
use App\Http\Controllers\RoleVideoController;
use App\Http\Controllers\SaleAdminController;
use App\Http\Controllers\SaleImportController;
use App\Http\Controllers\SeatingPickerController;
use App\Http\Controllers\SeatingPlanController;
use App\Http\Controllers\SetupGuideController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StripeController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\SubscriptionWebhookController;
use App\Http\Controllers\SupportChatController;
use App\Http\Controllers\SupportChatGuestController;
use App\Http\Controllers\TicketCheckoutController;
use App\Http\Controllers\TicketHolderController;
use App\Http\Controllers\TicketPassController;
use App\Http\Controllers\TicketScanController;
use App\Http\Controllers\VendorMapController;
use App\Http\Controllers\VendorMapLayoutController;
use App\Http\Controllers\VendorMapPublicController;
use App\Http\Controllers\VendorSpotController;
use App\Http\Controllers\VenueMapController;
use App\Http\Controllers\WaitlistController;
use App\Http\Controllers\WebhookSettingsController;
use App\Http\Controllers\WhatsAppWebhookController;
use App\Services\GraphicLink;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Outside 'web' for the reason the sitemap routes are: crawler traffic never needs a session, and
// the group's StartSession set a cookie on every fetch, which also stops the CDN caching the body.
// ResolveCustomDomain is global middleware, so a custom domain still gets its own Sitemap line.
Route::get('/robots.txt', [AppController::class, 'robots'])->withoutMiddleware('web');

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
        // app called "Event Schedule" showing our logo as its splash - see AppController::manifest.
        Route::get('/manifest.webmanifest', [AppController::class, 'manifest'])
            ->name('role.manifest')
            ->withoutMiddleware('web');
        Route::get('/api/past-events', [RoleCalendarController::class, 'listPastEvents'])->name('role.list_past_events');
        Route::get('/api/calendar-events', [RoleCalendarController::class, 'calendarEvents'])->name('role.calendar_events');
        // The venue map's venues (App\Services\VenueMap). Its own named bucket: an unnamed throttle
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
        Route::post('/follow', [RoleFollowController::class, 'follow'])->name('role.follow');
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
            ->name('role.audience.join')->middleware('throttle:5,1,audience_join');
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
            ->name('event.interest.join')->middleware('throttle:5,1,event_interest_join');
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
        Route::post('/guest-add', [EventSubmissionController::class, 'guestImport'])->name('event.guest_import.store')->middleware('throttle:10,1,guest_add');
        Route::post('/guest-add/check-email', [EventSubmissionController::class, 'checkEmail'])->name('event.check_email')->middleware('throttle:10,1,guest_add_email');
        // Named for the same reason the /claim routes are, and doubly so here: this is the SAME
        // controller method as sign_up.send_code, mailing the same code, and it was the one copy
        // left sharing the unprefixed per-IP bucket with every other throttled guest route on the
        // host. That pool mixes decay windows - /submit-comment is 20,60 - so one comment could
        // set an hour-long timer that then locked this out after five hits.
        Route::post('/guest-add/send-code', [RegisteredUserController::class, 'sendVerificationCode'])->name('event.guest_send_code')->middleware('throttle:5,1,guest_add_code');
        Route::get('/booking-request', [EventSubmissionController::class, 'showBookingRequest'])->name('event.booking_request');
        Route::post('/booking-request', [EventSubmissionController::class, 'bookingRequest'])->name('event.booking_request.store')->middleware('throttle:10,1,booking_request');
        // Appointments (Calendly-style booking). Registered before the /{slug} catch-alls below.
        Route::get('/book', [AppointmentController::class, 'showBook'])->name('appointments.book');
        Route::get('/book/{typeSlug}', [AppointmentController::class, 'showBookType'])->name('appointments.book_type');
        Route::get('/book/{typeSlug}/slots', [AppointmentController::class, 'slots'])->name('appointments.slots')->middleware('throttle:60,1');
        Route::post('/book/{typeSlug}', [AppointmentController::class, 'book'])->name('appointments.book.store')->middleware('throttle:10,1');
        Route::post('/guest-parse', [EventSubmissionController::class, 'guestParse'])->name('event.guest_parse')->middleware('throttle:10,1');
        Route::post('/guest-upload-image', [EventSubmissionController::class, 'guestUploadImage'])->name('event.guest_upload_image')->middleware('throttle:20,1');
        Route::get('/guest-search-youtube', [RoleVideoController::class, 'guestSearchYouTube'])->name('role.guest_search_youtube');
        Route::post('/curate-event/{hash}', [EventController::class, 'curate'])->name('event.curate');
        Route::post('/submit-video/{event_hash}', [EventFanContentController::class, 'submitVideo'])->name('event.submit_video')->middleware('throttle:10,60');
        Route::post('/submit-comment/{event_hash}', [EventFanContentController::class, 'submitComment'])->name('event.submit_comment')->middleware('throttle:20,60,submit_comment');
        Route::post('/submit-photo/{event_hash}', [EventFanContentController::class, 'submitPhoto'])->name('event.submit_photo')->middleware('throttle:10,60,submit_photo');
        Route::post('/vote-poll/{event_hash}/{poll_hash}', [EventPollController::class, 'votePoll'])->name('event.vote_poll')->middleware('throttle:30,60');
        Route::post('/suggest-poll-option/{event_hash}/{poll_hash}', [EventPollController::class, 'suggestPollOption'])->name('event.suggest_poll_option')->middleware('throttle:20,60');
        Route::post('/event-password', [RoleGuestController::class, 'checkEventPassword'])->name('event.check_password')->middleware('throttle:10,5');
        Route::post('/promo-code/validate', [PromoCodeController::class, 'validate'])->name('promo_code.validate')->middleware('throttle:20,1');
        // Allocated seating, guest side. The hold token lives in the SESSION, never in the
        // payload, so one visitor cannot claim another's held seats by replaying a token.
        Route::get('/seating/state', [SeatingPickerController::class, 'state'])->name('seating.state')->middleware('throttle:120,1');
        Route::post('/seating/hold', [SeatingPickerController::class, 'hold'])->name('seating.hold')->middleware('throttle:60,1');
        Route::post('/checkout', [TicketCheckoutController::class, 'checkout'])->name('event.checkout')->middleware('throttle:10,1,checkout');
        Route::post('/rsvp', [TicketCheckoutController::class, 'rsvp'])->name('event.rsvp')->middleware('throttle:10,1,rsvp');
        Route::post('/waitlist/join', [WaitlistController::class, 'join'])->name('waitlist.join')->middleware('throttle:10,1');
        // The four sale-return routes below look a sale up by its encoded id, which is not secret
        // (and a legacy id is enumerable), so each is throttled. Prefixed: an unprefixed throttle
        // shares one per-IP bucket with every other guest route. GHSA-fc2p-5626-5rf4.
        Route::get('/checkout/success/{sale_id}/{date}', [TicketCheckoutController::class, 'success'])->name('checkout.success')->middleware('throttle:100,1,checkout_return');
        Route::get('/checkout/cancel/{sale_id}/{date}', [TicketCheckoutController::class, 'cancel'])->name('checkout.cancel')->middleware('throttle:100,1,checkout_return');
        Route::get('/payment/success/{sale_id}', [TicketCheckoutController::class, 'paymentUrlSuccess'])->name('payment_url.success')->middleware('throttle:30,1,payment_url');
        Route::get('/payment/cancel/{sale_id}', [TicketCheckoutController::class, 'paymentUrlCancel'])->name('payment_url.cancel')->middleware('throttle:30,1,payment_url');
        Route::get('/gift-cards', [GiftCardController::class, 'showPurchase'])->name('gift_card.purchase');
        Route::post('/gift-cards', [GiftCardController::class, 'purchase'])->name('gift_card.purchase.store')->middleware('throttle:10,1');
        Route::get('/gift-cards/success/{gift_card_id}', [GiftCardController::class, 'success'])->name('gift_card.success')->middleware('throttle:100,1');
        Route::get('/gift-cards/cancel/{gift_card_id}', [GiftCardController::class, 'cancel'])->name('gift_card.cancel')->middleware('throttle:100,1');
        Route::get('/gift-cards/payment/success/{gift_card_id}', [GiftCardController::class, 'paymentUrlSuccess'])->name('gift_card.payment_url.success')->middleware('throttle:100,1');
        Route::get('/gift-cards/payment/cancel/{gift_card_id}', [GiftCardController::class, 'paymentUrlCancel'])->name('gift_card.payment_url.cancel')->middleware('throttle:100,1');
        Route::post('/gift-card/validate', [GiftCardController::class, 'validateCode'])->name('gift_card.validate')->middleware('throttle:20,1');
        // iCal download for Apple Calendar
        Route::get('/{slug}/{id}/ical', [EventController::class, 'downloadIcal'])->where(['id' => '[A-Za-z0-9+=]+']);
        Route::get('/{slug}/{id}/{date}/ical', [EventController::class, 'downloadIcal'])->where(['date' => '\d{4}-\d{2}-\d{2}', 'id' => '[A-Za-z0-9+=]+']);
        // Feed subscription endpoints
        Route::get('/feed/ical', [FeedController::class, 'icalFeed'])->name('feed.ical');
        Route::get('/feed/rss', [FeedController::class, 'rssFeed'])->name('feed.rss');
        // Carpool
        Route::get('/carpool/{event_hash}', [CarpoolController::class, 'index'])->name('carpool.index');
        Route::get('/carpool/{event_hash}/{date}', [CarpoolController::class, 'index'])->name('carpool.index_date')->where(['date' => '\d{4}-\d{2}-\d{2}']);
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
        Route::get('/map-image/{id}', [AppController::class, 'mapImage']);
        Route::get('/yt-thumb/{id}', [AppController::class, 'youtubeThumbnail'])->where('id', '[A-Za-z0-9_-]{11}')->middleware('throttle:300,1');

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
    Route::post('/test_database', [AppController::class, 'testDatabase'])->name('app.test_database');
}

// The platform's own web app manifest, for the admin portal and the apex. Deliberately below the
// tenant group above rather than beside /robots.txt at the top of this file: a domain-less route
// registered first matches on tenant subdomains too, and would hand every schedule the Event
// Schedule identity - which is the thing AppController::manifest() exists to stop.
// withoutMiddleware('web') on all three registrations for the same reason the sitemap routes use
// it, plus one this file did not have before: until now /manifest.webmanifest was a static file
// that never reached Laravel, so putting it in the web group would start counting a browser's
// manifest fetch as a marketing visit (TrackMarketingVisit) and attach a session cookie that stops
// the CDN caching it.
Route::get('/manifest.webmanifest', [AppController::class, 'manifest'])
    ->name('app.manifest')
    ->withoutMiddleware('web');

// Self-update is available on any non-nexus install (selfhosted or a self-hosted SaaS).
// On a multi-tenant self-hosted SaaS it is operator-only (the 'admin' middleware,
// EnsureUserIsAdmin, so a tenant cannot trigger a global update); on a plain selfhost the
// install's admins may trigger it, or any authenticated user while it has no admin at all.
//
// Registered on every install and gated at runtime by can_self_update() inside
// AppController::update(), rather than wrapped in a registration-time if. Two reasons:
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
// POST only. AppController::update() downloads a release, overwrites application files and runs
// migrate --force, so a GET made it reachable by an <img src="/update">, a link prefetch or a
// crawler riding an authenticated session, with CSRF not applying to GET at all. Nothing links to
// route('app.update'), and the in-gate counterpart admin.app_update.run is already POST-only.
Route::post('/update', [AppController::class, 'update'])
    ->name('app.update')
    ->middleware($updateMiddleware);

require __DIR__.'/auth.php';

// /sitemap.xml is a sitemap index; the children are streamed.
//
// The bodies are served uncompressed and the CDN negotiates gzip/br from Accept-Encoding. The
// .xml.gz paths are legacy: they used to serve the same XML under a Content-Encoding: gzip
// transport header, which is not what a .gz sitemap is (that has to be a gzip *file*), and any
// proxy that re-negotiates encoding - Cloudflare does - turned the same URL into plain XML for
// callers that did not ask for gzip. They now redirect onto the canonical .xml, which is also the
// only URL robots.txt advertises and therefore the only one authorised to cross-submit the tenant
// and custom-domain URLs the children are made of.
//
// The sitemap paths sit outside 'web' because this is pure crawler traffic that never needs a
// session: the group's StartSession and CSRF middleware attach laravel_session and XSRF-TOKEN
// cookies, and a response carrying Set-Cookie is never cached by Cloudflare, which would make the
// sitemap's Cache-Control header pointless. The group NAME is used rather than a list of classes
// so this keeps covering whatever bootstrap/app.php puts in the group. Global middleware still
// applies.
$sitemapSections = 'pages|blog-[0-9]+|schedules-[0-9]+|events-[0-9]+';

$sitemapRoutes = function () use ($sitemapSections) {
    Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
    // The {section} constraint keeps an unknown name from reaching the controller.
    Route::get('/sitemap-{section}.xml', [SitemapController::class, 'section'])
        ->where('section', $sitemapSections)
        ->name('sitemap.section');

    // A closure rather than Route::permanentRedirect(), which appends any route parameter it did
    // not consume in the target as a query string.
    Route::get('/sitemap.xml.gz', fn () => redirect('/sitemap.xml', 301))->name('sitemap.gz');
    Route::get('/sitemap-{section}.xml.gz', fn (string $section) => redirect('/sitemap-'.$section.'.xml', 301))
        ->where('section', $sitemapSections)
        ->name('sitemap.section_gz');
};

if (config('app.hosted') && ! config('app.is_testing')) {
    // Pin to the canonical host. Without this the domain-less routes also match on app. and www.
    // (the tenant group above excludes those two subdomains), and url() resolves against the
    // request host, so those hosts would serve a sitemap full of URLs that do not exist there.
    // Tenant subdomains, blog. and custom domains are already covered by the /{slug} catch-all in
    // the group above, which is the correct outcome - they should not serve the global sitemap.
    Route::domain(_base_domain())->withoutMiddleware('web')->group($sitemapRoutes);

    // www. is the one host that has to answer rather than fall through: it is a plausible thing to
    // submit to a search console, and without this the /{slug} catch-all sends it to the dashboard,
    // which reads as an unfetchable sitemap. Everything else on www. already 301s to the apex.
    Route::domain('www.'._base_domain())->withoutMiddleware('web')->group(function () use ($sitemapSections) {
        $apex = 'https://'._base_domain();

        foreach (['/sitemap.xml', '/sitemap.xml.gz'] as $path) {
            Route::get($path, fn () => redirect($apex.'/sitemap.xml', 301));
        }

        foreach (['/sitemap-{section}.xml', '/sitemap-{section}.xml.gz'] as $path) {
            Route::get($path, fn (string $section) => redirect($apex.'/sitemap-'.$section.'.xml', 301))
                ->where('section', $sitemapSections);
        }
    });
} else {
    // Selfhost is path-routed on an arbitrary host, so no domain constraint.
    Route::withoutMiddleware('web')->group($sitemapRoutes);
}
Route::get('/unsubscribe', [RoleUnsubscribeController::class, 'showUnsubscribe'])->name('role.show_unsubscribe');
Route::post('/unsubscribe', [RoleUnsubscribeController::class, 'unsubscribe'])->name('role.unsubscribe')->middleware('throttle:2,2');
// RFC 8058 one-click, signed (UrlUtils::roleUnsubscribeOneClickUrl). CSRF-exempt in bootstrap/app.php.
Route::post('/unsubscribe/one-click', [RoleUnsubscribeController::class, 'unsubscribeOneClick'])->name('role.unsubscribe.one_click')->middleware('throttle:user_unsubscribe');
// A mail app that opens the same link in a browser sends a GET: hand it to the unsubscribe page.
Route::get('/unsubscribe/one-click', [RoleUnsubscribeController::class, 'showUnsubscribeOneClick'])->middleware('throttle:user_unsubscribe');
// Account-wide email opt-out (users.is_subscribed). Same GET-shows / POST-acts split as /sub/u and
// /int/u below: the link ships in high-volume mail (event request decisions, the owner digest, the
// nudges), and a mutating GET is fetched by corporate mail scanners, which would opt people out of
// every email we send without their ever clicking. The POST is CSRF-exempt in bootstrap/app.php so a
// mail client's RFC 8058 one-click works; the HMAC over the email is what authorises it. Throttled
// per signed address, not per IP - see user_unsubscribe in AppServiceProvider.
Route::get('/user/unsubscribe', [RoleUnsubscribeController::class, 'showUnsubscribeUser'])->name('user.unsubscribe')->middleware('throttle:user_unsubscribe');
Route::post('/user/unsubscribe', [RoleUnsubscribeController::class, 'unsubscribeUser'])->name('user.unsubscribe.confirm')->middleware('throttle:user_unsubscribe');
Route::post('/clear-pending-request', [EventSubmissionController::class, 'clearPendingRequest'])->name('event.clear_pending_request');

// The Events graphic at its public address, for a screen or a website (GraphicLink). Outside the
// web group: a screen keeps no cookie, so every request would otherwise start a session. Under
// /events, which no schedule can be named (Subdomains::RESERVED_SUBDOMAINS), so on a selfhost install it
// cannot answer for a schedule's own /{subdomain}/... pages.
Route::get('/events/graphic/{key}.png', [GraphicController::class, 'publicImage'])->name('graphic.link')->where('key', GraphicLink::KEY_PATTERN)->withoutMiddleware('web')->middleware('throttle:60,1,graphic_link');

// Newsletter tracking routes (public, no auth)
Route::get('/nl/o/{token}', [NewsletterTrackingController::class, 'trackOpen'])->name('newsletter.track_open')->middleware('throttle:60,1');
// The link a newsletter carries is signed for its own address. Ahead of the older form below,
// whose encodedUrl takes anything.
Route::get('/nl/c/{token}/{signature}/{encodedUrl}', [NewsletterTrackingController::class, 'trackSignedClick'])->name('newsletter.track_signed_click')->where(['signature' => '[0-9a-f]{32}', 'encodedUrl' => '[A-Za-z0-9_-]+'])->middleware('throttle:60,1');
Route::get('/nl/c/{token}/{encodedUrl}', [NewsletterTrackingController::class, 'trackClick'])->name('newsletter.track_click')->where('encodedUrl', '.*')->middleware('throttle:60,1');
Route::get('/nl/u/{token}', [NewsletterTrackingController::class, 'showUnsubscribe'])->name('newsletter.show_unsubscribe');
Route::post('/nl/u/{token}', [NewsletterTrackingController::class, 'unsubscribe'])->name('newsletter.unsubscribe')->middleware('throttle:newsletter_unsubscribe');

// Audience subscription confirm / unsubscribe (public, no auth). Top level for the same reason as
// the /nl/* block above. 'sub' is reserved in Role::cleanSubdomain() so no schedule can shadow it.
// Prefixed throttles. An unprefixed one shares its per-IP bucket with every other unprefixed
// throttled route at this level, including /nl/u/* - so unsubscribing from a newsletter and then
// from an audience subscription inside two minutes would return 429, and a 429 on an unsubscribe
// link is exactly what produces a spam complaint.
// Confirm is a GET page plus a POST that mutates, mirroring the /sub/u/* pair below. A GET that
// confirmed was fetched by corporate mail gateways (Safe Links, Proofpoint) before the recipient
// saw it, which both completed the subscription and deleted their shared newsletter suppression
// row. See RoleSubscriberController::showConfirm().
//
// app_subdomain on the GET, and ONLY on the GET. sendConfirmation() builds the link with a bare
// route() from inside store(), which is served on the tenant host - so on hosted the confirm link
// is {subdomain}.eventschedule.com/sub/c/..., and on a schedule with a custom domain it is
// customdomain.com/sub/c/.... ResolveCustomDomain nulls session.domain per-request on a
// custom-domain host, so Auth::login() in claimAccount() would write a host-only cookie there and
// the redirect to app_url(route('following')) would arrive signed out. RedirectToAppSubdomain
// preserves the request URI, so the token survives the hop and links already in inboxes keep
// working. Never on the POST: a 302 downgrades it to a GET.
Route::get('/sub/c/{token}', [RoleSubscriberController::class, 'showConfirm'])->name('subscriber.show_confirm')->middleware(['app_subdomain', 'throttle:10,1,audience_confirm']);
Route::post('/sub/c/{token}', [RoleSubscriberController::class, 'confirm'])->name('subscriber.confirm')->middleware('throttle:10,1,audience_confirm');
// The GET half of confirm()'s post/redirect/get, and the one-shot "set a password" post. Both read
// the claim credential from the session, never from the request - see claimState().
Route::get('/sub/done', [RoleSubscriberController::class, 'confirmed'])->name('subscriber.confirmed')->middleware('app_subdomain');
Route::post('/sub/account', [RoleSubscriberController::class, 'claimAccount'])->name('subscriber.claim_account')->middleware('throttle:5,1,audience_claim');
// "Manage your account", the durable link in every announcement and newsletter footer. Same
// GET-shows / POST-acts split as the pair above and below, for the same mail-gateway reason.
//
// The POST is deliberately NOT in bootstrap/app.php's CSRF exemption list, unlike /sub/u below:
// that one is exempt so a mail client's RFC 8058 one-click works, and nothing posts to this except
// the form the GET rendered. Exempting it would make it a blind cross-site mail trigger.
//
// No app_subdomain: nothing here signs anybody in, so the tenant-host cookie problem that forced it
// onto /sub/c does not arise. Throttles keyed on the token, like audience_unsubscribe - a link that
// ships in an email footer must not share a budget with everyone behind one corporate gateway.
Route::get('/sub/m/{token}', [RoleSubscriberController::class, 'showManage'])->name('subscriber.show_manage')->middleware('throttle:audience_manage');
Route::post('/sub/m/{token}', [RoleSubscriberController::class, 'sendSetPassword'])->name('subscriber.send_set_password')->middleware('throttle:audience_set_password');
Route::get('/sub/u/{token}', [RoleSubscriberController::class, 'showUnsubscribe'])->name('subscriber.show_unsubscribe');
Route::post('/sub/u/{token}', [RoleSubscriberController::class, 'unsubscribe'])->name('subscriber.unsubscribe')->middleware('throttle:audience_unsubscribe');
// Event-interest unsubscribe. Same GET-shows / POST-acts split as /sub/u above: a mutating GET is
// fetched by corporate mail scanners, which would unsubscribe people who never clicked. The POST is
// CSRF-exempt in bootstrap/app.php so a mail client's RFC 8058 one-click works.
Route::get('/int/u/{token}', [EventInterestController::class, 'showUnsubscribe'])->name('event.interest.show_unsubscribe')->middleware('app_subdomain');
Route::post('/int/u/{token}', [EventInterestController::class, 'unsubscribe'])->name('event.interest.unsubscribe')->middleware('throttle:audience_unsubscribe');
// A schedule's shared notification address (issue #124). Same GET-shows / POST-acts split, for
// the same mail-scanner reason, and signed links whose token is derived from the address, so no
// login is needed: the people reading a shared inbox may have no account. Signed without a host
// and checked with hasValidSignature(false) - see NotificationEmailService::verifyUrl(). The
// unsubscribe POST is CSRF-exempt in bootstrap/app.php for RFC 8058 one-click; the confirm POST
// deliberately is not, since nothing but the form the GET rendered should post to it.
// 'ne' is two letters, so no schedule can ever be named it.
Route::get('/ne/c/{role}/{token}', [NotificationEmailController::class, 'showConfirm'])->name('notification_email.show_confirm')->middleware('throttle:10,1,notification_email_confirm');
Route::post('/ne/c/{role}/{token}', [NotificationEmailController::class, 'confirm'])->name('notification_email.confirm')->middleware('throttle:10,1,notification_email_confirm');
Route::get('/ne/u/{role}/{token}', [NotificationEmailController::class, 'showUnsubscribe'])->name('notification_email.show_unsubscribe');
Route::post('/ne/u/{role}/{token}', [NotificationEmailController::class, 'unsubscribe'])->name('notification_email.unsubscribe')->middleware('throttle:notification_email_unsubscribe');

// Schedule ownership handover, recipient side (discussion #119).
//
// Top level rather than nested under /{subdomain}, so all three sit on the host the emailed
// link points at (app_url()) - which on hosted is where the auth session cookie applies. That
// costs the same theoretical selfhost shadowing the /nl/* routes above already accept: a
// schedule whose subdomain were literally "schedule-transfer" would lose these paths.
// Role::generateSubdomain()'s reserved list stops one ever being auto-assigned.
//
// The GET is public because the invitee may have no account yet; the token identifies the
// offer but never authorises it, so accepting is auth-gated and additionally requires being
// signed in as the address the offer was sent to.
Route::get('/schedule-transfer/{token}', [RoleTransferController::class, 'showTransfer'])->name('role.transfer.show')->middleware('throttle:20,1');
Route::post('/schedule-transfer/{token}/accept', [RoleTransferController::class, 'acceptTransfer'])->name('role.transfer.accept')->middleware(['auth', 'verified', 'throttle:10,1']);
Route::post('/schedule-transfer/{token}/decline', [RoleTransferController::class, 'declineTransfer'])->name('role.transfer.decline')->middleware(['auth', 'verified', 'throttle:10,1']);

Route::post('/stripe/webhook', [StripeController::class, 'webhook'])->name('stripe.webhook');
Route::post('/stripe/subscription-webhook', [SubscriptionWebhookController::class, 'handleWebhook'])->name('stripe.subscription_webhook');
Route::post('/invoiceninja/webhook/{secret?}', [InvoiceNinjaController::class, 'webhook'])->name('invoiceninja.webhook')->middleware('throttle:60,1');
Route::post('/invoiceninja/purchase-webhook/{sale}', [InvoiceNinjaController::class, 'purchaseWebhook'])->name('invoiceninja.purchase_webhook')->middleware('throttle:60,1');
Route::post('/invoiceninja/event-purchase-webhook/{event}', [InvoiceNinjaController::class, 'eventPurchaseWebhook'])->name('invoiceninja.event_purchase_webhook')->middleware('throttle:60,1');

// Generic payment gateway endpoints (no auth required).
//
// One set of routes for every gateway, present and future: the {gateway} segment selects the driver,
// so adding a gateway needs no route, no controller and no CSRF exemption of its own. The four
// bespoke webhook endpoints above predate this and keep their URLs, because those are registered in
// external dashboards and in live Invoice Ninja installs - repointing them would silently stop real
// sales from settling.
//
// Domain-less on purpose. A notify_url is generated at checkout and handed to the provider, so it has
// to keep working no matter which host the buyer arrived on. Registration ORDER is what protects
// them: they sit ~1350 lines before the selfhost /{subdomain}/... catch-alls, so they always win.
// 'payments' is also reserved for NEW schedules on hosted (Role::cleanSubdomain gates the list on
// app.hosted), but a pre-existing selfhost schedule literally named "payments" would lose these
// four path segments to the routes below - acceptable, and worth knowing.
Route::post('/payments/{gateway}/webhook/{sale_id?}', [PaymentWebhookController::class, 'handle'])
    ->name('payments.webhook')->middleware('throttle:120,1');
// GET and POST both: most gateways bring the buyer back with a redirect, some post the form back.
Route::match(['get', 'post'], '/payments/{gateway}/return/{sale_id}', [PaymentGatewayController::class, 'handleReturn'])
    ->name('payments.return')->middleware('throttle:100,1');
Route::match(['get', 'post'], '/payments/{gateway}/cancel/{sale_id}', [PaymentGatewayController::class, 'handleCancel'])
    ->name('payments.cancel')->middleware('throttle:100,1');

// Google Calendar webhook routes (no auth required)
Route::get('/google-calendar/webhook', [GoogleCalendarWebhookController::class, 'verify'])->name('google.calendar.webhook.verify')->middleware('throttle:10,1');
Route::post('/google-calendar/webhook', [GoogleCalendarWebhookController::class, 'handle'])->name('google.calendar.webhook.handle')->middleware('throttle:60,1');

// Microsoft (Outlook) Calendar webhook routes (no auth required)
Route::get('/microsoft-calendar/webhook', [MicrosoftCalendarWebhookController::class, 'verify'])->name('microsoft.calendar.webhook.verify')->middleware('throttle:10,1');
Route::post('/microsoft-calendar/webhook', [MicrosoftCalendarWebhookController::class, 'handle'])->name('microsoft.calendar.webhook.handle')->middleware('throttle:60,1');

// Meta Ads webhook routes (no auth required)
Route::get('/webhooks/meta', [MetaAdsWebhookController::class, 'verify'])->name('meta.webhook.verify')->middleware('throttle:10,1');
Route::post('/webhooks/meta', [MetaAdsWebhookController::class, 'handle'])->name('meta.webhook.handle')->middleware('throttle:60,1');
// Facebook Login for Business (boost partners): Meta calls these when a person removes the app or
// asks for their data to be deleted. Both clear that person's stored token.
Route::post('/webhooks/meta/deauthorize', [BoostPartnerSettingsController::class, 'deauthorize'])->name('meta.webhook.deauthorize')->middleware('throttle:60,1');
Route::post('/webhooks/meta/data-deletion', [BoostPartnerSettingsController::class, 'dataDeletion'])->name('meta.webhook.data_deletion')->middleware('throttle:60,1');

// WhatsApp webhook route (no auth required)
Route::post('/api/whatsapp/webhook', [WhatsAppWebhookController::class, 'handle'])->name('whatsapp.webhook')->middleware('throttle:60,1');

// The third throttle argument is load-bearing, for the same reason it is on the appointment block
// below: for a guest the limiter key is $prefix.sha1(domain|ip) with no route name in it, so every
// unprefixed guest route shares ONE counter and the tightest limit governs all of them. At 5/min
// these two were the tightest in the file, so ordinary traffic on /ticket/view or a webhook could
// burn the bucket and 429 the cron - and this endpoint is the documented emergency fallback for
// the scheduler, so it must not be the first thing to break under load.
Route::get('/release_tickets', [TicketCheckoutController::class, 'release'])->name('release_tickets')->middleware('throttle:5,1,cron_release');
Route::get('/translate_data', [AppController::class, 'translateData'])->name('translate_data')->middleware('throttle:5,1,cron_translate');

// embed.js: the script beside an embedded calendar that shows its events over the organizer's own
// page (EmbedScriptController says why it is a route and not a file in public/). Outside 'web',
// as the sitemaps are, so it never sets a cookie. Domain-less, like the routes around it: the
// copied code names it on the app host (app_url('/embed.js')).
Route::get('/embed.js', EmbedScriptController::class)->withoutMiddleware('web')->name('embed.script');

Route::get('/ticket/qr_code/{event_id}/{secret}', [TicketHolderController::class, 'qrCode'])->name('ticket.qr_code')->middleware('throttle:100,1');
Route::get('/ticket/view/{event_id}/{secret}', [TicketHolderController::class, 'view'])->name('ticket.view')->middleware('throttle:100,1');
// What a ticket waiting on its payment asks while it waits. A named limiter of its own (keyed on
// the real visitor and the ticket), so the asking never spends the counter the routes around it share.
Route::get('/ticket/status/{event_id}/{secret}', [TicketHolderController::class, 'status'])->name('ticket.status')->middleware('throttle:ticket_status');
// "Add to Google Wallet". Redirects to a freshly signed pay.google.com save link rather than
// embedding one in the page, so the ticket page and the confirmation email carry a short stable
// URL of ours and the call to Google happens on tap, never during page or mail rendering. Same
// {event_id}/{secret} credential ticket.view already accepts, so it grants nothing new.
//
// The THIRD throttle argument is load-bearing, for the reason spelled out above /release_tickets:
// for a guest the limiter key is $prefix.sha1(domain|ip) with no route name in it, so leaving this
// unprefixed would put it in the same bucket as /ticket/view and /ticket/qr_code and cap all three
// at whichever limit is tightest. Note ThrottleRequests short-circuits when app.is_testing, so no
// test can catch a regression here.
Route::get('/ticket/wallet/google/{event_id}/{secret}', [TicketHolderController::class, 'googleWalletPass'])->name('ticket.wallet.google')->middleware('throttle:60,1,wallet_pass');
// "Add to Apple Wallet": the signed .pkpass file itself, built on tap. Same credential and the same
// prefixed throttle bucket as Google's. A 404 while Apple Wallet is not configured.
Route::get('/ticket/wallet/apple/{event_id}/{secret}', [TicketHolderController::class, 'appleWalletPass'])->name('ticket.wallet.apple')->middleware('throttle:60,1,wallet_pass');
// One checkout that spanned several events. Keyed on the order primary's own secret, so it grants
// no more than the ticket page that secret already opens.
Route::get('/ticket/order/{order_id}/{secret}', [TicketHolderController::class, 'viewOrder'])->name('ticket.order')->middleware('throttle:100,1');
Route::post('/rsvp/cancel/{sale_id}', [TicketCheckoutController::class, 'cancelRsvp'])->name('rsvp.cancel')->middleware('throttle:10,1');
// Appointment manage/cancel via the sale secret ({event_id} is UrlUtils-encoded, like ticket.view).
Route::get('/appointment/view/{event_id}/{secret}', [AppointmentController::class, 'manage'])->name('appointments.manage')->middleware('throttle:100,1,appt_manage');
Route::post('/appointment/cancel/{event_id}/{secret}', [AppointmentController::class, 'cancelBooking'])->name('appointments.manage_cancel')->middleware('throttle:10,1,appt_cancel');
Route::post('/appointment/pay/{event_id}/{secret}', [AppointmentController::class, 'pay'])->name('appointments.pay')->middleware('throttle:10,1,appt_pay');
Route::get('/appointment/checkout/success/{sale_id}', [AppointmentController::class, 'checkoutSuccess'])->name('appointments.checkout_success')->middleware('throttle:100,1,appt_success');
// Bookings are is_private events, so EventController::downloadIcal() 404s for the guest who made
// them. Same secret-link protection as the manage page, no new auth surface.
//
// Every route in this block carries a DISTINCT throttle prefix. For an unauthenticated request the
// limiter key is $prefix.sha1(domain|ip) with no route name in it, so unprefixed routes shared one
// counter while each still applied its own limit - the tightest one therefore governed all of them.
// With manage (100/min) and ical (60/min) feeding the same bucket as pay and cancel (10/min each), a
// guest who reloaded the manage page and used the add-to-calendar menu a few times could no longer pay
// for their own booking. Note ThrottleRequests short-circuits when app.is_testing, so no test can catch
// a regression here - check it by hand with APP_TESTING=false.
Route::get('/appointment/ical/{event_id}/{secret}', [AppointmentController::class, 'ical'])->name('appointments.ical')->middleware('throttle:60,1,appt_ical');
// Reschedule. The third throttle argument is load-bearing, not cosmetic: for guests the rate-limit
// signature is domain|ip with no route name, so without a prefix every route in this block shares one
// counter and ten month-navigations in the picker would exhaust the POST's allowance of 10.
Route::get('/appointment/reschedule/{event_id}/{secret}', [AppointmentController::class, 'showReschedule'])->name('appointments.reschedule')->middleware('throttle:100,1,resched');
Route::get('/appointment/reschedule/{event_id}/{secret}/slots', [AppointmentController::class, 'rescheduleSlots'])->name('appointments.reschedule_slots')->middleware('throttle:60,1,resched_slots');
Route::post('/appointment/reschedule/{event_id}/{secret}', [AppointmentController::class, 'reschedule'])->name('appointments.reschedule.store')->middleware('throttle:10,1,resched_post');
Route::post('/ticket/book/{event_id}/{secret}', [TicketPassController::class, 'passBook'])->name('pass.book')->middleware('throttle:30,1');
Route::post('/ticket/cancel-booking/{event_id}/{secret}', [TicketPassController::class, 'passCancelBooking'])->name('pass.cancel_booking')->middleware('throttle:30,1');
Route::post('/pass/resend-link', [TicketPassController::class, 'resendPassLink'])->name('pass.resend_link')->middleware('throttle:5,1');

Route::get('/gift-card/view/{gift_card_id}/{secret}', [GiftCardController::class, 'view'])->name('gift_card.view')->middleware('throttle:100,1');

// The buyer's payment-plan page, authenticated by the PLAN's secret (not the sale's, so a
// forwarded ticket link cannot reach it). Flat, outside the tenant groups, so it resolves the same
// on custom domains, subdomains and selfhost path routing.
//
// Distinct throttle prefixes, for the reason spelled out in the appointment block above: an
// unauthenticated limiter key carries no route name, so sharing a prefix would put the buyer's own
// page reloads in the same bucket as the payment POST and let browsing lock them out of paying.
Route::get('/installment/view/{plan_id}/{secret}', [InstallmentController::class, 'view'])->name('installment.view')->middleware('throttle:100,1,instal_view');
Route::post('/installment/pay/{plan_id}/{secret}', [InstallmentController::class, 'pay'])->name('installment.pay')->middleware('throttle:10,1,instal_pay');

Route::get('/feedback/{event_id}/{secret}', [FeedbackController::class, 'show'])->name('feedback.show')->middleware('throttle:60,1');
Route::post('/feedback/{event_id}/{secret}', [FeedbackController::class, 'store'])->name('feedback.store')->middleware('throttle:10,1');

// NOTE: '/tickets' is also a legacy WordPress marketing URL that still ranks, but it is
// deliberately NOT redirected. It collides with the authenticated "my tickets" route below, which
// is registered first and wins everywhere, so reclaiming it needs a host-scoped route ahead of
// this group - and that would 301 a signed-in visitor holding an old bookmark away from their own
// tickets, permanently, since browsers cache a 301 indefinitely. Queued mail is exposed too:
// jobs generate URLs from APP_URL (the bare marketing host), which is why ProcessBackupExport
// forces the root to app_url(), so any future route('tickets') in a mailable would silently
// become a marketing redirect. Not worth it for a page averaging position 23.
Route::middleware(['auth', 'verified', 'app_subdomain', 'active_day'])->group(function () {
    Route::get('/event', [EventController::class, 'createDefault'])->name('event.create_default');
    Route::get('/dashboard', [HomeController::class, 'home'])->name('home');
    Route::get('/dashboard/api/calendar-events', [HomeController::class, 'calendarEvents'])->name('home.calendar_events');
    Route::post('/dashboard/config', [HomeController::class, 'saveDashboardConfig'])->name('home.save_config');
    Route::post('/dashboard/federation-prompt/dismiss', [HomeController::class, 'dismissFederationPrompt'])->name('home.federation_prompt_dismiss');
    Route::post('/dashboard/federation-prompt/later', [HomeController::class, 'laterFederationPrompt'])->name('home.federation_prompt_later');
    Route::post('/dashboard/home-schedule-prompt/dismiss', [HomeController::class, 'dismissHomeSchedulePrompt'])->name('home.home_schedule_prompt_dismiss');
    Route::post('/dashboard/federation/list', [HomeController::class, 'listOnFederation'])->name('home.federation_list');
    Route::post('/dashboard/federation/list/dismiss', [HomeController::class, 'dismissFederationListing'])->name('home.federation_list_dismiss');
    Route::post('/dashboard/next-steps/dismiss', [HomeController::class, 'dismissNextStep'])->name('home.next_steps_dismiss');
    Route::post('/dashboard/next-steps/dismiss-all', [HomeController::class, 'dismissAllNextSteps'])->name('home.next_steps_dismiss_all');
    Route::post('/dashboard/next-steps/restore', [HomeController::class, 'restoreNextSteps'])->name('home.next_steps_restore');
    Route::post('/dashboard/suggestions', [HomeController::class, 'setSuggestions'])->name('home.suggestions')->middleware('throttle:60,1');
    Route::post('/dashboard/setup-guide', [SetupGuideController::class, 'update'])->name('home.setup_guide')->middleware('throttle:60,1');
    Route::get('/getting-started', [HomeController::class, 'gettingStarted'])->name('getting-started');
    Route::get('/new/{type}', [RoleController::class, 'create'])->name('new')->where('type', 'talent|venue|curator');
    Route::post('/validate_address', [RoleController::class, 'validateAddress'])->name('validate_address')->middleware('throttle:25,1440');
    Route::post('/store', [RoleController::class, 'store'])->name('role.store');
    Route::get('/search-roles', [RoleSearchController::class, 'search'])->name('role.search');
    Route::get('/search-subdomains', [RoleSearchController::class, 'searchSubdomains'])->name('role.search-subdomains');
    Route::get('/search-events/{subdomain}', [RoleSearchController::class, 'searchEvents'])->name('role.search_events');
    Route::get('/admin-edit-event/{hash}', [EventController::class, 'editAdmin'])->name('event.edit_admin');
    Route::get('/following', [RoleFollowController::class, 'following'])->name('following');
    Route::post('/following/bulk-unfollow', [RoleFollowController::class, 'bulkUnfollow'])->name('following.bulk-unfollow');
    // Account-wide duplicate venues. Must stay ahead of /{subdomain}/merge-venues below, which
    // has the same segment count and would otherwise match with subdomain = "following".
    Route::get('/following/merge-venues', [RoleMergeController::class, 'mergeMyVenues'])->name('following.merge_venues');
    Route::get('/following/merge-venues/preview', [RoleMergeController::class, 'mergeMyVenuesPreview'])->name('following.merge_venues_preview');
    Route::post('/following/merge-venues', [RoleMergeController::class, 'mergeMyVenuesGroup'])->name('following.merge_venues_group');
    Route::post('/following/merge-venues/dismiss', [RoleMergeController::class, 'dismissMyVenueMergeSuggestion'])->name('following.merge_venues_dismiss');
    // The same page for participant schedules (talent), which a curator typing a team in as
    // "Someone new" for every game piles up the same way. Ahead of /{subdomain}/{slug} too.
    Route::get('/following/merge-participants', [RoleMergeController::class, 'mergeMyParticipants'])->name('following.merge_participants');
    Route::get('/following/merge-participants/preview', [RoleMergeController::class, 'mergeMyParticipantsPreview'])->name('following.merge_participants_preview');
    Route::post('/following/merge-participants', [RoleMergeController::class, 'mergeMyParticipantsGroup'])->name('following.merge_participants_group');
    Route::post('/following/merge-participants/dismiss', [RoleMergeController::class, 'dismissMyParticipantMergeSuggestion'])->name('following.merge_participants_dismiss');
    Route::get('/tickets', [TicketHolderController::class, 'tickets'])->name('tickets');
    Route::get('/my-carpools', [CarpoolController::class, 'myCarpools'])->name('my_carpools');
    Route::get('/sales', [SaleAdminController::class, 'sales'])->name('sales');
    Route::get('/sales/import', [SaleImportController::class, 'importAttendees'])->name('sales.import');
    Route::post('/sales/import', [SaleImportController::class, 'importAttendeesStore'])->middleware('throttle:10,1')->name('sales.import_store');
    Route::get('/sales/export', [SaleAdminController::class, 'exportSales'])->name('sales.export');
    Route::get('/sales/export-feedback', [FeedbackController::class, 'export'])->name('sales.export_feedback')->middleware('throttle:10,1');
    Route::post('/sales/send-feedback-now', [SaleAdminController::class, 'sendFeedbackNow'])->name('sales.send_feedback_now');
    Route::post('/sales/cancel-feedback', [SaleAdminController::class, 'cancelFeedback'])->name('sales.cancel_feedback');
    Route::post('/sales/action/{sale_id}', [SaleAdminController::class, 'handleAction'])->name('sales.action');
    Route::post('/sales/resend-email/{sale_id}', [SaleAdminController::class, 'resendEmail'])->name('sales.resend_email');
    Route::post('/gift-cards/action/{gift_card_id}', [GiftCardController::class, 'handleAction'])->name('gift_card.action');
    Route::post('/gift-cards/resend-email/{gift_card_id}', [GiftCardController::class, 'resendEmail'])->name('gift_card.resend_email');
    Route::post('/sales/resend-feedback/{sale_id}', [SaleAdminController::class, 'resendFeedbackEmail'])->name('sales.resend_feedback')->middleware('throttle:30,1');
    Route::get('/waitlist', [WaitlistController::class, 'index'])->name('waitlist.index');
    Route::post('/waitlist/remove/{id}', [WaitlistController::class, 'remove'])->name('waitlist.remove');
    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');

    // The polls behind a schedule owner's live view of their own guest pages, which is the
    // Realtime tab of /analytics (not /admin/realtime, which is the operator's and about the
    // whole install). 404 where the install does not offer it. Under /analytics because the view
    // has no page of its own. They are polled, so they carry their own bucket: a tab left open
    // must not spend the budget of anything else, and the prefix form needs no named limiter.
    Route::get('/analytics/realtime/data', [RealtimeController::class, 'data'])->name('analytics.realtime.data')->middleware('throttle:60,1,realtime_poll');
    Route::get('/analytics/realtime/summary', [RealtimeController::class, 'summary'])->name('analytics.realtime.summary')->middleware('throttle:60,1,realtime_poll');
    // The Activity rail has a bucket of its own: it is asked for once a minute and again when a
    // sale lands, and a busy night must not spend the traffic poll's budget.
    Route::get('/analytics/realtime/activity', [RealtimeController::class, 'activity'])->name('analytics.realtime.activity')->middleware('throttle:60,1,realtime_activity');
    // The view had a page of its own at /realtime when it first landed on main (2026-10-06),
    // before it became a tab. Kept as a way in for a bookmark or a dashboard left open since, so the name stays
    // in Subdomains::RESERVED_SUBDOMAINS. The old `?schedule=` is the Analytics page's `role_id`.
    Route::get('/realtime', fn (Request $request) => redirect()->route('analytics', array_filter([
        'tab' => 'realtime',
        'role_id' => is_string($request->query('schedule')) ? $request->query('schedule') : null,
    ])));

    // Newsletter routes (flat, like analytics - schedule selected via ?role_id= query param)
    Route::get('/newsletters', [NewsletterController::class, 'index'])->name('newsletter.index');
    Route::get('/newsletters/create', [NewsletterController::class, 'create'])->name('newsletter.create');
    Route::post('/newsletters', [NewsletterController::class, 'store'])->name('newsletter.store');
    Route::post('/newsletters/preview-draft', [NewsletterController::class, 'previewDraft'])->name('newsletter.preview_draft');
    Route::get('/newsletters/events', [NewsletterController::class, 'getEvents'])->name('newsletter.events');
    // Who a newsletter would reach and whether it may go: read by the builder before it sends.
    Route::get('/newsletters/audience', [NewsletterSendController::class, 'audience'])->name('newsletter.audience');
    Route::get('/newsletters/{hash}/edit', [NewsletterController::class, 'edit'])->name('newsletter.edit');
    Route::put('/newsletters/{hash}', [NewsletterController::class, 'update'])->name('newsletter.update');
    Route::delete('/newsletters/{hash}', [NewsletterController::class, 'delete'])->name('newsletter.delete');
    Route::post('/newsletters/{hash}/send', [NewsletterSendController::class, 'send'])->name('newsletter.send');
    Route::post('/newsletters/{hash}/schedule', [NewsletterSendController::class, 'schedule'])->name('newsletter.schedule');
    Route::post('/newsletters/{hash}/cancel', [NewsletterSendController::class, 'cancel'])->name('newsletter.cancel');
    Route::post('/newsletters/{hash}/clone', [NewsletterController::class, 'cloneNewsletter'])->name('newsletter.clone');
    Route::post('/newsletters/{hash}/preview', [NewsletterController::class, 'preview'])->name('newsletter.preview');
    Route::post('/newsletters/{hash}/test-send', [NewsletterSendController::class, 'testSend'])->name('newsletter.test_send');
    Route::get('/newsletters/{hash}/stats', [NewsletterController::class, 'stats'])->name('newsletter.stats');
    Route::post('/newsletters/{hash}/ab-test', [NewsletterAbTestController::class, 'createAbTest'])->name('newsletter.ab_test');
    Route::post('/newsletters/{hash}/ab-send', [NewsletterAbTestController::class, 'sendAbTest'])->name('newsletter.ab_send');
    Route::get('/newsletter-segments', [NewsletterSegmentController::class, 'segments'])->name('newsletter.segments');
    Route::post('/newsletter-segments', [NewsletterSegmentController::class, 'storeSegment'])->name('newsletter.segment.store');
    Route::put('/newsletter-segments/{hash}', [NewsletterSegmentController::class, 'updateSegment'])->name('newsletter.segment.update');
    Route::delete('/newsletter-segments/{hash}', [NewsletterSegmentController::class, 'deleteSegment'])->name('newsletter.segment.delete');
    Route::get('/newsletter-segments/{hash}/edit', [NewsletterSegmentController::class, 'editSegment'])->name('newsletter.segment.edit');
    Route::post('/newsletter-segments/{hash}/users', [NewsletterSegmentController::class, 'storeSegmentUser'])->name('newsletter.segment.user.store');
    Route::put('/newsletter-segments/{hash}/users/{userHash}', [NewsletterSegmentController::class, 'updateSegmentUser'])->name('newsletter.segment.user.update');
    Route::delete('/newsletter-segments/{hash}/users/{userHash}', [NewsletterSegmentController::class, 'deleteSegmentUser'])->name('newsletter.segment.user.delete');
    Route::post('/newsletters/request-mail-access', [NewsletterSendController::class, 'requestMailAccess'])->name('newsletter.request_mail_access');
    Route::get('/newsletter-import', [NewsletterSegmentController::class, 'importForm'])->name('newsletter.import');
    Route::post('/newsletter-import', [NewsletterSegmentController::class, 'importStore'])->name('newsletter.import.store');
    Route::get('/newsletter-templates', [NewsletterTemplateController::class, 'templates'])->name('newsletter.templates');
    Route::get('/newsletter-templates/create', [NewsletterTemplateController::class, 'createTemplate'])->name('newsletter.template.create');
    Route::post('/newsletter-templates', [NewsletterTemplateController::class, 'storeTemplate'])->name('newsletter.template.store');
    Route::get('/newsletter-templates/{hash}/edit', [NewsletterTemplateController::class, 'editTemplate'])->name('newsletter.template.edit');
    Route::put('/newsletter-templates/{hash}', [NewsletterTemplateController::class, 'updateTemplate'])->name('newsletter.template.update');
    Route::delete('/newsletter-templates/{hash}', [NewsletterTemplateController::class, 'deleteTemplate'])->name('newsletter.template.delete');
    Route::post('/newsletter-templates/{hash}/preview', [NewsletterTemplateController::class, 'previewTemplate'])->name('newsletter.template.preview');
    Route::post('/newsletters/{hash}/save-as-template', [NewsletterTemplateController::class, 'saveAsTemplate'])->name('newsletter.save_as_template');
    Route::post('/newsletters/upload-image', [NewsletterController::class, 'uploadImage'])->name('newsletter.upload_image');

    // Boost routes
    Route::get('/boost', [BoostController::class, 'index'])->name('boost.index');
    Route::get('/boost/create', [BoostController::class, 'create'])->name('boost.create');
    Route::post('/boost', [BoostController::class, 'store'])->name('boost.store');
    Route::post('/boost/payment-intent', [BoostController::class, 'createPaymentIntent'])->name('boost.payment_intent');
    Route::get('/boost/search-interests', [BoostController::class, 'searchInterests'])->name('boost.search_interests');
    Route::get('/boost/estimate-reach', [BoostController::class, 'estimateReach'])->name('boost.estimate_reach');
    Route::post('/boost/generate-content', [BoostController::class, 'generateContent'])->name('boost.generate_content');
    Route::post('/boost/translate-defaults', [BoostController::class, 'translateDefaults'])->name('boost.translate_defaults');
    // On-network promotions. Separate from the boost.* endpoints on purpose: the Meta
    // payment path hardcodes its markup rate, so sharing it would flag every network
    // purchase as an amount mismatch.
    Route::get('/promotions/create', [PromotionController::class, 'create'])->name('promotions.create');
    Route::post('/promotions/payment-intent', [PromotionController::class, 'createPaymentIntent'])->name('promotions.payment_intent');
    Route::post('/promotions', [PromotionController::class, 'store'])->name('promotions.store');
    // Boost partners: an account whose schedules boost under its own Page and ad account, with
    // every boost approved and marked paid by it first. Static paths come before /boost/{hash}.
    Route::get('/boost/requests', [BoostPartnerController::class, 'requests'])->name('boost.partner.requests');
    Route::get('/boost/campaigns', [BoostPartnerController::class, 'campaigns'])->name('boost.partner.campaigns');
    Route::get('/boost/campaigns/export', [BoostPartnerController::class, 'export'])->name('boost.partner.export');
    Route::get('/boost/statements', [BoostPartnerController::class, 'statements'])->name('boost.partner.statements');
    Route::get('/boost/statements/{period}', [BoostPartnerController::class, 'statement'])->name('boost.partner.statement')->where('period', '\d{4}-\d{2}');
    Route::post('/boost/statements/{period}/pay', [BoostPartnerController::class, 'payStatement'])->name('boost.partner.statement_pay')->where('period', '\d{4}-\d{2}');
    // Stripe sends the partner back here from its bank's confirmation page; it reads Stripe's answer
    // and records it, so repeating it changes nothing.
    Route::get('/boost/statements/{period}/return', [BoostPartnerController::class, 'statementReturn'])->name('boost.partner.statement_return')->where('period', '\d{4}-\d{2}');
    Route::post('/boost/{hash}/approve', [BoostPartnerController::class, 'approve'])->name('boost.partner.approve');
    Route::post('/boost/{hash}/decline', [BoostPartnerController::class, 'decline'])->name('boost.partner.decline');
    Route::post('/boost/{hash}/payment', [BoostPartnerController::class, 'confirmPayment'])->name('boost.partner.payment');
    Route::post('/boost/{hash}/payment/withdraw', [BoostPartnerController::class, 'withdrawPayment'])->name('boost.partner.payment_withdraw');
    Route::post('/boost/{hash}/stop', [BoostPartnerController::class, 'stop'])->name('boost.partner.stop');
    Route::get('/boost/{hash}/edit', [BoostPartnerController::class, 'edit'])->name('boost.edit');
    Route::post('/boost/{hash}/edit', [BoostPartnerController::class, 'update'])->name('boost.update');
    Route::post('/settings/boost-partner/share', [BoostPartnerSettingsController::class, 'saveShare'])->name('boost.partner.settings.share');
    Route::post('/settings/boost-partner/check', [BoostPartnerSettingsController::class, 'check'])->name('boost.partner.settings.check');
    Route::post('/settings/boost-partner/disconnect', [BoostPartnerSettingsController::class, 'disconnect'])->name('boost.partner.settings.disconnect');
    Route::get('/settings/boost-partner/login', [BoostPartnerSettingsController::class, 'login'])->name('boost.partner.settings.login');
    Route::get('/settings/boost-partner/callback', [BoostPartnerSettingsController::class, 'callback'])->name('boost.partner.settings.callback');
    Route::post('/settings/boost-partner/select', [BoostPartnerSettingsController::class, 'selectAssets'])->name('boost.partner.settings.select');
    Route::post('/settings/boost-partner/instructions', [BoostPartnerSettingsController::class, 'saveInstructions'])->name('boost.partner.settings.instructions');
    Route::post('/settings/boost-partner/card/intent', [BoostPartnerSettingsController::class, 'cardIntent'])->name('boost.partner.settings.card_intent');
    Route::post('/settings/boost-partner/card', [BoostPartnerSettingsController::class, 'saveCard'])->name('boost.partner.settings.card');
    Route::get('/boost/{hash}', [BoostController::class, 'show'])->name('boost.show');
    Route::post('/boost/{hash}/toggle-pause', [BoostController::class, 'togglePause'])->name('boost.toggle_pause');
    Route::post('/boost/{hash}/cancel', [BoostController::class, 'cancel'])->name('boost.cancel');

    // Referral routes (hosted only)
    if (config('app.hosted') || config('app.is_testing')) {
        Route::get('/referrals', [ReferralController::class, 'index'])->name('referrals');
        Route::post('/referrals/apply-credit', [ReferralController::class, 'applyCredit'])->name('referrals.apply_credit');
    }

    Route::get('/settings', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/settings', [ProfileController::class, 'update'])->name('profile.update');
    // Throttled: this makes an outbound request to a user-chosen destination.
    Route::patch('/settings/payments', [ProfileController::class, 'updatePayments'])->name('profile.update_payments')->middleware('throttle:10,1');
    Route::delete('/settings', [ProfileController::class, 'destroy'])->name('profile.destroy');
    // "Download my data" (GDPR Arts. 15 and 20). The link in the email is signed and expires with the file.
    Route::post('/settings/data-export', [ProfileController::class, 'requestDataExport'])->name('profile.data_export')->middleware('throttle:3,60');
    Route::get('/settings/data-export/{backupJob}', [ProfileController::class, 'downloadDataExport'])->name('profile.data_export.download')->middleware('signed');
    Route::delete('/settings/profile-image', [ProfileController::class, 'deleteImage'])->name('profile.delete_image');

    // Push notifications (device subscription state + test send)
    Route::post('/settings/push/subscribe', [PushController::class, 'subscribe'])->name('push.subscribe');
    Route::post('/settings/push/unsubscribe', [PushController::class, 'unsubscribe'])->name('push.unsubscribe');
    Route::post('/settings/push/test', [PushController::class, 'test'])->name('push.test')->middleware('throttle:10,1');

    // Backup & Restore
    Route::post('/settings/backup/export', [BackupController::class, 'export'])->name('backup.export')->middleware('throttle:3,60');
    Route::post('/settings/backup/import', [BackupController::class, 'upload'])->name('backup.upload')->middleware('throttle:3,60');
    Route::post('/settings/backup/import/confirm', [BackupController::class, 'confirm'])->name('backup.confirm')->middleware('throttle:3,60');
    Route::post('/settings/backup/import/cancel', [BackupController::class, 'cancelUpload'])->name('backup.cancel_upload');
    Route::post('/settings/backup/cancel/{backupJob}', [BackupController::class, 'cancel'])->name('backup.cancel');
    Route::get('/settings/backup/download/{backupJob}', [BackupController::class, 'download'])->name('backup.download')->middleware('signed');
    Route::get('/settings/backup/status/{backupJob}', [BackupController::class, 'status'])->name('backup.status')->middleware('throttle:60,1');

    Route::get('/stripe/link', [StripeController::class, 'link'])->name('stripe.link');
    Route::post('/stripe/unlink', [StripeController::class, 'unlink'])->name('stripe.unlink');

    // Generic connect/disconnect for any gateway whose settings are a plain credentials form. Stripe
    // (OAuth) and Invoice Ninja (validate, then register a webhook) keep their own routes above,
    // because their connect flows are not form submissions.
    Route::post('/payments/{gateway}/connect', [PaymentGatewayController::class, 'connect'])->name('payments.connect')->middleware('throttle:10,1');
    Route::post('/payments/{gateway}/disconnect', [PaymentGatewayController::class, 'disconnect'])->name('payments.disconnect')->middleware('throttle:10,1');
    Route::get('/stripe/complete', [StripeController::class, 'complete'])->name('stripe.complete');
    Route::post('/invoiceninja/unlink', [InvoiceNinjaController::class, 'unlink'])->name('invoiceninja.unlink');
    Route::patch('/settings/invoiceninja-mode', [ProfileController::class, 'updateInvoiceninjaMode'])->name('profile.update_invoiceninja_mode');
    Route::post('/payment_url/unlink', [ProfileController::class, 'unlinkPaymentUrl'])->name('profile.unlink_payment_url');

    // Google Calendar routes
    Route::get('/google-calendar/redirect', [GoogleCalendarController::class, 'redirect'])->name('google.calendar.redirect');
    Route::get('/google-calendar/callback', [GoogleCalendarController::class, 'callback'])->name('google.calendar.callback');
    Route::get('/google-calendar/reauthorize', [GoogleCalendarController::class, 'reauthorize'])->name('google.calendar.reauthorize');
    Route::post('/google-calendar/disconnect', [GoogleCalendarController::class, 'disconnect'])->name('google.calendar.disconnect');
    Route::get('/google-calendar/calendars', [GoogleCalendarController::class, 'getCalendars'])->name('google.calendar.calendars');
    Route::get('/google-calendar/import/{subdomain}/calendars', [GoogleCalendarController::class, 'importCalendars'])->name('google.calendar.import_calendars')->middleware('throttle:30,1');
    Route::post('/google-calendar/import/{subdomain}/events', [GoogleCalendarController::class, 'importEvents'])->name('google.calendar.import_events')->middleware('throttle:30,1');
    Route::post('/google-calendar/sync/{subdomain}', [GoogleCalendarController::class, 'sync'])->name('google.calendar.sync');
    Route::post('/google-calendar/force-sync-to-google/{subdomain}', [GoogleCalendarController::class, 'forceSyncToGoogle'])->name('google.calendar.force_sync_to_google')->middleware('throttle:5,1');
    Route::post('/google-calendar/member-sync/{subdomain}', [GoogleCalendarController::class, 'memberSync'])->name('google.calendar.member_sync');
    Route::post('/google-calendar/sync-event/{subdomain}/{eventId}', [GoogleCalendarController::class, 'syncEvent'])->name('google.calendar.sync_event');
    Route::delete('/google-calendar/unsync-event/{subdomain}/{eventId}', [GoogleCalendarController::class, 'unsyncEvent'])->name('google.calendar.unsync_event');

    // Microsoft (Outlook) Calendar routes
    Route::get('/microsoft-calendar/redirect', [MicrosoftCalendarController::class, 'redirect'])->name('microsoft.calendar.redirect');
    Route::get('/microsoft-calendar/callback', [MicrosoftCalendarController::class, 'callback'])->name('microsoft.calendar.callback');
    Route::get('/microsoft-calendar/reauthorize', [MicrosoftCalendarController::class, 'reauthorize'])->name('microsoft.calendar.reauthorize');
    Route::post('/microsoft-calendar/disconnect', [MicrosoftCalendarController::class, 'disconnect'])->name('microsoft.calendar.disconnect');
    Route::get('/microsoft-calendar/calendars', [MicrosoftCalendarController::class, 'getCalendars'])->name('microsoft.calendar.calendars');
    Route::post('/microsoft-calendar/sync/{subdomain}', [MicrosoftCalendarController::class, 'sync'])->name('microsoft.calendar.sync');
    Route::post('/microsoft-calendar/sync-event/{subdomain}/{eventId}', [MicrosoftCalendarController::class, 'syncEvent'])->name('microsoft.calendar.sync_event');
    Route::delete('/microsoft-calendar/unsync-event/{subdomain}/{eventId}', [MicrosoftCalendarController::class, 'unsyncEvent'])->name('microsoft.calendar.unsync_event');

    // CalDAV routes
    Route::post('/caldav/test-connection', [CalDAVController::class, 'testConnection'])->name('caldav.test_connection')->middleware('throttle:10,1');
    Route::post('/caldav/discover-calendars', [CalDAVController::class, 'discoverCalendars'])->name('caldav.discover_calendars')->middleware('throttle:10,1');
    Route::post('/caldav/settings/{subdomain}', [CalDAVController::class, 'saveSettings'])->name('caldav.save_settings')->middleware('throttle:10,1');
    Route::delete('/caldav/disconnect/{subdomain}', [CalDAVController::class, 'disconnect'])->name('caldav.disconnect')->middleware('throttle:10,1');
    Route::post('/caldav/sync/{subdomain}', [CalDAVController::class, 'sync'])->name('caldav.sync')->middleware('throttle:5,1');
    Route::patch('/caldav/sync-direction/{subdomain}', [CalDAVController::class, 'updateSyncDirection'])->name('caldav.update_sync_direction')->middleware('throttle:30,1');

    Route::get('/scan', [TicketScanController::class, 'scan'])->name('ticket.scan');
    Route::post('/ticket/view/{event_id}/{secret}', [TicketScanController::class, 'scanned'])->name('ticket.scanned');

    Route::get('/checkin', [CheckInController::class, 'index'])->name('checkin.index');
    Route::get('/checkin/{event_id}/stats', [CheckInController::class, 'stats'])->name('checkin.stats');
    // Find an attendee at the door. Read-only: admitting still goes through the scan.
    Route::get('/checkin/{event_id}/search', [CheckInController::class, 'search'])->name('checkin.search')->middleware('throttle:60,1');

    Route::get('/{subdomain}/api/admin-calendar-events', [RoleCalendarController::class, 'adminCalendarEvents'])->name('role.admin_calendar_events');
    Route::post('/{subdomain}/change-plan/{plan_type}', [RoleController::class, 'changePlan'])->name('role.change_plan');
    Route::post('/{subdomain}/availability', [RoleAdminController::class, 'availability'])->name('role.availability');
    Route::get('/{subdomain}/edit', [RoleController::class, 'edit'])->name('role.edit');
    Route::get('/{subdomain}/subscribe', [SubscriptionController::class, 'show'])->name('role.subscribe');
    Route::post('/{subdomain}/subscribe', [SubscriptionController::class, 'store'])->name('subscription.store');
    // Beacon from the event editor's paid-ticket paywall. Plain throttle, not a named limiter.
    Route::post('/{subdomain}/paywall-seen', [SubscriptionController::class, 'paywallSeen'])->name('subscription.paywall_seen')->middleware('throttle:30,1');
    Route::get('/{subdomain}/subscription/portal', [SubscriptionController::class, 'portal'])->name('subscription.portal');
    Route::post('/{subdomain}/subscription/cancel', [SubscriptionController::class, 'cancel'])->name('subscription.cancel');
    Route::post('/{subdomain}/subscription/resume', [SubscriptionController::class, 'resume'])->name('subscription.resume');
    Route::post('/{subdomain}/subscription/end-trial', [SubscriptionController::class, 'endTrial'])->name('subscription.end_trial');
    Route::post('/{subdomain}/subscription/swap', [SubscriptionController::class, 'swap'])->name('subscription.swap');
    Route::post('/{subdomain}/unfollow', [RoleFollowController::class, 'unfollow'])->name('role.unfollow');
    Route::put('/{subdomain}/update', [RoleController::class, 'update'])->name('role.update');
    // The ticket reminder as the schedule's guests will get it (Tickets > Reminders), for its editors.
    Route::get('/{subdomain}/ticket-reminder-preview', [RoleMailTestController::class, 'ticketReminderPreview'])->name('role.ticket_reminder_preview')->middleware('throttle:30,1');
    // How a schedule's venues are placed on its venue map, for its editors.
    Route::get('/{subdomain}/venue-map/status', [VenueMapController::class, 'status'])->name('role.venue_map.status');
    Route::put('/{subdomain}/venue-map/marks/{venue}', [VenueMapController::class, 'mark'])->name('role.venue_map.mark');
    Route::delete('/{subdomain}/venue-map/marks/{venue}', [VenueMapController::class, 'unmark'])->name('role.venue_map.unmark');
    Route::post('/{subdomain}/test-email', [RoleMailTestController::class, 'testEmail'])->name('role.test_email')->middleware('throttle:10,1');
    Route::post('/{subdomain}/notification-email/resend', [NotificationEmailController::class, 'resend'])->name('role.notification_email.resend')->middleware('throttle:5,1');
    Route::post('/{subdomain}/test-feedback-email', [RoleMailTestController::class, 'testFeedbackEmail'])->name('role.test_feedback_email');
    Route::delete('/{subdomain}/delete', [RoleController::class, 'delete'])->name('role.delete');
    Route::delete('/{subdomain}/delete-image', [RoleController::class, 'deleteImage'])->name('role.delete_image');
    Route::get('/{subdomain}/merge-preview', [RoleMergeController::class, 'mergePreview'])->name('role.merge_preview');
    Route::post('/{subdomain}/merge', [RoleMergeController::class, 'mergeInto'])->name('role.merge');
    Route::get('/{subdomain}/merge-venues', [RoleMergeController::class, 'mergeVenues'])->name('role.merge_venues');
    Route::get('/{subdomain}/merge-venues/preview', [RoleMergeController::class, 'mergeVenuesGroupPreview'])->name('role.merge_venues_preview');
    Route::post('/{subdomain}/merge-venues', [RoleMergeController::class, 'mergeVenuesGroup'])->name('role.merge_venues_group');
    Route::post('/{subdomain}/merge-venues/dismiss', [RoleMergeController::class, 'dismissVenueMergeSuggestion'])->name('role.merge_venues_dismiss');
    Route::post('/{subdomain}/timezone-warning/dismiss', [RoleAdminController::class, 'dismissTimezoneWarning'])->name('role.timezone_warning_dismiss');
    Route::post('/{subdomain}/timezone-warning/fix-events', [RoleAdminController::class, 'fixEventsTimezone'])->name('role.timezone_warning_fix_events');
    Route::get('/{subdomain}/add-event', [EventController::class, 'create'])->name('event.create');
    Route::get('/{subdomain}/verify/{hash}', [RoleVerificationController::class, 'verify'])->name('role.verification.verify');
    Route::get('/{subdomain}/resend', [RoleVerificationController::class, 'resendVerify'])->name('role.verification.resend')->middleware('throttle:5,1');
    Route::post('/{subdomain}/phone/send-code', [RoleVerificationController::class, 'phoneSendCode'])->name('role.phone.send_code')->middleware('throttle:5,1');
    Route::post('/{subdomain}/phone/verify-code', [RoleVerificationController::class, 'phoneVerifyCode'])->name('role.phone.verify_code')->middleware('throttle:10,1');
    Route::post('/{subdomain}/resend-invite/{hash}', [RoleTeamController::class, 'resendInvite'])->name('role.resend_invite')->middleware('throttle:5,1');
    Route::post('/{subdomain}/store-event', [EventController::class, 'store'])->name('event.store')->middleware('throttle:60,1');
    Route::get('/{subdomain}/edit-event/{hash}', [EventController::class, 'edit'])->name('event.edit');
    Route::get('/{subdomain}/clone-event/{hash}', [EventController::class, 'clone'])->name('event.clone');
    Route::post('/{subdomain}/save-as-template/{hash}', [EventTemplateController::class, 'store'])->name('event_template.store');
    Route::get('/{subdomain}/templates/{hash}/apply', [EventTemplateController::class, 'apply'])->name('event_template.apply');
    Route::put('/{subdomain}/templates/{hash}', [EventTemplateController::class, 'update'])->name('event_template.update');
    Route::delete('/{subdomain}/templates/{hash}', [EventTemplateController::class, 'destroy'])->name('event_template.destroy');
    Route::delete('/{subdomain}/delete-event/{hash}', [EventController::class, 'delete'])->name('event.delete');
    Route::put('/{subdomain}/update-event/{hash}', [EventController::class, 'update'])->name('event.update');
    Route::post('/{subdomain}/cancel-event/{hash}', [EventController::class, 'cancel'])->name('event.cancel');
    Route::post('/{subdomain}/restore-event/{hash}', [EventController::class, 'restore'])->name('event.restore');
    Route::post('/{subdomain}/notify-preview/{hash}', [EventController::class, 'notifyPreview'])->name('event.notify_preview');
    Route::delete('/{subdomain}/delete-event-image', [EventController::class, 'deleteImage'])->name('event.delete_image');
    Route::get('/{subdomain}/events-graphic', [GraphicController::class, 'generateGraphic'])->name('event.generate_graphic');
    Route::get('/{subdomain}/events-graphic/data', [GraphicController::class, 'generateGraphicData'])->name('event.generate_graphic_data');
    Route::get('/{subdomain}/events-graphic/list-preview', [GraphicController::class, 'listWordingPreview'])->name('event.graphic_list_preview');
    Route::get('/{subdomain}/events-graphic/download', [GraphicController::class, 'downloadGraphic'])->name('event.download_graphic');
    Route::get('/{subdomain}/events-graphic/settings', [GraphicController::class, 'getSettings'])->name('event.graphic_settings');
    Route::post('/{subdomain}/events-graphic/settings', [GraphicController::class, 'saveSettings'])->name('event.save_graphic_settings');
    Route::post('/{subdomain}/events-graphic/ai-text', [GraphicController::class, 'processGraphicAIText'])->name('event.graphic_ai_text');
    Route::get('/{subdomain}/events-graphic/ai-text/{requestId}', [GraphicController::class, 'pollGraphicAIText'])->name('event.graphic_ai_poll');
    Route::post('/{subdomain}/events-graphic/test-email', [GraphicController::class, 'sendTestEmail'])->name('event.graphic_test_email');
    Route::post('/{subdomain}/events-graphic/header-image', [GraphicController::class, 'uploadHeaderImage'])->name('event.graphic_upload_header_image');
    Route::delete('/{subdomain}/events-graphic/header-image', [GraphicController::class, 'deleteHeaderImage'])->name('event.graphic_delete_header_image');
    Route::post('/{subdomain}/clear-videos/{event_hash}/{role_hash}', [EventFanContentController::class, 'clearVideos'])->name('event.clear_videos');
    Route::post('/{subdomain}/requests/accept-event/{hash}', [EventController::class, 'accept'])->name('event.accept');
    Route::post('/{subdomain}/requests/decline-event/{hash}', [EventController::class, 'decline'])->name('event.decline');
    Route::post('/{subdomain}/requests/accept-all', [EventController::class, 'acceptAll'])->name('event.accept_all');
    // Appointments: owner-side type management (guest booking routes are in the public blocks).
    Route::post('/{subdomain}/appointments', [AppointmentTypeController::class, 'store'])->name('appointments.store');
    Route::put('/{subdomain}/appointments/{hash}', [AppointmentTypeController::class, 'update'])->name('appointments.update');
    Route::delete('/{subdomain}/appointments/{hash}', [AppointmentTypeController::class, 'destroy'])->name('appointments.destroy');
    Route::post('/{subdomain}/appointments/{hash}/toggle', [AppointmentTypeController::class, 'toggle'])->name('appointments.toggle');
    Route::post('/{subdomain}/appointments/{hash}/duplicate', [AppointmentTypeController::class, 'duplicate'])->name('appointments.duplicate');
    // Allocated seating: template CRUD plus the designer's read/save endpoints. Every one of
    // these is Enterprise-gated in the controller, editor-only, and scoped to the schedule.
    Route::post('/{subdomain}/seating', [SeatingPlanController::class, 'store'])->name('seating.store');
    Route::put('/{subdomain}/seating/{hash}', [SeatingPlanController::class, 'update'])->name('seating.update');
    Route::delete('/{subdomain}/seating/{hash}', [SeatingPlanController::class, 'destroy'])->name('seating.destroy');
    Route::post('/{subdomain}/seating/{hash}/duplicate', [SeatingPlanController::class, 'duplicate'])->name('seating.duplicate');
    Route::get('/{subdomain}/seating/{hash}/design', [SeatingPlanController::class, 'design'])->name('seating.design');
    Route::get('/{subdomain}/seating/{hash}/structure', [SeatingPlanController::class, 'structure'])->name('seating.structure');
    Route::put('/{subdomain}/seating/{hash}/structure', [SeatingPlanController::class, 'saveStructure'])->name('seating.save_structure')->middleware('throttle:60,1,seating_save');
    // "Modify this date only" - the same designer against one occurrence's snapshot. Registered
    // before nothing in particular; the /occurrence/ segment keeps it clear of the plan routes.
    Route::get('/{subdomain}/seating/occurrence/{hash}/design', [SeatingPlanController::class, 'designOccurrence'])->name('seating.occurrence_design');
    Route::get('/{subdomain}/seating/occurrence/{hash}/structure', [SeatingPlanController::class, 'occurrenceStructure'])->name('seating.occurrence_structure');
    Route::put('/{subdomain}/seating/occurrence/{hash}/structure', [SeatingPlanController::class, 'saveOccurrenceStructure'])->name('seating.occurrence_save')->middleware('throttle:60,1,seating_save');
    Route::post('/{subdomain}/seating/occurrence/{hash}/revert', [SeatingPlanController::class, 'revertOccurrence'])->name('seating.occurrence_revert');

    // Box office console. Staff-side, so the payload here carries the internal hold note and the
    // booker - deliberately a different controller from the guest picker's.
    //
    // The five write actions share one limiter. Each takes an array of seats, so even clearing a
    // whole row is a handful of requests, but each can also refund money, create a sale, or mail
    // the waitlist - and on a selfhost install QUEUE_CONNECTION=sync sends that mail inside the
    // request. A stuck retry loop or a compromised staff account should not be able to empty a
    // house or a mail quota faster than a person could click.
    Route::get('/{subdomain}/seating/box-office/{hash}', [BoxOfficeController::class, 'show'])->name('box_office.show');
    Route::get('/{subdomain}/seating/box-office/{hash}/state', [BoxOfficeController::class, 'state'])->name('box_office.state');
    Route::post('/{subdomain}/seating/box-office/{hash}/block', [BoxOfficeController::class, 'block'])->name('box_office.block')->middleware('throttle:60,1,box_office');
    Route::post('/{subdomain}/seating/box-office/{hash}/unblock', [BoxOfficeController::class, 'unblock'])->name('box_office.unblock')->middleware('throttle:60,1,box_office');
    Route::post('/{subdomain}/seating/box-office/{hash}/release-seat', [BoxOfficeController::class, 'releaseSeat'])->name('box_office.release_seat')->middleware('throttle:60,1,box_office');
    Route::post('/{subdomain}/seating/box-office/{hash}/exchange', [BoxOfficeController::class, 'exchange'])->name('box_office.exchange')->middleware('throttle:60,1,box_office');
    Route::post('/{subdomain}/seating/box-office/{hash}/book', [BoxOfficeController::class, 'bookSeats'])->name('box_office.book')->middleware('throttle:60,1,box_office');
    Route::get('/{subdomain}/seating/box-office/{hash}/report', [BoxOfficeController::class, 'report'])->name('box_office.report');
    Route::get('/{subdomain}/seating/box-office/{hash}/report.csv', [BoxOfficeController::class, 'reportCsv'])->name('box_office.report_csv');
    // The vendor map, owner side. Every one is editor-only and scoped to the schedule
    // (VendorMapController::mapFor()); the AI and the vendor link are Pro, decided there too.
    Route::post('/{subdomain}/vendor-map/setup', [VendorMapController::class, 'setup'])->name('vendor_map.setup')->middleware('throttle:10,1,vendor_map_setup');
    Route::post('/{subdomain}/vendor-map/settings', [VendorMapController::class, 'settings'])->name('vendor_map.settings');
    Route::get('/{subdomain}/vendor-map/design', [VendorMapController::class, 'design'])->name('vendor_map.design');
    Route::get('/{subdomain}/vendor-map/structure', [VendorMapController::class, 'structure'])->name('vendor_map.structure');
    Route::put('/{subdomain}/vendor-map/structure', [VendorMapController::class, 'saveStructure'])->name('vendor_map.save_structure')->middleware('throttle:60,1,vendor_map_save');
    Route::get('/{subdomain}/vendor-map/day', [VendorMapController::class, 'day'])->name('vendor_map.day');
    Route::post('/{subdomain}/vendor-map/photos', [VendorMapController::class, 'uploadPhotos'])->name('vendor_map.photos')->middleware('throttle:30,1,vendor_map_ai');
    Route::get('/{subdomain}/vendor-map/draft', [VendorMapController::class, 'latestDraft'])->name('vendor_map.draft');
    Route::post('/{subdomain}/vendor-map/draft/{draft}/parse', [VendorMapController::class, 'parseDraft'])->name('vendor_map.draft.parse')->middleware('throttle:20,1,vendor_map_ai');
    Route::get('/{subdomain}/vendor-map/private/{kind}/{id}/{index?}', [VendorMapController::class, 'privateImage'])->name('vendor_map.private_image')->where('index', '[0-9]+');
    Route::post('/{subdomain}/vendor-map/occupants/{occupant}/{action}', [VendorMapController::class, 'decide'])->name('vendor_map.decide')->where('action', 'approve|decline|undo|absent|present|remove');
    Route::post('/{subdomain}/vendor-map/approve-all', [VendorMapController::class, 'approveAll'])->name('vendor_map.approve_all');
    Route::post('/{subdomain}/vendor-map/move', [VendorMapController::class, 'move'])->name('vendor_map.move');
    Route::post('/{subdomain}/vendor-map/day-vendor', [VendorMapController::class, 'addForDay'])->name('vendor_map.day_vendor');
    Route::post('/{subdomain}/vendor-map/cancel-day', [VendorMapController::class, 'cancelDay'])->name('vendor_map.cancel_day');
    Route::post('/{subdomain}/vendor-map/reopen-day', [VendorMapController::class, 'reopenDay'])->name('vendor_map.reopen_day');
    Route::post('/{subdomain}/vendor-map/link', [VendorMapController::class, 'link'])->name('vendor_map.link');
    Route::get('/{subdomain}/vendor-map/sign', [VendorMapController::class, 'sign'])->name('vendor_map.sign');
    Route::get('/{subdomain}/vendor-map/sign.png', [VendorMapController::class, 'signImage'])->name('vendor_map.sign_image');
    // Saved layouts of the map (VendorMapLayouts): keep the drawing under a name, use one, delete one.
    Route::post('/{subdomain}/vendor-map/layouts', [VendorMapLayoutController::class, 'store'])->name('vendor_map.layouts.store')->middleware('throttle:30,1,vendor_map_layout');
    Route::post('/{subdomain}/vendor-map/layouts/{layout}/use', [VendorMapLayoutController::class, 'apply'])->name('vendor_map.layouts.apply')->middleware('throttle:30,1,vendor_map_layout');
    Route::delete('/{subdomain}/vendor-map/layouts/{layout}', [VendorMapLayoutController::class, 'destroy'])->name('vendor_map.layouts.destroy')->middleware('throttle:30,1,vendor_map_layout');

    // Booking details (the Participants tab, role.view_admin tab "participants"): what a
    // schedule's team keeps about one of the people on its events. Addressed by the participant
    // (p/) or, for one not on an event yet, by the booking itself (b/); never both shapes at one
    // depth. ParticipantBookingController asks who may see and who may change each.
    Route::post('/{subdomain}/participants', [ParticipantBookingController::class, 'add'])->name('participant_booking.add')->middleware('throttle:30,1,participant_booking_add');
    Route::get('/{subdomain}/participants/{by}/{ref}', [ParticipantBookingController::class, 'show'])->name('participant_booking.show')->where(['by' => 'p|b', 'ref' => '[A-Za-z0-9]+']);
    Route::post('/{subdomain}/participants/{by}/{ref}', [ParticipantBookingController::class, 'save'])->name('participant_booking.save')->where(['by' => 'p|b', 'ref' => '[A-Za-z0-9]+']);
    Route::delete('/{subdomain}/participants/{by}/{ref}', [ParticipantBookingController::class, 'clear'])->name('participant_booking.clear')->where(['by' => 'p|b', 'ref' => '[A-Za-z0-9]+']);
    Route::post('/{subdomain}/participants/{by}/{ref}/{action}', [ParticipantBookingController::class, 'act'])->name('participant_booking.act')->where(['by' => 'p|b', 'ref' => '[A-Za-z0-9]+', 'action' => 'hide|unhide|link|unlink']);
    Route::post('/{subdomain}/participants/{by}/{ref}/items', [ParticipantBookingController::class, 'addItem'])->name('participant_booking.add_item')->where(['by' => 'p|b', 'ref' => '[A-Za-z0-9]+'])->middleware('throttle:30,1,participant_booking_upload');
    Route::get('/{subdomain}/participants/{by}/{ref}/items/{item}', [ParticipantBookingController::class, 'item'])->name('participant_booking.item')->where(['by' => 'p|b', 'ref' => '[A-Za-z0-9]+', 'item' => '[A-Za-z0-9]+']);
    Route::get('/{subdomain}/participants/{by}/{ref}/items/{item}/thumb', [ParticipantBookingController::class, 'thumb'])->name('participant_booking.thumb')->where(['by' => 'p|b', 'ref' => '[A-Za-z0-9]+', 'item' => '[A-Za-z0-9]+']);
    Route::post('/{subdomain}/participants/{by}/{ref}/items/{item}', [ParticipantBookingController::class, 'updateItem'])->name('participant_booking.update_item')->where(['by' => 'p|b', 'ref' => '[A-Za-z0-9]+', 'item' => '[A-Za-z0-9]+']);
    Route::delete('/{subdomain}/participants/{by}/{ref}/items/{item}', [ParticipantBookingController::class, 'deleteItem'])->name('participant_booking.delete_item')->where(['by' => 'p|b', 'ref' => '[A-Za-z0-9]+', 'item' => '[A-Za-z0-9]+']);
    // Owner-side reschedule. Throttled like the other write routes: it drives the same inline calendar
    // fan-out and guest mail, so a compromised editor account should not be unbounded.
    Route::get('/{subdomain}/appointments/bookings/{saleHash}/reschedule', [AppointmentTypeController::class, 'showBookingReschedule'])->name('appointments.booking_reschedule');
    Route::get('/{subdomain}/appointments/bookings/{saleHash}/reschedule/slots', [AppointmentTypeController::class, 'bookingRescheduleSlots'])->name('appointments.booking_reschedule_slots')->middleware('throttle:60,1,owner_resched_slots');
    Route::post('/{subdomain}/appointments/bookings/{saleHash}/reschedule', [AppointmentTypeController::class, 'bookingReschedule'])->name('appointments.booking_reschedule.store')->middleware('throttle:30,1,owner_resched_post');
    Route::post('/{subdomain}/appointments/bookings/{saleHash}/cancel', [AppointmentTypeController::class, 'bookingCancel'])->name('appointments.booking_cancel');
    Route::post('/{subdomain}/publish-event/{hash}', [EventController::class, 'publish'])->name('event.publish');
    Route::post('/{subdomain}/preview-link', [RoleController::class, 'previewLink'])->name('role.preview_link');
    Route::get('/{subdomain}/followers/qr-code', [RoleFollowController::class, 'qrCode'])->name('role.qr_code');
    Route::delete('/{subdomain}/subscribers/{hash}', [RoleSubscriberController::class, 'remove'])
        ->name('role.subscribers.remove')->where('hash', '[A-Za-z0-9+=]+');
    Route::get('/{subdomain}/team/add-member', [RoleTeamController::class, 'createMember'])->name('role.create_member');
    Route::post('/{subdomain}/team/add-member', [RoleTeamController::class, 'storeMember'])->name('role.store_member');
    Route::delete('/{subdomain}/team/remove-member/{hash}', [RoleTeamController::class, 'removeMember'])->name('role.remove_member');
    Route::patch('/{subdomain}/team/update-member-level/{hash}', [RoleTeamController::class, 'updateMemberLevel'])->name('role.update_member_level');
    // Ownership handover, owner side. Owner-only in the controller (roles.user_id, not
    // isEditor) - an admin can manage members but cannot give the schedule away.
    Route::get('/{subdomain}/team/transfer', [RoleTransferController::class, 'createTransfer'])->name('role.transfer.create');
    Route::post('/{subdomain}/team/transfer', [RoleTransferController::class, 'storeTransfer'])->name('role.transfer.store')->middleware('throttle:5,1');
    Route::post('/{subdomain}/team/transfer/cancel', [RoleTransferController::class, 'cancelTransfer'])->name('role.transfer.cancel');
    Route::post('/{subdomain}/team/transfer/resend', [RoleTransferController::class, 'resendTransfer'])->name('role.transfer.resend')->middleware('throttle:5,1');
    // Promoter links: their list is a tab of the schedule (role.view_admin, tab "promoters");
    // these answer its forms. For the owner and the admins, checked in the controller.
    Route::post('/{subdomain}/promoters', [PromoterLinkController::class, 'store'])->name('role.promoters.store')->where('subdomain', '(?!admin(?=/|$))[^/]+');
    Route::put('/{subdomain}/promoters/{hash}', [PromoterLinkController::class, 'update'])->name('role.promoters.update')->where('subdomain', '(?!admin(?=/|$))[^/]+');
    Route::post('/{subdomain}/promoters/{hash}/archive', [PromoterLinkController::class, 'archive'])->name('role.promoters.archive')->where('subdomain', '(?!admin(?=/|$))[^/]+');
    Route::post('/{subdomain}/promoters/{hash}/restore', [PromoterLinkController::class, 'restore'])->name('role.promoters.restore')->where('subdomain', '(?!admin(?=/|$))[^/]+');
    // Feeds: the addresses a schedule keeps reading for events. Their list is a tab of the
    // schedule (role.view_admin, tab "feeds"); these are what changes one. For the owner and the
    // admins, checked in the controller. The check is throttled: it fetches somebody else's server.
    // A schedule's feeds. Never a schedule called admin (no schedule can be): /admin/feeds and
    // what hangs off it are the platform's own pages, registered further down.
    Route::where(['subdomain' => '(?!admin(?=/|$))[^/]+'])->group(function () {
        Route::get('/{subdomain}/feeds/add', [EventFeedController::class, 'create'])->name('role.feeds.create');
        Route::post('/{subdomain}/feeds/check', [EventFeedController::class, 'check'])->name('role.feeds.check')->middleware('throttle:10,1');
        Route::post('/{subdomain}/feeds', [EventFeedController::class, 'store'])->name('role.feeds.store');
        Route::get('/{subdomain}/feeds/{hash}', [EventFeedController::class, 'show'])->name('role.feeds.show');
        Route::get('/{subdomain}/feeds/{hash}/edit', [EventFeedController::class, 'edit'])->name('role.feeds.edit');
        Route::put('/{subdomain}/feeds/{hash}', [EventFeedController::class, 'update'])->name('role.feeds.update');
        Route::delete('/{subdomain}/feeds/{hash}', [EventFeedController::class, 'destroy'])->name('role.feeds.destroy');
        Route::post('/{subdomain}/feeds/{hash}/read', [EventFeedController::class, 'read'])->name('role.feeds.read')->middleware('throttle:10,1');
        Route::post('/{subdomain}/feeds/{hash}/pause', [EventFeedController::class, 'pause'])->name('role.feeds.pause');
        Route::post('/{subdomain}/feeds/{hash}/resume', [EventFeedController::class, 'resume'])->name('role.feeds.resume');
        Route::post('/{subdomain}/feeds/{hash}/review', [EventFeedController::class, 'review'])->name('role.feeds.review');
        Route::post('/{subdomain}/feeds/{hash}/publish-all', [EventFeedController::class, 'publishAll'])->name('role.feeds.publish_all');
        Route::post('/{subdomain}/feeds/{hash}/decide/{item}', [EventFeedController::class, 'decide'])->name('role.feeds.decide');
        Route::post('/{subdomain}/feeds/{hash}/undo', [EventFeedController::class, 'undo'])->name('role.feeds.undo');
        // What a calendar sync is keeping off the schedule's public page (CalendarArrival), for
        // the owner and the admins to publish or keep hidden.
        Route::get('/{subdomain}/calendar-review', [CalendarReviewController::class, 'index'])->name('role.calendar_review');
        Route::post('/{subdomain}/calendar-review', [CalendarReviewController::class, 'decide'])->name('role.calendar_review.decide');
        Route::post('/{subdomain}/calendar-review/publish-all', [CalendarReviewController::class, 'publishAll'])->name('role.calendar_review.publish_all');
        Route::post('/{subdomain}/calendar-review/keep-publishing/{provider}', [CalendarReviewController::class, 'keepPublishing'])->name('role.calendar_review.keep_publishing')->where('provider', 'google|microsoft|caldav');
    });
    Route::delete('/{subdomain}/uncurate-event/{hash}', [EventController::class, 'uncurate'])->name('event.uncurate');
    Route::get('/{subdomain}/import', [EventImportController::class, 'showImportHub'])->name('event.show_import');
    Route::get('/{subdomain}/import/ai', [EventImportController::class, 'showImport'])->name('event.show_import_ai');
    // One request per event, and an import offers up to 100 at a time. At 60 a minute a full
    // import met the limit two thirds of the way through.
    Route::post('/{subdomain}/import/ai', [EventImportController::class, 'import'])->name('event.import')->middleware('throttle:120,1');
    Route::get('/{subdomain}/import/done', [EventImportController::class, 'importDone'])->name('event.import_done');
    Route::post('/{subdomain}/import/undo', [EventImportController::class, 'importUndo'])->name('event.import_undo')->middleware('throttle:10,1');
    Route::get('/{subdomain}/import/eventbrite', [EventbriteController::class, 'show'])->name('event.show_import_eventbrite');
    Route::post('/{subdomain}/import/eventbrite/connect', [EventbriteController::class, 'connect'])->name('event.eventbrite_connect')->middleware('throttle:10,1');
    Route::post('/{subdomain}/import/eventbrite/import', [EventbriteController::class, 'import'])->name('event.eventbrite_import')->middleware('throttle:60,1');
    Route::post('/{subdomain}/parse', [EventImportController::class, 'parse'])->name('event.parse')->middleware('throttle:30,1');
    Route::post('/{subdomain}/parse-event-parts', [EventImportController::class, 'parseEventParts'])->name('event.parse_parts')->middleware('throttle:30,1');
    Route::post('/{subdomain}/generate-flyer', [EventController::class, 'generateFlyer'])->name('event.generate_flyer');
    Route::get('/{subdomain}/generate-flyer/{requestId}', [EventController::class, 'pollFlyer'])->name('event.poll_flyer');
    Route::post('/{subdomain}/generate-style', [RoleAiController::class, 'generateStyle'])->name('role.generate_style');
    Route::post('/{subdomain}/generate-style-image', [RoleAiController::class, 'generateStyleImage'])->name('role.generate_style_image');
    Route::get('/{subdomain}/generate-style-image/{requestId}', [RoleAiController::class, 'pollStyleImage'])->name('role.poll_style_image');
    Route::post('/{subdomain}/generate-schedule-details', [RoleAiController::class, 'generateScheduleDetails'])->name('role.generate_schedule_details');
    Route::post('/{subdomain}/get-style-prompt', [RoleAiController::class, 'getStylePrompt'])->name('role.get_style_prompt');
    Route::post('/{subdomain}/get-schedule-details-prompt', [RoleAiController::class, 'getScheduleDetailsPrompt'])->name('role.get_schedule_details_prompt');
    Route::post('/generate-style', [RoleAiController::class, 'generateStyleNew'])->name('role.generate_style_new');
    Route::post('/generate-style-image', [RoleAiController::class, 'generateStyleImageNew'])->name('role.generate_style_image_new');
    Route::get('/generate-style-image/{requestId}', [RoleAiController::class, 'pollStyleImageNew'])->name('role.poll_style_image_new');
    Route::post('/generate-schedule-details', [RoleAiController::class, 'generateScheduleDetailsNew'])->name('role.generate_schedule_details_new');
    Route::post('/get-style-prompt', [RoleAiController::class, 'getStylePromptNew'])->name('role.get_style_prompt_new');
    Route::post('/get-schedule-details-prompt', [RoleAiController::class, 'getScheduleDetailsPromptNew'])->name('role.get_schedule_details_prompt_new');
    Route::post('/{subdomain}/generate-event-details', [EventController::class, 'generateEventDetails'])->name('event.generate_event_details');
    Route::post('/{subdomain}/get-event-details-prompt', [EventController::class, 'getEventDetailsPrompt'])->name('event.get_event_details_prompt');
    Route::post('/{subdomain}/test-import', [RoleController::class, 'testImport'])->name('role.test_import');
    Route::post('/{subdomain}/update-all-categories', [RoleController::class, 'updateAllCategories'])->name('role.update_all_categories');
    Route::post('/{subdomain}/update-all-slugs', [RoleController::class, 'updateAllSlugs'])->name('role.update_all_slugs');
    Route::get('/{subdomain}/search-youtube', [RoleVideoController::class, 'searchYouTube'])->name('role.search_youtube');
    Route::get('/{subdomain}/match-videos', [RoleVideoController::class, 'getTalentRolesWithoutVideos'])->name('role.talent_roles_without_videos');
    Route::post('/{subdomain}/save-video', [RoleVideoController::class, 'saveVideo'])->name('role.save_video');
    Route::post('/{subdomain}/save-videos', [RoleVideoController::class, 'saveVideos'])->name('role.save_videos');
    Route::post('/{subdomain}/remove-video', [RoleVideoController::class, 'removeVideo'])->name('role.remove_video')->middleware('throttle:60,1');

    Route::post('/{subdomain}/approve-video/{hash}', [EventFanContentController::class, 'approveVideo'])->name('event.approve_video');
    Route::delete('/{subdomain}/reject-video/{hash}', [EventFanContentController::class, 'rejectVideo'])->name('event.reject_video');
    Route::post('/{subdomain}/approve-comment/{hash}', [EventFanContentController::class, 'approveComment'])->name('event.approve_comment');
    Route::delete('/{subdomain}/reject-comment/{hash}', [EventFanContentController::class, 'rejectComment'])->name('event.reject_comment');
    Route::post('/{subdomain}/approve-photo/{hash}', [EventFanContentController::class, 'approvePhoto'])->name('event.approve_photo');
    Route::delete('/{subdomain}/reject-photo/{hash}', [EventFanContentController::class, 'rejectPhoto'])->name('event.reject_photo');
    Route::get('/{subdomain}/download-photos/{event_hash}', [EventFanContentController::class, 'downloadPhotos'])->name('event.download_photos')->middleware('throttle:5,1');
    Route::delete('/{subdomain}/carpool/remove-offer/{offer_hash}', [CarpoolController::class, 'adminRemoveOffer'])->name('carpool.admin_remove_offer');
    Route::delete('/{subdomain}/carpool/dismiss-report/{report_hash}', [CarpoolController::class, 'adminDismissReport'])->name('carpool.admin_dismiss_report');

    Route::post('/{subdomain}/polls/{event_hash}', [EventPollController::class, 'storePoll'])->name('event.store_poll');
    Route::put('/{subdomain}/polls/{event_hash}/{poll_hash}', [EventPollController::class, 'updatePoll'])->name('event.update_poll');
    Route::delete('/{subdomain}/polls/{event_hash}/{poll_hash}', [EventPollController::class, 'deletePoll'])->name('event.delete_poll');
    Route::post('/{subdomain}/polls/{event_hash}/{poll_hash}/toggle', [EventPollController::class, 'togglePoll'])->name('event.toggle_poll');
    Route::post('/{subdomain}/polls/{event_hash}/{poll_hash}/approve-option', [EventPollController::class, 'approvePollOption'])->name('event.approve_poll_option');
    Route::post('/{subdomain}/polls/{event_hash}/{poll_hash}/reject-option', [EventPollController::class, 'rejectPollOption'])->name('event.reject_poll_option');

    Route::get('/{subdomain}/scan-agenda', [EventImportController::class, 'scanAgenda'])->name('event.scan_agenda')->where('subdomain', '(?!docs(?=/|$))[^/]+');
    Route::post('/{subdomain}/save-event-parts', [EventImportController::class, 'saveEventParts'])->name('event.save_parts');

    Route::get('/{subdomain}/audit-log', [RoleAdminController::class, 'auditLog'])->name('role.audit_log')->where('subdomain', '(?!docs(?=/|$)|admin(?=/|$))[^/]+');
    // `features` is excluded for the same reason as `docs`: this group is domain-less and is
    // registered first, so /features/availability and /features/appointments would otherwise match
    // here as subdomain+tab and 302 to the login page instead of reaching the marketing pages.
    //
    // Only on the nexus, because that is the only place those marketing routes are registered (see
    // the `if (config('app.is_nexus'))` block below). Excluding it everywhere would cost a selfhost
    // install a schedule legitimately living at /features - the reserved-subdomain list in Role.php
    // is gated on config('app.hosted') and is not consulted by the rename path at all, so a
    // schedule really can hold that subdomain.
    // "admin" as well: /admin/feeds is the platform's own page, and without this it is the Feeds
    // tab of a schedule called admin, which no schedule can be (Subdomains::RESERVED_SUBDOMAINS).
    $adminTabSubdomain = config('app.is_nexus')
        ? '(?!docs(?=/|$)|features(?=/|$)|admin(?=/|$))[^/]+'
        : '(?!docs(?=/|$)|admin(?=/|$))[^/]+';
    Route::get('/{subdomain}/{tab}', [RoleAdminController::class, 'viewAdmin'])->name('role.view_admin')->where('tab', 'schedule|templates|participants|availability|appointments|seating|vendor-map|requests|feeds|followers|team|promoters|plan|videos')->where('subdomain', $adminTabSubdomain);

    Route::post('/{subdomain}/upload-image', [EventController::class, 'uploadImage'])->name('event.upload_image')->middleware('throttle:60,1');

    // The organizer gallery editor uploads each photo the moment it is added, as a draft that
    // the edit form's Save commits (GalleryUtils::sync()). A 50-photo drop is 50 requests, hence
    // the allowance. Each route has its own prefix: the throttle key is prefix plus user, so a
    // shared prefix would be one bucket held to whichever limit it met first.
    Route::post('/{subdomain}/gallery/upload', [GalleryController::class, 'upload'])->name('gallery.upload')->middleware('throttle:120,1,gallery_upload');
    Route::post('/{subdomain}/gallery/from-fan-photos', [GalleryController::class, 'fromFanPhotos'])->name('gallery.from_fan_photos')->middleware('throttle:30,1,gallery_fan');

    Route::get('/api/documentation', fn () => redirect()->route('marketing.docs.developer.api'))->name('api.documentation');

    Route::patch('/api-settings', [ApiSettingsController::class, 'update'])->name('api-settings.update');

    // Webhook settings
    Route::post('/webhooks', [WebhookSettingsController::class, 'store'])->name('webhooks.store');
    Route::put('/webhooks/{webhookHash}', [WebhookSettingsController::class, 'update'])->name('webhooks.update');
    Route::delete('/webhooks/{webhookHash}', [WebhookSettingsController::class, 'destroy'])->name('webhooks.destroy');
    Route::post('/webhooks/{webhookHash}/toggle', [WebhookSettingsController::class, 'toggle'])->name('webhooks.toggle');
    Route::post('/webhooks/{webhookHash}/regenerate-secret', [WebhookSettingsController::class, 'regenerateSecret'])->name('webhooks.regenerate_secret');
    Route::post('/webhooks/{webhookHash}/test', [WebhookSettingsController::class, 'test'])->name('webhooks.test');
    Route::get('/webhooks/{webhookHash}/deliveries', [WebhookSettingsController::class, 'deliveries'])->name('webhooks.deliveries');

    // Support chat routes (hosted only)
    if (config('app.hosted')) {
        Route::middleware('throttle:30,1')->group(function () {
            Route::get('/support-chat/status', [SupportChatController::class, 'status'])->name('support-chat.status');
            Route::get('/support-chat/messages', [SupportChatController::class, 'getMessages'])->name('support-chat.messages');
            Route::post('/support-chat/messages', [SupportChatController::class, 'sendMessage'])->name('support-chat.send');
            Route::post('/support-chat/mark-read', [SupportChatController::class, 'markRead'])->name('support-chat.mark-read');

            // The admin's own presence, pinged from every AP page by partials/support-presence.
            // Deliberately outside the `admin` middleware (see SupportChatController) - the
            // controller checks isAdmin() itself.
            Route::post('/support-chat/presence/ping', [SupportChatController::class, 'presencePing'])->name('support-chat.presence.ping');
            Route::post('/support-chat/presence/confirm', [SupportChatController::class, 'presenceConfirm'])->name('support-chat.presence.confirm');
            Route::post('/support-chat/presence/online', [SupportChatController::class, 'presenceOnline'])->name('support-chat.presence.online');
            Route::post('/support-chat/presence/offline', [SupportChatController::class, 'presenceOffline'])->name('support-chat.presence.offline');
        });
    }

    // Admin password confirmation (outside admin middleware - the admin middleware redirects here)
    Route::get('/admin/confirm-password', [AdminController::class, 'showConfirmPassword'])
        ->name('admin.password.confirm.show');
    Route::post('/admin/confirm-password', [AdminController::class, 'confirmPassword'])
        ->name('admin.password.confirm')
        ->middleware('throttle:5,1');

    // Admin routes (only for admin users) - protected by admin middleware for defense-in-depth
    Route::middleware(['admin', 'throttle:30,1'])->group(function () {
        // The dashboard is the live view (Realtime) with the slower cards under it. On every
        // install: tracking is off by default off the nexus, and the page explains how to turn it
        // on rather than disappearing. Its cards load after the page, each from its own address.
        Route::get('/admin/dashboard', [AdminDashboardController::class, 'index'])->name('admin.dashboard');
        Route::get('/admin/dashboard/revenue', [AdminDashboardController::class, 'revenue'])->name('admin.dashboard.revenue');
        Route::get('/admin/dashboard/panels/{panel}', [AdminDashboardController::class, 'panel'])
            ->whereIn('panel', AdminDashboardController::PANELS)->name('admin.dashboard.panel');
        Route::redirect('/admin', '/admin/dashboard');
        // Realtime was a page of its own until 2026-10. Its filters and ?trend= are bookmarked,
        // which Route::redirect() would drop.
        Route::get('/admin/realtime', fn (Request $request) => redirect()->to(route('admin.dashboard').($request->getQueryString() ? '?'.$request->getQueryString() : '')))->name('admin.realtime');
        Route::get('/admin/realtime/data', [AdminRealtimeController::class, 'data'])->name('admin.realtime.data');
        Route::get('/admin/realtime/trends', [AdminRealtimeController::class, 'trends'])->name('admin.realtime.trends');
        Route::get('/admin/realtime/so-far', [AdminRealtimeController::class, 'soFar'])->name('admin.realtime.so_far');
        Route::get('/admin/realtime/breakdowns', [AdminRealtimeController::class, 'breakdowns'])->name('admin.realtime.breakdowns');
        Route::post('/admin/settings/realtime', [AdminRealtimeController::class, 'updateSettings'])->name('admin.settings.update_realtime');
        Route::get('/admin/users', [AdminUserController::class, 'users'])->name('admin.users');
        Route::get('/admin/revenue', [AdminRevenueController::class, 'revenue'])->name('admin.revenue');
        // Only ever acts on a subscription still billing for a deleted schedule - see
        // AdminAlertService::orphanedBilling().
        Route::post('/admin/subscriptions/{subscription}/cancel-orphaned', [AdminRevenueController::class, 'cancelOrphanedSubscription'])->name('admin.subscriptions.cancel_orphaned');
        Route::get('/admin/analytics', [AdminAnalyticsController::class, 'analytics'])->name('admin.analytics');
        Route::get('/admin/usage', [AdminUsageController::class, 'usage'])->name('admin.usage');
        // Growth reporting. Registered everywhere but runtime-404s off a hosted install
        // (there are no tiers or subscriptions on a single-tenant selfhost, so the page
        // would be misleading). Same registration-time reasoning as federation below:
        // phpunit leaves IS_HOSTED unset, so a registration-time gate would be untestable.
        Route::get('/admin/growth', [AdminGrowthController::class, 'growth'])->name('admin.growth');
        Route::get('/admin/growth/stamp', [AdminGrowthController::class, 'growthStamp'])->name('admin.growth.stamp');
        Route::post('/admin/growth/hero-test/reset', [AdminGrowthController::class, 'growthResetHeroTest'])->name('admin.growth.hero_test_reset');
        Route::post('/admin/growth/hero-test/end', [AdminGrowthController::class, 'growthEndHeroTest'])->name('admin.growth.hero_test_end');
        Route::get('/admin/boost', [AdminBoostController::class, 'boost'])->name('admin.boost');
        Route::post('/admin/boost/grant-credit', [AdminBoostController::class, 'boostGrantCredit'])->name('admin.boost.grant_credit');
        Route::post('/admin/boost/set-limit', [AdminBoostController::class, 'boostSetLimit'])->name('admin.boost.set_limit');
        Route::post('/admin/boost/partners', [BoostPartnerAdminController::class, 'enable'])->name('admin.boost.partners.enable');
        Route::post('/admin/boost/partners/{partner}/confirm', [BoostPartnerAdminController::class, 'confirm'])->name('admin.boost.partners.confirm');
        Route::post('/admin/boost/partners/{partner}/disable', [BoostPartnerAdminController::class, 'disable'])->name('admin.boost.partners.disable');
        Route::post('/admin/translation/retry', [AdminUsageController::class, 'retryTranslation'])->name('admin.translation.retry');
        // App Update (selfhost). Registered on every install and 404'd at runtime inside the
        // controller, matching the federation and growth routes above: phpunit pins
        // IS_NEXUS=true, and AdminAlertService::row() drops any alert row whose route is not
        // registered - silently - so a registration-time gate would make the nav badge both
        // untestable and invisible with nothing to debug.
        Route::get('/admin/app-update', [AdminAppUpdateController::class, 'appUpdate'])->name('admin.app_update');
        Route::post('/admin/app-update/run', [AdminAppUpdateController::class, 'appUpdateRun'])->name('admin.app_update.run');
        // Tighter than the group's 30/min: unauthenticated GitHub allows 60 calls an hour for
        // the whole install, and this is the only button that spends that budget on demand.
        Route::post('/admin/app-update/check', [AdminAppUpdateController::class, 'appUpdateCheck'])
            ->name('admin.app_update.check')
            ->middleware('throttle:5,1');
        Route::get('/admin/settings', [AdminSettingsController::class, 'settings'])->name('admin.settings');
        Route::post('/admin/settings', [AdminSettingsController::class, 'updateSettings'])->name('admin.settings.update');
        // Own endpoint, not admin.settings.update: cards sharing that action have to carry
        // each other's values through as hidden inputs, and a miss silently wipes settings.
        Route::post('/admin/settings/monetization', [AdminSettingsController::class, 'updateAdsSettings'])->name('admin.settings.update_ads');
        Route::post('/admin/settings/accommodation', [AdminSettingsController::class, 'updateStay22Settings'])->name('admin.settings.update_stay22');
        Route::post('/admin/settings/home-quotes', [AdminSettingsController::class, 'updateHomeQuotes'])->name('admin.settings.update_home_quotes');
        Route::post('/admin/settings/currency', [AdminSettingsController::class, 'updateCurrencySettings'])->name('admin.settings.update_currency');
        Route::post('/admin/settings/home-schedule', [AdminSettingsController::class, 'updateHomeSchedule'])->name('admin.settings.update_home_schedule');
        Route::post('/admin/settings/plan-pricing', [AdminSettingsController::class, 'updatePlanPricingSettings'])->name('admin.settings.update_plan_pricing');

        // Operator-authored privacy policy / terms / cookie policy. One endpoint per
        // document, for the reason given above.
        Route::get('/admin/legal', [AdminLegalController::class, 'index'])->name('admin.legal');
        Route::post('/admin/legal/{type}', [AdminLegalController::class, 'update'])
            ->where('type', 'privacy|terms|cookies')
            ->name('admin.legal.update');

        // Federation moderation. Registered everywhere but runtime-404s off the nexus,
        // because phpunit pins IS_NEXUS=true and a registration-time gate would be
        // untestable (same reasoning as the translation review routes below).
        Route::get('/admin/federation', [AdminFederationController::class, 'index'])->name('admin.federation');
        Route::post('/admin/federation/bulk', [AdminFederationController::class, 'bulk'])->name('admin.federation.bulk');
        Route::post('/admin/federation/{hash}/approve', [AdminFederationController::class, 'approve'])->name('admin.federation.approve');
        Route::post('/admin/federation/{hash}/suspend', [AdminFederationController::class, 'suspend'])->name('admin.federation.suspend');
        Route::post('/admin/federation/{hash}/welcome', [AdminFederationController::class, 'welcome'])->name('admin.federation.welcome');
        Route::get('/admin/federation/{hash}/welcome-preview', [AdminFederationController::class, 'welcomePreview'])->name('admin.federation.welcome_preview');
        Route::post('/admin/federation/{hash}/accept-address', [AdminFederationController::class, 'acceptAddress'])->name('admin.federation.accept_address');
        Route::post('/admin/federation/{hash}/delete', [AdminFederationController::class, 'destroy'])->name('admin.federation.delete');
        Route::post('/admin/federation/event/{hash}/block', [AdminFederationController::class, 'blockEvent'])->name('admin.federation.block_event');
        if (config('app.hosted')) {
            Route::get('/admin/domains', [AdminDomainController::class, 'domains'])->name('admin.domains');
            Route::post('/admin/domains/{role}/reprovision', [AdminDomainController::class, 'domainReprovision'])->name('admin.domains.reprovision');
            Route::post('/admin/domains/{role}/remove', [AdminDomainController::class, 'domainRemove'])->name('admin.domains.remove');
            Route::redirect('/admin/plans', '/admin/schedules');
        }

        // NOT hosted-gated, unlike the domain routes above, because the DESTRUCTIVE half of this
        // pair is not either. `role.claim.not_me.submit` is registered in both routing branches and
        // calls ScheduleDeletionService::markDeleted(), which renames the row and releases its
        // subdomain; ApiScheduleController::destroy() now goes through the same service. Restore is
        // the only caller of the matching undo, so while these sat behind the hosted flag a
        // selfhost operator could take a schedule down - or have a visitor do it - and had no way
        // back short of hand-written SQL. Reclaiming a squatted subdomain is arguably worth more to
        // a single-operator install than to the platform anyway.
        //
        // Same shape as admin.app_update and admin.federation above: registered everywhere, with
        // the controller owning the authorization. AdminScheduleController::schedules() counts Stripe
        // subscriptions and granted plans, which simply read zero off-platform.
        Route::get('/admin/feeds', [AdminFeedController::class, 'index'])->name('admin.feeds');
        Route::post('/admin/feeds/{hash}/read', [AdminFeedController::class, 'read'])->name('admin.feeds.read');
        Route::post('/admin/feeds/{hash}/resume', [AdminFeedController::class, 'resume'])->name('admin.feeds.resume');
        // Shutting an account out, and the list of what new accounts are refused for. On every
        // install: a selfhost that opens registration has the same spam.
        // Sites that may be serving a copy of the marketing pages. Nexus only, 404'd at runtime
        // inside the controller as the federation pages are.
        Route::get('/admin/copies', [AdminCopyController::class, 'index'])->name('admin.copies');
        Route::post('/admin/copies/{hash}/decide', [AdminCopyController::class, 'decide'])->name('admin.copies.decide');
        Route::post('/admin/copies/{hash}/check', [AdminCopyController::class, 'check'])
            ->name('admin.copies.check')
            ->middleware('throttle:10,1');
        Route::get('/admin/blocked', [AdminBlockController::class, 'index'])->name('admin.blocked');
        Route::post('/admin/blocked/list', [AdminBlockController::class, 'storeEntry'])->name('admin.blocked.entry.store');
        Route::post('/admin/blocked/list/{hash}/remove', [AdminBlockController::class, 'removeEntry'])->name('admin.blocked.entry.remove');
        Route::get('/admin/blocked/account/{hash}', [AdminBlockController::class, 'account'])->name('admin.blocked.account');
        Route::post('/admin/blocked/account/{hash}/block', [AdminBlockController::class, 'block'])->name('admin.blocked.block');
        Route::post('/admin/blocked/account/{hash}/unblock', [AdminBlockController::class, 'unblock'])->name('admin.blocked.unblock');
        Route::post('/admin/blocked/account/{hash}/not-spam', [AdminBlockController::class, 'notSpam'])->name('admin.blocked.not_spam');
        Route::post('/admin/blocked/account/{hash}/flag-again', [AdminBlockController::class, 'flagAgain'])->name('admin.blocked.flag_again');
        Route::post('/admin/blocked/words', [AdminBlockController::class, 'saveWords'])->name('admin.blocked.words');
        // Newsletters held for review and accounts whose email sending is paused
        // (AudienceMailGuard). Registered everywhere; the controller 404s off the hosted install.
        Route::get('/admin/mail-review', [AdminMailReviewController::class, 'index'])->name('admin.mail_review');
        Route::get('/admin/mail-review/newsletters/{hash}/preview', [AdminMailReviewController::class, 'preview'])->name('admin.mail_review.preview');
        Route::post('/admin/mail-review/newsletters/{hash}/approve', [AdminMailReviewController::class, 'approve'])->name('admin.mail_review.approve');
        Route::post('/admin/mail-review/newsletters/{hash}/reject', [AdminMailReviewController::class, 'reject'])->name('admin.mail_review.reject');
        Route::post('/admin/mail-review/accounts/{hash}/pause', [AdminMailReviewController::class, 'pause'])->name('admin.mail_review.pause');
        Route::post('/admin/mail-review/accounts/{hash}/enable', [AdminMailReviewController::class, 'enable'])->name('admin.mail_review.enable');
        Route::post('/admin/mail-review/accounts/{hash}/keep-paused', [AdminMailReviewController::class, 'keepPaused'])->name('admin.mail_review.keep_paused');
        Route::post('/admin/mail-review/accounts/{hash}/dismiss-flag', [AdminMailReviewController::class, 'dismissFlag'])->name('admin.mail_review.dismiss_flag');
        // Schedules a calendar sync made into somebody's private calendar (CalendarExposureWatch).
        // On every install: any install's owners can connect a calendar.
        Route::get('/admin/private-calendars', [AdminCalendarPrivacyController::class, 'index'])->name('admin.private_calendars');
        Route::get('/admin/private-calendars/{hash}', [AdminCalendarPrivacyController::class, 'show'])->name('admin.private_calendars.show');
        Route::post('/admin/private-calendars/{hash}/hide', [AdminCalendarPrivacyController::class, 'hide'])->name('admin.private_calendars.hide');
        Route::post('/admin/private-calendars/{hash}/put-back', [AdminCalendarPrivacyController::class, 'putBack'])->name('admin.private_calendars.put_back');
        Route::post('/admin/private-calendars/{hash}/pause', [AdminCalendarPrivacyController::class, 'pause'])->name('admin.private_calendars.pause');
        Route::post('/admin/private-calendars/{hash}/resume', [AdminCalendarPrivacyController::class, 'resume'])->name('admin.private_calendars.resume');
        Route::get('/admin/private-calendars/{hash}/email-preview', [AdminCalendarPrivacyController::class, 'emailPreview'])->name('admin.private_calendars.email_preview');
        Route::post('/admin/private-calendars/{hash}/email', [AdminCalendarPrivacyController::class, 'email'])->name('admin.private_calendars.email');
        Route::post('/admin/private-calendars/{hash}/reviewed', [AdminCalendarPrivacyController::class, 'reviewed'])->name('admin.private_calendars.reviewed');
        Route::get('/admin/schedules', [AdminScheduleController::class, 'schedules'])->name('admin.schedules');
        Route::get('/admin/schedules/{role}/edit', [AdminScheduleController::class, 'editSchedule'])->name('admin.schedules.edit');
        Route::put('/admin/schedules/{role}', [AdminScheduleController::class, 'updateSchedule'])->name('admin.schedules.update');
        Route::post('/admin/schedules/{role}/verify-email', [AdminScheduleController::class, 'verifyScheduleEmail'])->name('admin.schedules.verify_email');
        Route::post('/admin/schedules/{role}/verify-phone', [AdminScheduleController::class, 'verifySchedulePhone'])->name('admin.schedules.verify_phone');
        // Taking a squatted subdomain back. mark-deleted also RELEASES the name (roles.subdomain
        // is UNIQUE, so the row has to be renamed for anyone else to have it), and it tolerates
        // an already-deleted row so the backlog the API/unfollow/merge paths left behind -
        // deleted but still holding their names - is reachable too.
        Route::post('/admin/schedules/{role}/mark-deleted', [AdminScheduleController::class, 'markScheduleDeleted'])->name('admin.schedules.mark_deleted');
        Route::post('/admin/schedules/{role}/restore', [AdminScheduleController::class, 'restoreSchedule'])->name('admin.schedules.restore');
        Route::put('/admin/schedules/{role}/details', [AdminScheduleController::class, 'updateScheduleDetails'])->name('admin.schedules.update_details');

        if (config('app.hosted')) {
            Route::get('/admin/referrals', [AdminReferralController::class, 'referrals'])->name('admin.referrals');
        }

        Route::get('/admin/audit-log', [AdminLogController::class, 'auditLog'])->name('admin.audit_log');
        Route::post('/admin/sale/{sale}/approve', [AdminSaleController::class, 'approveSale'])->name('admin.sale.approve');
        Route::post('/admin/sale/{sale}/refund', [AdminSaleController::class, 'refundSale'])->name('admin.sale.refund');
        Route::post('/admin/promotions/{campaign}/approve', [AdminBoostController::class, 'approvePromotion'])->name('admin.promotions.approve');
        Route::post('/admin/promotions/{campaign}/reject', [AdminBoostController::class, 'rejectPromotion'])->name('admin.promotions.reject');
        Route::post('/admin/boost/{campaign}/approve', [AdminBoostController::class, 'approveBoost'])->name('admin.boost.approve');
        Route::post('/admin/boost/{campaign}/refund', [AdminBoostController::class, 'refundBoost'])->name('admin.boost.refund');

        // Admin queue routes
        Route::get('/admin/queue', [AdminQueueController::class, 'queue'])->name('admin.queue');
        Route::post('/admin/queue/retry/{id}', [AdminQueueController::class, 'queueRetry'])->name('admin.queue.retry');
        Route::post('/admin/queue/delete/{id}', [AdminQueueController::class, 'queueDelete'])->name('admin.queue.delete');
        Route::post('/admin/queue/retry-all', [AdminQueueController::class, 'queueRetryAll'])->name('admin.queue.retry-all');
        Route::post('/admin/queue/clear-failed', [AdminQueueController::class, 'queueClearFailed'])->name('admin.queue.clear-failed');
        Route::post('/admin/queue/flush-pending', [AdminQueueController::class, 'queueFlushPending'])->name('admin.queue.flush-pending');
        Route::post('/admin/queue/remeasure', [AdminQueueController::class, 'queueRemeasure'])->name('admin.queue.remeasure');

        // Admin log viewer routes
        Route::get('/admin/logs', [AdminLogController::class, 'logs'])->name('admin.logs');
        Route::post('/admin/logs/clear', [AdminLogController::class, 'logsClear'])->name('admin.logs.clear');
        Route::get('/admin/logs/download', [AdminLogController::class, 'logsDownload'])->name('admin.logs.download');

        // Admin newsletter routes
        Route::get('/admin/newsletters', [AdminNewsletterController::class, 'index'])->name('admin.newsletters.index');
        Route::get('/admin/newsletters/create', [AdminNewsletterController::class, 'create'])->name('admin.newsletters.create');
        Route::post('/admin/newsletters', [AdminNewsletterController::class, 'store'])->name('admin.newsletters.store');
        Route::post('/admin/newsletters/preview-draft', [AdminNewsletterController::class, 'previewDraft'])->name('admin.newsletters.preview_draft');
        Route::get('/admin/newsletters/audience', [AdminNewsletterSendController::class, 'audience'])->name('admin.newsletters.audience');
        Route::get('/admin/newsletters/{hash}/edit', [AdminNewsletterController::class, 'edit'])->name('admin.newsletters.edit');
        Route::put('/admin/newsletters/{hash}', [AdminNewsletterController::class, 'update'])->name('admin.newsletters.update');
        Route::delete('/admin/newsletters/{hash}', [AdminNewsletterController::class, 'delete'])->name('admin.newsletters.delete');
        Route::post('/admin/newsletters/{hash}/send', [AdminNewsletterSendController::class, 'send'])->name('admin.newsletters.send');
        Route::post('/admin/newsletters/{hash}/schedule', [AdminNewsletterSendController::class, 'schedule'])->name('admin.newsletters.schedule');
        Route::post('/admin/newsletters/{hash}/cancel', [AdminNewsletterSendController::class, 'cancel'])->name('admin.newsletters.cancel');
        Route::post('/admin/newsletters/{hash}/clone', [AdminNewsletterController::class, 'cloneNewsletter'])->name('admin.newsletters.clone');
        Route::post('/admin/newsletters/{hash}/preview', [AdminNewsletterController::class, 'preview'])->name('admin.newsletters.preview');
        Route::post('/admin/newsletters/{hash}/test-send', [AdminNewsletterSendController::class, 'testSend'])->name('admin.newsletters.test_send');
        Route::get('/admin/newsletters/{hash}/stats', [AdminNewsletterController::class, 'stats'])->name('admin.newsletters.stats');
        Route::get('/admin/newsletter-segments', [AdminNewsletterSegmentController::class, 'segments'])->name('admin.newsletters.segments');
        Route::post('/admin/newsletter-segments', [AdminNewsletterSegmentController::class, 'storeSegment'])->name('admin.newsletters.segment.store');
        Route::delete('/admin/newsletter-segments/{hash}', [AdminNewsletterSegmentController::class, 'deleteSegment'])->name('admin.newsletters.segment.delete');
        Route::put('/admin/newsletter-segments/{hash}', [AdminNewsletterSegmentController::class, 'updateSegment'])->name('admin.newsletters.segment.update');
        Route::get('/admin/newsletter-segments/{hash}/edit', [AdminNewsletterSegmentController::class, 'editSegment'])->name('admin.newsletters.segment.edit');
        Route::post('/admin/newsletter-segments/{hash}/users', [AdminNewsletterSegmentController::class, 'storeSegmentUser'])->name('admin.newsletters.segment.user.store');
        Route::delete('/admin/newsletter-segments/{hash}/users/{userHash}', [AdminNewsletterSegmentController::class, 'deleteSegmentUser'])->name('admin.newsletters.segment.user.delete');
        Route::get('/admin/users/search', [AdminNewsletterSegmentController::class, 'searchUsers'])->name('admin.users.search');
        Route::get('/admin/newsletter-templates', [AdminNewsletterTemplateController::class, 'templates'])->name('admin.newsletters.templates');
        Route::get('/admin/newsletter-templates/create', [AdminNewsletterTemplateController::class, 'createTemplate'])->name('admin.newsletters.template.create');
        Route::post('/admin/newsletter-templates', [AdminNewsletterTemplateController::class, 'storeTemplate'])->name('admin.newsletters.template.store');
        Route::get('/admin/newsletter-templates/{hash}/edit', [AdminNewsletterTemplateController::class, 'editTemplate'])->name('admin.newsletters.template.edit');
        Route::put('/admin/newsletter-templates/{hash}', [AdminNewsletterTemplateController::class, 'updateTemplate'])->name('admin.newsletters.template.update');
        Route::delete('/admin/newsletter-templates/{hash}', [AdminNewsletterTemplateController::class, 'deleteTemplate'])->name('admin.newsletters.template.delete');
        Route::post('/admin/newsletter-templates/{hash}/preview', [AdminNewsletterTemplateController::class, 'previewTemplate'])->name('admin.newsletters.template.preview');
        Route::post('/admin/newsletters/{hash}/save-as-template', [AdminNewsletterTemplateController::class, 'saveAsTemplate'])->name('admin.newsletters.save_as_template');
        Route::post('/admin/newsletters/upload-image', [AdminNewsletterController::class, 'uploadImage'])->name('admin.newsletters.upload_image');

        // Admin translation manager. Registered on every install: the sharing
        // endpoints runtime-404 on nexus and the suggestion-review endpoints
        // runtime-404 off nexus (registration-time gates would be untestable
        // because phpunit forces IS_NEXUS=true).
        Route::get('/admin/translations', [AdminTranslationController::class, 'index'])->name('admin.translations');
        Route::get('/admin/translations/data', [AdminTranslationController::class, 'data'])->name('admin.translations.data');
        Route::post('/admin/translations', [AdminTranslationController::class, 'save'])->name('admin.translations.save');
        Route::post('/admin/translations/revert', [AdminTranslationController::class, 'revert'])->name('admin.translations.revert');
        Route::get('/admin/translations/unshared', [AdminTranslationController::class, 'unshared'])->name('admin.translations.unshared');
        Route::post('/admin/translations/share', [AdminTranslationController::class, 'share'])->name('admin.translations.share');
        Route::post('/admin/translations/auto-share', [AdminTranslationController::class, 'autoShare'])->name('admin.translations.auto_share');
        Route::get('/admin/translations/suggestions', [AdminTranslationController::class, 'suggestions'])->name('admin.translations.suggestions');
        Route::get('/admin/translations/suggestions/data', [AdminTranslationController::class, 'suggestionsData'])->name('admin.translations.suggestions.data');
        Route::get('/admin/translations/suggestions/export', [AdminTranslationController::class, 'exportApproved'])->name('admin.translations.suggestions.export');
        Route::post('/admin/translations/suggestions/bulk', [AdminTranslationController::class, 'bulkSuggestions'])->name('admin.translations.suggestions.bulk');
        Route::post('/admin/translations/suggestions/{hash}/approve', [AdminTranslationController::class, 'approveSuggestion'])->name('admin.translations.suggestions.approve');
        Route::post('/admin/translations/suggestions/{hash}/reject', [AdminTranslationController::class, 'rejectSuggestion'])->name('admin.translations.suggestions.reject');

        // Admin support chat routes (hosted only)
        if (config('app.hosted')) {
            Route::get('/admin/support', [SupportChatController::class, 'adminIndex'])->name('admin.support');
            Route::get('/admin/support/conversations', [SupportChatController::class, 'adminConversations'])->name('admin.support.conversations');
            Route::get('/admin/support/{id}/messages', [SupportChatController::class, 'adminMessages'])->name('admin.support.messages');
            Route::post('/admin/support/{id}/reply', [SupportChatController::class, 'adminReply'])->name('admin.support.reply');
            Route::post('/admin/support/{id}/mark-read', [SupportChatController::class, 'adminMarkRead'])->name('admin.support.mark-read');
            Route::post('/admin/support/{id}/typing', [SupportChatController::class, 'adminTyping'])->name('admin.support.typing');
            Route::post('/admin/support/toggle-availability', [SupportChatController::class, 'adminToggleAvailability'])->name('admin.support.toggle-availability');
            Route::post('/admin/support/{id}/close', [SupportChatController::class, 'adminCloseConversation'])->name('admin.support.close');
        }

        // Admin blog routes. Nexus only: the blog is the marketing site's (see the blog host at the
        // top of this file).
        if (config('app.is_nexus')) {
            Route::get('/admin/blog', [BlogController::class, 'adminIndex'])->name('blog.admin.index');
            Route::get('/admin/blog/create', [BlogController::class, 'create'])->name('blog.create');
            Route::post('/admin/blog', [BlogController::class, 'store'])->name('blog.store');
            Route::get('/admin/blog/{blog_post}/edit', [BlogController::class, 'edit'])->name('blog.edit');
            Route::put('/admin/blog/{blog_post}', [BlogController::class, 'update'])->name('blog.update');
            Route::delete('/admin/blog/{blog_post}', [BlogController::class, 'destroy'])->name('blog.destroy');
            Route::post('/admin/blog/{blog_post}/noindex', [BlogController::class, 'toggleNoindex'])->name('blog.noindex');
            Route::post('/admin/blog/generate-content', [BlogController::class, 'generateContent'])->name('blog.generate-content');
            // The review of the posts already published. Its routes come before the ones that
            // take a post's id, so "review" is never read as one.
            Route::get('/admin/blog-review', [BlogController::class, 'review'])->name('blog.review');
            Route::post('/admin/blog-review', [BlogController::class, 'runReview'])->name('blog.review.run');
            Route::post('/admin/blog-review/claims', [BlogController::class, 'checkClaims'])->name('blog.review.claims');
            Route::post('/admin/blog/{blog_post}/merge', [BlogController::class, 'merge'])->name('blog.merge');
        }
    });
});

Route::get('/tmp/event-image/{filename?}', [AppController::class, 'tempEventImage'])->name('event.tmp_image');
Route::get('/map-image/{id}', [AppController::class, 'mapImage'])->name('map.image');
Route::get('/yt-thumb/{id}', [AppController::class, 'youtubeThumbnail'])->where('id', '[A-Za-z0-9_-]{11}')->middleware('throttle:300,1')->name('youtube.thumbnail');

// Marketing pages - only shown on the nexus (eventschedule.com)
if (config('app.is_nexus')) {
    if (config('app.is_testing')) {
        Route::get('/', [MarketingController::class, 'index'])->name('marketing.index');
        Route::get('/features', [MarketingController::class, 'features'])->name('marketing.features');
        Route::get('/pricing', [MarketingController::class, 'pricing'])->name('marketing.pricing');
        Route::get('/about', [MarketingController::class, 'about'])->name('marketing.about');
        Route::get('/examples', [MarketingController::class, 'demos'])->name('marketing.demos');
        Route::get('/search', [MarketingController::class, 'search'])->name('marketing.search');
        Route::get('/browse', [MarketingController::class, 'browse'])->name('marketing.browse');
        Route::post('/browse/event/{hash}/toggle-discovery', [MarketingController::class, 'toggleEventDiscovery'])->name('marketing.discovery.toggle')->middleware('auth');
        Route::post('/browse/schedule/{hash}/toggle-discovery', [MarketingController::class, 'toggleScheduleDiscovery'])->name('marketing.discovery.schedule')->middleware('auth');
        // A platform admin's pills for the homepage rail, asked by the page after it loads (the page is
        // the edge's anonymous copy). Named outside marketing.* so it is never marked public.
        Route::get('/browse/discovery-controls', [MarketingController::class, 'discoveryControls'])->name('discovery.controls')->middleware('throttle:60,1');
        Route::post('/browse/federated/{hash}/block', [MarketingController::class, 'toggleFederatedBlock'])->name('marketing.federation.block')->middleware('auth');
        // Beacon target for outbound clicks on a federated listing. The card link
        // itself stays a direct followable link to the origin, so this cannot be a
        // tracking redirect without destroying the backlink federation exists to give.
        //
        // NOT in CacheableMarketingResponse::STATELESS_ROUTES, and that is only safe while the
        // federated card renders on /browse alone. This is a POST inside the web group on the
        // marketing domain, so it starts a real session and sets laravel_session - the cookie
        // the Cloudflare rule bypasses on, which takes that visitor off the edge for the rest
        // of their session. marketing.browse is in EXCLUDED_ROUTES, so its visitors were never
        // being served from the edge anyway and nothing is lost today. The day a federated card
        // appears on any cacheable page - the homepage, a for-* page - this route has to join
        // STATELESS_ROUTES in the SAME commit, or that page's visitors are dropped off the edge
        // by their first click. It is the same failure the beacon below was moved there to fix.
        Route::post('/browse/federated/{hash}/click', [MarketingController::class, 'federatedClick'])->name('marketing.federation.click')->middleware('throttle:120,1,federation_click');
        // Page-view beacon for the onboarding funnel. Anonymous marketing HTML is edge-cached,
        // so a cached page never reaches TrackMarketingVisit; layouts/marketing.blade.php
        // sendBeacon()s the route name here instead. CSRF only is excluded - sendBeacon cannot
        // carry a token, and this moves a counter rather than changing state. See docs/CACHING.md.
        Route::post('/marketing/visit', [MarketingController::class, 'recordVisit'])
            ->name('marketing.visit')
            ->middleware('throttle:120,1,marketing_visit')
            ->withoutMiddleware(ValidateCsrfToken::class);
        // The homepage headline test's beacon (App\Utils\HeroExperiment): a `view` on a visitor's
        // first assignment, a `click` on their first sign-up link click. Same reasoning as above.
        Route::post('/marketing/hero', [MarketingController::class, 'recordHeroEvent'])
            ->name('marketing.hero_event')
            ->middleware('throttle:120,1,marketing_hero')
            ->withoutMiddleware(ValidateCsrfToken::class);
        Route::get('/faq', [MarketingController::class, 'faq'])->name('marketing.faq');
        Route::get('/why-create-account', [MarketingController::class, 'whyCreateAccount'])->name('marketing.why_create_account');
        Route::get('/features/ticketing', [MarketingController::class, 'ticketing'])->name('marketing.ticketing');
        Route::get('/features/gift-cards', [MarketingController::class, 'giftCards'])->name('marketing.gift_cards');
        Route::get('/features/allocated-seating', [MarketingController::class, 'allocatedSeating'])->name('marketing.allocated_seating');
        Route::get('/features/vendor-map', [MarketingController::class, 'vendorMap'])->name('marketing.vendor_map');
        Route::get('/features/participants', [MarketingController::class, 'participants'])->name('marketing.participants');
        Route::get('/features/passes', [MarketingController::class, 'passes'])->name('marketing.passes');
        Route::get('/features/check-in', [MarketingController::class, 'checkIn'])->name('marketing.check_in');
        Route::get('/features/promo-codes', [MarketingController::class, 'promoCodes'])->name('marketing.promo_codes');
        Route::get('/features/waitlist', [MarketingController::class, 'waitlist'])->name('marketing.waitlist');
        Route::get('/features/registration', [MarketingController::class, 'registration'])->name('marketing.registration');
        Route::get('/features/booking-requests', [MarketingController::class, 'bookingRequests'])->name('marketing.booking_requests');
        Route::get('/features/lineup', [MarketingController::class, 'lineup'])->name('marketing.lineup');
        Route::get('/features/installments', [MarketingController::class, 'installments'])->name('marketing.installments');
        Route::get('/features/ai', [MarketingController::class, 'ai'])->name('marketing.ai');
        Route::get('/features/calendar-sync', [MarketingController::class, 'calendarSync'])->name('marketing.calendar_sync');
        Route::get('/google-calendar', [MarketingController::class, 'googleCalendar'])->name('marketing.google_calendar');
        Route::get('/outlook-calendar', [MarketingController::class, 'outlookCalendar'])->name('marketing.outlook_calendar');
        Route::get('/caldav', [MarketingController::class, 'caldav'])->name('marketing.caldav');
        Route::get('/stripe', [MarketingController::class, 'stripe'])->name('marketing.stripe');
        Route::get('/paypal', [MarketingController::class, 'paypal'])->name('marketing.paypal');
        Route::get('/invoiceninja', [MarketingController::class, 'invoiceninja'])->name('marketing.invoiceninja');
        Route::get('/stackapella', [MarketingController::class, 'stackapella'])->name('marketing.stackapella');
        Route::get('/features/analytics', [MarketingController::class, 'analytics'])->name('marketing.analytics');
        Route::get('/features/integrations', [MarketingController::class, 'integrations'])->name('marketing.integrations');
        Route::get('/features/custom-fields', [MarketingController::class, 'customFields'])->name('marketing.custom_fields');
        Route::get('/features/custom-labels', [MarketingController::class, 'customLabels'])->name('marketing.custom_labels');
        Route::get('/features/team-scheduling', [MarketingController::class, 'teamScheduling'])->name('marketing.team_scheduling');
        Route::get('/features/sub-schedules', [MarketingController::class, 'subSchedules'])->name('marketing.sub_schedules');
        Route::get('/features/online-events', [MarketingController::class, 'onlineEvents'])->name('marketing.online_events');
        Route::get('/open-source', [MarketingController::class, 'openSource'])->name('marketing.open_source');
        Route::get('/features/newsletters', [MarketingController::class, 'newsletters'])->name('marketing.newsletters');
        Route::get('/features/recurring-events', [MarketingController::class, 'recurringEvents'])->name('marketing.recurring_events');
        Route::get('/features/embed-calendar', [MarketingController::class, 'embedCalendar'])->name('marketing.embed_calendar');
        Route::get('/features/embed-tickets', [MarketingController::class, 'embedTickets'])->name('marketing.embed_tickets');
        Route::get('/features/fan-videos', [MarketingController::class, 'fanVideos'])->name('marketing.fan_videos');
        Route::get('/features/polls', [MarketingController::class, 'polls'])->name('marketing.polls');
        Route::get('/features/boost', [MarketingController::class, 'boost'])->name('marketing.boost');
        Route::get('/features/private-events', [MarketingController::class, 'privateEvents'])->name('marketing.private_events');
        Route::get('/features/event-graphics', [MarketingController::class, 'eventGraphics'])->name('marketing.event_graphics');
        Route::get('/features/white-label', [MarketingController::class, 'whiteLabel'])->name('marketing.white_label');
        Route::get('/features/custom-css', [MarketingController::class, 'customCss'])->name('marketing.custom_css');
        Route::get('/features/custom-domain', [MarketingController::class, 'customDomain'])->name('marketing.custom_domain');
        Route::get('/features/feedback', [MarketingController::class, 'feedback'])->name('marketing.feedback');
        Route::get('/features/availability', [MarketingController::class, 'availability'])->name('marketing.availability');
        Route::get('/features/appointments', [MarketingController::class, 'appointments'])->name('marketing.appointments');
        Route::get('/features/carpool', [MarketingController::class, 'carpool'])->name('marketing.carpool');
        // Redirects from old feature URLs
        Route::get('/wp/analytics', fn () => redirect()->route('marketing.analytics', [], 301));
        Route::get('/wp/newsletters', fn () => redirect()->route('marketing.newsletters', [], 301));
        Route::get('/ticketing', fn () => redirect()->route('marketing.ticketing', [], 301));
        Route::get('/ai', fn () => redirect()->route('marketing.ai', [], 301));
        Route::get('/calendar-sync', fn () => redirect()->route('marketing.calendar_sync', [], 301));
        Route::get('/integrations', fn () => redirect()->route('marketing.integrations', [], 301));
        Route::get('/custom-fields', fn () => redirect()->route('marketing.custom_fields', [], 301));
        Route::get('/team-scheduling', fn () => redirect()->route('marketing.team_scheduling', [], 301));
        Route::get('/sub-schedules', fn () => redirect()->route('marketing.sub_schedules', [], 301));
        Route::get('/online-events', fn () => redirect()->route('marketing.online_events', [], 301));
        Route::get('/recurring-events', fn () => redirect()->route('marketing.recurring_events', [], 301));
        Route::get('/embed-calendar', fn () => redirect()->route('marketing.embed_calendar', [], 301));
        Route::get('/embed-tickets', fn () => redirect()->route('marketing.embed_tickets', [], 301));
        Route::get('/for-talent', [MarketingController::class, 'forTalent'])->name('marketing.for_talent');
        Route::get('/for-venues', [MarketingController::class, 'forVenues'])->name('marketing.for_venues');
        Route::get('/for-curators', [MarketingController::class, 'forCurators'])->name('marketing.for_curators');
        Route::get('/for-musicians', [MarketingController::class, 'forMusicians'])->name('marketing.for_musicians');
        Route::get('/for-djs', [MarketingController::class, 'forDJs'])->name('marketing.for_djs');
        Route::get('/for-comedians', [MarketingController::class, 'forComedians'])->name('marketing.for_comedians');
        Route::get('/for-circus-acrobatics', [MarketingController::class, 'forCircusAcrobatics'])->name('marketing.for_circus_acrobatics');
        Route::get('/for-magicians', [MarketingController::class, 'forMagicians'])->name('marketing.for_magicians');
        Route::get('/for-spoken-word', [MarketingController::class, 'forSpokenWord'])->name('marketing.for_spoken_word');
        Route::get('/for-bars', [MarketingController::class, 'forBars'])->name('marketing.for_bars');
        Route::get('/for-nightclubs', [MarketingController::class, 'forNightclubs'])->name('marketing.for_nightclubs');
        Route::get('/for-music-venues', [MarketingController::class, 'forMusicVenues'])->name('marketing.for_music_venues');
        Route::get('/for-theaters', [MarketingController::class, 'forTheaters'])->name('marketing.for_theaters');
        Route::get('/for-dance-groups', [MarketingController::class, 'forDanceGroups'])->name('marketing.for_dance_groups');
        Route::get('/for-theater-performers', [MarketingController::class, 'forTheaterPerformers'])->name('marketing.for_theater_performers');
        Route::get('/for-food-trucks-and-vendors', [MarketingController::class, 'forFoodTrucksAndVendors'])->name('marketing.for_food_trucks_and_vendors');
        Route::get('/for-comedy-clubs', [MarketingController::class, 'forComedyClubs'])->name('marketing.for_comedy_clubs');
        Route::get('/for-restaurants', [MarketingController::class, 'forRestaurants'])->name('marketing.for_restaurants');
        Route::get('/for-breweries-and-wineries', [MarketingController::class, 'forBreweriesAndWineries'])->name('marketing.for_breweries_and_wineries');
        Route::get('/for-art-galleries', [MarketingController::class, 'forArtGalleries'])->name('marketing.for_art_galleries');
        Route::get('/for-community-centers', [MarketingController::class, 'forCommunityCenters'])->name('marketing.for_community_centers');
        Route::get('/for-fitness-and-yoga', [MarketingController::class, 'forFitnessAndYoga'])->name('marketing.for_fitness_and_yoga');
        Route::get('/for-workshop-instructors', [MarketingController::class, 'forWorkshopInstructors'])->name('marketing.for_workshop_instructors');
        Route::get('/for-visual-artists', [MarketingController::class, 'forVisualArtists'])->name('marketing.for_visual_artists');
        Route::get('/for-farmers-markets', [MarketingController::class, 'forFarmersMarkets'])->name('marketing.for_farmers_markets');
        Route::get('/for-craft-fairs', [MarketingController::class, 'forCraftFairs'])->name('marketing.for_craft_fairs');
        Route::get('/for-flea-markets', [MarketingController::class, 'forFleaMarkets'])->name('marketing.for_flea_markets');
        Route::get('/for-conferences-and-expos', [MarketingController::class, 'forConferencesAndExpos'])->name('marketing.for_conferences_and_expos');
        Route::get('/for-hotels-and-resorts', [MarketingController::class, 'forHotelsAndResorts'])->name('marketing.for_hotels_and_resorts');
        Route::get('/for-libraries', [MarketingController::class, 'forLibraries'])->name('marketing.for_libraries');
        Route::get('/for-churches', [MarketingController::class, 'forChurches'])->name('marketing.for_churches');
        Route::get('/for-schools', [MarketingController::class, 'forSchools'])->name('marketing.for_schools');
        Route::get('/for-nonprofits', [MarketingController::class, 'forNonprofits'])->name('marketing.for_nonprofits');
        Route::get('/for-festivals', [MarketingController::class, 'forFestivals'])->name('marketing.for_festivals');
        Route::get('/for-sports-leagues', [MarketingController::class, 'forSportsLeagues'])->name('marketing.for_sports_leagues');
        Route::get('/for-museums', [MarketingController::class, 'forMuseums'])->name('marketing.for_museums');
        Route::get('/for-meetup-groups', [MarketingController::class, 'forMeetupGroups'])->name('marketing.for_meetup_groups');
        Route::get('/community-event-calendar', [MarketingController::class, 'communityEventCalendar'])->name('marketing.community_event_calendar');
        Route::get('/wordpress-event-calendar', [MarketingController::class, 'wordpressEventCalendar'])->name('marketing.wordpress_event_calendar');
        Route::get('/event-landing-page', [MarketingController::class, 'eventLandingPage'])->name('marketing.event_landing_page');
        Route::get('/for-webinars', [MarketingController::class, 'forWebinars'])->name('marketing.for_webinars');
        Route::get('/for-live-concerts', [MarketingController::class, 'forLiveConcerts'])->name('marketing.for_live_concerts');
        Route::get('/for-online-classes', [MarketingController::class, 'forOnlineClasses'])->name('marketing.for_online_classes');
        Route::get('/for-virtual-conferences', [MarketingController::class, 'forVirtualConferences'])->name('marketing.for_virtual_conferences');
        Route::get('/for-live-qa-sessions', [MarketingController::class, 'forLiveQaSessions'])->name('marketing.for_live_qa_sessions');
        Route::get('/for-watch-parties', [MarketingController::class, 'forWatchParties'])->name('marketing.for_watch_parties');
        Route::get('/for-ai-agents', [MarketingController::class, 'forAiAgents'])->name('marketing.for_ai_agents');
        Route::get('/use-cases', [MarketingController::class, 'useCases'])->name('marketing.use_cases');
        Route::get('/compare', [MarketingController::class, 'compare'])->name('marketing.compare');
        Route::get('/ticket-fee-calculator', [MarketingController::class, 'ticketFeeCalculator'])->name('marketing.ticket_fee_calculator');
        Route::get('/eventbrite-alternative', [MarketingController::class, 'compareEventbrite'])->name('marketing.compare_eventbrite');
        Route::get('/switch-from-eventbrite', [MarketingController::class, 'switchFromEventbrite'])->name('marketing.switch_from_eventbrite');
        Route::get('/luma-alternative', [MarketingController::class, 'compareLuma'])->name('marketing.compare_luma');
        Route::get('/ticket-tailor-alternative', [MarketingController::class, 'compareTicketTailor'])->name('marketing.compare_ticket_tailor');
        Route::get('/google-calendar-alternative', [MarketingController::class, 'compareGoogleCalendar'])->name('marketing.compare_google_calendar');
        Route::get('/meetup-alternative', [MarketingController::class, 'compareMeetup'])->name('marketing.compare_meetup');
        Route::get('/dice-alternative', [MarketingController::class, 'compareDice'])->name('marketing.compare_dice');
        Route::get('/brown-paper-tickets-alternative', [MarketingController::class, 'compareBrownPaperTickets'])->name('marketing.compare_brown_paper_tickets');
        Route::get('/splash-alternative', [MarketingController::class, 'compareSplash'])->name('marketing.compare_splash');
        Route::get('/sched-alternative', [MarketingController::class, 'compareSched'])->name('marketing.compare_sched');
        Route::get('/whova-alternative', [MarketingController::class, 'compareWhova'])->name('marketing.compare_whova');
        Route::get('/accelevents-alternative', [MarketingController::class, 'compareAccelevents'])->name('marketing.compare_accelevents');
        Route::get('/tito-alternative', [MarketingController::class, 'compareTito'])->name('marketing.compare_tito');
        Route::get('/addevent-alternative', [MarketingController::class, 'compareAddEvent'])->name('marketing.compare_addevent');
        Route::get('/pretix-alternative', [MarketingController::class, 'comparePretix'])->name('marketing.compare_pretix');
        Route::get('/humanitix-alternative', [MarketingController::class, 'compareHumanitix'])->name('marketing.compare_humanitix');
        Route::get('/eventzilla-alternative', [MarketingController::class, 'compareEventzilla'])->name('marketing.compare_eventzilla');
        Route::get('/timely-alternative', [MarketingController::class, 'compareTimely'])->name('marketing.compare_timely');
        Route::get('/the-events-calendar-alternative', [MarketingController::class, 'compareTheEventsCalendar'])->name('marketing.compare_the_events_calendar');
        Route::get('/bandsintown-alternative', [MarketingController::class, 'compareBandsintown'])->name('marketing.compare_bandsintown');
        Route::get('/posh-alternative', [MarketingController::class, 'comparePosh'])->name('marketing.compare_posh');
        Route::get('/partiful-alternative', [MarketingController::class, 'comparePartiful'])->name('marketing.compare_partiful');
        Route::get('/facebook-events-alternative', [MarketingController::class, 'compareFacebookEvents'])->name('marketing.compare_facebook_events');
        Route::get('/zeffy-alternative', [MarketingController::class, 'compareZeffy'])->name('marketing.compare_zeffy');
        Route::get('/tockify-alternative', [MarketingController::class, 'compareTockify'])->name('marketing.compare_tockify');
        Route::get('/hi-events-alternative', [MarketingController::class, 'compareHiEvents'])->name('marketing.compare_hi_events');
        Route::get('/mobilizon-alternative', [MarketingController::class, 'compareMobilizon'])->name('marketing.compare_mobilizon');
        Route::get('/ticketleap-alternative', [MarketingController::class, 'compareTicketLeap'])->name('marketing.compare_ticketleap');
        Route::get('/songkick-alternative', [MarketingController::class, 'compareSongkick'])->name('marketing.compare_songkick');
        Route::get('/allevents-alternative', [MarketingController::class, 'compareAllEvents'])->name('marketing.compare_allevents');
        Route::get('/universe-alternative', [MarketingController::class, 'compareUniverse'])->name('marketing.compare_universe');
        Route::get('/replace', [MarketingController::class, 'replace'])->name('marketing.replace');
        Route::get('/google-forms-replacement', [MarketingController::class, 'replaceGoogleForms'])->name('marketing.replace_google_forms');
        Route::get('/mailchimp-replacement', [MarketingController::class, 'replaceMailchimp'])->name('marketing.replace_mailchimp');
        Route::get('/canva-replacement', [MarketingController::class, 'replaceCanva'])->name('marketing.replace_canva');
        Route::get('/linktree-replacement', [MarketingController::class, 'replaceLinktree'])->name('marketing.replace_linktree');
        Route::get('/google-sheets-replacement', [MarketingController::class, 'replaceGoogleSheets'])->name('marketing.replace_google_sheets');
        Route::get('/calendly-replacement', [MarketingController::class, 'replaceCalendly'])->name('marketing.replace_calendly');
        Route::get('/surveymonkey-replacement', [MarketingController::class, 'replaceSurveymonkey'])->name('marketing.replace_surveymonkey');
        Route::get('/doodle-replacement', [MarketingController::class, 'replaceDoodle'])->name('marketing.replace_doodle');
        Route::get('/qr-code-generator-replacement', [MarketingController::class, 'replaceQrCodeGenerators'])->name('marketing.replace_qr_code_generators');
        Route::get('/squarespace-replacement', [MarketingController::class, 'replaceSquarespace'])->name('marketing.replace_squarespace');
        Route::get('/notion-replacement', [MarketingController::class, 'replaceNotion'])->name('marketing.replace_notion');
        Route::get('/trello-replacement', [MarketingController::class, 'replaceTrello'])->name('marketing.replace_trello');
        Route::get('/convertkit-replacement', fn () => redirect()->route('marketing.replace_mailchimp', [], 301));
        Route::get('/excel-replacement', fn () => redirect()->route('marketing.replace_google_sheets', [], 301));
        Route::get('/wix-replacement', fn () => redirect()->route('marketing.replace_squarespace', [], 301));
        Route::get('/asana-replacement', fn () => redirect()->route('marketing.replace_trello', [], 301));
        Route::get('/airtable-replacement', fn () => redirect()->route('marketing.replace_google_sheets', [], 301));
        Route::get('/wordpress-replacement', fn () => redirect()->route('marketing.compare_the_events_calendar', [], 301));
        Route::get('/google-forms-alternative', fn () => redirect()->route('marketing.replace_google_forms', [], 301));
        Route::get('/mailchimp-alternative', fn () => redirect()->route('marketing.replace_mailchimp', [], 301));
        Route::get('/canva-alternative', fn () => redirect()->route('marketing.replace_canva', [], 301));
        Route::get('/linktree-alternative', fn () => redirect()->route('marketing.replace_linktree', [], 301));
        Route::get('/google-sheets-alternative', fn () => redirect()->route('marketing.replace_google_sheets', [], 301));
        Route::get('/calendly-alternative', fn () => redirect()->route('marketing.replace_calendly', [], 301));
        Route::get('/surveymonkey-alternative', fn () => redirect()->route('marketing.replace_surveymonkey', [], 301));
        Route::get('/doodle-alternative', fn () => redirect()->route('marketing.replace_doodle', [], 301));
        Route::get('/qr-code-generator-alternative', fn () => redirect()->route('marketing.replace_qr_code_generators', [], 301));
        Route::get('/squarespace-alternative', fn () => redirect()->route('marketing.replace_squarespace', [], 301));
        Route::get('/notion-alternative', fn () => redirect()->route('marketing.replace_notion', [], 301));
        Route::get('/trello-alternative', fn () => redirect()->route('marketing.replace_trello', [], 301));
        Route::get('/contact', [MarketingController::class, 'contact'])->name('marketing.contact');
        // The legal documents go through LegalController because an operator can replace
        // any of them from /admin/legal; it falls back to the bundled marketing page.
        Route::get('/privacy', [LegalController::class, 'show'])->defaults('type', 'privacy')->name('marketing.privacy');
        Route::get('/accessibility', [MarketingController::class, 'accessibility'])->name('marketing.accessibility');
        Route::get('/terms-of-service', [LegalController::class, 'show'])->defaults('type', 'terms')->name('marketing.terms');
        Route::get('/cookie-policy', [LegalController::class, 'show'])->defaults('type', 'cookies')->name('marketing.cookie_policy');
        Route::get('/self-hosting-terms-of-service', [MarketingController::class, 'selfHostingTerms'])->name('marketing.self_hosting_terms');
        Route::get('/selfhost', [MarketingController::class, 'selfHost'])->name('marketing.selfhost');
        Route::get('/self-host-event-schedule', fn () => redirect()->route('marketing.selfhost', [], 301));
        Route::get('/self-host-event-schedule/', fn () => redirect()->route('marketing.selfhost', [], 301));
        Route::get('/saas', [MarketingController::class, 'saas'])->name('marketing.saas');
        Route::get('/docs', [MarketingController::class, 'docsIndex'])->name('marketing.docs');
        // Fetched lazily by the docs search on first focus. Kept under /docs/ so the
        // {subdomain} negative lookaheads already exclude it.
        Route::get('/docs/search-index.json', [MarketingController::class, 'docsSearchIndex'])->name('marketing.docs.search_index');
        // User Guide (at root level)
        Route::get('/docs/getting-started', [MarketingController::class, 'docsGettingStarted'])->name('marketing.docs.getting_started');
        Route::get('/docs/creating-schedules', [MarketingController::class, 'docsCreatingSchedules'])->name('marketing.docs.creating_schedules');
        Route::redirect('/docs/schedule-basics', '/docs/creating-schedules', 301)->name('marketing.docs.schedule_basics');
        Route::get('/docs/schedule-styling', [MarketingController::class, 'docsScheduleStyling'])->name('marketing.docs.schedule_styling');
        Route::get('/docs/managing-schedules', [MarketingController::class, 'docsManagingSchedules'])->name('marketing.docs.managing_schedules');
        Route::get('/docs/creating-events', [MarketingController::class, 'docsCreatingEvents'])->name('marketing.docs.creating_events');
        Route::get('/docs/sharing', [MarketingController::class, 'docsSharing'])->name('marketing.docs.sharing');
        Route::get('/docs/tickets', [MarketingController::class, 'docsTickets'])->name('marketing.docs.tickets');
        Route::get('/docs/subscriptions', [MarketingController::class, 'docsSubscriptions'])->name('marketing.docs.subscriptions');
        Route::get('/docs/gift-cards', [MarketingController::class, 'docsGiftCards'])->name('marketing.docs.gift_cards');
        Route::get('/docs/allocated-seating', [MarketingController::class, 'docsAllocatedSeating'])->name('marketing.docs.allocated_seating');
        Route::get('/docs/vendor-maps', [MarketingController::class, 'docsVendorMaps'])->name('marketing.docs.vendor_maps');
        Route::get('/docs/appointments', [MarketingController::class, 'docsAppointments'])->name('marketing.docs.appointments');
        Route::get('/docs/event-graphics', [MarketingController::class, 'docsEventGraphics'])->name('marketing.docs.event_graphics');
        Route::get('/docs/newsletters', [MarketingController::class, 'docsNewsletters'])->name('marketing.docs.newsletters');
        Route::get('/docs/analytics', [MarketingController::class, 'docsAnalytics'])->name('marketing.docs.analytics');
        Route::get('/docs/account-settings', [MarketingController::class, 'docsAccountSettings'])->name('marketing.docs.account_settings');
        Route::redirect('/docs/availability', '/docs/managing-schedules#availability', 301)->name('marketing.docs.availability');
        Route::get('/docs/boost', [MarketingController::class, 'docsBoost'])->name('marketing.docs.boost');
        Route::get('/docs/ai-import', [MarketingController::class, 'docsAiImport'])->name('marketing.docs.ai_import');
        Route::get('/docs/scan-agenda', [MarketingController::class, 'docsScanAgenda'])->name('marketing.docs.scan_agenda');
        Route::get('/docs/referral-program', [MarketingController::class, 'docsReferralProgram'])->name('marketing.docs.referral_program');
        Route::get('/docs/fan-content', fn () => redirect('/docs/creating-events#fan-content', 301))->name('marketing.docs.fan_content');
        Route::get('/docs/polls', fn () => redirect('/docs/creating-events#polls', 301))->name('marketing.docs.polls');
        // Selfhost section
        Route::get('/docs/selfhost', [MarketingController::class, 'docsSelfhostIndex'])->name('marketing.docs.selfhost');
        Route::get('/docs/selfhost/installation', [MarketingController::class, 'docsSelfhostInstallation'])->name('marketing.docs.selfhost.installation');
        Route::get('/docs/selfhost/docker', [MarketingController::class, 'docsSelfhostDocker'])->name('marketing.docs.selfhost.docker');
        Route::get('/docs/selfhost/stripe', [MarketingController::class, 'docsSelfhostStripe'])->name('marketing.docs.selfhost.stripe');
        Route::get('/docs/selfhost/google-calendar', [MarketingController::class, 'docsSelfhostGoogleCalendar'])->name('marketing.docs.selfhost.google_calendar');
        Route::get('/docs/selfhost/google-wallet', [MarketingController::class, 'docsSelfhostGoogleWallet'])->name('marketing.docs.selfhost.google_wallet');
        Route::get('/docs/selfhost/apple-wallet', [MarketingController::class, 'docsSelfhostAppleWallet'])->name('marketing.docs.selfhost.apple_wallet');
        Route::get('/docs/selfhost/microsoft-calendar', [MarketingController::class, 'docsSelfhostMicrosoftCalendar'])->name('marketing.docs.selfhost.microsoft_calendar');
        Route::get('/docs/selfhost/boost', [MarketingController::class, 'docsSelfhostBoost'])->name('marketing.docs.selfhost.boost');
        Route::get('/docs/selfhost/admin', [MarketingController::class, 'docsSelfhostAdmin'])->name('marketing.docs.selfhost.admin');
        Route::get('/docs/selfhost/email', [MarketingController::class, 'docsSelfhostEmail'])->name('marketing.docs.selfhost.email');
        Route::get('/docs/selfhost/ai', [MarketingController::class, 'docsSelfhostAi'])->name('marketing.docs.selfhost.ai');
        Route::get('/docs/selfhost/accessibility', [MarketingController::class, 'docsSelfhostAccessibility'])->name('marketing.docs.selfhost.accessibility');
        // SaaS section
        Route::get('/docs/saas', [MarketingController::class, 'docsSaasSetup'])->name('marketing.docs.saas.setup');
        Route::get('/docs/saas/custom-domains', [MarketingController::class, 'docsSaasCustomDomains'])->name('marketing.docs.saas.custom_domains');
        Route::get('/docs/saas/twilio', [MarketingController::class, 'docsSaasTwilio'])->name('marketing.docs.saas.twilio');
        Route::get('/docs/saas/facebook-login', [MarketingController::class, 'docsSaasFacebookLogin'])->name('marketing.docs.saas.facebook_login');
        Route::get('/docs/saas/federation', [MarketingController::class, 'docsSaasFederation'])->name('marketing.docs.saas.federation');
        Route::get('/docs/saas/monetization', [MarketingController::class, 'docsSaasMonetization'])->name('marketing.docs.saas.monetization');
        Route::get('/docs/selfhost/federation', [MarketingController::class, 'docsSelfhostFederation'])->name('marketing.docs.selfhost.federation');
        // Developer section
        Route::get('/docs/developer/api', [MarketingController::class, 'docsDeveloperApi'])->name('marketing.docs.developer.api');
        Route::get('/docs/developer/webhooks', [MarketingController::class, 'docsDeveloperWebhooks'])->name('marketing.docs.developer.webhooks');
        // Redirects from old URLs to new URLs
        Route::get('/docs/installation', fn () => redirect()->route('marketing.docs.selfhost.installation', [], 301));
        Route::get('/docs/saas/setup', fn () => redirect()->route('marketing.docs.saas.setup', [], 301));
        Route::get('/docs/selfhost/saas', fn () => redirect()->route('marketing.docs.saas.setup', [], 301));
        Route::get('/docs/stripe', fn () => redirect()->route('marketing.docs.selfhost.stripe', [], 301));
        Route::get('/docs/google-calendar', fn () => redirect()->route('marketing.docs.selfhost.google_calendar', [], 301));
        Route::get('/docs/api', fn () => redirect()->route('marketing.docs.developer.api', [], 301));
        Route::get('/docs/developer', fn () => redirect()->route('marketing.docs.developer.api', [], 301));
    } else {
        // Nexus mode: show marketing pages at root URLs on the base domain
        // (_base_domain() resolves to eventschedule.com on the real instance, and to the
        // operator's own domain on a white-label nexus install).
        Route::domain(_base_domain())->group(function () {
            Route::get('/', [MarketingController::class, 'index'])->name('marketing.index');
            Route::get('/features', [MarketingController::class, 'features'])->name('marketing.features');
            Route::get('/pricing', [MarketingController::class, 'pricing'])->name('marketing.pricing');
            Route::get('/about', [MarketingController::class, 'about'])->name('marketing.about');
            Route::get('/examples', [MarketingController::class, 'demos'])->name('marketing.demos');
            Route::get('/search', [MarketingController::class, 'search'])->name('marketing.search');
            Route::get('/browse', [MarketingController::class, 'browse'])->name('marketing.browse');
            Route::post('/browse/event/{hash}/toggle-discovery', [MarketingController::class, 'toggleEventDiscovery'])->name('marketing.discovery.toggle')->middleware('auth');
            Route::post('/browse/schedule/{hash}/toggle-discovery', [MarketingController::class, 'toggleScheduleDiscovery'])->name('marketing.discovery.schedule')->middleware('auth');
            // A platform admin's pills for the homepage rail, asked by the page after it loads (the page is
            // the edge's anonymous copy). Named outside marketing.* so it is never marked public.
            Route::get('/browse/discovery-controls', [MarketingController::class, 'discoveryControls'])->name('discovery.controls')->middleware('throttle:60,1');
            Route::post('/browse/federated/{hash}/block', [MarketingController::class, 'toggleFederatedBlock'])->name('marketing.federation.block')->middleware('auth');
            // Beacon target for outbound clicks on a federated listing. The card link
            // itself stays a direct followable link to the origin, so this cannot be a
            // tracking redirect without destroying the backlink federation exists to give.
            //
            // NOT in CacheableMarketingResponse::STATELESS_ROUTES, and that is only safe while the
            // federated card renders on /browse alone. This is a POST inside the web group on the
            // marketing domain, so it starts a real session and sets laravel_session - the cookie
            // the Cloudflare rule bypasses on, which takes that visitor off the edge for the rest
            // of their session. marketing.browse is in EXCLUDED_ROUTES, so its visitors were never
            // being served from the edge anyway and nothing is lost today. The day a federated card
            // appears on any cacheable page - the homepage, a for-* page - this route has to join
            // STATELESS_ROUTES in the SAME commit, or that page's visitors are dropped off the edge
            // by their first click. It is the same failure the beacon below was moved there to fix.
            Route::post('/browse/federated/{hash}/click', [MarketingController::class, 'federatedClick'])->name('marketing.federation.click')->middleware('throttle:120,1,federation_click');
            // Page-view beacon for the onboarding funnel. Anonymous marketing HTML is edge-cached,
            // so a cached page never reaches TrackMarketingVisit; layouts/marketing.blade.php
            // sendBeacon()s the route name here instead. CSRF only is excluded - sendBeacon cannot
            // carry a token, and this moves a counter rather than changing state. See docs/CACHING.md.
            Route::post('/marketing/visit', [MarketingController::class, 'recordVisit'])
                ->name('marketing.visit')
                ->middleware('throttle:120,1,marketing_visit')
                ->withoutMiddleware(ValidateCsrfToken::class);
            // The homepage headline test's beacon (App\Utils\HeroExperiment): a `view` on a visitor's
            // first assignment, a `click` on their first sign-up link click. Same reasoning as above.
            Route::post('/marketing/hero', [MarketingController::class, 'recordHeroEvent'])
                ->name('marketing.hero_event')
                ->middleware('throttle:120,1,marketing_hero')
                ->withoutMiddleware(ValidateCsrfToken::class);
            Route::get('/faq', [MarketingController::class, 'faq'])->name('marketing.faq');
            Route::get('/why-create-account', [MarketingController::class, 'whyCreateAccount'])->name('marketing.why_create_account');
            Route::get('/features/ticketing', [MarketingController::class, 'ticketing'])->name('marketing.ticketing');
            Route::get('/features/gift-cards', [MarketingController::class, 'giftCards'])->name('marketing.gift_cards');
            Route::get('/features/allocated-seating', [MarketingController::class, 'allocatedSeating'])->name('marketing.allocated_seating');
            Route::get('/features/vendor-map', [MarketingController::class, 'vendorMap'])->name('marketing.vendor_map');
            Route::get('/features/participants', [MarketingController::class, 'participants'])->name('marketing.participants');
            Route::get('/features/passes', [MarketingController::class, 'passes'])->name('marketing.passes');
            Route::get('/features/check-in', [MarketingController::class, 'checkIn'])->name('marketing.check_in');
            Route::get('/features/promo-codes', [MarketingController::class, 'promoCodes'])->name('marketing.promo_codes');
            Route::get('/features/waitlist', [MarketingController::class, 'waitlist'])->name('marketing.waitlist');
            Route::get('/features/registration', [MarketingController::class, 'registration'])->name('marketing.registration');
            Route::get('/features/booking-requests', [MarketingController::class, 'bookingRequests'])->name('marketing.booking_requests');
            Route::get('/features/lineup', [MarketingController::class, 'lineup'])->name('marketing.lineup');
            Route::get('/features/installments', [MarketingController::class, 'installments'])->name('marketing.installments');
            Route::get('/features/ai', [MarketingController::class, 'ai'])->name('marketing.ai');
            Route::get('/features/calendar-sync', [MarketingController::class, 'calendarSync'])->name('marketing.calendar_sync');
            Route::get('/google-calendar', [MarketingController::class, 'googleCalendar'])->name('marketing.google_calendar');
            Route::get('/outlook-calendar', [MarketingController::class, 'outlookCalendar'])->name('marketing.outlook_calendar');
            Route::get('/caldav', [MarketingController::class, 'caldav'])->name('marketing.caldav');
            Route::get('/stripe', [MarketingController::class, 'stripe'])->name('marketing.stripe');
            Route::get('/paypal', [MarketingController::class, 'paypal'])->name('marketing.paypal');
            Route::get('/invoiceninja', [MarketingController::class, 'invoiceninja'])->name('marketing.invoiceninja');
            Route::get('/stackapella', [MarketingController::class, 'stackapella'])->name('marketing.stackapella');
            Route::get('/features/analytics', [MarketingController::class, 'analytics'])->name('marketing.analytics');
            Route::get('/features/integrations', [MarketingController::class, 'integrations'])->name('marketing.integrations');
            Route::get('/features/custom-fields', [MarketingController::class, 'customFields'])->name('marketing.custom_fields');
            Route::get('/features/custom-labels', [MarketingController::class, 'customLabels'])->name('marketing.custom_labels');
            Route::get('/features/team-scheduling', [MarketingController::class, 'teamScheduling'])->name('marketing.team_scheduling');
            Route::get('/features/sub-schedules', [MarketingController::class, 'subSchedules'])->name('marketing.sub_schedules');
            Route::get('/features/online-events', [MarketingController::class, 'onlineEvents'])->name('marketing.online_events');
            Route::get('/open-source', [MarketingController::class, 'openSource'])->name('marketing.open_source');
            Route::get('/features/newsletters', [MarketingController::class, 'newsletters'])->name('marketing.newsletters');
            Route::get('/features/recurring-events', [MarketingController::class, 'recurringEvents'])->name('marketing.recurring_events');
            Route::get('/features/embed-calendar', [MarketingController::class, 'embedCalendar'])->name('marketing.embed_calendar');
            Route::get('/features/embed-tickets', [MarketingController::class, 'embedTickets'])->name('marketing.embed_tickets');
            Route::get('/features/fan-videos', [MarketingController::class, 'fanVideos'])->name('marketing.fan_videos');
            Route::get('/features/polls', [MarketingController::class, 'polls'])->name('marketing.polls');
            Route::get('/features/boost', [MarketingController::class, 'boost'])->name('marketing.boost');
            Route::get('/features/private-events', [MarketingController::class, 'privateEvents'])->name('marketing.private_events');
            Route::get('/features/event-graphics', [MarketingController::class, 'eventGraphics'])->name('marketing.event_graphics');
            Route::get('/features/white-label', [MarketingController::class, 'whiteLabel'])->name('marketing.white_label');
            Route::get('/features/custom-css', [MarketingController::class, 'customCss'])->name('marketing.custom_css');
            Route::get('/features/custom-domain', [MarketingController::class, 'customDomain'])->name('marketing.custom_domain');
            Route::get('/features/feedback', [MarketingController::class, 'feedback'])->name('marketing.feedback');
            Route::get('/features/availability', [MarketingController::class, 'availability'])->name('marketing.availability');
            Route::get('/features/appointments', [MarketingController::class, 'appointments'])->name('marketing.appointments');
            Route::get('/features/carpool', [MarketingController::class, 'carpool'])->name('marketing.carpool');
            // Redirects from old feature URLs
            Route::get('/ticketing', fn () => redirect()->route('marketing.ticketing', [], 301));
            Route::get('/ai', fn () => redirect()->route('marketing.ai', [], 301));
            Route::get('/calendar-sync', fn () => redirect()->route('marketing.calendar_sync', [], 301));
            Route::get('/analytics', fn () => redirect()->route('marketing.analytics', [], 301));
            Route::get('/integrations', fn () => redirect()->route('marketing.integrations', [], 301));
            Route::get('/custom-fields', fn () => redirect()->route('marketing.custom_fields', [], 301));
            Route::get('/team-scheduling', fn () => redirect()->route('marketing.team_scheduling', [], 301));
            Route::get('/sub-schedules', fn () => redirect()->route('marketing.sub_schedules', [], 301));
            Route::get('/online-events', fn () => redirect()->route('marketing.online_events', [], 301));
            Route::get('/newsletters', fn () => redirect()->route('marketing.newsletters', [], 301));
            Route::get('/recurring-events', fn () => redirect()->route('marketing.recurring_events', [], 301));
            Route::get('/embed-calendar', fn () => redirect()->route('marketing.embed_calendar', [], 301));
            Route::get('/embed-tickets', fn () => redirect()->route('marketing.embed_tickets', [], 301));
            Route::get('/wp/analytics', fn () => redirect()->route('marketing.analytics', [], 301));
            Route::get('/wp/newsletters', fn () => redirect()->route('marketing.newsletters', [], 301));
            Route::get('/for-talent', [MarketingController::class, 'forTalent'])->name('marketing.for_talent');
            Route::get('/for-venues', [MarketingController::class, 'forVenues'])->name('marketing.for_venues');
            Route::get('/for-curators', [MarketingController::class, 'forCurators'])->name('marketing.for_curators');
            Route::get('/for-musicians', [MarketingController::class, 'forMusicians'])->name('marketing.for_musicians');
            Route::get('/for-djs', [MarketingController::class, 'forDJs'])->name('marketing.for_djs');
            Route::get('/for-comedians', [MarketingController::class, 'forComedians'])->name('marketing.for_comedians');
            Route::get('/for-circus-acrobatics', [MarketingController::class, 'forCircusAcrobatics'])->name('marketing.for_circus_acrobatics');
            Route::get('/for-magicians', [MarketingController::class, 'forMagicians'])->name('marketing.for_magicians');
            Route::get('/for-spoken-word', [MarketingController::class, 'forSpokenWord'])->name('marketing.for_spoken_word');
            Route::get('/for-bars', [MarketingController::class, 'forBars'])->name('marketing.for_bars');
            Route::get('/for-nightclubs', [MarketingController::class, 'forNightclubs'])->name('marketing.for_nightclubs');
            Route::get('/for-music-venues', [MarketingController::class, 'forMusicVenues'])->name('marketing.for_music_venues');
            Route::get('/for-theaters', [MarketingController::class, 'forTheaters'])->name('marketing.for_theaters');
            Route::get('/for-dance-groups', [MarketingController::class, 'forDanceGroups'])->name('marketing.for_dance_groups');
            Route::get('/for-theater-performers', [MarketingController::class, 'forTheaterPerformers'])->name('marketing.for_theater_performers');
            Route::get('/for-food-trucks-and-vendors', [MarketingController::class, 'forFoodTrucksAndVendors'])->name('marketing.for_food_trucks_and_vendors');
            Route::get('/for-comedy-clubs', [MarketingController::class, 'forComedyClubs'])->name('marketing.for_comedy_clubs');
            Route::get('/for-restaurants', [MarketingController::class, 'forRestaurants'])->name('marketing.for_restaurants');
            Route::get('/for-breweries-and-wineries', [MarketingController::class, 'forBreweriesAndWineries'])->name('marketing.for_breweries_and_wineries');
            Route::get('/for-art-galleries', [MarketingController::class, 'forArtGalleries'])->name('marketing.for_art_galleries');
            Route::get('/for-community-centers', [MarketingController::class, 'forCommunityCenters'])->name('marketing.for_community_centers');
            Route::get('/for-fitness-and-yoga', [MarketingController::class, 'forFitnessAndYoga'])->name('marketing.for_fitness_and_yoga');
            Route::get('/for-workshop-instructors', [MarketingController::class, 'forWorkshopInstructors'])->name('marketing.for_workshop_instructors');
            Route::get('/for-visual-artists', [MarketingController::class, 'forVisualArtists'])->name('marketing.for_visual_artists');
            Route::get('/for-farmers-markets', [MarketingController::class, 'forFarmersMarkets'])->name('marketing.for_farmers_markets');
            Route::get('/for-craft-fairs', [MarketingController::class, 'forCraftFairs'])->name('marketing.for_craft_fairs');
            Route::get('/for-flea-markets', [MarketingController::class, 'forFleaMarkets'])->name('marketing.for_flea_markets');
            Route::get('/for-conferences-and-expos', [MarketingController::class, 'forConferencesAndExpos'])->name('marketing.for_conferences_and_expos');
            Route::get('/for-hotels-and-resorts', [MarketingController::class, 'forHotelsAndResorts'])->name('marketing.for_hotels_and_resorts');
            Route::get('/for-libraries', [MarketingController::class, 'forLibraries'])->name('marketing.for_libraries');
            Route::get('/for-churches', [MarketingController::class, 'forChurches'])->name('marketing.for_churches');
            Route::get('/for-schools', [MarketingController::class, 'forSchools'])->name('marketing.for_schools');
            Route::get('/for-nonprofits', [MarketingController::class, 'forNonprofits'])->name('marketing.for_nonprofits');
            Route::get('/for-festivals', [MarketingController::class, 'forFestivals'])->name('marketing.for_festivals');
            Route::get('/for-sports-leagues', [MarketingController::class, 'forSportsLeagues'])->name('marketing.for_sports_leagues');
            Route::get('/for-museums', [MarketingController::class, 'forMuseums'])->name('marketing.for_museums');
            Route::get('/for-meetup-groups', [MarketingController::class, 'forMeetupGroups'])->name('marketing.for_meetup_groups');
            Route::get('/community-event-calendar', [MarketingController::class, 'communityEventCalendar'])->name('marketing.community_event_calendar');
            Route::get('/wordpress-event-calendar', [MarketingController::class, 'wordpressEventCalendar'])->name('marketing.wordpress_event_calendar');
            Route::get('/event-landing-page', [MarketingController::class, 'eventLandingPage'])->name('marketing.event_landing_page');
            Route::get('/for-webinars', [MarketingController::class, 'forWebinars'])->name('marketing.for_webinars');
            Route::get('/for-live-concerts', [MarketingController::class, 'forLiveConcerts'])->name('marketing.for_live_concerts');
            Route::get('/for-online-classes', [MarketingController::class, 'forOnlineClasses'])->name('marketing.for_online_classes');
            Route::get('/for-virtual-conferences', [MarketingController::class, 'forVirtualConferences'])->name('marketing.for_virtual_conferences');
            Route::get('/for-live-qa-sessions', [MarketingController::class, 'forLiveQaSessions'])->name('marketing.for_live_qa_sessions');
            Route::get('/for-watch-parties', [MarketingController::class, 'forWatchParties'])->name('marketing.for_watch_parties');
            Route::get('/for-ai-agents', [MarketingController::class, 'forAiAgents'])->name('marketing.for_ai_agents');
            Route::get('/use-cases', [MarketingController::class, 'useCases'])->name('marketing.use_cases');
            Route::get('/compare', [MarketingController::class, 'compare'])->name('marketing.compare');
            Route::get('/ticket-fee-calculator', [MarketingController::class, 'ticketFeeCalculator'])->name('marketing.ticket_fee_calculator');
            Route::get('/eventbrite-alternative', [MarketingController::class, 'compareEventbrite'])->name('marketing.compare_eventbrite');
            Route::get('/switch-from-eventbrite', [MarketingController::class, 'switchFromEventbrite'])->name('marketing.switch_from_eventbrite');
            Route::get('/luma-alternative', [MarketingController::class, 'compareLuma'])->name('marketing.compare_luma');
            Route::get('/ticket-tailor-alternative', [MarketingController::class, 'compareTicketTailor'])->name('marketing.compare_ticket_tailor');
            Route::get('/google-calendar-alternative', [MarketingController::class, 'compareGoogleCalendar'])->name('marketing.compare_google_calendar');
            Route::get('/meetup-alternative', [MarketingController::class, 'compareMeetup'])->name('marketing.compare_meetup');
            Route::get('/dice-alternative', [MarketingController::class, 'compareDice'])->name('marketing.compare_dice');
            Route::get('/brown-paper-tickets-alternative', [MarketingController::class, 'compareBrownPaperTickets'])->name('marketing.compare_brown_paper_tickets');
            Route::get('/splash-alternative', [MarketingController::class, 'compareSplash'])->name('marketing.compare_splash');
            Route::get('/sched-alternative', [MarketingController::class, 'compareSched'])->name('marketing.compare_sched');
            Route::get('/whova-alternative', [MarketingController::class, 'compareWhova'])->name('marketing.compare_whova');
            Route::get('/accelevents-alternative', [MarketingController::class, 'compareAccelevents'])->name('marketing.compare_accelevents');
            Route::get('/tito-alternative', [MarketingController::class, 'compareTito'])->name('marketing.compare_tito');
            Route::get('/addevent-alternative', [MarketingController::class, 'compareAddEvent'])->name('marketing.compare_addevent');
            Route::get('/pretix-alternative', [MarketingController::class, 'comparePretix'])->name('marketing.compare_pretix');
            Route::get('/humanitix-alternative', [MarketingController::class, 'compareHumanitix'])->name('marketing.compare_humanitix');
            Route::get('/eventzilla-alternative', [MarketingController::class, 'compareEventzilla'])->name('marketing.compare_eventzilla');
            Route::get('/timely-alternative', [MarketingController::class, 'compareTimely'])->name('marketing.compare_timely');
            Route::get('/the-events-calendar-alternative', [MarketingController::class, 'compareTheEventsCalendar'])->name('marketing.compare_the_events_calendar');
            Route::get('/bandsintown-alternative', [MarketingController::class, 'compareBandsintown'])->name('marketing.compare_bandsintown');
            Route::get('/posh-alternative', [MarketingController::class, 'comparePosh'])->name('marketing.compare_posh');
            Route::get('/partiful-alternative', [MarketingController::class, 'comparePartiful'])->name('marketing.compare_partiful');
            Route::get('/facebook-events-alternative', [MarketingController::class, 'compareFacebookEvents'])->name('marketing.compare_facebook_events');
            Route::get('/zeffy-alternative', [MarketingController::class, 'compareZeffy'])->name('marketing.compare_zeffy');
            Route::get('/tockify-alternative', [MarketingController::class, 'compareTockify'])->name('marketing.compare_tockify');
            Route::get('/hi-events-alternative', [MarketingController::class, 'compareHiEvents'])->name('marketing.compare_hi_events');
            Route::get('/mobilizon-alternative', [MarketingController::class, 'compareMobilizon'])->name('marketing.compare_mobilizon');
            Route::get('/ticketleap-alternative', [MarketingController::class, 'compareTicketLeap'])->name('marketing.compare_ticketleap');
            Route::get('/songkick-alternative', [MarketingController::class, 'compareSongkick'])->name('marketing.compare_songkick');
            Route::get('/allevents-alternative', [MarketingController::class, 'compareAllEvents'])->name('marketing.compare_allevents');
            Route::get('/universe-alternative', [MarketingController::class, 'compareUniverse'])->name('marketing.compare_universe');
            Route::get('/replace', [MarketingController::class, 'replace'])->name('marketing.replace');
            Route::get('/google-forms-replacement', [MarketingController::class, 'replaceGoogleForms'])->name('marketing.replace_google_forms');
            Route::get('/mailchimp-replacement', [MarketingController::class, 'replaceMailchimp'])->name('marketing.replace_mailchimp');
            Route::get('/canva-replacement', [MarketingController::class, 'replaceCanva'])->name('marketing.replace_canva');
            Route::get('/linktree-replacement', [MarketingController::class, 'replaceLinktree'])->name('marketing.replace_linktree');
            Route::get('/google-sheets-replacement', [MarketingController::class, 'replaceGoogleSheets'])->name('marketing.replace_google_sheets');
            Route::get('/calendly-replacement', [MarketingController::class, 'replaceCalendly'])->name('marketing.replace_calendly');
            Route::get('/surveymonkey-replacement', [MarketingController::class, 'replaceSurveymonkey'])->name('marketing.replace_surveymonkey');
            Route::get('/doodle-replacement', [MarketingController::class, 'replaceDoodle'])->name('marketing.replace_doodle');
            Route::get('/qr-code-generator-replacement', [MarketingController::class, 'replaceQrCodeGenerators'])->name('marketing.replace_qr_code_generators');
            Route::get('/squarespace-replacement', [MarketingController::class, 'replaceSquarespace'])->name('marketing.replace_squarespace');
            Route::get('/notion-replacement', [MarketingController::class, 'replaceNotion'])->name('marketing.replace_notion');
            Route::get('/trello-replacement', [MarketingController::class, 'replaceTrello'])->name('marketing.replace_trello');
            Route::get('/convertkit-replacement', fn () => redirect()->route('marketing.replace_mailchimp', [], 301));
            Route::get('/excel-replacement', fn () => redirect()->route('marketing.replace_google_sheets', [], 301));
            Route::get('/wix-replacement', fn () => redirect()->route('marketing.replace_squarespace', [], 301));
            Route::get('/asana-replacement', fn () => redirect()->route('marketing.replace_trello', [], 301));
            Route::get('/airtable-replacement', fn () => redirect()->route('marketing.replace_google_sheets', [], 301));
            Route::get('/wordpress-replacement', fn () => redirect()->route('marketing.compare_the_events_calendar', [], 301));
            Route::get('/google-forms-alternative', fn () => redirect()->route('marketing.replace_google_forms', [], 301));
            Route::get('/mailchimp-alternative', fn () => redirect()->route('marketing.replace_mailchimp', [], 301));
            Route::get('/canva-alternative', fn () => redirect()->route('marketing.replace_canva', [], 301));
            Route::get('/linktree-alternative', fn () => redirect()->route('marketing.replace_linktree', [], 301));
            Route::get('/google-sheets-alternative', fn () => redirect()->route('marketing.replace_google_sheets', [], 301));
            Route::get('/calendly-alternative', fn () => redirect()->route('marketing.replace_calendly', [], 301));
            Route::get('/surveymonkey-alternative', fn () => redirect()->route('marketing.replace_surveymonkey', [], 301));
            Route::get('/doodle-alternative', fn () => redirect()->route('marketing.replace_doodle', [], 301));
            Route::get('/qr-code-generator-alternative', fn () => redirect()->route('marketing.replace_qr_code_generators', [], 301));
            Route::get('/squarespace-alternative', fn () => redirect()->route('marketing.replace_squarespace', [], 301));
            Route::get('/notion-alternative', fn () => redirect()->route('marketing.replace_notion', [], 301));
            Route::get('/trello-alternative', fn () => redirect()->route('marketing.replace_trello', [], 301));
            Route::get('/contact', [MarketingController::class, 'contact'])->name('marketing.contact');
            // The legal documents go through LegalController because an operator can replace
            // any of them from /admin/legal; it falls back to the bundled marketing page.
            Route::get('/privacy', [LegalController::class, 'show'])->defaults('type', 'privacy')->name('marketing.privacy');
            Route::get('/accessibility', [MarketingController::class, 'accessibility'])->name('marketing.accessibility');
            Route::get('/terms-of-service', [LegalController::class, 'show'])->defaults('type', 'terms')->name('marketing.terms');
            Route::get('/cookie-policy', [LegalController::class, 'show'])->defaults('type', 'cookies')->name('marketing.cookie_policy');
            Route::get('/self-hosting-terms-of-service', [MarketingController::class, 'selfHostingTerms'])->name('marketing.self_hosting_terms');
            Route::get('/selfhost', [MarketingController::class, 'selfHost'])->name('marketing.selfhost');
            Route::get('/self-host-event-schedule', fn () => redirect()->route('marketing.selfhost', [], 301));
            Route::get('/self-host-event-schedule/', fn () => redirect()->route('marketing.selfhost', [], 301));
            Route::get('/saas', [MarketingController::class, 'saas'])->name('marketing.saas');
            Route::get('/docs', [MarketingController::class, 'docsIndex'])->name('marketing.docs');
            // Fetched lazily by the docs search on first focus. Kept under /docs/ so the
            // {subdomain} negative lookaheads already exclude it.
            Route::get('/docs/search-index.json', [MarketingController::class, 'docsSearchIndex'])->name('marketing.docs.search_index');
            // User Guide (at root level)
            Route::get('/docs/getting-started', [MarketingController::class, 'docsGettingStarted'])->name('marketing.docs.getting_started');
            Route::get('/docs/creating-schedules', [MarketingController::class, 'docsCreatingSchedules'])->name('marketing.docs.creating_schedules');
            Route::redirect('/docs/schedule-basics', '/docs/creating-schedules', 301)->name('marketing.docs.schedule_basics');
            Route::get('/docs/schedule-styling', [MarketingController::class, 'docsScheduleStyling'])->name('marketing.docs.schedule_styling');
            Route::get('/docs/managing-schedules', [MarketingController::class, 'docsManagingSchedules'])->name('marketing.docs.managing_schedules');
            Route::get('/docs/creating-events', [MarketingController::class, 'docsCreatingEvents'])->name('marketing.docs.creating_events');
            Route::get('/docs/sharing', [MarketingController::class, 'docsSharing'])->name('marketing.docs.sharing');
            Route::get('/docs/tickets', [MarketingController::class, 'docsTickets'])->name('marketing.docs.tickets');
            Route::get('/docs/subscriptions', [MarketingController::class, 'docsSubscriptions'])->name('marketing.docs.subscriptions');
            Route::get('/docs/gift-cards', [MarketingController::class, 'docsGiftCards'])->name('marketing.docs.gift_cards');
            Route::get('/docs/allocated-seating', [MarketingController::class, 'docsAllocatedSeating'])->name('marketing.docs.allocated_seating');
            Route::get('/docs/vendor-maps', [MarketingController::class, 'docsVendorMaps'])->name('marketing.docs.vendor_maps');
            Route::get('/docs/appointments', [MarketingController::class, 'docsAppointments'])->name('marketing.docs.appointments');
            Route::get('/docs/event-graphics', [MarketingController::class, 'docsEventGraphics'])->name('marketing.docs.event_graphics');
            Route::get('/docs/newsletters', [MarketingController::class, 'docsNewsletters'])->name('marketing.docs.newsletters');
            Route::get('/docs/analytics', [MarketingController::class, 'docsAnalytics'])->name('marketing.docs.analytics');
            Route::get('/docs/account-settings', [MarketingController::class, 'docsAccountSettings'])->name('marketing.docs.account_settings');
            Route::redirect('/docs/availability', '/docs/managing-schedules#availability', 301)->name('marketing.docs.availability');
            Route::get('/docs/boost', [MarketingController::class, 'docsBoost'])->name('marketing.docs.boost');
            Route::get('/docs/ai-import', [MarketingController::class, 'docsAiImport'])->name('marketing.docs.ai_import');
            Route::get('/docs/scan-agenda', [MarketingController::class, 'docsScanAgenda'])->name('marketing.docs.scan_agenda');
            Route::get('/docs/referral-program', [MarketingController::class, 'docsReferralProgram'])->name('marketing.docs.referral_program');
            Route::get('/docs/fan-content', fn () => redirect('/docs/creating-events#fan-content', 301))->name('marketing.docs.fan_content');
            Route::get('/docs/polls', fn () => redirect('/docs/creating-events#polls', 301))->name('marketing.docs.polls');
            // Selfhost section
            Route::get('/docs/selfhost', [MarketingController::class, 'docsSelfhostIndex'])->name('marketing.docs.selfhost');
            Route::get('/docs/selfhost/installation', [MarketingController::class, 'docsSelfhostInstallation'])->name('marketing.docs.selfhost.installation');
            Route::get('/docs/selfhost/docker', [MarketingController::class, 'docsSelfhostDocker'])->name('marketing.docs.selfhost.docker');
            Route::get('/docs/selfhost/stripe', [MarketingController::class, 'docsSelfhostStripe'])->name('marketing.docs.selfhost.stripe');
            Route::get('/docs/selfhost/google-calendar', [MarketingController::class, 'docsSelfhostGoogleCalendar'])->name('marketing.docs.selfhost.google_calendar');
            Route::get('/docs/selfhost/google-wallet', [MarketingController::class, 'docsSelfhostGoogleWallet'])->name('marketing.docs.selfhost.google_wallet');
            Route::get('/docs/selfhost/apple-wallet', [MarketingController::class, 'docsSelfhostAppleWallet'])->name('marketing.docs.selfhost.apple_wallet');
            Route::get('/docs/selfhost/microsoft-calendar', [MarketingController::class, 'docsSelfhostMicrosoftCalendar'])->name('marketing.docs.selfhost.microsoft_calendar');
            Route::get('/docs/selfhost/boost', [MarketingController::class, 'docsSelfhostBoost'])->name('marketing.docs.selfhost.boost');
            Route::get('/docs/selfhost/admin', [MarketingController::class, 'docsSelfhostAdmin'])->name('marketing.docs.selfhost.admin');
            Route::get('/docs/selfhost/email', [MarketingController::class, 'docsSelfhostEmail'])->name('marketing.docs.selfhost.email');
            Route::get('/docs/selfhost/ai', [MarketingController::class, 'docsSelfhostAi'])->name('marketing.docs.selfhost.ai');
            Route::get('/docs/selfhost/accessibility', [MarketingController::class, 'docsSelfhostAccessibility'])->name('marketing.docs.selfhost.accessibility');
            // SaaS section
            Route::get('/docs/saas', [MarketingController::class, 'docsSaasSetup'])->name('marketing.docs.saas.setup');
            Route::get('/docs/saas/custom-domains', [MarketingController::class, 'docsSaasCustomDomains'])->name('marketing.docs.saas.custom_domains');
            Route::get('/docs/saas/twilio', [MarketingController::class, 'docsSaasTwilio'])->name('marketing.docs.saas.twilio');
            Route::get('/docs/saas/facebook-login', [MarketingController::class, 'docsSaasFacebookLogin'])->name('marketing.docs.saas.facebook_login');
            Route::get('/docs/saas/federation', [MarketingController::class, 'docsSaasFederation'])->name('marketing.docs.saas.federation');
            Route::get('/docs/saas/monetization', [MarketingController::class, 'docsSaasMonetization'])->name('marketing.docs.saas.monetization');
            Route::get('/docs/selfhost/federation', [MarketingController::class, 'docsSelfhostFederation'])->name('marketing.docs.selfhost.federation');
            // Developer section
            Route::get('/docs/developer/api', [MarketingController::class, 'docsDeveloperApi'])->name('marketing.docs.developer.api');
            Route::get('/docs/developer/webhooks', [MarketingController::class, 'docsDeveloperWebhooks'])->name('marketing.docs.developer.webhooks');
            // Redirects from old URLs to new URLs
            Route::get('/docs/installation', fn () => redirect()->route('marketing.docs.selfhost.installation', [], 301));
            Route::get('/docs/saas/setup', fn () => redirect()->route('marketing.docs.saas.setup', [], 301));
            Route::get('/docs/selfhost/saas', fn () => redirect()->route('marketing.docs.saas.setup', [], 301));
            Route::get('/docs/stripe', fn () => redirect()->route('marketing.docs.selfhost.stripe', [], 301));
            Route::get('/docs/google-calendar', fn () => redirect()->route('marketing.docs.selfhost.google_calendar', [], 301));
            Route::get('/docs/api', fn () => redirect()->route('marketing.docs.developer.api', [], 301));
            Route::get('/docs/developer', fn () => redirect()->route('marketing.docs.developer.api', [], 301));
        });

        // Redirect www marketing pages to the non-www base domain
        Route::domain('www.'._base_domain())->group(function () {
            Route::get('/', fn () => redirect('https://'._base_domain().'/', 301));
            Route::get('/features', fn () => redirect('https://'._base_domain().'/features', 301));
            Route::get('/pricing', fn () => redirect('https://'._base_domain().'/pricing', 301));
            Route::get('/about', fn () => redirect('https://'._base_domain().'/about', 301));
            Route::get('/demos', fn () => redirect('https://'._base_domain().'/examples', 301));
            Route::get('/examples', fn () => redirect('https://'._base_domain().'/examples', 301));
            Route::get('/search', fn () => redirect('https://'._base_domain().'/search', 301));
            Route::get('/browse', fn () => redirect('https://'._base_domain().'/browse', 301));
            Route::get('/faq', fn () => redirect('https://'._base_domain().'/faq', 301));
            Route::get('/ticketing', fn () => redirect('https://'._base_domain().'/features/ticketing', 301));
            Route::get('/ai', fn () => redirect('https://'._base_domain().'/features/ai', 301));
            Route::get('/calendar-sync', fn () => redirect('https://'._base_domain().'/features/calendar-sync', 301));
            Route::get('/google-calendar', fn () => redirect('https://'._base_domain().'/google-calendar', 301));
            Route::get('/outlook-calendar', fn () => redirect('https://'._base_domain().'/outlook-calendar', 301));
            Route::get('/caldav', fn () => redirect('https://'._base_domain().'/caldav', 301));
            Route::get('/stripe', fn () => redirect('https://'._base_domain().'/stripe', 301));
            Route::get('/invoiceninja', fn () => redirect('https://'._base_domain().'/invoiceninja', 301));
            Route::get('/stackapella', fn () => redirect('https://'._base_domain().'/stackapella', 301));
            Route::get('/analytics', fn () => redirect('https://'._base_domain().'/features/analytics', 301));
            Route::get('/integrations', fn () => redirect('https://'._base_domain().'/features/integrations', 301));
            Route::get('/custom-fields', fn () => redirect('https://'._base_domain().'/features/custom-fields', 301));
            Route::get('/team-scheduling', fn () => redirect('https://'._base_domain().'/features/team-scheduling', 301));
            Route::get('/sub-schedules', fn () => redirect('https://'._base_domain().'/features/sub-schedules', 301));
            Route::get('/online-events', fn () => redirect('https://'._base_domain().'/features/online-events', 301));
            Route::get('/open-source', fn () => redirect('https://'._base_domain().'/open-source', 301));
            Route::get('/newsletters', fn () => redirect('https://'._base_domain().'/features/newsletters', 301));
            Route::get('/recurring-events', fn () => redirect('https://'._base_domain().'/features/recurring-events', 301));
            Route::get('/embed-calendar', fn () => redirect('https://'._base_domain().'/features/embed-calendar', 301));
            Route::get('/embed-tickets', fn () => redirect('https://'._base_domain().'/features/embed-tickets', 301));
            Route::get('/features/ticketing', fn () => redirect('https://'._base_domain().'/features/ticketing', 301));
            Route::get('/features/ai', fn () => redirect('https://'._base_domain().'/features/ai', 301));
            Route::get('/features/calendar-sync', fn () => redirect('https://'._base_domain().'/features/calendar-sync', 301));
            Route::get('/features/analytics', fn () => redirect('https://'._base_domain().'/features/analytics', 301));
            Route::get('/features/integrations', fn () => redirect('https://'._base_domain().'/features/integrations', 301));
            Route::get('/features/custom-fields', fn () => redirect('https://'._base_domain().'/features/custom-fields', 301));
            Route::get('/features/custom-labels', fn () => redirect('https://'._base_domain().'/features/custom-labels', 301));
            Route::get('/features/team-scheduling', fn () => redirect('https://'._base_domain().'/features/team-scheduling', 301));
            Route::get('/features/sub-schedules', fn () => redirect('https://'._base_domain().'/features/sub-schedules', 301));
            Route::get('/features/online-events', fn () => redirect('https://'._base_domain().'/features/online-events', 301));
            Route::get('/features/newsletters', fn () => redirect('https://'._base_domain().'/features/newsletters', 301));
            Route::get('/features/recurring-events', fn () => redirect('https://'._base_domain().'/features/recurring-events', 301));
            Route::get('/features/embed-calendar', fn () => redirect('https://'._base_domain().'/features/embed-calendar', 301));
            Route::get('/features/embed-tickets', fn () => redirect('https://'._base_domain().'/features/embed-tickets', 301));
            Route::get('/features/fan-videos', fn () => redirect('https://'._base_domain().'/features/fan-videos', 301));
            Route::get('/features/polls', fn () => redirect('https://'._base_domain().'/features/polls', 301));
            Route::get('/features/boost', fn () => redirect('https://'._base_domain().'/features/boost', 301));
            Route::get('/features/private-events', fn () => redirect('https://'._base_domain().'/features/private-events', 301));
            Route::get('/features/event-graphics', fn () => redirect('https://'._base_domain().'/features/event-graphics', 301));
            Route::get('/features/white-label', fn () => redirect('https://'._base_domain().'/features/white-label', 301));
            Route::get('/features/custom-css', fn () => redirect('https://'._base_domain().'/features/custom-css', 301));
            Route::get('/features/custom-domain', fn () => redirect('https://'._base_domain().'/features/custom-domain', 301));
            Route::get('/for-talent', fn () => redirect('https://'._base_domain().'/for-talent', 301));
            Route::get('/for-venues', fn () => redirect('https://'._base_domain().'/for-venues', 301));
            Route::get('/for-curators', fn () => redirect('https://'._base_domain().'/for-curators', 301));
            Route::get('/for-musicians', fn () => redirect('https://'._base_domain().'/for-musicians', 301));
            Route::get('/for-djs', fn () => redirect('https://'._base_domain().'/for-djs', 301));
            Route::get('/for-comedians', fn () => redirect('https://'._base_domain().'/for-comedians', 301));
            Route::get('/for-circus-acrobatics', fn () => redirect('https://'._base_domain().'/for-circus-acrobatics', 301));
            Route::get('/for-magicians', fn () => redirect('https://'._base_domain().'/for-magicians', 301));
            Route::get('/for-spoken-word', fn () => redirect('https://'._base_domain().'/for-spoken-word', 301));
            Route::get('/for-bars', fn () => redirect('https://'._base_domain().'/for-bars', 301));
            Route::get('/for-nightclubs', fn () => redirect('https://'._base_domain().'/for-nightclubs', 301));
            Route::get('/for-music-venues', fn () => redirect('https://'._base_domain().'/for-music-venues', 301));
            Route::get('/for-theaters', fn () => redirect('https://'._base_domain().'/for-theaters', 301));
            Route::get('/for-dance-groups', fn () => redirect('https://'._base_domain().'/for-dance-groups', 301));
            Route::get('/for-theater-performers', fn () => redirect('https://'._base_domain().'/for-theater-performers', 301));
            Route::get('/for-food-trucks-and-vendors', fn () => redirect('https://'._base_domain().'/for-food-trucks-and-vendors', 301));
            Route::get('/for-comedy-clubs', fn () => redirect('https://'._base_domain().'/for-comedy-clubs', 301));
            Route::get('/for-restaurants', fn () => redirect('https://'._base_domain().'/for-restaurants', 301));
            Route::get('/for-breweries-and-wineries', fn () => redirect('https://'._base_domain().'/for-breweries-and-wineries', 301));
            Route::get('/for-art-galleries', fn () => redirect('https://'._base_domain().'/for-art-galleries', 301));
            Route::get('/for-community-centers', fn () => redirect('https://'._base_domain().'/for-community-centers', 301));
            Route::get('/for-fitness-and-yoga', fn () => redirect('https://'._base_domain().'/for-fitness-and-yoga', 301));
            Route::get('/for-workshop-instructors', fn () => redirect('https://'._base_domain().'/for-workshop-instructors', 301));
            Route::get('/for-visual-artists', fn () => redirect('https://'._base_domain().'/for-visual-artists', 301));
            Route::get('/for-farmers-markets', fn () => redirect('https://'._base_domain().'/for-farmers-markets', 301));
            Route::get('/for-craft-fairs', fn () => redirect('https://'._base_domain().'/for-craft-fairs', 301));
            Route::get('/for-flea-markets', fn () => redirect('https://'._base_domain().'/for-flea-markets', 301));
            Route::get('/for-conferences-and-expos', fn () => redirect('https://'._base_domain().'/for-conferences-and-expos', 301));
            Route::get('/for-hotels-and-resorts', fn () => redirect('https://'._base_domain().'/for-hotels-and-resorts', 301));
            Route::get('/for-libraries', fn () => redirect('https://'._base_domain().'/for-libraries', 301));
            Route::get('/for-churches', fn () => redirect('https://'._base_domain().'/for-churches', 301));
            Route::get('/for-schools', fn () => redirect('https://'._base_domain().'/for-schools', 301));
            Route::get('/for-nonprofits', fn () => redirect('https://'._base_domain().'/for-nonprofits', 301));
            Route::get('/for-festivals', fn () => redirect('https://'._base_domain().'/for-festivals', 301));
            Route::get('/for-sports-leagues', fn () => redirect('https://'._base_domain().'/for-sports-leagues', 301));
            Route::get('/for-museums', fn () => redirect('https://'._base_domain().'/for-museums', 301));
            Route::get('/for-meetup-groups', fn () => redirect('https://'._base_domain().'/for-meetup-groups', 301));
            Route::get('/features/registration', fn () => redirect('https://'._base_domain().'/features/registration', 301));
            Route::get('/features/booking-requests', fn () => redirect('https://'._base_domain().'/features/booking-requests', 301));
            Route::get('/features/lineup', fn () => redirect('https://'._base_domain().'/features/lineup', 301));
            Route::get('/community-event-calendar', fn () => redirect('https://'._base_domain().'/community-event-calendar', 301));
            Route::get('/wordpress-event-calendar', fn () => redirect('https://'._base_domain().'/wordpress-event-calendar', 301));
            Route::get('/event-landing-page', fn () => redirect('https://'._base_domain().'/event-landing-page', 301));
            Route::get('/for-webinars', fn () => redirect('https://'._base_domain().'/for-webinars', 301));
            Route::get('/for-live-concerts', fn () => redirect('https://'._base_domain().'/for-live-concerts', 301));
            Route::get('/for-online-classes', fn () => redirect('https://'._base_domain().'/for-online-classes', 301));
            Route::get('/for-virtual-conferences', fn () => redirect('https://'._base_domain().'/for-virtual-conferences', 301));
            Route::get('/for-live-qa-sessions', fn () => redirect('https://'._base_domain().'/for-live-qa-sessions', 301));
            Route::get('/for-watch-parties', fn () => redirect('https://'._base_domain().'/for-watch-parties', 301));
            Route::get('/for-ai-agents', fn () => redirect('https://'._base_domain().'/for-ai-agents', 301));
            Route::get('/use-cases', fn () => redirect('https://'._base_domain().'/use-cases', 301));
            Route::get('/compare', fn () => redirect('https://'._base_domain().'/compare', 301));
            Route::get('/ticket-fee-calculator', fn () => redirect('https://'._base_domain().'/ticket-fee-calculator', 301));
            Route::get('/eventbrite-alternative', fn () => redirect('https://'._base_domain().'/eventbrite-alternative', 301));
            Route::get('/luma-alternative', fn () => redirect('https://'._base_domain().'/luma-alternative', 301));
            Route::get('/ticket-tailor-alternative', fn () => redirect('https://'._base_domain().'/ticket-tailor-alternative', 301));
            Route::get('/google-calendar-alternative', fn () => redirect('https://'._base_domain().'/google-calendar-alternative', 301));
            Route::get('/meetup-alternative', fn () => redirect('https://'._base_domain().'/meetup-alternative', 301));
            Route::get('/dice-alternative', fn () => redirect('https://'._base_domain().'/dice-alternative', 301));
            Route::get('/brown-paper-tickets-alternative', fn () => redirect('https://'._base_domain().'/brown-paper-tickets-alternative', 301));
            Route::get('/splash-alternative', fn () => redirect('https://'._base_domain().'/splash-alternative', 301));
            Route::get('/ticketleap-alternative', fn () => redirect('https://'._base_domain().'/ticketleap-alternative', 301));
            Route::get('/songkick-alternative', fn () => redirect('https://'._base_domain().'/songkick-alternative', 301));
            Route::get('/allevents-alternative', fn () => redirect('https://'._base_domain().'/allevents-alternative', 301));
            Route::get('/universe-alternative', fn () => redirect('https://'._base_domain().'/universe-alternative', 301));
            Route::get('/replace', fn () => redirect('https://'._base_domain().'/replace', 301));
            Route::get('/google-forms-replacement', fn () => redirect('https://'._base_domain().'/google-forms-replacement', 301));
            Route::get('/mailchimp-replacement', fn () => redirect('https://'._base_domain().'/mailchimp-replacement', 301));
            Route::get('/canva-replacement', fn () => redirect('https://'._base_domain().'/canva-replacement', 301));
            Route::get('/linktree-replacement', fn () => redirect('https://'._base_domain().'/linktree-replacement', 301));
            Route::get('/google-sheets-replacement', fn () => redirect('https://'._base_domain().'/google-sheets-replacement', 301));
            Route::get('/calendly-replacement', fn () => redirect('https://'._base_domain().'/calendly-replacement', 301));
            Route::get('/surveymonkey-replacement', fn () => redirect('https://'._base_domain().'/surveymonkey-replacement', 301));
            Route::get('/doodle-replacement', fn () => redirect('https://'._base_domain().'/doodle-replacement', 301));
            Route::get('/qr-code-generator-replacement', fn () => redirect('https://'._base_domain().'/qr-code-generator-replacement', 301));
            Route::get('/squarespace-replacement', fn () => redirect('https://'._base_domain().'/squarespace-replacement', 301));
            Route::get('/notion-replacement', fn () => redirect('https://'._base_domain().'/notion-replacement', 301));
            Route::get('/trello-replacement', fn () => redirect('https://'._base_domain().'/trello-replacement', 301));
            Route::get('/convertkit-replacement', fn () => redirect('https://'._base_domain().'/mailchimp-replacement', 301));
            Route::get('/excel-replacement', fn () => redirect('https://'._base_domain().'/google-sheets-replacement', 301));
            Route::get('/wix-replacement', fn () => redirect('https://'._base_domain().'/squarespace-replacement', 301));
            Route::get('/asana-replacement', fn () => redirect('https://'._base_domain().'/trello-replacement', 301));
            Route::get('/airtable-replacement', fn () => redirect('https://'._base_domain().'/google-sheets-replacement', 301));
            Route::get('/wordpress-replacement', fn () => redirect('https://'._base_domain().'/the-events-calendar-alternative', 301));
            Route::get('/google-forms-alternative', fn () => redirect('https://'._base_domain().'/google-forms-replacement', 301));
            Route::get('/mailchimp-alternative', fn () => redirect('https://'._base_domain().'/mailchimp-replacement', 301));
            Route::get('/canva-alternative', fn () => redirect('https://'._base_domain().'/canva-replacement', 301));
            Route::get('/linktree-alternative', fn () => redirect('https://'._base_domain().'/linktree-replacement', 301));
            Route::get('/google-sheets-alternative', fn () => redirect('https://'._base_domain().'/google-sheets-replacement', 301));
            Route::get('/calendly-alternative', fn () => redirect('https://'._base_domain().'/calendly-replacement', 301));
            Route::get('/surveymonkey-alternative', fn () => redirect('https://'._base_domain().'/surveymonkey-replacement', 301));
            Route::get('/doodle-alternative', fn () => redirect('https://'._base_domain().'/doodle-replacement', 301));
            Route::get('/qr-code-generator-alternative', fn () => redirect('https://'._base_domain().'/qr-code-generator-replacement', 301));
            Route::get('/squarespace-alternative', fn () => redirect('https://'._base_domain().'/squarespace-replacement', 301));
            Route::get('/notion-alternative', fn () => redirect('https://'._base_domain().'/notion-replacement', 301));
            Route::get('/trello-alternative', fn () => redirect('https://'._base_domain().'/trello-replacement', 301));
            Route::get('/why-create-account', fn () => redirect('https://'._base_domain().'/why-create-account', 301));
            Route::get('/contact', fn () => redirect('https://'._base_domain().'/contact', 301));
            Route::get('/privacy', fn () => redirect('https://'._base_domain().'/privacy', 301));
            Route::get('/accessibility', fn () => redirect('https://'._base_domain().'/accessibility', 301));
            Route::get('/terms-of-service', fn () => redirect('https://'._base_domain().'/terms-of-service', 301));
            Route::get('/cookie-policy', fn () => redirect('https://'._base_domain().'/cookie-policy', 301));
            Route::get('/self-hosting-terms-of-service', fn () => redirect('https://'._base_domain().'/self-hosting-terms-of-service', 301));
            Route::get('/selfhost', fn () => redirect('https://'._base_domain().'/selfhost', 301));
            Route::get('/self-host-event-schedule', fn () => redirect('https://'._base_domain().'/selfhost', 301));
            Route::get('/self-host-event-schedule/', fn () => redirect('https://'._base_domain().'/selfhost', 301));
            Route::get('/saas', fn () => redirect('https://'._base_domain().'/saas', 301));
            Route::get('/docs', fn () => redirect('https://'._base_domain().'/docs', 301));
            // User Guide
            Route::get('/docs/getting-started', fn () => redirect('https://'._base_domain().'/docs/getting-started', 301));
            Route::get('/docs/creating-schedules', fn () => redirect('https://'._base_domain().'/docs/creating-schedules', 301));
            Route::get('/docs/schedule-basics', fn () => redirect('https://'._base_domain().'/docs/creating-schedules', 301));
            Route::get('/docs/schedule-styling', fn () => redirect('https://'._base_domain().'/docs/schedule-styling', 301));
            Route::get('/docs/creating-events', fn () => redirect('https://'._base_domain().'/docs/creating-events', 301));
            Route::get('/docs/sharing', fn () => redirect('https://'._base_domain().'/docs/sharing', 301));
            Route::get('/docs/tickets', fn () => redirect('https://'._base_domain().'/docs/tickets', 301));
            Route::get('/docs/subscriptions', fn () => redirect('https://'._base_domain().'/docs/subscriptions', 301));
            Route::get('/docs/gift-cards', fn () => redirect('https://'._base_domain().'/docs/gift-cards', 301));
            Route::get('/docs/appointments', fn () => redirect('https://'._base_domain().'/docs/appointments', 301));
            Route::get('/docs/event-graphics', fn () => redirect('https://'._base_domain().'/docs/event-graphics', 301));
            Route::get('/docs/newsletters', fn () => redirect('https://'._base_domain().'/docs/newsletters', 301));
            Route::get('/docs/analytics', fn () => redirect('https://'._base_domain().'/docs/analytics', 301));
            Route::get('/docs/account-settings', fn () => redirect('https://'._base_domain().'/docs/account-settings', 301));
            Route::get('/docs/availability', fn () => redirect('https://'._base_domain().'/docs/availability', 301));
            Route::get('/docs/boost', fn () => redirect('https://'._base_domain().'/docs/boost', 301));
            Route::get('/docs/ai-import', fn () => redirect('https://'._base_domain().'/docs/ai-import', 301));
            Route::get('/docs/scan-agenda', fn () => redirect('https://'._base_domain().'/docs/scan-agenda', 301));
            Route::get('/docs/fan-content', fn () => redirect('https://'._base_domain().'/docs/creating-events#fan-content', 301));
            Route::get('/docs/polls', fn () => redirect('https://'._base_domain().'/docs/creating-events#polls', 301));
            // Selfhost section
            Route::get('/docs/selfhost', fn () => redirect('https://'._base_domain().'/docs/selfhost', 301));
            Route::get('/docs/selfhost/installation', fn () => redirect('https://'._base_domain().'/docs/selfhost/installation', 301));
            Route::get('/docs/selfhost/docker', fn () => redirect('https://'._base_domain().'/docs/selfhost/docker', 301));
            Route::get('/docs/selfhost/saas', fn () => redirect('https://'._base_domain().'/docs/saas', 301));
            Route::get('/docs/selfhost/stripe', fn () => redirect('https://'._base_domain().'/docs/selfhost/stripe', 301));
            Route::get('/docs/selfhost/google-calendar', fn () => redirect('https://'._base_domain().'/docs/selfhost/google-calendar', 301));
            Route::get('/docs/selfhost/google-wallet', fn () => redirect('https://'._base_domain().'/docs/selfhost/google-wallet', 301));
            Route::get('/docs/selfhost/apple-wallet', fn () => redirect('https://'._base_domain().'/docs/selfhost/apple-wallet', 301));
            Route::get('/docs/selfhost/microsoft-calendar', fn () => redirect('https://'._base_domain().'/docs/selfhost/microsoft-calendar', 301));
            Route::get('/docs/selfhost/boost', fn () => redirect('https://'._base_domain().'/docs/selfhost/boost', 301));
            Route::get('/docs/selfhost/admin', fn () => redirect('https://'._base_domain().'/docs/selfhost/admin', 301));
            Route::get('/docs/selfhost/email', fn () => redirect('https://'._base_domain().'/docs/selfhost/email', 301));
            Route::get('/docs/selfhost/ai', fn () => redirect('https://'._base_domain().'/docs/selfhost/ai', 301));
            Route::get('/docs/selfhost/accessibility', fn () => redirect('https://'._base_domain().'/docs/selfhost/accessibility', 301));
            // SaaS section
            Route::get('/docs/saas', fn () => redirect('https://'._base_domain().'/docs/saas', 301));
            Route::get('/docs/saas/custom-domains', fn () => redirect('https://'._base_domain().'/docs/saas/custom-domains', 301));
            Route::get('/docs/saas/twilio', fn () => redirect('https://'._base_domain().'/docs/saas/twilio', 301));
            Route::get('/docs/saas/facebook-login', fn () => redirect('https://'._base_domain().'/docs/saas/facebook-login', 301));
            Route::get('/docs/saas/federation', fn () => redirect('https://'._base_domain().'/docs/saas/federation', 301));
            Route::get('/docs/saas/monetization', fn () => redirect('https://'._base_domain().'/docs/saas/monetization', 301));
            Route::get('/docs/selfhost/federation', fn () => redirect('https://'._base_domain().'/docs/selfhost/federation', 301));
            // Developer section
            Route::get('/docs/developer/api', fn () => redirect('https://'._base_domain().'/docs/developer/api', 301));
            Route::get('/docs/developer/webhooks', fn () => redirect('https://'._base_domain().'/docs/developer/webhooks', 301));
            Route::get('/docs/developer', fn () => redirect('https://'._base_domain().'/docs/developer/api', 301));
            // Old URL redirects
            Route::get('/docs/stripe', fn () => redirect('https://'._base_domain().'/docs/selfhost/stripe', 301));
            Route::get('/docs/google-calendar', fn () => redirect('https://'._base_domain().'/docs/selfhost/google-calendar', 301));
            Route::get('/docs/installation', fn () => redirect('https://'._base_domain().'/docs/selfhost/installation', 301));
            Route::get('/docs/api', fn () => redirect('https://'._base_domain().'/docs/developer/api', 301));
        });
    }
} else {
    // Non-nexus: redirect marketing URLs to home (/events) or login
    Route::get('/', fn () => redirect()->route('login'));
    Route::get('/features', fn () => redirect()->route('home'));
    Route::get('/pricing', fn () => redirect()->route('home'));
    Route::get('/about', fn () => redirect()->route('home'));
    Route::get('/demos', fn () => redirect()->route('home'));
    Route::get('/examples', fn () => redirect()->route('home'));
    Route::get('/search', fn () => redirect()->route('home'));
    Route::get('/browse', fn () => redirect()->route('home'));
    Route::get('/faq', fn () => redirect()->route('home'));
    Route::get('/referral-program', fn () => redirect('/docs/referral-program', 301));
    Route::get('/features/ticketing', fn () => redirect()->route('home'));
    Route::get('/features/ai', fn () => redirect()->route('home'));
    Route::get('/features/calendar-sync', fn () => redirect()->route('home'));
    Route::get('/google-calendar', fn () => redirect()->route('home'));
    Route::get('/outlook-calendar', fn () => redirect()->route('home'));
    Route::get('/caldav', fn () => redirect()->route('home'));
    Route::get('/stripe', fn () => redirect()->route('home'));
    Route::get('/invoiceninja', fn () => redirect()->route('home'));
    Route::get('/stackapella', fn () => redirect()->route('home'));
    Route::get('/features/integrations', fn () => redirect()->route('home'));
    Route::get('/features/custom-fields', fn () => redirect()->route('home'));
    Route::get('/features/custom-labels', fn () => redirect()->route('home'));
    Route::get('/features/team-scheduling', fn () => redirect()->route('home'));
    Route::get('/features/sub-schedules', fn () => redirect()->route('home'));
    Route::get('/features/online-events', fn () => redirect()->route('home'));
    Route::get('/features/newsletters', fn () => redirect()->route('home'));
    Route::get('/features/recurring-events', fn () => redirect()->route('home'));
    Route::get('/features/embed-calendar', fn () => redirect()->route('home'));
    Route::get('/features/embed-tickets', fn () => redirect()->route('home'));
    Route::get('/features/fan-videos', fn () => redirect()->route('home'));
    Route::get('/features/polls', fn () => redirect()->route('home'))->name('marketing.polls');
    Route::get('/features/boost', fn () => redirect()->route('home'));
    Route::get('/features/private-events', fn () => redirect()->route('home'))->name('marketing.private_events');
    Route::get('/features/event-graphics', fn () => redirect()->route('home'));
    Route::get('/features/white-label', fn () => redirect()->route('home'));
    Route::get('/features/custom-css', fn () => redirect()->route('home'));
    Route::get('/features/custom-domain', fn () => redirect()->route('home'));
    Route::get('/features/analytics', fn () => redirect()->route('home'));
    // Old URLs still redirect to home
    Route::get('/ticketing', fn () => redirect()->route('home'));
    Route::get('/ai', fn () => redirect()->route('home'));
    Route::get('/calendar-sync', fn () => redirect()->route('home'));
    Route::get('/integrations', fn () => redirect()->route('home'));
    Route::get('/custom-fields', fn () => redirect()->route('home'));
    Route::get('/team-scheduling', fn () => redirect()->route('home'));
    Route::get('/sub-schedules', fn () => redirect()->route('home'));
    Route::get('/online-events', fn () => redirect()->route('home'));
    Route::get('/recurring-events', fn () => redirect()->route('home'));
    Route::get('/embed-calendar', fn () => redirect()->route('home'));
    Route::get('/embed-tickets', fn () => redirect()->route('home'));
    Route::get('/for-talent', fn () => redirect()->route('home'));
    Route::get('/for-venues', fn () => redirect()->route('home'));
    Route::get('/for-curators', fn () => redirect()->route('home'));
    Route::get('/for-musicians', fn () => redirect()->route('home'));
    Route::get('/for-djs', fn () => redirect()->route('home'));
    Route::get('/for-comedians', fn () => redirect()->route('home'));
    Route::get('/for-circus-acrobatics', fn () => redirect()->route('home'));
    Route::get('/for-magicians', fn () => redirect()->route('home'));
    Route::get('/for-spoken-word', fn () => redirect()->route('home'));
    Route::get('/for-bars', fn () => redirect()->route('home'));
    Route::get('/for-nightclubs', fn () => redirect()->route('home'));
    Route::get('/for-music-venues', fn () => redirect()->route('home'));
    Route::get('/for-theaters', fn () => redirect()->route('home'));
    Route::get('/for-dance-groups', fn () => redirect()->route('home'));
    Route::get('/for-theater-performers', fn () => redirect()->route('home'));
    Route::get('/for-food-trucks-and-vendors', fn () => redirect()->route('home'));
    Route::get('/for-comedy-clubs', fn () => redirect()->route('home'));
    Route::get('/for-restaurants', fn () => redirect()->route('home'));
    Route::get('/for-breweries-and-wineries', fn () => redirect()->route('home'));
    Route::get('/for-art-galleries', fn () => redirect()->route('home'));
    Route::get('/for-community-centers', fn () => redirect()->route('home'));
    Route::get('/for-fitness-and-yoga', fn () => redirect()->route('home'));
    Route::get('/for-workshop-instructors', fn () => redirect()->route('home'));
    Route::get('/for-visual-artists', fn () => redirect()->route('home'));
    Route::get('/for-farmers-markets', fn () => redirect()->route('home'));
    Route::get('/for-craft-fairs', fn () => redirect()->route('home'));
    Route::get('/for-flea-markets', fn () => redirect()->route('home'));
    Route::get('/for-conferences-and-expos', fn () => redirect()->route('home'));
    Route::get('/for-hotels-and-resorts', fn () => redirect()->route('home'));
    Route::get('/for-libraries', fn () => redirect()->route('home'));
    Route::get('/for-churches', fn () => redirect()->route('home'));
    Route::get('/for-schools', fn () => redirect()->route('home'));
    Route::get('/for-nonprofits', fn () => redirect()->route('home'));
    Route::get('/for-festivals', fn () => redirect()->route('home'));
    Route::get('/for-sports-leagues', fn () => redirect()->route('home'));
    Route::get('/for-museums', fn () => redirect()->route('home'));
    Route::get('/for-meetup-groups', fn () => redirect()->route('home'));
    Route::get('/features/registration', fn () => redirect()->route('home'));
    Route::get('/features/booking-requests', fn () => redirect()->route('home'));
    Route::get('/features/lineup', fn () => redirect()->route('home'));
    Route::get('/community-event-calendar', fn () => redirect()->route('home'));
    Route::get('/wordpress-event-calendar', fn () => redirect()->route('home'));
    Route::get('/event-landing-page', fn () => redirect()->route('home'));
    Route::get('/for-webinars', fn () => redirect()->route('home'));
    Route::get('/for-live-concerts', fn () => redirect()->route('home'));
    Route::get('/for-online-classes', fn () => redirect()->route('home'));
    Route::get('/for-virtual-conferences', fn () => redirect()->route('home'));
    Route::get('/for-live-qa-sessions', fn () => redirect()->route('home'));
    Route::get('/for-watch-parties', fn () => redirect()->route('home'));
    Route::get('/for-ai-agents', fn () => redirect()->route('home'));
    Route::get('/use-cases', fn () => redirect()->route('home'));
    Route::get('/compare', fn () => redirect()->route('home'));
    Route::get('/ticket-fee-calculator', fn () => redirect()->route('home'));
    Route::get('/ticketleap-alternative', fn () => redirect()->route('home'));
    Route::get('/songkick-alternative', fn () => redirect()->route('home'));
    Route::get('/allevents-alternative', fn () => redirect()->route('home'));
    Route::get('/universe-alternative', fn () => redirect()->route('home'));
    Route::get('/contact', fn () => redirect()->route('home'));
    // The legal documents are the exception to the redirect-to-home rule above: an
    // operator can author their own from /admin/legal, and this is where they are
    // served. With none written, LegalController sends the visitor to the marketing
    // site, which is where every consent link on this install already points.
    //
    // These three paths did NOT exist on non-nexus before, so like the reserved
    // segments noted around line 305 they now win over the selfhost /{subdomain}
    // catch-alls below: a pre-existing selfhost schedule literally named 'privacy',
    // 'terms-of-service' or 'cookie-policy' loses its public URL on upgrade.
    // Role::cleanSubdomain() reserves them, but only when app.hosted is true, so it
    // does not defend this case - acceptable, and worth knowing.
    Route::get('/privacy', [LegalController::class, 'show'])->defaults('type', 'privacy')->name('marketing.privacy');
    Route::get('/terms-of-service', [LegalController::class, 'show'])->defaults('type', 'terms')->name('marketing.terms');
    Route::get('/cookie-policy', [LegalController::class, 'show'])->defaults('type', 'cookies')->name('marketing.cookie_policy');
    Route::get('/selfhost', fn () => redirect()->route('home'));
    Route::get('/saas', fn () => redirect()->route('home'));
    Route::get('/docs', fn () => redirect()->route('home'))->name('marketing.docs');
    // User Guide
    Route::get('/docs/getting-started', fn () => redirect()->route('home'))->name('marketing.docs.getting_started');
    Route::get('/docs/creating-schedules', fn () => redirect()->route('home'))->name('marketing.docs.creating_schedules');
    Route::get('/docs/schedule-basics', fn () => redirect()->route('home'))->name('marketing.docs.schedule_basics');
    Route::get('/docs/schedule-styling', fn () => redirect()->route('home'))->name('marketing.docs.schedule_styling');
    Route::get('/docs/managing-schedules', fn () => redirect()->route('home'))->name('marketing.docs.managing_schedules');
    Route::get('/docs/creating-events', fn () => redirect()->route('home'))->name('marketing.docs.creating_events');
    Route::get('/docs/sharing', fn () => redirect()->route('home'))->name('marketing.docs.sharing');
    Route::get('/docs/tickets', fn () => redirect()->route('home'))->name('marketing.docs.tickets');
    Route::get('/docs/subscriptions', fn () => redirect()->route('home'))->name('marketing.docs.subscriptions');
    Route::get('/docs/gift-cards', fn () => redirect()->route('home'))->name('marketing.docs.gift_cards');
    Route::get('/docs/appointments', fn () => redirect()->route('home'))->name('marketing.docs.appointments');
    Route::get('/docs/event-graphics', fn () => redirect()->route('home'))->name('marketing.docs.event_graphics');
    Route::get('/docs/newsletters', fn () => redirect()->route('home'))->name('marketing.docs.newsletters');
    Route::get('/docs/analytics', fn () => redirect()->route('home'))->name('marketing.docs.analytics');
    Route::get('/docs/account-settings', fn () => redirect()->route('home'))->name('marketing.docs.account_settings');
    Route::get('/docs/availability', fn () => redirect()->route('home'))->name('marketing.docs.availability');
    Route::get('/docs/boost', fn () => redirect()->route('home'))->name('marketing.docs.boost');
    Route::get('/docs/scan-agenda', fn () => redirect()->route('home'))->name('marketing.docs.scan_agenda');
    Route::get('/docs/fan-content', fn () => redirect()->route('home'))->name('marketing.docs.fan_content');
    Route::get('/docs/polls', fn () => redirect()->route('home'))->name('marketing.docs.polls');
    // Selfhost section
    Route::get('/docs/selfhost', fn () => redirect()->route('home'))->name('marketing.docs.selfhost');
    Route::get('/docs/selfhost/installation', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.installation');
    Route::get('/docs/selfhost/docker', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.docker');
    Route::get('/docs/selfhost/saas', fn () => redirect()->route('home'));
    Route::get('/docs/selfhost/stripe', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.stripe');
    Route::get('/docs/selfhost/google-calendar', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.google_calendar');
    Route::get('/docs/selfhost/google-wallet', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.google_wallet');
    Route::get('/docs/selfhost/apple-wallet', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.apple_wallet');
    Route::get('/docs/selfhost/microsoft-calendar', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.microsoft_calendar');
    Route::get('/docs/selfhost/boost', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.boost');
    Route::get('/docs/selfhost/admin', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.admin');
    Route::get('/docs/selfhost/email', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.email');
    Route::get('/docs/selfhost/ai', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.ai');
    Route::get('/docs/selfhost/accessibility', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.accessibility');
    // SaaS section
    Route::get('/docs/saas', fn () => redirect()->route('home'))->name('marketing.docs.saas.setup');
    Route::get('/docs/saas/custom-domains', fn () => redirect()->route('home'))->name('marketing.docs.saas.custom_domains');
    Route::get('/docs/saas/twilio', fn () => redirect()->route('home'))->name('marketing.docs.saas.twilio');
    Route::get('/docs/saas/facebook-login', fn () => redirect()->route('home'))->name('marketing.docs.saas.facebook_login');
    Route::get('/docs/saas/federation', fn () => redirect()->route('home'))->name('marketing.docs.saas.federation');
    Route::get('/docs/saas/monetization', fn () => redirect()->route('home'))->name('marketing.docs.saas.monetization');
    Route::get('/docs/selfhost/federation', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.federation');
    // Developer section
    Route::get('/docs/developer', fn () => redirect()->route('home'));
    Route::get('/docs/developer/api', fn () => redirect()->route('home'))->name('marketing.docs.developer.api');
    Route::get('/docs/developer/webhooks', fn () => redirect()->route('home'))->name('marketing.docs.developer.webhooks');
    // Old URLs (still redirect to home)
    Route::get('/docs/stripe', fn () => redirect()->route('home'));
    Route::get('/docs/google-calendar', fn () => redirect()->route('home'));
    Route::get('/docs/installation', fn () => redirect()->route('home'));
    Route::get('/docs/api', fn () => redirect()->route('home'));
}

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

// Blog routes, path-based for local dev and testing. Nexus only, like the blog host above: a
// plain selfhost used to serve /blog and /blog/feed here with no screen to write a post, so they
// were always empty. The production nexus uses the blog.{domain} host instead.
if (config('app.is_nexus') && (config('app.is_testing') || config('app.env') == 'local')) {
    Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
    Route::get('/blog/feed', [BlogController::class, 'feed'])->name('blog.feed');
    Route::get('/blog/topics/{category}', [BlogController::class, 'index'])->name('blog.category');
    Route::get('/blog/{slug}', [BlogController::class, 'show'])->name('blog.show');
}

// The hosted counterparts of these routes live in the subdomain group near the top of this
// file; role.view_guest in particular must register before the domain-less "/" routes above.
if (! config('app.hosted') || config('app.is_testing')) {
    Route::get('/{subdomain}/sitemap.xml', [SitemapController::class, 'schedule'])
        ->name('sitemap.schedule')
        ->withoutMiddleware('web');
    // Nested under the tenant path, and registered ahead of the /{subdomain}/{slug} catch-all at
    // the bottom of this group, so a guest page advertises the schedule's own manifest rather
    // than the platform one - see AppController::manifest.
    Route::get('/{subdomain}/manifest.webmanifest', [AppController::class, 'manifest'])
        ->name('role.manifest')
        ->withoutMiddleware('web');
    Route::get('/{subdomain}/api/past-events', [RoleCalendarController::class, 'listPastEvents'])->name('role.list_past_events');
    Route::get('/{subdomain}/api/calendar-events', [RoleCalendarController::class, 'calendarEvents'])->name('role.calendar_events');
    Route::get('/{subdomain}/api/venue-map', [VenueMapController::class, 'show'])->name('role.venue_map')->middleware('throttle:60,1,venue_map');
    Route::get('/{subdomain}/map', [VendorMapPublicController::class, 'show'])->name('vendor_map.public');
    Route::get('/{subdomain}/map/picture', [VendorMapPublicController::class, 'picture'])->name('vendor_map.public_picture');
    Route::get('/{subdomain}/spot/{token}', [VendorSpotController::class, 'show'])->name('vendor_map.claim')->middleware('throttle:60,1,vendor_spot');
    Route::post('/{subdomain}/spot/{token}', [VendorSpotController::class, 'submit'])->name('vendor_map.claim.submit')->middleware('throttle:10,1,vendor_spot_submit');
    Route::post('/{subdomain}/spot/{token}/photo', [VendorSpotController::class, 'photo'])->name('vendor_map.claim.photo')->middleware('throttle:20,1,vendor_spot_photo');
    Route::post('/{subdomain}/spot/{token}/home', [VendorSpotController::class, 'home'])->name('vendor_map.claim.home')->middleware('throttle:30,1,vendor_spot_home');
    Route::get('/{subdomain}/vendor-away/{occupant}/{hash}', [VendorSpotController::class, 'awayForm'])->name('vendor_map.away')->middleware('throttle:30,1,vendor_spot_home');
    Route::post('/{subdomain}/vendor-away/{occupant}/{hash}', [VendorSpotController::class, 'away'])->name('vendor_map.away.submit')->middleware('throttle:30,1,vendor_spot_home');
    Route::get('/{subdomain}/request', [RoleGuestController::class, 'request'])->name('role.request');
    Route::post('/{subdomain}/follow', [RoleFollowController::class, 'follow'])->name('role.follow');
    Route::get('/{subdomain}/follow', [RoleFollowController::class, 'followLanding']);
    Route::get('/{subdomain}/claim', [RoleClaimController::class, 'claimStart'])->name('role.claim.start')->middleware('throttle:20,1,schedule_claim');
    Route::post('/{subdomain}/claim', [RoleClaimController::class, 'claimConfirm'])->name('role.claim.confirm')->middleware('throttle:5,1,schedule_claim');
    Route::get('/{subdomain}/not-me', [RoleClaimController::class, 'claimNotMe'])->name('role.claim.not_me')->middleware('throttle:20,1,schedule_claim');
    Route::post('/{subdomain}/not-me', [RoleClaimController::class, 'claimNotMeSubmit'])->name('role.claim.not_me.submit')->middleware('throttle:5,1,schedule_takedown');
    // Selfhost twin. See the hosted route for why this is not /{subdomain}/subscribe.
    Route::post('/{subdomain}/audience/join', [RoleSubscriberController::class, 'store'])
        ->name('role.audience.join')->middleware('throttle:5,1,audience_join');
    // Selfhost twin. See the hosted route for why the embedded form posts somewhere else.
    Route::post('/{subdomain}/audience/embed', [RoleSubscriberController::class, 'storeEmbed'])
        ->name('role.audience.join_embed')->middleware('throttle:5,1,audience_join');
    // Selfhost twin. See the hosted route for why the throttle is prefixed.
    Route::post('/{subdomain}/interest/join', [EventInterestController::class, 'store'])
        ->name('event.interest.join')->middleware('throttle:5,1,event_interest_join');
    // Nested under the tenant path so it cannot collide with a schedule whose subdomain
    // happens to be "promo" - selfhost serves every tenant from this same path space.
    // {hash} constrained for the same reason as the hosted twin above.
    Route::get('/{subdomain}/promo/{hash}', [PromotionController::class, 'click'])
        ->where(['hash' => '[A-Za-z0-9+=]+'])
        ->name('promo.click')->middleware('throttle:60,1');
    Route::get('/{subdomain}/guest-add', [EventSubmissionController::class, 'showGuestImport'])->name('event.guest_import');
    Route::get('/{subdomain}/guest-submit', [EventSubmissionController::class, 'showGuestSubmit'])->name('event.guest_submit');
    Route::get('/{subdomain}/guest-submit/google', [EventSubmissionController::class, 'guestSubmitGoogle'])->name('event.guest_submit.google');
    Route::post('/{subdomain}/guest-add', [EventSubmissionController::class, 'guestImport'])->name('event.guest_import.store')->middleware('throttle:10,1,guest_add');
    Route::post('/{subdomain}/guest-add/check-email', [EventSubmissionController::class, 'checkEmail'])->name('event.check_email')->middleware('throttle:10,1,guest_add_email');
    // Same bucket name as the hosted copy above: this is the selfhost path-based twin, and on
    // selfhost there is no domain group to keep the pools apart in the first place.
    Route::post('/{subdomain}/guest-add/send-code', [RegisteredUserController::class, 'sendVerificationCode'])->name('event.guest_send_code')->middleware('throttle:5,1,guest_add_code');
    Route::get('/{subdomain}/booking-request', [EventSubmissionController::class, 'showBookingRequest'])->name('event.booking_request');
    Route::post('/{subdomain}/booking-request', [EventSubmissionController::class, 'bookingRequest'])->name('event.booking_request.store')->middleware('throttle:10,1,booking_request');
    // Appointments (Calendly-style booking). Registered before the /{subdomain}/{slug} catch-all below.
    Route::get('/{subdomain}/book', [AppointmentController::class, 'showBook'])->name('appointments.book');
    Route::get('/{subdomain}/book/{typeSlug}', [AppointmentController::class, 'showBookType'])->name('appointments.book_type');
    Route::get('/{subdomain}/book/{typeSlug}/slots', [AppointmentController::class, 'slots'])->name('appointments.slots')->middleware('throttle:60,1');
    Route::post('/{subdomain}/book/{typeSlug}', [AppointmentController::class, 'book'])->name('appointments.book.store')->middleware('throttle:10,1');
    Route::post('/{subdomain}/guest-parse', [EventSubmissionController::class, 'guestParse'])->name('event.guest_parse')->middleware('throttle:10,1');
    Route::post('/{subdomain}/guest-upload-image', [EventSubmissionController::class, 'guestUploadImage'])->name('event.guest_upload_image')->middleware('throttle:20,1');
    Route::get('/{subdomain}/guest-search-youtube', [RoleVideoController::class, 'guestSearchYouTube'])->name('role.guest_search_youtube');
    Route::post('/{subdomain}/curate-event/{hash}', [EventController::class, 'curate'])->name('event.curate');
    Route::post('/{subdomain}/submit-video/{event_hash}', [EventFanContentController::class, 'submitVideo'])->name('event.submit_video')->middleware('throttle:10,60');
    Route::post('/{subdomain}/submit-comment/{event_hash}', [EventFanContentController::class, 'submitComment'])->name('event.submit_comment')->middleware('throttle:20,60,submit_comment');
    Route::post('/{subdomain}/submit-photo/{event_hash}', [EventFanContentController::class, 'submitPhoto'])->name('event.submit_photo')->middleware('throttle:10,60,submit_photo');
    Route::post('/{subdomain}/vote-poll/{event_hash}/{poll_hash}', [EventPollController::class, 'votePoll'])->name('event.vote_poll')->middleware('throttle:30,60');
    Route::post('/{subdomain}/suggest-poll-option/{event_hash}/{poll_hash}', [EventPollController::class, 'suggestPollOption'])->name('event.suggest_poll_option')->middleware('throttle:20,60');
    Route::post('/{subdomain}/event-password', [RoleGuestController::class, 'checkEventPassword'])->name('event.check_password')->middleware('throttle:10,5');
    Route::post('/{subdomain}/promo-code/validate', [PromoCodeController::class, 'validate'])->name('promo_code.validate')->middleware('throttle:20,1');
    // Allocated seating, guest side. Mirrors the subdomain block above - the guest routes are
    // registered twice, once per routing mode, and only the path-based copy exists on selfhost.
    Route::get('/{subdomain}/seating/state', [SeatingPickerController::class, 'state'])->name('seating.state')->middleware('throttle:120,1');
    Route::post('/{subdomain}/seating/hold', [SeatingPickerController::class, 'hold'])->name('seating.hold')->middleware('throttle:60,1');
    Route::post('/{subdomain}/checkout', [TicketCheckoutController::class, 'checkout'])->name('event.checkout')->middleware('throttle:10,1,checkout');
    Route::post('/{subdomain}/rsvp', [TicketCheckoutController::class, 'rsvp'])->name('event.rsvp')->middleware('throttle:10,1,rsvp');
    Route::post('/{subdomain}/waitlist/join', [WaitlistController::class, 'join'])->name('waitlist.join')->middleware('throttle:10,1');
    // Selfhost twins of the throttled sale-return routes. See the hosted block.
    Route::get('/{subdomain}/checkout/success/{sale_id}', [TicketCheckoutController::class, 'success'])->name('checkout.success')->middleware('throttle:100,1,checkout_return');
    Route::get('/{subdomain}/checkout/cancel/{sale_id}', [TicketCheckoutController::class, 'cancel'])->name('checkout.cancel')->middleware('throttle:100,1,checkout_return');
    Route::get('/{subdomain}/payment/success/{sale_id}', [TicketCheckoutController::class, 'paymentUrlSuccess'])->name('payment_url.success')->middleware('throttle:30,1,payment_url');
    Route::get('/{subdomain}/payment/cancel/{sale_id}', [TicketCheckoutController::class, 'paymentUrlCancel'])->name('payment_url.cancel')->middleware('throttle:30,1,payment_url');
    Route::get('/{subdomain}/gift-cards', [GiftCardController::class, 'showPurchase'])->name('gift_card.purchase');
    Route::post('/{subdomain}/gift-cards', [GiftCardController::class, 'purchase'])->name('gift_card.purchase.store')->middleware('throttle:10,1');
    Route::get('/{subdomain}/gift-cards/success/{gift_card_id}', [GiftCardController::class, 'success'])->name('gift_card.success')->middleware('throttle:100,1');
    Route::get('/{subdomain}/gift-cards/cancel/{gift_card_id}', [GiftCardController::class, 'cancel'])->name('gift_card.cancel')->middleware('throttle:100,1');
    Route::get('/{subdomain}/gift-cards/payment/success/{gift_card_id}', [GiftCardController::class, 'paymentUrlSuccess'])->name('gift_card.payment_url.success')->middleware('throttle:100,1');
    Route::get('/{subdomain}/gift-cards/payment/cancel/{gift_card_id}', [GiftCardController::class, 'paymentUrlCancel'])->name('gift_card.payment_url.cancel')->middleware('throttle:100,1');
    Route::post('/{subdomain}/gift-card/validate', [GiftCardController::class, 'validateCode'])->name('gift_card.validate')->middleware('throttle:20,1');
    Route::get('/{subdomain}', [RoleGuestController::class, 'viewGuest'])->name('role.view_guest');

    // iCal download for Apple Calendar
    Route::get('/{subdomain}/{slug}/{id}/ical', [EventController::class, 'downloadIcal'])->where(['id' => '[A-Za-z0-9+=]+']);
    Route::get('/{subdomain}/{slug}/{id}/{date}/ical', [EventController::class, 'downloadIcal'])->where(['date' => '\d{4}-\d{2}-\d{2}', 'id' => '[A-Za-z0-9+=]+']);
    // Feed subscription endpoints
    Route::get('/{subdomain}/feed/ical', [FeedController::class, 'icalFeed'])->name('feed.ical');
    Route::get('/{subdomain}/feed/rss', [FeedController::class, 'rssFeed'])->name('feed.rss');
    // Carpool
    Route::get('/{subdomain}/carpool/{event_hash}', [CarpoolController::class, 'index'])->name('carpool.index');
    Route::get('/{subdomain}/carpool/{event_hash}/{date}', [CarpoolController::class, 'index'])->name('carpool.index_date')->where(['date' => '\d{4}-\d{2}-\d{2}']);
    Route::post('/{subdomain}/carpool/{event_hash}/agree', [CarpoolController::class, 'agreeDisclaimer'])->name('carpool.agree_disclaimer')->middleware('throttle:5,1');
    Route::post('/{subdomain}/carpool/{event_hash}/offer', [CarpoolController::class, 'storeOffer'])->name('carpool.store_offer')->middleware('throttle:10,60');
    Route::post('/{subdomain}/carpool/{event_hash}/offer/{offer_hash}/cancel', [CarpoolController::class, 'cancelOffer'])->name('carpool.cancel_offer')->middleware('throttle:10,1');
    Route::post('/{subdomain}/carpool/{event_hash}/offer/{offer_hash}/spots', [CarpoolController::class, 'updateSpots'])->name('carpool.update_spots')->middleware('throttle:10,1');
    Route::post('/{subdomain}/carpool/{event_hash}/offer/{offer_hash}/request', [CarpoolController::class, 'requestRide'])->name('carpool.request_ride')->middleware('throttle:10,60');
    Route::post('/{subdomain}/carpool/{event_hash}/request/{request_hash}/cancel', [CarpoolController::class, 'cancelRequest'])->name('carpool.cancel_request')->middleware('throttle:10,1');
    Route::post('/{subdomain}/carpool/{event_hash}/offer/{offer_hash}/approve/{request_hash}', [CarpoolController::class, 'approveRequest'])->name('carpool.approve')->middleware('throttle:10,1');
    Route::post('/{subdomain}/carpool/{event_hash}/offer/{offer_hash}/decline/{request_hash}', [CarpoolController::class, 'declineRequest'])->name('carpool.decline')->middleware('throttle:10,1');
    Route::post('/{subdomain}/carpool/{event_hash}/offer/{offer_hash}/review', [CarpoolController::class, 'storeReview'])->name('carpool.store_review')->middleware('throttle:5,60');
    Route::post('/{subdomain}/carpool/{event_hash}/offer/{offer_hash}/report/{user_hash}', [CarpoolController::class, 'report'])->name('carpool.report')->middleware('throttle:5,60');
    // Photo gallery
    Route::get('/{subdomain}/{slug}/{id}/{date}/photos', [EventFanContentController::class, 'photoGallery'])->where(['date' => '\d{4}-\d{2}-\d{2}', 'id' => '[A-Za-z0-9+=]+']);
    Route::get('/{subdomain}/{slug}/{id}/photos', [EventFanContentController::class, 'photoGallery'])->where(['id' => '[A-Za-z0-9+=]+']);
    Route::get('/{subdomain}/{slug}/photos', [EventFanContentController::class, 'photoGallery']);

    // Event with ID and date (recurring)
    Route::get('/{subdomain}/{slug}/{id}/{date}', [RoleGuestController::class, 'viewGuest'])
        ->name('event.view_guest_full')
        ->where(['date' => '\d{4}-\d{2}-\d{2}', 'id' => '[A-Za-z0-9+=]+']);

    // Event with ID only
    Route::get('/{subdomain}/{slug}/{id}', [RoleGuestController::class, 'viewGuest'])
        ->name('event.view_guest_with_id')
        ->where(['id' => '[A-Za-z0-9+=]+']);

    // Existing catch-all remains last
    Route::get('/{subdomain}/{slug}', [RoleGuestController::class, 'viewGuest'])->name('event.view_guest');
}

Route::get('/{slug?}', [HomeController::class, 'landing'])->name('landing');
