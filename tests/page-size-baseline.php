<?php

/*
 * App views (resources/views outside marketing/) longer than PageSizeBudgetTest::LIMIT (1,500 lines)
 * when that budget began, with their length that day. A listed view may only shrink; see
 * tests/Unit/PageSizeBudgetTest.php.
 *
 * Seeded 2026-12-20 on main at a5b0ee60c and re-measured at f32f8aade, where event/show-guest and
 * role/edit had grown before the budget landed (docs/REFACTOR_PLAN.md, P-C; lane Q). Every entry is "not
 * divided yet" unless its line says otherwise. Never raise a number or add an entry without a
 * comment on its line saying why. SIZE_BASELINE_WRITE=1 only ever lowers numbers and drops entries
 * that fit under the limit.
 */

return [
    'resources/views/auth/register.blade.php' => 2419,
    'resources/views/event/edit.blade.php' => 4977,
    'resources/views/event/import.blade.php' => 1585,
    'resources/views/event/show-guest.blade.php' => 3306,
    'resources/views/event/tickets.blade.php' => 2475,
    'resources/views/partials/admin-page-styles.blade.php' => 1841,
    'resources/views/partials/form-kit-styles.blade.php' => 1725,
    'resources/views/role/edit.blade.php' => 6047,
    'resources/views/role/partials/calendar.blade.php' => 2615,
];
