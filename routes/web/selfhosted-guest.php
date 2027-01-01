<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BookingRequestController;
use App\Http\Controllers\CarpoolController;
use App\Http\Controllers\EventFanContentController;
use App\Http\Controllers\EventInterestController;
use App\Http\Controllers\EventListingController;
use App\Http\Controllers\EventPollController;
use App\Http\Controllers\EventSubmissionController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\GiftCardController;
use App\Http\Controllers\PromoCodeController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\RoleCalendarController;
use App\Http\Controllers\RoleClaimController;
use App\Http\Controllers\RoleFollowController;
use App\Http\Controllers\RoleGuestController;
use App\Http\Controllers\RoleSubscriberController;
use App\Http\Controllers\RoleVideoController;
use App\Http\Controllers\SeatingPickerController;
use App\Http\Controllers\SiteFileController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\TicketCheckoutController;
use App\Http\Controllers\VendorMapPublicController;
use App\Http\Controllers\VendorSpotController;
use App\Http\Controllers\VenueMapController;
use App\Http\Controllers\WaitlistController;
use Illuminate\Support\Facades\Route;

// Off hosted (and under the suite): a schedule's guest pages under /{subdomain}.
// Required by routes/web.php in its place in the route table: see the note there.

// The hosted counterparts of these routes live in the subdomain group near the top of this
// file; role.view_guest in particular must register before the domain-less "/" routes above.
if (! config('app.hosted') || config('app.is_testing')) {
    Route::get('/{subdomain}/sitemap.xml', [SitemapController::class, 'schedule'])
        ->name('sitemap.schedule')
        ->withoutMiddleware('web');
    // Nested under the tenant path, and registered ahead of the /{subdomain}/{slug} catch-all at
    // the bottom of this group, so a guest page advertises the schedule's own manifest rather
    // than the platform one - see SiteFileController::manifest().
    Route::get('/{subdomain}/manifest.webmanifest', [SiteFileController::class, 'manifest'])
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
    Route::post('/{subdomain}/follow', [RoleFollowController::class, 'follow'])->name('role.follow')->middleware('page_language');
    Route::get('/{subdomain}/follow', [RoleFollowController::class, 'followLanding']);
    Route::get('/{subdomain}/claim', [RoleClaimController::class, 'claimStart'])->name('role.claim.start')->middleware('throttle:20,1,schedule_claim');
    Route::post('/{subdomain}/claim', [RoleClaimController::class, 'claimConfirm'])->name('role.claim.confirm')->middleware('throttle:5,1,schedule_claim');
    Route::get('/{subdomain}/not-me', [RoleClaimController::class, 'claimNotMe'])->name('role.claim.not_me')->middleware('throttle:20,1,schedule_claim');
    Route::post('/{subdomain}/not-me', [RoleClaimController::class, 'claimNotMeSubmit'])->name('role.claim.not_me.submit')->middleware('throttle:5,1,schedule_takedown');
    // Selfhost twin. See the hosted route for why this is not /{subdomain}/subscribe.
    Route::post('/{subdomain}/audience/join', [RoleSubscriberController::class, 'store'])
        ->name('role.audience.join')->middleware(['throttle:5,1,audience_join', 'page_language']);
    // Selfhost twin. See the hosted route for why the embedded form posts somewhere else.
    Route::post('/{subdomain}/audience/embed', [RoleSubscriberController::class, 'storeEmbed'])
        ->name('role.audience.join_embed')->middleware('throttle:5,1,audience_join');
    // Selfhost twin. See the hosted route for why the throttle is prefixed.
    Route::post('/{subdomain}/interest/join', [EventInterestController::class, 'store'])
        ->name('event.interest.join')->middleware(['throttle:5,1,event_interest_join', 'page_language']);
    // Nested under the tenant path so it cannot collide with a schedule whose subdomain
    // happens to be "promo" - selfhost serves every tenant from this same path space.
    // {hash} constrained for the same reason as the hosted twin above.
    Route::get('/{subdomain}/promo/{hash}', [PromotionController::class, 'click'])
        ->where(['hash' => '[A-Za-z0-9+=]+'])
        ->name('promo.click')->middleware('throttle:60,1');
    Route::get('/{subdomain}/guest-add', [EventSubmissionController::class, 'showGuestImport'])->name('event.guest_import');
    Route::get('/{subdomain}/guest-submit', [EventSubmissionController::class, 'showGuestSubmit'])->name('event.guest_submit');
    Route::get('/{subdomain}/guest-submit/google', [EventSubmissionController::class, 'guestSubmitGoogle'])->name('event.guest_submit.google');
    Route::post('/{subdomain}/guest-add', [EventSubmissionController::class, 'guestImport'])->name('event.guest_import.store')->middleware(['throttle:10,1,guest_add', 'page_language']);
    Route::post('/{subdomain}/guest-add/check-email', [EventSubmissionController::class, 'checkEmail'])->name('event.check_email')->middleware(['throttle:10,1,guest_add_email', 'page_language']);
    // Same bucket name as the hosted copy above: this is the selfhost path-based twin, and on
    // selfhost there is no domain group to keep the pools apart in the first place.
    Route::post('/{subdomain}/guest-add/send-code', [RegisteredUserController::class, 'sendVerificationCode'])->name('event.guest_send_code')->middleware(['throttle:5,1,guest_add_code', 'page_language']);
    Route::get('/{subdomain}/booking-request', [BookingRequestController::class, 'showBookingRequest'])->name('event.booking_request');
    Route::post('/{subdomain}/booking-request', [BookingRequestController::class, 'bookingRequest'])->name('event.booking_request.store')->middleware(['throttle:10,1,booking_request', 'page_language']);
    // Appointments (Calendly-style booking). Registered before the /{subdomain}/{slug} catch-all below.
    Route::get('/{subdomain}/book', [AppointmentController::class, 'showBook'])->name('appointments.book');
    Route::get('/{subdomain}/book/{typeSlug}', [AppointmentController::class, 'showBookType'])->name('appointments.book_type');
    Route::get('/{subdomain}/book/{typeSlug}/slots', [AppointmentController::class, 'slots'])->name('appointments.slots')->middleware(['throttle:60,1', 'page_language']);
    Route::post('/{subdomain}/book/{typeSlug}', [AppointmentController::class, 'book'])->name('appointments.book.store')->middleware(['throttle:10,1', 'page_language']);
    Route::post('/{subdomain}/guest-parse', [EventSubmissionController::class, 'guestParse'])->name('event.guest_parse')->middleware(['throttle:10,1', 'page_language']);
    Route::post('/{subdomain}/guest-upload-image', [EventSubmissionController::class, 'guestUploadImage'])->name('event.guest_upload_image')->middleware(['throttle:20,1', 'page_language']);
    Route::get('/{subdomain}/guest-search-youtube', [RoleVideoController::class, 'guestSearchYouTube'])->name('role.guest_search_youtube')->middleware('throttle:20,1');
    Route::post('/{subdomain}/curate-event/{hash}', [EventListingController::class, 'curate'])->name('event.curate');
    Route::post('/{subdomain}/submit-video/{event_hash}', [EventFanContentController::class, 'submitVideo'])->name('event.submit_video')->middleware(['throttle:10,60', 'page_language']);
    Route::post('/{subdomain}/submit-comment/{event_hash}', [EventFanContentController::class, 'submitComment'])->name('event.submit_comment')->middleware(['throttle:20,60,submit_comment', 'page_language']);
    Route::post('/{subdomain}/submit-photo/{event_hash}', [EventFanContentController::class, 'submitPhoto'])->name('event.submit_photo')->middleware(['throttle:10,60,submit_photo', 'page_language']);
    Route::post('/{subdomain}/vote-poll/{event_hash}/{poll_hash}', [EventPollController::class, 'votePoll'])->name('event.vote_poll')->middleware(['throttle:30,60', 'page_language']);
    Route::post('/{subdomain}/suggest-poll-option/{event_hash}/{poll_hash}', [EventPollController::class, 'suggestPollOption'])->name('event.suggest_poll_option')->middleware(['throttle:20,60', 'page_language']);
    Route::post('/{subdomain}/event-password', [RoleGuestController::class, 'checkEventPassword'])->name('event.check_password')->middleware(['throttle:10,5', 'page_language']);
    Route::post('/{subdomain}/promo-code/validate', [PromoCodeController::class, 'validate'])->name('promo_code.validate')->middleware(['throttle:20,1', 'page_language']);
    // Allocated seating, guest side. Mirrors the subdomain block above - the guest routes are
    // registered twice, once per routing mode, and only the path-based copy exists on selfhost.
    Route::get('/{subdomain}/seating/state', [SeatingPickerController::class, 'state'])->name('seating.state')->middleware('throttle:120,1');
    Route::post('/{subdomain}/seating/hold', [SeatingPickerController::class, 'hold'])->name('seating.hold')->middleware('throttle:60,1');
    Route::post('/{subdomain}/checkout', [TicketCheckoutController::class, 'checkout'])->name('event.checkout')->middleware(['throttle:10,1,checkout', 'page_language']);
    Route::post('/{subdomain}/rsvp', [TicketCheckoutController::class, 'rsvp'])->name('event.rsvp')->middleware(['throttle:10,1,rsvp', 'page_language']);
    Route::post('/{subdomain}/waitlist/join', [WaitlistController::class, 'join'])->name('waitlist.join')->middleware(['throttle:10,1', 'page_language']);
    // Selfhost twins of the throttled sale-return routes. See the hosted block.
    Route::get('/{subdomain}/checkout/success/{sale_id}', [TicketCheckoutController::class, 'success'])->name('checkout.success')->middleware(['throttle:100,1,checkout_return', 'page_language']);
    Route::get('/{subdomain}/checkout/cancel/{sale_id}', [TicketCheckoutController::class, 'cancel'])->name('checkout.cancel')->middleware('throttle:100,1,checkout_return');
    Route::get('/{subdomain}/payment/success/{sale_id}', [TicketCheckoutController::class, 'paymentUrlSuccess'])->name('payment_url.success')->middleware('throttle:30,1,payment_url');
    Route::get('/{subdomain}/payment/cancel/{sale_id}', [TicketCheckoutController::class, 'paymentUrlCancel'])->name('payment_url.cancel')->middleware('throttle:30,1,payment_url');
    Route::get('/{subdomain}/gift-cards', [GiftCardController::class, 'showPurchase'])->name('gift_card.purchase')->middleware('page_language');
    Route::post('/{subdomain}/gift-cards', [GiftCardController::class, 'purchase'])->name('gift_card.purchase.store')->middleware(['throttle:10,1', 'page_language']);
    Route::get('/{subdomain}/gift-cards/success/{gift_card_id}', [GiftCardController::class, 'success'])->name('gift_card.success')->middleware(['throttle:100,1', 'page_language']);
    Route::get('/{subdomain}/gift-cards/cancel/{gift_card_id}', [GiftCardController::class, 'cancel'])->name('gift_card.cancel')->middleware(['throttle:100,1', 'page_language']);
    Route::get('/{subdomain}/gift-cards/payment/success/{gift_card_id}', [GiftCardController::class, 'paymentUrlSuccess'])->name('gift_card.payment_url.success')->middleware('throttle:100,1');
    Route::get('/{subdomain}/gift-cards/payment/cancel/{gift_card_id}', [GiftCardController::class, 'paymentUrlCancel'])->name('gift_card.payment_url.cancel')->middleware(['throttle:100,1', 'page_language']);
    Route::post('/{subdomain}/gift-card/validate', [GiftCardController::class, 'validateCode'])->name('gift_card.validate')->middleware(['throttle:20,1', 'page_language']);
    Route::get('/{subdomain}', [RoleGuestController::class, 'viewGuest'])->name('role.view_guest');

    // iCal download for Apple Calendar
    Route::get('/{subdomain}/{slug}/{id}/ical', [FeedController::class, 'downloadIcal'])->where(['id' => '[A-Za-z0-9+=]+']);
    Route::get('/{subdomain}/{slug}/{id}/{date}/ical', [FeedController::class, 'downloadIcal'])->where(['date' => '\d{4}-\d{2}-\d{2}', 'id' => '[A-Za-z0-9+=]+']);
    // Feed subscription endpoints
    Route::get('/{subdomain}/feed/ical', [FeedController::class, 'icalFeed'])->name('feed.ical');
    Route::get('/{subdomain}/feed/rss', [FeedController::class, 'rssFeed'])->name('feed.rss');
    // Carpool
    Route::get('/{subdomain}/carpool/{event_hash}', [CarpoolController::class, 'index'])->name('carpool.index')->middleware('page_language:signed_out');
    Route::get('/{subdomain}/carpool/{event_hash}/{date}', [CarpoolController::class, 'index'])->name('carpool.index_date')->middleware('page_language:signed_out')->where(['date' => '\d{4}-\d{2}-\d{2}']);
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
