<?php

/*
 * N+1 queries the suite already knows about (tests/Support/QueryGuard.php).
 *
 * A key is `rule|file that asked|what it asked for`:
 *  - lazy:   an Eloquent relation lazy loaded on two or more models of one result
 *  - repeat: the same SELECT more than QueryGuard::REPEAT_LIMIT times in one request, job or command
 *
 * A finding whose key is not here fails the test that ran it. This list only shrinks: fix an entry
 * and take it off (CI fails a push that changed the file an entry names when no test hits it any
 * more). The value says why. "baseline YYYY-MM-DD" means it was here when the guard arrived and
 * nobody has looked yet; an entry added on purpose says in a sentence why it cannot be one query.
 */

return [
    'lazy|app/Traits/RoleBillable.php|App\\Models\\Role::subscriptions|-' => 'outside a request only, and back after c6ea198ce took it off: FreePlanLimitsTest no longer needs it (EventSelling::planRole()), but UserEventRightsCharacterizationTest and ScanListingRightsTest ask EventRights::canEditEvent() and canScanEvent() directly of an event on two schedules, and those read each schedule\'s plan lazily (to be fixed, then this entry goes)',
];
