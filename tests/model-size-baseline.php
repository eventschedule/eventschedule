<?php

/*
 * Model files longer than ModelSizeBudgetTest::LIMIT (1,500 lines) when that budget began, with
 * their length that day. A listed model may only shrink; see tests/Unit/ModelSizeBudgetTest.php.
 *
 * Seeded 2026-12-20 on main at a5b0ee60c (docs/REFACTOR_PLAN.md, P-B; lane Q). Never raise a number
 * or add an entry without a comment on its line saying why. SIZE_BASELINE_WRITE=1 only ever lowers
 * numbers and drops entries that fit under the limit.
 */

return [
    'app/Models/Event.php' => 1867,
    'app/Models/Role.php' => 2431,
];
