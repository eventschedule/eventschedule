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
 * moved yet" unless the line above it says otherwise. Never raise a number or add an entry without a comment
 * on its line saying why. ARCH_BASELINE_WRITE=1 only ever lowers numbers and drops entries at zero.
 */

return [
    // Stays: the named constructor that takes a request apart for the save; nothing else there sees one.
    'app/Actions/Events/Save/EventFields.php' => 1,
    // Stays: the same for the save's input, which the form requests, the API and the importers call.
    'app/Actions/Events/SaveEventInput.php' => 1,
    // Stays: isSuspiciousRequest() and clientIp() read a request's headers for the doors and app/Support; no rule below asks them.
    'app/Models/PageView.php' => 2,
    // Stays: a log line carries the address and the agent of the request it is written in, whichever of some 200 callers writes it.
    'app/Services/Admin/AuditService.php' => 2,
    // Stays: the schedule whose page is open decides the zone, and some 30 views and mails ask with the event alone.
    'app/Services/Events/Occurrences.php' => 1,
    // Stays: the canonical address and the hosts of the page being rendered, asked by the layout and the views only.
    'app/Services/Marketing/SeoUtils.php' => 2,
    'app/Services/Payments/Gateways/InvoiceNinjaGateway.php' => 5,
    'app/Services/Payments/Gateways/PayPalGateway.php' => 15,
    'app/Services/Payments/Gateways/PayfastGateway.php' => 11,
    'app/Services/Payments/Gateways/PaymentUrlGateway.php' => 1,
    'app/Services/Payments/Gateways/RazorpayGateway.php' => 12,
    'app/Services/Payments/Gateways/StripeGateway.php' => 2,
    'app/Services/Payments/PaymentGatewayDriver.php' => 20,
];
