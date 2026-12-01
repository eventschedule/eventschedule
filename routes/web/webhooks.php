<?php

use App\Http\Controllers\AppController;
use App\Http\Controllers\BoostPartnerSettingsController;
use App\Http\Controllers\GoogleCalendarWebhookController;
use App\Http\Controllers\InvoiceNinjaController;
use App\Http\Controllers\MetaAdsWebhookController;
use App\Http\Controllers\MicrosoftCalendarWebhookController;
use App\Http\Controllers\PaymentGatewayController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\StripeController;
use App\Http\Controllers\SubscriptionWebhookController;
use App\Http\Controllers\TicketCheckoutController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

// Payment, calendar, Meta and WhatsApp webhooks, and the two HTTP cron endpoints.
// Required by routes/web.php in its place in the route table: see the note there.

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
