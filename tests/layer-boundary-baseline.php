<?php

/*
 * Files below the controllers (app/Actions, app/Services, app/Queries, app/View, app/Models) that
 * reach for the request, the session or a response, with how many uses each had when the A1
 * ratchet began. A listed count may only fall, and when it falls the entry is lowered in the same
 * change; see tests/Unit/LayerBoundaryTest.php. A use is moved up to its door: the controller or a
 * FormRequest reads the request, the session and the old input and hands what it read down; the
 * controller builds the redirect or the JSON answer from what the Action returns.
 *
 * Seeded 2026-12-20 on main at a5b0ee60c (docs/REFACTOR_PLAN.md, A1; lane Q). Every entry is "not
 * moved yet" unless its line says otherwise. Never raise a number or add an entry without a comment
 * on its line saying why. ARCH_BASELINE_WRITE=1 only ever lowers numbers and drops entries at zero.
 */

return [
    'app/Actions/Accounts/RegisterUser.php' => 11,
    'app/Actions/Events/Save/EventFields.php' => 1,
    'app/Actions/Events/Save/FaqRows.php' => 2,
    'app/Actions/Events/SaveEventInput.php' => 1,
    'app/Models/PageView.php' => 3,
    'app/Models/Sale.php' => 1,
    'app/Models/User.php' => 2,
    'app/Services/Accounts/GuestAccountService.php' => 16,
    'app/Services/Accounts/SocialLoginUtils.php' => 3,
    'app/Services/Admin/AuditService.php' => 2,
    'app/Services/Analytics/AnalyticsService.php' => 1,
    'app/Services/Analytics/GuestFunnel.php' => 5,
    'app/Services/Analytics/RequestFormFunnel.php' => 1,
    'app/Services/AppUpdateService.php' => 2,
    'app/Services/Appointments/AppointmentBookingFlow.php' => 4,
    'app/Services/Calendars/GoogleCalendarService.php' => 1,
    'app/Services/Calendars/MicrosoftCalendarService.php' => 1,
    'app/Services/Dashboard/SetupGuide.php' => 18,
    'app/Services/Docs/HelpUtils.php' => 7,
    'app/Services/Events/Api/ExternalIds.php' => 7,
    'app/Services/Events/EventTranslationEdits.php' => 1,
    'app/Services/Events/FlyerHandoff.php' => 2,
    'app/Services/Events/Occurrences.php' => 1,
    'app/Services/Events/ToolHandoff.php' => 10,
    'app/Services/Feeds/FeedEventWriter.php' => 1,
    'app/Services/Growth/ActiveDays.php' => 1,
    'app/Services/GuestPages/Aurora.php' => 1,
    'app/Services/Imports/ImportRun.php' => 8,
    'app/Services/Marketing/SeoUtils.php' => 2,
    'app/Services/Messaging/WhatsAppService.php' => 1,
    'app/Services/Payments/Gateways/InvoiceNinjaGateway.php' => 5,
    'app/Services/Payments/Gateways/PayPalGateway.php' => 15,
    'app/Services/Payments/Gateways/PayfastGateway.php' => 11,
    'app/Services/Payments/Gateways/PaymentUrlGateway.php' => 1,
    'app/Services/Payments/Gateways/RazorpayGateway.php' => 12,
    'app/Services/Payments/Gateways/StripeGateway.php' => 2,
    'app/Services/Payments/PaymentGatewayDriver.php' => 20,
    'app/Services/Promotions/AdsService.php' => 4,
    'app/Services/Promotions/PromotionService.php' => 1,
    'app/Services/Promotions/Stay22Service.php' => 1,
    'app/Services/Realtime/RealtimeDashboard.php' => 1,
    'app/Services/Realtime/ScheduleActivity.php' => 3,
    'app/Services/Realtime/ScheduleRealtime.php' => 2,
    'app/Services/Seating/SeatHoldService.php' => 1,
    'app/Services/Ticketing/EventSelling.php' => 1,
    'app/Services/Ticketing/PromoterLinks.php' => 4,
    'app/Services/Ticketing/TicketPresets.php' => 5,
    'app/Services/Wallet/GoogleWalletService.php' => 1,
    'app/View/Events/AgendaEditor.php' => 1,
    'app/View/Events/FaqEditor.php' => 1,
    'app/View/Events/SponsorsEditor.php' => 1,
    'app/View/Schedules/CategoriesEditor.php' => 1,
    'app/View/Schedules/CustomFieldsEditor.php' => 1,
    'app/View/Schedules/CustomLabelsEditor.php' => 1,
];
