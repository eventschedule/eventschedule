<?php

use App\Http\Controllers\EventInterestController;
use App\Http\Controllers\EventSubmissionController;
use App\Http\Controllers\GraphicController;
use App\Http\Controllers\NewsletterTrackingController;
use App\Http\Controllers\NotificationEmailController;
use App\Http\Controllers\RoleSubscriberController;
use App\Http\Controllers\RoleTransferController;
use App\Http\Controllers\RoleUnsubscribeController;
use App\Services\Graphics\GraphicLink;
use Illuminate\Support\Facades\Route;

// Links people open from mail (unsubscribing, newsletter tracking, audience and notification
// address confirmations, a schedule handover), and the Events graphic at its public address.
// Required by routes/web.php in its place in the route table: see the note there.

Route::get('/unsubscribe', [RoleUnsubscribeController::class, 'showUnsubscribe'])->name('role.show_unsubscribe');
Route::post('/unsubscribe', [RoleUnsubscribeController::class, 'unsubscribe'])->name('role.unsubscribe')->middleware('throttle:2,2');
// RFC 8058 one-click, signed (UnsubscribeLinks::roleUnsubscribeOneClickUrl). CSRF-exempt in bootstrap/app.php.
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
// the /nl/* block above. 'sub' is reserved in Subdomains::cleanSubdomain() so no schedule can shadow it.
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
// the claim credential from the session, never from the request - see SubscriberAccount::claim().
Route::get('/sub/done', [RoleSubscriberController::class, 'confirmed'])->name('subscriber.confirmed')->middleware('app_subdomain');
// The sign-up's challenge on its own page, framed by a schedule on a custom domain (partials/turnstile-lazy).
Route::get('/sub/challenge', [RoleSubscriberController::class, 'challengeFrame'])->name('turnstile.frame');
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
// Subdomains::generateSubdomain()'s reserved list stops one ever being auto-assigned.
//
// The GET is public because the invitee may have no account yet; the token identifies the
// offer but never authorises it, so accepting is auth-gated and additionally requires being
// signed in as the address the offer was sent to.
Route::get('/schedule-transfer/{token}', [RoleTransferController::class, 'showTransfer'])->name('role.transfer.show')->middleware('throttle:20,1');
Route::post('/schedule-transfer/{token}/accept', [RoleTransferController::class, 'acceptTransfer'])->name('role.transfer.accept')->middleware(['auth', 'verified', 'throttle:10,1']);
Route::post('/schedule-transfer/{token}/decline', [RoleTransferController::class, 'declineTransfer'])->name('role.transfer.decline')->middleware(['auth', 'verified', 'throttle:10,1']);
