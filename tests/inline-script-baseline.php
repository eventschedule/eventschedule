<?php

/*
 * Inline scripts in resources/views longer than InlineScriptBudgetTest::LIMIT (200 lines) when that
 * budget began, by view, with the length the view's one long script may not exceed. A listed script
 * may only shrink, and a listed view may hold no second one; see tests/Unit/InlineScriptBudgetTest.php.
 * A page's script belongs in a Vite module under resources/js/pages/, its server values in one data
 * island printed where the script was (docs/REFACTOR_PLAN.md: the stage-A recipe of F1, and the
 * Campaign Log rows of lane I).
 *
 * Seeded 2026-12-10 on main at 1fb3ad809. Every entry is "not moved yet" unless its line says
 * otherwise. Never raise a number or add an entry without a comment on its line saying why.
 * SIZE_BASELINE_WRITE=1 only ever lowers numbers and drops entries that fit under the limit.
 */

return [
    'resources/views/admin/dashboard/_cards-script.blade.php' => 352,
    'resources/views/admin/realtime/_script.blade.php' => 1315,
    'resources/views/admin/support.blade.php' => 337,
    'resources/views/admin/translations/index.blade.php' => 442,
    'resources/views/admin/translations/suggestions.blade.php' => 315,
    'resources/views/admin/users.blade.php' => 330,
    'resources/views/analytics/_realtime-script.blade.php' => 671,
    'resources/views/analytics/_script.blade.php' => 541,
    'resources/views/appointments/book-type.blade.php' => 469,
    'resources/views/auth/register.blade.php' => 1730,
    'resources/views/boost/create-advanced.blade.php' => 346,
    'resources/views/boost/create.blade.php' => 235,
    'resources/views/components/ai-generate-modal.blade.php' => 562,
    'resources/views/components/embed-modal.blade.php' => 261,
    'resources/views/event/edit.blade.php' => 249, // the event form's data island (window.EventEditConfig), values not code: lane B2 shrinks it as stage B gives each section's values to its component
    'resources/views/event/import-eventbrite.blade.php' => 202,
    'resources/views/event/partials/booking-request-script.blade.php' => 690,
    'resources/views/event/partials/guest-submit-script.blade.php' => 1244,
    'resources/views/event/rsvp.blade.php' => 272,
    'resources/views/event/scan-agenda.blade.php' => 690,
    'resources/views/event/tickets.blade.php' => 1315,
    'resources/views/marketing/demos.blade.php' => 596,
    'resources/views/marketing/docs/index.blade.php' => 562,
    'resources/views/marketing/features.blade.php' => 486,
    'resources/views/marketing/index.blade.php' => 263,
    'resources/views/marketing/pricing.blade.php' => 373,
    'resources/views/marketing/saas.blade.php' => 301,
    'resources/views/marketing/selfhost.blade.php' => 479,
    'resources/views/marketing/use-cases.blade.php' => 777,
    'resources/views/newsletter/import.blade.php' => 314,
    'resources/views/partials/embed-frame.blade.php' => 244,
    'resources/views/partials/follow-consent-modal.blade.php' => 439,
    'resources/views/partials/form-kit-script.blade.php' => 290,
    'resources/views/partials/gallery-editor.blade.php' => 998,
    'resources/views/partials/guest-cart.blade.php' => 375,
    'resources/views/partials/lightbox.blade.php' => 526,
    'resources/views/partials/realtime-beacon.blade.php' => 213,
    'resources/views/partials/request-form-kit.blade.php' => 608,
    'resources/views/partials/support-chat-widget.blade.php' => 205,
    'resources/views/partials/support-presence.blade.php' => 300,
    'resources/views/profile/edit.blade.php' => 273,
    'resources/views/profile/partials/backup-restore-form.blade.php' => 306,
    'resources/views/profile/partials/update-profile-information-form.blade.php' => 277,
    'resources/views/role/edit.blade.php' => 266, // the schedule form's data island (window.RoleEditConfig), values not code: its stage B gives them to the components
    'resources/views/role/index.blade.php' => 207,
    'resources/views/role/partials/appointment-editor.blade.php' => 268,
    'resources/views/role/participant-booking.blade.php' => 460,
    'resources/views/ticket/import_attendees.blade.php' => 514,
    'resources/views/ticket/sales.blade.php' => 689,
    'resources/views/ticket/scan.blade.php' => 524,
];
