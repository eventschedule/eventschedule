<?php

/*
 * The lowest the measured quality score may read (tests/Unit/QualityScoreFloorTest.php;
 * docs/REFACTOR_PLAN.md, 0.1c, "The score, measured"; `php artisan app:quality-score`).
 *
 * Set 2026-12-20 by lane Q at the score main measured that day. QUALITY_FLOOR_WRITE=1 raises it to
 * today's score (cut to one decimal) and never lowers it. Lowered only by hand, with a line here
 * saying why.
 */

// Lowered by hand from 89.6 to 89.4 on 2026-12-20 (lane Q2): the RoleBillable entry of
// tests/query-baseline.php came back (its line says why), which costs 0.25 until it goes again.
return 89.7;
