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
use App\Http\Controllers\AdminEmailController;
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
use App\Http\Controllers\AdminSetupController;
use App\Http\Controllers\AdminSupportChatController;
use App\Http\Controllers\AdminTranslationController;
use App\Http\Controllers\AdminUsageController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\Api\ApiSettingsController;
use App\Http\Controllers\AppointmentTypeController;
use App\Http\Controllers\AppUpdateController;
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
use App\Http\Controllers\EventAiController;
use App\Http\Controllers\EventbriteController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventFanContentController;
use App\Http\Controllers\EventFaqController;
use App\Http\Controllers\EventFeedController;
use App\Http\Controllers\EventImportController;
use App\Http\Controllers\EventLifecycleController;
use App\Http\Controllers\EventListingController;
use App\Http\Controllers\EventPollController;
use App\Http\Controllers\EventTemplateController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\GiftCardController;
use App\Http\Controllers\GoogleCalendarController;
use App\Http\Controllers\GraphicController;
use App\Http\Controllers\GraphicHeaderController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvoiceNinjaController;
use App\Http\Controllers\MicrosoftCalendarController;
use App\Http\Controllers\NewsletterAbTestController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\NewsletterSegmentController;
use App\Http\Controllers\NewsletterSendController;
use App\Http\Controllers\NewsletterTemplateController;
use App\Http\Controllers\NotificationEmailController;
use App\Http\Controllers\ParticipantBookingController;
use App\Http\Controllers\PaymentGatewayController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PromoterLinkController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\RealtimeController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\RoleAdminController;
use App\Http\Controllers\RoleAiController;
use App\Http\Controllers\RoleCalendarController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RoleFollowController;
use App\Http\Controllers\RoleMailTestController;
use App\Http\Controllers\RoleMergeController;
use App\Http\Controllers\RoleSearchController;
use App\Http\Controllers\RoleSubscriberReviewController;
use App\Http\Controllers\RoleTeamController;
use App\Http\Controllers\RoleTransferController;
use App\Http\Controllers\RoleVerificationController;
use App\Http\Controllers\RoleVideoController;
use App\Http\Controllers\SaleAdminController;
use App\Http\Controllers\SaleImportController;
use App\Http\Controllers\SeatingPlanController;
use App\Http\Controllers\SetupGuideController;
use App\Http\Controllers\SiteAddressController;
use App\Http\Controllers\StripeController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\SupportChatController;
use App\Http\Controllers\TicketHolderController;
use App\Http\Controllers\TicketScanController;
use App\Http\Controllers\VendorMapController;
use App\Http\Controllers\VendorMapLayoutController;
use App\Http\Controllers\VenueMapController;
use App\Http\Controllers\WaitlistController;
use App\Http\Controllers\WebhookSettingsController;
use App\Http\Controllers\YourSiteController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// The signed-in app, one middleware group (auth, verified, app_subdomain, active_day): the
// dashboard, schedules, events, tickets, settings and the platform admin.
// Required by routes/web.php in its place in the route table: see the note there.

