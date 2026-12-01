<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\EmbedScriptController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\GiftCardController;
use App\Http\Controllers\InstallmentController;
use App\Http\Controllers\TicketCheckoutController;
use App\Http\Controllers\TicketHolderController;
use App\Http\Controllers\TicketPassController;
use Illuminate\Support\Facades\Route;

// embed.js, and the pages a buyer or guest opens by a secret: tickets, appointments, passes,
// gift cards, installments and feedback.
// Required by routes/web.php in its place in the route table: see the note there.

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
