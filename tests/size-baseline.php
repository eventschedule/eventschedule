<?php

/*
 * Methods longer than CodeSizeBudgetTest::LIMIT (150 lines) that existed when the budget began,
 * with their length that day. A listed method may only shrink; see tests/Unit/CodeSizeBudgetTest.php.
 *
 * Seeded 2026-11-28 at 77e7016c3 (docs/REFACTOR_PLAN.md, S0.3). Never raise a number or add an
 * entry without a comment on its line saying why. SIZE_BASELINE_WRITE=1 only ever lowers numbers
 * and drops entries that fit under the limit.
 */

return [
    'App\\Services\\Events\\Api\\EventApiData::toApiData' => 176, // P-B: Event::toApiData() moved whole out of the model (not budgeted there), not new code
    'App\\Observers\\RoleObserver::normalizeAndGeocode' => 157, // P-B (P16): Role::boot()'s first saving closure, moved whole into its own observer method as rule 5(f) requires (never split one closure across methods), not new code
    'App\\Observers\\EventObserver::saving' => 258, // P-B (P16): Event::boot()'s saving closure, moved whole into its observer method as rule 5(f) requires (never split one closure across methods), not new code
    'App\\Actions\\Schedules\\UpdateSchedule\\SaveCustomFields::handle' => 158, // S2.3(a): a section of update(), moved out verbatim; S2.3(b) made it a step, +4 for the notices it returns instead of appending
    'App\\Services\\Schedules\\ScheduleSaveGuard::apply' => 166, // S2.2: the prelude of RoleController::update() (1431), moved verbatim, not new code
    'App\\Actions\\Schedules\\Guest\\ResolveGuestPage::event' => 248, // S2.5(b): RoleController::resolveGuestEvent() (254), the address ladder of viewGuest(), moved verbatim but for its five answers, which are outcome values now, not new code
    'App\\Actions\\Events\\SubmitBookingRequest::handle' => 161, // Stage 4 (events): the second half of EventSubmissionController::bookingRequest() (340), moved as it was, not new code
    'App\\Actions\\Accounts\\RegisterUser::handle' => 200, // S1.5: the second half of RegisteredUserController::store() (372), moved verbatim, not new code
    'App\\Services\\Ticketing\\Checkout\\PriceLeg::priceSaleLeg' => 388,
    'App\\Http\\Controllers\\AdminBoostController::boost' => 252,
    'App\\Http\\Controllers\\Traits\\AdminReportPeriods::getTrendData' => 203,
    'App\\Http\\Controllers\\AdminQueueController::queue' => 158,
    'App\\Http\\Controllers\\AdminRevenueController::revenue' => 231,
    'App\\Http\\Controllers\\AdminScheduleController::schedules' => 189,
    'App\\Http\\Controllers\\AdminSettingsController::settings' => 153,
    'App\\Http\\Controllers\\AdminSettingsController::updateSettings' => 158,
    'App\\Http\\Controllers\\AdminUsageController::usage' => 270,
    'App\\Http\\Controllers\\AdminUserController::users' => 229,
    'App\\Http\\Controllers\\AnalyticsController::index' => 436,
    'App\\Http\\Controllers\\Api\\ApiEventController::applyUpdate' => 453,
    'App\\Http\\Controllers\\Api\\ApiEventController::store' => 326,
    'App\\Http\\Controllers\\Api\\ApiSaleController::store' => 203,
    'App\\Http\\Controllers\\Api\\ApiSaleController::update' => 175,
    'App\\Http\\Controllers\\Api\\ApiScheduleController::destroy' => 171,
    'App\\Http\\Controllers\\AppController::translateData' => 650,
    'App\\Http\\Controllers\\Auth\\RegisteredUserController::sendVerificationCode' => 151,
    'App\\Http\\Controllers\\Auth\\RegisteredUserController::store' => 178,
    'App\\Http\\Controllers\\Auth\\SocialAuthController::handleLoginCallback' => 216,
    'App\\Http\\Controllers\\BoostController::createPaymentIntent' => 151,
    'App\\Http\\Controllers\\BoostController::store' => 331,
    'App\\Http\\Controllers\\BoxOfficeController::reportData' => 181,
    'App\\Http\\Controllers\\CheckInController::stats' => 172,
    'App\\Http\\Controllers\\EventSubmissionController::bookingRequest' => 214,
    'App\\Http\\Controllers\\EventController::create' => 303,
    'App\\Http\\Controllers\\EventSubmissionController::guestImport' => 160,
    'App\\Http\\Controllers\\EventFanContentController::photoGallery' => 218,
    'App\\Http\\Controllers\\EventController::store' => 177,
    'App\\Http\\Controllers\\EventController::update' => 176,
    'App\\Http\\Controllers\\EventbriteController::connect' => 152,
    'App\\Http\\Controllers\\EventbriteController::import' => 155,
    'App\\Http\\Controllers\\GraphicController::generateGraphicData' => 207,
    'App\\Http\\Controllers\\HomeController::home' => 277,
    'App\\Http\\Controllers\\HomeController::processPendingFanContent' => 156,
    'App\\Http\\Controllers\\InstallmentController::pay' => 158,
    'App\\Http\\Controllers\\InvoiceNinjaController::eventPurchaseWebhook' => 198,
    'App\\Http\\Controllers\\NewsletterAbTestController::sendAbTest' => 205,
    'App\\Http\\Controllers\\ProfileController::destroy' => 253,
    'App\\Http\\Controllers\\PromotionController::store' => 219,
    'App\\Http\\Controllers\\RoleController::create' => 172,
    'App\\Http\\Controllers\\RoleController::delete' => 258,
    'App\\Http\\Controllers\\RoleController::edit' => 225,
    'App\\Http\\Controllers\\RoleController::mergeVenuesGroup' => 157,
    'App\\Http\\Controllers\\RoleController::performMerge' => 323,
    'App\\Http\\Controllers\\RoleController::store' => 346,
    'App\\Http\\Controllers\\RoleController::storeMember' => 157,
    'App\\Http\\Controllers\\RoleController::viewGuest' => 258, // S2.5(b): +5 that read the resolved GuestAddress into the names the view data uses
    'App\\Http\\Controllers\\SaleAdminController::exportSales' => 200,
    'App\\Http\\Controllers\\SaleAdminController::handleAction' => 202,
    'App\\Http\\Controllers\\SaleImportController::importAttendeesStore' => 205,
    'App\\Http\\Controllers\\StripeController::webhook' => 218,
    'App\\Http\\Controllers\\SubscriptionController::store' => 166,
    'App\\Http\\Controllers\\Traits\\CalendarDataTrait::calendarEventToVueArray' => 198,
    'App\\Http\\Controllers\\WhatsAppWebhookController::handle' => 188,
    'App\\Http\\Requests\\RoleUpdateRequest::rules' => 265,
    'App\\Actions\\Events\\SaveEvent::handle' => 296, // S2.7(b): SaveEvent (293) moved verbatim; +3 lines read the input into the old parameter names
    'App\\Actions\\Events\\Save\\ResolveVenue::handle' => 174, // S2.7(a), a step since S2.7(b)2: the venue section of saveEvent() (2149), moved out verbatim, not new code
    'App\\Actions\\Events\\Save\\SyncListings::handle' => 266, // S2.7(a), a step since S2.7(b)5: the schedules and curators section of saveEvent() (2149), moved out verbatim, not new code
    'App\\Actions\\Events\\Save\\SyncTicketSetup::syncTickets' => 340, // S2.7(a), in the ticket collaborator since S2.7(b)4: the ticket types section of saveEvent() (2149), moved out verbatim, not new code
    'App\\Services\\AdminAlertService::items' => 338,
    'App\\Services\\AnalyticsService::getCheckinStats' => 197,
    'App\\Services\\AppointmentService::reschedule' => 183,
    'App\\Services\\BackupService::exportRole' => 164,
    'App\\Services\\BackupService::importEvent' => 155,
    'App\\Services\\BackupService::importRole' => 205,
    'App\\Services\\BackupService::importSchedule' => 523,
    'App\\Services\\BackupService::importSeatingStructure' => 159,
    'App\\Services\\BoostPartnerService::edit' => 156,
    'App\\Services\\CalDAVService::syncFromCalDAV' => 224,
    'App\\Services\\Dashboard\\NextSteps::items' => 390, // moved from HomeController::getNextStepItems (S1.3)
    'App\\Services\\Dashboard\\PendingActions::items' => 278, // moved from HomeController::getPendingActionItems (S1.3)
    'App\\Services\\DemoService::createDemoTalents' => 251,
    'App\\Services\\DemoService::createDemoVenues' => 241,
    'App\\Services\\DemoService::createFollowedSchedules' => 346,
    'App\\Services\\DemoService::getEventTemplates' => 1026,
    'App\\Services\\GoogleCalendarService::syncFromGoogleCalendar' => 199,
    'App\\Services\\GrowthExportService::build' => 268,
    'App\\Services\\GrowthExportService::funnelData' => 253,
    'App\\Services\\GrowthExportService::scheduleRows' => 319,
    'App\\Services\\InstallmentService::settle' => 220,
    'App\\Services\\Marketing\\ComparisonData::for' => 4749,
    'App\\Services\\Marketing\\DocSearchIndex::entries' => 840, // moved from MarketingController::getDocSearchIndex (S1.1); +1 for the vendor map's Saved layouts section: CLAUDE.md lists every doc section here, and the list is data, one row a section
    'App\\Services\\Marketing\\ReplacementData::for' => 1234,
    'App\\Services\\MicrosoftCalendarService::syncFromMicrosoftCalendar' => 199,
    'App\\Services\\NewsletterService::send' => 178,
    'App\\Services\\PassRedemptionService::redeem' => 235,
    'App\\Services\\Payments\\Gateways\\PayfastGateway::handleWebhook' => 178,
    'App\\Services\\Payments\\Gateways\\PayfastGateway::startCheckout' => 153,
    'App\\Services\\RealtimeDashboard::expanded' => 153,
    'App\\Services\\RealtimeSoFar::periodSeries' => 153,
    'App\\Services\\SaleRefundService::claim' => 164,
    'App\\Services\\SaleSettlementService::settle' => 176,
    'App\\Services\\ScheduleTransferService::accept' => 202,
    'App\\Services\\SeatingStructureService::save' => 170,
    'App\\View\\Sales\\FeedbackTab::load' => 199, // Stage 4: SaleAdminController::getFeedbackData() as a page view-model, not new code
];
