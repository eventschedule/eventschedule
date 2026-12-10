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
    'App\\Services\\Ai\\EventParser::enrichParsedEvents' => 601, // Lane 18b: GeminiUtils::enrichParsedEvents() moved whole out of app/Utils (not budgeted there), not new code
    'App\\Services\\Ai\\GeminiClient::sendRequest' => 216, // Lane 18b: GeminiUtils::sendRequest() moved whole out of app/Utils (not budgeted there), not new code
    'App\\Services\\Marketing\\ComparisonData::for' => 4749,
    'App\\Services\\Marketing\\ReplacementData::for' => 1234,
];