// NOTE: '/tickets' is also a legacy WordPress marketing URL that still ranks, but it is
// deliberately NOT redirected. It collides with the authenticated "my tickets" route below, which
// is registered first and wins everywhere, so reclaiming it needs a host-scoped route ahead of
// this group - and that would 301 a signed-in visitor holding an old bookmark away from their own
// tickets, permanently, since browsers cache a 301 indefinitely. Queued mail is exposed too:
// jobs generate URLs from APP_URL (the bare marketing host), which is why ProcessBackupExport
// forces the root to app_url(), so any future route('tickets') in a mailable would silently
// become a marketing redirect. Not worth it for a page averaging position 23. Its www address,
// where nobody's tickets ever lived, is sent to /features/ticketing by RedirectWwwHost.
Route::middleware(['auth', 'verified', 'app_subdomain', 'active_day'])->group(function () {
    Route::get('/event', [EventController::class, 'createDefault'])->name('event.create_default');
    Route::get('/dashboard', [HomeController::class, 'home'])->name('home');
    Route::get('/dashboard/api/calendar-events', [HomeController::class, 'calendarEvents'])->name('home.calendar_events');
    Route::post('/dashboard/config', [HomeController::class, 'saveDashboardConfig'])->name('home.save_config');
    Route::post('/dashboard/federation-prompt/dismiss', [HomeController::class, 'dismissFederationPrompt'])->name('home.federation_prompt_dismiss');
    Route::post('/dashboard/federation-prompt/later', [HomeController::class, 'laterFederationPrompt'])->name('home.federation_prompt_later');
    Route::post('/dashboard/home-schedule-prompt/dismiss', [HomeController::class, 'dismissHomeSchedulePrompt'])->name('home.home_schedule_prompt_dismiss');
    // The address without "/public" (App\Support\SiteAddress): the admin's browser check and the
    // dashboard card's Got it. Here and not under the admin group, whose password re-confirmation
    // would answer the dashboard's background check with a redirect; both ask isAdmin() themselves.
    Route::post('/dashboard/site-address/check', [SiteAddressController::class, 'browserCheck'])->name('site_address.browser_check')->middleware('throttle:20,1,site_address_check');
    Route::post('/dashboard/site-address/dismiss', [SiteAddressController::class, 'dismiss'])->name('site_address.dismiss');
    // The "Your site" card (App\Services\Install\YourSite), here for the same reason; it asks for an
    // admin of a selfhost install itself.
    Route::post('/dashboard/your-site', [YourSiteController::class, 'update'])->name('home.your_site');
    // The update card's "Hide until the next version" (AppUpdateService::hideCardFor()), here for the
    // same reason: the admin middleware's password re-check would answer it with a redirect.
    // AppUpdateController::hideCard() asks can_self_update() itself.
    // And the update an App Update page is watching, asked every two seconds (status()).
    Route::get('/dashboard/app-update/status', [AppUpdateController::class, 'status'])->name('home.app_update_status');
    Route::post('/dashboard/app-update/hide', [AppUpdateController::class, 'hideCard'])->name('home.app_update_hide');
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
    Route::get('/search-roles', [RoleSearchController::class, 'search'])->name('role.search')->middleware('throttle:30,1,role_search');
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
    // Beacon from the first event's form: Save was pressed (EventController::firstEventTried()).
    Route::post('/{subdomain}/first-event-tried', [EventController::class, 'firstEventTried'])->name('event.first_event_tried')->middleware('throttle:30,1');
    Route::get('/{subdomain}/edit-event/{hash}', [EventController::class, 'edit'])->name('event.edit');
    // The FAQ row of the event form (EventFaqController): read only, nothing is saved until the form is.
    Route::get('/{subdomain}/add-event/faq-sources', [EventFaqController::class, 'sources'])->name('event.faq_sources');
    Route::get('/{subdomain}/edit-event/{hash}/faqs', [EventFaqController::class, 'faqs'])->name('event.faqs');
    Route::post('/{subdomain}/edit-event/faq-suggestions', [EventFaqController::class, 'suggestions'])->name('event.faq_suggestions')->middleware('throttle:10,1');
    Route::get('/{subdomain}/clone-event/{hash}', [EventController::class, 'clone'])->name('event.clone');
    Route::post('/{subdomain}/save-as-template/{hash}', [EventTemplateController::class, 'store'])->name('event_template.store');
    Route::get('/{subdomain}/templates/{hash}/apply', [EventTemplateController::class, 'apply'])->name('event_template.apply');
    Route::put('/{subdomain}/templates/{hash}', [EventTemplateController::class, 'update'])->name('event_template.update');
    Route::delete('/{subdomain}/templates/{hash}', [EventTemplateController::class, 'destroy'])->name('event_template.destroy');
    Route::delete('/{subdomain}/delete-event/{hash}', [EventLifecycleController::class, 'delete'])->name('event.delete');
    Route::put('/{subdomain}/update-event/{hash}', [EventController::class, 'update'])->name('event.update');
    Route::post('/{subdomain}/cancel-event/{hash}', [EventLifecycleController::class, 'cancel'])->name('event.cancel');
    Route::post('/{subdomain}/restore-event/{hash}', [EventLifecycleController::class, 'restore'])->name('event.restore');
    Route::post('/{subdomain}/notify-preview/{hash}', [EventController::class, 'notifyPreview'])->name('event.notify_preview');
    Route::delete('/{subdomain}/delete-event-image', [EventController::class, 'deleteImage'])->name('event.delete_image');
    Route::get('/{subdomain}/events-graphic', [GraphicController::class, 'generateGraphic'])->name('event.generate_graphic');
    Route::get('/{subdomain}/events-graphic/data', [GraphicController::class, 'generateGraphicData'])->name('event.generate_graphic_data');
    // The page asks by POST: a built header does not fit an address.
    Route::post('/{subdomain}/events-graphic/data', [GraphicController::class, 'generateGraphicData'])->name('event.preview_graphic');
    Route::post('/{subdomain}/events-graphic/header/draw', [GraphicHeaderController::class, 'draw'])->name('event.graphic_header_draw');
    Route::get('/{subdomain}/events-graphic/header/logos', [GraphicHeaderController::class, 'logos'])->name('event.graphic_header_logos');
    Route::post('/{subdomain}/events-graphic/header/pictures', [GraphicHeaderController::class, 'addPicture'])->name('event.graphic_header_pictures');
    Route::get('/{subdomain}/events-graphic/events', [GraphicController::class, 'graphicEvents'])->name('event.graphic_events');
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
    Route::post('/{subdomain}/requests/accept-event/{hash}', [EventListingController::class, 'accept'])->name('event.accept');
    Route::post('/{subdomain}/requests/decline-event/{hash}', [EventListingController::class, 'decline'])->name('event.decline');
    Route::post('/{subdomain}/give-access/{hash}/{schedule_hash}', [EventListingController::class, 'giveAccess'])->name('event.give_access');
    Route::post('/{subdomain}/requests/accept-all', [EventListingController::class, 'acceptAll'])->name('event.accept_all');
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
    // Remove from past events: the ticked participants off this schedule's own events that are
    // over (PastEventRemoval). The count is what its confirm dialog says; neither is a GET.
    Route::post('/{subdomain}/participants/remove-past/count', [ParticipantBookingController::class, 'removePastCount'])->name('participant_booking.remove_past_count')->middleware('throttle:60,1,participant_booking_remove_past_count');
    Route::post('/{subdomain}/participants/remove-past', [ParticipantBookingController::class, 'removePast'])->name('participant_booking.remove_past')->middleware('throttle:10,1,participant_booking_remove_past');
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
    Route::post('/{subdomain}/publish-event/{hash}', [EventLifecycleController::class, 'publish'])->name('event.publish');
    Route::post('/{subdomain}/preview-link', [RoleController::class, 'previewLink'])->name('role.preview_link');
    Route::get('/{subdomain}/followers/qr-code', [RoleFollowController::class, 'qrCode'])->name('role.qr_code');
    Route::delete('/{subdomain}/subscribers/{hash}', [RoleSubscriberReviewController::class, 'remove'])
        ->name('role.subscribers.remove')->where('hash', '[A-Za-z0-9+=]+');
    // Reviewing sign-ups before anybody is mailed (issue #144). Paths of their own, outside
    // /subscribers/{hash}, whose pattern would take "held" for a subscriber.
    Route::post('/{subdomain}/subscribers/{hash}/approve', [RoleSubscriberReviewController::class, 'approve'])
        ->name('role.subscribers.approve')->where('hash', '[A-Za-z0-9+=]+');
    Route::delete('/{subdomain}/subscribers-held', [RoleSubscriberReviewController::class, 'deleteHeld'])->name('role.subscribers.delete_held');
    Route::delete('/{subdomain}/subscribers-unconfirmed', [RoleSubscriberReviewController::class, 'deleteUnconfirmed'])->name('role.subscribers.delete_unconfirmed');
    Route::post('/{subdomain}/subscribers-review', [RoleSubscriberReviewController::class, 'saveSettings'])->name('role.subscribers.review_settings');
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
    Route::delete('/{subdomain}/uncurate-event/{hash}', [EventListingController::class, 'uncurate'])->name('event.uncurate');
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
    Route::post('/{subdomain}/generate-flyer', [EventAiController::class, 'generateFlyer'])->name('event.generate_flyer');
    Route::get('/{subdomain}/generate-flyer/{requestId}', [EventAiController::class, 'pollFlyer'])->name('event.poll_flyer');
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
    Route::post('/{subdomain}/generate-event-details', [EventAiController::class, 'generateEventDetails'])->name('event.generate_event_details');
    Route::post('/{subdomain}/get-event-details-prompt', [EventAiController::class, 'getEventDetailsPrompt'])->name('event.get_event_details_prompt');
    Route::post('/{subdomain}/test-import', [RoleController::class, 'testImport'])->name('role.test_import');
    Route::post('/{subdomain}/update-all-categories', [RoleController::class, 'updateAllCategories'])->name('role.update_all_categories');
    Route::post('/{subdomain}/update-all-slugs', [RoleController::class, 'updateAllSlugs'])->name('role.update_all_slugs');
    // Throttled: each search costs 100 of the install's 10,000 daily YouTube quota units.
    Route::get('/{subdomain}/search-youtube', [RoleVideoController::class, 'searchYouTube'])->name('role.search_youtube')->middleware('throttle:60,1');
    Route::get('/{subdomain}/match-videos', [RoleVideoController::class, 'getTalentRolesWithoutVideos'])->name('role.talent_roles_without_videos');
    Route::post('/{subdomain}/save-video', [RoleVideoController::class, 'saveVideo'])->name('role.save_video');
    Route::post('/{subdomain}/save-videos', [RoleVideoController::class, 'saveVideos'])->name('role.save_videos');
    Route::post('/{subdomain}/restore-video-act', [RoleVideoController::class, 'restoreVideoAct'])->name('role.restore_video_act');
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
        Route::post('/admin/app-update/run', [AppUpdateController::class, 'run'])->name('admin.app_update.run');
        // Tighter than the group's 30/min: unauthenticated GitHub allows 60 calls an hour for
        // the whole install, and this button and its twin in Settings (app.update.check) are the
        // only two that spend that budget on demand.
        Route::post('/admin/app-update/check', [AppUpdateController::class, 'check'])
            ->name('admin.app_update.check')
            ->middleware('throttle:5,1');
        // How a selfhost install sends email. Registered everywhere and 404'd in the controller on
        // the hosted service and the nexus, as App Update is.
        Route::get('/admin/email', [AdminEmailController::class, 'show'])->name('admin.email');
        Route::post('/admin/email', [AdminEmailController::class, 'save'])->name('admin.email.save');
        Route::post('/admin/email/test', [AdminEmailController::class, 'test'])->name('admin.email.test');
        Route::post('/admin/email/forget', [AdminEmailController::class, 'forget'])->name('admin.email.forget');
        Route::get('/admin/settings', [AdminSettingsController::class, 'settings'])->name('admin.settings');
        Route::post('/admin/settings', [AdminSettingsController::class, 'updateSettings'])->name('admin.settings.update');
        // Own endpoint, not admin.settings.update: cards sharing that action have to carry
        // each other's values through as hidden inputs, and a miss silently wipes settings.
        Route::post('/admin/settings/monetization', [AdminSettingsController::class, 'updateAdsSettings'])->name('admin.settings.update_ads');
        Route::post('/admin/settings/accommodation', [AdminSettingsController::class, 'updateStay22Settings'])->name('admin.settings.update_stay22');
        Route::post('/admin/settings/home-quotes', [AdminSettingsController::class, 'updateHomeQuotes'])->name('admin.settings.update_home_quotes');
        Route::post('/admin/settings/describe-it', [AdminSettingsController::class, 'updateDescribeIt'])->name('admin.settings.update_describe_it');
        Route::post('/admin/settings/currency', [AdminSettingsController::class, 'updateCurrencySettings'])->name('admin.settings.update_currency');
        Route::post('/admin/settings/home-schedule', [AdminSettingsController::class, 'updateHomeSchedule'])->name('admin.settings.update_home_schedule');
        Route::post('/admin/settings/site-address', [SiteAddressController::class, 'update'])->name('admin.settings.update_site_address');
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
        // What people asked us to set up from the homepage. Nexus only, as above.
        Route::get('/admin/setups', [AdminSetupController::class, 'index'])->name('admin.setups');
        Route::post('/admin/setups/{hash}/decide', [AdminSetupController::class, 'decide'])->name('admin.setups.decide');
        Route::post('/admin/setups/topics/{topic}', [AdminSetupController::class, 'topic'])->name('admin.setups.topic');
        Route::post('/admin/setups/topics/{topic}/tell', [AdminSetupController::class, 'tell'])->name('admin.setups.tell');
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

        // Support chat for selfhost admins (App\Services\Support\SelfhostSupport): the admin's own
        // thread with Event Schedule. Registered on every install and 404 at runtime unless
        // SelfhostSupport::offeredTo(): never on hosted or the nexus, and never while
        // SELFHOST_SUPPORT_CHAT is off. Reading the thread is a GET; marking it read is a POST.
        Route::get('/admin/support-chat', [AdminSupportChatController::class, 'index'])->name('admin.selfhost_support');
        Route::get('/admin/support-chat/thread', [AdminSupportChatController::class, 'thread'])->name('admin.selfhost_support.thread');
        Route::post('/admin/support-chat/read', [AdminSupportChatController::class, 'read'])->name('admin.selfhost_support.read');
        Route::get('/admin/support-chat/preview', [AdminSupportChatController::class, 'preview'])->name('admin.selfhost_support.preview');
        Route::post('/admin/support-chat/messages', [AdminSupportChatController::class, 'send'])->name('admin.selfhost_support.send');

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
            Route::post('/admin/support/{id}/block-install', [SupportChatController::class, 'adminBlockInstall'])->name('admin.support.block_install');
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
